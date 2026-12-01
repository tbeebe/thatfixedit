<?php
declare(strict_types=1);

function current_page(): int
{
    return max(1, min(1000, (int)($_GET['page'] ?? 1)));
}

/** Allowed "results per page" choices on search; the first is the default. */
const SEARCH_PER_PAGE = [25, 50, 75, 100];

/** Topics shown on /tags before "Show all". */
const TAGS_TOP = 100;

/* ======================= public pages ======================= */

function page_home(): never
{
    $per = (int)config('per_page');
    $page = current_page();
    $total = count_published();
    render('home', [
        'fixes' => recent_fixes($per, ($page - 1) * $per),
        'tags'  => all_tags_with_counts(30),
        'pager' => pagination($page, $total, $per, ''),
        'page'  => $page,
    ], [
        'title'       => $page > 1 ? "Recent fixes – page $page" : null,
        'description' => config('tagline'),
        'canonical'   => url($page > 1 ? "/?page=$page" : '/'),
        'jsonld'      => $page === 1 ? [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => config('site_name'),
            'url' => url('/'),
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => url('/search?q={search_term_string}'),
                'query-input' => 'required name=search_term_string',
            ],
        ] : null,
    ]);
}

function page_search(): never
{
    $q = trim(substr((string)($_GET['q'] ?? ''), 0, 200));
    $per = (int)($_GET['n'] ?? SEARCH_PER_PAGE[0]);
    if (!in_array($per, SEARCH_PER_PAGE, true)) {
        $per = SEARCH_PER_PAGE[0];
    }
    $page = current_page();
    $show = isset(SEARCH_FILTERS[$_GET['show'] ?? '']) ? (string)$_GET['show'] : '';
    [$fixes, $total, $allTotal] = $q === '' ? [[], 0, 0] : search_fixes($q, $per, ($page - 1) * $per, $show);
    if ($q !== '' && $page === 1) {
        log_search($q, $total, $show);
    }
    $base = 'q=' . rawurlencode($q) . ($per !== SEARCH_PER_PAGE[0] ? "&n=$per" : '') . ($show !== '' ? "&show=$show" : '');
    render('search', [
        'q' => $q,
        'fixes' => $fixes,
        'total' => $total,
        'allTotal' => $allTotal,
        'per' => $per,
        'show' => $show,
        'page' => $page,
        'pager' => pagination($page, $total, $per, $base, ['Previous', 'Next']),
    ], [
        'title'  => $q === '' ? 'Search' : "Search: $q",
        'robots' => 'noindex, follow',
    ]);
}

function page_fix(string $id, string $slug = ''): never
{
    $fix = find_fix((int)$id);
    if (!$fix || ($fix['status'] !== 'published' && !can_edit($fix))) {
        abort(404);
    }
    if ($fix['status'] === 'published' && $slug !== $fix['slug']) {
        redirect(fix_url($fix), 301);
    }
    if ($fix['is_test']) {
        header('X-Robots-Tag: noindex, nofollow');
    }
    $messages = fix_messages((int)$fix['id']);
    $fix['tags'] = tags_for([$fix['id']])[$fix['id']] ?? [];
    $desc = truncate(plain_text($fix['summary']), 155);

    $modFlag = $fix['moderation'] === 'held' ? mod_latest_flag((int)$fix['id']) : null;
    // Published elsewhere first: point the canonical at the original so search engines credit it, not this copy.
    $sourceUrl = ($fix['source_url'] ?? '') !== '' ? (string)$fix['source_url'] : null;
    track_view($fix);
    $me = current_user();
    $fix['tags'] ??= tags_for([$fix['id']])[$fix['id']] ?? [];
    $extra = [
        'replacedBy' => superseded_target($fix),
        'replaces' => fixes_replaced_by((int)$fix['id']),
        'comments' => fix_comments((int)$fix['id']),
        'related' => $fix['status'] === 'published' ? related_fixes($fix, 5) : [],
        'commentDraft' => $_SESSION['comment_draft'][(int)$fix['id']] ?? '',
        'commentAck' => !empty($_SESSION['comment_ack'][(int)$fix['id']]),
    ];
    render('fix', ['fix' => $fix, 'messages' => $messages, 'modFlag' => $modFlag,
        'workedCount' => worked_count((int)$fix['id']), 'workedList' => worked_list((int)$fix['id'], 10),
        'myWorked' => $me ? worked_by((int)$fix['id'], (int)$me['id']) : null] + $extra, [
        'title'       => $fix['title'],
        'description' => $desc,
        'canonical'   => $sourceUrl ?? url(fix_url($fix)),
        'robots'      => ($fix['status'] !== 'published' || $fix['is_test']) ? 'noindex, nofollow' : null,
        'og_type'     => 'article',
        'jsonld'      => [
            '@context' => 'https://schema.org',
            '@type' => 'TechArticle',
            'headline' => truncate($fix['title'], 110),
            'description' => $desc,
            'url' => url(fix_url($fix)),
            'mainEntityOfPage' => url(fix_url($fix)),
            'datePublished' => iso_date($fix['published_at'] ?? $fix['created_at']),
            'dateModified' => iso_date($fix['updated_at']),
            'author' => ['@type' => 'Person', 'name' => $fix['author'] ?? 'Former contributor'],
            'publisher' => ['@type' => 'Organization', 'name' => config('site_name'), 'url' => url('/')],
            'keywords' => implode(', ', array_column($fix['tags'], 'name')),
            'articleSection' => 'Technical fixes',
            ...($sourceUrl ? ['isBasedOn' => $sourceUrl] : []),
            ...(content_license() && content_license()['url'] !== '' ? ['license' => content_license()['url']] : []),
        ],
    ]);
}

