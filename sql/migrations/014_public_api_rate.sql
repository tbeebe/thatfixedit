-- Rate limiting for the public read API (no key): requests per IP per minute.
CREATE TABLE IF NOT EXISTS public_api_hits (
    ip      VARCHAR(45) NOT NULL,
    minute  DATETIME    NOT NULL,
    hits    INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (ip, minute),
    KEY idx_minute (minute)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
