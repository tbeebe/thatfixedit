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
        'default_status' => $u['api_default_status'],
        'unread_messages' => unread_message_count((int)$u['id']),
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
        'messages' => array_map(fn($m) => [
            'id' => (int)$m['id'],
            'kind' => $m['kind'],
            'subject' => $m['subject'],
            'body' => $m['body'],
            'note' => $m['note'],
            'from' => $m['sender_id'] ? 'Admin (' . ($m['sender_name'] ?? 'former admin') . ')' : config('site_name'),
            'fix_id' => $m['fix_id'] ? (int)$m['fix_id'] : null,
            'fix_url' => $m['fix_id'] && $m['fix_slug'] ? url(fix_url(['id' => $m['fix_id'], 'slug' => $m['fix_slug']])) : null,
            'fix_status' => $m['fix_status'],
            'read' => $m['read_at'] !== null,
            'created_at' => iso_date($m['created_at']),
        ], $rows),
    ]);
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
        'ai_used' => normalize_ai_used(is_scalar($in['ai_used'] ?? null) ? (string)$in['ai_used'] : null),
        'status'  => 'draft', // decided below
        'kind'    => (($in['kind'] ?? '') === 'script' || is_array($in['script'] ?? null)) ? 'script' : 'chat',
        'script'  => script_input(is_array($in['script'] ?? null) ? $in['script'] : []),
        'messages' => [],
    ];
    $sourceRef = is_scalar($in['source_ref'] ?? null) ? trim(clean_fix_text((string)$in['source_ref'])) : '';
    if ($sourceRef !== '' && $data['kind'] !== 'script') {
        api_error(422, 'Validation failed.', ['errors' => ['"source_ref" is only supported for script entries ("kind": "script").']]);
    }
    if (strlen($sourceRef) > 255) {
        api_error(422, 'Validation failed.', ['errors' => ['"source_ref" is too long (255 characters max).']]);
    }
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
