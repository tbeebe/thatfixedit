<?php
declare(strict_types=1);

/*
 * Connect flow: how a tool gets its own API key without anyone copying and pasting one.
 * (The pattern is OAuth's "device authorization grant", RFC 8628, simplified.)
 *
 *   1. The tool calls POST /api/connect {"client_name": "My Discord bot"} and gets a device_code (secret,
 *      kept by the tool) and a short user_code, plus the URL to send the person to.
 *   2. The person opens /connect (logged in), enters or confirms the code, sees which tool is asking,
 *      and approves or denies.
 *   3. The tool polls POST /api/connect/token {"device_code": "..."} every few seconds. Once approved, the
 *      response contains a new API key named after the tool, shown that once. The person can revoke it
 *      on their Account page like any other key.
 */

const CONNECT_TTL = 900;              // seconds a code stays valid
const CONNECT_INTERVAL = 5;           // seconds between polls
const CONNECT_CODE_ALPHABET = 'BCDFGHJKLMNPQRSTVWXZ'; // no vowels (no accidental words), no 0/O or 1/I

function connect_user_code(): string
{
    $a = CONNECT_CODE_ALPHABET;
    $c = '';
    for ($i = 0; $i < 8; $i++) {
        $c .= $a[random_int(0, strlen($a) - 1)];
    }
    return substr($c, 0, 4) . '-' . substr($c, 4);
}

/** "bcdf ghjk", "BCDFGHJK" → "BCDF-GHJK"; '' if it can't be a code. */
function connect_normalize_code(string $s): string
{
    $s = strtoupper(preg_replace('/[^A-Za-z]/', '', $s) ?? '');
    return strlen($s) === 8 ? substr($s, 0, 4) . '-' . substr($s, 4) : '';
}

function connect_find_by_user_code(string $code): ?array
{
    $st = db()->prepare("SELECT * FROM api_connect_requests WHERE user_code = ? AND expires_at > NOW()");
    $st->execute([$code]);
    return $st->fetch() ?: null;
}

/* ---------- API (the tool) ---------- */

/** POST /api/connect {"client_name": "..."} */
function api_connect_start(): never
{
    public_rate_limit(); // no key yet: limited per IP like the public API
    $in = api_json_body();
    $name = char_cut(trim(preg_replace('/\s+/u', ' ', clean_text_line((string)($in['client_name'] ?? ''))) ?? ''), 100);
    if (char_len($name) < 2) {
        api_error(422, 'Validation failed.', ['errors' => ['Send {"client_name": "..."}: the name of your tool, shown to the person approving it and used as the key\'s name.']]);
    }
    $pdo = db();
    $pdo->exec("DELETE FROM api_connect_requests WHERE expires_at < NOW() - INTERVAL 1 DAY");
    $st = $pdo->prepare("SELECT COUNT(*) FROM api_connect_requests WHERE ip = ? AND status = 'pending' AND expires_at > NOW()");
    $st->execute([client_ip()]);
    if ((int)$st->fetchColumn() >= 10) {
        api_error(429, 'Too many connect requests waiting from your address. Finish or let them expire (15 minutes) first.', ['code' => 'rate_limited']);
    }
    $device = 'tfidc_' . bin2hex(random_bytes(24));
    for ($try = 0; $try < 5; $try++) {
        $code = connect_user_code();
        try {
            $pdo->prepare('INSERT INTO api_connect_requests (device_code_hash, user_code, client_name, ip, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ? SECOND)')
                ->execute([hash('sha256', $device), $code, $name, client_ip(), CONNECT_TTL]);
            break;
        } catch (PDOException $ex) {
            if ($try === 4 || $ex->getCode() !== '23000') {
                throw $ex; // not a duplicate code
            }
        }
    }
    json_out([
        'device_code' => $device,
        'user_code' => $code,
        'verification_url' => url('/connect'),
        'verification_url_complete' => url('/connect?code=' . $code),
        'expires_in' => CONNECT_TTL,
        'interval' => CONNECT_INTERVAL,
        'message' => "Open " . url('/connect') . " and enter the code $code to let \"$name\" post fixes as you.",
    ]);
}

