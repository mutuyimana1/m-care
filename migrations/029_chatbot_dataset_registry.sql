-- Migration 029: Dataset-driven RAG chatbot registry
-- Tracks downloaded datasets, their metadata, and index status.
-- Apply after migrations 001–028.

CREATE TABLE IF NOT EXISTS tbl_chatbot_datasets (
    dataset_id      VARCHAR(80)  NOT NULL PRIMARY KEY,
    dataset_name    VARCHAR(300) NOT NULL,
    download_source VARCHAR(500) NOT NULL,
    dataset_version VARCHAR(80)  NOT NULL DEFAULT 'train',
    language        VARCHAR(10)  NOT NULL,
    pipeline        VARCHAR(30)  NOT NULL,
    file_format     VARCHAR(20)  NOT NULL,
    license_name    VARCHAR(100) NOT NULL,
    license_url     VARCHAR(500) NOT NULL DEFAULT '',
    attribution     TEXT         NOT NULL,
    download_status VARCHAR(30)  NOT NULL DEFAULT 'pending',
    record_count    INT          NOT NULL DEFAULT 0,
    index_status    VARCHAR(30)  NOT NULL DEFAULT 'not_indexed',
    indexed_chunks  INT          NOT NULL DEFAULT 0,
    last_downloaded TIMESTAMP    NULL,
    last_indexed    TIMESTAMP    NULL,
    validation_summary JSON      NULL,
    notes           TEXT         NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_chatbot_dataset_pipeline (pipeline, download_status),
    INDEX idx_chatbot_dataset_language (language, download_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed verified registry metadata from python/chatbot/dataset_registry.py.
INSERT IGNORE INTO tbl_chatbot_datasets
    (dataset_id, dataset_name, download_source, dataset_version, language, pipeline, file_format, license_name, license_url, attribution, download_status, record_count, notes)
VALUES
('digital_umuganda_rw_en_parallel',
 'Kinyarwanda-English Parallel Corpus (Digital Umuganda)',
 'https://huggingface.co/datasets/DigitalUmuganda/kinyarwanda-english-machine-translation-dataset',
 'a69005be8d20e2982fedbe0474c5a653adf290f8', 'en+rw', 'parallel', 'tsv',
 'CC-BY-4.0', 'https://creativecommons.org/licenses/by/4.0/',
 'Digital Umuganda, Kinyarwanda English Parallel Datasets for Machine Translation.',
 'completed', 47824, 'General-domain only; 41,308 records passed validation. Not clinically reviewed or approved as maternal-health answer evidence.'),

('mbaza_kiny_mono',
 'Kinyarwanda Monolingual Corpus (Mbaza NLP)',
 'https://huggingface.co/datasets/mbazaNLP/Kinyarwanda_monolingual_dataset',
 'train', 'rw', 'kinyarwanda', 'parquet',
 'unknown', '',
 'Mbaza NLP — Kinyarwanda Monolingual Dataset.',
 'access_required', 0, 'Hugging Face returned HTTP 401 during inspection; access and license remain unverified.'),

('common_voice_rw_official',
 'Mozilla Common Voice — Kinyarwanda',
 'https://huggingface.co/datasets/mozilla-foundation/common_voice_17_0',
 'train', 'rw', 'kinyarwanda', 'parquet',
 'unverified', '',
 'Mozilla Foundation — Common Voice.',
 'access_required', 0, 'Kinyarwanda subset and applicable license/data-use terms were not verified.'),

('fleurs_rw',
 'FLEURS Kinyarwanda (Mbaza NLP)',
 'https://huggingface.co/datasets/mbazaNLP/fleurs-kinyarwanda',
 'train', 'rw', 'kinyarwanda', 'tsv',
 'CC-BY-4.0', 'https://creativecommons.org/licenses/by/4.0/',
 'Mbaza NLP — FLEURS Kinyarwanda.',
 'access_required', 0, 'Repository is gated; download only with approved access and explicit authorization.'),

('mbaza_kiny_edu',
 'Kinyarwanda Education Corpus (Mbaza NLP)',
 'https://huggingface.co/datasets/mbazaNLP/kinyarwanda_education_corpus',
 'train', 'rw', 'kinyarwanda', 'parquet',
 'unknown', '',
 'Mbaza NLP — Kinyarwanda Education Corpus.',
 'access_required', 0, 'Hugging Face returned HTTP 401 during inspection; access and license remain unverified.'),

('common_voice_rw_text_candidate',
 'Mbaza NLP Common Voice Kinyarwanda-English text compilation',
 'https://huggingface.co/datasets/mbazaNLP/common-voice-kinyarwanda-english-dataset',
 'unverified', 'en+rw', 'parallel', 'csv',
 'CC-BY-4.0', 'https://creativecommons.org/licenses/by/4.0/',
 'Mbaza NLP — Kinyarwanda-English Commonvoice dataset.',
 'not_eligible', 0, 'Inspected CSV does not contain aligned, language-labelled sentences or audio.'),

('pregnancy_neonatal_qa_candidate',
 'General Medical QA (Malikeh candidate)',
 'https://huggingface.co/datasets/Malikeh1375/medical-question-answering-datasets',
 'unverified', 'en', 'english', 'parquet',
 'MIT', 'https://opensource.org/license/mit/',
 'Malikeh1375 — Medical Question Answering Datasets.',
 'not_eligible', 0, 'Not pregnancy-specific; sampled answers included unsourced advice. Not approved for clinical retrieval.'),

('maternal_health_qa_candidate',
 'Maternal Health Risk Dataset (candidate)',
 'https://huggingface.co/datasets/iamoluwafemi/maternal_health_risk_data_set',
 'unverified', 'en', 'english', 'parquet',
 'unknown', '',
 'iamoluwafemi — Maternal Health Risk Dataset.',
 'access_required', 0, 'Hugging Face returned HTTP 401; access, license, and quality remain unverified.'),

('who_anc_guidelines',
 'WHO ANC Recommendations (2016) — reference excerpts',
 'https://www.who.int/publications/i/item/9789241549912',
 'bundled', 'en', 'knowledge', 'json',
 'CC-BY-NC-SA-3.0-IGO', 'https://creativecommons.org/licenses/by-nc-sa/3.0/igo/',
 'World Health Organization. WHO recommendations on antenatal care for a positive pregnancy experience. Geneva: WHO; 2016.',
 'manual', 0, 'Bundled excerpts only. Clinical review is required; this source is not approved for clinical answers.');
