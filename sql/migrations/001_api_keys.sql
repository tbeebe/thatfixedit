-- Per-user API keys. Only a SHA-256 hash of the key is stored.
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS api_key_hash         CHAR(64)    NULL AFTER password_hash,
    ADD COLUMN IF NOT EXISTS api_key_prefix       VARCHAR(16) NULL AFTER api_key_hash,
    ADD COLUMN IF NOT EXISTS api_key_created_at   DATETIME    NULL AFTER api_key_prefix,
    ADD COLUMN IF NOT EXISTS api_key_last_used_at DATETIME    NULL AFTER api_key_created_at,
    ADD UNIQUE INDEX IF NOT EXISTS uq_api_key_hash (api_key_hash);
