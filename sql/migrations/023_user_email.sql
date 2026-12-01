-- Email addresses for accounts (optional; never shown publicly). Stored lower-case; one account per address.
ALTER TABLE users ADD COLUMN IF NOT EXISTS email VARCHAR(254) NULL AFTER display_name;
ALTER TABLE users ADD UNIQUE KEY IF NOT EXISTS uq_email (email);
