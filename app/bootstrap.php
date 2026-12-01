<?php
declare(strict_types=1);

define('APP_DIR', __DIR__);

$configFile = APP_DIR . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Site not configured: copy app/config.sample.php to app/config.php.');
}
$GLOBALS['config'] = require $configFile;

require APP_DIR . '/helpers.php';
require APP_DIR . '/markdown.php';
require APP_DIR . '/models.php';
require APP_DIR . '/moderation.php';
require APP_DIR . '/messages.php';
require APP_DIR . '/reports.php';
require APP_DIR . '/codeblocks.php';
require APP_DIR . '/ai_import.php';
require APP_DIR . '/webhooks.php';
require APP_DIR . '/audit.php';
require APP_DIR . '/revisions.php';
require APP_DIR . '/insights.php';
require APP_DIR . '/templates.php';
require APP_DIR . '/curation.php';
require APP_DIR . '/settings.php';
require APP_DIR . '/signup.php';
site_settings_apply(); // Site Settings (admin) override app/config.php
require APP_DIR . '/connect.php';

if (PHP_SAPI !== 'cli') {
    $https = request_is_https();
    session_name('tfi_sess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    // Only start a session when a cookie already exists or we need one (login/forms).
    if (isset($_COOKIE['tfi_sess'])) {
        session_start();
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    if ($https) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    if (is_test_site()) {
        header('X-Robots-Tag: noindex, nofollow'); // staging: never index anything
    }
}
