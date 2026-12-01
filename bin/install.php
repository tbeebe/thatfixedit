<?php
declare(strict_types=1);
/*
 * Sets up a new That Fixed It instance in this checkout:
 *   1. checks PHP and the files
 *   2. asks for the site and database settings and tests the connection
 *      (optionally creating the database and its user with a MariaDB admin account)
 *   3. loads the schema and marks every migration as applied
 *   4. creates the first admin account
 *   5. writes app/config.php (mode 640, group www-data)
 *   6. prints an Apache vhost to use
 *
 * Interactive by default. Every answer can also be given as an option for scripted installs;
 * passwords come from environment variables so they don't end up in shell history:
 *   TFI_DB_PASS, TFI_ADMIN_PASS, TFI_DB_ADMIN_PASS, TFI_ANTHROPIC_KEY (optional: turns on document import)
 *
 * It refuses to touch an existing install (app/config.php present, or a database that
 * already has tables). For updates use: php bin/migrate.php
 */

require __DIR__ . '/_lib.php';

$opts = cli_opts($argv);
if (isset($opts['help'])) {
    out(<<<TXT
    Usage: php bin/install.php [options]

    Site
      --url=https://example.org     Public address (no trailing slash)
      --name="That Fixed It"        Site name
      --env=production|test         test = staging: noindex everywhere, banner shown
      --proxies=10.0.0.5,10.0.0.6   Reverse proxies in front of Apache (blank if none)
    Database
      --db-host=localhost  --db-socket=/run/mysqld/mysqld.sock  (socket overrides host)
      --db-name=thatfixedit  --db-user=thatfixedit              password: TFI_DB_PASS
      --create-db                   Create the database and user first, using a MariaDB
                                    admin account (--db-admin-user=root, TFI_DB_ADMIN_PASS;
                                    as root with unix-socket auth, leave the password empty)
    First admin
      --admin-user=alice  --admin-name="Alice"                  password: TFI_ADMIN_PASS
      --admin-email=alice@example.com                         (optional)
    Other
      --yes                         Don't ask: use options/defaults, fail if something is missing
      --skip-apache-check           Don't look for mod_rewrite
    TXT);
    exit(0);
}

$auto = isset($opts['yes']);
if (!$auto && !interactive()) {
    fail('No terminal. Run interactively, or give every setting as an option with --yes (see --help).');
}

/** An option value, or ask for it (or use the default with --yes). */
$get = function (string $opt, string $q, string $default = '', ?callable $check = null) use ($opts, $auto): string {
    if (isset($opts[$opt]) && $opts[$opt] !== true) {
        $v = trim((string)$opts[$opt]);
        if ($check && ($err = $check($v)) !== null) {
            fail("--$opt: $err");
        }
        return $v;
    }
    if ($auto) {
        if ($check && ($err = $check($default)) !== null) {
            fail("--$opt is required with --yes ($err)");
        }
        return $default;
    }
    return ask($q, $default, $check);
};
$secret = function (string $env, string $q, bool $confirmIt = false, int $min = 0) use ($auto): string {
    $v = getenv($env);
    if ($v !== false && $v !== '') {
        if (strlen($v) < $min) {
            fail("$env must be at least $min characters.");
        }
        return $v;
    }
    if ($auto) {
        if ($min > 0) {
            fail("Set $env (required with --yes).");
        }
        return '';
    }
    while (true) {
        $v = ask_secret($q);
        if (strlen($v) < $min) {
            out("    Must be at least $min characters.");
            continue;
        }
        if ($confirmIt && $v !== ask_secret('Again, to confirm')) {
            out("    They don't match. Try again.");
            continue;
        }
        return $v;
    }
};

out(c('1', 'That Fixed It: new instance setup'));
out('Install directory: ' . realpath(TFI_ROOT));

/* ---------- 1. requirements ---------- */
step('1. Checking requirements');
$problems = [];
if (PHP_VERSION_ID < 80100) {
    $problems[] = 'PHP 8.1 or newer is required (this is ' . PHP_VERSION . ').';
} else {
    ok('PHP ' . PHP_VERSION);
}
foreach (['pdo_mysql' => 'database access', 'iconv' => 'text normalization', 'json' => 'API', 'session' => 'logins', 'hash' => 'API keys', 'zip' => 'Word (.docx) uploads', 'openssl' => 'HTTPS calls to the Claude API'] as $ext => $why) {
    if (extension_loaded($ext)) {
        ok("$ext extension");
    } else {
        $problems[] = "PHP extension '$ext' is missing (needed for $why). On Debian/Ubuntu: apt install php-" . match ($ext) { 'pdo_mysql' => 'mysql', 'openssl', 'hash', 'json' => 'common', default => $ext };
    }
}
foreach (['.htaccess', 'index.php', 'sql/schema.sql', 'app/bootstrap.php'] as $f) {
    if (!is_file(TFI_ROOT . "/$f")) {
        $problems[] = "$f is missing. Run this from a complete checkout of the repository.";
    }
}
if (is_file(TFI_ROOT . '/app/config.php')) {
    fail("app/config.php already exists, so this instance is already set up.\n"
        . "To update its database after a git pull, run: php bin/migrate.php\n"
        . "To start over, move app/config.php aside first (and use an empty database).");
}
if (!is_writable(TFI_ROOT . '/app')) {
    $problems[] = 'app/ is not writable by ' . get_current_user() . ", so app/config.php can't be written. Run as the checkout's owner (or with sudo).";
}
if ($problems) {
    fail("Can't continue:\n  - " . implode("\n  - ", $problems));
}
ok('Files present, app/ writable');

