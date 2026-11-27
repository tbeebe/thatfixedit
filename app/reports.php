<?php
/*
 * Reader reports on published fixes. Anyone can report (logged in or not); reports go to
 * the admins' Review page, grouped by fix. Reporters' IPs are only stored as a salted hash,
 * used to rate-limit and to fold repeat reports from the same person into one.
 */

const REPORT_REASONS = [
    'offensive' => ['Offensive', 'Hateful, harassing or abusive content'],
    'incorrect' => ['Incorrect', "The fix is wrong, outdated or doesn't work"],
    'dangerous' => ['Dangerous', 'Could cause data loss, a security hole or damage if followed'],
];
const REPORTS_PER_HOUR = 10; // per person (IP hash), across all fixes

function report_ip_hash(): string
{
    return hash_hmac('sha256', client_ip(), 'tfi-report|' . (config('db')['pass'] ?? '') . '|' . (config('db')['name'] ?? ''));
}

/**
 * Saves a report. Returns null on success or an error message.
 * A second report on the same fix by the same person updates their open report instead of adding one.
 */
function save_report(array $fix, string $reason, string $details, ?int $userId): ?string
{
    if (!isset(REPORT_REASONS[$reason])) {
        return 'Choose a reason.';
    }
    $details = trim(substr(str_replace("\r\n", "\n", $details), 0, 2000));
    $ip = report_ip_hash();
    $pdo = db();

    // Logged-in readers are told apart by account; anonymous ones by IP (so one office NAT
    // doesn't fold several members' reports into one)
    $st = $userId
        ? $pdo->prepare("SELECT id FROM fix_reports WHERE fix_id = ? AND status = 'open' AND user_id = ? LIMIT 1")
        : $pdo->prepare("SELECT id FROM fix_reports WHERE fix_id = ? AND status = 'open' AND user_id IS NULL AND ip_hash = ? LIMIT 1");
    $st->execute([$fix['id'], $userId ?: $ip]);
    if ($id = $st->fetchColumn()) {
        $pdo->prepare('UPDATE fix_reports SET reason = ?, details = ?, created_at = NOW() WHERE id = ?')
            ->execute([$reason, $details === '' ? null : $details, $id]);
        return null;
    }

    $st = $pdo->prepare('SELECT COUNT(*) FROM fix_reports WHERE ip_hash = ? AND created_at > NOW() - INTERVAL 1 HOUR');
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= REPORTS_PER_HOUR) {
        return 'You have sent a lot of reports in the last hour. Please try again later.';
    }
    $pdo->prepare('INSERT INTO fix_reports (fix_id, fix_title, reason, details, user_id, ip_hash) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$fix['id'], substr($fix['title'], 0, 200), $reason, $details === '' ? null : $details, $userId, $ip]);
    return null;
}

