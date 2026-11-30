-- Articles: a write-up (how-to, explanation, primer) with a short summary and the article body,
-- and no conversation.
ALTER TABLE fixes
    MODIFY COLUMN kind ENUM('chat','script','article') NOT NULL DEFAULT 'chat',
    ADD COLUMN IF NOT EXISTS article_body MEDIUMTEXT NULL AFTER script_code;
