-- Which AI tool the conversation was with, per fix (e.g. "Claude", "ChatGPT", "Gemini 2.5 Pro").
-- NULL = not specified (shown as "AI").
ALTER TABLE fixes
    ADD COLUMN IF NOT EXISTS ai_used VARCHAR(60) NULL AFTER summary;

-- Everything before this column existed came from Claude.
UPDATE fixes SET ai_used = 'Claude' WHERE ai_used IS NULL;
