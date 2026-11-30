-- Document import converted by Claude (optional; needs 'anthropic_api_key' in app/config.php).
-- Only accounts an admin has allowed can use it; each conversion is logged here for the daily limit.
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS allow_ai_import TINYINT(1) NOT NULL DEFAULT 0 AFTER is_test_account;

CREATE TABLE IF NOT EXISTS ai_imports (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    status        ENUM('queued','running','done','failed') NOT NULL DEFAULT 'queued',
    source_name   VARCHAR(255) NOT NULL DEFAULT '',
    input_type    ENUM('text','pdf') NOT NULL DEFAULT 'text',
    input         LONGBLOB     NULL,                  -- the uploaded document; cleared once converted
    result        MEDIUMTEXT   NULL,                  -- Claude's JSON; cleared after a day
    error         VARCHAR(500) NULL,
    input_tokens  INT UNSIGNED NULL,
    output_tokens INT UNSIGNED NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at    DATETIME     NULL,
    finished_at   DATETIME     NULL,
    KEY idx_user_created (user_id, created_at),
    CONSTRAINT fk_aiimp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
