<?php
declare(strict_types=1);
/*
 * Applies new database migrations (sql/migrations/*.sql) to this install, in order,
 * and records each one in the schema_migrations table so it's never applied twice.
 *
 *   php bin/migrate.php            apply anything pending
 *   php bin/migrate.php --status   list applied and pending migrations
 *   php bin/migrate.php --dry-run  show what would be applied, change nothing
 *
 * Deploy an update with:  git pull && php bin/migrate.php
 *
 * Installs from before migration tracking existed are detected automatically: migrations
 * whose changes are already in the database are recorded ("baseline") without being run.
 */

require __DIR__ . '/_lib.php';

$opts = cli_opts($argv);
if (isset($opts['help'])) {
    out("Usage: php bin/migrate.php [--status] [--dry-run]");
    exit(0);
}
$statusOnly = isset($opts['status']);
$dry = isset($opts['dry-run']);

$configFile = TFI_ROOT . '/app/config.php';
if (!is_file($configFile)) {
    fail("app/config.php not found. For a new instance run: php bin/install.php");
}
$config = require $configFile;
try {
    $pdo = db_connect($config['db']);
} catch (PDOException $e) {
    fail("Can't connect to the database '{$config['db']['name']}': " . $e->getMessage());
}

out("Database: {$config['db']['name']}  (" . ($config['environment'] ?? 'production') . ", {$config['base_url']})");

// One migrator at a time per database (e.g. two deploys started together)
$lock = 'tfi_migrate_' . $config['db']['name'];
if (!$pdo->query('SELECT GET_LOCK(' . $pdo->quote($lock) . ', 30)')->fetchColumn()) {
    fail('Another migration run is in progress on this database.');
}

$files = migration_files();

// First run on an install that predates tracking: record what's already there.
if (!table_exists($pdo, 'schema_migrations')) {
    if (!table_exists($pdo, 'users')) {
        fail("The database is empty. For a new instance run: php bin/install.php");
    }
    $present = array_filter(array_keys($files), fn($f) => baseline_present($pdo, $f));
    if ($statusOnly) {
        out("\nMigration tracking isn't set up yet. The 'baseline' rows below are already in the database\nand will be recorded (not re-run) on the next php bin/migrate.php.");
    } elseif ($dry) {
        out("\nMigration tracking isn't set up yet. On a real run these would be recorded as already applied:");
        foreach ($present as $f) {
            out("  baseline  $f");
        }
    } else {
        ensure_migrations_table($pdo);
        foreach ($present as $f) {
            record_migration($pdo, $f, $files[$f], 'baseline');
        }
        out("\nSet up migration tracking. Already in the database (recorded, not re-run):");
        foreach ($present as $f) {
            out("  baseline  $f");
        }
    }
    $applied = array_fill_keys($present, ['method' => 'baseline', 'checksum' => null, 'applied_at' => '(on next run)']);
} else {
    $applied = applied_migrations($pdo);
}

$pending = array_diff_key($files, $applied);

if ($statusOnly) {
    out('');
    foreach ($files as $f => $path) {
        if (isset($applied[$f])) {
            $a = $applied[$f];
            $changed = $a['checksum'] && $a['checksum'] !== sha1_file($path) ? '  (file changed since it was applied)' : '';
            out(sprintf('  %-9s %-32s %s%s', $a['method'], $f, $a['applied_at'], $changed));
        } else {
            out(sprintf('  %-9s %s', 'PENDING', $f));
        }
    }
    foreach (array_diff_key($applied, $files) as $f => $a) {
        out(sprintf('  %-9s %-32s (no longer in sql/migrations)', $a['method'], $f));
    }
    out("\n" . count($pending) . ' pending.');
    exit(0);
}

// Warn if an applied migration was edited afterwards (it won't be re-run)
foreach ($applied as $f => $a) {
    if (isset($files[$f]) && $a['checksum'] && $a['checksum'] !== sha1_file($files[$f])) {
        warn("$f was changed after it was applied. Edits to applied migrations are not re-run; add a new migration instead.");
    }
}

if (!$pending) {
    out("\nUp to date. Nothing to apply.");
    exit(0);
}

out('');
foreach ($pending as $f => $path) {
    if ($dry) {
        out("  would apply  $f  (" . count(sql_split((string)file_get_contents($path))) . ' statements)');
        continue;
    }
    try {
        $n = run_sql_file($pdo, $path);
    } catch (RuntimeException $e) {
        fail("Migration failed in " . $e->getMessage() . "\n\n"
            . "Nothing after this point was applied. Statements earlier in the same file may have run\n"
            . "(MariaDB can't roll back schema changes), so migrations should be safe to re-run\n"
            . "(IF NOT EXISTS etc.). Fix the problem and run php bin/migrate.php again.");
    }
    record_migration($pdo, $f, $path, 'applied');
    ok("applied  $f  ($n statement" . ($n === 1 ? '' : 's') . ')');
}
out($dry ? "\nDry run: nothing was changed." : "\nDone. " . count($pending) . ' migration' . (count($pending) === 1 ? '' : 's') . ' applied.');
