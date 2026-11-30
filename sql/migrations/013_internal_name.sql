-- Internal name: an optional label (customer, project, ticket) used only on internal copies
-- ('show_info' => true in app/config.php). Hidden everywhere when show_info is off.
ALTER TABLE fixes
    ADD COLUMN IF NOT EXISTS internal_name VARCHAR(200) NULL AFTER title;
