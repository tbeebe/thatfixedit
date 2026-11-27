-- Script entries: a fix can be a standalone script (with a description) instead of an AI conversation.
-- source_ref lets an importer re-run without duplicating: one entry per (user, source file).
ALTER TABLE fixes
    ADD COLUMN IF NOT EXISTS kind        ENUM('chat','script') NOT NULL DEFAULT 'chat' AFTER ai_used,
    ADD COLUMN IF NOT EXISTS script_lang VARCHAR(30)  NULL AFTER kind,
    ADD COLUMN IF NOT EXISTS script_name VARCHAR(150) NULL AFTER script_lang,
    ADD COLUMN IF NOT EXISTS script_code MEDIUMTEXT   NULL AFTER script_name,
    ADD COLUMN IF NOT EXISTS source_ref  VARCHAR(255) NULL AFTER script_code,
    ADD COLUMN IF NOT EXISTS source_hash CHAR(40)     NULL AFTER source_ref;

ALTER TABLE fixes ADD UNIQUE INDEX IF NOT EXISTS uq_user_source (user_id, source_ref);
ALTER TABLE fixes ADD INDEX IF NOT EXISTS idx_kind (kind, status);
