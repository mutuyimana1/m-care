-- Migration 023: Mobile login sessions (MySQL/MariaDB)
-- Superseded by 024_mysql_mobile_login_sessions.sql which is the canonical version.
-- This file is kept for reference only; 024 should be applied instead.
-- If 024 has already been applied, skip this file.
CREATE TABLE IF NOT EXISTS mcare_mobile_sessions (
    session_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_mcare_mobile_sessions_user   (user_id),
    INDEX idx_mcare_mobile_sessions_expiry (expires_at),
    CONSTRAINT fk_mcare_mobile_sessions_user
        FOREIGN KEY (user_id) REFERENCES tbl_users(u_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
