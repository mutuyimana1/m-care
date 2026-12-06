-- Migration 027: Kinyarwanda Language Platform
-- Tables for vocabulary, grammar, user progress, saved words, conversation sessions

CREATE TABLE IF NOT EXISTS tbl_kiny_vocabulary (
    word_id INT AUTO_INCREMENT PRIMARY KEY,
    kiny_word VARCHAR(200) NOT NULL,
    english_meaning TEXT NOT NULL,
    part_of_speech VARCHAR(50),
    noun_class VARCHAR(30),
    plural_form VARCHAR(200),
    singular_form VARCHAR(200),
    verb_root VARCHAR(100),
    pronunciation_guide VARCHAR(300),
    example_kiny TEXT,
    example_en TEXT,
    word_breakdown TEXT,
    related_words TEXT,
    synonyms TEXT,
    antonyms TEXT,
    common_mistakes TEXT,
    usage_notes TEXT,
    explanation_kiny TEXT,
    explanation_en TEXT,
    category VARCHAR(80),
    difficulty_level ENUM('beginner','intermediate','advanced') DEFAULT 'beginner',
    source_reference VARCHAR(300),
    review_status ENUM('pending','approved','rejected') DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    created_by INT NULL,
    is_active SMALLINT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FULLTEXT KEY ft_kiny_vocab (kiny_word, english_meaning, example_kiny, example_en),
    INDEX idx_kiny_vocab_pos (part_of_speech),
    INDEX idx_kiny_vocab_category (category),
    INDEX idx_kiny_vocab_status (review_status, is_active),
    INDEX idx_kiny_vocab_difficulty (difficulty_level),
    CONSTRAINT fk_kiny_vocab_reviewer FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_vocab_creator FOREIGN KEY (created_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_kiny_grammar (
    rule_id INT AUTO_INCREMENT PRIMARY KEY,
    category VARCHAR(100) NOT NULL,
    subcategory VARCHAR(100),
    title_en VARCHAR(300) NOT NULL,
    title_kiny VARCHAR(300),
    structure_pattern VARCHAR(500),
    explanation_en TEXT NOT NULL,
    explanation_kiny TEXT,
    example_kiny TEXT,
    example_en TEXT,
    word_breakdown TEXT,
    related_rules TEXT,
    common_mistakes TEXT,
    difficulty_level ENUM('beginner','intermediate','advanced') DEFAULT 'beginner',
    sort_order INT DEFAULT 0,
    review_status ENUM('pending','approved','rejected') DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    created_by INT NULL,
    is_active SMALLINT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_kiny_grammar_cat (category, subcategory),
    INDEX idx_kiny_grammar_status (review_status, is_active),
    INDEX idx_kiny_grammar_order (category, sort_order),
    CONSTRAINT fk_kiny_grammar_reviewer FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_grammar_creator FOREIGN KEY (created_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_kiny_user_progress (
    progress_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    word_id INT NULL,
    rule_id INT NULL,
    activity_type VARCHAR(50) NOT NULL,
    score TINYINT DEFAULT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_kiny_progress_user (user_id, activity_type),
    INDEX idx_kiny_progress_word (word_id),
    CONSTRAINT fk_kiny_progress_user FOREIGN KEY (user_id) REFERENCES tbl_users(u_id) ON DELETE CASCADE,
    CONSTRAINT fk_kiny_progress_word FOREIGN KEY (word_id) REFERENCES tbl_kiny_vocabulary(word_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_progress_rule FOREIGN KEY (rule_id) REFERENCES tbl_kiny_grammar(rule_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tbl_kiny_saved_words (
    saved_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    word_id INT NOT NULL,
    saved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_kiny_saved (user_id, word_id),
    CONSTRAINT fk_kiny_saved_user FOREIGN KEY (user_id) REFERENCES tbl_users(u_id) ON DELETE CASCADE,
    CONSTRAINT fk_kiny_saved_word FOREIGN KEY (word_id) REFERENCES tbl_kiny_vocabulary(word_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tbl_kiny_chat_sessions (
    session_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    session_context JSON,
    learner_level ENUM('beginner','intermediate','advanced') DEFAULT 'beginner',
    scenario VARCHAR(80) DEFAULT 'general',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_kiny_chat_user (user_id),
    CONSTRAINT fk_kiny_chat_user FOREIGN KEY (user_id) REFERENCES tbl_users(u_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tbl_kiny_chat_turns (
    turn_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    session_id BIGINT NOT NULL,
    speaker ENUM('user','tutor') NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_kiny_turn_session (session_id, turn_id),
    CONSTRAINT fk_kiny_turn_session FOREIGN KEY (session_id) REFERENCES tbl_kiny_chat_sessions(session_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
