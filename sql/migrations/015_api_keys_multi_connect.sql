-- Several named API keys per user (one per tool), and the "connect" flow: a tool asks for a code,
-- the user approves it on the site, and the tool receives its own key without copy and paste.
CREATE TABLE IF NOT EXISTS api_keys (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    name          VARCHAR(100) NOT NULL,
    key_hash      CHAR(64)     NOT NULL,              -- sha256 of the key; the key itself is never stored
    key_prefix    VARCHAR(16)  NOT NULL,              -- first characters, for display ("tfi_1a2b3c4d…")
    created_via   ENUM('account','connect') NOT NULL DEFAULT 'account',
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at  DATETIME     NULL,
    UNIQUE KEY uq_key_hash (key_hash),
    KEY idx_user (user_id),
    CONSTRAINT fk_apikey_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existing single keys carry over unchanged (they keep working).
INSERT INTO api_keys (user_id, name, key_hash, key_prefix, created_at, last_used_at)
SELECT u.id, 'API key', u.api_key_hash, COALESCE(u.api_key_prefix, LEFT(u.api_key_hash, 12)), COALESCE(u.api_key_created_at, NOW()), u.api_key_last_used_at
FROM users u
WHERE u.api_key_hash IS NOT NULL AND NOT EXISTS (SELECT 1 FROM api_keys k WHERE k.key_hash = u.api_key_hash);

CREATE TABLE IF NOT EXISTS api_connect_requests (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_code_hash  CHAR(64)     NOT NULL,          -- sha256 of the secret the tool polls with
    user_code         CHAR(9)      NOT NULL,          -- what the person types, e.g. "BCDF-GHJK"
    client_name       VARCHAR(100) NOT NULL,
    ip                VARCHAR(45)  NOT NULL,
    status            ENUM('pending','approved','denied','used') NOT NULL DEFAULT 'pending',
    user_id           INT UNSIGNED NULL,              -- who approved or denied it
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at        DATETIME     NOT NULL,
    last_poll_at      DATETIME     NULL,
    UNIQUE KEY uq_device (device_code_hash),
    UNIQUE KEY uq_user_code (user_code),
    KEY idx_expires (expires_at),
    CONSTRAINT fk_connect_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
