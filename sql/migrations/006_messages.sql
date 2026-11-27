-- Messages from admins (mostly automated) to users: held / approved / not approved / removed notices and notes.
CREATE TABLE IF NOT EXISTS user_messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,                 -- recipient
    sender_id   INT UNSIGNED NULL,                     -- admin who acted; NULL = the site itself
    fix_id      INT UNSIGNED NULL,
    kind        ENUM('held','approved','rejected','removed','published','unpublished','note') NOT NULL,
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

-- The reason an admin gave when deciding a review item
ALTER TABLE moderation_flags ADD COLUMN IF NOT EXISTS admin_note TEXT NULL AFTER status;
