"""
rag_service.py — M-CARE RAG chatbot service.

Provides:
  POST /v1/chat        — answer a maternal health question using RAG
  POST /v1/index       — (re)build the vector index from downloaded datasets
  GET  /v1/status      — index and dataset status
  GET  /health         — liveness probe

Architecture
────────────
1. On startup (or when /v1/index is called), preprocessed records from all
   downloaded datasets are embedded with a multilingual sentence-transformer
   and stored in a ChromaDB collection.
2. On each /v1/chat request:
   a. Detect language (en / rw).
   b. Embed the question.
   c. Retrieve the top-k most similar chunks from the relevant pipeline
      collection(s) plus the shared knowledge base.
   d. Build a system prompt with the retrieved context.
   e. Call the configured LLM (same providers as mcare_llm.php).
   f. Return the answer with source citations.

Clinical safety
───────────────
Emergency routing is handled by the PHP layer (mother_assistant.php) before
this service is called.  This service never diagnoses, prescribes, or
overrides the PHP emergency path.
"""

from __future__ import annotations

import hashlib
import hmac
import json
import logging
import math
import os
import re
import time
import tempfile
import unicodedata
from pathlib import Path
from typing import Any

import httpx
from fastapi import BackgroundTasks, Depends, FastAPI, Header, HTTPException
from pydantic import BaseModel, Field

# ── paths ─────────────────────────────────────────────────────────────────────
BASE_DIR = Path(__file__).parent
DATASETS_DIR = Path(os.environ.get("MCARE_DATASETS_DIR", BASE_DIR / "datasets")).resolve()
MODELS_DIR = Path(os.environ.get("MCARE_MODELS_DIR", BASE_DIR / "models")).resolve()
MANIFEST_PATH = DATASETS_DIR / "manifest.json"
INDEX_STATE_PATH = MODELS_DIR / "index_state.json"
MODELS_DIR.mkdir(parents=True, exist_ok=True)

logging.basicConfig(level=logging.INFO, format="%(asctime)s [%(levelname)s] %(message)s")
log = logging.getLogger(__name__)

app = FastAPI(title="M-CARE RAG Service", version="1.0.0")

# ── globals (populated at index time) ────────────────────────────────────────
_chroma_client: Any = None
_collection_en: Any = None
_collection_rw: Any = None
_collection_parallel: Any = None
_collection_knowledge: Any = None
_embed_model: Any = None
_index_built = False


# ── auth ──────────────────────────────────────────────────────────────────────

def require_token(authorization: str | None = Header(default=None)) -> None:
    expected = os.environ.get("MCARE_RAG_TOKEN", "")
    if not expected:
        raise HTTPException(status_code=503, detail="RAG service token not configured")
    scheme, _, supplied = (authorization or "").partition(" ")
    if scheme.lower() != "bearer" or not hmac.compare_digest(supplied, expected):
        raise HTTPException(status_code=401, detail="Unauthorized")


# ── text helpers ──────────────────────────────────────────────────────────────

def _normalize(text: str) -> str:
    text = unicodedata.normalize("NFKC", text)
    text = re.sub(r"[ \t]+", " ", text)
    return text.strip()


def _sha256(text: str) -> str:
    return hashlib.sha256(text.encode()).hexdigest()


# ── language detection ────────────────────────────────────────────────────────
_RW = frozenset(["ndi","ari","ni","mu","ku","wa","ya","na","ko","iki","ibi","ubu","aba",
                 "ndababara","umuriro","umutwe","ububabare","amaraso","gutwita","atwite",
                 "inda","kubyara","umwana","imirire","ibiryo","kurya","murakoze","muraho",
                 "mwaramutse","mwiriwe","ndashaka","ndafite","mfite","ndumva"])
_EN = frozenset(["the","and","for","with","that","this","have","from","are","was","were",
                 "pregnancy","maternal","health","care","baby","birth","mother","pain",
                 "fever","bleeding","headache","nutrition","breastfeed"])


def detect_language(text: str) -> str:
    words = set(re.findall(r"\b\w+\b", text.lower()))
    rw = len(words & _RW)
    en = len(words & _EN)
    if rw > en:
        return "rw"
    if en > rw:
        return "en"
    return "en"  # default to English


