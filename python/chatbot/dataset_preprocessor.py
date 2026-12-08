"""
dataset_preprocessor.py — M-CARE dataset preprocessor.

Cleans raw records from the loader:
  • Extracts the relevant text column(s) per dataset entry.
  • Strips HTML, normalises whitespace, removes control characters.
  • Deduplicates by SHA-256 of the normalised text.
  • Detects language (basic heuristic; not a full LID model).
  • Filters empty or corrupted records.
  • Returns ProcessedRecord objects ready for the validator and RAG indexer.
"""

from __future__ import annotations

import hashlib
import re
import unicodedata
from dataclasses import dataclass, field
from typing import Any, Generator

from dataset_registry import get_by_id  # type: ignore
from dataset_loader import iter_dataset  # type: ignore


# ── data class ────────────────────────────────────────────────────────────────

@dataclass
class ProcessedRecord:
    dataset_id: str
    pipeline: str
    language: str          # "en" | "rw" | "en+rw" | "unknown"
    text_en: str           # primary English text (may be empty for rw-only)
    text_rw: str           # primary Kinyarwanda text (may be empty for en-only)
    source_hash: str       # SHA-256 of normalised combined text
    raw: dict[str, Any] = field(repr=False)


# ── text cleaning ─────────────────────────────────────────────────────────────

_HTML_TAG = re.compile(r"<[^>]+>")
_CTRL = re.compile(r"[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]")
_BINARY = re.compile(r"[\x00-\x08\x0b\x0c\x0e-\x1f]")
_MULTI_SPACE = re.compile(r"[ \t]+")
_MULTI_NL = re.compile(r"\n{3,}")
_MIN_TEXT_LEN = 10
_MAX_TEXT_LEN = 50_000


def clean_text(text: Any) -> str:
    if not isinstance(text, str):
        text = "" if text is None else str(text)
    text = unicodedata.normalize("NFKC", text)
    text = _HTML_TAG.sub(" ", text)
    text = _CTRL.sub("", text)
    text = text.replace("\r\n", "\n").replace("\r", "\n")
    text = _MULTI_SPACE.sub(" ", text)
    text = _MULTI_NL.sub("\n\n", text)
    return text.strip()


# ── language detection (heuristic) ───────────────────────────────────────────
# Kinyarwanda markers: common prefixes, particles, and words.
_RW_MARKERS = frozenset([
    "ndi", "ari", "ni", "mu", "ku", "wa", "ya", "na", "ko", "iki", "ibi",
    "ubu", "aba", "imi", "ama", "aka", "aga", "utu", "uru", "ubwo", "aho",
    "kuko", "ariko", "kandi", "neza", "cyane", "buri", "niba", "kugira",
    "ndababara", "umuriro", "umutwe", "ububabare", "amaraso", "gutwita",
    "atwite", "inda", "kubyara", "umwana", "imirire", "ibiryo", "kurya",
    "murakoze", "muraho", "mwaramutse", "mwiriwe", "ndashaka", "ndafite",
    "mfite", "ndumva", "kubera", "yose", "ibyo", "byose",
])
_EN_MARKERS = frozenset([
    "the", "and", "for", "with", "that", "this", "have", "from", "are",
    "was", "were", "been", "being", "will", "would", "could", "should",
    "not", "but", "because", "what", "when", "where", "which", "who",
    "pregnancy", "maternal", "health", "care", "baby", "birth", "mother",
])


def detect_language(text: str) -> str:
    words = re.findall(r"\b\w+\b", text.lower())
    word_set = set(words)
    rw_hits = len(word_set & _RW_MARKERS)
    en_hits = len(word_set & _EN_MARKERS)
    if len(words) < 3 or max(rw_hits, en_hits) < 2:
        return "unknown"
    if rw_hits > 0 and en_hits > 0:
        return "en+rw"
    if rw_hits > en_hits:
        return "rw"
    if en_hits > rw_hits:
        return "en"
    return "unknown"


