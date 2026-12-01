<?php
declare(strict_types=1);

function config(string $key, mixed $default = null): mixed
{
    return $GLOBALS['config'][$key] ?? $default;
}

/**
 * Logged-in only (config 'auth_only', default on): reading fixes needs an account. Off ('auth_only' => false)
 * makes the library public: anyone can read and search, and search engines can index it.
 */
function auth_only(): bool
{
    $v = config('auth_only', true);
    return !($v === false || $v === 0 || (is_string($v) && in_array(strtolower(trim($v)), ['false', '0', 'off', 'no'], true)));
}

/** Pages that need a login when auth_only() is on (handler names from index.php). */
const AUTH_ONLY_HANDLERS = ['page_home', 'page_search', 'page_fix', 'page_tags', 'page_tag', 'page_contributors', 'page_contributor',
    'do_code_download', 'page_report', 'do_report', 'do_worked', 'do_comment'];

/**
 * Internal copy (config 'show_info' => true): document imports keep people's names, contact details and
 * customer/project names, and the private-info scan doesn't flag email addresses or phone numbers.
 * Off by default, for public sites.
 */
function show_info(): bool
{
    $v = config('show_info', false);
    return $v === true || (is_string($v) && strtolower(trim($v)) === 'true');
}

/**
 * Licence for published content (config 'content_license' => ['name' => ..., 'url' => ...]).
 * Default CC BY 4.0: anyone may reuse it, including commercially, as long as they credit the author
 * and link back. No permission or notification needed. Set 'content_license' => null for none.
 */
function content_license(): ?array
{
    $l = config('content_license', ['name' => 'CC BY 4.0', 'url' => 'https://creativecommons.org/licenses/by/4.0/']);
    return is_array($l) && !empty($l['name']) ? ['name' => (string)$l['name'], 'url' => (string)($l['url'] ?? '')] : null;
}

/** An email address made lower-case; null for empty; false if it isn't a valid address. */
function normalize_email(string $s): string|null|false
{
    $s = strtolower(trim($s));
    if ($s === '') {
        return null;
    }
    return strlen($s) <= 254 && filter_var($s, FILTER_VALIDATE_EMAIL) ? $s : false;
}

/** Problem with giving this address to user $uid (null = fine). $uid 0 for a new account. */
function email_problem(string|null|false $email, int $uid = 0): ?string
{
    if ($email === false) {
        return 'That email address doesn\'t look right.';
    }
    if ($email !== null) {
        $st = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
        $st->execute([$email, $uid]);
        if ($st->fetch()) {
            return 'That email address is already used by another account.';
        }
    }
    return null;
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
            $st = db()->prepare('SELECT id, username, display_name, is_admin, allow_ai_import FROM users WHERE id = ?');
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
        'password / secret'        => '/(?<![a-z])(pass(word|wd)?|secret|api[_-]?key|token)\s*[:=]\s*\S+/i',
        'private key'              => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
        'AWS access key'           => '/\bAKIA[0-9A-Z]{16}\b/',
        'internal hostname'        => '/\b[\w-]+\.(local|lan|corp|internal|intra)\b/i',
    ];
    if (show_info()) {
        unset($checks['email address']); // internal copy: contact details are kept on purpose
    }
    $found = [];
    foreach ($checks as $label => $re) {
        if (preg_match_all($re, $text, $m)) {
            // Placeholders reserved for documentation (RFC 5737 / 2606 / 6761) are what clients
            // should redact *to*, so they never count: 192.0.2.x, user@example.com, host.example ...
            $real = array_filter(array_unique($m[0]), fn($v) => !scan_is_doc_placeholder($label, $v));
            if (!$real) {
                continue;
            }
            $samples = array_slice($real, 0, 3);
            $found[] = $label . ': ' . implode(', ', array_map(fn($s) => truncate($s, 40), $samples));
        }
    }

    // Validated checks: a regex finds candidates, a callback rejects look-alikes
    // (versions, ports, timestamps, IDs) and masks the sample shown in the warning.
    $validated = [
        // 13-19 digits, optionally grouped by a consistent space or dash, not part of a longer number/version
        'credit card number' => ['/(?<![\d.\-])\d(?:[ \-]?\d){12,18}(?![\d\-]|\.\d)/', 'scan_card'],
        // 123-45-6789 / 123 45 6789, or 9 digits right after "SSN"
        'US Social Security number' => ['/(?<![\d.\-])\d{3}([ \-])\d{2}\1\d{4}(?![\d\-]|\.\d)|\b(?:SSN|social security(?: number| no\.?)?)\s*[:#]?\s*\d{9}\b/i', 'scan_ssn'],
        // US/NANP: (555) 234-5678, 555-234-5678, 555.234.5678, +1 555 234 5678
        // International: +44 20 7946 0958, +49-30-1234567
        'phone number' => ['/(?<![\w.\-+])(?:\+?1[ .\-]?)?(?:\(\d{3}\)\s?|\d{3}[ .\-])\d{3}[ .\-]\d{4}(?![\w\-]|\.\d)|(?<![\w+])\+(?!1\b)\d{1,3}(?:[ .\-]?\(?\d{1,4}\)?){2,5}(?![\w\-]|\.\d)/', 'scan_phone'],
    ];
    if (show_info()) {
        unset($validated['phone number']);
    }
    foreach ($validated as $label => [$re, $check]) {
        if (!preg_match_all($re, $text, $m)) {
            continue;
        }
        $samples = [];
        foreach ($m[0] as $cand) {
            if (($shown = $check($cand)) !== null) {
                $samples[$shown] = true;
                if (count($samples) === 3) {
                    break;
                }
            }
        }
        if ($samples) {
            $found[] = $label . ': ' . implode(', ', array_keys($samples));
        }
    }
    return $found;
}

