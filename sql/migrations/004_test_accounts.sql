-- Accounts whose fixes are test data: shown with a "Test data" badge, marked noindex,
-- and left out of the sitemap. Delete the account's fixes to clean up.
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS is_test_account TINYINT(1) NOT NULL DEFAULT 0 AFTER is_admin;
