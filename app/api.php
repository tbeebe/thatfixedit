<?php
declare(strict_types=1);

/*
 * JSON API, authenticated with a per-user API key:
 *   Authorization: Bearer tfi_xxxxxxxx...
 * (X-API-Key: tfi_... is also accepted.)
 */

/**
 * Thrown instead of sending a response while an API handler runs inside another request (the MCP
 * server calls the API handlers this way, so every rule is applied exactly as for the REST API).
 */
final class ApiCapture extends Exception
{
    public function __construct(public readonly array $data, public readonly int $status)
    {
        parent::__construct('captured API response', $status);
    }
}

/** Run an API handler and return [HTTP status, response] instead of sending it. $body replaces the JSON body. */
function api_capture(callable $handler, array $args = [], array $query = [], ?array $body = null): array
{
    $saved = [$_GET, $GLOBALS['api_capture'] ?? false, $GLOBALS['api_body_override'] ?? null];
    $_GET = $query;
    $GLOBALS['api_capture'] = true;
    $GLOBALS['api_body_override'] = $body ?? [];
    try {
        $handler(...$args);
        return [500, ['error' => 'The handler returned without a response.']];
    } catch (ApiCapture $c) {
        return [$c->status, $c->data];
    } finally {
        [$_GET, $GLOBALS['api_capture'], $GLOBALS['api_body_override']] = $saved;
        header_remove('Location');           // a handler's Location header would turn the real response into a redirect
        header_remove('WWW-Authenticate');
    }
}

function json_out(array $data, int $code = 200): never
{
    if (!empty($GLOBALS['api_capture'])) {
        throw new ApiCapture($data, $code);
    }
    if (!empty($GLOBALS['api_idem'])) {
        // Idempotency-Key: remember a successful response so a retry replays it; after any
        // error, forget the key so a retry (e.g. after fixing a validation problem) runs again.
        [$uid, $key] = $GLOBALS['api_idem'];
        $GLOBALS['api_idem'] = null;
        if ($code >= 200 && $code < 300) {
            // fix_id links the row to the fix, so deleting the fix also deletes the stored response.
            db()->prepare('UPDATE api_idempotency SET status_code = ?, response = ?, fix_id = ? WHERE user_id = ? AND idem_key = ?')
                ->execute([$code, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    isset($data['id']) ? (int)$data['id'] : null, $uid, $key]);
        } else {
            db()->prepare('DELETE FROM api_idempotency WHERE user_id = ? AND idem_key = ? AND status_code IS NULL')->execute([$uid, $key]);
        }
    }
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
    // A site served over https never takes keys over plain HTTP: fail loudly so a client
    // configured with http:// gets fixed, instead of sending the key in the clear on every request.
    if (str_starts_with((string)config('base_url'), 'https://') && !request_is_https()) {
        api_error(403, 'HTTPS is required. Use ' . url('/api/...') . ' instead of http://. If you sent a key, it went over the network unencrypted: reissue it on your Account page.', ['code' => 'https_required']);
    }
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
    $GLOBALS['audit_via'] = $GLOBALS['audit_via_override'] ?? 'api'; // audit log and version history: how and as whom
    $GLOBALS['audit_user'] = $u;
    return $u;
}

function api_me(): never
{
    $u = api_user();
    json_out([
        'username' => $u['username'],
        'display_name' => $u['display_name'],
        'is_admin' => (bool)$u['is_admin'],
        'default_status' => $u['api_default_status'],
        'unread_messages' => unread_message_count((int)$u['id']),
        'key' => ['name' => $u['key_name'], 'prefix' => $u['key_prefix']],
    ]);
}

/**
 * GET /api/messages[?unread=1][&since_id=N][&limit=N]
 * Status updates and notes from admins, newest first. Read-only: reading here doesn't mark
 * messages read (they're marked read when the user opens Messages on the site), so poll with since_id.
 */
function api_messages(): never
{
    $u = api_user();
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
    $rows = user_messages((int)$u['id'], $limit, ($_GET['unread'] ?? '') === '1', max(0, (int)($_GET['since_id'] ?? 0)));
    json_out([
        'unread' => unread_message_count((int)$u['id']),
        'messages' => array_map('message_out', $rows),
    ]);
}

/**
 * POST /api/messages/read  {"ids": [41, 42]} | {"up_to_id": 42} | {"all": true}
 * Marks messages read, the same as opening Messages on the site (keeps the unread badge in sync).
 */
