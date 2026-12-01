-- ThatFixedIt schema (MariaDB 10.6+ / InnoDB)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username       VARCHAR(50)  NOT NULL UNIQUE,
    display_name   VARCHAR(100) NOT NULL,
    email          VARCHAR(254) NULL,               -- optional, lower-case, never shown publicly
    password_hash  VARCHAR(255) NOT NULL,
    api_key_hash         CHAR(64)    NULL,      -- legacy single key (moved to api_keys); unused
    api_key_prefix       VARCHAR(16) NULL,      -- first chars, for display ("tfi_1a2b3c4d…")
    api_key_created_at   DATETIME    NULL,
    api_key_last_used_at DATETIME    NULL,
    api_default_status   ENUM('draft','published') NOT NULL DEFAULT 'draft',  -- what API submissions become
    is_admin       TINYINT(1)   NOT NULL DEFAULT 0,
    is_test_account TINYINT(1)  NOT NULL DEFAULT 0,   -- fixes are test data: noindex, not in sitemap
    allow_ai_import TINYINT(1)  NOT NULL DEFAULT 0,   -- admin-granted: may use the Claude document import
    approved       TINYINT(1)   NOT NULL DEFAULT 1,   -- 0 = signed up, waiting for an admin to approve
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at  DATETIME     NULL,
    UNIQUE KEY uq_api_key_hash (api_key_hash),
    UNIQUE KEY uq_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fixes (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NULL,
    slug          VARCHAR(100) NOT NULL,
    title         VARCHAR(200) NOT NULL,
    internal_name VARCHAR(200) NULL,               -- internal copies only (show_info): customer / project / ticket
    summary       TEXT         NOT NULL,           -- "The Fix" (markdown)
    ai_used       VARCHAR(60)  NULL,               -- AI tool used, per fix ("Claude", "ChatGPT"...); "Human-written"; NULL = unspecified
    kind          ENUM('chat','script','article') NOT NULL DEFAULT 'chat',  -- script = script + description; article = write-up; neither needs a conversation
    script_lang   VARCHAR(30)  NULL,               -- script entries: language tag (bash, python...)
    script_name   VARCHAR(150) NULL,               -- script entries: original filename (download name)
    script_code   MEDIUMTEXT   NULL,               -- script entries: the script itself
    article_body  MEDIUMTEXT   NULL,               -- article entries: the article (Markdown)
    source_ref    VARCHAR(255) NULL,               -- importer's id for the source file (re-imports update, not duplicate)
    source_hash   CHAR(40)     NULL,               -- sha1 of the imported script, to skip unchanged files
    source_url    VARCHAR(500) NULL,               -- "originally published at": canonical URL if first published elsewhere
    body_text     MEDIUMTEXT   NOT NULL,           -- all message text, for full-text search
    status        ENUM('draft','published') NOT NULL DEFAULT 'draft',
    superseded_by INT UNSIGNED NULL,               -- replaced by this newer fix
    moderation    ENUM('none','held','approved') NOT NULL DEFAULT 'none',  -- held = flagged term, admin must approve
    moderation_terms VARCHAR(500) NULL,            -- terms held for / approved by an admin
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    published_at  DATETIME     NULL,
    KEY idx_status_pub (status, published_at),
    KEY idx_user (user_id),
    KEY idx_kind (kind, status),
    UNIQUE KEY uq_user_source (user_id, source_ref),
    FULLTEXT KEY ft_title (title),
    FULLTEXT KEY ft_all (title, summary, body_text),
    CONSTRAINT fk_fix_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_fix_superseded FOREIGN KEY (superseded_by) REFERENCES fixes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fix_id    INT UNSIGNED NOT NULL,
    position  SMALLINT UNSIGNED NOT NULL,
    role      ENUM('user','assistant') NOT NULL,
    content   MEDIUMTEXT NOT NULL,
    KEY idx_fix_pos (fix_id, position),
    CONSTRAINT fk_msg_fix FOREIGN KEY (fix_id) REFERENCES fixes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tags (
    id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name  VARCHAR(50) NOT NULL,
    slug  VARCHAR(60) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fix_tags (
    fix_id  INT UNSIGNED NOT NULL,
    tag_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (fix_id, tag_id),
    KEY idx_tag (tag_id),
    CONSTRAINT fk_ft_fix FOREIGN KEY (fix_id) REFERENCES fixes(id) ON DELETE CASCADE,
    CONSTRAINT fk_ft_tag FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip            VARCHAR(45) NOT NULL,
    username      VARCHAR(50) NOT NULL,
    attempted_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip_time (ip, attempted_at),
    KEY idx_user_time (username, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    admin_note       TEXT NULL,                           -- reason the admin gave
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

CREATE TABLE IF NOT EXISTS user_messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,                 -- recipient
    sender_id   INT UNSIGNED NULL,                     -- admin who acted; NULL = the site itself
    fix_id      INT UNSIGNED NULL,
    kind        ENUM('held','approved','rejected','removed','published','unpublished','note','comment') NOT NULL,
    subject     VARCHAR(200) NOT NULL,
    body        TEXT NOT NULL,
    note        TEXT NULL,                             -- the admin's own words, shown quoted
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at     DATETIME NULL,
    KEY idx_user (user_id, read_at, id),
    CONSTRAINT fk_um_user   FOREIGN KEY (user_id)   REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_um_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_um_fix    FOREIGN KEY (fix_id)    REFERENCES fixes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fix_reports (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fix_id       INT UNSIGNED NULL,                     -- NULL once the fix is deleted (title kept below)
    fix_title    VARCHAR(200) NOT NULL DEFAULT '',
    reason       ENUM('offensive','incorrect','dangerous') NOT NULL,
    details      TEXT NULL,
    user_id      INT UNSIGNED NULL,                     -- reporter, if logged in
    ip_hash      CHAR(64) NOT NULL,                     -- salted hash, for rate limiting and de-duplication only
    status       ENUM('open','dismissed','actioned') NOT NULL DEFAULT 'open',
    action_taken VARCHAR(20) NULL,                      -- kept / asked / unpublished / deleted
    admin_note   TEXT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at  DATETIME NULL,
    resolved_by  INT UNSIGNED NULL,
    KEY idx_fix_status (fix_id, status),
    KEY idx_status (status, created_at),
    KEY idx_ip_time (ip_hash, created_at),
    CONSTRAINT fk_fr_fix  FOREIGN KEY (fix_id)      REFERENCES fixes(id) ON DELETE SET NULL,
    CONSTRAINT fk_fr_user FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_fr_by   FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Idempotency-Key support for POST /api/fixes: a retried request with the same key gets the
-- original response back instead of creating a second fix. Rows are kept for 24 hours.
CREATE TABLE IF NOT EXISTS api_idempotency (
    user_id       INT UNSIGNED NOT NULL,
    idem_key      VARCHAR(100) NOT NULL,
    request_hash  CHAR(40)     NOT NULL,              -- sha1 of the request body: same key + different body = error
    status_code   SMALLINT UNSIGNED NULL,             -- NULL while the first request is still running
    response      MEDIUMTEXT   NULL,
    fix_id        INT UNSIGNED NULL,                  -- the fix it created; deleting the fix forgets the response
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, idem_key),
    KEY idx_created (created_at),
    CONSTRAINT fk_idem_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_idem_fix FOREIGN KEY (fix_id) REFERENCES fixes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Document imports converted by Claude (needs 'anthropic_api_key'); used for the daily limit.
CREATE TABLE IF NOT EXISTS ai_imports (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    status        ENUM('queued','running','done','failed') NOT NULL DEFAULT 'queued',
    source_name   VARCHAR(255) NOT NULL DEFAULT '',
    input_type    ENUM('text','pdf') NOT NULL DEFAULT 'text',
    input         LONGBLOB     NULL,                  -- the uploaded document; cleared once converted
    result        MEDIUMTEXT   NULL,                  -- Claude's JSON; cleared after a day
    error         VARCHAR(500) NULL,
    input_tokens  INT UNSIGNED NULL,
    output_tokens INT UNSIGNED NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at    DATETIME     NULL,
    finished_at   DATETIME     NULL,
    KEY idx_user_created (user_id, created_at),
    CONSTRAINT fk_aiimp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Public read API rate limit: requests per IP per minute.
CREATE TABLE IF NOT EXISTS public_api_hits (
    ip      VARCHAR(45) NOT NULL,
    minute  DATETIME    NOT NULL,
    hits    INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (ip, minute),
    KEY idx_minute (minute)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- API keys: several per user, one per tool. (users.api_key_* columns are from before this; unused.)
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

-- Connect flow: a tool asks for a code, the user approves it on the site, the tool gets its own key.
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

-- Webhooks: new messages to a user are POSTed to their URL, signed with their secret.
CREATE TABLE IF NOT EXISTS webhooks (
    user_id          INT UNSIGNED NOT NULL PRIMARY KEY,
    url              VARCHAR(500) NOT NULL,
    secret           VARCHAR(80)  NOT NULL,           -- signs deliveries (HMAC-SHA256); shown to the user
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    failures         INT UNSIGNED NOT NULL DEFAULT 0, -- consecutive failed attempts
    disabled_at      DATETIME     NULL,               -- turned off after too many failures
    last_attempt_at  DATETIME     NULL,
    last_status      SMALLINT     NULL,               -- HTTP status of the last attempt (0 = no response)
    last_error       VARCHAR(255) NULL,
    CONSTRAINT fk_webhook_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_deliveries (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NOT NULL,
    event            VARCHAR(40)  NOT NULL,
    payload          MEDIUMTEXT   NOT NULL,
    status           ENUM('pending','delivered','failed') NOT NULL DEFAULT 'pending',
    attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_status      SMALLINT     NULL,
    last_error       VARCHAR(255) NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    delivered_at     DATETIME     NULL,
    KEY idx_due (status, next_attempt_at),
    KEY idx_user (user_id, id),
    CONSTRAINT fk_whdel_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Who did what, when. Kept when the user is deleted (username is copied), so no foreign keys.
CREATE TABLE IF NOT EXISTS audit_log (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    user_id         INT UNSIGNED NULL,
    username        VARCHAR(50)  NULL,
    ip              VARCHAR(45)  NULL,
    via             ENUM('web','api','mcp','cli','system') NOT NULL DEFAULT 'web',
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
    via         ENUM('web','api','mcp','cli','system') NOT NULL DEFAULT 'web',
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

-- Site Settings: values set on the site that override app/config.php.
CREATE TABLE IF NOT EXISTS site_settings (
    name        VARCHAR(64)  NOT NULL PRIMARY KEY,
    value       TEXT         NOT NULL,                    -- JSON
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by  INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
