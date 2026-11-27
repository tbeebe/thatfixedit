# That Fixed It

Source for [thatfixedit.info](https://thatfixedit.info): a searchable, public library of technical fixes, each worked out in a conversation with Claude or another AI assistant and shared by the person who asked. Each fix records which AI was used.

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

## Staging / test install

Set `'environment' => 'test'` in that install's `app/config.php` (with its own database and `base_url`). Every page is then marked noindex, robots.txt disallows everything, and a "Test site" banner is shown. Deploy by pulling the repo, keeping the install's own `app/config.php`.

## Test data

Mark an account as a test account on `/admin/users` and its fixes are labelled "Test data", marked noindex and left out of the sitemap. Load test content into such an account through the API, and clean up by deleting that account's fixes. Data-import tools are deliberately kept out of this repo.

## Upgrading an existing install

Apply any new files in `sql/migrations/` in order (they are safe to re-run):
```sh
mariadb -u <user> -p <database> < sql/migrations/001_api_keys.sql
mariadb -u <user> -p <database> < sql/migrations/002_api_default_status.sql
mariadb -u <user> -p <database> < sql/migrations/003_ai_used.sql
mariadb -u <user> -p <database> < sql/migrations/004_test_accounts.sql
mariadb -u <user> -p <database> < sql/migrations/005_moderation.sql
mariadb -u <user> -p <database> < sql/migrations/006_messages.sql
mariadb -u <user> -p <database> < sql/migrations/007_reports.sql
```

## Moderation

Submissions are checked against local slur lists in `app/moderation.php` (profanity is not filtered).
*Block* terms refuse the submission; *review* terms save it as a held draft that an admin must approve.
Admins see both under **Review** (`/admin/review`), where they can also add their own block, review
or allow terms.

## Messages

Users get messages from admins under **Messages** (unread count in the nav). Most are automatic:
held for review, approved, not approved, removed, and published/unpublished by an admin. Admins can
add a note when deciding a review item, and send one-off messages from **Users**. API clients can
read them with `GET /api/messages` (see `docs/API.md`).

## Reader reports

Every published fix has a **Report it** link (Offensive / Incorrect / Dangerous, plus optional details).
Anyone can report; the form is on its own page so fix pages stay cookie-free. Reports are limited to 10
an hour per IP (stored only as a salted hash), and repeats from the same reader update their report.
Admins see them grouped by fix at the top of **Review**, dangerous first, and can keep the fix, ask the
author to update it, unpublish it or delete it. The last three message the author, with an optional note.

## API

Contributors can submit fixes programmatically (e.g. from a Claude skill) with a per-user API key from their **Account** page.

```bash
curl -X POST https://thatfixedit.info/api/fixes \
  -H "Authorization: Bearer $THATFIXEDIT_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"title": "...", "summary": "...", "tags": ["..."], "ai_used": "Claude", "messages": [{"role": "user", "content": "..."}, {"role": "assistant", "content": "..."}]}'
```

The response includes the new page's `url` and whether it was saved as a `draft` or `published` (each user chooses the default on their Account page). `ai_used` is set **per fix**, so one contributor can feed the site from several AI tools.

**Full reference for client developers: [docs/API.md](docs/API.md)**. It covers authentication, every field, the draft/publish rules, the private-info scan, errors, limits, formatting, and examples in curl, Python and Node.

## Layout

| Path | Purpose |
|---|---|
| `index.php` | Front controller and route table |
| `app/controllers.php` | Request handlers |
| `app/api.php` | JSON API (API-key auth). See [docs/API.md](docs/API.md) |
| `app/models.php` | Database queries (fixes, tags, search) |
| `app/markdown.php` | Safe Markdown renderer (no raw HTML) |
| `app/helpers.php` | DB, escaping, auth, CSRF, private-info scan |
| `app/views/` | Templates |
| `assets/` | CSS, JS, favicon |
| `sql/schema.sql` | Database schema (fresh installs) |
| `sql/migrations/` | Schema changes for existing installs |
| `bin/create-user.php` | CLI user creation |
| `docs/API.md` | API reference for third-party developers |