function api_messages_read(): never
{
    $u = api_user();
    $in = api_json_body();
    $uid = (int)$u['id'];
    if (!empty($in['all']) && $in['all'] === true) {
        $before = (int)db()->query('SELECT COUNT(*) FROM user_messages WHERE user_id = ' . $uid . ' AND read_at IS NULL')->fetchColumn();
        mark_messages_read($uid);
        $n = $before;
    } elseif (isset($in['ids']) && is_array($in['ids']) && $in['ids'] && array_filter($in['ids'], 'is_int') === $in['ids']) {
        $n = mark_messages_read_where($uid, $in['ids']);
    } elseif (array_key_exists('up_to_id', $in) && is_int($in['up_to_id']) && $in['up_to_id'] >= 0) {
        $n = $in['up_to_id'] === 0 ? 0 : mark_messages_read_where($uid, [], $in['up_to_id']);
    } elseif (array_key_exists('up_to_id', $in)) {
        api_error(422, 'Validation failed.', ['errors' => ['"up_to_id" must be a whole number, 0 or more (0 marks nothing).']]);
    } elseif (array_key_exists('ids', $in)) {
        api_error(422, 'Validation failed.', ['errors' => ['"ids" must be a non-empty list of whole numbers, e.g. [41, 42].']]);
    } elseif (array_key_exists('all', $in)) {
        api_error(422, 'Validation failed.', ['errors' => ['"all" must be true.']]);
    } else {
        api_error(422, 'Validation failed.', ['errors' => ['Send {"ids": [41, 42]}, {"up_to_id": 42} or {"all": true}.']]);
    }
    $st = db()->prepare('SELECT COUNT(*) FROM user_messages WHERE user_id = ? AND read_at IS NULL');
    $st->execute([$uid]);
    json_out(['marked' => $n, 'unread' => (int)$st->fetchColumn()]);
}

/* ---------- shared request parsing ---------- */

const API_MAX_BODY_BYTES = 3_000_000;

function api_json_body(): array
{
    if (!empty($GLOBALS['api_capture'])) {
        return $GLOBALS['api_body_override'] ?? [];
    }
    if (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') === false) {
        api_error(415, 'Send the body as JSON with "Content-Type: application/json".');
    }
    $max = API_MAX_BODY_BYTES;
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) {
        api_error(413, 'Request body is too large (3 MB max).', ['code' => 'too_large']);
    }
    $raw = (string)file_get_contents('php://input', false, null, 0, $max + 1);
    if (strlen($raw) > $max) {
        api_error(413, 'Request body is too large (3 MB max).', ['code' => 'too_large']);
    }
    $GLOBALS['api_raw_body'] = $raw;
    $in = json_decode($raw, true);
    if (!is_array($in) || array_is_list($in) && $in !== []) {
        api_error(400, 'Body is not valid JSON (expected an object).');
    }
    return $in;
}

/** [{"role", "content"}, ...] from a request, empty messages dropped. */
function api_messages_input(mixed $list): array
{
    $out = [];
    foreach ((array)$list as $m) {
        if (!is_array($m)) {
            continue;
        }
        $content = trim(str_replace("\r\n", "\n", (string)($m['content'] ?? '')));
        if ($content === '') {
            continue;
        }
        $role = strtolower((string)($m['role'] ?? 'user'));
        $out[] = ['role' => in_array($role, ['assistant', 'claude'], true) ? 'assistant' : 'user', 'content' => $content];
    }
    return $out;
}

/**
 * Fix fields from a request, on top of $base (a new form, or the stored fix for PATCH): only the
 * fields present in the request change. "messages" and "status" are left to the caller.
 */
