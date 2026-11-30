-- Webhooks: each user can set one URL; every new message to them (held, approved, not approved,
-- removed, published, unpublished, admin notes) is POSTed there, signed with the user's secret.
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
