-- Record changes made through the MCP server (AI assistants) separately from the REST API.
ALTER TABLE audit_log     MODIFY COLUMN via ENUM('web','api','mcp','cli','system') NOT NULL DEFAULT 'web';
ALTER TABLE fix_revisions MODIFY COLUMN via ENUM('web','api','mcp','cli','system') NOT NULL DEFAULT 'web';