function page_tags(): never
{
    $showAll = isset($_GET['all']);
    $tags = all_tags_with_counts($showAll ? 5000 : TAGS_TOP);
    $sort = ($_GET['sort'] ?? '') === 'name' ? 'name' : 'count';
    if ($sort === 'name') {
        usort($tags, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    }
    render('tags', [
        'tags' => $tags,
        'showAll' => $showAll,
        'sort' => $sort,
        'tagTotal' => count_tags(),
    ], [
        'title' => 'All topics',
        'description' => 'Browse technical fixes by topic.',
        'canonical' => url('/tags'),
        'robots' => ($showAll || $sort === 'name') ? 'noindex, follow' : null,
    ]);
}

function page_tag(string $slug): never
{
    $tag = find_tag($slug);
    if (!$tag) {
        if ($real = tag_alias_target($slug)) { // an alias, or a tag that was renamed or merged
            redirect('/tag/' . $real['slug'], 301);
        }
        abort(404);
    }
    $per = (int)config('per_page');
    $page = current_page();
    [$fixes, $total] = fixes_by_tag((int)$tag['id'], $per, ($page - 1) * $per);
    if ($total === 0) {
        abort(404);
    }
    render('tag', [
        'tag' => $tag,
        'fixes' => $fixes,
        'total' => $total,
        'pager' => pagination($page, $total, $per, ''),
    ], [
        'title' => $tag['name'] . ' fixes' . ($page > 1 ? " – page $page" : ''),
        'description' => "$total solved " . $tag['name'] . ' problem' . ($total === 1 ? '' : 's') . ', with the full troubleshooting conversation.',
        'canonical' => url('/tag/' . $tag['slug'] . ($page > 1 ? "?page=$page" : '')),
        'robots' => tag_real_count((int)$tag['id']) === 0 ? 'noindex, follow' : null,
    ]);
}

function page_about(): never
{
    render('about', [], ['title' => 'About', 'canonical' => url('/about')]);
}

function page_sitemap(): never
{
    if (auth_only()) {
        abort(404); // nothing here is public
    }
    header('Content-Type: application/xml; charset=utf-8');
    $rows = sitemap_fixes(); // test-data fixes are left out
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    echo '<url><loc>' . e(url('/')) . "</loc><changefreq>daily</changefreq></url>\n";
    echo '<url><loc>' . e(url('/tags')) . "</loc><changefreq>weekly</changefreq></url>\n";
    foreach ($rows as $r) {
        echo '<url><loc>' . e(url(fix_url($r))) . '</loc><lastmod>' . date('Y-m-d', strtotime($r['updated_at'])) . "</lastmod></url>\n";
    }
    foreach (sitemap_tags() as $slug) {
        echo '<url><loc>' . e(url('/tag/' . $slug)) . "</loc></url>\n";
    }
    echo '</urlset>';
    exit;
}

function page_robots(): never
{
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\n";
    if (is_test_site() || auth_only()) {
        echo "Disallow: /\n"; // staging site, or a library only logged-in people can read
        exit;
    }
    foreach (['/login', '/logout', '/submit', '/my', '/account', '/admin/', '/search', '/api/'] as $p) {
        echo "Disallow: $p\n";
    }
    echo "\nSitemap: " . url('/sitemap.xml') . "\n";
    exit;
}

/* ======================= auth ======================= */

function safe_next(?string $next): string
{
    $next = (string)$next;
    return (str_starts_with($next, '/') && !str_starts_with($next, '//') && !str_contains($next, '\\')) ? $next : '/my';
}

function page_login(array $vars = []): never
{
    if (current_user()) {
        redirect(safe_next($_GET['next'] ?? null));
    }
    csrf_token();
    render('login', $vars + ['next' => safe_next($_GET['next'] ?? null), 'error' => null, 'username' => ''], [
        'title' => 'Log in', 'robots' => 'noindex',
    ]);
}

function do_login(): never
{
    check_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $next = safe_next($_POST['next'] ?? null);
    $pdo = db();
    $ip = client_ip();
    $win = (int)config('login_window_min');
    $max = (int)config('login_max_attempts');

    $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY");
    $st = $pdo->prepare('SELECT
            SUM(ip = ?) AS by_ip, SUM(username = ?) AS by_user
        FROM login_attempts WHERE attempted_at > NOW() - INTERVAL ? MINUTE');
    $st->execute([$ip, $username, $win]);
    $c = $st->fetch();
    if ((int)$c['by_ip'] >= $max || (int)$c['by_user'] >= $max) {
        http_response_code(429);
        page_login_form("Too many failed attempts. Wait $win minutes and try again.", $username, $next);
    }

    $st = $pdo->prepare('SELECT id, password_hash, approved FROM users WHERE username = ?');
    $st->execute([$username]);
    $u = $st->fetch();
    // Always run a hash check so timing doesn't reveal valid usernames
    $hash = $u['password_hash'] ?? '$2y$12$59A4X3FdNkM6ZUzNW76nReAdqsWC5I5x7H0VTzIp1tzsKnvmwbhoC';
    if (!password_verify($password, $hash) || !$u) {
        $pdo->prepare('INSERT INTO login_attempts (ip, username) VALUES (?, ?)')->execute([$ip, substr($username, 0, 50)]);
        audit('auth.login_failed', 'Failed login for "' . char_cut($username, 50) . '"', ['user' => $u ? ['id' => $u['id'], 'username' => $username] : ['username' => char_cut($username, 50)]]);
        page_login_form('Wrong username or password.', $username, $next);
    }

    if (!(int)$u['approved']) { // signed up, waiting for an admin
        page_login_form('Your account is waiting for an admin to approve it. You can log in once it\'s approved.', $username, $next);
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    $pdo->prepare('DELETE FROM login_attempts WHERE username = ?')->execute([$username]);
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$u['id']]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    audit('auth.login', 'Logged in', ['user' => ['id' => $u['id'], 'username' => $username]]);
    redirect($next);
}

function page_login_form(string $error, string $username, string $next): never
{
    render('login', ['error' => $error, 'username' => $username, 'next' => $next], ['title' => 'Log in', 'robots' => 'noindex']);
}

function do_logout(): never
{
    check_csrf();
    if (current_user()) {
        audit('auth.logout', 'Logged out');
    }
    $_SESSION = [];
    session_destroy();
    setcookie('tfi_sess', '', ['expires' => 1, 'path' => '/', 'secure' => request_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    redirect('/');
}

/* ======================= contributing ======================= */

function empty_fix_form(): array
{
    return (show_info() ? ['internal_name' => ''] : []) + [
        'title' => '', 'summary' => '', 'tags' => '', 'ai_used' => null, 'status' => 'published',
        'kind' => 'chat', 'script' => ['code' => '', 'lang' => '', 'name' => ''], 'article' => '',
        'source_url' => '',
        'messages' => [['role' => 'user', 'content' => ''], ['role' => 'assistant', 'content' => '']],
    ];
}

/** Editor/scan data for a stored fix. */
function fix_form_data(array $fix): array
{
    $tags = tags_for([$fix['id']])[$fix['id']] ?? [];
    return (show_info() ? ['internal_name' => (string)($fix['internal_name'] ?? '')] : []) + [
        'title' => $fix['title'],
        'summary' => $fix['summary'],
        'tags' => implode(', ', array_column($tags, 'name')),
        'ai_used' => $fix['ai_used'],
        'status' => $fix['status'],
        'kind' => $fix['kind'],
        'script' => ['code' => (string)$fix['script_code'], 'lang' => (string)$fix['script_lang'], 'name' => (string)$fix['script_name']],
        'article' => (string)($fix['article_body'] ?? ''),
        'source_url' => (string)($fix['source_url'] ?? ''),
        'superseded_by' => (int)($fix['superseded_by'] ?? 0),
        'messages' => fix_messages((int)$fix['id']),
    ];
}

/** Script fields from a form or API request, with the language worked out if not given. */
function script_input(array $in): array
{
    $code = (string)($in['code'] ?? '');
    $name = basename(str_replace('\\', '/', trim((string)($in['name'] ?? $in['filename'] ?? ''))));
    return [
        'code' => $code,
        'name' => $name,
        'lang' => script_language(is_scalar($in['lang'] ?? $in['language'] ?? null) ? (string)($in['lang'] ?? $in['language']) : null, $name, $code),
    ];
}

/** Read and validate the editor form. Returns [data, errors]. */
function read_fix_form(): array
{
    $data = [
        'title'   => trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? '')) ?? ''),
        'summary' => trim(str_replace("\r\n", "\n", (string)($_POST['summary'] ?? ''))),
        'tags'    => trim((string)($_POST['tags'] ?? '')),
        'ai_used' => normalize_ai_used($_POST['ai_used'] ?? null),
        'status'  => ($_POST['status'] ?? '') === 'draft' ? 'draft' : 'published',
        'kind'    => in_array($_POST['kind'] ?? '', FIX_KINDS, true) ? $_POST['kind'] : 'chat',
        'article' => trim(str_replace("\r\n", "\n", (string)($_POST['article'] ?? ''))),
        'script'  => script_input(['code' => $_POST['script_code'] ?? '', 'lang' => $_POST['script_lang'] ?? '', 'name' => $_POST['script_name'] ?? '']),
        'source_url' => trim((string)($_POST['source_url'] ?? '')),
        ...(isset($_POST['superseded_by']) ? ['superseded_by' => parse_fix_ref((string)$_POST['superseded_by'])] : []),
        'messages' => [],
    ];
    $roles = (array)($_POST['role'] ?? []);
    $contents = (array)($_POST['content'] ?? []);
    foreach ($contents as $k => $content) {
        $content = trim(str_replace("\r\n", "\n", (string)$content));
        if ($content === '') {
            continue;
        }
        $data['messages'][] = [
            'role' => ($roles[$k] ?? '') === 'assistant' ? 'assistant' : 'user',
            'content' => $content,
        ];
    }
    if (show_info()) {
        $data['internal_name'] = trim(preg_replace('/\s+/u', ' ', (string)($_POST['internal_name'] ?? '')) ?? '');
    }
    $data = clean_fix_data($data);
    return [$data, validate_fix_data($data)];
}

/**
 * Text-only guarantee, applied to every submission (web and API) before it's validated or stored:
 * invalid UTF-8 is repaired and control characters are removed (tabs and line breaks are kept),
 * so nothing binary can be stored, displayed or offered as a download.
 */
function clean_fix_text(string $s): string
{
    if (!preg_match('//u', $s)) {
        $s = (string)iconv('UTF-8', 'UTF-8//IGNORE', $s);
    }
    return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', str_replace("\r", '', $s)) ?? '';
}

function clean_fix_data(array $data): array
{
    foreach (['title', 'summary', 'tags', 'ai_used', 'internal_name'] as $k) {
        if (isset($data[$k]) && is_string($data[$k])) {
            $data[$k] = clean_fix_text($data[$k]);
        }
    }
    foreach ($data['messages'] as $i => $m) {
        $data['messages'][$i]['content'] = trim(clean_fix_text($m['content']));
    }
    if (isset($data['script'])) {
        // keep the first line's indentation; drop blank lines around the script
        $data['script']['code'] = rtrim(preg_replace('/^(\s*\n)+/', '', clean_fix_text($data['script']['code'])) ?? '');
        $data['script']['name'] = char_cut(trim(clean_fix_text($data['script']['name'])), 150);
    }
    if (isset($data['article'])) {
        $data['article'] = trim(clean_fix_text((string)$data['article']));
    }
    if (isset($data['source_url'])) {
        // a URL has no internal whitespace; strip it (and control chars) so a stray space can't fail validation
        $data['source_url'] = preg_replace('/\s+/', '', clean_fix_text((string)$data['source_url'])) ?? '';
    }
    $data['messages'] = array_values(array_filter($data['messages'], fn($m) => $m['content'] !== ''));
    if (($data['kind'] ?? 'chat') === 'article') {
        $data['messages'] = []; // an article has no conversation
    }
    return $data;
}

/** Shared validation for the web editor and the API. */
function validate_fix_data(array $data): array
{
    $errors = [];
    if ($data['title'] === '') {
        $errors[] = 'Give it a title — ideally the question as someone would search for it.';
    } elseif (char_len($data['title']) > 200) {
        $errors[] = 'Title is too long (200 characters max).';
    }
    if (char_len((string)($data['internal_name'] ?? '')) > 200) {
        $errors[] = 'Internal name is too long (200 characters max).';
    }
    $src = (string)($data['source_url'] ?? '');
    if ($src !== '') {
        if (strlen($src) > 500) {
            $errors[] = 'The "originally published at" link is too long (500 characters max).';
        } elseif (!preg_match('~^https?://~i', $src) || filter_var($src, FILTER_VALIDATE_URL) === false) {
            $errors[] = 'The "originally published at" link must be a full http(s) URL, e.g. https://example.com/post.';
        }
    }
    if (char_len((string)($data['ai_used'] ?? '')) > 60) {
        $errors[] = '"AI used" is too long (60 characters max).';
    }
    $kind = $data['kind'] ?? 'chat';
    $isScript = $kind === 'script';
    if ($data['summary'] === '') {
        $errors[] = match ($kind) {
            'script' => 'Add a description: what the script does and when you\'d use it. It\'s what readers (and Google) see first.',
            'article' => 'Add a short summary ("In short"): what the article covers or solves. It\'s what readers (and Google) see first.',
            default => '"The Fix" summary is required — it\'s what readers (and Google) see first.',
        };
    }
    if (strlen($data['summary']) > 60_000) { // bytes: the column holds 64 KB
        $errors[] = match ($kind) { 'script' => 'Description', 'article' => 'The "In short" summary', default => '"The Fix" summary' }
            . ' is too long (60,000 bytes max, about 60,000 characters of English).'
            . ($kind === 'article' ? ' Keep it short and put the rest in the article.' : ' Put long output in the conversation instead.');
    }
    if ($kind === 'article') {
        if (trim((string)($data['article'] ?? '')) === '') {
            $errors[] = 'Paste the article.';
        } elseif (strlen((string)$data['article']) > 1_000_000) {
            $errors[] = 'Article is too large (1,000,000 bytes max).';
        }
    }
    if ($isScript) {
        if (trim($data['script']['code']) === '') {
            $errors[] = 'Paste the script.';
        } elseif (strlen($data['script']['code']) > 1_000_000) {
            $errors[] = 'Script is too large (1,000,000 bytes max).';
        }
    } elseif ($kind === 'chat' && count($data['messages']) < 2) {
        $errors[] = 'Add at least one question and one answer to the conversation. (Sharing something you wrote, with no conversation? Choose "An article or write-up".)';
    }
    if (strlen(implode('', array_column($data['messages'], 'content'))) > 2_000_000) {
        $errors[] = 'Conversation is too large (2,000,000 bytes max).';
    }
    return $errors;
}

function fix_sensitive_scan(array $data): array
{
    $script = ($data['kind'] ?? 'chat') === 'script' ? $data['script']['code'] . "\n" : '';
    $article = ($data['kind'] ?? 'chat') === 'article' ? (string)$data['article'] . "\n" : '';
    return sensitive_scan($data['title'] . "\n" . $data['summary'] . "\n" . $script . $article . implode("\n", array_column($data['messages'], 'content')));
}

/** $import: 'import_error' (message) or 'import_done' (source, resolved, note) for the document-import panel. */
function editor(array $form, array $errors, array $warnings, ?array $fix, array $import = []): never
{
    if (count($form['messages']) === 0) {
        $form['messages'] = empty_fix_form()['messages'];
    }
    $form += ['kind' => 'chat', 'script' => empty_fix_form()['script'], 'article' => ''];
    $aiPanel = $fix ? null : ai_import_panel(current_user());
    render('editor', compact('form', 'errors', 'warnings', 'fix', 'aiPanel', 'import'), [
        'title' => $fix ? 'Edit: ' . $fix['title'] : 'Share a fix',
        'robots' => 'noindex',
        'scripts' => ['/assets/editor.js?v=7'],
    ]);
}

/** Validate, scan for sensitive data, save. Re-renders the editor on problems. */
function handle_fix_post(?array $fix): never
{
    $user = require_login();
    check_csrf();
    [$data, $errors] = read_fix_form();
    if (array_key_exists('superseded_by', $data) && (int)$data['superseded_by'] !== (int)($fix['superseded_by'] ?? 0)
        && ($p = superseded_problem($fix ? (int)$fix['id'] : null, (int)$data['superseded_by']))) {
        $errors[] = $p;
    }
    $newOwner = null;
    if ($fix && $user['is_admin'] && trim((string)($_POST['owner'] ?? '')) !== '') { // admins can hand a fix to someone else
        $st = db()->prepare('SELECT id FROM users WHERE username = ?');
        $st->execute([strtolower(trim((string)$_POST['owner']))]);
        $newOwner = $st->fetchColumn() ?: null;
        if (!$newOwner) {
            $errors[] = 'There\'s no user called "' . trim((string)$_POST['owner']) . '" to hand this fix to.';
        }
    }
    $warnings = [];
    $mod = ['action' => 'ok'];
    if (!$errors) {
        $mod = mod_check($data, (int)$user['id'], $fix, 'web');
        if ($mod['action'] === 'block') {
            $errors[] = 'This contains a slur or hate speech, which isn\'t allowed on ' . config('site_name')
                . '. Swearing is fine; slurs aren\'t. Remove it and save again. Found: ' . implode('; ', mod_describe($mod['items'])) . '.';
        }
    }
    if (!$errors && $mod['action'] === 'ok' && $data['status'] === 'published' && empty($_POST['ack_sensitive'])) {
        $warnings = fix_sensitive_scan($data);
    }
    if ($errors || $warnings) {
        editor($data, $errors, $warnings, $fix);
    }
    $requested = $data['status'];
    if ($mod['action'] === 'hold') {
        $data['status'] = 'draft';
    }
    $before = $fix ? fix_form_data($fix) : null;
    $id = save_fix($fix ? (int)$fix['id'] : null, (int)$user['id'], $data);
    if ($fix) {
        audit_fix_saved($fix, $before, $data);
        if ($newOwner && (int)$newOwner !== (int)$fix['user_id']) {
            transfer_fix($fix, (int)$newOwner);
        }
    } else {
        audit('fix.create', "Created \"{$data['title']}\" ({$data['status']})", ['fix_id' => $id, 'details' => ['kind' => $data['kind'], 'status' => $data['status']]]);
    }
    if ($mod['action'] === 'hold') {
        mod_hold($id, (int)($fix['user_id'] ?? $user['id']), $data, $mod['items'], 'web', $requested);
        flash('Saved, but held for review: it contains a word that is often used as a slur ('
            . implode('; ', mod_describe($mod['items'])) . '). If it\'s used innocently, there\'s nothing to do: an admin will approve it'
            . ($requested === 'published' ? ' and it will go live.' : '.') . ' Otherwise, edit it to remove the word.');
    } else {
        mod_release_if_clean($id, $fix);
        flash($data['status'] === 'published' ? 'Published! Thanks for sharing.' : 'Saved as a draft. Only you (and admins) can see it.');
    }
    redirect(fix_url(find_fix($id)));
}

function page_submit(): never
{
    require_login();
    csrf_token();
    editor(empty_fix_form(), [], [], null);
}

function do_submit(): never
{
    handle_fix_post(null);
}

function editable_fix(string $id): array
{
    require_login();
    $fix = find_fix((int)$id);
    if (!$fix) {
        abort(404);
    }
    if (!can_edit($fix)) {
        abort(403, 'You can only edit fixes you posted.');
    }
    return $fix;
}

function page_edit(string $id): never
{
    $fix = editable_fix($id);
    csrf_token();
    editor(fix_form_data($fix), [], [], $fix);
}

function do_edit(string $id): never
{
    handle_fix_post(editable_fix($id));
}

/** One-click publish / unpublish from My fixes or the fix page. */
function do_set_status(string $id): never
{
    $fix = editable_fix($id);
    check_csrf();
    $status = ($_POST['status'] ?? '') === 'published' ? 'published' : 'draft';
    // return=fix -> back to the fix page; otherwise a local path such as /my or /my?all=1
    $back = ($_POST['return'] ?? '') === 'fix' ? fix_url($fix) : safe_next($_POST['return'] ?? null);

    if ($status === 'published' && $fix['moderation'] === 'held') {
        flash('"' . $fix['title'] . '" is held for review by an admin and can\'t be published yet. Edit it to remove the flagged word, or wait for an admin to approve it.');
        redirect($back);
    }
    if ($status === 'published') {
        $data = ['status' => 'published'] + fix_form_data($fix);
        // Same private-info gate as the editor: if anything is flagged, show it in the editor.
        if ($warnings = fix_sensitive_scan($data)) {
            editor($data, [], $warnings, $fix);
        }
    }

    set_fix_status((int)$fix['id'], $status);
    if ($fix['status'] !== $status) {
        audit($status === 'published' ? 'fix.publish' : 'fix.unpublish', ($status === 'published' ? 'Published' : 'Unpublished') . " \"{$fix['title']}\"", ['fix_id' => (int)$fix['id']]);
    }
    $me = current_user();
    if ($fix['status'] !== $status && $fix['user_id'] && (int)$fix['user_id'] !== (int)$me['id']) {
        msg_fix_status_by_admin((int)$fix['user_id'], (int)$fix['id'], $fix['title'], $status, (int)$me['id']);
    }
    flash($status === 'published'
        ? 'Published "' . $fix['title'] . '". It\'s now live.'
        : 'Moved "' . $fix['title'] . '" back to draft. Only you and admins can see it.');
    redirect($back);
}

function do_delete(string $id): never
{
    $fix = editable_fix($id);
    check_csrf();
    db()->prepare('DELETE FROM fixes WHERE id = ?')->execute([$fix['id']]);
    audit('fix.delete', "Deleted \"{$fix['title']}\"", ['fix_id' => (int)$fix['id'], 'target_user_id' => $fix['user_id'] ? (int)$fix['user_id'] : null]);
    db()->exec('DELETE t FROM tags t LEFT JOIN fix_tags ft ON ft.tag_id = t.id WHERE ft.tag_id IS NULL');
    $me = current_user();
    if ($fix['user_id'] && (int)$fix['user_id'] !== (int)$me['id']) {
        msg_fix_removed((int)$fix['user_id'], $fix['title'], (int)$me['id'], null);
    }
    flash('Deleted "' . $fix['title'] . '".');
    redirect('/my');
}

function page_my(): never
{
    $u = require_login();
    $sql = 'SELECT ' . FIX_LIST_COLS . ' FROM fixes f LEFT JOIN users u ON u.id = f.user_id';
    $all = $u['is_admin'] && ($_GET['all'] ?? '') === '1';
    $st = db()->prepare($sql . ($all ? '' : ' WHERE f.user_id = ?') . ' ORDER BY f.updated_at DESC LIMIT 500');
    $st->execute($all ? [] : [$u['id']]);
    csrf_token();
    $fixes = attach_tags($st->fetchAll());
    render('my', ['fixes' => $fixes, 'all' => $all, 'stats' => fix_stats(array_column($fixes, 'id'))], ['title' => $all ? 'All fixes' : 'My fixes', 'robots' => 'noindex']);
}

/* ======================= account ======================= */

function page_account(?string $error = null): never
{
    $u = require_login();
    csrf_token();
    // A newly issued key is shown exactly once, then forgotten.
    $newKey = $_SESSION['new_api_key'] ?? null;
    $newSecret = $_SESSION['new_webhook_secret'] ?? null;
    unset($_SESSION['new_api_key'], $_SESSION['new_webhook_secret']);
    header('Cache-Control: no-store');
    $st = db()->prepare('SELECT display_name, email FROM users WHERE id = ?');
    $st->execute([$u['id']]);
    render('account', [
        'error'  => $error,
        'details' => $st->fetch(),
        'apiKeys' => api_keys_for((int)$u['id']),
        'webhook' => webhook_for((int)$u['id']),
        'newWebhookSecret' => $newSecret,
        'apiDefaultStatus' => api_default_status((int)$u['id']),
        'newKey' => $newKey,
    ], ['title' => 'Account', 'robots' => 'noindex']);
}

function do_account(): never
{
    $u = require_login();
    check_csrf();

    $action = (string)($_POST['action'] ?? 'password');
    if ($action === 'issue_key') {
        $key = issue_api_key((int)$u['id'], (string)($_POST['key_name'] ?? ''));
        if ($key === null) {
            page_account('You have ' . API_KEYS_PER_USER . ' keys, the most allowed. Revoke one you no longer use first.');
        }
        $_SESSION['new_api_key'] = $key;
        audit('key.create', 'Created API key "' . (api_keys_for((int)$u['id'])[0]['name'] ?? '') . '"');
        flash('New API key created. Your other keys keep working.');
        redirect('/account#api-key');
    }
    if ($action === 'revoke_key') {
        $kid = (int)($_POST['key_id'] ?? 0);
        $kname = array_column(api_keys_for((int)$u['id']), 'name', 'id')[$kid] ?? null;
        if (revoke_api_key((int)$u['id'], $kid)) {
            audit('key.revoke', 'Revoked API key "' . $kname . '"');
        }
        flash('API key revoked. Anything using it has stopped working.');
        redirect('/account#api-key');
    }
    if ($action === 'revoke_all_keys') {
        $n = revoke_all_api_keys((int)$u['id']);
        audit('key.revoke_all', "Revoked all $n API keys");
        flash("Revoked $n API key" . ($n === 1 ? '' : 's') . '.');
        redirect('/account#api-key');
    }
    if (in_array($action, ['webhook_save', 'webhook_delete', 'webhook_rotate', 'webhook_test'], true)) {
        account_webhook_action((int)$u['id'], $action);
    }
    if ($action === 'details') {
        $name = trim(preg_replace('/\s+/u', ' ', clean_text_line((string)($_POST['display_name'] ?? ''))) ?? '');
        $email = normalize_email((string)($_POST['email'] ?? ''));
        if ($name === '' || char_len($name) > 100) {
            page_account('Your name must be 1–100 characters.');
        }
        $scan = mod_scan_fix(['title' => $name, 'summary' => '', 'tags' => '', 'messages' => []]);
        if ($scan['block'] || $scan['review']) {
            page_account('That name contains a word that isn\'t allowed here.');
        }
        if ($p = email_problem($email, (int)$u['id'])) {
            page_account($p);
        }
        $st = db()->prepare('SELECT display_name, email FROM users WHERE id = ?');
        $st->execute([$u['id']]);
        $old = $st->fetch();
        db()->prepare('UPDATE users SET display_name = ?, email = ? WHERE id = ?')->execute([$name, $email, $u['id']]);
        $what = array_keys(array_filter(['name' => $old['display_name'] !== $name, 'email' => $old['email'] !== $email]));
        if ($what) {
            audit('account.details', 'Changed their ' . implode(' and ', $what));
        }
        flash($what ? 'Saved.' : 'Nothing changed.');
        redirect('/account#details');
    }
    if ($action === 'api_prefs') {
        $status = ($_POST['api_default_status'] ?? '') === 'published' ? 'published' : 'draft';
        set_api_default_status((int)$u['id'], $status);
        audit('account.api_prefs', "API submissions now default to $status");
        flash($status === 'published'
            ? 'New API submissions will now go live automatically.'
            : 'New API submissions will now be saved as drafts for you to review.');
        redirect('/account#api-key');
    }

    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$u['id']]);
    $hash = (string)$st->fetchColumn();
    $new = (string)($_POST['new_password'] ?? '');
    if (!password_verify((string)($_POST['current_password'] ?? ''), $hash)) {
        page_account('Current password is wrong.');
    }
    if (strlen($new) < 10) {
        page_account('New password must be at least 10 characters.');
    }
    if ($new !== ($_POST['confirm_password'] ?? '')) {
        page_account("New passwords don't match.");
    }
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $u['id']]);
    audit('account.password', 'Changed their password');
    session_regenerate_id(true);
    flash('Password changed.');
    redirect('/account');
}

