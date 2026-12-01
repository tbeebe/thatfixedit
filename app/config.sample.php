<?php
// Copy to app/config.php and fill in. app/ is blocked from the web by .htaccess.
// Most settings below can also be changed by admins at Admin → Site settings; a value saved there overrides this file.
return [
    'site_name' => 'That Fixed It',
    'tagline'   => 'Real technical fixes, worked out with AI, shared for everyone.',
    'base_url'  => 'https://thatfixedit.info',   // no trailing slash

    // Who can read: true (default) = only logged-in users; the whole library is private, search engines are kept
    // out, and the public API / MCP server need an API key. false = anyone can read and search (a public site).
    'auth_only' => true,

    // Who can create their own (contributor) account at /signup:
    // 'off' (default: admins add accounts), 'open' (anyone), 'approval' (an admin approves each new account),
    // or 'code' (people need signup_code, which you share internally).
    'signup_mode' => 'off',
    'signup_code' => '',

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

    // Optional: document import. With an Anthropic API key (https://console.anthropic.com), accounts an
    // admin allows on /admin/users ("Allow AI scanned uploads") can upload an email thread or document
    // and have Claude turn it into a draft. Leave empty to turn the feature off. The site owner pays for use.
    'anthropic_api_key'     => '',
    'ai_import_daily_limit' => 50,                 // conversions per user per 24 hours
    // 'ai_import_model'    => 'claude-opus-5-5',  // Claude model used for conversions

    // Internal copies only. true = document imports keep people's names, contact details (email,
    // phone) and customer/project names, the private-info scan stops flagging email addresses and
    // phone numbers, and entries get an optional "Internal name" field (customer, project, ticket). Secrets (passwords, keys, tokens) are still removed and flagged. Leave false on any
    // public site: published entries would show your clients' details.
    'show_info' => false,

    // Licence for published fixes, shown on each page, in the API and in search engines' data.
    // Default CC BY 4.0: reuse allowed with credit to the author and a link back. null = none shown.
    // 'content_license' => ['name' => 'CC BY 4.0', 'url' => 'https://creativecommons.org/licenses/by/4.0/'],

    // How long to keep the audit log and the search log, in days (0 = forever).
    'audit_retention_days' => 365,
    'search_log_days'      => 180,

    // Article templates: add your own or remove built-in ones (postmortem, runbook, howto). See app/templates.php.
    // 'templates' => ['change' => ['name' => 'Change record', 'summary' => 'What changed and why.', 'body' => "## What changed\n\n..."]],
];