/* ---------- 2. settings ---------- */
step('2. Site settings');
$url = rtrim($get('url', 'Public URL of the site (e.g. https://fixes.example.org)', '', function ($v) {
    $v = rtrim($v, '/');
    if (!preg_match('#^https?://[a-z0-9.-]+(:\d+)?(/[^\s]*)?$#i', $v)) {
        return 'Enter a full URL starting with https:// (or http://).';
    }
    return null;
}), '/');
$host = (string)parse_url($url, PHP_URL_HOST);
$name = $get('name', 'Site name', 'That Fixed It', fn($v) => $v === '' ? 'Required.' : null);
$env = $get('env', 'Environment: production, or test for a staging copy', str_starts_with($host, 'test.') || str_starts_with($host, 'staging.') ? 'test' : 'production',
    fn($v) => in_array($v, ['production', 'test'], true) ? null : 'Type production or test.');
$proxyRaw = $get('proxies', 'IPs of reverse proxies in front of Apache, comma-separated (blank if Apache faces the internet)', '', function ($v) {
    foreach (array_filter(array_map('trim', explode(',', $v))) as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return "'$ip' isn't an IP address.";
        }
    }
    return null;
});
$proxies = array_values(array_filter(array_map('trim', explode(',', $proxyRaw))));

step('3. Database');
$ident = fn($v) => preg_match('/^[A-Za-z0-9_]{1,64}$/', $v) ? null : 'Letters, digits and underscores only.';
$db = [];
$db['socket'] = $get('db-socket', 'MariaDB socket path (blank to connect by host)', '', fn($v) => $v === '' || str_starts_with($v, '/') ? null : 'Give an absolute path, or leave blank.');
$db['host'] = $db['socket'] === '' ? $get('db-host', 'MariaDB host', 'localhost', fn($v) => $v === '' ? 'Required.' : null) : 'localhost';
$defaultName = preg_replace('/[^a-z0-9]+/', '', strtolower(explode('.', $host)[0] === 'www' ? explode('.', $host)[1] ?? 'tfi' : str_replace('.', '', $host))) ?: 'thatfixedit';
$defaultName = substr($defaultName, 0, 40);
$db['name'] = $get('db-name', 'Database name', $defaultName, $ident);
$db['user'] = $get('db-user', 'Database user', substr($db['name'] . 'user', 0, 32), $ident);
$db['pass'] = $secret('TFI_DB_PASS', "Password for {$db['user']} (it will be created with this password if you use the admin option)");