/** POST /api/connect/token {"device_code": "..."} */
function api_connect_token(): never
{
    $in = api_json_body();
    $device = (string)($in['device_code'] ?? '');
    $pdo = db();
    $st = $pdo->prepare('SELECT *, (last_poll_at IS NOT NULL AND last_poll_at > NOW() - INTERVAL ? SECOND) AS too_soon,
        expires_at <= NOW() AS expired FROM api_connect_requests WHERE device_code_hash = ?');
    $st->execute([CONNECT_INTERVAL - 1, hash('sha256', $device)]);
    $r = $st->fetch();
    if (!$r || $r['expired'] || $r['status'] === 'used') {
        api_error(400, 'This code has expired or was already used. Start again with POST /api/connect.', ['code' => 'expired_token']);
    }
    if ($r['status'] === 'denied') {
        api_error(400, 'The person declined the request.', ['code' => 'access_denied']);
    }
    if ($r['too_soon']) {
        $pdo->prepare('UPDATE api_connect_requests SET last_poll_at = NOW() WHERE id = ?')->execute([$r['id']]);
        api_error(400, 'Polling too fast. Wait ' . CONNECT_INTERVAL . ' seconds between requests.', ['code' => 'slow_down', 'interval' => CONNECT_INTERVAL]);
    }
    $pdo->prepare('UPDATE api_connect_requests SET last_poll_at = NOW() WHERE id = ?')->execute([$r['id']]);
    if ($r['status'] === 'pending') {
        api_error(400, 'Waiting for the person to approve the request.', ['code' => 'authorization_pending', 'interval' => CONNECT_INTERVAL]);
    }
    // Approved: mark it used first, so the key can only ever be handed out once.
    $claim = $pdo->prepare("UPDATE api_connect_requests SET status = 'used' WHERE id = ? AND status = 'approved'");
    $claim->execute([$r['id']]);
    if ($claim->rowCount() !== 1) {
        api_error(400, 'This code was already used. Start again with POST /api/connect.', ['code' => 'expired_token']);
    }
    $key = issue_api_key((int)$r['user_id'], (string)$r['client_name'], 'connect');
    if ($key !== null) {
        $st = $pdo->prepare('SELECT id, username FROM users WHERE id = ?');
        $st->execute([$r['user_id']]);
        audit('key.create', 'API key "' . $r['client_name'] . '" issued to a connected tool', ['user' => $st->fetch() ?: null, 'details' => ['via' => 'connect']]);
    }
    if ($key === null) {
        api_error(409, 'The account already has ' . API_KEYS_PER_USER . ' API keys. Ask the person to revoke one on their Account page, then start again.', ['code' => 'too_many_keys']);
    }
    $st = $pdo->prepare('SELECT username, display_name, api_default_status FROM users WHERE id = ?');
    $st->execute([$r['user_id']]);
    $u = $st->fetch();
    json_out([
        'api_key' => $key,
        'key_name' => $r['client_name'],
        'username' => $u['username'],
        'display_name' => $u['display_name'],
        'default_status' => $u['api_default_status'],
        'message' => 'Store the key securely: it is only shown once. Send it as "Authorization: Bearer <key>".',
    ]);
}

/* ---------- web (the person) ---------- */

/** GET /connect[?code=XXXX-XXXX] */
function page_connect(?string $error = null, ?array $req = null, string $typed = ''): never
{
    require_login();
    csrf_token();
    $code = connect_normalize_code($typed !== '' ? $typed : (string)($_GET['code'] ?? ''));
    if ($req === null && $code !== '' && $error === null) {
        $req = connect_find_by_user_code($code);
        if (!$req || $req['status'] !== 'pending') {
            $error = 'That code isn\'t valid or has expired. Codes last 15 minutes; ask the tool for a new one.';
            $req = null;
        }
    }
    header('Cache-Control: no-store');
    render('connect', ['error' => $error, 'req' => $req, 'code' => $code !== '' ? $code : $typed], ['title' => 'Connect a tool', 'robots' => 'noindex']);
}

/** POST /connect: look up a typed code, or approve / deny. */
function do_connect(): never
{
    $u = require_login();
    check_csrf();
    $code = connect_normalize_code((string)($_POST['code'] ?? ''));
    $decision = (string)($_POST['decision'] ?? '');
    if ($code === '') {
        page_connect('Enter the 8-letter code the tool showed you, e.g. BCDF-GHJK.', null, (string)($_POST['code'] ?? ''));
    }
    $req = connect_find_by_user_code($code);
    if (!$req || $req['status'] !== 'pending') {
        page_connect('That code isn\'t valid or has expired. Codes last 15 minutes; ask the tool for a new one.', null, $code);
    }
    if ($decision === '') {
        page_connect(null, $req, $code); // show the confirmation
    }
    $status = $decision === 'approve' ? 'approved' : 'denied';
    $st = db()->prepare("UPDATE api_connect_requests SET status = ?, user_id = ? WHERE id = ? AND status = 'pending'");
    $st->execute([$status, $u['id'], $req['id']]);
    audit($status === 'approved' ? 'connect.approve' : 'connect.deny', ($status === 'approved' ? 'Approved' : 'Denied') . ' connecting the tool "' . $req['client_name'] . '"');
    if ($status === 'approved' && count(api_keys_for((int)$u['id'])) >= API_KEYS_PER_USER) {
        flash('Approved, but your account already has ' . API_KEYS_PER_USER . ' API keys, so the tool can\'t get one. Revoke a key you don\'t use, then connect the tool again.');
        redirect('/account#api-key');
    }
    flash($status === 'approved'
        ? '"' . $req['client_name'] . '" is connected. It will receive its own API key in a few seconds; you can revoke it below at any time.'
        : 'Request declined. "' . $req['client_name'] . '" won\'t get access.');
    redirect('/account#api-key');
}
