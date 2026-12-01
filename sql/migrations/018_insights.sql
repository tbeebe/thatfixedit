-- Audit log, "This worked for me", version history, analytics (views, downloads, searches) and
-- the monthly recognition message.

-- Who did what, when. Kept when the user is deleted (username is copied), so no foreign keys.
CREATE TABLE IF NOT EXISTS audit_log (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    user_id         INT UNSIGNED NULL,
    username        VARCHAR(50)  NULL,
    ip              VARCHAR(45)  NULL,
    via             ENUM('web','api','cli','system') NOT NULL DEFAULT 'web',
    action          VARCHAR(50)  NOT NULL,                -- e.g. fix.update, user.delete, key.create
    fix_id          INT UNSIGNED NULL,
    target_user_id  INT UNSIGNED NULL,
    summary         VARCHAR(500) NOT NULL,
    details         TEXT         NULL,                    -- JSON
    KEY idx_created (created_at),
    KEY idx_user (user_id, created_at),
    KEY idx_action (action, created_at),
    KEY idx_fix (fix_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "This worked for me": one per person per fix, with an optional note (e.g. what it was tested on).
CREATE TABLE IF NOT EXISTS fix_confirmations (
    fix_id      INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    note        VARCHAR(200) NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (fix_id, user_id),
    KEY idx_user (user_id),
    KEY idx_created (created_at),
    CONSTRAINT fk_conf_fix FOREIGN KEY (fix_id) REFERENCES fixes(id) ON DELETE CASCADE,
    CONSTRAINT fk_conf_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Version history: the full content after every save, as JSON (so new fields are kept automatically).
CREATE TABLE IF NOT EXISTS fix_revisions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fix_id      INT UNSIGNED NOT NULL,
    rev         INT UNSIGNED NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    user_id     INT UNSIGNED NULL,
    via         ENUM('web','api','cli','system') NOT NULL DEFAULT 'web',
    note        VARCHAR(200) NULL,                        -- e.g. "Restored version 3", "Before history was kept"
    status      ENUM('draft','published') NOT NULL,
    content     LONGTEXT     NOT NULL,
    UNIQUE KEY uq_fix_rev (fix_id, rev),
    CONSTRAINT fk_rev_fix FOREIGN KEY (fix_id) REFERENCES fixes(id) ON DELETE CASCADE,
    CONSTRAINT fk_rev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Analytics: page views and code downloads per fix per day, and searches.
CREATE TABLE IF NOT EXISTS fix_views_daily (
    fix_id  INT UNSIGNED NOT NULL,
    day     DATE         NOT NULL,
    views   INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (fix_id, day),
    KEY idx_day (day),
    CONSTRAINT fk_views_fix FOREIGN KEY (fix_id) REFERENCES fixes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per visitor per fix per day (hashed), so reloads don't count twice. Kept 2 days.
CREATE TABLE IF NOT EXISTS fix_view_seen (
    hash  CHAR(40) NOT NULL PRIMARY KEY,
    day   DATE     NOT NULL,
    KEY idx_day (day)
) ENGINE=InnoDB DEFAULT CHARSET=ascii;

CREATE TABLE IF NOT EXISTS fix_downloads_daily (
    fix_id     INT UNSIGNED NOT NULL,
    day        DATE         NOT NULL,
    downloads  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (fix_id, day),
    KEY idx_day (day),
    CONSTRAINT fk_dl_fix FOREIGN KEY (fix_id) REFERENCES fixes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS search_log (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    q           VARCHAR(200) NOT NULL,                    -- lower-cased, spaces collapsed
    filter      VARCHAR(20)  NOT NULL DEFAULT '',
    results     INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    source      ENUM('web','api') NOT NULL DEFAULT 'web',
    KEY idx_created (created_at),
    KEY idx_q (q, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Monthly "your fixes helped" messages already sent (so a re-run doesn't send twice).
CREATE TABLE IF NOT EXISTS recognition_sent (
    user_id     INT UNSIGNED NOT NULL,
    period      CHAR(7)      NOT NULL,                    -- YYYY-MM
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, period),
    CONSTRAINT fk_recog_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
