<?php
declare(strict_types=1);
/*
 * Shared helpers for the command-line tools in bin/ (install.php, migrate.php).
 * bin/ is blocked from the web by .htaccess; these also refuse to run outside the CLI.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const TFI_ROOT = __DIR__ . '/..';
const TFI_MIGRATIONS_DIR = TFI_ROOT . '/sql/migrations';

/**
 * How to tell that a migration is already in a database that predates migration tracking.
 * Each check must return a non-empty result when the migration's changes are present.
 * Only needed for migrations written before bin/migrate.php existed (001-007); later ones
 * are always recorded in schema_migrations when applied.
 */
const TFI_BASELINE_MARKERS = [
    '001_api_keys.sql'           => [['column', 'users', 'api_key_hash']],
    '002_api_default_status.sql' => [['column', 'users', 'api_default_status']],
    '003_ai_used.sql'            => [['column', 'fixes', 'ai_used']],
    '004_test_accounts.sql'      => [['column', 'users', 'is_test_account']],
    '005_moderation.sql'         => [['column', 'fixes', 'moderation'], ['table', 'moderation_flags'], ['table', 'moderation_terms']],
    '006_messages.sql'           => [['table', 'user_messages'], ['column', 'moderation_flags', 'admin_note']],
    '007_reports.sql'            => [['table', 'fix_reports']],
];

/* ---------- output ---------- */

/** ANSI colour only on a terminal, so logs and pipes stay clean. */
function c(string $code, string $s): string
{
    static $tty = null;
    $tty ??= function_exists('stream_isatty') && stream_isatty(STDOUT);
    return $tty ? "\033[{$code}m$s\033[0m" : $s;
}

function out(string $s = ''): void
{
    fwrite(STDOUT, $s . "\n");
}

function step(string $s): void
{
    out("\n" . c('1', "== $s"));
}

function ok(string $s): void
{
    out('  ' . c('32', '✓') . " $s");
}

function warn(string $s): void
{
    out('  ' . c('33', '!') . " $s");
}

function fail(string $s, int $code = 1): never
{
    fwrite(STDERR, "\n" . c('31', 'Error:') . " $s\n");
    exit($code);
}

/* ---------- arguments and prompts ---------- */

/** --key=value and --flag arguments. */
function cli_opts(array $argv): array
{
    $o = [];
    foreach (array_slice($argv, 1) as $a) {
        if (preg_match('/^--([a-z0-9-]+)(?:=(.*))?$/s', $a, $m)) {
            $o[$m[1]] = $m[2] ?? true;
        } else {
            fail("Unexpected argument: $a (use --help)");
        }
    }
    return $o;
}

function interactive(): bool
{
    return function_exists('posix_isatty') ? posix_isatty(STDIN) : (getenv('TERM') !== false);
}

/** Asks a question with a default. $check returns an error message or null. */
function ask(string $q, string $default = '', ?callable $check = null): string
{
    while (true) {
        fwrite(STDOUT, "  $q" . ($default !== '' ? " [$default]" : '') . ': ');
        $line = fgets(STDIN);
        if ($line === false) {
            fail("No input (run interactively, or pass the value as an option; see --help).");
        }
        $v = trim($line);
        if ($v === '') {
            $v = $default;
        }
        $err = $check ? $check($v) : null;
        if ($err === null) {
            return $v;
        }
        out("    $err");
    }
}

function ask_secret(string $q): string
{
    fwrite(STDOUT, "  $q: ");
    $tty = interactive();
    if ($tty) {
        system('stty -echo 2>/dev/null');
    }
    $line = fgets(STDIN);
    if ($tty) {
        system('stty echo 2>/dev/null');
        fwrite(STDOUT, "\n");
    }
    if ($line === false) {
        fail('No input.');
    }
    return rtrim($line, "\r\n");
}

function confirm(string $q, bool $default = false): bool
{
    $a = strtolower(ask($q . ($default ? ' (Y/n)' : ' (y/N)'), '', null));
    return $a === '' ? $default : in_array($a, ['y', 'yes'], true);
}

/* ---------- database ---------- */

