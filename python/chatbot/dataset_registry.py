"""M-CARE dataset registry.

Only the verified, permissively licensed general-language corpus is enabled for
automatic download. General corpora are never clinical answer sources.
"""

from __future__ import annotations

from typing import Any


REGISTRY: list[dict[str, Any]] = [
    {
        "id": "digital_umuganda_rw_en_parallel",
        "name": "Kinyarwanda-English Parallel Corpus (Digital Umuganda)",
        "source": "huggingface",
        "hf_path": "DigitalUmuganda/kinyarwanda-english-machine-translation-dataset",
        "hf_files": [
            "kinyarwanda-english-corpus.tsv",
            "kinyarwanda-english-corpus2.tsv",
            "kinyarwanda-english-corpus3.tsv",
        ],
        "hf_split": "main",
        "language": "en+rw",
        "pipeline": "parallel",
        "format": "tsv",
        "license": "CC-BY-4.0",
        "license_url": "https://creativecommons.org/licenses/by/4.0/",
        "attribution": "Digital Umuganda, Kinyarwanda English Parallel Datasets for Machine Translation.",
        "description": "Approximately 48,000 curated and translated general-domain sentence pairs.",
        "access_required": False,
        "download_eligible": True,
        "priority": 1,
        "header": False,
        "columns": ["text_rw", "text_en"],
        "rw_col": "text_rw",
        "en_col": "text_en",
        "text_columns": ["text_rw", "text_en"],
        "maternal_relevance": "none",
        "clinical_approved": False,
        "quality_notes": (
            "General-domain translations; not clinically validated. Use only for language "
            "processing and aligned retrieval, never as maternal-health answer evidence."
        ),
    },
    {
        "id": "mbaza_kiny_mono",
        "name": "Kinyarwanda Monolingual Dataset (Mbaza NLP)",
        "source": "huggingface",
        "hf_path": "mbazaNLP/Kinyarwanda_monolingual_dataset",
        "language": "rw",
        "pipeline": "kinyarwanda",
        "format": "parquet",
        "license": "unknown",
        "license_url": "",
        "attribution": "Mbaza NLP — Kinyarwanda Monolingual Dataset.",
        "description": "Potential Kinyarwanda monolingual text corpus.",
        "access_required": True,
        "download_eligible": False,
        "priority": 2,
        "text_columns": ["text"],
        "maternal_relevance": "none",
        "clinical_approved": False,
        "quality_notes": "Hugging Face API returned HTTP 401 during review; license and access terms are unverified.",
    },
    {
        "id": "mbaza_kiny_edu",
        "name": "Kinyarwanda Education Corpus (Mbaza NLP)",
        "source": "huggingface",
        "hf_path": "mbazaNLP/kinyarwanda_education_corpus",
        "language": "rw",
        "pipeline": "kinyarwanda",
        "format": "parquet",
        "license": "unknown",
        "license_url": "",
        "attribution": "Mbaza NLP — Kinyarwanda Education Corpus.",
        "description": "Potential education-domain Kinyarwanda text corpus.",
        "access_required": True,
        "download_eligible": False,
        "priority": 3,
        "text_columns": ["text"],
        "maternal_relevance": "none",
        "clinical_approved": False,
        "quality_notes": "Hugging Face API returned HTTP 401 during review; license and access terms are unverified.",
    },
    {
        "id": "common_voice_rw_official",
        "name": "Mozilla Common Voice Kinyarwanda (official)",
        "source": "huggingface",
        "hf_path": "mozilla-foundation/common_voice_17_0",
        "language": "rw",
        "pipeline": "kinyarwanda",
        "format": "parquet",
        "license": "unverified",
        "license_url": "",
        "attribution": "Mozilla Foundation — Common Voice.",
        "description": "Official speech corpus; language membership, license, and data-use terms must be confirmed.",
        "access_required": True,
        "download_eligible": False,
        "priority": 5,
        "text_columns": ["sentence"],
        "maternal_relevance": "none",
        "clinical_approved": False,
        "quality_notes": "Do not download until the Kinyarwanda subset and applicable data-use terms are verified.",
    },
    {
        "id": "common_voice_rw_text_candidate",
        "name": "Mbaza NLP Common Voice Kinyarwanda-English text compilation",
        "source": "huggingface",
        "hf_path": "mbazaNLP/common-voice-kinyarwanda-english-dataset",
        "hf_files": ["dev.csv"],
        "language": "en+rw",
        "pipeline": "parallel",
        "format": "csv",
        "license": "CC-BY-4.0",
        "license_url": "https://creativecommons.org/licenses/by/4.0/",
        "attribution": "Mbaza NLP — Kinyarwanda-English Commonvoice dataset.",
        "description": "Text-only Common Voice compilation; no audio files are included in this repository.",
        "access_required": False,
        "download_eligible": False,
        "priority": 5,
        "header": True,
        "columns": ["audio_filepath", "duration", "text"],
        "text_columns": ["text"],
        "maternal_relevance": "none",
        "clinical_approved": False,
        "quality_notes": (
            "The inspected CSV contains an unsegmented mixed-language text field, not aligned "
            "English/Kinyarwanda examples; excluded until it can be curated."
        ),
    },
    {
        "id": "fleurs_rw",
        "name": "FLEURS Kinyarwanda (Mbaza NLP)",
        "source": "huggingface",
        "hf_path": "mbazaNLP/fleurs-kinyarwanda",
        "hf_files": ["train.tsv"],
        "language": "rw",
        "pipeline": "kinyarwanda",
        "format": "tsv",
        "license": "CC-BY-4.0",
        "license_url": "https://creativecommons.org/licenses/by/4.0/",
        "attribution": "Mbaza NLP — FLEURS Kinyarwanda.",
        "description": "Kinyarwanda speech benchmark transcripts.",
        "access_required": True,
        "download_eligible": True,
        "priority": 6,
        "header": True,
        "text_columns": ["transcription"],
        "maternal_relevance": "none",
        "clinical_approved": False,
        "quality_notes": "The dataset repository is gated (Hugging Face API reports gated=auto); requires approved access.",
    },
    {
        "id": "pregnancy_neonatal_qa_candidate",
        "name": "General Medical QA (Malikeh candidate)",
        "source": "huggingface",
        "hf_path": "Malikeh1375/medical-question-answering-datasets",
        "hf_config": "chatdoctor_healthcaremagic",
        "language": "en",
        "pipeline": "english",
        "format": "parquet",
        "license": "MIT",
        "license_url": "https://opensource.org/license/mit/",
        "attribution": "Malikeh1375 — Medical Question Answering Datasets.",
        "description": "General medical question-answering material; not a pregnancy-specific verified dataset.",
        "access_required": False,
        "download_eligible": False,
        "priority": 4,
        "text_columns": ["input", "output"],
        "maternal_relevance": "unverified",
        "clinical_approved": False,
        "quality_notes": (
            "License metadata is MIT, but the repository is not pregnancy-specific and sampled answers "
            "include unsourced advice. Excluded from clinical retrieval and automatic download."
        ),
    },
    {
        "id": "maternal_health_qa_candidate",
        "name": "Maternal Health Risk Dataset (candidate)",
        "source": "huggingface",
        "hf_path": "iamoluwafemi/maternal_health_risk_data_set",
        "language": "en",
        "pipeline": "english",
        "format": "parquet",
        "license": "unknown",
        "license_url": "",
        "attribution": "iamoluwafemi — Maternal Health Risk Dataset.",
        "description": "Potential maternal health classification dataset.",
        "access_required": True,
        "download_eligible": False,
        "priority": 4,
        "text_columns": [],
        "maternal_relevance": "unverified",
        "clinical_approved": False,
        "quality_notes": "Hugging Face API returned HTTP 401; license and access are unverified.",
    },
    {
        "id": "who_anc_guidelines",
        "name": "WHO ANC Recommendations (2016) — reference excerpts",
        "source": "manual",
        "language": "en",
        "pipeline": "knowledge",
        "format": "json",
        "license": "CC-BY-NC-SA-3.0-IGO",
        "license_url": "https://creativecommons.org/licenses/by-nc-sa/3.0/igo/",
        "attribution": (
            "World Health Organization. WHO recommendations on antenatal care for a positive "
            "pregnancy experience. Geneva: WHO; 2016."
        ),
        "description": "Bundled English excerpts; not a complete guideline or clinically approved answer source.",
        "access_required": False,
        "download_eligible": False,
        "priority": 1,
        "text_columns": ["recommendation", "remarks"],
        "maternal_relevance": "high",
        "clinical_approved": False,
        "quality_notes": "Must be reviewed and approved by a qualified maternal-health professional before clinical use.",
    },
]


def get_by_id(dataset_id: str) -> dict[str, Any] | None:
    return next((entry for entry in REGISTRY if entry["id"] == dataset_id), None)


def get_by_pipeline(pipeline: str) -> list[dict[str, Any]]:
    return [entry for entry in REGISTRY if entry["pipeline"] == pipeline]


def get_downloadable() -> list[dict[str, Any]]:
    return [
        entry
        for entry in REGISTRY
        if entry.get("download_eligible")
        and entry["source"] != "manual"
    ]


def get_all_ids() -> list[str]:
    return [entry["id"] for entry in REGISTRY]
