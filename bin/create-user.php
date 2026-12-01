<?php
declare(strict_types=1);

// Usage: php bin/create-user.php <username> "<Display Name>" [--admin] [--email=user@example.com]
// Prompts for the password (not echoed). Updates the password if the user exists.

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../app/bootstrap.php';

$args = array_values(array_filter(array_slice($argv, 1), fn($a) => $a !== '--admin' && !str_starts_with($a, '--email=')));
$admin = in_array('--admin', $argv, true);
$emailArg = null;
foreach ($argv as $a) {
    if (str_starts_with($a, '--email=')) {
        $emailArg = substr($a, 8);
    }
}
if (count($args) < 1) {
    fwrite(STDERR, "Usage: php bin/create-user.php <username> \"<Display Name>\" [--admin] [--email=user@example.com]\n");
    exit(1);
}
$username = strtolower($args[0]);
$display = $args[1] ?? $username;
if (!preg_match('/^[a-z0-9_.-]{3,50}$/', $username)) {
    fwrite(STDERR, "Username must be 3-50 chars: a-z 0-9 . _ -\n");
    exit(1);
}

$email = $emailArg === null ? null : normalize_email($emailArg);
if ($emailArg !== null) {
    $st = db()->prepare('SELECT id FROM users WHERE username = ?');
    $st->execute([$username]);
    if ($p = email_problem($email, (int)$st->fetchColumn())) {
        fwrite(STDERR, "$p\n");
        exit(1);
    }
}

$pass = getenv('TFI_PASSWORD') ?: '';
if ($pass === '') {
    fwrite(STDOUT, 'Password (10+ chars): ');
    system('stty -echo 2>/dev/null');
    $pass = rtrim((string)fgets(STDIN), "\r\n");
    system('stty echo 2>/dev/null');
    fwrite(STDOUT, "\n");
}
if (strlen($pass) < 10) {
    fwrite(STDERR, "Password must be at least 10 characters.\n");
    exit(1);
}

$hash = password_hash($pass, PASSWORD_DEFAULT);
db()->prepare('INSERT INTO users (username, display_name, email, password_hash, is_admin) VALUES (?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE display_name = VALUES(display_name), password_hash = VALUES(password_hash), is_admin = VALUES(is_admin)'
    . ($emailArg !== null ? ', email = VALUES(email)' : ''))
    ->execute([$username, $display, $email ?: null, $hash, $admin ? 1 : 0]);
echo "User '$username' saved" . ($admin ? ' (admin)' : '') . ".\n";
