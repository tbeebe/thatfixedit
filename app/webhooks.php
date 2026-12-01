<?php
declare(strict_types=1);

/*
 * Webhooks: push instead of polling.
 *
 * Each user can set one URL. Every new message to them (a fix held for review, approved, not approved,
 * removed, published or unpublished by an admin, or a note from an admin) is POSTed there as JSON, in the
 * same shape as GET /api/messages, signed with HMAC-SHA256 using the user's secret.
 *
 * Deliveries are queued in webhook_deliveries and sent at the end of the request that created them.
 * Failures are retried with backoff (1 min, 5 min, 30 min, 2 h, 12 h) by bin/deliver-webhooks.php, run
 * from cron, and also whenever another delivery goes out. After WEBHOOK_DISABLE_AFTER consecutive
 * failures the webhook is switched off and the user is told.
 *
 * Only public addresses are allowed (no localhost, private or link-local ranges), checked when the URL
 * is saved and again at every delivery, and the connection goes to the address that was checked, so DNS
 * can't be switched in between. Redirects aren't followed.
 */

const WEBHOOK_RETRY_DELAYS = [60, 300, 1800, 7200, 43200]; // seconds after attempts 1..5; attempt 6 is the last
const WEBHOOK_DISABLE_AFTER = 50;                           // consecutive failed attempts
const WEBHOOK_TIMEOUT = 5;                                  // seconds per attempt

function webhook_for(int $userId): ?array
{
    $st = db()->prepare('SELECT * FROM webhooks WHERE user_id = ?');
    $st->execute([$userId]);
    return $st->fetch() ?: null;
}

function webhook_new_secret(): string
{
    return 'whsec_' . bin2hex(random_bytes(24));
}

/** Recent deliveries for the account page / API. */
function webhook_recent_deliveries(int $userId, int $limit = 10): array
{
    $st = db()->prepare('SELECT id, event, status, attempts, last_status, last_error, created_at, delivered_at, next_attempt_at
        FROM webhook_deliveries WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, min(50, $limit)));
    $st->execute([$userId]);
    return $st->fetchAll();
}

/* ---------- URL safety ---------- */

/** True for an address the server may connect to (public unicast only). */
function webhook_ip_allowed(string $ip): bool
{
    if (config('webhook_allow_private', false) === true) {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false; // testing only
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return false;
    }
    // Ranges PHP's flags don't cover: carrier-grade NAT, benchmarking, IPv4-mapped/translated IPv6.
    foreach (['100.64.0.0/10', '198.18.0.0/15', '192.0.0.0/24'] as $cidr) {
        [$net, $bits] = explode('/', $cidr);
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            && (ip2long($ip) & (-1 << (32 - (int)$bits))) === (ip2long($net) & (-1 << (32 - (int)$bits)))) {
            return false;
        }
    }
    return !preg_match('/^(::ffff:|64:ff9b:)/i', $ip);
}

/**
 * Check a webhook URL. Returns ['host', 'port', 'path', 'scheme', 'ips' => [...]] or ['error' => message].
 * $resolve = false skips DNS (format check only).
 */
