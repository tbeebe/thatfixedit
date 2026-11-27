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
```

## API

Each user can generate an API key on their **Account** page. Reissuing creates a new key and immediately invalidates the old one. Admins can revoke any user's key from `/admin/users`. Only a SHA-256 hash of the key is stored; the key itself is shown once, when issued.

Send it as `Authorization: Bearer <key>` (or `X-API-Key: <key>`).

| Endpoint | Description |
|---|---|
| `GET /api/me` | Returns the key owner's username — use to test a key |
| `POST /api/fixes` | Create a fix from JSON (see below). Defaults to `draft` |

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

Returns `201` with `id`, `url`, `edit_url` and any private-info `warnings`. Publishing (`"status": "published"`) is refused with `422` if the private-info scan finds something, unless `"ack_sensitive": true` is sent. Failed key attempts are rate-limited per IP.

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
