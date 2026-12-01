<?php
declare(strict_types=1);
/*
 * Sends each contributor a message about how their fixes helped people last month: confirmations,
 * views, downloads, most-read fixes. Each person gets it once per month (re-running is safe).
 * Run it from cron early on the 1st:
 *
 *   0 8 1 * *  www-data  php /var/www/example.org/bin/send-recognition.php
 *
 * Options: --month=2026-11 (default: last month)  --dry-run (list who would get one, send nothing)
 */
if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__) . '/app/bootstrap.php';

$month = date('Y-m', strtotime('first day of last month'));
$dry = false;
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--month=(\d{4}-\d{2})$/', $a, $m)) {
        $month = $m[1];
    } elseif ($a === '--dry-run') {
        $dry = true;
    } else {
        fwrite(STDERR, "Usage: php bin/send-recognition.php [--month=YYYY-MM] [--dry-run]\n");
        exit(2);
    }
}
$GLOBALS['audit_via'] = 'cli';
$sent = send_recognition($month, $dry);
foreach ($sent as $uid => $subject) {
    echo ($dry ? '[dry run] ' : '') . "user #$uid: $subject\n";
}
echo ($dry ? 'Would send ' : 'Sent ') . count($sent) . " message" . (count($sent) === 1 ? '' : 's') . " for $month.\n";
if (!$dry && $sent) {
    audit('recognition.send', 'Sent ' . count($sent) . " monthly recognition messages for $month");
}
