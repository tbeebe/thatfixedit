<?php
declare(strict_types=1);

/*
 * Version history. Every save of a fix (editor, API, import, restore) stores the full content as a
 * new revision. Fixes saved before history existed get a "before history was kept" revision the
 * first time they're edited. Only the author and admins can see history: an old version can hold
 * something that was removed on purpose (a password, a customer name), and admins can delete such a
 * revision for good.
 */

const REVISION_DIFF_MAX_CELLS = 4_000_000; // line-diff work limit (old lines x new lines, after trimming)

/** The content worth keeping from an editor-form array: everything except status and import bookkeeping. */
function revision_content(array $form): array
{
    $c = $form;
    unset($c['status'], $c['source_ref'], $c['source_hash'], $c['ack_sensitive']);
    $kind = $c['kind'] ?? 'chat';
    if ($kind !== 'script') {
        unset($c['script']);
    }
    if ($kind !== 'article') {
        unset($c['article']);
    }
    $c['messages'] = array_values(array_map(fn($m) => ['role' => $m['role'], 'content' => $m['content']], $c['messages'] ?? []));
    ksort($c);
    return $c;
}

function revision_count(int $fixId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM fix_revisions WHERE fix_id = ?');
    $st->execute([$fixId]);
    return (int)$st->fetchColumn();
}

