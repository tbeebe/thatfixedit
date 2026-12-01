<?php
declare(strict_types=1);

/*
 * Site Settings: an admin page for the settings in app/config.php.
 *
 * Values changed here are stored in the site_settings table and override config.php from then on;
 * "Reset" removes the override, so the config.php value (or the built-in default) applies again.
 * The web server never writes config.php (it can only read it), so a bug elsewhere can't rewrite the
 * configuration. Database credentials, base_url, the environment and trusted proxies stay in the file:
 * a wrong value there could lock everyone out, so they're shown read-only.
 */

/**
 * Settings the page can change. type: string | text | int | bool | enum | secret | license.
 * default: used when neither config.php nor this page sets it.
 */
function site_setting_defs(): array
{
    return [
        'General' => [
            'site_name' => ['type' => 'string', 'label' => 'Site name', 'max' => 100, 'default' => 'That Fixed It',
                'help' => 'Shown in the header, page titles, emails and messages.'],
            'tagline' => ['type' => 'string', 'label' => 'Tagline', 'max' => 200, 'default' => '',
                'help' => 'The line under the site name on the home page.'],
            'per_page' => ['type' => 'int', 'label' => 'Fixes per page', 'min' => 5, 'max' => 100, 'default' => 20,
                'help' => 'On the home page and tag pages.'],
        ],
        'Access' => [
            'auth_only' => ['type' => 'bool', 'label' => 'Only logged-in users can read', 'default' => true,
                'help' => 'On: every fix, search and topic page needs a login, search engines are kept out, and the public API and MCP server need an API key. Off: anyone can read and search, and search engines can index the published fixes.'],
            'signup_mode' => ['type' => 'enum', 'label' => 'Sign-up', 'default' => 'off', 'options' => SIGNUP_MODES,
                'help' => 'Open: anyone can create an account and use it straight away. Admin approval: new accounts wait until an admin approves them on the Users page. Sign-up code: people need the code below, which you share internally. New accounts are ordinary contributors, and admins get a message about each one.'],
            'signup_code' => ['type' => 'string', 'label' => 'Sign-up code', 'max' => 64, 'default' => '', 'show_if' => ['signup_mode', 'code'],
                'help' => 'The code people enter to sign up (not case-sensitive). Share it with the people who should get in; change it to stop new sign-ups with the old one.'],
        ],
        'Content' => [
            'content_license' => ['type' => 'license', 'label' => 'Licence for published fixes',
                'default' => ['name' => 'CC BY 4.0', 'url' => 'https://creativecommons.org/licenses/by/4.0/'],
                'help' => 'Shown on every fix page, the About page, the editor and in the public API. Leave the name empty for no licence notice.'],
            'show_info' => ['type' => 'bool', 'label' => 'Internal copy: keep names and contact details', 'default' => false,
                'help' => 'Document imports keep people\'s names, contact details and customer names; the private-info check stops flagging email addresses and phone numbers; entries get an "Internal name" field. Never turn this on for a public site.'],
        ],
        'Sign-in and limits' => [
            'login_max_attempts' => ['type' => 'int', 'label' => 'Failed logins allowed', 'min' => 3, 'max' => 50, 'default' => 8,
                'help' => 'Per IP address or username, within the window below, before logins are paused. API keys get three times as many.'],
            'login_window_min' => ['type' => 'int', 'label' => 'Login lock-out window (minutes)', 'min' => 1, 'max' => 1440, 'default' => 15],
            'public_api_per_minute' => ['type' => 'int', 'label' => 'Public API requests per minute (per IP)', 'min' => 10, 'max' => 10000, 'default' => 60,
                'help' => 'For the public read API, the MCP server without a key, and tools connecting.'],
        ],
        'Document import (Claude)' => [
            'anthropic_api_key' => ['type' => 'secret', 'label' => 'Anthropic API key', 'default' => '',
                'help' => 'Turns on document import for accounts allowed on the Users page. Leave empty to turn it off. The site owner pays for its use.'],
            'ai_import_model' => ['type' => 'string', 'label' => 'Claude model', 'max' => 60, 'default' => AI_IMPORT_DEFAULT_MODEL,
                'pattern' => '/^claude-[a-z0-9.-]+$/', 'help' => 'Model ID used for conversions, e.g. ' . AI_IMPORT_DEFAULT_MODEL . '.'],
            'ai_import_daily_limit' => ['type' => 'int', 'label' => 'Conversions per user per 24 hours', 'min' => 0, 'max' => 10000, 'default' => AI_IMPORT_DAILY_LIMIT],
        ],
        'Data retention' => [
            'audit_retention_days' => ['type' => 'int', 'label' => 'Keep the audit log (days)', 'min' => 0, 'max' => 36500, 'default' => 365, 'help' => '0 = forever.'],
            'search_log_days' => ['type' => 'int', 'label' => 'Keep searches for analytics (days)', 'min' => 0, 'max' => 36500, 'default' => 180, 'help' => '0 = forever.'],
        ],
    ];
}

