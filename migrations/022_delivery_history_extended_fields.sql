-- Migration 022: Extend tbl_pregnancy_delivery_history with clinical fields
-- Adds gestational_age_category, num_babies, complications, and additional
-- obstetric history counters to tbl_pregnancies.
-- Apply once to an existing MySQL/MariaDB database.

ALTER TABLE tbl_pregnancy_delivery_history
    ADD COLUMN gestational_age_cat VARCHAR(30) DEFAULT 'unknown',
    ADD COLUMN num_babies          SMALLINT    DEFAULT 1,
    ADD COLUMN complications       TEXT;

ALTER TABLE tbl_pregnancies
    ADD COLUMN prev_miscarriages      SMALLINT DEFAULT 0,
    ADD COLUMN prev_abortions         SMALLINT DEFAULT 0,
    ADD COLUMN prev_ectopic           SMALLINT DEFAULT 0,
    ADD COLUMN prev_stillbirths       SMALLINT DEFAULT 0,
    ADD COLUMN prev_neonatal_death    SMALLINT DEFAULT 0,
    ADD COLUMN prev_caesarean         SMALLINT DEFAULT 0,
    ADD COLUMN obstetric_flags        TEXT,
    ADD COLUMN obstetric_verified_by  INT,
    ADD COLUMN obstetric_verified_at  TIMESTAMP NULL DEFAULT NULL;

ALTER TABLE tbl_pregnancies
    ADD CONSTRAINT fk_obstetric_verified_by
    FOREIGN KEY (obstetric_verified_by) REFERENCES tbl_users(u_id);