function db_connect(array $c, bool $withDb = true): PDO
{
    $dsn = ($c['socket'] ?? '') !== ''
        ? "mysql:unix_socket={$c['socket']}"
        : "mysql:host={$c['host']}";
    if ($withDb) {
        $dsn .= ";dbname={$c['name']}";
    }
    return new PDO($dsn . ';charset=utf8mb4', $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

/**
 * Splits an SQL file into statements on ";" outside quotes and comments.
 * Comments (-- , #, /* *\/) are removed, so a ";" inside one doesn't split anything.
 */
function sql_split(string $sql): array
{
    $out = [];
    $cur = '';
    $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $sql[$i + 1] ?? '';
        if ($ch === '-' && $next === '-' && (($sql[$i + 2] ?? "\n") === ' ' || ($sql[$i + 2] ?? "\n") === "\t" || ($sql[$i + 2] ?? "\n") === "\n")) {
            $i = ($p = strpos($sql, "\n", $i)) === false ? $len : $p - 1;
            continue;
        }
        if ($ch === '#') {
            $i = ($p = strpos($sql, "\n", $i)) === false ? $len : $p - 1;
            continue;
        }
        if ($ch === '/' && $next === '*') {
            $i = ($p = strpos($sql, '*/', $i + 2)) === false ? $len : $p + 1;
            continue;
        }
        if ($ch === "'" || $ch === '"' || $ch === '`') {
            $j = $i + 1;
            while ($j < $len) {
                if ($sql[$j] === '\\' && $ch !== '`') {
                    $j += 2;
                    continue;
                }
                if ($sql[$j] === $ch) {
                    if (($sql[$j + 1] ?? '') === $ch) { // doubled quote
                        $j += 2;
                        continue;
                    }
                    break;
                }
                $j++;
            }
            $cur .= substr($sql, $i, $j - $i + 1);
            $i = $j;
            continue;
        }
        if ($ch === ';') {
            if (trim($cur) !== '') {
                $out[] = trim($cur);
            }
            $cur = '';
            continue;
        }
        $cur .= $ch;
    }
    if (trim($cur) !== '') {
        $out[] = trim($cur);
    }
    return $out;
}

function run_sql_file(PDO $pdo, string $file): int
{
    $stmts = sql_split((string)file_get_contents($file));
    foreach ($stmts as $n => $s) {
        try {
            $pdo->exec($s);
        } catch (PDOException $e) {
            throw new RuntimeException(basename($file) . ', statement ' . ($n + 1) . ": {$e->getMessage()}\n\n    " . preg_replace('/\s+/', ' ', substr($s, 0, 300)), 0, $e);
        }
    }
    return count($stmts);
}

function table_exists(PDO $pdo, string $table): bool
{
    $st = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $st->execute([$table]);
    return (bool)$st->fetchColumn();
}

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $st = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$table, $column]);
    return (bool)$st->fetchColumn();
}

/* ---------- migrations ---------- */

/** filename => full path, in order. */
function migration_files(): array
{
    $files = [];
    foreach (glob(TFI_MIGRATIONS_DIR . '/*.sql') ?: [] as $f) {
        $files[basename($f)] = $f;
    }
    ksort($files, SORT_STRING);
    return $files;
}

function ensure_migrations_table(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        filename    VARCHAR(150) NOT NULL PRIMARY KEY,
        checksum    CHAR(40)     NOT NULL,
        method      ENUM('applied','baseline','install') NOT NULL DEFAULT 'applied',
        applied_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** filename => row */
function applied_migrations(PDO $pdo): array
{
    $rows = [];
    foreach ($pdo->query('SELECT filename, checksum, method, applied_at FROM schema_migrations') as $r) {
        $rows[$r['filename']] = $r;
    }
    return $rows;
}

function record_migration(PDO $pdo, string $filename, string $path, string $method): void
{
    $pdo->prepare('INSERT INTO schema_migrations (filename, checksum, method) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE checksum = VALUES(checksum)')
        ->execute([$filename, sha1_file($path), $method]);
}

/** True when every marker for a pre-tracking migration is present. */
function baseline_present(PDO $pdo, string $filename): bool
{
    foreach (TFI_BASELINE_MARKERS[$filename] ?? [] as $m) {
        $present = $m[0] === 'table' ? table_exists($pdo, $m[1]) : column_exists($pdo, $m[1], $m[2]);
        if (!$present) {
            return false;
        }
    }
    return isset(TFI_BASELINE_MARKERS[$filename]);
}