def _sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def _raw_text(value: Any) -> str:
    if isinstance(value, dict):
        return " ".join(_raw_text(part) for part in value.values())
    if isinstance(value, (list, tuple)):
        return " ".join(_raw_text(part) for part in value)
    return value if isinstance(value, str) else ""


# ── per-pipeline extraction ───────────────────────────────────────────────────

def _extract_texts(record: dict[str, Any], entry: dict[str, Any]) -> tuple[str, str]:
    """Return (text_en, text_rw) from a raw record."""
    pipeline = entry["pipeline"]
    cols = entry.get("text_columns", [])

    def field_text(value: Any) -> str:
        if isinstance(value, (list, tuple)):
            return " ".join(clean_text(part) for part in value if part is not None)
        if isinstance(value, dict):
            return " ".join(clean_text(part) for part in value.values() if part is not None)
        return clean_text(value)

    if pipeline == "parallel":
        en_col = entry.get("en_col", "en")
        rw_col = entry.get("rw_col", "rw")
        return field_text(record.get(en_col, "")), field_text(record.get(rw_col, ""))

    if pipeline in ("english", "knowledge"):
        parts = [field_text(record.get(c, "")) for c in cols if record.get(c)]
        return " ".join(filter(None, parts)), ""

    if pipeline == "kinyarwanda":
        parts = [field_text(record.get(c, "")) for c in cols if record.get(c)]
        return "", " ".join(filter(None, parts))

    # fallback: concatenate all string values
    all_text = " ".join(field_text(v) for v in record.values() if isinstance(v, (str, list, tuple)))
    return all_text, ""


# ── public API ────────────────────────────────────────────────────────────────

def preprocess_dataset(
    dataset_id: str,
    max_records: int | None = None,
) -> Generator[ProcessedRecord, None, None]:
    """
    Yield cleaned, deduplicated ProcessedRecord objects for one dataset.
    Skips empty, too-short, or duplicate records.
    """
    entry = get_by_id(dataset_id)
    if entry is None:
        raise ValueError(f"Unknown dataset ID: {dataset_id}")

    seen: set[str] = set()
    for index, raw in enumerate(iter_dataset(dataset_id)):
        if max_records is not None and index >= max_records:
            break

        text_en, text_rw = _extract_texts(raw, entry)
        combined = (text_en + " " + text_rw).strip()
        if not combined:
            continue

        h = _sha256(combined.casefold())
        if h in seen:
            continue
        seen.add(h)

        raw_combined = _raw_text(raw)
        if len(combined) < _MIN_TEXT_LEN or len(combined) > _MAX_TEXT_LEN:
            continue
        if "\ufffd" in raw_combined or _BINARY.search(raw_combined):
            continue

        declared_language = str(entry["language"])
        if declared_language == "en+rw":
            if not text_en or not text_rw:
                continue
            detected_en = detect_language(text_en)
            detected_rw = detect_language(text_rw)
            if detected_en in {"rw", "en+rw"} or detected_rw in {"en", "en+rw"}:
                continue
        elif declared_language == "en" and detect_language(text_en) in {"rw", "en+rw"}:
            continue
        elif declared_language == "rw" and detect_language(text_rw) in {"en", "en+rw"}:
            continue

        lang = entry["language"]
        if lang == "en+rw":
            lang = "en+rw" if text_en and text_rw else detect_language(combined)

        yield ProcessedRecord(
            dataset_id=dataset_id,
            pipeline=entry["pipeline"],
            language=lang,
            text_en=text_en,
            text_rw=text_rw,
            source_hash=h,
            raw=raw,
        )


def preprocess_stats(dataset_id: str, max_records: int | None = None) -> dict[str, Any]:
    """Return preprocessing statistics without storing records."""
    total = 0
    by_lang: dict[str, int] = {}
    for rec in preprocess_dataset(dataset_id, max_records=max_records):
        total += 1
        by_lang[rec.language] = by_lang.get(rec.language, 0) + 1
    return {"dataset_id": dataset_id, "processed_records": total, "by_language": by_lang}
