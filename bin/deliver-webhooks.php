<?php
declare(strict_types=1);
/*
 * Retries webhook deliveries that failed. Run it from cron every minute:
 *
 *   * * * * *  www-data  php /var/www/example.org/bin/deliver-webhooks.php
 *
 * New deliveries go out straight away from the request that created them; this only handles retries
 * (1 min, 5 min, 30 min, 2 h, 12 h after a failure). Without it, retries still happen, but only when
 * another delivery goes out. --verbose prints what it did.
 */
if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__) . '/app/bootstrap.php';

$verbose = in_array('--verbose', $argv, true) || in_array('-v', $argv, true);
$total = 0;
$deadline = time() + 50; // finish before the next cron run
while (time() < $deadline && ($n = webhook_deliver_due(20)) > 0) {
    $total += $n;
}
if ($verbose) {
    $pending = (int)db()->query("SELECT COUNT(*) FROM webhook_deliveries WHERE status = 'pending'")->fetchColumn();
    echo "Attempted $total deliver" . ($total === 1 ? 'y' : 'ies') . "; $pending still pending.\n";
}