$pdo = null;
$createdDb = false;
try {
    $pdo = db_connect($db);
    ok("Connected to {$db['name']} as {$db['user']}");
} catch (PDOException $e) {
    $why = $e->getMessage();
    warn("Can't connect as {$db['user']}: $why");
    $hostPart = ($db['socket'] !== '' || in_array($db['host'], ['localhost', '127.0.0.1', '::1'], true)) ? 'localhost' : '%';
    $createSql = "CREATE DATABASE `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
        . "CREATE USER '{$db['user']}'@'$hostPart' IDENTIFIED BY '<password>';\n"
        . "GRANT ALL PRIVILEGES ON `{$db['name']}`.* TO '{$db['user']}'@'$hostPart';";
    $create = isset($opts['create-db']) || (!$auto && confirm('Create the database and user now, using a MariaDB admin account?'));
    if (!$create) {
        fail("Create the database and user first, e.g. with: sudo mariadb\n\n$createSql\n\nthen run this again.");
    }
    $adminUser = $get('db-admin-user', 'MariaDB admin user', 'root', fn($v) => $v === '' ? 'Required.' : null);
    $adminPass = $secret('TFI_DB_ADMIN_PASS', "Password for $adminUser (blank for unix-socket auth, e.g. root under sudo)");
    try {
        $admin = db_connect(['socket' => $db['socket'], 'host' => $db['host'], 'user' => $adminUser, 'pass' => $adminPass], false);
        $admin->exec("CREATE DATABASE IF NOT EXISTS `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $admin->exec("CREATE USER IF NOT EXISTS " . $admin->quote($db['user']) . "@" . $admin->quote($hostPart) . " IDENTIFIED BY " . $admin->quote($db['pass']));
        $admin->exec("GRANT ALL PRIVILEGES ON `{$db['name']}`.* TO " . $admin->quote($db['user']) . "@" . $admin->quote($hostPart));
        $admin = null;
        $createdDb = true;
        ok("Created database {$db['name']} and user {$db['user']}@$hostPart");
        $pdo = db_connect($db);
        ok("Connected to {$db['name']} as {$db['user']}");
    } catch (PDOException $e2) {
        fail("Couldn't create them as $adminUser: {$e2->getMessage()}\n\nCreate them by hand instead (sudo mariadb):\n\n$createSql");
    }
}

$version = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
if (preg_match('/^(\d+)\.(\d+)/', $version, $v) && stripos($version, 'mariadb') !== false && ((int)$v[1] < 10 || ((int)$v[1] === 10 && (int)$v[2] < 6))) {
    fail("MariaDB 10.6 or newer is required (this server is $version).");
}
ok("Server version $version");
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
if ($tables) {
    fail("The database {$db['name']} isn't empty (" . count($tables) . " tables: " . implode(', ', array_slice($tables, 0, 6)) . (count($tables) > 6 ? ', …' : '') . ").\n"
        . "Use a new, empty database. If this is an existing That Fixed It database, set up app/config.php\n"
        . "for it by hand (see app/config.sample.php) and run php bin/migrate.php.");
}
ok('Database is empty');

/* ---------- 4. admin account details (asked before any changes are made) ---------- */
step('4. First admin account');
$adminUsername = strtolower($get('admin-user', 'Admin username', '', fn($v) => preg_match('/^[a-z0-9_.-]{3,50}$/i', $v) ? null : '3-50 characters: letters, digits, . _ -'));
$adminDisplay = $get('admin-name', 'Display name (shown as the author of their fixes)', $adminUsername, fn($v) => $v === '' ? 'Required.' : null);
$adminEmail = strtolower($get('admin-email', 'Admin email (optional, not shown publicly)', '', fn($v) => $v === '' || filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'That doesn\'t look like an email address.'));
$adminPassword = $secret('TFI_ADMIN_PASS', 'Admin password (10+ characters)', true, 10);

if (!$auto) {
    out("\n  Ready to set up:");
    out("    Site      $name  $url  ($env)");
    out("    Proxies   " . ($proxies ? implode(', ', $proxies) : 'none'));
    out("    Database  {$db['name']} as {$db['user']} via " . ($db['socket'] !== '' ? $db['socket'] : $db['host']));
    out("    Admin     $adminUsername ($adminDisplay)" . ($adminEmail !== '' ? " <$adminEmail>" : ''));
    if (!confirm('Go ahead?', true)) {
        fail('Cancelled. Nothing was changed' . ($createdDb ? ' (apart from creating the database and user)' : '') . '.', 0);
    }
}

/* ---------- 5. schema, migrations, admin ---------- */
step('5. Creating tables');
try {
    $n = run_sql_file($pdo, TFI_ROOT . '/sql/schema.sql');
    ok("Loaded sql/schema.sql ($n statements)");
    ensure_migrations_table($pdo);
    foreach (migration_files() as $f => $path) {
        record_migration($pdo, $f, $path, 'install'); // schema.sql already includes every migration
    }
    ok('Marked ' . count(migration_files()) . ' migrations as applied (the schema already includes them)');
    $pdo->prepare('INSERT INTO users (username, display_name, email, password_hash, is_admin) VALUES (?, ?, ?, ?, 1)')
        ->execute([$adminUsername, $adminDisplay, $adminEmail !== '' ? $adminEmail : null, password_hash($adminPassword, PASSWORD_DEFAULT)]);
    ok("Created admin account '$adminUsername'");
} catch (Throwable $e) {
    fail($e->getMessage() . "\n\nThe database may be partly set up. Empty it (drop its tables) before running this again.");
}

/* ---------- 6. config ---------- */
step('6. Writing app/config.php');
$x = fn($v) => var_export($v, true);
$config = "<?php\n"
    . "// Written by bin/install.php on " . date('Y-m-d H:i') . ". See app/config.sample.php for what each setting does.\n"
    . "// app/ is blocked from the web by .htaccess.\n"
    . "return [\n"
    . "    'site_name' => {$x($name)},\n"
    . "    'tagline'   => 'Real technical fixes, worked out with AI, shared for everyone.',\n"
    . "    'base_url'  => {$x($url)},   // no trailing slash\n\n"
    . "    // 'production' or 'test'. 'test' = staging: every page noindex, robots.txt\n"
    . "    // disallows everything, and a \"Test site\" banner is shown.\n"
    . "    'environment' => {$x($env)},\n\n"
    . "    // true = only logged-in users can read (private library); false = anyone can read (public site).\n"
    . "    'auth_only' => true,\n"
    . "    // Sign-up: 'off' (admins add accounts), 'open', 'approval' (an admin approves each) or 'code' (needs signup_code).\n"
    . "    'signup_mode' => 'off',\n"
    . "    'signup_code' => '',\n\n"
    . "    'db' => [\n"
    . "        'host'    => {$x($db['host'])},\n"
    . "        'socket'  => {$x($db['socket'])},\n"
    . "        'name'    => {$x($db['name'])},\n"
    . "        'user'    => {$x($db['user'])},\n"
    . "        'pass'    => {$x($db['pass'])},\n"
    . "    ],\n\n"
    . "    // Reverse proxies (e.g. the box in front of Apache) whose X-Forwarded-Proto /\n"
    . "    // CF-Connecting-IP headers we trust. Leave empty if Apache faces the internet.\n"
    . "    'trusted_proxies' => " . ($proxies ? '[' . implode(', ', array_map($x, $proxies)) . ']' : '[]') . ",\n\n"
    . "    'per_page'           => 20,\n"
    . "    'login_max_attempts' => 8,     // failures per IP or username...\n"
    . "    'login_window_min'   => 15,    // ...within this many minutes\n\n"
    . "    // Optional: an Anthropic API key turns on document import (Claude converts an uploaded email\n"
    . "    // or document into a draft) for the accounts an admin allows on /admin/users.\n"
    . "    'anthropic_api_key'     => {$x((string)getenv('TFI_ANTHROPIC_KEY'))},\n"
    . "    'ai_import_daily_limit' => 50,   // conversions per user per 24 hours\n\n"
    . "    // Internal copies only: true keeps names, contact details and customer names in imports.\n"
    . "    // Leave false on a public site. See app/config.sample.php.\n"
    . "    'show_info' => false,\n"
    . "];\n";
$target = TFI_ROOT . '/app/config.php';
$tmp = $target . '.tmp' . getmypid();
$old = umask(0027);
$wrote = file_put_contents($tmp, $config) !== false && chmod($tmp, 0640) && rename($tmp, $target);
umask($old);
if (!$wrote) {
    @unlink($tmp);
    fail("Couldn't write app/config.php. The database is set up; create the config by hand from app/config.sample.php.");
}
ok('Written (mode 640)');
if (@chgrp($target, 'www-data')) {
    ok('Group set to www-data, so Apache can read it');
} else {
    warn("Couldn't set the group to www-data. Run: sudo chgrp www-data " . realpath($target));
}

/* ---------- 7. Apache ---------- */
step('7. Apache');
$root = realpath(TFI_ROOT);
if (!isset($opts['skip-apache-check'])) {
    $mods = (string)@shell_exec('apache2ctl -M 2>/dev/null || apachectl -M 2>/dev/null');
    if ($mods === '') {
        warn("Couldn't check Apache modules here. Make sure mod_rewrite is enabled (sudo a2enmod rewrite).");
    } elseif (str_contains($mods, 'rewrite_module')) {
        ok('mod_rewrite is enabled');
    } else {
        warn('mod_rewrite is NOT enabled. Run: sudo a2enmod rewrite && sudo systemctl reload apache2');
    }
}
$https = str_starts_with($url, 'https://');
out("\n  Add a virtual host for $host, e.g. /etc/apache2/sites-available/$host.conf:\n");
out("    <VirtualHost *:80>");
out("        ServerName $host");
out("        DocumentRoot $root");
out("        <Directory $root>");
out("            AllowOverride All");
out("            Require all granted");
out("        </Directory>");
out("        ErrorLog \${APACHE_LOG_DIR}/$host-error.log");
out("        CustomLog \${APACHE_LOG_DIR}/$host-access.log combined");
out("    </VirtualHost>\n");
out("  Then: sudo a2ensite $host && sudo systemctl reload apache2");
if ($https && !$proxies) {
    out("  For HTTPS directly on this server: sudo certbot --apache -d $host");
} elseif ($https) {
    out("  HTTPS is handled by your proxy. Don't add an HTTP-to-HTTPS redirect in Apache (it would loop).");
}

/* ---------- done ---------- */
step('Done');
out("  Open $url, log in as '$adminUsername', and add contributors under Users.");
if ($env === 'test') {
    out('  This is a test instance: every page is noindex and shows a "Test site" banner.');
}
out("  To update later: git pull && php bin/migrate.php");
out('');
