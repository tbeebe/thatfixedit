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

## Layout

| Path | Purpose |
|---|---|
| `index.php` | Front controller and route table |
| `app/controllers.php` | Request handlers |
| `app/models.php` | Database queries (fixes, tags, search) |
| `app/markdown.php` | Safe Markdown renderer (no raw HTML) |
| `app/helpers.php` | DB, escaping, auth, CSRF, private-info scan |
| `app/views/` | Templates |
| `assets/` | CSS, JS, favicon |
| `sql/schema.sql` | Database schema |
| `bin/create-user.php` | CLI user creation |