/* ======================= admin ======================= */

function admin_username(int $uid): string
{
    $st = db()->prepare('SELECT username FROM users WHERE id = ?');
    $st->execute([$uid]);
    return (string)($st->fetchColumn() ?: "#$uid");
}

function admin_flag(int $uid, string $col): bool
{
    $st = db()->prepare("SELECT $col FROM users WHERE id = ?"); // $col is a fixed column name from the caller
    $st->execute([$uid]);
    return (bool)$st->fetchColumn();
}

function page_admin_users(?string $error = null): never
{
    require_admin();
    csrf_token();
    $users = db()->query('SELECT u.id, u.username, u.display_name, u.is_admin, u.created_at, u.last_login_at,
        (SELECT COUNT(*) FROM api_keys k WHERE k.user_id = u.id) AS key_count,
        (SELECT MAX(k.last_used_at) FROM api_keys k WHERE k.user_id = u.id) AS key_last_used,
        u.is_test_account, u.allow_ai_import, u.approved, u.email,
        (SELECT COUNT(*) FROM fixes f WHERE f.user_id = u.id) AS fix_count FROM users u ORDER BY u.approved, u.username')->fetchAll();
    render('admin_users', ['users' => $users, 'error' => $error, 'choices' => user_choices()], ['title' => 'Manage users', 'robots' => 'noindex']);
}

function do_admin_users(): never
{
    $me = require_admin();
    check_csrf();
    $pdo = db();
    $action = (string)($_POST['action'] ?? '');
    $uid = (int)($_POST['user_id'] ?? 0);

    switch ($action) {
        case 'create':
            $username = strtolower(trim((string)($_POST['username'] ?? '')));
            $display = trim((string)($_POST['display_name'] ?? '')) ?: $username;
            $email = normalize_email((string)($_POST['email'] ?? ''));
            if ($p = email_problem($email)) {
                page_admin_users($p);
            }
            $pass = (string)($_POST['password'] ?? '');
            if (!preg_match('/^[a-z0-9_.-]{3,50}$/', $username)) {
                page_admin_users('Username must be 3–50 characters: letters, numbers, . _ -');
            }
            if (strlen($pass) < 10) {
                page_admin_users('Password must be at least 10 characters.');
            }
            $st = $pdo->prepare('SELECT 1 FROM users WHERE username = ?');
            $st->execute([$username]);
            if ($st->fetch()) {
                page_admin_users("Username \"$username\" is taken.");
            }
            $pdo->prepare('INSERT INTO users (username, display_name, email, password_hash, is_admin) VALUES (?, ?, ?, ?, ?)')
                ->execute([$username, substr($display, 0, 100), $email, password_hash($pass, PASSWORD_DEFAULT), !empty($_POST['is_admin']) ? 1 : 0]);
            audit('user.create', "Created user $username" . (!empty($_POST['is_admin']) ? ' (admin)' : ''), ['target_user_id' => (int)$pdo->lastInsertId()]);
            flash("Created user $username.");
            break;

        case 'reset':
            $pass = (string)($_POST['password'] ?? '');
            if (strlen($pass) < 10) {
                page_admin_users('Password must be at least 10 characters.');
            }
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $uid]);
            audit('user.password_reset', 'Reset the password of ' . admin_username($uid), ['target_user_id' => $uid]);
            flash('Password reset.');
            break;

        case 'details':
            $name = trim(preg_replace('/\s+/u', ' ', clean_text_line((string)($_POST['display_name'] ?? ''))) ?? '');
            $email = normalize_email((string)($_POST['email'] ?? ''));
            if ($name === '' || char_len($name) > 100) {
                page_admin_users('The name must be 1–100 characters.');
            }
            if ($p = email_problem($email, $uid)) {
                page_admin_users($p);
            }
            $pdo->prepare('UPDATE users SET display_name = ?, email = ? WHERE id = ?')->execute([$name, $email, $uid]);
            audit('user.details', 'Changed the name/email of ' . admin_username($uid), ['target_user_id' => $uid]);
            flash('Saved ' . admin_username($uid) . '.');
            break;

        case 'approve':
            $pdo->prepare('UPDATE users SET approved = 1 WHERE id = ? AND approved = 0')->execute([$uid]);
            audit('user.approve', 'Approved the account ' . admin_username($uid), ['target_user_id' => $uid]);
            send_message($uid, 'note', 'Welcome! Your account was approved', 'An admin approved your account. You can now read, search and share fixes.', null, (int)$me['id']);
            flash('Approved ' . admin_username($uid) . '. They can log in now.');
            break;

        case 'reject':
            $st = $pdo->prepare('SELECT username FROM users WHERE id = ? AND approved = 0');
            $st->execute([$uid]);
            if ($name = $st->fetchColumn()) {
                audit('user.reject', "Rejected and deleted the sign-up $name", ['target_user_id' => $uid]);
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
                flash("Rejected the sign-up $name. The account was deleted.");
            }
            break;

        case 'toggle_admin':
            if ($uid === (int)$me['id']) {
                page_admin_users("You can't remove your own admin rights.");
            }
            $pdo->prepare('UPDATE users SET is_admin = 1 - is_admin WHERE id = ?')->execute([$uid]);
            audit('user.admin', 'Changed admin rights of ' . admin_username($uid) . ' (now ' . (admin_flag($uid, 'is_admin') ? 'admin' : 'contributor') . ')', ['target_user_id' => $uid]);
            flash('Admin rights updated.');
            break;

        case 'toggle_test':
            $pdo->prepare('UPDATE users SET is_test_account = 1 - is_test_account WHERE id = ?')->execute([$uid]);
            audit('user.test_account', admin_username($uid) . ' is ' . (admin_flag($uid, 'is_test_account') ? 'now' : 'no longer') . ' a test account', ['target_user_id' => $uid]);
            flash('Test-account setting updated.');
            break;

        case 'toggle_ai_import':
            $pdo->prepare('UPDATE users SET allow_ai_import = 1 - allow_ai_import WHERE id = ?')->execute([$uid]);
            audit('user.ai_import', admin_username($uid) . ' ' . (admin_flag($uid, 'allow_ai_import') ? 'may now' : 'may no longer') . ' use document import', ['target_user_id' => $uid]);
            flash('Document-import access updated.');
            break;

        case 'revoke_key':
            $n = revoke_all_api_keys($uid);
            audit('user.keys_revoked', "Revoked all $n API keys of " . admin_username($uid), ['target_user_id' => $uid]);
            flash("Revoked $n API key" . ($n === 1 ? '' : 's') . '.');
            break;

        case 'message':
            $subject = trim(preg_replace('/\s+/', ' ', (string)($_POST['subject'] ?? '')) ?? '');
            $body = trim(str_replace("\r\n", "\n", (string)($_POST['body'] ?? '')));
            if ($subject === '' || $body === '') {
                page_admin_users('A message needs a subject and some text.');
            }
            $st = $pdo->prepare('SELECT display_name FROM users WHERE id = ?');
            $st->execute([$uid]);
            if (!($name = $st->fetchColumn())) {
                abort(404);
            }
            send_message($uid, 'note', substr($subject, 0, 200), substr($body, 0, 5000), null, null);
            // sender recorded separately so a message to yourself (testing) still arrives
            $pdo->prepare('UPDATE user_messages SET sender_id = ? WHERE id = ?')->execute([$me['id'], $pdo->lastInsertId()]);
            audit('user.message', "Sent a message to $name: " . substr($subject, 0, 200), ['target_user_id' => $uid]);
            flash('Message sent to ' . $name . '.');
            break;

        case 'delete':
            if ($uid === (int)$me['id']) {
                page_admin_users("You can't delete yourself.");
            }
            $heir = (int)($_POST['transfer_to'] ?? 0);
            $moved = $heir && $heir !== $uid ? transfer_fixes($uid, $heir, (int)$me['id']) : 0;
            audit('user.delete', 'Deleted user ' . admin_username($uid), ['target_user_id' => $uid]);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
            flash($moved ? "User deleted. Their $moved fix" . ($moved === 1 ? ' was' : 'es were') . ' handed over to ' . admin_username($heir) . '.'
                : 'User deleted. Their published fixes remain, credited to "Former contributor".');
            break;

        case 'transfer':
            $to = (int)($_POST['transfer_to'] ?? 0);
            if (!$to || $to === $uid) {
                page_admin_users('Choose who to hand the fixes over to.');
            }
            $n = transfer_fixes($uid, $to, (int)$me['id']);
            flash($n ? "Handed over $n fix" . ($n === 1 ? '' : 'es') . ' from ' . admin_username($uid) . ' to ' . admin_username($to) . '. They\'ve been sent a message.' : 'There were no fixes to hand over.');
            break;

        default:
            abort(400);
    }
    redirect('/admin/users');
}

