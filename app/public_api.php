<?php
declare(strict_types=1);

/*
 * Public read API: browse, search and read published fixes as JSON. No key needed.
 *
 * Returns only what anyone can already read on the site: published fixes, never drafts or fixes held
 * for review, and (on a production site) never test-account data, matching the sitemap. Rate-limited
 * per IP address. CORS is open, since nothing here depends on who is asking.
 *
 *   GET /api/public/fixes        list / search (q, tag, kind, human, updated_since, sort, limit, offset)
 *   GET /api/public/fixes/{id}   one fix in full (summary, conversation, script or article)
 *   GET /api/public/tags         tags with their number of published fixes
 */

const PUBLIC_API_PER_MINUTE = 60;   // requests per IP per minute (config: public_api_per_minute)
const PUBLIC_API_MAX_LIMIT = 50;

function public_json(array $data, int $code = 200, int $maxAge = 60): never
{
    if (!empty($GLOBALS['api_capture'])) {
        throw new ApiCapture($data, $code);
    }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('X-Robots-Tag: noindex');
    header($code === 200 && !auth_only() ? "Cache-Control: public, max-age=$maxAge" : 'Cache-Control: ' . ($code === 200 ? 'private, max-age=60' : 'no-store'));
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function public_error(int $code, string $message, array $extra = []): never
{
    public_json(['error' => $message] + $extra, $code);
}

/** Count this request against the caller's IP; 429 when over the limit. */
/**
 * When the library is logged-in only, the "public" API needs a key too (or a logged-in browser session,
 * for the site's own pages). Stops with 401 otherwise.
 */
function public_access(): void
{
    if (auth_only() && !current_user()) {
        api_user();
    }
}

function public_rate_limit(): void
{
    $limit = max(1, (int)config('public_api_per_minute', PUBLIC_API_PER_MINUTE));
    $pdo = db();
    $ip = client_ip();
    $pdo->prepare('INSERT INTO public_api_hits (ip, minute) VALUES (?, DATE_FORMAT(NOW(), "%Y-%m-%d %H:%i:00"))
        ON DUPLICATE KEY UPDATE hits = hits + 1')->execute([$ip]);
    $st = $pdo->prepare('SELECT hits FROM public_api_hits WHERE ip = ? AND minute = DATE_FORMAT(NOW(), "%Y-%m-%d %H:%i:00")');
    $st->execute([$ip]);
    $hits = (int)$st->fetchColumn();
    if (random_int(1, 100) === 1) {
        $pdo->exec('DELETE FROM public_api_hits WHERE minute < NOW() - INTERVAL 10 MINUTE');
    }
    header("X-RateLimit-Limit: $limit");
    header('X-RateLimit-Remaining: ' . max(0, $limit - $hits));
    if ($hits > $limit) {
        header('Retry-After: ' . (60 - (int)date('s')));
        public_error(429, "Too many requests: the limit is $limit per minute per IP address. Wait and retry.", ['code' => 'rate_limited']);
    }
}

/** SQL conditions every public query applies: published, not held, not test data (on production). */
function public_base_conditions(): array
{
    $c = ["f.status = 'published'", "f.moderation <> 'held'"];
    if (!is_test_site()) {
        $c[] = 'COALESCE(u.is_test_account, 0) = 0';
    }
    return $c;
}

/** One fix as the public API shows it. $full adds the content. */
function public_fix_out(array $f, bool $full, ?array $messages = null): array
{
    $out = [
        'id' => (int)$f['id'],
        'title' => $f['title'],
        'url' => url(fix_url($f)),
        'kind' => $f['kind'],
        'ai_used' => $f['ai_used'],
        ...(show_info() ? ['internal_name' => ($f['internal_name'] ?? null) ?: null] : []),
        'tags' => array_map(fn($t) => ['name' => $t['name'], 'slug' => $t['slug']], $f['tags'] ?? []),
        'author' => $f['author'] ?? null,
        'source_url' => ($f['source_url'] ?? null) ?: null,
        'published_at' => $f['published_at'] ? iso_date($f['published_at']) : null,
        'updated_at' => iso_date($f['updated_at']),
        'summary' => $f['summary'],
        'superseded_by' => !empty($f['superseded_by']) ? (int)$f['superseded_by'] : null,
        'worked_count' => (int)($f['worked_count'] ?? worked_count((int)$f['id'])),
        'license' => content_license(),
    ];
    if ($full) {
        $out['script'] = $f['kind'] === 'script'
            ? ['code' => (string)$f['script_code'], 'filename' => (string)$f['script_name'], 'language' => (string)$f['script_lang']]
            : null;
        $out['article'] = $f['kind'] === 'article' ? (string)$f['article_body'] : null;
        $out['messages'] = array_map(fn($m) => ['role' => $m['role'], 'content' => $m['content']], $messages ?? fix_messages((int)$f['id']));
        $out['comments'] = array_values(array_map('comment_out', array_filter(fix_comments((int)$f['id']), fn($c) => $c['deleted_at'] === null)));
    }
    return $out;
}

/** GET /api/public/fixes */
function public_list_fixes(): never
{
    public_access();
    public_rate_limit();
    $g = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';

    $limit = $g('limit') === '' ? 20 : (int)$g('limit');
    $offset = (int)$g('offset');
    if ($limit < 1 || $limit > PUBLIC_API_MAX_LIMIT || $offset < 0 || ($g('limit') !== '' && !ctype_digit($g('limit')))) {
        public_error(422, '"limit" must be 1–' . PUBLIC_API_MAX_LIMIT . ' and "offset" 0 or more.');
    }
    $where = public_base_conditions();
    $params = [];
    if (($kind = $g('kind')) !== '') {
        if (!in_array($kind, FIX_KINDS, true)) {
            public_error(422, '"kind" must be "chat", "script" or "article".');
        }
        $where[] = 'f.kind = ?';
        $params[] = $kind;
    }
    if (($tag = $g('tag')) !== '') {
        $where[] = 'EXISTS (SELECT 1 FROM fix_tags ft JOIN tags t ON t.id = ft.tag_id WHERE ft.fix_id = f.id AND t.slug = ?)';
        $params[] = strtolower($tag);
    }
    if (($human = $g('human')) !== '') {
        if (!in_array($human, ['true', 'false'], true)) {
            public_error(422, '"human" must be "true" or "false".');
        }
        $where[] = $human === 'true' ? "f.ai_used = 'Human-written'" : "COALESCE(f.ai_used, '') <> 'Human-written'";
    }
    if (($since = $g('updated_since')) !== '') {
        $ts = strtotime($since);
        if ($ts === false) {
            public_error(422, '"updated_since" must be a date and time, e.g. 2026-11-30T12:00:00Z.');
        }
        $where[] = 'f.updated_at > ?';
        $params[] = date('Y-m-d H:i:s', $ts); // the database stores server-local time, as strtotime returns
    }
    $sort = $g('sort');
    if (!in_array($sort, ['', 'relevance', 'published', 'updated'], true)) {
        public_error(422, '"sort" must be "relevance", "published" or "updated".');
    }

    $q = $g('q');
    if (char_len($q) > 200) {
        public_error(422, '"q" is too long (200 characters max).');
    }
    $scoreSel = '';
    $scoreParams = [];
    if ($q !== '') {
        $where[] = 'MATCH(f.title, f.summary, f.body_text) AGAINST (? IN NATURAL LANGUAGE MODE)';
        $qx = search_expand($q); // with synonyms
        $params[] = $qx;
        // Ranked like the site's search: fixes containing every word first, then by relevance.
        $all = ft_all_terms_query($q);
        $scoreSel = ', ' . ($all !== '' ? '(MATCH(f.title, f.summary, f.body_text) AGAINST (? IN BOOLEAN MODE) > 0)' : '0') . ' AS has_all'
            . ', (MATCH(f.title) AGAINST (? IN NATURAL LANGUAGE MODE) * 3 + MATCH(f.title, f.summary, f.body_text) AGAINST (? IN NATURAL LANGUAGE MODE)) AS score';
        $scoreParams = $all !== '' ? [$all, $qx, $qx] : [$qx, $qx];
    }
    $from = 'FROM fixes f LEFT JOIN users u ON u.id = f.user_id';
    $count = function () use (&$where, &$params, $from): int {
        $st = db()->prepare("SELECT COUNT(*) $from WHERE " . implode(' AND ', $where));
        $st->execute($params);
        return (int)$st->fetchColumn();
    };
    $total = $count();
    if ($q !== '' && $total === 0) {
        // Short or rare terms the full-text index skips ("7.2", "lp"): every term must appear somewhere.
        array_pop($where);
        array_pop($params);
        $scoreSel = '';
        $scoreParams = [];
        foreach (array_slice(array_filter(preg_split('/\s+/', $q) ?: [], fn($t) => $t !== ''), 0, 8) as $t) {
            $like = '%' . addcslashes($t, '%_\\') . '%';
            $where[] = '(f.title LIKE ? OR f.summary LIKE ? OR f.body_text LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        $total = $count();
    }
    $order = match (true) {
        $sort === 'updated' => 'f.updated_at DESC, f.id DESC',
        $sort === 'published' || $scoreSel === '' => 'f.published_at DESC, f.id DESC',
        default => 'has_all DESC, (f.superseded_by IS NULL) DESC, score DESC, f.published_at DESC, f.id DESC',
    };
    $st = db()->prepare('SELECT ' . FIX_LIST_COLS . "$scoreSel $from WHERE " . implode(' AND ', $where) . " ORDER BY $order LIMIT ? OFFSET ?");
    $st->execute([...$scoreParams, ...$params, $limit, $offset]);
    $rows = attach_tags($st->fetchAll());
    if ($q !== '' && $offset === 0) {
        log_search($q, $total, $kind, 'api');
    }

    public_json([
        'total' => $total,
        'offset' => $offset,
        'limit' => $limit,
        'next_offset' => $offset + count($rows) < $total ? $offset + count($rows) : null,
        'fixes' => array_map(fn($f) => public_fix_out($f, false), $rows),
    ]);
}

/** GET /api/public/fixes/{id} */
function public_get_fix(string $id): never
{
    public_access();
    public_rate_limit();
    $st = db()->prepare('SELECT f.*, u.display_name AS author FROM fixes f LEFT JOIN users u ON u.id = f.user_id
        WHERE f.id = ? AND ' . implode(' AND ', public_base_conditions()));
    $st->execute([(int)$id]);
    $fix = $st->fetch();
    if (!$fix) {
        public_error(404, 'No published fix with that ID.');
    }
    $fix['tags'] = tags_for([$fix['id']])[$fix['id']] ?? [];
    public_json(public_fix_out($fix, true), 200, 300);
}

/** GET /api/public/tags */
function public_tags(): never
{
    public_access();
    public_rate_limit();
    $rows = db()->query('SELECT t.name, t.slug, COUNT(*) AS fixes FROM tags t
        JOIN fix_tags ft ON ft.tag_id = t.id JOIN fixes f ON f.id = ft.fix_id LEFT JOIN users u ON u.id = f.user_id
        WHERE ' . implode(' AND ', public_base_conditions()) . ' GROUP BY t.id ORDER BY fixes DESC, t.slug LIMIT 1000')->fetchAll();
    public_json(['tags' => array_map(fn($r) => ['name' => $r['name'], 'slug' => $r['slug'], 'fixes' => (int)$r['fixes']], $rows)], 200, 300);
}

/** GET /api/openapi.json: the OpenAPI description, with this install's address as the server. */
function public_openapi(): never
{
    $spec = json_decode((string)file_get_contents(dirname(__DIR__) . '/docs/openapi.json'), true);
    if (!is_array($spec)) {
        public_error(500, 'The API description is missing.');
    }
    $spec['servers'] = [['url' => rtrim(url(''), '/'), 'description' => (string)config('site_name')]];
    public_json($spec, 200, 3600);
}