# ── embedding model ───────────────────────────────────────────────────────────

def _get_embed_model() -> Any:
    global _embed_model
    if _embed_model is not None:
        return _embed_model
    try:
        from sentence_transformers import SentenceTransformer  # type: ignore
        model_name = os.environ.get("MCARE_EMBED_MODEL", "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2")
        log.info("Loading embedding model: %s", model_name)
        _embed_model = SentenceTransformer(model_name, cache_folder=str(MODELS_DIR / "embeddings"))
        log.info("Embedding model loaded.")
    except ImportError:
        log.warning("sentence-transformers not installed; using TF-IDF fallback.")
        _embed_model = None
    return _embed_model


def _embed(texts: list[str]) -> list[list[float]] | None:
    model = _get_embed_model()
    if model is None:
        return None
    return model.encode(texts, show_progress_bar=False).tolist()


# ── ChromaDB helpers ──────────────────────────────────────────────────────────

def _get_chroma():
    global _chroma_client, _collection_en, _collection_rw, _collection_parallel, _collection_knowledge
    if _chroma_client is not None:
        return _chroma_client
    try:
        import chromadb  # type: ignore
        persist_path = str(MODELS_DIR / "chromadb")
        _chroma_client = chromadb.PersistentClient(path=persist_path)
        _collection_en = _chroma_client.get_or_create_collection("mcare_en")
        _collection_rw = _chroma_client.get_or_create_collection("mcare_rw")
        _collection_parallel = _chroma_client.get_or_create_collection("mcare_parallel")
        _collection_knowledge = _chroma_client.get_or_create_collection("mcare_knowledge")
        log.info("ChromaDB initialised at %s", persist_path)
    except ImportError:
        log.warning("chromadb not installed; vector search unavailable.")
        _chroma_client = None
    return _chroma_client


def _collection_for(pipeline: str) -> Any:
    _get_chroma()
    return {
        "english": _collection_en,
        "kinyarwanda": _collection_rw,
        "parallel": _collection_parallel,
        "knowledge": _collection_knowledge,
    }.get(pipeline, _collection_en)


# ── indexing ──────────────────────────────────────────────────────────────────

def _load_manifest() -> dict[str, Any]:
    if MANIFEST_PATH.exists():
        try:
            manifest = json.loads(MANIFEST_PATH.read_text(encoding="utf-8"))
        except (OSError, json.JSONDecodeError):
            log.exception("Dataset manifest could not be read")
            raise
        if not isinstance(manifest, dict):
            raise ValueError("Dataset manifest must contain a JSON object")
        return manifest
    return {}


def _save_manifest(manifest: dict[str, Any]) -> None:
    DATASETS_DIR.mkdir(parents=True, exist_ok=True)
    fd, temporary_name = tempfile.mkstemp(prefix=".manifest-", suffix=".json", dir=DATASETS_DIR)
    try:
        with os.fdopen(fd, "w", encoding="utf-8") as handle:
            json.dump(manifest, handle, indent=2, ensure_ascii=False)
            handle.flush()
            os.fsync(handle.fileno())
        os.replace(temporary_name, MANIFEST_PATH)
    finally:
        if os.path.exists(temporary_name):
            os.unlink(temporary_name)


def _chunk_text(text: str, max_chars: int = 800) -> list[str]:
    """Split text into overlapping chunks for indexing."""
    sentences = re.split(r"(?<=[.!?])\s+", text)
    chunks: list[str] = []
    current = ""
    for sent in sentences:
        if len(current) + len(sent) > max_chars and current:
            chunks.append(current.strip())
            current = sent
        else:
            current = (current + " " + sent).strip()
    if current:
        chunks.append(current.strip())
    return chunks or [text[:max_chars]]


