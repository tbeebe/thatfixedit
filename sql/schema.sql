-- ThatFixedIt schema (MariaDB 10.6+ / InnoDB)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username       VARCHAR(50)  NOT NULL UNIQUE,
    display_name   VARCHAR(100) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    api_key_hash         CHAR(64)    NULL,      -- sha256 of the key; key itself is never stored
    api_key_prefix       VARCHAR(16) NULL,      -- first chars, for display ("tfi_1a2b3c4d…")
    api_key_created_at   DATETIME    NULL,
    api_key_last_used_at DATETIME    NULL,
    api_default_status   ENUM('draft','published') NOT NULL DEFAULT 'draft',  -- what API submissions become
    is_admin       TINYINT(1)   NOT NULL DEFAULT 0,
    is_test_account TINYINT(1)  NOT NULL DEFAULT 0,   -- fixes are test data: noindex, not in sitemap
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at  DATETIME     NULL,
    UNIQUE KEY uq_api_key_hash (api_key_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fixes (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NULL,
    slug          VARCHAR(100) NOT NULL,
    title         VARCHAR(200) NOT NULL,
    summary       TEXT         NOT NULL,           -- "The Fix" (markdown)
    ai_used       VARCHAR(60)  NULL,               -- AI tool used, per fix ("Claude", "ChatGPT"...); NULL = unspecified
    body_text     MEDIUMTEXT   NOT NULL,           -- all message text, for full-text search
    status        ENUM('draft','published') NOT NULL DEFAULT 'draft',
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    published_at  DATETIME     NULL,
    KEY idx_status_pub (status, published_at),
    KEY idx_user (user_id),
    FULLTEXT KEY ft_title (title),
    FULLTEXT KEY ft_all (title, summary, body_text),
    CONSTRAINT fk_fix_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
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
