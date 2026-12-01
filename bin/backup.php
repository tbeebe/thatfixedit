<?php
declare(strict_types=1);
/*
 * Writes a ZIP backup of the site's content (every fix as JSON and Markdown, with tags, comments,
 * confirmations and contributors; no passwords or keys) and deletes old ones. Run it from cron:
 *
 *   30 2 * * *  www-data  php /var/www/example.org/bin/backup.php --dir=/var/backups/thatfixedit --keep=14
 *
 * Options: --dir=PATH (required)  --keep=N (backups to keep, default 14)  --published-only  --history
 * This exports content. Back up the database itself (mysqldump) with your usual tools as well.
 */
if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__) . '/app/bootstrap.php';

$opt = ['dir' => '', 'keep' => 14, 'drafts' => true, 'history' => false];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--dir=(.+)$/', $a, $m)) {
        $opt['dir'] = rtrim($m[1], '/');
    } elseif (preg_match('/^--keep=(\d+)$/', $a, $m)) {
        $opt['keep'] = max(1, (int)$m[1]);
    } elseif ($a === '--published-only') {
        $opt['drafts'] = false;
    } elseif ($a === '--history') {
        $opt['history'] = true;
    } else {
        fwrite(STDERR, "Usage: php bin/backup.php --dir=PATH [--keep=14] [--published-only] [--history]\n");
        exit(2);
    }
}
if ($opt['dir'] === '') {
    fwrite(STDERR, "Give the folder to write to: --dir=/var/backups/thatfixedit\n");
    exit(2);
}
if (!is_dir($opt['dir']) && !mkdir($opt['dir'], 0750, true)) {
    fwrite(STDERR, "Can't create {$opt['dir']}\n");
    exit(1);
}
$GLOBALS['audit_via'] = 'cli';
$name = preg_replace('/[^a-z0-9]+/', '-', strtolower((string)config('site_name'))) . '-backup-' . date('Y-m-d-His') . '.zip';
$path = $opt['dir'] . '/' . $name;
$old = umask(0027);
$m = backup_build($path, $opt['drafts'], $opt['history']);
umask($old);
echo "Wrote $path (" . number_format($m['fixes']) . ' fixes, ' . number_format((int)(filesize($path) / 1024)) . " KB)\n";
audit('backup.create', "Wrote a backup to $path ({$m['fixes']} fixes)");

$all = glob($opt['dir'] . '/*-backup-*.zip') ?: [];
rsort($all); // newest first (the date is in the name)
foreach (array_slice($all, $opt['keep']) as $f) {
    unlink($f);
    echo "Deleted old backup $f\n";
}
