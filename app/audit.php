<?php
declare(strict_types=1);

/*
 * Audit log: who did what, and when, on the site, through the API, or from the command line.
 *
 * Every change that matters is recorded: logins, fixes created, edited, published, unpublished,
 * restored or deleted, moderation and report decisions, user administration, API keys, connected
 * tools, webhooks, document imports. Rows keep the username, so the history survives a deleted
 * account. Admins read it at /admin/audit (filters, CSV export). Kept for 'audit_retention_days'
 * (default 365; 0 = forever).
 */

const AUDIT_PER_PAGE = 100;

/** Where the current request came from: 'web', 'api', 'cli' or 'system'. */
function audit_via(): string
{
    return $GLOBALS['audit_via'] ?? (PHP_SAPI === 'cli' ? 'cli' : 'web');
}

/** The user acting in this request (API key user, else the logged-in user). */
function audit_actor(): ?array
{
    return $GLOBALS['audit_user'] ?? (PHP_SAPI === 'cli' ? null : current_user());
}

/**
 * Record an action. $opts: fix_id, target_user_id, details (array), user (to override the actor,
 * e.g. on login before the session exists).
 */
function audit(string $action, string $summary, array $opts = []): void
{
    try {
        $u = $opts['user'] ?? audit_actor();
        db()->prepare('INSERT INTO audit_log (user_id, username, ip, via, action, fix_id, target_user_id, summary, details)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
            $u['id'] ?? null,
            isset($u['username']) ? substr((string)$u['username'], 0, 50) : null,
            PHP_SAPI === 'cli' ? null : client_ip(),
            audit_via(),
            substr($action, 0, 50),
            $opts['fix_id'] ?? null,
            $opts['target_user_id'] ?? null,
            char_cut($summary, 500),
            isset($opts['details']) ? json_encode($opts['details'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
        ]);
        $days = (int)config('audit_retention_days', 365);
        if ($days > 0 && random_int(1, 500) === 1) {
            db()->prepare('DELETE FROM audit_log WHERE created_at < NOW() - INTERVAL ? DAY')->execute([$days]);
        }
    } catch (PDOException $ex) {
        error_log('[thatfixedit] audit log: ' . $ex->getMessage()); // never let logging break the action
    }
}

/** The fields that differ between two editor-form arrays, for "fix.update" details. */
function audit_changed_fields(array $before, array $after): array
{
    $changed = [];
    foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $k) {
        if (in_array($k, ['status'], true)) {
            continue;
        }
        $a = $before[$k] ?? null;
        $b = $after[$k] ?? null;
        if ($k === 'tags') {
            $a = array_keys(parse_tags((string)$a));
            $b = array_keys(parse_tags((string)$b));
            sort($a);
            sort($b);
        }
        if ($a != $b) {
            $changed[] = $k;
        }
    }
    return $changed;
}

/** Log an edit: which fields changed, and any publish/unpublish. */
function audit_fix_saved(array $fix, array $before, array $after): void
{
    $fields = audit_changed_fields($before, $after);
    $title = $after['title'] ?? $fix['title'];
    if ($fields) {
        audit('fix.update', "Edited \"$title\" (" . implode(', ', $fields) . ')', ['fix_id' => (int)$fix['id'], 'details' => ['fields' => $fields]]);
    }
    $was = (string)$fix['status'];
    $now = (string)($after['status'] ?? $was);
    if ($was !== $now) {
        audit($now === 'published' ? 'fix.publish' : 'fix.unpublish', ($now === 'published' ? 'Published' : 'Unpublished') . " \"$title\"", ['fix_id' => (int)$fix['id']]);
    }
}

/* ---------- admin page ---------- */

/** Filters from the query string, as SQL conditions + params. */
function audit_filters(): array
{
    $g = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
    $where = [];
    $params = [];
    $f = ['user' => $g('user'), 'action' => $g('action'), 'fix' => $g('fix'), 'from' => $g('from'), 'to' => $g('to'), 'q' => $g('q'), 'via' => $g('via')];
    if ($f['user'] !== '') {
        $where[] = 'a.username = ?';
        $params[] = $f['user'];
    }
    if ($f['action'] !== '') {
        $where[] = 'a.action LIKE ?';
        $params[] = addcslashes($f['action'], '%_\\') . '%'; // "fix" matches fix.*, "fix.delete" just that
    }
    if (ctype_digit($f['fix'])) {
        $where[] = 'a.fix_id = ?';
        $params[] = (int)$f['fix'];
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) {
        $where[] = 'a.created_at >= ?';
        $params[] = $f['from'] . ' 00:00:00';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) {
        $where[] = 'a.created_at <= ?';
        $params[] = $f['to'] . ' 23:59:59';
    }
    if (in_array($f['via'], ['web', 'api', 'mcp', 'cli', 'system'], true)) {
        $where[] = 'a.via = ?';
        $params[] = $f['via'];
    }
    if ($f['q'] !== '') {
        $where[] = '(a.summary LIKE ? OR a.details LIKE ?)';
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        array_push($params, $like, $like);
    }
    return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params, $f];
}

/** GET /admin/audit[?user=&action=&fix=&from=&to=&via=&q=&page=][&format=csv] */
function page_admin_audit(): never
{
    require_admin();
    [$where, $params, $f] = audit_filters();
    $pdo = db();

    if (($_GET['format'] ?? '') === 'csv') {
        audit('audit.export', 'Exported the audit log as CSV', ['details' => array_filter($f)]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="audit-log-' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['time', 'user', 'ip', 'via', 'action', 'fix_id', 'target_user_id', 'summary', 'details'], escape: '');
        $st = $pdo->prepare("SELECT * FROM audit_log a$where ORDER BY a.id DESC LIMIT 100000");
        $st->execute($params);
        while ($r = $st->fetch()) {
            fputcsv($out, [iso_date($r['created_at']), $r['username'], $r['ip'], $r['via'], $r['action'], $r['fix_id'], $r['target_user_id'],
                csv_safe($r['summary']), csv_safe((string)$r['details'])], escape: '');
        }
        exit;
    }

    $page = current_page();
    $st = $pdo->prepare("SELECT COUNT(*) FROM audit_log a$where");
    $st->execute($params);
    $total = (int)$st->fetchColumn();
    $st = $pdo->prepare("SELECT a.*, f.slug AS fix_slug FROM audit_log a LEFT JOIN fixes f ON f.id = a.fix_id$where ORDER BY a.id DESC LIMIT ? OFFSET ?");
    $st->execute([...$params, AUDIT_PER_PAGE, ($page - 1) * AUDIT_PER_PAGE]);
    $rows = $st->fetchAll();
    $actions = $pdo->query('SELECT DISTINCT action FROM audit_log ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
    $qs = http_build_query(array_filter($f, fn($v) => $v !== ''));
    render('admin_audit', [
        'rows' => $rows, 'total' => $total, 'f' => $f, 'actions' => $actions, 'qs' => $qs,
        'pager' => pagination($page, $total, AUDIT_PER_PAGE, $qs, ['Newer', 'Older']),
    ], ['title' => 'Audit log', 'robots' => 'noindex']);
}

/** Stop a spreadsheet treating a cell as a formula (=, +, -, @ at the start). */
function csv_safe(string $s): string
{
    return preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s;
}
