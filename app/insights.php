<?php
declare(strict_types=1);

/*
 * "This worked for me", analytics (views, downloads, searches) and recognition (contributors page,
 * profiles, the monthly "your fixes helped" message).
 */

/* ======================= "This worked for me" ======================= */

function worked_count(int $fixId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM fix_confirmations WHERE fix_id = ?');
    $st->execute([$fixId]);
    return (int)$st->fetchColumn();
}

/** Recent confirmations with names and notes, newest first. */
function worked_list(int $fixId, int $limit = 20): array
{
    $st = db()->prepare('SELECT c.user_id, c.note, c.created_at, u.display_name FROM fix_confirmations c JOIN users u ON u.id = c.user_id
        WHERE c.fix_id = ? ORDER BY c.created_at DESC LIMIT ' . max(1, $limit));
    $st->execute([$fixId]);
    return $st->fetchAll();
}

function worked_by(int $fixId, int $userId): ?array
{
    $st = db()->prepare('SELECT note, created_at FROM fix_confirmations WHERE fix_id = ? AND user_id = ?');
    $st->execute([$fixId, $userId]);
    return $st->fetch() ?: null;
}

/** Why this user can't confirm this fix, or null if they can. */
function worked_refusal(array $fix, array $user): ?string
{
    if ($fix['status'] !== 'published') {
        return 'Only published fixes can be confirmed.';
    }
    if ((int)$fix['user_id'] === (int)$user['id']) {
        return 'You can\'t confirm your own fix.';
    }
    return null;
}

/** Add (or update the note of) a confirmation. */
function worked_add(array $fix, array $user, string $note): void
{
    $note = char_cut(trim(preg_replace('/\s+/u', ' ', clean_text_line($note)) ?? ''), 200);
    $isNew = worked_by((int)$fix['id'], (int)$user['id']) === null;
    db()->prepare('INSERT INTO fix_confirmations (fix_id, user_id, note) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE note = VALUES(note)')
        ->execute([$fix['id'], $user['id'], $note === '' ? null : $note]);
    if ($isNew) {
        audit('fix.worked', "Confirmed \"{$fix['title']}\" worked" . ($note !== '' ? " ($note)" : ''), ['fix_id' => (int)$fix['id']]);
    }
}

function worked_remove(array $fix, array $user): void
{
    $st = db()->prepare('DELETE FROM fix_confirmations WHERE fix_id = ? AND user_id = ?');
    $st->execute([$fix['id'], $user['id']]);
    if ($st->rowCount()) {
        audit('fix.worked_removed', "Withdrew confirmation of \"{$fix['title']}\"", ['fix_id' => (int)$fix['id']]);
    }
}

/** POST /fix/{id}/worked  (action=add|remove, note) */
function do_worked(string $id): never
{
    $user = require_login();
    check_csrf();
    $fix = find_fix((int)$id);
    if (!$fix || ($fix['status'] !== 'published' && !can_edit($fix))) {
        abort(404);
    }
    if (($_POST['action'] ?? '') === 'remove') {
        worked_remove($fix, $user);
        flash('Your confirmation was removed.');
    } elseif ($why = worked_refusal($fix, $user)) {
        flash($why);
    } else {
        worked_add($fix, $user, (string)($_POST['note'] ?? ''));
        flash('Thanks! Your confirmation helps others trust this fix.');
    }
    redirect(fix_url($fix) . '#worked');
}

/** POST /api/fixes/{id}/worked {"note": "..."} — any published fix except your own. */
function api_worked_add(string $id): never
{
    $u = api_user();
    $fix = find_fix((int)$id);
    if (!$fix || $fix['status'] !== 'published') {
        api_error(404, 'No published fix with that ID.');
    }
    if ($why = worked_refusal($fix, $u)) {
        api_error(422, 'Validation failed.', ['errors' => [$why]]);
    }
    $in = api_json_body();
    worked_add($fix, $u, is_scalar($in['note'] ?? null) ? (string)$in['note'] : '');
    json_out(['fix_id' => (int)$fix['id'], 'worked' => true, 'worked_count' => worked_count((int)$fix['id'])]);
}

/** DELETE /api/fixes/{id}/worked */
function api_worked_remove(string $id): never
{
    $u = api_user();
    $fix = find_fix((int)$id);
    if (!$fix) {
        api_error(404, 'No fix with that ID.');
    }
    worked_remove($fix, $u);
    json_out(['fix_id' => (int)$fix['id'], 'worked' => false, 'worked_count' => worked_count((int)$fix['id'])]);
}

/* ======================= analytics: recording ======================= */

/** Requests that shouldn't count as a person reading: crawlers, link previews, scripts, monitors. */
function is_bot_request(): bool
{
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    return $ua === '' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET'
        || (bool)preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|embedly|curl|wget|python|httpclient|java\/|go-http|okhttp|monitor|uptime|headless|lighthouse|scan/i', $ua);
}

/** Count a page view: once per visitor per fix per day; not the author, not bots. */
function track_view(array $fix): void
{
    $me = current_user();
    if ($fix['status'] !== 'published' || is_bot_request() || ($me && (int)$me['id'] === (int)$fix['user_id'])) {
        return;
    }
    try {
        $pdo = db();
        $day = date('Y-m-d');
        $hash = sha1($day . '|' . client_ip() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . $fix['id']);
        $st = $pdo->prepare('INSERT IGNORE INTO fix_view_seen (hash, day) VALUES (?, ?)');
        $st->execute([$hash, $day]);
        if ($st->rowCount() === 1) {
            $pdo->prepare('INSERT INTO fix_views_daily (fix_id, day, views) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE views = views + 1')
                ->execute([$fix['id'], $day]);
        }
        if (random_int(1, 200) === 1) {
            $pdo->exec('DELETE FROM fix_view_seen WHERE day < CURDATE() - INTERVAL 1 DAY');
        }
    } catch (PDOException $ex) {
        error_log('[thatfixedit] view tracking: ' . $ex->getMessage());
    }
}

function track_download(int $fixId): void
{
    if (is_bot_request()) {
        return;
    }
    try {
        db()->prepare('INSERT INTO fix_downloads_daily (fix_id, day, downloads) VALUES (?, CURDATE(), 1) ON DUPLICATE KEY UPDATE downloads = downloads + 1')
            ->execute([$fixId]);
    } catch (PDOException $ex) {
        error_log('[thatfixedit] download tracking: ' . $ex->getMessage());
    }
}

/** Record a search (first page only), so admins can see what people look for and don't find. */
function log_search(string $q, int $results, string $filter = '', string $source = 'web'): void
{
    $q = char_cut(trim(preg_replace('/\s+/u', ' ', strtolower($q)) ?? ''), 200);
    if ($q === '' || ($source === 'web' && is_bot_request())) {
        return;
    }
    try {
        $me = PHP_SAPI === 'cli' ? null : current_user();
        db()->prepare('INSERT INTO search_log (q, filter, results, user_id, source) VALUES (?, ?, ?, ?, ?)')
            ->execute([$q, substr($filter, 0, 20), $results, $me['id'] ?? null, $source]);
        $days = (int)config('search_log_days', 180);
        if ($days > 0 && random_int(1, 500) === 1) {
            db()->prepare('DELETE FROM search_log WHERE created_at < NOW() - INTERVAL ? DAY')->execute([$days]);
        }
    } catch (PDOException $ex) {
        error_log('[thatfixedit] search log: ' . $ex->getMessage());
    }
}

/* ======================= analytics: reading ======================= */

/** SQL condition: not a test account's fix (on production). */
function insights_not_test(string $userAlias = 'u'): string
{
    return is_test_site() ? '1=1' : "COALESCE($userAlias.is_test_account, 0) = 0";
}

/** Views (all time and last 30 days) and confirmations for a set of fixes: [id => [views, views30, worked]]. */
function fix_stats(array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $in = implode(',', $ids);
    $out = array_fill_keys($ids, ['views' => 0, 'views30' => 0, 'worked' => 0, 'downloads' => 0]);
    foreach (db()->query("SELECT fix_id, SUM(views) v, SUM(IF(day >= CURDATE() - INTERVAL 30 DAY, views, 0)) v30 FROM fix_views_daily WHERE fix_id IN ($in) GROUP BY fix_id") as $r) {
        $out[(int)$r['fix_id']]['views'] = (int)$r['v'];
        $out[(int)$r['fix_id']]['views30'] = (int)$r['v30'];
    }
    foreach (db()->query("SELECT fix_id, COUNT(*) n FROM fix_confirmations WHERE fix_id IN ($in) GROUP BY fix_id") as $r) {
        $out[(int)$r['fix_id']]['worked'] = (int)$r['n'];
    }
    foreach (db()->query("SELECT fix_id, SUM(downloads) n FROM fix_downloads_daily WHERE fix_id IN ($in) GROUP BY fix_id") as $r) {
        $out[(int)$r['fix_id']]['downloads'] = (int)$r['n'];
    }
    return $out;
}

/** GET /admin/analytics[?days=30] */
function page_admin_analytics(): never
{
    require_admin();
    $days = in_array((int)($_GET['days'] ?? 30), [7, 30, 90, 365], true) ? (int)$_GET['days'] : 30;
    $pdo = db();
    $since = "CURDATE() - INTERVAL $days DAY";
    $nt = insights_not_test();
    $one = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();

    $totals = [
        'published' => $one("SELECT COUNT(*) FROM fixes f LEFT JOIN users u ON u.id = f.user_id WHERE f.status = 'published' AND $nt"),
        'new' => $one("SELECT COUNT(*) FROM fixes f LEFT JOIN users u ON u.id = f.user_id WHERE f.status = 'published' AND f.published_at >= $since AND $nt"),
        'views' => $one("SELECT COALESCE(SUM(views), 0) FROM fix_views_daily WHERE day >= $since"),
        'downloads' => $one("SELECT COALESCE(SUM(downloads), 0) FROM fix_downloads_daily WHERE day >= $since"),
        'worked' => $one("SELECT COUNT(*) FROM fix_confirmations WHERE created_at >= $since"),
        'searches' => $one("SELECT COUNT(*) FROM search_log WHERE created_at >= $since"),
        'zero' => $one("SELECT COUNT(*) FROM search_log WHERE created_at >= $since AND results = 0"),
        'contributors' => $one("SELECT COUNT(DISTINCT f.user_id) FROM fixes f LEFT JOIN users u ON u.id = f.user_id WHERE f.status = 'published' AND f.published_at >= $since AND $nt"),
    ];
    $q = fn(string $sql) => $pdo->query($sql)->fetchAll();
    $data = [
        'days' => $days,
        'totals' => $totals,
        'topViewed' => $q("SELECT f.id, f.slug, f.title, f.kind, SUM(v.views) n FROM fix_views_daily v JOIN fixes f ON f.id = v.fix_id
            WHERE v.day >= $since GROUP BY f.id ORDER BY n DESC LIMIT 15"),
        'topDownloaded' => $q("SELECT f.id, f.slug, f.title, f.kind, SUM(d.downloads) n FROM fix_downloads_daily d JOIN fixes f ON f.id = d.fix_id
            WHERE d.day >= $since GROUP BY f.id ORDER BY n DESC LIMIT 15"),
        'topWorked' => $q("SELECT f.id, f.slug, f.title, f.kind, COUNT(*) n FROM fix_confirmations c JOIN fixes f ON f.id = c.fix_id
            WHERE c.created_at >= $since GROUP BY f.id ORDER BY n DESC LIMIT 15"),
        'zeroSearches' => $q("SELECT q, COUNT(*) n, MAX(created_at) last FROM search_log WHERE created_at >= $since AND results = 0
            GROUP BY q ORDER BY n DESC, last DESC LIMIT 25"),
        'topSearches' => $q("SELECT q, COUNT(*) n, ROUND(AVG(results)) avg_results FROM search_log WHERE created_at >= $since
            GROUP BY q ORDER BY n DESC LIMIT 25"),
        'contributors' => contributor_rows($days, 15),
        'neverViewed' => $q("SELECT f.id, f.slug, f.title, f.published_at FROM fixes f LEFT JOIN users u ON u.id = f.user_id
            WHERE f.status = 'published' AND $nt AND f.published_at < NOW() - INTERVAL 30 DAY
            AND NOT EXISTS (SELECT 1 FROM fix_views_daily v WHERE v.fix_id = f.id AND v.day >= CURDATE() - INTERVAL 90 DAY)
            ORDER BY f.published_at LIMIT 15"),
    ];
    render('admin_analytics', $data, ['title' => 'Analytics', 'robots' => 'noindex']);
}

/* ======================= recognition ======================= */

/**
 * Contributors ranked by how much they helped in the last $days days (0 = all time):
 * people who confirmed their fixes worked, then views, then fixes published.
 */
function contributor_rows(int $days, int $limit = 50): array
{
    $nt = insights_not_test();
    $vSince = $days ? "AND v.day >= CURDATE() - INTERVAL $days DAY" : '';
    $cSince = $days ? "AND c.created_at >= NOW() - INTERVAL $days DAY" : '';
    $fSince = $days ? "AND f2.published_at >= NOW() - INTERVAL $days DAY" : '';
    return db()->query("SELECT u.id, u.display_name, u.created_at,
            (SELECT COUNT(*) FROM fixes f2 WHERE f2.user_id = u.id AND f2.status = 'published' $fSince) AS fixes,
            (SELECT COUNT(*) FROM fixes f3 WHERE f3.user_id = u.id AND f3.status = 'published') AS fixes_total,
            (SELECT COUNT(*) FROM fix_confirmations c JOIN fixes f4 ON f4.id = c.fix_id WHERE f4.user_id = u.id AND f4.status = 'published' $cSince) AS helped,
            (SELECT COALESCE(SUM(v.views), 0) FROM fix_views_daily v JOIN fixes f5 ON f5.id = v.fix_id WHERE f5.user_id = u.id AND f5.status = 'published' $vSince) AS views
        FROM users u
        WHERE $nt AND EXISTS (SELECT 1 FROM fixes f WHERE f.user_id = u.id AND f.status = 'published')
        HAVING fixes > 0 OR helped > 0 OR views > 0
        ORDER BY helped DESC, views DESC, fixes DESC, u.display_name LIMIT " . max(1, $limit))->fetchAll();
}

function contributor_url(array $u): string
{
    return '/contributor/' . (int)$u['id'] . '-' . slugify((string)$u['display_name']);
}

/** GET /contributors[?period=all] */
function page_contributors(): never
{
    $all = ($_GET['period'] ?? '') === 'all';
    render('contributors', ['rows' => contributor_rows($all ? 0 : 30, 100), 'all' => $all], [
        'title' => 'Top contributors',
        'description' => 'The people whose fixes are helping others most on ' . config('site_name') . '.',
    ]);
}

/** GET /contributor/{id}[-slug] */
function page_contributor(string $id, string $slug = ''): never
{
    $st = db()->prepare('SELECT id, display_name, created_at, is_test_account FROM users WHERE id = ?');
    $st->execute([(int)$id]);
    $u = $st->fetch();
    if (!$u) {
        abort(404);
    }
    if ($slug !== slugify((string)$u['display_name'])) {
        redirect(contributor_url($u), 301);
    }
    $page = current_page();
    $per = 20;
    $st = db()->prepare("SELECT COUNT(*) FROM fixes WHERE user_id = ? AND status = 'published'");
    $st->execute([$u['id']]);
    $total = (int)$st->fetchColumn();
    $st = db()->prepare('SELECT ' . FIX_LIST_COLS . " FROM fixes f LEFT JOIN users u ON u.id = f.user_id
        WHERE f.user_id = ? AND f.status = 'published' ORDER BY f.published_at DESC LIMIT ? OFFSET ?");
    $st->execute([$u['id'], $per, ($page - 1) * $per]);
    $fixes = attach_tags($st->fetchAll());
    $all = array_column(contributor_rows_for((int)$u['id']), null, 'id')[(int)$u['id']] ?? ['fixes_total' => $total, 'helped' => 0, 'views' => 0];
    render('contributor', [
        'person' => $u, 'fixes' => $fixes, 'total' => $total, 'stats' => $all,
        'pager' => pagination($page, $total, $per, '', ['Newer', 'Older']),
    ], [
        'title' => $u['display_name'] . '’s fixes',
        'robots' => ($u['is_test_account'] && !is_test_site()) || $total === 0 ? 'noindex' : null,
    ]);
}

/** All-time stats for one contributor (same shape as contributor_rows). */
function contributor_rows_for(int $userId): array
{
    $st = db()->prepare("SELECT u.id,
            (SELECT COUNT(*) FROM fixes f WHERE f.user_id = u.id AND f.status = 'published') AS fixes_total,
            (SELECT COUNT(*) FROM fix_confirmations c JOIN fixes f ON f.id = c.fix_id WHERE f.user_id = u.id AND f.status = 'published') AS helped,
            (SELECT COALESCE(SUM(v.views), 0) FROM fix_views_daily v JOIN fixes f ON f.id = v.fix_id WHERE f.user_id = u.id AND f.status = 'published') AS views
        FROM users u WHERE u.id = ?");
    $st->execute([$userId]);
    return $st->fetchAll();
}

/**
 * The monthly message: for $period (YYYY-MM), each contributor whose published fixes were viewed or
 * confirmed that month gets a summary. Returns [user_id => message] (sent unless $dryRun).
 */
function send_recognition(string $period, bool $dryRun = false): array
{
    $start = $period . '-01';
    $end = date('Y-m-d', strtotime("$start +1 month"));
    $label = date('F Y', strtotime($start));
    $pdo = db();
    $nt = insights_not_test();
    $rows = $pdo->query("SELECT u.id, u.display_name,
            (SELECT COALESCE(SUM(v.views), 0) FROM fix_views_daily v JOIN fixes f ON f.id = v.fix_id WHERE f.user_id = u.id AND v.day >= '$start' AND v.day < '$end') AS views,
            (SELECT COUNT(*) FROM fix_confirmations c JOIN fixes f ON f.id = c.fix_id WHERE f.user_id = u.id AND c.created_at >= '$start' AND c.created_at < '$end') AS helped,
            (SELECT COALESCE(SUM(d.downloads), 0) FROM fix_downloads_daily d JOIN fixes f ON f.id = d.fix_id WHERE f.user_id = u.id AND d.day >= '$start' AND d.day < '$end') AS downloads,
            (SELECT COUNT(*) FROM fixes f WHERE f.user_id = u.id AND f.status = 'published' AND f.published_at >= '$start' AND f.published_at < '$end') AS published
        FROM users u WHERE $nt AND NOT EXISTS (SELECT 1 FROM recognition_sent r WHERE r.user_id = u.id AND r.period = '$period')
        HAVING views > 0 OR helped > 0 OR downloads > 0")->fetchAll();
    $sent = [];
    foreach ($rows as $r) {
        $uid = (int)$r['id'];
        $top = $pdo->prepare("SELECT f.title, f.id, f.slug, SUM(v.views) n FROM fix_views_daily v JOIN fixes f ON f.id = v.fix_id
            WHERE f.user_id = ? AND v.day >= ? AND v.day < ? GROUP BY f.id ORDER BY n DESC LIMIT 3");
        $top->execute([$uid, $start, $end]);
        $lines = [];
        if ((int)$r['helped']) {
            $lines[] = '- ' . $r['helped'] . ' ' . ((int)$r['helped'] === 1 ? 'person' : 'people') . ' confirmed your fixes worked for them';
        }
        if ((int)$r['views']) {
            $lines[] = '- Your fixes were read ' . number_format((int)$r['views']) . ' ' . ((int)$r['views'] === 1 ? 'time' : 'times');
        }
        if ((int)$r['downloads']) {
            $lines[] = '- Scripts and code from your fixes were downloaded ' . number_format((int)$r['downloads']) . ' ' . ((int)$r['downloads'] === 1 ? 'time' : 'times');
        }
        if ((int)$r['published']) {
            $lines[] = '- You published ' . $r['published'] . ' new ' . ((int)$r['published'] === 1 ? 'fix' : 'fixes');
        }
        $topLines = array_map(fn($t) => '- ' . $t['title'] . ' (' . number_format((int)$t['n']) . ' views): ' . url(fix_url($t)), $top->fetchAll());
        $body = "Here's how your fixes helped people in $label:\n\n" . implode("\n", $lines)
            . ($topLines ? "\n\nMost read:\n" . implode("\n", $topLines) : '')
            . "\n\nThank you for sharing them. See where you rank: " . url('/contributors');
        $n = (int)$r['helped'];
        $subject = $n > 0 ? "Your fixes helped $n " . ($n === 1 ? 'person' : 'people') . " in $label" : "How your fixes did in $label";
        $sent[$uid] = $subject;
        if (!$dryRun) {
            send_message($uid, 'note', $subject, $body);
            $pdo->prepare('INSERT IGNORE INTO recognition_sent (user_id, period) VALUES (?, ?)')->execute([$uid, $period]);
        }
    }
    return $sent;
}