function webhook_check_url(string $url, bool $resolve = true): array
{
    $url = trim($url);
    if (strlen($url) > 500) {
        return ['error' => 'The URL is too long (500 characters max).'];
    }
    $p = parse_url($url);
    $scheme = strtolower((string)($p['scheme'] ?? ''));
    $allowHttp = is_test_site() || config('webhook_allow_private', false) === true;
    if (!$p || !in_array($scheme, $allowHttp ? ['https', 'http'] : ['https'], true) || empty($p['host'])) {
        return ['error' => 'Use a full https:// URL, e.g. https://example.com/hooks/thatfixedit.'];
    }
    if (isset($p['user']) || isset($p['pass'])) {
        return ['error' => 'Don\'t put a username or password in the URL. Check the signature instead (see the API docs).'];
    }
    $host = strtolower(trim($p['host'], '[]'));
    $port = (int)($p['port'] ?? ($scheme === 'https' ? 443 : 80));
    $path = ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
    $out = ['scheme' => $scheme, 'host' => $host, 'port' => $port, 'path' => $path, 'ips' => []];
    if (!$resolve) {
        return $out;
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips = [$host];
    } else {
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || !str_contains($host, '.')) {
            return ['error' => 'That address isn\'t reachable from the internet. Webhooks need a public URL.'];
        }
        $ips = gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $r) {
            if (!empty($r['ipv6'])) {
                $ips[] = $r['ipv6'];
            }
        }
        if (!$ips) {
            return ['error' => "The host name $host doesn't resolve."];
        }
    }
    foreach ($ips as $ip) {
        if (!webhook_ip_allowed($ip)) {
            return ['error' => 'That address points to a private or local network. Webhooks need a public URL.'];
        }
    }
    $out['ips'] = array_values(array_unique($ips));
    return $out;
}

/* ---------- sending ---------- */

/**
 * POST one signed delivery. Returns [HTTP status (0 = none), error or null].
 * Connects to the checked IP, with the real host name for TLS and the Host header.
 */
function webhook_post(array $hook, string $event, string $body, int $deliveryId): array
{
    $u = webhook_check_url((string)$hook['url']);
    if (isset($u['error'])) {
        return [0, $u['error']];
    }
    $ip = $u['ips'][0];
    $ipHost = str_contains($ip, ':') ? "[$ip]" : $ip;
    $target = "{$u['scheme']}://$ipHost:{$u['port']}{$u['path']}";
    $ts = (string)time();
    $sig = hash_hmac('sha256', "$ts.$body", (string)$hook['secret']);
    $hostHeader = $u['host'] . (in_array($u['port'], [80, 443], true) ? '' : ':' . $u['port']);
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", [
                "Host: $hostHeader",
                'Content-Type: application/json',
                'User-Agent: ' . preg_replace('/[^A-Za-z0-9.-]+/', '-', (string)config('site_name')) . '-webhooks/1.0 (+' . url('/') . ')',
                "X-TFI-Event: $event",
                "X-TFI-Delivery: $deliveryId",
                "X-TFI-Timestamp: $ts",
                "X-TFI-Signature: sha256=$sig",
            ]),
            'content' => $body,
            'timeout' => WEBHOOK_TIMEOUT,
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0,
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $u['host'], 'SNI_enabled' => true],
    ]);
    $start = microtime(true);
    $resp = @file_get_contents($target, false, $ctx, 0, 4096);
    $headers = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : [];
    $status = (isset($headers[0]) && preg_match('~^HTTP/\S+\s+(\d{3})~', $headers[0], $m)) ? (int)$m[1] : 0;
    if ($status === 0) {
        $err = error_get_last()['message'] ?? 'no response';
        $err = microtime(true) - $start >= WEBHOOK_TIMEOUT - 0.2 ? 'timed out after ' . WEBHOOK_TIMEOUT . ' s' : preg_replace('/^.*?:\s*/', '', $err);
        return [0, char_cut((string)$err, 250)];
    }
    if ($status >= 200 && $status < 300) {
        return [$status, null];
    }
    return [$status, $status >= 300 && $status < 400 ? "HTTP $status (redirects aren't followed: use the final URL)" : "HTTP $status"];
}

