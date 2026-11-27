<?php
declare(strict_types=1);

function config(string $key, mixed $default = null): mixed
{
    return $GLOBALS['config'][$key] ?? $default;
}

/** True on a staging/test install (config 'environment' => 'test'). */
function is_test_site(): bool
{
    return config('environment', 'production') === 'test';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config('db');
        $dsn = $c['socket'] !== ''
            ? "mysql:unix_socket={$c['socket']};dbname={$c['name']};charset=utf8mb4"
            : "mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

/** HTML-escape. */
function e(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function url(string $path = '/'): string
{
    return rtrim((string)config('base_url'), '/') . $path;
}

function redirect(string $path, int $code = 302): never
{
    header('Location: ' . $path, true, $code);
    exit;
}

function slugify(string $s, int $max = 80): string
{
    $s = function_exists('iconv') ? (string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) : $s;
    $s = strtolower($s);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim(substr(trim($s, '-'), 0, $max), '-');
    return $s !== '' ? $s : 'fix';
}

/** UTF-8-safe truncation without mbstring. */
function truncate(string $s, int $len): string
{
    $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    if (preg_match('/^.{0,' . $len . '}/us', $s, $m) && strlen($m[0]) < strlen($s)) {
        $cut = preg_replace('/\s+\S*$/u', '', $m[0]) ?: $m[0];
        return rtrim($cut, " ,.;:") . '…';
    }
    return $s;
}

/** Rough markdown -> plain text for meta descriptions and excerpts. */
function plain_text(string $md): string
{
    $md = preg_replace('/^\s*(```|~~~).*$/m', '', $md) ?? $md;
    $md = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $md) ?? $md;
    $md = preg_replace('/^\s*(#{1,6}|>+)\s*/m', '', $md) ?? $md;
    $md = preg_replace('/\*\*|`+|(?<!\w)\*|\*(?!\w)/', '', $md) ?? $md;
    $md = preg_replace('/\s\|\s?/', ' ', $md) ?? $md;
    return trim(preg_replace('/\s+/u', ' ', $md) ?? $md);
}

function fmt_date(?string $dt): string
{
    return $dt ? date('M j, Y', strtotime($dt)) : '';
}

function iso_date(?string $dt): string
{
    return $dt ? date('c', strtotime($dt)) : '';
}

/* ---------- sessions, auth, CSRF ---------- */

function ensure_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['uid'])) {
            $st = db()->prepare('SELECT id, username, display_name, is_admin FROM users WHERE id = ?');
            $st->execute([$_SESSION['uid']]);
            $user = $st->fetch() ?: null;
        }
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('/login?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/'));
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if (!$u['is_admin']) {
        abort(403, 'Admins only.');
    }
    return $u;
}

function can_edit(array $fix): bool
{
    $u = current_user();
    return $u && ($u['is_admin'] || (int)$fix['user_id'] === (int)$u['id']);
}

function csrf_token(): string
{
    ensure_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function check_csrf(): void
{
    $ok = session_status() === PHP_SESSION_ACTIVE
        && !empty($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
    if (!$ok) {
        abort(400, 'Your session expired or the form was tampered with. Go back, reload the page and try again.');
    }
}

function flash(?string $msg = null): ?string
{
    if ($msg !== null) {
        ensure_session();
        $_SESSION['flash'] = $msg;
        return null;
    }
    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['flash'])) {
        $m = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $m;
    }
    return null;
}

function from_trusted_proxy(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', (array)config('trusted_proxies', []), true);
}

/** Real visitor IP: Cloudflare/proxy headers are only believed when the request came from our proxy. */
function client_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    if (from_trusted_proxy()) {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $h) {
            $cand = trim((string)($_SERVER[$h] ?? ''));
            if (filter_var($cand, FILTER_VALIDATE_IP)) {
                $ip = $cand;
                break;
            }
        }
    }
    return substr($ip, 0, 45);
}

function request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return from_trusted_proxy() && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/* ---------- rendering ---------- */

