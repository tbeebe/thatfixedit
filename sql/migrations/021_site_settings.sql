-- Site Settings (Admin menu): values set on the site override app/config.php. The file itself is
-- never written by the web server; database credentials and other infrastructure stay in it.
CREATE TABLE IF NOT EXISTS site_settings (
    name        VARCHAR(64)  NOT NULL PRIMARY KEY,
    value       TEXT         NOT NULL,                    -- JSON
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by  INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
