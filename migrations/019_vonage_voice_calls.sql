-- Migration 019: Vonage Voice API support (MySQL/MariaDB)
ALTER TABLE mcare_outbound_calls
    ADD COLUMN vonage_uuid          VARCHAR(36),
    ADD COLUMN webhook_token_hash   CHAR(64),
    ADD COLUMN ivr_script_key       VARCHAR(40) NOT NULL DEFAULT 'maternal_wellbeing';

CREATE TABLE IF NOT EXISTS mcare_vonage_ivr_scripts (
    script_key  VARCHAR(40) PRIMARY KEY,
    script_name VARCHAR(100) NOT NULL,
    is_active   TINYINT NOT NULL DEFAULT 1,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO mcare_vonage_ivr_scripts (script_key, script_name) VALUES
    ('maternal_wellbeing', 'Maternal wellbeing and care-team follow-up'),
    ('danger_signs',       'Danger signs and urgent care guidance');

INSERT IGNORE INTO ivr_voice_prompts (prompt_key, language, prompt_text) VALUES
    ('outbound_vonage_menu','rw','Ku makuru rusange ku buzima kanda 1. Gusaba ko itsinda ry''ubuzima riguhamagara kanda 2. Niba ukeneye ubufasha bwihuse kanda 9.'),
    ('outbound_vonage_menu','en','For general maternal health information, press 1. To request a call from your care team, press 2. If you need urgent help, press 9.');

-- Partial indexes are not supported in MySQL; use a plain unique index (NULL values are excluded automatically).
CREATE UNIQUE INDEX uq_mcare_outbound_vonage_uuid ON mcare_outbound_calls (vonage_uuid);

CREATE TABLE IF NOT EXISTS mcare_vonage_webhook_events (
    webhook_event_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    call_id          BIGINT UNSIGNED NOT NULL,
    event_key        CHAR(64) NOT NULL UNIQUE,
    event_type       VARCHAR(40) NOT NULL,
    payload          JSON NOT NULL,
    received_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vonage_webhook_call FOREIGN KEY (call_id) REFERENCES mcare_outbound_calls (call_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mcare_vonage_ivr_responses (
    response_id       BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    call_id           BIGINT UNSIGNED NOT NULL,
    step_key          VARCHAR(40) NOT NULL,
    digits            VARCHAR(16),
    timed_out         TINYINT NOT NULL DEFAULT 0,
    conversation_uuid VARCHAR(64),
    received_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    event_key         CHAR(64) NOT NULL UNIQUE,
    CONSTRAINT fk_vonage_ivr_response_call FOREIGN KEY (call_id) REFERENCES mcare_outbound_calls (call_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_mcare_vonage_events_call    ON mcare_vonage_webhook_events (call_id, received_at);
CREATE INDEX idx_mcare_vonage_responses_call ON mcare_vonage_ivr_responses  (call_id, received_at);
CREATE UNIQUE INDEX uq_mcare_callback_call   ON mcare_call_back_requests    (call_id);