/**
 * True for values reserved for documentation, which can't point at anything real:
 * IPv4 192.0.2.0/24, 198.51.100.0/24, 203.0.113.0/24 (RFC 5737), and email domains
 * example.com/.net/.org or anything under .example, .test, .invalid, .localhost (RFC 2606/6761).
 */
function scan_is_doc_placeholder(string $label, string $value): bool
{
    if ($label === 'IPv4 address') {
        return (bool)preg_match('/^(192\.0\.2|198\.51\.100|203\.0\.113)\.\d+$/', $value);
    }
    if ($label === 'email address') {
        $domain = strtolower(substr($value, strrpos($value, '@') + 1));
        return (bool)preg_match('/(^|\.)example\.(com|net|org)$|\.(example|test|invalid|localhost)$|^(example|test|invalid|localhost)$/', $domain);
    }
    return false;
}

/** Length in characters (not bytes) of a UTF-8 string. */
function char_len(string $s): int
{
    return (int)iconv_strlen($s, 'UTF-8');
}

/** The first $n characters of a UTF-8 string, never splitting a character. */
function char_cut(string $s, int $n): string
{
    return char_len($s) <= $n ? $s : (string)iconv_substr($s, 0, $n, 'UTF-8');
}

/** Keeps only the last 4 digits: "•••• 1111". */
function scan_mask(string $digits): string
{
    return '•••• ' . substr($digits, -4);
}

/** Card number if it has a known issuer prefix and passes the Luhn check; masked. */
function scan_card(string $s): ?string
{
    if (preg_match('/ /', $s) && preg_match('/-/', $s)) {
        return null; // mixed separators: not how cards are written
    }
    // Grouped numbers must use real card grouping: 4-4-4-4(+), or 4-6-5 / 4-6-4 (Amex, Diners).
    // Stops columns of numbers ("5242880 5242880" in df output) from looking like a card.
    if (preg_match('/[ \-]/', $s) && !preg_match('/^\d{4}([ \-]\d{4}){2}[ \-]\d{1,7}$|^\d{4}[ \-]\d{6}[ \-]\d{4,5}$/', $s)) {
        return null;
    }
    $d = preg_replace('/\D/', '', $s);
    $len = strlen($d);
    if ($len < 13 || $len > 19 || preg_match('/^(\d)\1+$/', $d)) {
        return null;
    }
    $brand = preg_match('/^4/', $d)                                           // Visa
        || preg_match('/^(5[1-5]|222[1-9]|22[3-9]\d|2[3-6]\d\d|27[01]\d|2720)/', $d) // Mastercard
        || preg_match('/^3[47]/', $d)                                         // Amex
        || preg_match('/^(6011|65|64[4-9]|622)/', $d)                         // Discover / UnionPay
        || preg_match('/^(35(2[89]|[3-8]\d)|3(0[0-5]|[68]))/', $d);           // JCB / Diners
    if (!$brand) {
        return null;
    }
    $sum = 0;
    for ($i = $len - 1, $alt = false; $i >= 0; $i--, $alt = !$alt) {
        $n = (int)$d[$i];
        if ($alt) {
            $n *= 2;
            if ($n > 9) {
                $n -= 9;
            }
        }
        $sum += $n;
    }
    return $sum % 10 === 0 ? scan_mask($d) : null;
}

/** SSN if the area/group/serial are in issued ranges; masked as ***-**-1234. */
function scan_ssn(string $s): ?string
{
    if (!preg_match('/(\d{3})\D?(\d{2})\D?(\d{4})$/', $s, $p)) {
        return null;
    }
    [, $area, $group, $serial] = $p;
    if ($area === '000' || $area === '666' || $area[0] === '9' || $group === '00' || $serial === '0000') {
        return null;
    }
    return '***-**-' . $serial;
}

/** Phone number if it has a plausible digit count (and a valid NANP shape for 10-digit US numbers). */
function scan_phone(string $s): ?string
{
    $d = preg_replace('/\D/', '', $s);
    if (str_starts_with(ltrim($s), '+') && !preg_match('/^\+1\b|^\+1[ .\-(]/', ltrim($s))) {
        return strlen($d) >= 8 && strlen($d) <= 15 ? $s : null; // international (E.164 max 15)
    }
    if (strlen($d) === 11 && $d[0] === '1') {
        $d = substr($d, 1);
    }
    // NANP: area and exchange start with 2-9
    if (strlen($d) !== 10 || !preg_match('/^[2-9]\d\d[2-9]\d{6}$/', $d)) {
        return null;
    }
    return $s;
}