def build_index(force: bool = False) -> dict[str, Any]:
    """
    Build the ChromaDB vector index from all downloaded datasets.
    Returns a status dict.
    """
    global _index_built

    if _get_chroma() is None:
        return {"status": "error", "message": "chromadb not installed"}

    from dataset_registry import REGISTRY  # type: ignore
    from dataset_preprocessor import preprocess_dataset  # type: ignore

    manifest = _load_manifest()
    stats: dict[str, Any] = {"indexed": {}, "skipped": [], "errors": {}}
    total_docs = 0

    for entry in REGISTRY:
        dataset_id = entry["id"]
        pipeline = entry["pipeline"]
        if pipeline == "knowledge" and not entry.get("clinical_approved", False):
            stats["skipped"].append(f"{dataset_id} (clinical review required)")
            continue

        manifest_entry = manifest.get(dataset_id, {})
        if manifest_entry.get("download_status") not in ("completed", "manual"):
            stats["skipped"].append(dataset_id)
            continue

        # Check if already indexed (by stored index hash)
        index_key = f"{dataset_id}_indexed_count"
        if not force and INDEX_STATE_PATH.exists():
            try:
                state = json.loads(INDEX_STATE_PATH.read_text())
                revision_key = f"{dataset_id}_revision"
                if (
                    state.get(index_key, 0) > 0
                    and state.get(revision_key) == manifest_entry.get("revision", "manual")
                ):
                    stats["skipped"].append(f"{dataset_id} (already indexed)")
                    continue
            except json.JSONDecodeError:
                log.exception("Index state file is invalid JSON")

        log.info("Indexing dataset: %s (pipeline=%s)", dataset_id, pipeline)
        count = 0
        batches: dict[str, tuple[list[str], list[str], list[dict[str, Any]]]] = {}

        try:
            for rec in preprocess_dataset(dataset_id, max_records=50_000):
                if pipeline == "parallel":
                    documents = [
                        ("parallel", f"English: {rec.text_en}\nKinyarwanda: {rec.text_rw}", "en+rw"),
                        ("english", rec.text_en, "en"),
                        ("kinyarwanda", rec.text_rw, "rw"),
                    ]
                else:
                    language = "en" if pipeline in {"english", "knowledge"} else "rw"
                    text = rec.text_en if language == "en" else rec.text_rw
                    documents = [(pipeline, text, language)]

                for target_pipeline, text, language in documents:
                    col = _collection_for(target_pipeline)
                    if col is None or not text:
                        continue
                    ids, docs, metas = batches.setdefault(target_pipeline, ([], [], []))
                    for chunk_index, chunk in enumerate(_chunk_text(text)):
                        if len(chunk) < 20:
                            continue
                        doc_id = f"{dataset_id}_{rec.source_hash}_{chunk_index}"
                        ids.append(doc_id)
                        docs.append(chunk)
                        metas.append({
                            "dataset_id": dataset_id,
                            "pipeline": target_pipeline,
                            "language": language,
                            "source_hash": rec.source_hash,
                            "clinical_approved": bool(entry.get("clinical_approved", False)),
                            "license": str(entry.get("license", "unknown")),
                            "source_url": str(entry.get("hf_path", "")),
                        })
                        count += 1
                        if len(ids) >= 200:
                            _upsert_batch(col, ids, docs, metas)
                            ids.clear()
                            docs.clear()
                            metas.clear()

            for target_pipeline, (ids, docs, metas) in batches.items():
                if ids:
                    col = _collection_for(target_pipeline)
                    if col is not None:
                        _upsert_batch(col, ids, docs, metas)

            stats["indexed"][dataset_id] = count
            total_docs += count
            log.info("Indexed %d chunks from %s", count, dataset_id)

            # Save index state
            state: dict[str, Any] = {}
            if INDEX_STATE_PATH.exists():
                try:
                    state = json.loads(INDEX_STATE_PATH.read_text())
                except json.JSONDecodeError:
                    log.exception("Index state file is invalid JSON")
            state[index_key] = count
            state[f"{dataset_id}_revision"] = manifest_entry.get("revision", "manual")
            state["last_built"] = time.strftime("%Y-%m-%dT%H:%M:%S")
            INDEX_STATE_PATH.write_text(json.dumps(state, indent=2))
            manifest_entry["index_status"] = "completed"
            manifest_entry["indexed_chunks"] = count
            manifest_entry["last_indexed"] = state["last_built"]
            _save_manifest(manifest)

        except Exception as exc:
            log.error("Failed to index %s: %s", dataset_id, exc)
            stats["errors"][dataset_id] = str(exc)

    _index_built = True
    stats["total_chunks"] = total_docs
    return stats