/**
 * Render a view inside the layout.
 * $meta keys: title, description, canonical, robots, jsonld (array), og_type
 */
function render(string $view, array $vars = [], array $meta = []): never
{
    extract($vars, EXTR_SKIP);
    ob_start();
    require APP_DIR . '/views/' . $view . '.php';
    $content = ob_get_clean();
    require APP_DIR . '/views/layout.php';
    exit;
}

function abort(int $code, string $message = ''): never
{
    http_response_code($code);
    $titles = [400 => 'Bad request', 403 => 'Forbidden', 404 => 'Not found', 429 => 'Too many attempts'];
    render('error', [
        'code'    => $code,
        'heading' => $titles[$code] ?? 'Error',
        'message' => $message ?: ($code === 404 ? "That page doesn't exist (or isn't published yet)." : 'Something went wrong.'),
    ], ['title' => $titles[$code] ?? 'Error', 'robots' => 'noindex']);
}

/**
 * Numbered pager: "← Newer  1 … 4 5 [6] 7 8 … 40  Older →".
 * $labels = [prev, next], e.g. ['Previous', 'Next'] where results aren't date-ordered.
 */
function pagination(int $page, int $total, int $perPage, string $baseQuery, array $labels = ['Newer', 'Older']): string
{
    $pages = min(1000, (int)ceil($total / $perPage));
    if ($pages <= 1) {
        return '';
    }
    $sep = $baseQuery === '' ? '?' : '?' . $baseQuery . '&';
    $href = fn(int $p) => e($p === 1 ? ($baseQuery === '' ? '?' : '?' . $baseQuery) : $sep . 'page=' . $p);

    $show = array_unique(array_filter(
        [1, 2, $page - 2, $page - 1, $page, $page + 1, $page + 2, $pages - 1, $pages],
        fn($p) => $p >= 1 && $p <= $pages
    ));
    sort($show);

    $h = '<nav class="pager" aria-label="Pagination">';
    $h .= $page > 1
        ? '<a class="pager-step" href="' . $href($page - 1) . '" rel="prev">&larr; ' . e($labels[0]) . '</a>'
        : '<span class="pager-step" aria-hidden="true"></span>';
    $h .= '<span class="pager-pages">';
    $last = 0;
    foreach ($show as $p) {
        if ($p > $last + 1) {
            $h .= '<span class="pager-gap">…</span>';
        }
        $h .= $p === $page
            ? '<span class="pager-num current" aria-current="page">' . $p . '</span>'
            : '<a class="pager-num" href="' . $href($p) . '" aria-label="Page ' . $p . '">' . $p . '</a>';
        $last = $p;
    }
    $h .= '</span>';
    $h .= $page < $pages
        ? '<a class="pager-step" href="' . $href($page + 1) . '" rel="next">' . e($labels[1]) . ' &rarr;</a>'
        : '<span class="pager-step" aria-hidden="true"></span>';
    return $h . '</nav>';
}

/* ---------- sensitive-data scan ---------- */

/** Returns a list of human-readable warnings for things that look private. */
function sensitive_scan(string $text): array
{
    $checks = [
        'IPv4 address'             => '/\b(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)\b/',
        'email address'            => '/\b[\w.+-]+@[\w-]+\.[\w.-]+\b/',
        'password / secret'        => '/\b(pass(word|wd)?|secret|api[_-]?key|token)\s*[:=]\s*\S+/i',
        'private key'              => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
        'AWS access key'           => '/\bAKIA[0-9A-Z]{16}\b/',
        'internal hostname'        => '/\b[\w-]+\.(local|lan|corp|internal|intra)\b/i',
    ];
    $found = [];
    foreach ($checks as $label => $re) {
        if (preg_match_all($re, $text, $m)) {
            $samples = array_slice(array_unique($m[0]), 0, 3);
            $found[] = $label . ': ' . implode(', ', array_map(fn($s) => truncate($s, 40), $samples));
        }
    }
    return $found;
}
