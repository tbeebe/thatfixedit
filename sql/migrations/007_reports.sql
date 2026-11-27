-- Reader reports on published fixes ("Offensive", "Incorrect", "Dangerous"), reviewed by admins.
CREATE TABLE IF NOT EXISTS fix_reports (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fix_id       INT UNSIGNED NULL,                     -- NULL once the fix is deleted (title kept below)
    fix_title    VARCHAR(200) NOT NULL DEFAULT '',
    reason       ENUM('offensive','incorrect','dangerous') NOT NULL,
    details      TEXT NULL,
    user_id      INT UNSIGNED NULL,                     -- reporter, if logged in
    ip_hash      CHAR(64) NOT NULL,                     -- salted hash, for rate limiting and de-duplication only
    status       ENUM('open','dismissed','actioned') NOT NULL DEFAULT 'open',
    action_taken VARCHAR(20) NULL,                      -- kept / asked / unpublished / deleted
    admin_note   TEXT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at  DATETIME NULL,
    resolved_by  INT UNSIGNED NULL,
    KEY idx_fix_status (fix_id, status),
    KEY idx_status (status, created_at),
    KEY idx_ip_time (ip_hash, created_at),
    CONSTRAINT fk_fr_fix  FOREIGN KEY (fix_id)      REFERENCES fixes(id) ON DELETE SET NULL,
    CONSTRAINT fk_fr_user FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_fr_by   FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
