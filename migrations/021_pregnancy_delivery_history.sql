-- Migration 021: Previous delivery history per pregnancy
-- Associates per-delivery records with a mother and the current pregnancy.
-- Apply once to an existing MySQL/MariaDB database.

CREATE TABLE IF NOT EXISTS tbl_pregnancy_delivery_history (
    delivery_history_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mother_id           INT NOT NULL,
    pregnancy_id        INT,
    delivery_sequence   INT NOT NULL DEFAULT 1,
    delivery_method     VARCHAR(60) NOT NULL DEFAULT 'unknown',
    pregnancy_outcome   VARCHAR(60) NOT NULL DEFAULT 'unknown',
    notes               TEXT,
    recorded_by         INT NOT NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (mother_id)    REFERENCES tbl_mothers(mother_id),
    FOREIGN KEY (pregnancy_id) REFERENCES tbl_pregnancies(pregnancy_id),
    FOREIGN KEY (recorded_by)  REFERENCES tbl_users(u_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_delivery_history_mother    ON tbl_pregnancy_delivery_history (mother_id);
CREATE INDEX idx_delivery_history_pregnancy ON tbl_pregnancy_delivery_history (pregnancy_id);
