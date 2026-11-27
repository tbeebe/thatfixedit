-- Per-user choice of what happens to fixes submitted through the API.
-- 'draft' (default): always saved as a draft for review on the site.
-- 'published': go live immediately (unless the request asks for a draft or the private-info scan flags something).
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS api_default_status ENUM('draft','published') NOT NULL DEFAULT 'draft' AFTER api_key_last_used_at;