/** Store a revision. Skipped when the content and status are the same as the latest one. */
function record_revision(int $fixId, array $form, string $status, ?string $note = null, ?int $userId = null, ?string $at = null, ?string $via = null): void
{
    $content = json_encode(revision_content($form), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $pdo = db();
    $st = $pdo->prepare('SELECT rev, content, status FROM fix_revisions WHERE fix_id = ? ORDER BY rev DESC LIMIT 1');
    $st->execute([$fixId]);
    $last = $st->fetch();
    if ($last && $last['content'] === $content && $last['status'] === $status && $note === null) {
        return;
    }
    $actor = audit_actor();
    $pdo->prepare('INSERT INTO fix_revisions (fix_id, rev, created_at, user_id, via, note, status, content) VALUES (?, ?, COALESCE(?, NOW()), ?, ?, ?, ?, ?)')
        ->execute([$fixId, ($last ? (int)$last['rev'] : 0) + 1, $at, $userId ?? ($actor['id'] ?? null), $via ?? audit_via(),
            $note !== null ? char_cut($note, 200) : null, $status === 'published' ? 'published' : 'draft', $content]);
}

/** Called by save_fix() before it changes an existing fix: keep the old content if there's no history yet. */
function revision_before_first_change(int $fixId): void
{
    if (!function_exists('fix_form_data') || revision_count($fixId) > 0) {
        return;
    }
    $fix = find_fix($fixId);
    if ($fix) {
        record_revision($fixId, fix_form_data($fix), (string)$fix['status'], 'Before version history was kept',
            $fix['user_id'] ? (int)$fix['user_id'] : null, (string)$fix['updated_at'], 'system');
    }
}

function fix_revisions_list(int $fixId): array
{
    $st = db()->prepare('SELECT r.id, r.rev, r.created_at, r.user_id, r.via, r.note, r.status, u.display_name AS by_name, LENGTH(r.content) AS size
        FROM fix_revisions r LEFT JOIN users u ON u.id = r.user_id WHERE r.fix_id = ? ORDER BY r.rev DESC');
    $st->execute([$fixId]);
    return $st->fetchAll();
}

function fix_revision(int $fixId, int $rev): ?array
{
    $st = db()->prepare('SELECT r.*, u.display_name AS by_name FROM fix_revisions r LEFT JOIN users u ON u.id = r.user_id WHERE r.fix_id = ? AND r.rev = ?');
    $st->execute([$fixId, $rev]);
    $r = $st->fetch();
    if (!$r) {
        return null;
    }
    $r['data'] = json_decode((string)$r['content'], true) ?: [];
    return $r;
}

/* ---------- diff ---------- */

/** A field of a revision as plain text, for comparing. */
function revision_field_text(string $field, mixed $v): string
{
    if ($field === 'messages') {
        $parts = [];
        foreach ((array)$v as $i => $m) {
            $parts[] = '— ' . (($m['role'] ?? '') === 'assistant' ? 'Answer' : 'Question') . ' ' . ($i + 1) . " —\n" . ($m['content'] ?? '');
        }
        return implode("\n\n", $parts);
    }
    if ($field === 'script' && is_array($v)) {
        return 'File: ' . ($v['name'] ?? '') . "\nLanguage: " . ($v['lang'] ?? '') . "\n\n" . ($v['code'] ?? '');
    }
    if (is_array($v)) {
        return json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    return (string)$v;
}

const REVISION_FIELD_LABELS = [
    'title' => 'Title', 'internal_name' => 'Internal name', 'summary' => 'Summary', 'tags' => 'Tags', 'ai_used' => 'AI used',
    'kind' => 'Type', 'script' => 'Script', 'article' => 'Article', 'messages' => 'Conversation', 'source_url' => 'Original URL',
];

/**
 * Line diff of two texts: a list of [op, line] with op ' ' (same), '-' (removed), '+' (added).
 * Null if the texts are too large to compare line by line.
 */
function text_diff(string $a, string $b): ?array
{
    $x = $a === '' ? [] : explode("\n", $a);
    $y = $b === '' ? [] : explode("\n", $b);
    $pre = [];
    while ($x && $y && $x[0] === $y[0]) {
        $pre[] = [' ', array_shift($x)];
        array_shift($y);
    }
    $post = [];
    while ($x && $y && end($x) === end($y)) {
        array_unshift($post, [' ', array_pop($x)]);
        array_pop($y);
    }
    $n = count($x);
    $m = count($y);
    if ($n * $m > REVISION_DIFF_MAX_CELLS) {
        return null;
    }
    // Longest common subsequence, then walk it.
    $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $L[$i][$j] = $x[$i] === $y[$j] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
        }
    }
    $mid = [];
    $i = $j = 0;
    while ($i < $n && $j < $m) {
        if ($x[$i] === $y[$j]) {
            $mid[] = [' ', $x[$i]];
            $i++;
            $j++;
        } elseif ($L[$i + 1][$j] >= $L[$i][$j + 1]) {
            $mid[] = ['-', $x[$i++]];
        } else {
            $mid[] = ['+', $y[$j++]];
        }
    }
    while ($i < $n) {
        $mid[] = ['-', $x[$i++]];
    }
    while ($j < $m) {
        $mid[] = ['+', $y[$j++]];
    }
    return array_merge($pre, $mid, $post);
}

/** Collapse long runs of unchanged lines, keeping $context lines around each change. */
function diff_with_context(array $ops, int $context = 3): array
{
    $keep = [];
    foreach ($ops as $k => [$op]) {
        if ($op !== ' ') {
            for ($d = -$context; $d <= $context; $d++) {
                $keep[$k + $d] = true;
            }
        }
    }
    $out = [];
    $skipped = 0;
    foreach ($ops as $k => $o) {
        if (isset($keep[$k])) {
            if ($skipped) {
                $out[] = ['…', "$skipped unchanged line" . ($skipped === 1 ? '' : 's')];
                $skipped = 0;
            }
            $out[] = $o;
        } else {
            $skipped++;
        }
    }
    if ($skipped && $out) {
        $out[] = ['…', "$skipped unchanged line" . ($skipped === 1 ? '' : 's')];
    }
    return $out;
}

/** Per-field diffs between two revision contents: [label => ops|null (too large)|'' (unchanged)]. */
function revision_diff(array $old, array $new): array
{
    $out = [];
    foreach (array_unique(array_merge(array_keys(REVISION_FIELD_LABELS), array_keys($old), array_keys($new))) as $field) {
        $a = revision_field_text($field, $old[$field] ?? '');
        $b = revision_field_text($field, $new[$field] ?? '');
        if ($a === $b) {
            continue;
        }
        $ops = text_diff($a, $b);
        $out[REVISION_FIELD_LABELS[$field] ?? ucfirst(str_replace('_', ' ', $field))] = $ops === null ? null : diff_with_context($ops);
    }
    return $out;
}

/* ---------- pages ---------- */

/** The fix, if the current user may see its history (author or admin); 404 otherwise. */
function history_fix(string $id): array
{
    require_login();
    $fix = find_fix((int)$id);
    if (!$fix || !can_edit($fix)) {
        abort(404);
    }
    return $fix;
}

/** GET /fix/{id}/history */
function page_fix_history(string $id): never
{
    $fix = history_fix($id);
    csrf_token();
    render('history', ['fix' => $fix, 'revs' => fix_revisions_list((int)$fix['id'])],
        ['title' => 'History: ' . $fix['title'], 'robots' => 'noindex']);
}

/** GET /fix/{id}/history/{rev}[?compare=N] — what changed in that version (against the one before, or ?compare=). */
function page_fix_revision(string $id, string $rev): never
{
    $fix = history_fix($id);
    $r = fix_revision((int)$fix['id'], (int)$rev);
    if (!$r) {
        abort(404);
    }
    $cmpRev = isset($_GET['compare']) && ctype_digit((string)$_GET['compare']) ? (int)$_GET['compare'] : (int)$rev - 1;
    $cmp = $cmpRev > 0 ? fix_revision((int)$fix['id'], $cmpRev) : null;
    $latest = (int)(fix_revisions_list((int)$fix['id'])[0]['rev'] ?? 0);
    csrf_token();
    render('revision', [
        'fix' => $fix, 'r' => $r, 'cmp' => $cmp, 'latest' => $latest,
        'diff' => revision_diff($cmp['data'] ?? [], $r['data']),
    ], ['title' => "Version {$r['rev']}: " . $fix['title'], 'robots' => 'noindex']);
}

/** POST /fix/{id}/history/{rev}/restore — save that version's content as a new version. */
function do_fix_restore(string $id, string $rev): never
{
    $fix = history_fix($id);
    check_csrf();
    $r = fix_revision((int)$fix['id'], (int)$rev);
    if (!$r) {
        abort(404);
    }
    $data = clean_fix_data(['status' => $fix['status']] + $r['data'] + empty_fix_form());
    if (!show_info()) {
        unset($data['internal_name']); // keep whatever is stored; this site doesn't show it
    }
    if ($errors = validate_fix_data($data)) {
        flash('That version can\'t be restored as it is: ' . implode(' ', $errors));
        redirect("/fix/{$fix['id']}/history/{$r['rev']}");
    }
    $user = current_user();
    $mod = mod_check($data, (int)$user['id'], $fix, 'web');
    if ($mod['action'] === 'block') {
        flash('That version contains a slur or hate speech, so it can\'t be restored.');
        redirect("/fix/{$fix['id']}/history/{$r['rev']}");
    }
    $note = '';
    if ($data['status'] === 'published' && ($mod['action'] === 'hold' || fix_sensitive_scan($data))) {
        $data['status'] = 'draft';
        $note = ' It was moved to draft because it may contain private information or a flagged word: check it, then publish.';
    }
    $GLOBALS['revision_note'] = "Restored version {$r['rev']}";
    save_fix((int)$fix['id'], (int)$fix['user_id'], $data);
    unset($GLOBALS['revision_note']);
    if ($mod['action'] === 'hold') {
        mod_hold((int)$fix['id'], (int)$fix['user_id'], $data, $mod['items'], 'web', $fix['status']);
    }
    audit('fix.restore', "Restored version {$r['rev']} of \"{$fix['title']}\"", ['fix_id' => (int)$fix['id'], 'details' => ['rev' => (int)$r['rev']]]);
    flash("Restored version {$r['rev']}. The version you replaced is still in the history." . $note);
    redirect(fix_url(find_fix((int)$fix['id'])));
}

/** POST /fix/{id}/history/{rev}/purge — admins: delete a version for good (e.g. it held a password). */
function do_fix_revision_purge(string $id, string $rev): never
{
    $fix = history_fix($id);
    require_admin();
    check_csrf();
    $latest = (int)(fix_revisions_list((int)$fix['id'])[0]['rev'] ?? 0);
    if ((int)$rev === $latest) {
        flash('The latest version is the current content and can\'t be deleted here. Edit the fix instead.');
        redirect("/fix/{$fix['id']}/history");
    }
    $st = db()->prepare('DELETE FROM fix_revisions WHERE fix_id = ? AND rev = ?');
    $st->execute([$fix['id'], (int)$rev]);
    if ($st->rowCount()) {
        audit('revision.purge', "Deleted version $rev of \"{$fix['title']}\" from the history", ['fix_id' => (int)$fix['id'], 'details' => ['rev' => (int)$rev]]);
        flash("Version $rev was deleted from the history for good.");
    }
    redirect("/fix/{$fix['id']}/history");
}

/* ---------- API ---------- */

/** GET /api/fixes/{id}/revisions */
function api_fix_revisions(string $id): never
{
    $u = api_user();
    $fix = api_own_fix($u, $id);
    json_out(['fix_id' => (int)$fix['id'], 'revisions' => array_map(fn($r) => [
        'rev' => (int)$r['rev'], 'created_at' => iso_date($r['created_at']), 'by' => $r['by_name'], 'via' => $r['via'],
        'note' => $r['note'], 'status' => $r['status'],
    ], fix_revisions_list((int)$fix['id']))]);
}

/** GET /api/fixes/{id}/revisions/{rev} */
function api_fix_revision(string $id, string $rev): never
{
    $u = api_user();
    $fix = api_own_fix($u, $id);
    $r = fix_revision((int)$fix['id'], (int)$rev);
    if (!$r) {
        api_error(404, 'No such version.');
    }
    $d = $r['data'];
    json_out([
        'fix_id' => (int)$fix['id'], 'rev' => (int)$r['rev'], 'created_at' => iso_date($r['created_at']), 'by' => $r['by_name'],
        'via' => $r['via'], 'note' => $r['note'], 'status' => $r['status'],
        'title' => $d['title'] ?? '', 'summary' => $d['summary'] ?? '', 'tags' => array_values(parse_tags((string)($d['tags'] ?? ''))),
        'ai_used' => $d['ai_used'] ?? null, 'kind' => $d['kind'] ?? 'chat',
        'script' => isset($d['script']) ? ['code' => $d['script']['code'] ?? '', 'filename' => $d['script']['name'] ?? '', 'language' => $d['script']['lang'] ?? ''] : null,
        'article' => $d['article'] ?? null,
        'messages' => $d['messages'] ?? [],
    ]);
}