/** Fixes with open reports, most-reported first, each with its reports and per-reason counts. */
function open_report_groups(): array
{
    $rows = db()->query("SELECT r.*, u.display_name AS reporter_name, u.username AS reporter_username,
            f.title, f.slug, f.status AS fix_status, f.user_id AS owner_id, o.display_name AS owner_name, o.username AS owner_username
        FROM fix_reports r
        JOIN fixes f ON f.id = r.fix_id
        LEFT JOIN users u ON u.id = r.user_id
        LEFT JOIN users o ON o.id = f.user_id
        WHERE r.status = 'open' ORDER BY r.created_at DESC")->fetchAll();
    $groups = [];
    foreach ($rows as $r) {
        $g = &$groups[$r['fix_id']];
        $g ??= ['fix_id' => (int)$r['fix_id'], 'title' => $r['title'], 'slug' => $r['slug'], 'fix_status' => $r['fix_status'],
            'owner_id' => $r['owner_id'], 'owner_name' => $r['owner_name'], 'owner_username' => $r['owner_username'],
            'counts' => [], 'reports' => [], 'latest' => $r['created_at']];
        $g['counts'][$r['reason']] = ($g['counts'][$r['reason']] ?? 0) + 1;
        $g['reports'][] = $r;
        unset($g);
    }
    // Dangerous first, then by number of reports
    uasort($groups, fn($a, $b) => [isset($b['counts']['dangerous']), count($b['reports'])] <=> [isset($a['counts']['dangerous']), count($a['reports'])]);
    return array_values($groups);
}

function open_report_fix_count(): int
{
    try {
        return (int)db()->query("SELECT COUNT(DISTINCT fix_id) FROM fix_reports WHERE status = 'open' AND fix_id IS NOT NULL")->fetchColumn();
    } catch (PDOException) {
        return 0;
    }
}

function report_history(int $limit = 100): array
{
    return db()->query("SELECT r.*, f.slug, b.username AS resolved_by_name FROM fix_reports r
        LEFT JOIN fixes f ON f.id = r.fix_id LEFT JOIN users b ON b.id = r.resolved_by
        WHERE r.status <> 'open' ORDER BY r.resolved_at DESC, r.id DESC LIMIT " . (int)$limit)->fetchAll();
}

/** "incorrect (2), dangerous (1)" */
function report_summary(array $counts): string
{
    $parts = [];
    foreach (REPORT_REASONS as $k => [$label]) {
        if (!empty($counts[$k])) {
            $parts[] = strtolower($label) . ($counts[$k] > 1 ? " ({$counts[$k]})" : '');
        }
    }
    return implode(', ', $parts);
}

/**
 * An admin decides on all open reports for one fix.
 * $action: keep (dismiss the reports), ask (message the author, keep it live), unpublish, delete.
 * Returns a flash message.
 */
function resolve_reports(int $fixId, string $action, ?string $note, array $admin): string
{
    $pdo = db();
    $fix = find_fix($fixId);
    $st = $pdo->prepare("SELECT reason, COUNT(*) n FROM fix_reports WHERE fix_id = ? AND status = 'open' GROUP BY reason");
    $st->execute([$fixId]);
    $counts = array_map('intval', array_column($st->fetchAll(), 'n', 'reason'));
    if (!$fix || !$counts) {
        return 'Those reports were already handled.';
    }
    $summary = report_summary($counts);
    $owner = $fix['user_id'] ? (int)$fix['user_id'] : null;
    $adminId = (int)$admin['id'];
    $told = $owner && $owner !== $adminId ? ' The author has been sent a message.' : '';

    $close = function (string $status, string $taken) use ($pdo, $fixId, $note, $adminId) {
        $pdo->prepare("UPDATE fix_reports SET status = ?, action_taken = ?, admin_note = ?, resolved_at = NOW(), resolved_by = ?
            WHERE fix_id = ? AND status = 'open'")->execute([$status, $taken, $note, $adminId, $fixId]);
    };

    switch ($action) {
        case 'keep':
            $close('dismissed', 'kept');
            return 'Reports dismissed; "' . $fix['title'] . '" stays as it is. The author isn\'t told.';

        case 'ask':
            $close('actioned', 'asked');
            send_message($owner, 'note', 'Please review: ' . $fix['title'],
                "Readers reported your fix \"{$fix['title']}\" as $summary. It's still live, but please check it and update it if something needs fixing.",
                $fixId, $adminId, $note);
            return 'Asked the author to review "' . $fix['title'] . '". It stays live.' . $told;

        case 'unpublish':
            set_fix_status($fixId, 'draft');
            $close('actioned', 'unpublished');
            send_message($owner, 'unpublished', 'Unpublished: ' . $fix['title'],
                "After reader reports ($summary), an admin unpublished your fix \"{$fix['title']}\". It's hidden from the public and back in your drafts.\n\nEdit it to address the problem, then publish it again.",
                $fixId, $adminId, $note);
            return 'Unpublished "' . $fix['title'] . '".' . $told;

        case 'delete':
            $close('actioned', 'deleted'); // before the delete, while fix_id still links them
            $pdo->prepare('DELETE FROM fixes WHERE id = ?')->execute([$fixId]);
            $pdo->exec('DELETE t FROM tags t LEFT JOIN fix_tags ft ON ft.tag_id = t.id WHERE ft.tag_id IS NULL');
            send_message($owner, 'removed', 'Removed: ' . $fix['title'],
                "After reader reports ($summary), an admin deleted your fix \"{$fix['title']}\".", null, $adminId, $note);
            return 'Deleted "' . $fix['title'] . '".' . $told;
    }
    return 'Unknown action.';
}
