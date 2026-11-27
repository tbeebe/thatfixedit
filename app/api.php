<?php
declare(strict_types=1);

/*
 * JSON API, authenticated with a per-user API key:
 *   Authorization: Bearer tfi_xxxxxxxx...
 * (X-API-Key: tfi_... is also accepted.)
 */

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function api_error(int $code, string $message, array $extra = []): never
{
    json_out(['error' => $message] + $extra, $code);
}

function api_key_from_request(): string
{
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if ($auth === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp($k, 'Authorization') === 0) {
                $auth = (string)$v;
            }
        }
    }
    if (preg_match('/^Bearer\s+(\S+)$/i', trim($auth), $m)) {
        return $m[1];
    }
    return trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
}

/** Authenticate the request or stop with 401/429. Failed attempts are rate-limited per IP. */
function api_user(): array
{
    $pdo = db();
    $ip = client_ip();
    $win = (int)config('login_window_min');
    $max = (int)config('login_max_attempts') * 3;

    $st = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND username = '(api)' AND attempted_at > NOW() - INTERVAL ? MINUTE");
    $st->execute([$ip, $win]);
    if ((int)$st->fetchColumn() >= $max) {
        api_error(429, "Too many failed API key attempts. Wait $win minutes.");
    }

    $key = api_key_from_request();
    if ($key === '') {
        header('WWW-Authenticate: Bearer realm="thatfixedit"');
        api_error(401, 'Missing API key. Send "Authorization: Bearer <your key>". Get a key from your Account page.');
    }
    $u = user_by_api_key($key);
    if (!$u) {
        $pdo->prepare("INSERT INTO login_attempts (ip, username) VALUES (?, '(api)')")->execute([$ip]);
        header('WWW-Authenticate: Bearer realm="thatfixedit", error="invalid_token"');
        api_error(401, 'Invalid or revoked API key.');
    }
    return $u;
}

function api_me(): never
{
    $u = api_user();
    json_out([
        'username' => $u['username'],
        'display_name' => $u['display_name'],
        'is_admin' => (bool)$u['is_admin'],
    ]);
}

/**
 * POST /api/fixes  (JSON body)
 * {
 *   "title": "How do I ...?",
 *   "summary": "What fixed it (markdown)",
 *   "tags": ["AIX", "printing"]          // or "AIX, printing"
 *   "status": "draft" | "published",     // default: draft
 *   "ack_sensitive": false,              // required true to publish when the private-info scan finds something
 *   "messages": [ {"role": "user"|"assistant", "content": "..."}, ... ]
 * }
 */
function api_create_fix(): never
{
    $u = api_user();

    if (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') === false) {
        api_error(415, 'Send the body as JSON with "Content-Type: application/json".');
    }
    $raw = file_get_contents('php://input', false, null, 0, 3_000_000);
    $in = json_decode((string)$raw, true);
    if (!is_array($in)) {
        api_error(400, 'Body is not valid JSON.');
    }

    $tags = $in['tags'] ?? '';
    $data = [
        'title'   => trim(preg_replace('/\s+/u', ' ', (string)($in['title'] ?? '')) ?? ''),
        'summary' => trim(str_replace("\r\n", "\n", (string)($in['summary'] ?? ''))),
        'tags'    => is_array($tags) ? implode(',', array_map('strval', $tags)) : (string)$tags,
        'status'  => ($in['status'] ?? 'draft') === 'published' ? 'published' : 'draft',
        'messages' => [],
    ];
    foreach ((array)($in['messages'] ?? []) as $m) {
        if (!is_array($m)) {
            continue;
        }
        $content = trim(str_replace("\r\n", "\n", (string)($m['content'] ?? '')));
        if ($content === '') {
            continue;
        }
        $role = strtolower((string)($m['role'] ?? 'user'));
        $data['messages'][] = ['role' => in_array($role, ['assistant', 'claude'], true) ? 'assistant' : 'user', 'content' => $content];
    }

    if ($errors = validate_fix_data($data)) {
        api_error(422, 'Validation failed.', ['errors' => $errors]);
    }
    $warnings = fix_sensitive_scan($data);
    if ($warnings && $data['status'] === 'published' && empty($in['ack_sensitive'])) {
        api_error(422, 'Possible private information found. Remove it, save as a draft, or resend with "ack_sensitive": true.', ['warnings' => $warnings]);
    }

    $id = save_fix(null, (int)$u['id'], $data);
    $fix = find_fix($id);
    json_out([
        'id' => $id,
        'status' => $fix['status'],
        'url' => url(fix_url($fix)),
        'edit_url' => url('/fix/' . $id . '/edit'),
        'warnings' => $warnings,
    ], 201);
}
