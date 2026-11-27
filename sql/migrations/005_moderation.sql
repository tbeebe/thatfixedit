-- Hate-speech filter: held fixes, the admin review list, and admin-added terms.
ALTER TABLE fixes
    ADD COLUMN IF NOT EXISTS moderation ENUM('none','held','approved') NOT NULL DEFAULT 'none' AFTER status,
    ADD COLUMN IF NOT EXISTS moderation_terms VARCHAR(500) NULL AFTER moderation;  -- terms held for / approved by an admin

CREATE TABLE IF NOT EXISTS moderation_flags (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind             ENUM('blocked','held') NOT NULL,     -- blocked = submission refused; held = saved, awaiting review
    fix_id           INT UNSIGNED NULL,                   -- NULL for a refused new submission
    user_id          INT UNSIGNED NULL,
    source           ENUM('web','api') NOT NULL DEFAULT 'web',
    title            VARCHAR(200) NOT NULL DEFAULT '',
    terms            VARCHAR(500) NOT NULL,               -- matched terms, comma-separated
    excerpts         TEXT NOT NULL,                       -- JSON: [{where, text}]
    requested_status ENUM('draft','published') NOT NULL DEFAULT 'draft',
    attempts         SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    status           ENUM('open','approved','rejected','dismissed','resolved') NOT NULL DEFAULT 'open',
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at      DATETIME NULL,
    resolved_by      INT UNSIGNED NULL,
    KEY idx_status (status, created_at),
    KEY idx_fix (fix_id),
    CONSTRAINT fk_mf_fix  FOREIGN KEY (fix_id)  REFERENCES fixes(id) ON DELETE SET NULL,
    CONSTRAINT fk_mf_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_mf_by   FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moderation_terms (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    term        VARCHAR(100) NOT NULL UNIQUE,
    tier        ENUM('block','review','allow') NOT NULL,  -- allow = phrase that is never flagged
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mt_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
