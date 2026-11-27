<?php
// Copy to app/config.php and fill in. app/ is blocked from the web by .htaccess.
return [
    'site_name' => 'That Fixed It',
    'tagline'   => 'Real technical fixes, worked out with AI, shared for everyone.',
    'base_url'  => 'https://thatfixedit.info',   // no trailing slash

    // 'production' or 'test'. 'test' = staging: every page noindex, robots.txt
    // disallows everything, and a "Test site" banner is shown.
    'environment' => 'production',

    'db' => [
        'host'    => 'localhost',
        'socket'  => '',            // e.g. /run/mysqld/mysqld.sock (overrides host if set)
        'name'    => 'thatfixedit',
        'user'    => 'thatfixedit',
        'pass'    => 'CHANGE_ME',
    ],

    // Reverse proxies (e.g. the box in front of Apache) whose X-Forwarded-Proto /
    // CF-Connecting-IP headers we trust. Leave empty if Apache faces the internet.
    'trusted_proxies' => [],

    'per_page'           => 20,
    'login_max_attempts' => 8,     // failures per IP or username...
    'login_window_min'   => 15,    // ...within this many minutes
];
