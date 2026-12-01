-- Sign-up with admin approval: accounts people create themselves wait here until an admin approves them.
ALTER TABLE users ADD COLUMN IF NOT EXISTS approved TINYINT(1) NOT NULL DEFAULT 1 AFTER allow_ai_import;