/** Flat [name => definition]. */
function site_setting_def_list(): array
{
    return array_merge(...array_values(site_setting_defs()));
}

/** Infrastructure settings shown read-only: [label, value for display]. */
function site_settings_readonly(): array
{
    $db = (array)config('db', []);
    return [
        ['Site address (base_url)', (string)config('base_url')],
        ['Environment', config('environment', 'production') === 'test' ? 'test (staging: hidden from search engines)' : 'production'],
        ['Database', ($db['name'] ?? '') . ' on ' . (($db['socket'] ?? '') !== '' ? $db['socket'] : ($db['host'] ?? 'localhost')) . ' as ' . ($db['user'] ?? '')],
        ['Trusted proxies', implode(', ', (array)config('trusted_proxies', [])) ?: 'none'],
        ['Article templates', count((array)config('templates', [])) ? count((array)config('templates', [])) . ' custom (in config.php)' : 'built-in only'],
    ];
}

/** At start-up: apply overrides from the database on top of config.php. Remembers the file's values for "Reset". */
function site_settings_apply(): void
{
    $GLOBALS['config_file'] = $GLOBALS['config'];
    try {
        $rows = db()->query('SELECT name, value FROM site_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException) {
        return; // migration not applied yet
    }
    $defs = site_setting_def_list();
    $GLOBALS['config_overrides'] = [];
    foreach ($rows as $name => $json) {
        if (isset($defs[$name])) {
            $v = json_decode((string)$json, true);
            $GLOBALS['config'][$name] = $v;
            $GLOBALS['config_overrides'][$name] = true;
        }
    }
}

/** Where a setting's current value comes from: 'site' (this page), 'file' (config.php) or 'default'. */
function site_setting_source(string $name): string
{
    if (!empty($GLOBALS['config_overrides'][$name])) {
        return 'site';
    }
    return array_key_exists($name, $GLOBALS['config_file'] ?? []) ? 'file' : 'default';
}

/** The value a setting would have without an override. */
function site_setting_base(string $name): mixed
{
    $defs = site_setting_def_list();
    return array_key_exists($name, $GLOBALS['config_file'] ?? []) ? $GLOBALS['config_file'][$name] : ($defs[$name]['default'] ?? null);
}

function site_setting_current(string $name): mixed
{
    $defs = site_setting_def_list();
    return array_key_exists($name, $GLOBALS['config']) ? $GLOBALS['config'][$name] : ($defs[$name]['default'] ?? null);
}

/** A setting's value made safe to show (secrets masked). */
function site_setting_display(string $name, mixed $v): string
{
    $def = site_setting_def_list()[$name] ?? ['type' => 'string'];
    return match ($def['type']) {
        'secret' => (string)$v === '' ? 'not set' : 'set (ends in …' . substr((string)$v, -4) . ')',
        'bool' => $v === true || (is_string($v) && strtolower(trim($v)) === 'true') ? 'on' : 'off',
        'enum' => (string)($def['options'][(string)$v] ?? $v),
        'license' => is_array($v) && !empty($v['name']) ? $v['name'] . (!empty($v['url']) ? " ({$v['url']})" : '') : 'none',
        default => (string)$v,
    };
}

/**
 * Validate a submitted value. Returns [value, error|null]; value is null for "leave unchanged" (secrets left blank).
 */
function site_setting_parse(string $name, array $post): array
{
    $def = site_setting_def_list()[$name];
    $raw = $post[$name] ?? null;
    switch ($def['type']) {
        case 'bool':
            return [!empty($raw), null];
        case 'enum':
            $s = (string)$raw;
            return isset($def['options'][$s]) ? [$s, null] : [null, "{$def['label']}: choose one of the options."];
        case 'int':
            $s = trim((string)$raw);
            if (!preg_match('/^\d+$/', $s) || (int)$s < $def['min'] || (int)$s > $def['max']) {
                return [null, "{$def['label']}: enter a whole number from {$def['min']} to " . number_format($def['max']) . '.'];
            }
            return [(int)$s, null];
        case 'secret':
            if (!empty($post[$name . '__clear'])) {
                return ['', null];
            }
            $s = trim((string)$raw);
            if ($s === '') {
                return [null, null]; // blank = keep the current value
            }
            if (strlen($s) > 300 || preg_match('/\s/', $s)) {
                return [null, "{$def['label']}: that doesn't look like a key."];
            }
            return [$s, null];
        case 'license':
            $n = char_cut(trim(clean_text_line((string)($post[$name . '__name'] ?? ''))), 60);
            $u = trim((string)($post[$name . '__url'] ?? ''));
            if ($u !== '' && !preg_match('~^https?://\S+$~i', $u)) {
                return [null, 'Licence link: use a full http(s) address.'];
            }
            return [['name' => $n, 'url' => $n === '' ? '' : $u], null]; // empty name = no licence notice (not null: null means "unset")
        default:
            $s = trim(preg_replace('/\s+/u', ' ', clean_text_line((string)$raw)) ?? '');
            if (char_len($s) > ($def['max'] ?? 200)) {
                return [null, "{$def['label']}: too long (" . ($def['max'] ?? 200) . ' characters max).'];
            }
            if ($name === 'site_name' && $s === '') {
                return [null, 'The site needs a name.'];
            }
            if (isset($def['pattern']) && $s !== '' && !preg_match($def['pattern'], $s)) {
                return [null, "{$def['label']}: that isn't a valid value."];
            }
            return [$s, null];
    }
}

/* ---------- page ---------- */

/** GET /admin/settings */
function page_admin_settings(array $errors = []): never
{
    require_admin();
    csrf_token();
    header('Cache-Control: no-store');
    render('admin_settings', ['groups' => site_setting_defs(), 'errors' => $errors, 'readonly' => site_settings_readonly()],
        ['title' => 'Site settings', 'robots' => 'noindex']);
}

/** POST /admin/settings */
function do_admin_settings(): never
{
    $me = require_admin();
    check_csrf();
    $pdo = db();
    $errors = [];
    $changes = [];
    foreach (site_setting_def_list() as $name => $def) {
        if (!empty($_POST[$name . '__reset'])) {
            if (site_setting_source($name) === 'site') {
                $changes[$name] = ['reset', null];
            }
            continue;
        }
        [$value, $err] = site_setting_parse($name, $_POST);
        if ($err !== null) {
            $errors[] = $err;
            continue;
        }
        if ($value === null) {
            continue; // secret left blank
        }
        $current = site_setting_current($name);
        $same = $def['type'] === 'bool' ? (bool)$value === (site_setting_display($name, $current) === 'on') : $value == $current;
        if ($same) {
            continue;
        }
        // Matches what config.php (or the default) already says: drop the override instead of storing a copy.
        $base = site_setting_base($name);
        $isBase = $def['type'] === 'bool' ? (bool)$value === (site_setting_display($name, $base) === 'on') : $value == $base;
        $changes[$name] = [$isBase ? 'reset' : 'set', $value];
    }
    // Sign-up code mode needs a code: the one being saved, or the one already set.
    $mode = array_key_exists('signup_mode', $changes) ? ($changes['signup_mode'][0] === 'reset' ? site_setting_base('signup_mode') : $changes['signup_mode'][1]) : site_setting_current('signup_mode');
    $code = array_key_exists('signup_code', $changes) ? ($changes['signup_code'][0] === 'reset' ? site_setting_base('signup_code') : $changes['signup_code'][1]) : site_setting_current('signup_code');
    if ($mode === 'code' && trim((string)$code) === '') {
        $errors[] = 'Sign-up code: enter the code people will use to sign up (or choose another sign-up option).';
    } elseif ($mode === 'code' && char_len(trim((string)$code)) < 6) {
        $errors[] = 'Sign-up code: use at least 6 characters, so it can\'t be guessed easily.';
    }
    if ($errors) {
        page_admin_settings($errors);
    }
    $labels = [];
    foreach ($changes as $name => [$op, $value]) {
        $def = site_setting_def_list()[$name];
        $before = site_setting_display($name, site_setting_current($name));
        if ($op === 'reset') {
            $pdo->prepare('DELETE FROM site_settings WHERE name = ?')->execute([$name]);
            $after = site_setting_display($name, site_setting_base($name)) . ' (from ' . (array_key_exists($name, $GLOBALS['config_file']) ? 'config.php' : 'the default') . ')';
        } else {
            $pdo->prepare('INSERT INTO site_settings (name, value, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by)')
                ->execute([$name, json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $me['id']]);
            $after = site_setting_display($name, $value);
        }
        audit('settings.change', "Changed {$def['label']}: $before → $after", ['details' => ['setting' => $name]]);
        $labels[] = $def['label'];
    }
    flash($labels ? 'Saved: ' . implode(', ', $labels) . '.' : 'Nothing changed.');
    redirect('/admin/settings');
}
