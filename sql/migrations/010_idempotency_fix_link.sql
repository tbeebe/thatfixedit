-- Link each stored Idempotency-Key response to the fix it created, so deleting the fix also
-- forgets the response: resending the same submission afterwards creates a new fix instead of
-- replaying a link to a page that no longer exists.
ALTER TABLE api_idempotency ADD COLUMN IF NOT EXISTS fix_id INT UNSIGNED NULL AFTER response;
ALTER TABLE api_idempotency ADD CONSTRAINT fk_idem_fix FOREIGN KEY IF NOT EXISTS (fix_id) REFERENCES fixes(id) ON DELETE CASCADE;
