# That Fixed It

Source for [thatfixedit.info](https://thatfixedit.info): a searchable, public library of technical fixes, each worked out in a conversation with Claude and shared by the person who asked.

Plain PHP 8 + MariaDB + Apache. No framework, no build step.

## Setup

1. Create a MariaDB database and user, then load the schema:
   ```sh
   mariadb -u <user> -p <database> < sql/schema.sql
   ```
2. Copy the config and fill in your DB credentials and site URL:
   ```sh
   cp app/config.sample.php app/config.php
   chgrp www-data app/config.php && chmod 640 app/config.php
   ```
   If Apache sits behind a reverse proxy (e.g. Cloudflare → proxy → Apache over HTTP), list the proxy's IP in `trusted_proxies`, so real visitor IPs and HTTPS are detected correctly.
3. Point the Apache vhost `DocumentRoot` at this directory with `AllowOverride All` and `mod_rewrite` enabled. `.htaccess` routes everything through `index.php` and blocks `app/`, `sql/` and `bin/`.
4. Create the first admin:
   ```sh
   php bin/create-user.php <username> "Display Name" --admin
   ```
   Add more contributors from `/admin/users`.

## Upgrading an existing install

Apply any new files in `sql/migrations/` in order (they are safe to re-run):
```sh
mariadb -u <user> -p <database> < sql/migrations/001_api_keys.sql
mariadb -u <user> -p <database> < sql/migrations/002_api_default_status.sql
```

## API

Each user can generate an API key on their **Account** page. Reissuing creates a new key and immediately invalidates the old one. Admins can revoke any user's key from `/admin/users`. Only a SHA-256 hash of the key is stored; the key itself is shown once, when issued.

Send it as `Authorization: Bearer <key>` (or `X-API-Key: <key>`).

| Endpoint | Description |
|---|---|
| `GET /api/me` | Returns the key owner's username and `default_status` — use to test a key |
| `POST /api/fixes` | Create a fix from JSON (see below). Returns the new page's URL |

```json
{
  "title": "How do I change the driver for an AIX 7.2 print queue?",
  "summary": "What fixed it (Markdown)",
  "tags": ["AIX", "printing"],
  "status": "draft",
  "ack_sensitive": false,
  "messages": [
    {"role": "user", "content": "..."},
    {"role": "assistant", "content": "..."}
  ]
}
```

Only `title`, `summary` and at least one user + one assistant message are required. `role` may be `user` or `assistant` (`claude` is accepted too).

Returns `201`, a `Location` header with the new page's URL, and:
```json
{
  "id": 12,
  "url": "https://thatfixedit.info/fix/12-how-do-i-change-the-driver-for-an-aix-7-2-print-queue",
  "edit_url": "https://thatfixedit.info/fix/12/edit",
  "status": "draft",
  "message": "Saved as draft: https://... Your account saves API submissions as drafts. ...",
  "draft_reason": "Your account saves API submissions as drafts. Review and publish it on the site.",
  "warnings": []
}
```

**Draft vs. live** is controlled per user on the Account page ("Save as a draft", the default, or "Publish automatically"):

| Account setting | Request | Result |
|---|---|---|
| Save as a draft | anything | `draft` (a client can't skip the review step) |
| Publish automatically | no `status` / `"published"` | `published` |
| Publish automatically | `"status": "draft"` | `draft` |
| Publish automatically | private-info scan finds something | `draft` + `warnings`, unless `"ack_sensitive": true` |

Errors return JSON `{"error": "...", "errors": [...]}` with `401` (missing/invalid key), `415` (not JSON), `422` (validation) or `429` (too many bad keys). Draft URLs are only viewable by their owner (and admins) while logged in.

## Layout

| Path | Purpose |
|---|---|
| `index.php` | Front controller and route table |
| `app/controllers.php` | Request handlers |
| `app/api.php` | JSON API (API-key auth) |
| `app/models.php` | Database queries (fixes, tags, search) |
| `app/markdown.php` | Safe Markdown renderer (no raw HTML) |
| `app/helpers.php` | DB, escaping, auth, CSRF, private-info scan |
| `app/views/` | Templates |
| `assets/` | CSS, JS, favicon |
| `sql/schema.sql` | Database schema (fresh installs) |
| `sql/migrations/` | Schema changes for existing installs |
| `bin/create-user.php` | CLI user creation |
