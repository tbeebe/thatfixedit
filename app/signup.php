<?php
declare(strict_types=1);

/*
 * Self sign-up (config 'allow_signup', default off): people create their own contributor account at
 * /signup. New accounts are ordinary contributors (no admin rights, no document import); admins get a
 * message about each one, and it's in the audit log. Limited per IP address, with a hidden field that
 * catches form-filling bots. Note: on a members-only site (auth_only), anyone who signs up can read it.
 */

const SIGNUPS_PER_IP_PER_HOUR = 5;
const RESERVED_USERNAMES = ['admin', 'administrator', 'root', 'system', 'support', 'help', 'api', 'mcp', 'www', 'mail', 'webmaster',
    'postmaster', 'hostmaster', 'security', 'abuse', 'noreply', 'no-reply', 'moderator', 'staff', 'official', 'anonymous', 'guest', 'test'];

function allow_signup(): bool
{
    $v = config('allow_signup', false);
    return $v === true || $v === 1 || (is_string($v) && in_array(strtolower(trim($v)), ['true', '1', 'on', 'yes'], true));
}

/** GET /signup */
function page_signup(array $vars = []): never
{
    if (!allow_signup()) {
        abort(404);
    }
    if (current_user()) {
        redirect('/');
    }
    csrf_token();
    render('signup', $vars + ['errors' => [], 'form' => ['username' => '', 'display_name' => ''], 'next' => safe_next($_GET['next'] ?? null)],
        ['title' => 'Create an account', 'robots' => 'noindex']);
}

/** POST /signup */
function do_signup(): never
{
    if (!allow_signup()) {
        abort(404);
    }
    check_csrf();
    $pdo = db();
    $ip = client_ip();
    $next = safe_next($_POST['next'] ?? null);
    $form = [
        'username' => strtolower(trim((string)($_POST['username'] ?? ''))),
        'display_name' => trim(preg_replace('/\s+/u', ' ', clean_text_line((string)($_POST['display_name'] ?? ''))) ?? ''),
    ];
    $pass = (string)($_POST['password'] ?? '');

    // Bots fill in every field, including this one people never see: pretend it worked, create nothing.
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        redirect('/login');
    }
    $st = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND username = '(signup)' AND attempted_at > NOW() - INTERVAL 1 HOUR");
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= SIGNUPS_PER_IP_PER_HOUR) {
        http_response_code(429);
        page_signup(['errors' => ['Too many accounts have been created from your network recently. Try again in an hour.'], 'form' => $form, 'next' => $next]);
    }

    $errors = [];
    if (!preg_match('/^[a-z0-9_.-]{3,50}$/', $form['username'])) {
        $errors[] = 'Username: 3–50 characters, using letters, numbers, dots, dashes and underscores.';
    } elseif (in_array($form['username'], RESERVED_USERNAMES, true)) {
        $errors[] = 'That username is reserved. Choose another.';
    } else {
        $st = $pdo->prepare('SELECT 1 FROM users WHERE username = ?');
        $st->execute([$form['username']]);
        if ($st->fetch()) {
            $errors[] = 'That username is taken. Choose another.';
        }
    }
    if ($form['display_name'] === '') {
        $form['display_name'] = $form['username'];
    } elseif (char_len($form['display_name']) > 100) {
        $errors[] = 'Name shown on your fixes: 100 characters max.';
    }
    $scan = mod_scan_fix(['title' => $form['username'] . ' ' . $form['display_name'], 'summary' => '', 'tags' => '', 'messages' => []]);
    if ($scan['block'] || $scan['review']) {
        $errors[] = 'Your username or name contains a word that isn\'t allowed here. Choose another.';
    }
    if (strlen($pass) < 10) {
        $errors[] = 'Password: at least 10 characters.';
    } elseif ($pass !== (string)($_POST['confirm_password'] ?? '')) {
        $errors[] = 'The two passwords don\'t match.';
    } elseif (strcasecmp($pass, $form['username']) === 0) {
        $errors[] = 'Your password can\'t be your username.';
    }
    if ($errors) {
        page_signup(['errors' => $errors, 'form' => $form, 'next' => $next]);
    }

    $pdo->prepare("INSERT INTO login_attempts (ip, username) VALUES (?, '(signup)')")->execute([$ip]); // counts toward the hourly limit
    $pdo->prepare('INSERT INTO users (username, display_name, password_hash) VALUES (?, ?, ?)')
        ->execute([$form['username'], char_cut($form['display_name'], 100), password_hash($pass, PASSWORD_DEFAULT)]);
    $uid = (int)$pdo->lastInsertId();
    $user = ['id' => $uid, 'username' => $form['username']];
    audit('user.signup', "Created their own account: {$form['username']} (\"{$form['display_name']}\")", ['user' => $user, 'target_user_id' => $uid]);
    foreach ($pdo->query('SELECT id FROM users WHERE is_admin = 1')->fetchAll(PDO::FETCH_COLUMN) as $admin) {
        send_message((int)$admin, 'note', "New account: {$form['display_name']} ({$form['username']})",
            "{$form['display_name']} created an account with the username {$form['username']}." . (auth_only() ? ' This library is members-only, so they can now read everything.' : '')
            . "\n\nManage accounts: " . url('/admin/users'));
    }

    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$uid]);
    flash('Welcome, ' . $form['display_name'] . '! Your account is ready.' . ($next === '/' ? ' Share a fix whenever you solve something.' : ''));
    redirect($next);
}