/** Try one queued delivery now and record the result. Returns true when delivered. */
function webhook_attempt(array $d): bool
{
    $pdo = db();
    $hook = webhook_for((int)$d['user_id']);
    if (!$hook || $hook['disabled_at'] !== null) {
        $pdo->prepare("UPDATE webhook_deliveries SET status = 'failed', last_error = ? WHERE id = ?")
            ->execute([$hook ? 'webhook switched off' : 'webhook removed', $d['id']]);
        return false;
    }
    [$status, $error] = webhook_post($hook, (string)$d['event'], (string)$d['payload'], (int)$d['id']);
    $attempts = (int)$d['attempts'] + 1;
    if ($error === null) {
        $pdo->prepare("UPDATE webhook_deliveries SET status = 'delivered', attempts = ?, last_status = ?, last_error = NULL, delivered_at = NOW() WHERE id = ?")
            ->execute([$attempts, $status, $d['id']]);
        $pdo->prepare('UPDATE webhooks SET failures = 0, last_attempt_at = NOW(), last_status = ?, last_error = NULL WHERE user_id = ?')
            ->execute([$status, $d['user_id']]);
        return true;
    }
    $delay = WEBHOOK_RETRY_DELAYS[$attempts - 1] ?? null;
    $pdo->prepare('UPDATE webhook_deliveries SET status = ?, attempts = ?, last_status = ?, last_error = ?,
        next_attempt_at = NOW() + INTERVAL ? SECOND WHERE id = ?')
        ->execute([$delay === null ? 'failed' : 'pending', $attempts, $status, $error, $delay ?? 0, $d['id']]);
    $pdo->prepare('UPDATE webhooks SET failures = failures + 1, last_attempt_at = NOW(), last_status = ?, last_error = ? WHERE user_id = ?')
        ->execute([$status, $error, $d['user_id']]);
    if ((int)$hook['failures'] + 1 >= WEBHOOK_DISABLE_AFTER) {
        $pdo->prepare('UPDATE webhooks SET disabled_at = NOW() WHERE user_id = ? AND disabled_at IS NULL')->execute([$d['user_id']]);
        $pdo->prepare("UPDATE webhook_deliveries SET status = 'failed', last_error = 'webhook switched off' WHERE user_id = ? AND status = 'pending'")
            ->execute([$d['user_id']]);
        send_message((int)$d['user_id'], 'note', 'Your webhook was switched off',
            'Deliveries to ' . $hook['url'] . ' failed ' . WEBHOOK_DISABLE_AFTER . " times in a row (last error: $error), so the webhook was switched off. "
            . 'Fix the endpoint, then save the webhook again on your Account page to switch it back on. Messages are still available under Messages and through GET /api/messages.');
    }
    return false;
}

/** Send due deliveries (oldest first). $userId limits it to one user. Returns how many were attempted. */
function webhook_deliver_due(int $max = 20, ?int $userId = null): int
{
    $sql = "SELECT * FROM webhook_deliveries WHERE status = 'pending' AND next_attempt_at <= NOW()" . ($userId ? ' AND user_id = ?' : '')
        . ' ORDER BY next_attempt_at, id LIMIT ' . max(1, $max);
    $st = db()->prepare($sql);
    $st->execute($userId ? [$userId] : []);
    $n = 0;
    foreach ($st->fetchAll() as $d) {
        // Claim it, so a cron run and a request can't both send it.
        $claim = db()->prepare("UPDATE webhook_deliveries SET next_attempt_at = NOW() + INTERVAL 120 SECOND WHERE id = ? AND status = 'pending' AND next_attempt_at <= NOW()");
        $claim->execute([$d['id']]);
        if ($claim->rowCount() === 1) {
            webhook_attempt($d);
            $n++;
        }
    }
    return $n;
}

/** Queue a delivery for a user's webhook (if they have an active one) and send it when this request ends. */
function webhook_enqueue(int $userId, string $event, array $data): void
{
    try {
        $hook = webhook_for($userId);
    } catch (PDOException) {
        return; // migration not applied yet
    }
    if (!$hook || $hook['disabled_at'] !== null) {
        return;
    }
    $pdo = db();
    $pdo->prepare('INSERT INTO webhook_deliveries (user_id, event, payload) VALUES (?, ?, ?)')->execute([$userId, $event, '{}']);
    $id = (int)$pdo->lastInsertId();
    $payload = json_encode(['event' => $event, 'delivery_id' => $id, 'created_at' => date('c')] + $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $pdo->prepare('UPDATE webhook_deliveries SET payload = ? WHERE id = ?')->execute([$payload, $id]);
    static $registered = false;
    if (!$registered) {
        $registered = true;
        register_shutdown_function(function (): void {
            try {
                webhook_deliver_due(5); // this request's deliveries, plus any retries that are due
            } catch (Throwable $ex) {
                error_log('[thatfixedit] webhook delivery: ' . $ex->getMessage());
            }
        });
    }
}

/** Called by send_message() for every new message. */
function webhook_message_created(int $userId, int $messageId): void
{
    $m = user_message_by_id($messageId);
    if ($m) {
        webhook_enqueue($userId, 'message.created', ['message' => message_out($m)]);
    }
}

/** Send a test delivery right away. Returns [delivered, status, error]. */
function webhook_test(int $userId): array
{
    $hook = webhook_for($userId);
    if (!$hook) {
        return [false, 0, 'No webhook is set.'];
    }
    $pdo = db();
    $pdo->prepare("INSERT INTO webhook_deliveries (user_id, event, payload) VALUES (?, 'ping', '{}')")->execute([$userId]);
    $id = (int)$pdo->lastInsertId();
    $payload = json_encode(['event' => 'ping', 'delivery_id' => $id, 'created_at' => date('c'),
        'message' => 'Test delivery from ' . config('site_name') . '. If you can read this, the webhook works.'], JSON_UNESCAPED_SLASHES);
    $pdo->prepare('UPDATE webhook_deliveries SET payload = ?, next_attempt_at = NOW() + INTERVAL 1 DAY WHERE id = ?')->execute([$payload, $id]);
    [$status, $error] = webhook_post($hook, 'ping', $payload, $id);
    $pdo->prepare('UPDATE webhook_deliveries SET status = ?, attempts = 1, last_status = ?, last_error = ?, delivered_at = IF(? IS NULL, NOW(), NULL) WHERE id = ?')
        ->execute([$error === null ? 'delivered' : 'failed', $status, $error, $error, $id]);
    $pdo->prepare('UPDATE webhooks SET last_attempt_at = NOW(), last_status = ?, last_error = ? WHERE user_id = ?')->execute([$status, $error, $userId]);
    return [$error === null, $status, $error];
}

/**
 * Create or change a user's webhook. Returns ['secret' => new secret or null] or ['error' => message].
 * A new webhook, or $rotate, gets a new secret. Saving switches a disabled webhook back on.
 */
function webhook_save(int $userId, string $url, bool $rotate = false): array
{
    $check = webhook_check_url($url);
    if (isset($check['error'])) {
        return ['error' => $check['error']];
    }
    $url = trim($url);
    $existing = webhook_for($userId);
    $secret = (!$existing || $rotate) ? webhook_new_secret() : null;
    if ($existing) {
        db()->prepare('UPDATE webhooks SET url = ?, secret = COALESCE(?, secret), failures = 0, disabled_at = NULL WHERE user_id = ?')
            ->execute([$url, $secret, $userId]);
    } else {
        db()->prepare('INSERT INTO webhooks (user_id, url, secret) VALUES (?, ?, ?)')->execute([$userId, $url, $secret]);
    }
    audit('webhook.set', ($existing ? 'Changed' : 'Set') . " the webhook to $url" . ($rotate ? ' (new secret)' : ''));
    return ['secret' => $secret];
}

function webhook_delete(int $userId): void
{
    if (webhook_for($userId)) {
        audit('webhook.delete', 'Removed the webhook');
    }
    db()->prepare('DELETE FROM webhooks WHERE user_id = ?')->execute([$userId]);
    db()->prepare("UPDATE webhook_deliveries SET status = 'failed', last_error = 'webhook removed' WHERE user_id = ? AND status = 'pending'")->execute([$userId]);
}

/** The webhook as the API and account page describe it (never the secret). */
function webhook_out(?array $hook): array
{
    if (!$hook) {
        return ['url' => null, 'active' => false];
    }
    return [
        'url' => $hook['url'],
        'active' => $hook['disabled_at'] === null,
        'created_at' => iso_date($hook['created_at']),
        'disabled_at' => $hook['disabled_at'] ? iso_date($hook['disabled_at']) : null,
        'consecutive_failures' => (int)$hook['failures'],
        'last_attempt_at' => $hook['last_attempt_at'] ? iso_date($hook['last_attempt_at']) : null,
        'last_status' => $hook['last_status'] !== null ? (int)$hook['last_status'] : null,
        'last_error' => $hook['last_error'],
    ];
}

/* ---------- account page ---------- */

function account_webhook_action(int $userId, string $action): never
{
    if ($action === 'webhook_delete') {
        webhook_delete($userId);
        flash('Webhook removed.');
        redirect('/account#webhook');
    }
    if ($action === 'webhook_test') {
        [$ok, $status, $error] = webhook_test($userId);
        flash($ok ? "Test delivered (HTTP $status)." : "Test failed: $error");
        redirect('/account#webhook');
    }
    $hook = webhook_for($userId);
    $url = $action === 'webhook_rotate' ? (string)($hook['url'] ?? '') : (string)($_POST['webhook_url'] ?? '');
    $res = webhook_save($userId, $url, $action === 'webhook_rotate');
    if (isset($res['error'])) {
        page_account($res['error']);
    }
    if ($res['secret'] !== null) {
        $_SESSION['new_webhook_secret'] = $res['secret'];
    }
    flash($action === 'webhook_rotate' ? 'New signing secret created. The old one no longer signs deliveries.' : 'Webhook saved.');
    redirect('/account#webhook');
}

/* ---------- API ---------- */

/** GET /api/webhook */
function api_webhook_get(): never
{
    $u = api_user();
    $hook = webhook_for((int)$u['id']);
    json_out(webhook_out($hook) + ['recent_deliveries' => array_map(fn($d) => [
        'id' => (int)$d['id'], 'event' => $d['event'], 'status' => $d['status'], 'attempts' => (int)$d['attempts'],
        'last_status' => $d['last_status'] !== null ? (int)$d['last_status'] : null, 'last_error' => $d['last_error'],
        'created_at' => iso_date($d['created_at']), 'delivered_at' => $d['delivered_at'] ? iso_date($d['delivered_at']) : null,
    ], $hook ? webhook_recent_deliveries((int)$u['id']) : [])]);
}

/** PUT /api/webhook {"url": "...", "rotate_secret": false} */
function api_webhook_put(): never
{
    $u = api_user();
    $in = api_json_body();
    if (!is_string($in['url'] ?? null)) {
        api_error(422, 'Validation failed.', ['errors' => ['Send {"url": "https://..."}.']]);
    }
    $res = webhook_save((int)$u['id'], $in['url'], ($in['rotate_secret'] ?? false) === true);
    if (isset($res['error'])) {
        api_error(422, 'Validation failed.', ['errors' => [$res['error']]]);
    }
    json_out(webhook_out(webhook_for((int)$u['id'])) + ['secret' => $res['secret'],
        'message' => $res['secret'] !== null ? 'Store the secret now: it is only shown once. Use it to check the X-TFI-Signature header.' : 'Webhook saved.']);
}

/** DELETE /api/webhook */
function api_webhook_delete(): never
{
    $u = api_user();
    webhook_delete((int)$u['id']);
    json_out(['url' => null, 'active' => false, 'message' => 'Webhook removed.']);
}

/** POST /api/webhook/test */
function api_webhook_test(): never
{
    $u = api_user();
    if (!webhook_for((int)$u['id'])) {
        api_error(404, 'No webhook is set. Create one with PUT /api/webhook.');
    }
    [$ok, $status, $error] = webhook_test((int)$u['id']);
    json_out(['delivered' => $ok, 'status' => $status ?: null, 'error' => $error]);
}