def _upsert_batch(col: Any, ids: list[str], documents: list[str], metadatas: list[dict[str, Any]]) -> None:
    embeddings = _embed(documents)
    kwargs: dict[str, Any] = {"ids": ids, "documents": documents, "metadatas": metadatas}
    if embeddings:
        kwargs["embeddings"] = embeddings
    col.upsert(**kwargs)


# ── retrieval ─────────────────────────────────────────────────────────────────

def _keyword_score(question: str, body: str) -> float:
    stop_words = {
        "the", "and", "for", "with", "that", "this", "have", "from", "are", "was",
        "were", "ni", "mu", "ku", "wa", "ya", "na", "ko", "iki", "ibi", "ubu",
    }
    query_words = set(re.findall(r"\b\w{3,}\b", question.casefold())) - stop_words
    body_words = set(re.findall(r"\b\w{3,}\b", body.casefold()))
    if not query_words:
        return 0.0
    return len(query_words & body_words) / len(query_words)


def _semantic_scores(question: str, documents: list[str]) -> list[float] | None:
    embeddings = _embed([question, *documents])
    if not embeddings:
        return None
    query = embeddings[0]
    query_norm = math.sqrt(sum(value * value for value in query))
    if query_norm == 0:
        return None
    scores: list[float] = []
    for vector in embeddings[1:]:
        norm = math.sqrt(sum(value * value for value in vector))
        scores.append(
            sum(left * right for left, right in zip(query, vector)) / (query_norm * norm)
            if norm
            else 0.0
        )
    return scores


def retrieve(
    question: str,
    language: str,
    top_k: int = 6,
    approved_knowledge: list[dict[str, Any]] | None = None,
) -> list[dict[str, Any]]:
    """Rank approved, language-matched knowledge only; corpora are never answer evidence."""
    candidates: list[dict[str, Any]] = []
    for item in approved_knowledge or []:
        if item.get("review_status") != "approved" or item.get("language") != language:
            continue
        body = _normalize(str(item.get("body", "")))
        if not body:
            continue
        candidates.append({
            "text": body[:5000],
            "title": _normalize(str(item.get("title", ""))),
            "source": _normalize(str(item.get("source", ""))),
            "language": language,
            "pipeline": "knowledge",
        })

    if _get_chroma() is not None and _collection_knowledge is not None:
        try:
            query_embed = _embed([question])
            kwargs: dict[str, Any] = {
                "n_results": top_k,
                "where": {"$and": [{"clinical_approved": True}, {"language": language}]},
                "include": ["documents", "metadatas", "distances"],
            }
            if query_embed:
                kwargs["query_embeddings"] = query_embed
            else:
                kwargs["query_texts"] = [question]
            result = _collection_knowledge.query(**kwargs)
            documents = result.get("documents", [[]])[0]
            metadatas = result.get("metadatas", [[]])[0]
            distances = result.get("distances", [[]])[0]
            for document, metadata, distance in zip(documents, metadatas, distances):
                if not metadata.get("clinical_approved") or metadata.get("language") != language:
                    continue
                candidates.append({
                    "text": document,
                    "title": str(metadata.get("title", "")),
                    "source": str(metadata.get("source", "")),
                    "language": language,
                    "pipeline": "knowledge",
                    "distance": float(distance),
                })
        except Exception:
            log.exception("Approved knowledge vector retrieval failed")

    unique: dict[str, dict[str, Any]] = {}
    for item in candidates:
        identity = _sha256(item["title"] + "\n" + item["text"])
        unique[identity] = item
    candidates = list(unique.values())
    semantic = _semantic_scores(question, [item["text"] for item in candidates])
    for index, item in enumerate(candidates):
        item["score"] = (
            semantic[index]
            if semantic is not None
            else _keyword_score(question, item["title"] + " " + item["text"])
        )
    min_score = float(os.environ.get("MCARE_RAG_MIN_SCORE", "0.18"))
    candidates = [item for item in candidates if item["score"] >= min_score]
    candidates.sort(key=lambda item: item["score"], reverse=True)
    return candidates[: max(1, min(top_k, 10))]


