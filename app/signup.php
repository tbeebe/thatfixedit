<?php
declare(strict_types=1);

/*
 * Self sign-up (config 'signup_mode', default 'off'): people create their own contributor account at /signup.
 *   open      anyone can sign up and use the account straight away
 *   approval  accounts wait until an admin approves them on /admin/users
 *   code      sign-up needs the code in 'signup_code' (shared internally)
 * New accounts are ordinary contributors (no admin rights, no document import); admins get a message about
 * each one, and it's in the audit log. Limited per IP address (wrong codes count too), with a hidden field
 * that catches form-filling bots. On a members-only site with open sign-up, anyone who signs up can read it.
 */

const SIGNUPS_PER_IP_PER_HOUR = 5;
const RESERVED_USERNAMES = ['admin', 'administrator', 'root', 'system', 'support', 'help', 'api', 'mcp', 'www', 'mail', 'webmaster',
    'postmaster', 'hostmaster', 'security', 'abuse', 'noreply', 'no-reply', 'moderator', 'staff', 'official', 'anonymous', 'guest', 'test'];

const SIGNUP_MODES = ['off' => 'Off: admins add accounts', 'open' => 'Open sign-up', 'approval' => 'Admin approval', 'code' => 'Sign-up code'];

/** 'off', 'open', 'approval' or 'code'. ('allow_signup' => true from an older config means 'open'.) */
function signup_mode(): string
{
    $m = config('signup_mode');
    if (is_string($m) && isset(SIGNUP_MODES[$m])) {
        return $m === 'code' && signup_code() === '' ? 'off' : $m; // a code mode without a code can't be used
    }
    $legacy = config('allow_signup', false);
    return $legacy === true || (is_string($legacy) && in_array(strtolower(trim($legacy)), ['true', '1', 'on', 'yes'], true)) ? 'open' : 'off';
}

function signup_code(): string
{
    return trim((string)config('signup_code', ''));
}

function allow_signup(): bool
{
    return signup_mode() !== 'off';
}

function pending_user_count(): int
{
    try {
        return (int)db()->query('SELECT COUNT(*) FROM users WHERE approved = 0')->fetchColumn();
    } catch (PDOException) {
        return 0;
    }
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
    render('signup', $vars + ['errors' => [], 'form' => ['username' => '', 'display_name' => '', 'email' => ''], 'next' => safe_next($_GET['next'] ?? null)],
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
    $mode = signup_mode();
    $form = [
        'username' => strtolower(trim((string)($_POST['username'] ?? ''))),
        'display_name' => trim(preg_replace('/\s+/u', ' ', clean_text_line((string)($_POST['display_name'] ?? ''))) ?? ''),
        'email' => trim((string)($_POST['email'] ?? '')),
    ];
    $email = normalize_email($form['email']);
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
    if ($mode === 'code' && !hash_equals(strtolower(signup_code()), strtolower(trim((string)($_POST['signup_code'] ?? ''))))) {
        // Wrong codes count toward the hourly limit, so the code can't be guessed by trying.
        $pdo->prepare("INSERT INTO login_attempts (ip, username) VALUES (?, '(signup)')")->execute([$ip]);
        page_signup(['errors' => ['That sign-up code isn\'t right. Ask whoever invited you for the current code.'], 'form' => $form, 'next' => $next]);
    }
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
    if ($p = email_problem($email)) {
        $errors[] = $p;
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
    $pending = $mode === 'approval';
    $pdo->prepare('INSERT INTO users (username, display_name, email, password_hash, approved) VALUES (?, ?, ?, ?, ?)')
        ->execute([$form['username'], char_cut($form['display_name'], 100), $email ?: null, password_hash($pass, PASSWORD_DEFAULT), $pending ? 0 : 1]);
    $uid = (int)$pdo->lastInsertId();
    $user = ['id' => $uid, 'username' => $form['username']];
    audit('user.signup', "Created their own account: {$form['username']} (\"{$form['display_name']}\")" . ($pending ? ', waiting for approval' : ($mode === 'code' ? ', with the sign-up code' : '')),
        ['user' => $user, 'target_user_id' => $uid]);
    foreach ($pdo->query('SELECT id FROM users WHERE is_admin = 1 AND approved = 1')->fetchAll(PDO::FETCH_COLUMN) as $admin) {
        send_message((int)$admin, 'note', ($pending ? 'Account waiting for approval: ' : 'New account: ') . "{$form['display_name']} ({$form['username']})",
            "{$form['display_name']} created an account with the username {$form['username']}."
            . ($pending ? ' They can\'t log in until an admin approves it.' : (auth_only() ? ' This library is members-only, so they can now read everything.' : ''))
            . "\n\n" . ($pending ? 'Approve or reject it: ' : 'Manage accounts: ') . url('/admin/users'));
    }
    if ($pending) {
        render('signup_pending', ['name' => $form['display_name']], ['title' => 'Account created', 'robots' => 'noindex']);
    }

    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$uid]);
    flash('Welcome, ' . $form['display_name'] . '! Your account is ready.' . ($next === '/' ? ' Share a fix whenever you solve something.' : ''));
    redirect($next);
}