function api_fix_fields(array $in, array $base): array
{
    $data = $base;
    if (array_key_exists('title', $in)) {
        $data['title'] = trim(preg_replace('/\s+/u', ' ', (string)$in['title']) ?? '');
    }
    if (array_key_exists('summary', $in)) {
        $data['summary'] = trim(str_replace("\r\n", "\n", (string)$in['summary']));
    }
    if (array_key_exists('tags', $in)) {
        $data['tags'] = is_array($in['tags']) ? implode(',', array_map('strval', array_filter($in['tags'], 'is_scalar'))) : (string)$in['tags'];
    }
    if (array_key_exists('ai_used', $in)) {
        $data['ai_used'] = normalize_ai_used(is_scalar($in['ai_used']) ? (string)$in['ai_used'] : null);
    }
    if (array_key_exists('kind', $in)) {
        $data['kind'] = in_array($in['kind'], FIX_KINDS, true) ? $in['kind'] : 'chat';
    } elseif (is_array($in['script'] ?? null)) {
        $data['kind'] = 'script'; // sending a script implies a script entry
    } elseif (is_string($in['article'] ?? null)) {
        $data['kind'] = 'article'; // and an article, an article entry
    }
    if (show_info() && array_key_exists('internal_name', $in)) {
        $data['internal_name'] = trim(preg_replace('/\s+/u', ' ', is_scalar($in['internal_name']) ? (string)$in['internal_name'] : '') ?? '');
    }
    if (array_key_exists('article', $in)) {
        $data['article'] = trim(str_replace("\r\n", "\n", is_scalar($in['article']) ? (string)$in['article'] : ''));
    }
    if (array_key_exists('superseded_by', $in)) { // the newer fix that replaces this one; null or 0 clears it
        $data['superseded_by'] = is_int($in['superseded_by']) ? max(0, $in['superseded_by']) : parse_fix_ref(is_scalar($in['superseded_by']) ? (string)$in['superseded_by'] : '');
    }
    if (array_key_exists('source_url', $in)) {
        // "" or null clears it; validation (http/https, length) happens in validate_fix_data
        $data['source_url'] = is_scalar($in['source_url']) ? trim((string)$in['source_url']) : '';
    }
    if (is_array($in['script'] ?? null)) {
        $old = $base['script'] ?? ['code' => '', 'lang' => '', 'name' => ''];
        $sc = $in['script'];
        $code = array_key_exists('code', $sc) ? (string)$sc['code'] : $old['code'];
        $name = array_key_exists('filename', $sc) ? (string)$sc['filename'] : (array_key_exists('name', $sc) ? (string)$sc['name'] : $old['name']);
        // Language: as sent; else keep the old one unless the filename changed (then detect again)
        $lang = array_key_exists('language', $sc) ? $sc['language']
            : (array_key_exists('lang', $sc) ? $sc['lang'] : ($name === $old['name'] && $old['lang'] !== '' ? $old['lang'] : null));
        $data['script'] = script_input(['code' => $code, 'name' => $name, 'lang' => is_scalar($lang) ? (string)$lang : null]);
    }
    return $data;
}

/**
 * A short fingerprint of a fix's content and state: changes whenever anything a client can read or
 * set changes (timestamps alone have one-second resolution, too coarse to detect quick edits).
 */
function api_fix_version(array $fix, ?array $form = null): string
{
    $form ??= fix_form_data($fix);
    $tags = array_keys(parse_tags($form['tags']));
    sort($tags);
    return substr(sha1(json_encode([$form['title'], $form['summary'], $tags, $form['ai_used'], $form['kind'],
        $form['kind'] === 'script' ? $form['script'] : null, $form['messages'], $fix['status'], $fix['moderation'],
        $form['source_url'] ?? '', (int)($form['superseded_by'] ?? 0),
        ...($form['kind'] === 'article' ? [$form['article']] : []),
        ...(array_key_exists('internal_name', $form) ? [$form['internal_name']] : [])])), 0, 16);
}

/** The API's view of a fix. $full adds the content (summary, messages, script) and its version. */
function api_fix_out(array $fix, array $tags, bool $full, ?array $messages = null): array
{
    $out = [
        'id' => (int)$fix['id'],
        'title' => $fix['title'],
        'url' => url(fix_url($fix)),
        'edit_url' => url('/fix/' . $fix['id'] . '/edit'),
        'status' => $fix['status'],
        'kind' => $fix['kind'],
        'ai_used' => $fix['ai_used'],
        ...(show_info() ? ['internal_name' => ($fix['internal_name'] ?? null) ?: null] : []),
        'tags' => array_column($tags, 'name'),
        'held_for_review' => $fix['moderation'] === 'held',
        'worked_count' => worked_count((int)$fix['id']),
        'superseded_by' => !empty($fix['superseded_by']) ? (int)$fix['superseded_by'] : null,
        'comment_count' => comment_count((int)$fix['id']),
        'source_ref' => $fix['source_ref'] ?? null,
        'source_url' => ($fix['source_url'] ?? null) ?: null,
        'created_at' => iso_date($fix['created_at']),
        'updated_at' => iso_date($fix['updated_at']),
        'published_at' => $fix['published_at'] ? iso_date($fix['published_at']) : null,
    ];
    if ($full) {
        $out['version'] = api_fix_version($fix);
        $out['summary'] = $fix['summary'];
        $out['script'] = $fix['kind'] === 'script'
            ? ['code' => (string)$fix['script_code'], 'filename' => (string)$fix['script_name'], 'language' => (string)$fix['script_lang']]
            : null;
        $out['article'] = $fix['kind'] === 'article' ? (string)$fix['article_body'] : null;
        $out['messages'] = array_map(fn($m) => ['role' => $m['role'], 'content' => $m['content']], $messages ?? fix_messages((int)$fix['id']));
    }
    return $out;
}