def search_language_dataset(question: str, language: str, top_k: int = 5) -> list[dict[str, Any]]:
    """Search linguistic corpora for administration/evaluation, not chat answers."""
    if language not in {"en", "rw"} or _get_chroma() is None:
        return []
    collection = _collection_en if language == "en" else _collection_rw
    if collection is None:
        return []
    embeddings = _embed([question])
    kwargs: dict[str, Any] = {"n_results": top_k, "include": ["documents", "metadatas", "distances"]}
    if embeddings:
        kwargs["query_embeddings"] = embeddings
    else:
        kwargs["query_texts"] = [question]
    results = collection.query(**kwargs)
    documents = results.get("documents", [[]])[0]
    metadata = results.get("metadatas", [[]])[0]
    return [
        {
            "text": text,
            "dataset_id": details.get("dataset_id", ""),
            "language": details.get("language", language),
            "clinical_approved": False,
        }
        for text, details in zip(documents, metadata)
    ]


# ── LLM call ──────────────────────────────────────────────────────────────────

async def _llm_generate(system: str, messages: list[dict[str, str]]) -> str | None:
    provider = os.environ.get("MCARE_LLM_PROVIDER", "").lower().strip()
    model = os.environ.get("MCARE_LLM_MODEL", "").strip()
    api_key = os.environ.get("MCARE_LLM_API_KEY", "").strip()
    base_url = os.environ.get("MCARE_LLM_BASE_URL", "").rstrip("/")

    if not provider or not model:
        return None

    timeout = httpx.Timeout(20.0, connect=4.0)

    try:
        async with httpx.AsyncClient(timeout=timeout) as client:
            if provider in ("openai", "ollama"):
                url = (base_url or "https://api.openai.com/v1") + "/chat/completions"
                if provider == "ollama":
                    url = (base_url or "http://localhost:11434") + "/api/chat"
                payload: dict[str, Any] = {
                    "model": model,
                    "messages": [{"role": "system", "content": system}] + messages,
                    "temperature": 0.35,
                    "max_tokens": 700,
                }
                if provider == "ollama":
                    payload["stream"] = False
                headers = {"Content-Type": "application/json"}
                if provider == "openai" and api_key:
                    headers["Authorization"] = f"Bearer {api_key}"
                resp = await client.post(url, json=payload, headers=headers)
                resp.raise_for_status()
                data = resp.json()
                if provider == "ollama":
                    return data.get("message", {}).get("content", "").strip() or None
                return data["choices"][0]["message"]["content"].strip() or None

            if provider == "anthropic":
                resp = await client.post(
                    "https://api.anthropic.com/v1/messages",
                    json={"model": model, "system": system, "messages": messages,
                          "max_tokens": 700, "temperature": 0.35},
                    headers={"Content-Type": "application/json",
                             "x-api-key": api_key, "anthropic-version": "2023-06-01"},
                )
                resp.raise_for_status()
                for part in resp.json().get("content", []):
                    if part.get("type") == "text":
                        return part["text"].strip() or None

            if provider == "gemini":
                url = f"{base_url or 'https://generativelanguage.googleapis.com/v1beta'}/models/{model}:generateContent?key={api_key}"
                contents = [{"role": "user" if m["role"] == "user" else "model",
                             "parts": [{"text": m["content"]}]} for m in messages]
                resp = await client.post(url, json={
                    "systemInstruction": {"parts": [{"text": system}]},
                    "contents": contents,
                    "generationConfig": {"temperature": 0.35, "maxOutputTokens": 700},
                })
                resp.raise_for_status()
                return resp.json()["candidates"][0]["content"]["parts"][0]["text"].strip() or None

    except Exception as exc:
        log.error("LLM call failed: %s", exc)
    return None


# ── request / response models ─────────────────────────────────────────────────

class ChatRequest(BaseModel):
    question: str = Field(min_length=1, max_length=2000)
    language_hint: str = Field(default="auto", pattern="^(en|rw|auto)$")
    conversation_history: list[dict[str, str]] = Field(default_factory=list)
    patient_context: dict[str, Any] = Field(default_factory=dict)
    approved_knowledge: list[dict[str, Any]] = Field(default_factory=list, max_length=50)


