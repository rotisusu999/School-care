-- SchoolCare Password Recovery migration
-- Run once against the school_care_db database.
-- This table is intentionally independent of optional users-table columns
-- so it works with the current local project schema revisions.

CREATE TABLE IF NOT EXISTS password_reset_challenges (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NULL,
    client_hash CHAR(64) NOT NULL,
    request_key_hash CHAR(64) NOT NULL,
    pattern VARCHAR(19) NOT NULL,
    attempts_remaining TINYINT UNSIGNED NOT NULL DEFAULT 3,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    locked_until DATETIME NULL DEFAULT NULL,
    solved_at DATETIME NULL DEFAULT NULL,
    reset_token_hash CHAR(64) NULL DEFAULT NULL,
    reset_expires_at DATETIME NULL DEFAULT NULL,
    used_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_reset_request_key (request_key_hash),
    KEY idx_password_reset_user_lock (user_id, client_hash, locked_until),
    KEY idx_password_reset_user_created (user_id, client_hash, created_at),
    KEY idx_password_reset_token (reset_token_hash),
    KEY idx_password_reset_expiry (expires_at, used_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
