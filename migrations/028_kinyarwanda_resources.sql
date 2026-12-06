-- Migration 028: source registry, verb forms, and reviewable sentence examples

CREATE TABLE IF NOT EXISTS tbl_kiny_import_sources (
    source_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_name VARCHAR(255) NOT NULL,
    source_url VARCHAR(1000) NOT NULL,
    source_version VARCHAR(255) DEFAULT NULL,
    license_name VARCHAR(100) NOT NULL,
    license_url VARCHAR(1000) DEFAULT NULL,
    attribution TEXT,
    content_sha256 CHAR(64) NOT NULL,
    record_counts JSON,
    imported_by INT NULL,
    imported_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_kiny_source_hash (content_sha256),
    INDEX idx_kiny_source_name (source_name),
    CONSTRAINT fk_kiny_source_user FOREIGN KEY (imported_by)
        REFERENCES tbl_users(u_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tbl_kiny_vocabulary
    ADD COLUMN source_id BIGINT UNSIGNED NULL,
    ADD INDEX idx_kiny_vocab_source (source_id),
    ADD CONSTRAINT fk_kiny_vocab_source FOREIGN KEY (source_id)
        REFERENCES tbl_kiny_import_sources(source_id) ON DELETE SET NULL;

ALTER TABLE tbl_kiny_grammar
    ADD COLUMN source_id BIGINT UNSIGNED NULL,
    ADD INDEX idx_kiny_grammar_source (source_id),
    ADD CONSTRAINT fk_kiny_grammar_source FOREIGN KEY (source_id)
        REFERENCES tbl_kiny_import_sources(source_id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS tbl_kiny_verb_forms (
    verb_form_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lemma VARCHAR(200) NOT NULL,
    verb_root VARCHAR(100) DEFAULT NULL,
    tense VARCHAR(100) NOT NULL,
    person VARCHAR(100) DEFAULT NULL,
    form VARCHAR(300) NOT NULL,
    english_meaning TEXT,
    example_kiny TEXT,
    example_en TEXT,
    source_id BIGINT UNSIGNED NULL,
    review_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    is_active SMALLINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_kiny_verb_lookup (lemma, tense, is_active, review_status),
    INDEX idx_kiny_verb_review (review_status, is_active),
    CONSTRAINT fk_kiny_verb_source FOREIGN KEY (source_id)
        REFERENCES tbl_kiny_import_sources(source_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_verb_reviewer FOREIGN KEY (reviewed_by)
        REFERENCES tbl_users(u_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_kiny_sentence_examples (
    example_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kiny_text TEXT NOT NULL,
    english_text TEXT NOT NULL,
    example_type ENUM('sentence','phrase') NOT NULL DEFAULT 'sentence',
    notes TEXT,
    source_id BIGINT UNSIGNED NULL,
    review_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    is_active SMALLINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FULLTEXT KEY ft_kiny_example (kiny_text, english_text),
    INDEX idx_kiny_example_review (review_status, is_active),
    CONSTRAINT fk_kiny_example_source FOREIGN KEY (source_id)
        REFERENCES tbl_kiny_import_sources(source_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_example_reviewer FOREIGN KEY (reviewed_by)
        REFERENCES tbl_users(u_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