class ChatResponse(BaseModel):
    reply: str
    language: str
    sources: list[str]
    retrieved_count: int
    llm_used: bool
    advisory_only: bool = True
    provider: str | None = None
    model: str | None = None


class IndexRequest(BaseModel):
    force: bool = False


class DownloadRequest(BaseModel):
    dataset_id: str | None = None
    force: bool = False


class ValidationRequest(BaseModel):
    dataset_id: str = Field(min_length=1, max_length=80)
    max_records: int | None = Field(default=None, ge=1, le=500_000)


# ── endpoints ─────────────────────────────────────────────────────────────────

@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok", "service": "mcare-rag"}


@app.get("/v1/status", dependencies=[Depends(require_token)])
def status() -> dict[str, Any]:
    manifest = _load_manifest()
    from dataset_registry import REGISTRY

    index_state: dict[str, Any] = {}
    if INDEX_STATE_PATH.exists():
        try:
            index_state = json.loads(INDEX_STATE_PATH.read_text())
        except Exception:
            pass
    datasets = {}
    for entry in REGISTRY:
        dataset_id = entry["id"]
        details = manifest.get(dataset_id, {})
        datasets[dataset_id] = {
            "name": entry["name"],
            "status": details.get(
                "download_status",
                "available" if entry.get("download_eligible") else "access_or_review_required",
            ),
            "records": details.get("record_count", 0),
            "usable_records": details.get("processed_record_count", 0),
            "language": entry["language"],
            "pipeline": entry["pipeline"],
            "source": details.get("source_url") or (
                f"https://huggingface.co/datasets/{entry['hf_path']}"
                if entry.get("hf_path")
                else "bundled local reference"
            ),
            "license": entry["license"],
            "license_url": entry.get("license_url", ""),
            "format": entry["format"],
            "attribution": entry["attribution"],
            "quality_notes": entry.get("quality_notes", ""),
            "validation": details.get("validation_summary"),
            "last_update": details.get("downloaded_at"),
            "clinical_approved": bool(entry.get("clinical_approved", False)),
            "indexed_chunks": details.get("indexed_chunks", 0),
            "note": details.get("note", ""),
        }
    return {
        "index_built": _index_built,
        "last_built": index_state.get("last_built"),
        "total_chunks": index_state.get("total_chunks", 0),
        "datasets": datasets,
        "embed_model": os.environ.get("MCARE_EMBED_MODEL", "paraphrase-multilingual-MiniLM-L12-v2"),
        "llm_provider": os.environ.get("MCARE_LLM_PROVIDER", "not configured"),
        "trained_chat_models": [],
        "note": "The embedding model is pretrained; M-CARE has not fine-tuned a conversational model.",
    }


@app.post("/v1/index", dependencies=[Depends(require_token)])
def index_datasets(req: IndexRequest) -> dict[str, Any]:
    return build_index(force=req.force)


def _download_background(dataset_id: str | None, force: bool) -> None:
    from dataset_downloader import download_all, download_dataset
    from dataset_registry import REGISTRY, get_by_id

    if dataset_id:
        entry = get_by_id(dataset_id)
        if entry is None:
            log.error("Background dataset request referred to unknown ID %s", dataset_id)
            return
        result = download_dataset(entry, force=force)
        log.info("Dataset download finished: %s (%s)", dataset_id, result["download_status"])
        return
    results = download_all(force=force)
    log.info("Dataset download batch finished: %d eligible entries", len(results))


@app.post("/v1/datasets/download", dependencies=[Depends(require_token)])
def download_datasets(req: DownloadRequest, tasks: BackgroundTasks) -> dict[str, Any]:
    from dataset_registry import get_by_id

    if req.dataset_id and get_by_id(req.dataset_id) is None:
        raise HTTPException(status_code=404, detail="Unknown dataset ID")
    tasks.add_task(_download_background, req.dataset_id, req.force)
    return {"status": "accepted", "dataset_id": req.dataset_id, "message": "Dataset download queued."}


