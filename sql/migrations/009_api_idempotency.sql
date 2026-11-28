-- Idempotency-Key support for POST /api/fixes: a retried request with the same key gets the
-- original response back instead of creating a second fix. Rows are kept for 24 hours.
CREATE TABLE IF NOT EXISTS api_idempotency (
    user_id       INT UNSIGNED NOT NULL,
    idem_key      VARCHAR(100) NOT NULL,
    request_hash  CHAR(40)     NOT NULL,              -- sha1 of the request body: same key + different body = error
    status_code   SMALLINT UNSIGNED NULL,             -- NULL while the first request is still running
    response      MEDIUMTEXT   NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, idem_key),
    KEY idx_created (created_at),
    CONSTRAINT fk_idem_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
