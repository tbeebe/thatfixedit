-- "Originally published at": the canonical source URL when a fix was first published elsewhere.
-- Shown as a credit link on the page and emitted as rel="canonical" so search engines credit the
-- original rather than treating this copy as duplicate content.
ALTER TABLE fixes ADD COLUMN source_url VARCHAR(500) NULL AFTER source_ref;
