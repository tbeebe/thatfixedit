# That Fixed It

Source for [thatfixedit.info](https://thatfixedit.info): a searchable, public library of technical fixes, each worked out in a conversation with Claude or another AI assistant and shared by the person who asked. Each fix records which AI was used.

Plain PHP 8 + MariaDB + Apache. No framework, no build step.

## Setup

Needs PHP 8.1+ (with `pdo_mysql`, `iconv`, `zip` and `openssl`), MariaDB 10.6+ and Apache with `mod_rewrite`.

```sh
git clone git@github.com:tbeebe/thatfixedit.git /var/www/example.org
cd /var/www/example.org
php bin/install.php
```

The installer:
- checks PHP and the files, then asks for the site URL, production or test, any reverse proxies, and the database details;
- tests the connection, and can create the database and its user with a MariaDB admin account (`sudo php bin/install.php` lets root use socket auth);
- loads the schema, creates the first admin, and writes `app/config.php` (mode 640, group `www-data`);
- prints an Apache virtual host to use (`DocumentRoot` = this directory, `AllowOverride All`).

It refuses to run if `app/config.php` exists or the database already has tables, so it can't overwrite a live site.
For scripted installs, every answer can be given as an option, with passwords in `TFI_DB_PASS` / `TFI_ADMIN_PASS`:

```sh
TFI_DB_PASS=... TFI_ADMIN_PASS=... php bin/install.php --yes --url=https://example.org \
  --db-name=example --db-user=example --admin-user=alice --admin-name="Alice"
```

`php bin/install.php --help` lists the options. If Apache sits behind a reverse proxy (e.g. Cloudflare → proxy → Apache over HTTP),
give the proxy's IP when asked (`trusted_proxies`), and don't add an HTTP-to-HTTPS redirect in Apache. More users can be added at
`/admin/users`, or with `php bin/create-user.php <username> "Display Name" [--admin] [--email=user@example.com]`.
Accounts can have an email address (optional, never shown publicly): users set it on their Account page, admins on the Users page.

## Staging / test install

Set `'environment' => 'test'` in that install's `app/config.php` (with its own database and `base_url`). Every page is then marked noindex, robots.txt disallows everything, and a "Test site" banner is shown. Deploy with `git pull && php bin/migrate.php`; the install's own `app/config.php` is git-ignored and kept.

## Test data

Mark an account as a test account on `/admin/users` and its fixes are labelled "Test data", marked noindex and left out of the sitemap. Load test content into such an account through the API, and clean up by deleting that account's fixes. Data-import tools are deliberately kept out of this repo.

## Document import with Claude (optional)

Contributors can upload an email thread, support ticket, chat transcript, notes or an article they wrote and have Claude turn it
into a draft: title, summary, tags, and the conversation as turns (or, for an article, the article itself), with names, email addresses, IPs, hostnames, phone numbers and similar
details replaced by placeholders. The editor opens pre-filled and nothing is saved until the contributor saves it, so the
private-info scan, hate-speech filter and draft/publish rules all still apply.

- **Turn it on:** put an Anthropic API key in `app/config.php` (`'anthropic_api_key' => 'sk-ant-...'`). With no key, nothing about it appears anywhere.
- **Choose who can use it:** on `/admin/users`, click **Allow AI scanned uploads** for each account (admins too). Only admins can change this.
- **Limit:** 50 conversions per user per 24 hours (`ai_import_daily_limit`). The site owner pays for API use; a typical email thread costs a few cents.
- **Files:** `.eml`, `.pdf`, `.docx`, `.txt`, `.md`, `.html` or pasted text, up to 10 MB or PHP's `upload_max_filesize`, whichever is lower. Outlook `.msg` isn't supported: save as `.eml` or print to PDF.
- **Privacy:** the document is sent to Anthropic. The upload is deleted once it's converted, and the result after a day. Usage (tokens per conversion) stays in the `ai_imports` table for 90 days.
- **Model:** `claude-opus-5-5` by default (`ai_import_model`).
- **Internal copies:** `'show_info' => true` keeps people's names, contact details and customer/project names in imports, and stops the private-info scan flagging email addresses and phone numbers (secrets are still removed and flagged). It also adds an optional **Internal name** field (customer, project or ticket) to the editor, the page, lists, search and the API, which the import fills in. `'true'` (a string) works too. It's off by default; never turn it on for a public site. `/admin/users` shows a warning while it's on, and an internal name set on an internal copy is hidden, but kept, if the setting is turned off.

## Audit log, analytics and recognition

- **Audit log** (`/admin/audit`, admins): logins and failed logins; fixes created, edited (which fields), published, unpublished,
  restored and deleted; moderation and report decisions; user administration; API keys, connected tools, webhooks and document
  imports. Filter by user, action, fix, date, web/API/CLI or text, and export as CSV. Kept for `audit_retention_days` (default 365).
- **Version history:** every save of a fix is kept. The author and admins see **History** on the fix page, compare versions and
  restore one; admins can delete a version for good (e.g. one that held a password).
- **This worked for me:** readers with an account confirm a fix worked, with an optional note on where they tried it. Counts show on
  pages, in lists and in the APIs.
- **Analytics** (`/admin/analytics`): views (once per visitor per fix per day, not counting authors or crawlers), code downloads,
  confirmations, searches and the searches that found nothing, top fixes and contributors, and fixes nobody reads. Contributors see
  views and confirmations for their own fixes on **My fixes**. Searches are kept for `search_log_days` (default 180).
- **Recognition:** `/contributors` ranks people by how many others their fixes helped; each contributor has a profile page. A monthly
  message tells each contributor how their fixes did; add it to cron:

  ```cron
  0 8 1 * *  www-data  php /var/www/example.org/bin/send-recognition.php
  ```
- **Templates:** articles can start from an incident postmortem, runbook or how-to template. Add your own, or remove the built-in
  ones, with `templates` in `app/config.php` (see `app/templates.php`).

## Public or members-only

By default only logged-in users can read the library (`'auth_only' => true`): fix, search, topic and contributor pages send visitors
to log in, search engines are kept out (robots.txt, no sitemap), and the public read API and the MCP server need an API key. Set
`'auth_only' => false` in `app/config.php`, or switch off **Only logged-in users can read** in Site settings, to make it a public
site that anyone can read and search engines can index.

**Self sign-up** is off by default: admins add accounts. In Site settings → **Sign-up** (or `'signup_mode'` in `config.php`) choose:

- **Open sign-up**: anyone can create an account and use it straight away. On a members-only site, that means anyone can read it.
- **Admin approval**: new accounts can't log in until an admin approves them on the Users page (the Admin menu shows how many are waiting).
- **Sign-up code**: people need a code you share internally (`'signup_code'`, at least 6 characters, not case-sensitive).

New accounts are ordinary contributors, sign-ups (and wrong codes) are limited per IP address, and admins get a message about each one.

## Site settings

**Admin → Site settings** (`/admin/settings`) is a front end to `app/config.php`: site name, tagline, fixes per page, the content
licence, internal-copy mode (`show_info`), login limits, the public API rate, document import (Anthropic key, model, daily limit)
and data retention. Values saved there are stored in the database and override `config.php`; **Reset** goes back to the file's
value (or the built-in default), and every change is in the audit log. The web server never writes `config.php`, so the database
login, `base_url`, the environment, trusted proxies and custom templates are changed in the file and shown read-only on the page.

## Keeping the library tidy

Admins have an **Admin** menu (`/admin`) with everything below.

- **Replaced by:** when a newer fix supersedes an old one, set "Replaced by" on the old one (editor or API). Readers are pointed to
  the new one, and the old one ranks lower in search and shows a "Replaced" badge.
- **Comments:** logged-in users can comment on fixes; the author and earlier commenters are notified. Authors edit or delete their
  own comments; admins can delete any.
- **Related fixes** are shown on every fix page, and similar existing fixes are suggested while someone types a new title.
- **Search synonyms** (`/admin/synonyms`): groups of words that should find each other, such as `k8s, kubernetes`.
- **Tags** (`/admin/tags`): rename, merge, delete, and add aliases. Old tag names keep working and old tag links redirect.
- **Fill-in placeholders:** `{{hostname}}` in a code block shows a box readers fill in; Copy uses their values.
- **Handing over:** on `/admin/users`, hand all of someone's fixes to a colleague (also offered when deleting an account), or change
  one fix's owner in the editor.
- **Backups** (`/admin/backup`): download every fix as JSON and Markdown in a ZIP (readable offline during an outage). For regular
  backups, add to cron (this exports content; back up the database with your usual tools too):

  ```cron
  30 2 * * *  www-data  php /var/www/example.org/bin/backup.php --dir=/var/backups/thatfixedit --keep=14
  ```

## Upgrading an existing install

```sh
git pull && php bin/migrate.php
```

`bin/migrate.php` applies any new files in `sql/migrations/` in order and records them in the `schema_migrations` table, so each runs
once. `--status` lists applied and pending migrations; `--dry-run` shows what would run. On an install from before migration tracking,
the first run detects which migrations are already in the database and records them without re-running them.

**Adding a migration:** create the next numbered file in `sql/migrations/` (written to be safe to re-run: `IF NOT EXISTS` etc.) **and**
make the same change in `sql/schema.sql`, which is what new installs load. Never edit a migration that has been applied; add a new one.

## API

Contributors can submit fixes programmatically (e.g. from a Claude skill) with a per-user API key from their **Account** page.

```bash
curl -X POST https://thatfixedit.info/api/fixes \
  -H "Authorization: Bearer $THATFIXEDIT_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"title": "...", "summary": "...", "tags": ["..."], "ai_used": "Claude", "messages": [{"role": "user", "content": "..."}, {"role": "assistant", "content": "..."}]}'
```

The response includes the new page's `url` and whether it was saved as a `draft` or `published` (each user chooses the default on their Account page). Contributors can also list (`GET /api/fixes`), read (`GET /api/fixes/{id}`), update (`PATCH`) and delete (`DELETE`) their own fixes. `ai_used` is set **per fix**, so one contributor can feed the site from several AI tools.

Each tool can have its own key: users create named keys on their Account page, or a tool asks for one and the user approves
it at `/connect` (no copy and paste). Users can also set a **webhook** to be told about reviews and status changes instead of polling;
failed deliveries are retried by `bin/deliver-webhooks.php`, so add it to cron on your server:

```cron
* * * * *  www-data  php /var/www/example.org/bin/deliver-webhooks.php
```

A machine-readable description of the API is served at `/api/openapi.json` (also `docs/openapi.json`).

**AI assistants (MCP):** the site is an MCP server at `/mcp`, so Claude Code, Claude Desktop and other MCP clients can search and read
fixes and, with an API key, save drafts, update their user's fixes and confirm fixes that worked:
`claude mcp add --transport http thatfixedit https://example.org/mcp --header "Authorization: Bearer tfi_..."`.
The Account page shows the exact command. Details: [docs/API.md](docs/API.md#mcp-server).

Anyone can read published fixes as JSON without a key: `GET /api/public/fixes` (search, tag and type filters, `updated_since` for syncing), `GET /api/public/fixes/{id}` and `GET /api/public/tags`, rate-limited to 60 requests per minute per IP (`public_api_per_minute`).

### Importing a folder of scripts

Existing scripts (written by people, or by AI) can be imported one entry per script with `bin/import-scripts.php`. It's a single
PHP file that only talks to the API, so it can be copied to any machine:

```sh
php bin/import-scripts.php ~/ops-scripts --dry-run                      # see what would be imported or skipped
TFI_API_KEY=tfi_... php bin/import-scripts.php ~/ops-scripts --site=https://thatfixedit.info --license=MIT
```

- **What it builds:** the title and description come from each script's header comment, docstring or PowerShell `.SYNOPSIS` help, or from the filename if there's none. Tags come from the language, folder names and well-known tools the script uses. `ai_used` defaults to `Human-written`.
- **What it skips:** binaries, files over 100 KB, empty files, files that aren't a known script type, dot and `node_modules`/`vendor` folders, and files marked confidential or proprietary near the top.
- **What the site does:** every entry goes through the usual private-info scan, hate-speech filter and download checks, and is saved as a draft unless the account publishes API submissions.
- **Re-runs:** running it again on the same folder only updates scripts whose file changed (`source_ref`), keeping edits made on the site.
- **Help:** `--help` lists all options (`--tags`, `--exclude`, `--limit`, `--report=results.json`, …).

**Full reference for client developers: [docs/API.md](docs/API.md)**. It covers authentication, every field, the draft/publish rules, the private-info scan, errors, limits, formatting, and examples in curl, Python and Node.

## Layout

| Path | Purpose |
|---|---|
| `index.php` | Front controller and route table |
| `app/controllers.php` | Request handlers |
| `app/api.php` | JSON API (API-key auth). See [docs/API.md](docs/API.md) |
| `app/public_api.php` | Public read API (no key, rate-limited) and `/api/openapi.json` |
| `app/settings.php` | Site Settings: admin front end to `app/config.php` (overrides in the database) |
| `app/curation.php` | Replaced-by links, comments, related fixes, synonyms, tag tidying, hand-over, backups, admin menu |
| `bin/backup.php` | Content backups to a folder (cron) |
| `app/mcp.php` | MCP server for AI assistants (`/mcp`) |
| `app/audit.php` | Audit log and its admin page |
| `app/revisions.php` | Version history, diffs and restore |
| `app/insights.php` | "This worked for me", analytics, contributors and the monthly recognition message |
| `app/templates.php` | Article templates |
| `bin/send-recognition.php` | Monthly "your fixes helped" messages (cron) |
| `app/connect.php` | Connect flow: a tool asks for a key, the user approves it at `/connect` |
| `app/webhooks.php` | Webhooks: signed delivery of new messages, retries, URL safety checks |
| `bin/deliver-webhooks.php` | Retries failed webhook deliveries (run from cron every minute) |
| `docs/openapi.json` | OpenAPI 3.1 description of the API |
| `bin/import-scripts.php` | Imports a folder of scripts, one entry each, through the API (standalone; runs anywhere) |
| `app/models.php` | Database queries (fixes, tags, search) |
| `app/markdown.php` | Safe Markdown renderer (no raw HTML) |
| `app/helpers.php` | DB, escaping, auth, CSRF, private-info scan |
| `app/moderation.php` | Hate-speech filter (word lists) and the review list |
| `app/messages.php` | Messages from admins to users |
| `app/reports.php` | Reader reports |
| `app/ai_import.php` | Document import: reads emails/PDF/Word files, converts them with Claude (optional) |
| `app/codeblocks.php` | Code block downloads (text-only, allowlisted types) and "review before running" notes |
| `app/views/` | Templates |
| `assets/` | CSS, JS, favicon |
| `sql/schema.sql` | Database schema (fresh installs) |
| `sql/migrations/` | Schema changes for existing installs |
| `bin/install.php` | Sets up a new instance |
| `bin/migrate.php` | Applies new migrations (`git pull && php bin/migrate.php`) |
| `bin/create-user.php` | CLI user creation |
| `docs/API.md` | API reference for third-party developers |

## How this was built

Most of the code in this repository was written by Claude (Anthropic's AI model), using Claude Code, under the direction of the
maintainer, who decided what to build and how it should work. Every commit made this way carries a `Co-Authored-By: Claude` trailer,
so `git log` shows exactly which changes were AI-assisted.

As with any code, review it before you rely on it, especially the security-related parts (login, API keys, the private-info scan
and the moderation filters).

## License

[MIT](LICENSE). You're free to use, modify and redistribute this code, including commercially, as long as the copyright
and license notice in [LICENSE](LICENSE) stays with it.

The MIT license covers the code in this repository. The fixes contributors publish on thatfixedit.info are shared under
[CC BY 4.0](https://creativecommons.org/licenses/by/4.0/): anyone may reuse them, including commercially, with credit to the
contributor and a link to the fix; no permission or notification is needed. Each page, the public API and the page's
structured data say so. On your own install, set `content_license` in `app/config.php` to use a different licence (or `null` for none).