/** The caller's own fix, or 404 (also for other people's fixes, so IDs can't be probed). */
function api_own_fix(array $u, string $id): array
{
    $fix = find_fix((int)$id);
    if (!$fix || (int)$fix['user_id'] !== (int)$u['id']) {
        api_error(404, 'No fix with that ID belongs to you.');
    }
    return $fix;
}

/**
 * Idempotency-Key for POST /api/fixes (keys are per user). Only successful responses (2xx) are
 * stored: a retry with the same key and body within 24 hours replays it (header
 * Idempotent-Replayed: true), so a timeout can be retried without creating a duplicate. Errors
 * aren't stored, so the key can be retried after them. Requests refused before this point (401,
 * 400, 413, 415, 429) never touch the key. Same key + different body after a success: 422.
 * Same key while the first is still running: 409.
 */
function api_idempotency_begin(array $u): void
{
    $key = trim((string)($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''));
    if ($key === '') {
        return;
    }
    if (!preg_match('/^[\x21-\x7E]{8,100}$/', $key)) {
        api_error(422, 'Validation failed.', ['errors' => ['"Idempotency-Key" must be 8-100 visible ASCII characters (a UUID is ideal).']]);
    }
    $pdo = db();
    $uid = (int)$u['id'];
    $hash = sha1((string)($GLOBALS['api_raw_body'] ?? ''));
    $pdo->exec('DELETE FROM api_idempotency WHERE created_at < NOW() - INTERVAL 24 HOUR');
    $st = $pdo->prepare('INSERT IGNORE INTO api_idempotency (user_id, idem_key, request_hash) VALUES (?, ?, ?)');
    $st->execute([$uid, $key, $hash]);
    if ($st->rowCount() === 0) {
        $st = $pdo->prepare('SELECT request_hash, status_code, response, created_at < NOW() - INTERVAL 2 MINUTE AS stale
            FROM api_idempotency WHERE user_id = ? AND idem_key = ?');
        $st->execute([$uid, $key]);
        $row = $st->fetch();
        if ($row && $row['request_hash'] !== $hash) {
            api_error(422, 'This Idempotency-Key was already used with a different request body. Use a new key for a new submission.',
                ['code' => 'idempotency_key_reused']);
        }
        if ($row && $row['status_code'] !== null) {
            $resp = json_decode((string)$row['response'], true) ?: [];
            header('Idempotent-Replayed: true');
            if ((int)$row['status_code'] === 201 && !empty($resp['url'])) {
                header('Location: ' . $resp['url']);
            }
            json_out($resp, (int)$row['status_code']);
        }
        if ($row && !$row['stale']) {
            api_error(409, 'A request with this Idempotency-Key is still being processed. Wait a moment and retry.',
                ['code' => 'request_in_progress']);
        }
        // an earlier attempt died without answering: take it over
        $pdo->prepare('UPDATE api_idempotency SET created_at = NOW() WHERE user_id = ? AND idem_key = ?')->execute([$uid, $key]);
    }
    $GLOBALS['api_idem'] = [$uid, $key];
    // if the request dies before answering (server error), forget the key so a retry runs again
    register_shutdown_function(function () use ($uid, $key): void {
        if (!empty($GLOBALS['api_idem'])) {
            try {
                db()->prepare('DELETE FROM api_idempotency WHERE user_id = ? AND idem_key = ? AND status_code IS NULL')->execute([$uid, $key]);
            } catch (Throwable) {
            }
        }
    });
}

/* ---------- reading your fixes ---------- */

/** GET /api/fixes[?status=draft|published][&kind=chat|script|article][&limit=50][&offset=0]: your own fixes, newest first. */
function api_list_fixes(): never
{
    $u = api_user();
    $where = ['f.user_id = ?'];
    $params = [(int)$u['id']];
    foreach (['status' => ['draft', 'published'], 'kind' => FIX_KINDS] as $k => $allowed) {
        if (isset($_GET[$k]) && $_GET[$k] !== '') {
            if (!in_array($_GET[$k], $allowed, true)) {
                api_error(422, "\"$k\" must be \"" . implode('" or "', $allowed) . '".');
            }
            $where[] = "f.$k = ?";
            $params[] = $_GET[$k];
        }
    }
    if (isset($_GET['source_ref']) && is_string($_GET['source_ref'])) {
        $where[] = 'f.source_ref = ?';
        $params[] = $_GET['source_ref'];
    }
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $cond = implode(' AND ', $where);
    $st = db()->prepare("SELECT COUNT(*) FROM fixes f WHERE $cond");
    $st->execute($params);
    $total = (int)$st->fetchColumn();
    $st = db()->prepare("SELECT f.*, u.display_name AS author FROM fixes f LEFT JOIN users u ON u.id = f.user_id
        WHERE $cond ORDER BY f.updated_at DESC, f.id DESC LIMIT ? OFFSET ?");
    $st->execute([...$params, $limit, $offset]);
    $rows = $st->fetchAll();
    $tags = tags_for(array_column($rows, 'id'));
    json_out([
        'total' => $total,
        'limit' => $limit,
        'offset' => $offset,
        'next_offset' => $offset + count($rows) < $total ? $offset + count($rows) : null,
        'fixes' => array_map(fn($f) => api_fix_out($f, $tags[$f['id']] ?? [], false), $rows),
    ]);
}

/** GET /api/fixes/{id}: one of your fixes, with its content, in the same shape you send. */
function api_get_fix(string $id): never
{
    $fix = api_own_fix(api_user(), $id);
    json_out(api_fix_out($fix, tags_for([$fix['id']])[$fix['id']] ?? [], true));
}

/* ---------- changing your fixes ---------- */

/**
 * PATCH /api/fixes/{id}  (JSON body): change only the fields you send. Same fields as POST,
 * plus "if_version" (refuse with 409 if the fix changed since you read that version).
 *   - "messages" replaces the whole conversation; "script" fields merge into the current script.
 *   - status: omitted = keep. Publishing a draft follows the account setting, like POST.
 *   - the result goes through the same checks as a new fix; a published fix that now trips the
 *     private-info scan (without ack_sensitive) or the slur filter goes back to draft.
 */
function api_update_fix(string $id): never
{
    $u = api_user();
    $fix = api_own_fix($u, $id);
    $in = api_json_body();

    $before = fix_form_data($fix);
    if (array_key_exists('if_version', $in)) {
        if (!is_string($in['if_version']) || $in['if_version'] === '') {
            api_error(422, 'Validation failed.', ['errors' => ['"if_version" must be the "version" string from GET /api/fixes/{id} or a previous update.']]);
        }
        if (!hash_equals(api_fix_version($fix, $before), $in['if_version'])) {
            api_error(409, 'This fix was changed after you read it. Fetch it again and re-apply your change.', [
                'code' => 'conflict',
                'version' => api_fix_version($fix, $before),
                'updated_at' => iso_date($fix['updated_at']),
            ]);
        }
    }
    foreach (['source_ref', 'id'] as $ro) {
        if (array_key_exists($ro, $in)) {
            api_error(422, 'Validation failed.', ['errors' => ["\"$ro\" can't be changed."]]);
        }
    }
    $requested = array_key_exists('status', $in) ? $in['status'] : null;
    if ($requested !== null && !in_array($requested, ['draft', 'published'], true)) {
        api_error(422, 'Validation failed.', ['errors' => ['"status" must be "draft" or "published".']]);
    }

    $data = api_fix_fields($in, $before);
    if (array_key_exists('messages', $in)) {
        $data['messages'] = api_messages_input($in['messages']);
    }
    $data = clean_fix_data($data);

    $tags = tags_for([$fix['id']])[$fix['id']] ?? [];
    $tagSet = function (string $raw): array {
        $t = array_keys(parse_tags($raw));
        sort($t);
        return $t;
    };
    $same = fn(array $a, array $b) => $a['title'] === $b['title'] && $a['summary'] === $b['summary']
        && $tagSet($a['tags']) === $tagSet($b['tags']) && $a['ai_used'] === $b['ai_used']
        && $a['kind'] === $b['kind'] && $a['messages'] == $b['messages']
        && ($a['kind'] !== 'script' || $a['script'] == $b['script'])
        && ($a['kind'] !== 'article' || $a['article'] === $b['article'])
        && (int)($a['superseded_by'] ?? 0) === (int)($b['superseded_by'] ?? 0)
        && ($a['internal_name'] ?? null) === ($b['internal_name'] ?? null);
    $contentSame = $same($data, clean_fix_data($before));
    if ($contentSame && ($requested === null || $requested === $fix['status'])) {
        json_out(['action' => 'unchanged', 'message' => 'Nothing to change.', 'draft_reason' => null, 'warnings' => [],
            'version' => api_fix_version($fix, $before)] + api_fix_out($fix, $tags, false));
    }

    if (array_key_exists('superseded_by', $data) && (int)$data['superseded_by'] !== (int)($fix['superseded_by'] ?? 0)
        && ($p = superseded_problem((int)$fix['id'], (int)$data['superseded_by']))) {
        api_error(422, 'Validation failed.', ['errors' => [$p]]);
    }
    if ($errors = validate_fix_data($data)) {
        api_error(422, 'Validation failed.', ['errors' => $errors]);
    }
    $mod = mod_check($data, (int)$u['id'], $fix, 'api');
    if ($mod['action'] === 'block') {
        api_error(422, 'Blocked: the change contains a slur or hate speech, which is not allowed. Profanity is fine; slurs are not.', [
            'code' => 'blocked_content',
            'errors' => array_map(fn($d) => 'Not allowed: ' . $d, mod_describe($mod['items'])),
        ]);
    }

    // Status: keep it unless asked; publishing follows the same rules as POST.
    $wanted = $requested ?? $fix['status'];
    $reason = null;
    $warnings = fix_sensitive_scan($data);
    if ($wanted === 'published' && $fix['status'] !== 'published' && $u['api_default_status'] !== 'published') {
        $wanted = 'draft';
        $reason = 'Your account saves API submissions as drafts, so it can\'t be published from the API. Review and publish it on the site.';
    }
    $data['status'] = $wanted;
    if ($data['status'] === 'published' && $warnings && empty($in['ack_sensitive'])) {
        $data['status'] = 'draft';
        $reason = ($fix['status'] === 'published' ? 'Moved back to draft' : 'Kept as a draft')
            . ' because it may contain private information (see warnings). Fix it, or resend with "ack_sensitive": true.';
    }
    $stillHeld = $mod['action'] === 'hold';
    if ($stillHeld) {
        $data['status'] = 'draft';
        $reason = 'Held for review by an admin: it contains a word that is often used as a slur ('
            . implode('; ', mod_describe($mod['items'])) . '). '
            . ($wanted === 'published' ? 'It will be published automatically if an admin approves it.' : 'An admin will review it.');
    }

    save_fix((int)$fix['id'], (int)$u['id'], $data);
    audit_fix_saved($fix, $before, $data);
    if ($stillHeld) {
        mod_hold((int)$fix['id'], (int)$u['id'], $data, $mod['items'], 'api', $wanted);
    } else {
        mod_release_if_clean((int)$fix['id'], $fix);
    }
    $new = find_fix((int)$fix['id']);
    $out = api_fix_out($new, tags_for([$new['id']])[$new['id']] ?? [], false);
    json_out([
        'action' => 'updated',
        'message' => ($new['status'] === 'published' ? 'Updated: ' : 'Updated (draft): ') . $out['url'] . ($reason ? ". $reason" : ''),
        'draft_reason' => $reason,
        'warnings' => $warnings,
        'version' => api_fix_version($new),
    ] + $out);
}

/** DELETE /api/fixes/{id}: permanently delete one of your fixes. */
function api_delete_fix(string $id): never
{
    $fix = api_own_fix(api_user(), $id);
    db()->prepare('DELETE FROM fixes WHERE id = ?')->execute([$fix['id']]);
    audit('fix.delete', "Deleted \"{$fix['title']}\"", ['fix_id' => (int)$fix['id']]);
    db()->exec('DELETE t FROM tags t LEFT JOIN fix_tags ft ON ft.tag_id = t.id WHERE ft.tag_id IS NULL');
    json_out(['action' => 'deleted', 'id' => (int)$fix['id'], 'title' => $fix['title'], 'message' => 'Deleted "' . $fix['title'] . '".']);
}

/**
 * POST /api/fixes  (JSON body)
 * {
 *   "title": "How do I ...?",
 *   "summary": "What fixed it (markdown)",
 *   "tags": ["AIX", "printing"]          // or "AIX, printing"
 *   "ai_used": "Claude",                 // optional, per fix: which AI the conversation was with
 *   "status": "draft" | "published",     // optional; see below
 *   "ack_sensitive": false,              // true = publish even if the private-info scan finds something
 *   "messages": [ {"role": "user"|"assistant", "content": "..."}, ... ]
 * }
 *
 * Script entries (a standalone script with a description; no conversation needed):
 *   "kind": "script", "script": {"code": "...", "filename": "rotate_logs.sh", "language": "bash"},
 *   "ai_used": "Human-written", "source_ref": "ops-scripts:backup/rotate_logs.sh"
 * With source_ref, sending the same file again doesn't duplicate it: unchanged -> 200 "unchanged";
 * changed -> 200 "updated" (only the script is replaced; the title, description and tags as
 * edited on the site are kept).
 *
 * Final status is decided by the user's account setting:
 *   - account = draft:     always draft (the site-side review step can't be skipped by a client)
 *   - account = published: published, unless the request says "draft", or the private-info
 *                          scan flags something and ack_sensitive isn't true (then draft + warnings)
 */
function api_create_fix(): never
{
    $u = api_user();

    $in = api_json_body();
    api_idempotency_begin($u);
    $data = api_fix_fields($in, empty_fix_form() + ['messages' => []]);
    $data['status'] = 'draft'; // decided below
    $data['messages'] = api_messages_input($in['messages'] ?? []);
    $sourceRef = is_scalar($in['source_ref'] ?? null) ? trim(clean_fix_text((string)$in['source_ref'])) : '';
    if ($sourceRef !== '' && $data['kind'] !== 'script') {
        api_error(422, 'Validation failed.', ['errors' => ['"source_ref" is only supported for script entries ("kind": "script").']]);
    }
    if (char_len($sourceRef) > 255) {
        api_error(422, 'Validation failed.', ['errors' => ['"source_ref" is too long (255 characters max).']]);
    }
    $data = clean_fix_data($data);
    if ($sourceRef !== '') {
        $data['source_ref'] = $sourceRef;
        $data['source_hash'] = sha1($data['script']['code']);
        $st = db()->prepare('SELECT id FROM fixes WHERE user_id = ? AND source_ref = ?');
        $st->execute([(int)$u['id'], $sourceRef]);
        if ($existingId = (int)$st->fetchColumn()) {
            api_update_imported_script($u, find_fix($existingId), $data, $in);
        }
    }
    if (array_key_exists('superseded_by', $data) && ($p = superseded_problem(null, (int)$data['superseded_by']))) {
        api_error(422, 'Validation failed.', ['errors' => [$p]]);
    }
    if ($errors = validate_fix_data($data)) {
        api_error(422, 'Validation failed.', ['errors' => $errors]);
    }
    $mod = mod_check($data, (int)$u['id'], null, 'api');
    if ($mod['action'] === 'block') {
        api_error(422, 'Blocked: the submission contains a slur or hate speech, which is not allowed. Profanity is fine; slurs are not.', [
            'code' => 'blocked_content',
            'errors' => array_map(fn($d) => 'Not allowed: ' . $d, mod_describe($mod['items'])),
        ]);
    }
    $warnings = fix_sensitive_scan($data);
    $requested = isset($in['status']) ? (string)$in['status'] : null;
    if ($requested !== null && !in_array($requested, ['draft', 'published'], true)) {
        api_error(422, 'Validation failed.', ['errors' => ['"status" must be "draft" or "published".']]);
    }

    // Decide the final status and explain it to the client.
    if ($u['api_default_status'] !== 'published') {
        $data['status'] = 'draft';
        $reason = 'Your account saves API submissions as drafts. Review and publish it on the site.';
    } elseif ($requested === 'draft') {
        $data['status'] = 'draft';
        $reason = 'Saved as a draft because the request asked for one.';
    } elseif ($warnings && empty($in['ack_sensitive'])) {
        $data['status'] = 'draft';
        $reason = 'Saved as a draft because it may contain private information (see warnings). Fix it on the site, or resend with "ack_sensitive": true.';
    } else {
        $data['status'] = 'published';
        $reason = null;
    }

    $held = $mod['action'] === 'hold';
    $wanted = $data['status'];
    if ($held) {
        $data['status'] = 'draft';
        $reason = 'Held for review by an admin: it contains a word that is often used as a slur ('
            . implode('; ', mod_describe($mod['items'])) . '). '
            . ($wanted === 'published' ? 'It will be published automatically if an admin approves it.' : 'An admin will review it.')
            . ' Or edit it on the site to remove the word.';
    }

    $id = save_fix(null, (int)$u['id'], $data);
    audit('fix.create', "Created \"{$data['title']}\" ({$data['status']})", ['fix_id' => $id, 'details' => ['kind' => $data['kind'], 'status' => $data['status'], 'key' => $u['key_name'] ?? null]]);
    if ($held) {
        mod_hold($id, (int)$u['id'], $data, $mod['items'], 'api', $wanted);
    }
    $fix = find_fix($id);
    $fixUrl = url(fix_url($fix));
    header('Location: ' . $fixUrl);
    json_out([
        'action' => 'created',
        'id' => $id,
        'url' => $fixUrl,
        'edit_url' => url('/fix/' . $id . '/edit'),
        'status' => $fix['status'],
        'kind' => $fix['kind'],
        'ai_used' => $fix['ai_used'],
        'message' => $fix['status'] === 'published' ? "Published: $fixUrl" : "Saved as draft: $fixUrl. $reason",
        'draft_reason' => $reason,
        'held_for_review' => $held,
        'warnings' => $warnings,
        'version' => api_fix_version($fix),
    ], 201);
}

/**
 * Re-import of a script entry (same source_ref). Unchanged file: nothing to do. Changed file: the
 * script is replaced and everything else (title, description, tags, AI used, status) stays as it
 * is on the site, except that a published entry goes back to draft if the new script is flagged.
 */
function api_update_imported_script(array $u, array $fix, array $new, array $in): never
{
    $fixUrl = url(fix_url($fix));
    $base = ['id' => (int)$fix['id'], 'url' => $fixUrl, 'edit_url' => url('/fix/' . $fix['id'] . '/edit'), 'kind' => $fix['kind']];
    if ($fix['source_hash'] === $new['source_hash']) {
        json_out(['action' => 'unchanged', 'status' => $fix['status'], 'message' => "Already imported and unchanged: $fixUrl"] + $base);
    }
    $data = fix_form_data($fix);
    $data['kind'] = 'script';
    $data['script'] = $new['script'];
    if ($errors = validate_fix_data($data)) {
        api_error(422, 'Validation failed.', ['errors' => $errors]);
    }
    $mod = mod_check($data, (int)$u['id'], $fix, 'api');
    if ($mod['action'] === 'block') {
        api_error(422, 'Blocked: the updated script contains a slur or hate speech, which is not allowed. Profanity is fine; slurs are not.', [
            'code' => 'blocked_content',
            'errors' => array_map(fn($d) => 'Not allowed: ' . $d, mod_describe($mod['items'])),
        ]);
    }
    $warnings = fix_sensitive_scan($data);
    $reason = null;
    $wanted = $data['status'];
    if ($mod['action'] === 'hold') {
        $data['status'] = 'draft';
        $reason = 'Held for review by an admin: the updated script contains a word that is often used as a slur ('
            . implode('; ', mod_describe($mod['items'])) . ').';
    } elseif ($data['status'] === 'published' && $warnings && empty($in['ack_sensitive'])) {
        $data['status'] = 'draft';
        $reason = 'Moved back to draft because the updated script may contain private information (see warnings). Fix it on the site, or resend with "ack_sensitive": true.';
    }
    save_fix((int)$fix['id'], (int)$u['id'], $data);
    db()->prepare('UPDATE fixes SET source_hash = ? WHERE id = ?')->execute([$new['source_hash'], (int)$fix['id']]);
    audit('fix.update', "Re-imported the script of \"{$fix['title']}\"", ['fix_id' => (int)$fix['id'], 'details' => ['fields' => ['script'], 'source_ref' => $fix['source_ref']]]);
    if ($mod['action'] === 'hold') {
        mod_hold((int)$fix['id'], (int)$u['id'], $data, $mod['items'], 'api', $wanted);
    } else {
        mod_release_if_clean((int)$fix['id'], $fix);
    }
    $fixUrl = url(fix_url(find_fix((int)$fix['id'])));
    $base['url'] = $fixUrl;
    json_out([
        'action' => 'updated',
        'status' => $data['status'],
        'message' => 'Updated the script' . ($data['status'] === 'published' ? ": $fixUrl" : " (draft): $fixUrl" . ($reason ? ". $reason" : '')),
        'draft_reason' => $reason,
        'held_for_review' => $mod['action'] === 'hold',
        'warnings' => $warnings,
    ] + $base);
}