/* ======================= moderation review ======================= */

function page_admin_review(?string $error = null): never
{
    require_admin();
    csrf_token();
    $history = ($_GET['view'] ?? '') === 'history';
    $rows = db()->query("SELECT mf.*, u.username, u.display_name, r.username AS resolved_by_name,
            f.slug, f.status AS fix_status, f.moderation AS fix_moderation
        FROM moderation_flags mf
        LEFT JOIN users u ON u.id = mf.user_id
        LEFT JOIN users r ON r.id = mf.resolved_by
        LEFT JOIN fixes f ON f.id = mf.fix_id
        WHERE mf.status " . ($history ? "<> 'open' ORDER BY mf.resolved_at DESC, mf.id DESC LIMIT 200" : "= 'open' ORDER BY mf.last_seen_at DESC"))->fetchAll();
    foreach ($rows as &$r) {
        $r['excerpts'] = json_decode($r['excerpts'], true) ?: [];
    }
    unset($r);
    $terms = db()->query('SELECT mt.*, u.username FROM moderation_terms mt LEFT JOIN users u ON u.id = mt.created_by ORDER BY mt.tier, mt.term')->fetchAll();
    render('admin_review', [
        'reports' => $history ? [] : open_report_groups(),
        'reportHistory' => $history ? report_history() : [],
        'rows' => $rows,
        'history' => $history,
        'terms' => $terms,
        'error' => $error,
        'builtin' => ['block' => count(MOD_BLOCK_TERMS), 'review' => count(MOD_REVIEW_TERMS), 'allow' => count(MOD_ALLOW_PHRASES)],
    ], ['title' => 'Review', 'robots' => 'noindex']);
}

function do_admin_review(): never
{
    $me = require_admin();
    check_csrf();
    $pdo = db();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add_term' || $action === 'delete_term') {
        if ($action === 'add_term') {
            $term = strtolower(trim(preg_replace('/\s+/', ' ', (string)($_POST['term'] ?? '')) ?? ''));
            $tier = (string)($_POST['tier'] ?? '');
            if (!in_array($tier, ['block', 'review', 'allow'], true)) {
                page_admin_review('Choose block, review or allow.');
            }
            if (!preg_match('/^[a-z][a-z \'\-]{1,98}[a-z]$/', $term)) {
                page_admin_review('Terms are 3–100 letters (spaces, hyphens and apostrophes allowed between letters).');
            }
            $pdo->prepare('INSERT INTO moderation_terms (term, tier, created_by) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE tier = VALUES(tier), created_by = VALUES(created_by), created_at = NOW()')
                ->execute([$term, $tier, $me['id']]);
            audit('moderation.term_add', 'Added a term to the ' . $tier . ' list');
            flash('Added "' . mod_mask($term) . '" to the ' . $tier . ' list. It applies to new and edited submissions.');
        } else {
            $pdo->prepare('DELETE FROM moderation_terms WHERE id = ?')->execute([(int)($_POST['term_id'] ?? 0)]);
            audit('moderation.term_remove', 'Removed a moderation term');
            flash('Term removed.');
        }
        redirect('/admin/review#terms');
    }

    if (in_array($action, ['report_keep', 'report_ask', 'report_unpublish', 'report_delete'], true)) {
        $rnote = trim(substr((string)($_POST['note'] ?? ''), 0, 2000));
        $rfix = find_fix((int)($_POST['fix_id'] ?? 0));
        flash(resolve_reports((int)($_POST['fix_id'] ?? 0), substr($action, 7), $rnote === '' ? null : $rnote, $me));
        audit('report.' . substr($action, 7), 'Resolved reports on "' . ($rfix['title'] ?? '#' . (int)($_POST['fix_id'] ?? 0)) . '": ' . substr($action, 7), ['fix_id' => (int)($_POST['fix_id'] ?? 0), 'details' => ['note' => $rnote ?: null]]);
        redirect('/admin/review');
    }

    if ($action === 'reopen') { // a rejected item goes back to the Open list
        $st = $pdo->prepare("UPDATE moderation_flags mf JOIN fixes f ON f.id = mf.fix_id AND f.moderation = 'held'
            SET mf.status = 'open', mf.resolved_at = NULL, mf.resolved_by = NULL
            WHERE mf.id = ? AND mf.kind = 'held' AND mf.status = 'rejected'");
        $st->execute([(int)($_POST['flag_id'] ?? 0)]);
        flash($st->rowCount() ? 'Reopened. It\'s back in the Open list.' : 'That item can\'t be reopened (the fix was edited or deleted).');
        redirect('/admin/review');
    }

    $st = $pdo->prepare("SELECT * FROM moderation_flags WHERE id = ? AND status = 'open'");
    $st->execute([(int)($_POST['flag_id'] ?? 0)]);
    $flag = $st->fetch();
    if (!$flag) {
        flash('That item was already handled.');
        redirect('/admin/review');
    }
    $note = trim(substr((string)($_POST['note'] ?? ''), 0, 2000));
    $note = $note === '' ? null : $note;
    $close = fn(string $status) => $pdo->prepare('UPDATE moderation_flags SET status = ?, admin_note = ?, resolved_at = NOW(), resolved_by = ? WHERE id = ?')
        ->execute([$status, $note, $me['id'], $flag['id']]);
    $fix = $flag['fix_id'] ? find_fix((int)$flag['fix_id']) : null;
    $ownerId = $fix && $fix['user_id'] ? (int)$fix['user_id'] : ($flag['user_id'] ? (int)$flag['user_id'] : null);
    $terms = array_map('trim', explode(',', $flag['terms']));
    $told = fn() => $ownerId && $ownerId !== (int)$me['id'] ? ' The author has been sent a message.' : '';

    switch ($action) {
        case 'approve': // held fix: lift the hold, publish if the author asked for that
            if ($flag['kind'] !== 'held' || !$fix) {
                break;
            }
            $publish = $flag['requested_status'] === 'published';
            $pdo->prepare("UPDATE fixes SET moderation = 'approved', moderation_terms = ? WHERE id = ?")
                ->execute([$fix['moderation_terms'] ?: $flag['terms'], $fix['id']]);
            if ($publish) {
                set_fix_status((int)$fix['id'], 'published');
            }
            $close('approved');
            audit('moderation.approve', "Approved held fix \"{$fix['title']}\"" . ($publish ? ' and published it' : ''), ['fix_id' => (int)$fix['id']]);
            msg_fix_approved($ownerId, (int)$fix['id'], $fix['title'], $publish, (int)$me['id'], $note);
            flash('Approved "' . $fix['title'] . '"' . ($publish ? ' and published it.' : '. It stays a draft until the author publishes it.') . $told());
            break;

        case 'reject': // held fix: keep it hidden; the author can edit the word out
            $close('rejected');
            audit('moderation.reject', 'Did not approve held fix "' . ($fix['title'] ?? $flag['title']) . '"', ['fix_id' => $fix ? (int)$fix['id'] : null]);
            if ($fix) {
                msg_fix_rejected($ownerId, (int)$fix['id'], $fix['title'], $terms, (int)$me['id'], $note);
            }
            flash('Not approved. The fix stays hidden; if the author edits the word out, the hold is lifted.' . $told());
            break;

        case 'delete_fix':
            if ($fix) {
                $pdo->prepare('DELETE FROM fixes WHERE id = ?')->execute([$fix['id']]);
                $pdo->exec('DELETE t FROM tags t LEFT JOIN fix_tags ft ON ft.tag_id = t.id WHERE ft.tag_id IS NULL');
            }
            $close('rejected');
            audit('moderation.delete', 'Deleted flagged fix "' . ($fix['title'] ?? $flag['title']) . '"', ['fix_id' => $fix ? (int)$fix['id'] : null]);
            if ($fix) {
                msg_fix_removed($ownerId, $fix['title'], (int)$me['id'], $note);
            }
            flash('Deleted the fix' . ($fix ? ' "' . $fix['title'] . '"' : '') . '.' . ($fix ? $told() : ''));
            break;

        case 'dismiss': // refused submission: nothing to do but acknowledge it
            $close('dismissed');
            flash('Marked as reviewed.');
            break;
    }
    redirect('/admin/review');
}

/* ======================= messages ======================= */

function page_messages(): never
{
    $u = require_login();
    csrf_token();
    $msgs = user_messages((int)$u['id'], 200);
    mark_messages_read((int)$u['id']); // viewing the inbox reads everything; unread ones are highlighted this once
    render('messages', ['msgs' => $msgs], ['title' => 'Messages', 'robots' => 'noindex']);
}

function do_messages(): never
{
    $u = require_login();
    check_csrf();
    if (($_POST['action'] ?? '') === 'delete') {
        db()->prepare('DELETE FROM user_messages WHERE id = ? AND user_id = ?')->execute([(int)($_POST['id'] ?? 0), $u['id']]);
        flash('Message deleted.');
    } elseif (($_POST['action'] ?? '') === 'delete_all') {
        db()->prepare('DELETE FROM user_messages WHERE user_id = ?')->execute([$u['id']]);
        flash('All messages deleted.');
    }
    redirect('/messages');
}

/* ======================= reader reports ======================= */

function reportable_fix(string $id): array
{
    $fix = find_fix((int)$id);
    if (!$fix || $fix['status'] !== 'published') {
        abort(404);
    }
    return $fix;
}

function page_report(string $id, ?string $error = null, array $form = []): never
{
    $fix = reportable_fix($id);
    csrf_token(); // starts a session only here, so fix pages themselves stay cookie-free
    render('report', ['fix' => $fix, 'error' => $error, 'form' => $form + ['reason' => '', 'details' => '']],
        ['title' => 'Report: ' . $fix['title'], 'robots' => 'noindex']);
}

function do_report(string $id): never
{
    $fix = reportable_fix($id);
    check_csrf();
    $form = ['reason' => (string)($_POST['reason'] ?? ''), 'details' => (string)($_POST['details'] ?? '')];
    // Honeypot: a field people never see. Bots that fill it get a normal-looking thank-you.
    if (trim((string)($_POST['website'] ?? '')) === '') {
        $u = current_user();
        if ($err = save_report($fix, $form['reason'], $form['details'], $u ? (int)$u['id'] : null)) {
            page_report($id, $err, $form);
        }
        audit('report.create', "Reported \"{$fix['title']}\"", ['fix_id' => (int)$fix['id']]);
    }
    flash('Thanks for the report. An admin will take a look.');
    redirect(fix_url($fix));
}

/* ======================= code block downloads ======================= */

/** GET /fix/{id}/code/{n}[/filename]: one code block as a plain-text attachment. */
function do_code_download(string $id, string $n): never
{
    $fix = find_fix((int)$id);
    if (!$fix || ($fix['status'] !== 'published' && !can_edit($fix))) {
        abort(404);
    }
    $blocks = fix_code_blocks($fix, fix_messages((int)$fix['id']));
    $block = $blocks[(int)$n] ?? null;
    $chk = $block ? code_download_check($block['lang'], $block['code']) : ['ok' => false];
    if (!$chk['ok']) {
        abort(404);
    }
    $body = rtrim($block['code'], "\n") . "\n";
    $file = code_filename((int)$fix['id'], (int)$n, $chk['ext'], (int)$n === fix_script_block_no($fix) ? $fix['script_name'] : ($block['name'] !== '' ? $block['name'] : null));
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Content-Length: ' . strlen($body));
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: ' . ($fix['status'] === 'published' && !auth_only() ? 'public, max-age=300' : 'private, no-store'));
    track_download((int)$fix['id']);
    echo $body;
    exit;
}