@app.post("/v1/datasets/validate", dependencies=[Depends(require_token)])
def validate_downloaded_dataset(req: ValidationRequest) -> dict[str, Any]:
    from dataset_validator import _validate_and_record
    from dataset_registry import get_by_id

    if get_by_id(req.dataset_id) is None:
        raise HTTPException(status_code=404, detail="Unknown dataset ID")
    return _validate_and_record(req.dataset_id, req.max_records)


@app.post("/v1/language/search", dependencies=[Depends(require_token)])
def search_dataset_text(question: str, language: str, top_k: int = 5) -> dict[str, Any]:
    if len(question) > 2000 or language not in {"en", "rw"} or not 1 <= top_k <= 10:
        raise HTTPException(status_code=422, detail="Invalid search request")
    return {"results": search_language_dataset(question, language, top_k)}


@app.post("/v1/chat", response_model=ChatResponse, dependencies=[Depends(require_token)])
async def chat(req: ChatRequest) -> ChatResponse:
    language = req.language_hint if req.language_hint != "auto" else detect_language(req.question)

    # Dataset text helps language processing only. Clinical answer context must
    # come from same-language, professionally approved knowledge records.
    chunks = retrieve(
        req.question,
        language,
        top_k=6,
        approved_knowledge=[item.model_dump() for item in req.approved_knowledge],
    )
    sources = list(dict.fromkeys(
        f"{chunk['title']} ({chunk['source']})" if chunk.get("source") else chunk["title"]
        for chunk in chunks
        if chunk.get("title")
    ))

    lang_name = "Kinyarwanda" if language == "rw" else "English"
    system = (
        f"You are M-CARE, a warm, conversational maternal-health assistant. "
        f"Respond only in {lang_name}. "
        f"Use only the professionally approved, same-language maternal-health excerpts below for health facts. "
        f"Cite their titles and sources in a short 'Sources:' line at the end. "
        f"Never diagnose, prescribe, recommend a medicine or dose, claim certainty, or invent clinical facts. "
        f"If a health question has no relevant approved excerpt, say you cannot confidently answer it "
        f"and recommend contacting qualified healthcare staff; do not guess. "
        f"For greetings or non-clinical conversation, respond naturally without making health claims. "
        f"Do not use general-purpose parallel, speech, or language-model datasets as medical evidence. "
        f"Do not invent facts. Be concise and conversational."
    )

    context_block = "\n\nApproved knowledge excerpts:\n" if chunks else ""
    for i, chunk in enumerate(chunks, 1):
        context_block += (
            f"\n[{i}] {chunk['title']} — {chunk['source']}\n"
            f"{chunk['text'][:600]}\n"
        )

    history = [
        {"role": m["role"], "content": m["content"][:1000]}
        for m in req.conversation_history[-6:]
        if m.get("role") in ("user", "assistant") and m.get("content")
    ]
    patient_context = json.dumps(req.patient_context, ensure_ascii=False, separators=(",", ":"))
    conversation_context = (
        "\n\nConversation context (use only to understand this user's reported history; "
        "do not treat it as a diagnosis or infer missing details):\n" + patient_context
        if req.patient_context
        else ""
    )
    history.append({"role": "user", "content": req.question + context_block + conversation_context})

    answer = await _llm_generate(system, history)
    llm_used = answer is not None

    if not answer:
        raise HTTPException(
            status_code=503,
            detail="AI response generation is not configured or is temporarily unavailable.",
        )

    return ChatResponse(
        reply=answer,
        language=language,
        sources=sources,
        retrieved_count=len(chunks),
        llm_used=llm_used,
        provider=os.environ.get("MCARE_LLM_PROVIDER") if llm_used else None,
        model=os.environ.get("MCARE_LLM_MODEL") if llm_used else None,
    )


# ── startup ───────────────────────────────────────────────────────────────────

@app.on_event("startup")
async def startup_event() -> None:
    log.info("M-CARE RAG service starting up.")
    _get_embed_model()
    _get_chroma()
    if INDEX_STATE_PATH.exists():
        try:
            state = json.loads(INDEX_STATE_PATH.read_text())
            if state.get("last_built"):
                global _index_built
                _index_built = True
                log.info("Existing index found (built %s).", state["last_built"])
                return
        except Exception:
            pass
    log.info("No existing index found. Run POST /v1/index to build.")
