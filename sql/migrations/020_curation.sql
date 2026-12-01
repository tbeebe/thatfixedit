-- Superseded-by links, comments, search synonyms and tag aliases.

-- A fix that has been replaced by a newer one points at it.
ALTER TABLE fixes ADD COLUMN IF NOT EXISTS superseded_by INT UNSIGNED NULL AFTER status;
ALTER TABLE fixes ADD CONSTRAINT fk_fix_superseded FOREIGN KEY IF NOT EXISTS (superseded_by) REFERENCES fixes(id) ON DELETE SET NULL;

-- Comments on fixes (logged-in users only). Deleted comments keep their row, blanked.
CREATE TABLE IF NOT EXISTS fix_comments (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fix_id      INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    body        TEXT         NOT NULL,                    -- Markdown
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    edited_at   DATETIME     NULL,
    deleted_at  DATETIME     NULL,
    deleted_by  INT UNSIGNED NULL,
    KEY idx_fix (fix_id, id),
    KEY idx_user (user_id),
    CONSTRAINT fk_comment_fix FOREIGN KEY (fix_id) REFERENCES fixes(id) ON DELETE CASCADE,
    CONSTRAINT fk_comment_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Search synonyms: each row is a group of words that mean the same ("k8s, kubernetes").
CREATE TABLE IF NOT EXISTS search_synonyms (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    terms       VARCHAR(500) NOT NULL,                    -- comma-separated, lower-case
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tag aliases: tagging with the alias uses the real tag; /tag/<alias> redirects to it.
CREATE TABLE IF NOT EXISTS tag_aliases (
    alias_slug  VARCHAR(80)  NOT NULL PRIMARY KEY,
    tag_id      INT UNSIGNED NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_tag (tag_id),
    CONSTRAINT fk_alias_tag FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A message type for new comments on your fix (or on one you commented on).
ALTER TABLE user_messages MODIFY COLUMN kind ENUM('held','approved','rejected','removed','published','unpublished','note','comment') NOT NULL;
