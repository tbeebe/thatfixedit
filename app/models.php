<?php
declare(strict_types=1);

const FIX_LIST_COLS = 'f.id, f.slug, f.title, f.internal_name, f.summary, f.ai_used, f.kind, f.script_lang, f.source_url, f.status, f.superseded_by, f.moderation, f.published_at, f.updated_at, f.user_id, u.display_name AS author, COALESCE(u.is_test_account, 0) AS is_test,
    (SELECT COUNT(*) FROM fix_confirmations c WHERE c.fix_id = f.id) AS worked_count';

function fix_url(array $f): string
{
    return '/fix/' . $f['id'] . '-' . $f['slug'];
}

function find_fix(int $id): ?array
{
    $st = db()->prepare('SELECT f.*, u.display_name AS author, COALESCE(u.is_test_account, 0) AS is_test FROM fixes f LEFT JOIN users u ON u.id = f.user_id WHERE f.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function fix_messages(int $fixId): array
{
    $st = db()->prepare('SELECT role, content FROM messages WHERE fix_id = ? ORDER BY position');
    $st->execute([$fixId]);
    return $st->fetchAll();
}

/** Tags for many fixes at once: [fix_id => [[name, slug], ...]] */
function tags_for(array $fixIds): array
{
    if (!$fixIds) {
        return [];
    }
    $in = implode(',', array_fill(0, count($fixIds), '?'));
    $st = db()->prepare("SELECT ft.fix_id, t.name, t.slug FROM fix_tags ft JOIN tags t ON t.id = ft.tag_id WHERE ft.fix_id IN ($in) ORDER BY t.name");
    $st->execute(array_values($fixIds));
    $out = [];
    foreach ($st as $r) {
        $out[$r['fix_id']][] = $r;
    }
    return $out;
}

function attach_tags(array $fixes): array
{
    $tags = tags_for(array_column($fixes, 'id'));
    foreach ($fixes as &$f) {
        $f['tags'] = $tags[$f['id']] ?? [];
    }
    return $fixes;
}

function recent_fixes(int $limit, int $offset = 0): array
{
    $st = db()->prepare('SELECT ' . FIX_LIST_COLS . " FROM fixes f LEFT JOIN users u ON u.id = f.user_id
        WHERE f.status = 'published' ORDER BY f.published_at DESC LIMIT ? OFFSET ?");
    $st->execute([$limit, $offset]);
    return attach_tags($st->fetchAll());
}

function count_published(): int
{
    return (int)db()->query("SELECT COUNT(*) FROM fixes WHERE status = 'published'")->fetchColumn();
}

/** Full-text search with a LIKE fallback for short/rare terms. Returns [rows, total]. */
/** InnoDB's built-in full-text stopwords; a "+word" on one of these would match nothing. */
const FT_STOPWORDS = ['a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how',
    'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what', 'when', 'where',
    'who', 'will', 'with', 'und', 'www'];

/**
 * Turns "php-fpm 502 bad gateway" into "+php* +fpm* +502* +bad* +gateway*" (every word required),
 * skipping words the full-text index can't see (shorter than 3 chars, stopwords). '' if none left.
 */
function ft_all_terms_query(string $q): string
{
    preg_match_all('/[\p{L}\p{N}_]+/u', strtolower($q), $m);
    $syn = synonyms_in($q); // a word with synonyms may match any of them: +(k8s* kubernetes*)
    $terms = [];
    foreach ($m[0] as $w) {
        $alts = [];
        foreach ([$w, ...($syn[$w] ?? [])] as $t) {
            if (str_contains($t, ' ')) {
                $alts[] = '"' . str_replace('"', '', $t) . '"';
            } elseif (strlen($t) >= 3 && !in_array($t, FT_STOPWORDS, true) && preg_match('/^[\p{L}\p{N}_]+$/u', $t)) {
                $alts[] = $t . '*';
            }
        }
        if (!$alts || (strlen($w) < 3 && !isset($syn[$w])) || in_array($w, FT_STOPWORDS, true) && !isset($syn[$w])) {
            continue;
        }
        $terms[$w] = count($alts) === 1 ? '+' . $alts[0] : '+(' . implode(' ', $alts) . ')';
    }
    return implode(' ', array_slice($terms, 0, 12));
}

/**
 * Returns [rows, total, totalMatchingAllWords]. Results containing every search word come first,
 * then the rest by relevance (title matches weighted x3).
 */
/** Kinds of entry: an AI conversation, a script with a description, or an article. */
const FIX_KINDS = ['chat', 'script', 'article'];

/** Search filters (?show=): extra condition on fixes f. Fixed strings only, never user input. */
const SEARCH_FILTERS = [
    'chats'   => ['AI conversations', "f.kind = 'chat'"],
    'scripts' => ['Scripts', "f.kind = 'script'"],
    'articles' => ['Articles', "f.kind = 'article'"],
    'human'   => ['Human-written', "f.ai_used = 'Human-written'"],
];

function search_fixes(string $q, int $limit, int $offset, string $show = ''): array
{
    $pdo = db();
    $raw = $q;
    $q = search_expand($q); // add synonyms ("k8s" also finds "kubernetes")
    $filter = isset(SEARCH_FILTERS[$show]) ? ' AND ' . SEARCH_FILTERS[$show][1] : '';
    $st = $pdo->prepare("SELECT COUNT(*) FROM fixes f WHERE f.status = 'published' AND MATCH(f.title, f.summary, f.body_text) AGAINST (? IN NATURAL LANGUAGE MODE)$filter");
    $st->execute([$q]);
    $total = (int)$st->fetchColumn();

    if ($total > 0) {
        $all = ft_all_terms_query($raw);
        $allTotal = 0;
        $allExpr = '0';
        $params = [];
        if ($all !== '') {
            $st = $pdo->prepare("SELECT COUNT(*) FROM fixes f WHERE f.status = 'published' AND MATCH(f.title, f.summary, f.body_text) AGAINST (? IN BOOLEAN MODE)$filter");
            $st->execute([$all]);
            $allTotal = min($total, (int)$st->fetchColumn());
            if ($allTotal > 0) {
                $allExpr = '(MATCH(f.title, f.summary, f.body_text) AGAINST (? IN BOOLEAN MODE) > 0)';
                $params[] = $all;
            }
        }
        $st = $pdo->prepare('SELECT ' . FIX_LIST_COLS . ", $allExpr AS has_all,
                (MATCH(f.title) AGAINST (? IN NATURAL LANGUAGE MODE) * 3
                 + MATCH(f.title, f.summary, f.body_text) AGAINST (? IN NATURAL LANGUAGE MODE)) AS score
            FROM fixes f LEFT JOIN users u ON u.id = f.user_id
            WHERE f.status = 'published' AND MATCH(f.title, f.summary, f.body_text) AGAINST (? IN NATURAL LANGUAGE MODE)$filter
            ORDER BY has_all DESC, (f.superseded_by IS NULL) DESC, score DESC, f.published_at DESC LIMIT ? OFFSET ?");
        $st->execute([...$params, $q, $q, $q, $limit, $offset]);
        return [attach_tags($st->fetchAll()), $total, $allTotal];
    }

    // Fallback: every term must appear somewhere (handles "7.2", "lp", etc.)
    $terms = array_slice(array_filter(preg_split('/\s+/', $raw) ?: [], fn($t) => $t !== ''), 0, 8);
    if (!$terms) {
        return [[], 0, 0];
    }
    $where = [];
    $params = [];
    foreach ($terms as $t) {
        $like = '%' . addcslashes($t, '%_\\') . '%';
        $where[] = '(f.title LIKE ? OR f.summary LIKE ? OR f.body_text LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    $cond = "f.status = 'published' AND " . implode(' AND ', $where) . $filter;
    $st = $pdo->prepare("SELECT COUNT(*) FROM fixes f WHERE $cond");
    $st->execute($params);
    $total = (int)$st->fetchColumn();
    $st = $pdo->prepare('SELECT ' . FIX_LIST_COLS . " FROM fixes f LEFT JOIN users u ON u.id = f.user_id
        WHERE $cond ORDER BY f.published_at DESC LIMIT ? OFFSET ?");
    $st->execute([...$params, $limit, $offset]);
    return [attach_tags($st->fetchAll()), $total, $total]; // every term required, so all match
}

function find_tag(string $slug): ?array
{
    $st = db()->prepare('SELECT * FROM tags WHERE slug = ?');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}

function fixes_by_tag(int $tagId, int $limit, int $offset): array
{
    $st = db()->prepare("SELECT COUNT(*) FROM fix_tags ft JOIN fixes f ON f.id = ft.fix_id WHERE ft.tag_id = ? AND f.status = 'published'");
    $st->execute([$tagId]);
    $total = (int)$st->fetchColumn();
    $st = db()->prepare('SELECT ' . FIX_LIST_COLS . " FROM fix_tags ft JOIN fixes f ON f.id = ft.fix_id LEFT JOIN users u ON u.id = f.user_id
        WHERE ft.tag_id = ? AND f.status = 'published' ORDER BY f.published_at DESC LIMIT ? OFFSET ?");
    $st->execute([$tagId, $limit, $offset]);
    return [attach_tags($st->fetchAll()), $total];
}

function all_tags_with_counts(int $limit = 500): array
{
    $st = db()->prepare("SELECT t.name, t.slug, COUNT(*) AS n FROM tags t
        JOIN fix_tags ft ON ft.tag_id = t.id JOIN fixes f ON f.id = ft.fix_id AND f.status = 'published'
        GROUP BY t.id ORDER BY n DESC, t.name LIMIT ?");
    $st->execute([$limit]);
    return $st->fetchAll();
}

/** Number of tags with at least one published fix. */
function count_tags(): int
{
    return (int)db()->query("SELECT COUNT(DISTINCT ft.tag_id) FROM fix_tags ft
        JOIN fixes f ON f.id = ft.fix_id AND f.status = 'published'")->fetchColumn();
}

function parse_tags(string $raw): array
{
    $out = [];
    foreach (preg_split('/[,;\n]+/', $raw) ?: [] as $t) {
        $t = trim(preg_replace('/\s+/', ' ', $t) ?? '');
        if ($t === '') {
            continue;
        }
        $t = char_cut($t, 50);
        $out[slugify($t, 60)] = $t;
    }
    return array_slice(tags_resolve_aliases($out), 0, 10, true); // "k8s" → the "kubernetes" tag, if that's an alias
}

/**
 * Create or update a fix. $data: title, summary, tags (raw string), status, ai_used, messages [[role, content], ...],
 * kind ('chat' | 'script' | 'article'), for scripts: script ['code', 'lang', 'name'], for articles: article (Markdown). Optional source_ref + source_hash
 * (importers: the file's id and the sha1 of the file as imported; site edits never change them).
 * Returns the fix id.
 */
function save_fix(?int $id, int $userId, array $data): int
{
    $pdo = db();
    if ($id !== null) {
        revision_before_first_change($id); // fixes from before version history: keep what they were
    }
    $pdo->beginTransaction();
    try {
        $kind = in_array($data['kind'] ?? 'chat', FIX_KINDS, true) ? $data['kind'] : 'chat';
        $script = $kind === 'script' ? $data['script'] : ['code' => null, 'lang' => null, 'name' => null];
        $article = $kind === 'article' ? (string)$data['article'] : null;
        // Internal name: only stored when the form/API sent it (internal copies), so an edit on a site with
        // show_info off never erases it. Searchable only on internal copies.
        $hasInternal = array_key_exists('internal_name', $data);
        $internal = $hasInternal && trim((string)$data['internal_name']) !== '' ? (string)$data['internal_name'] : null;
        $bodyText = implode("\n\n", array_filter([show_info() ? $internal : null, $script['code'], $article, ...array_column($data['messages'], 'content')], fn($t) => $t !== null && $t !== ''));
        $slug = slugify($data['title']);
        $publish = $data['status'] === 'published';
        $sourceUrl = trim((string)($data['source_url'] ?? '')) !== '' ? (string)$data['source_url'] : null;
        $cols = [$slug, $data['title'], $data['summary'], $data['ai_used'] ?? null, $kind,
            $script['lang'], $script['name'], $script['code'], $article, $bodyText, $data['status']];

        if ($id === null) {
            $st = $pdo->prepare('INSERT INTO fixes (slug, title, summary, ai_used,  kind, script_lang, script_name, script_code,
                article_body, body_text, status, source_url, user_id, source_ref, source_hash, internal_name, published_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ' . ($publish ? 'NOW()' : 'NULL') . ')');
            $st->execute([...$cols, $sourceUrl, $userId, $data['source_ref'] ?? null, $data['source_hash'] ?? null, $internal]);
            $id = (int)$pdo->lastInsertId();
        } else {
            $st = $pdo->prepare('UPDATE fixes SET slug = ?, title = ?, summary = ?, ai_used = ?, kind = ?, script_lang = ?, script_name = ?,
                script_code = ?, article_body = ?, body_text = ?, status = ?, source_url = ?,' . ($hasInternal ? ' internal_name = ?,' : '') . '
                published_at = ' . ($publish ? 'COALESCE(published_at, NOW())' : 'published_at') . ' WHERE id = ?');
            $st->execute([...$cols, $sourceUrl, ...($hasInternal ? [$internal] : []), $id]);
            if (array_key_exists('superseded_by', $data)) { // "replaced by": only the editor and API set it
                $pdo->prepare('UPDATE fixes SET superseded_by = ? WHERE id = ?')->execute([(int)$data['superseded_by'] ?: null, $id]);
            }
            $pdo->prepare('DELETE FROM messages WHERE fix_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM fix_tags WHERE fix_id = ?')->execute([$id]);
        }

        $st = $pdo->prepare('INSERT INTO messages (fix_id, position, role, content) VALUES (?, ?, ?, ?)');
        foreach (array_values($data['messages']) as $pos => $m) {
            $st->execute([$id, $pos, $m['role'], $m['content']]);
        }

        $findTag = $pdo->prepare('SELECT id FROM tags WHERE slug = ?');
        $addTag = $pdo->prepare('INSERT INTO tags (name, slug) VALUES (?, ?)');
        $link = $pdo->prepare('INSERT IGNORE INTO fix_tags (fix_id, tag_id) VALUES (?, ?)');
        foreach (parse_tags($data['tags']) as $tslug => $tname) {
            $findTag->execute([$tslug]);
            $tid = $findTag->fetchColumn();
            if (!$tid) {
                $addTag->execute([$tname, $tslug]);
                $tid = $pdo->lastInsertId();
            }
            $link->execute([$id, $tid]);
        }
        $pdo->exec('DELETE t FROM tags t LEFT JOIN fix_tags ft ON ft.tag_id = t.id WHERE ft.tag_id IS NULL');

        record_revision($id, $data, (string)$data['status'], $GLOBALS['revision_note'] ?? null);
        $pdo->commit();
        return $id;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/* ---------- API keys ---------- */

const API_KEY_PREFIX = 'tfi_';

function api_key_hash(string $key): string
{
    return hash('sha256', $key);
}

const API_KEYS_PER_USER = 20;

/**
 * Create a new named API key for a user (one per tool; other keys keep working).
 * Returns the plaintext key: show it once, it isn't stored. Null when the user has the maximum.
 */
function issue_api_key(int $userId, string $name = 'API key', string $via = 'account'): ?string
{
    if (count(api_keys_for($userId)) >= API_KEYS_PER_USER) {
        return null;
    }
    $name = char_cut(trim(preg_replace('/\s+/u', ' ', clean_text_line($name)) ?? ''), 100) ?: 'API key';
    $key = API_KEY_PREFIX . bin2hex(random_bytes(24));
    db()->prepare('INSERT INTO api_keys (user_id, name, key_hash, key_prefix, created_via) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, $name, api_key_hash($key), substr($key, 0, 12), $via === 'connect' ? 'connect' : 'account']);
    return $key;
}

/** Control characters and invalid UTF-8 removed (for short labels such as key names). */
function clean_text_line(string $s): string
{
    if (!preg_match('//u', $s)) {
        $s = (string)iconv('UTF-8', 'UTF-8//IGNORE', $s);
    }
    return preg_replace('/[\x00-\x1F\x7F]/', ' ', $s) ?? '';
}

/** Revoke one of a user's keys. Returns whether it existed. */
function revoke_api_key(int $userId, int $keyId): bool
{
    $st = db()->prepare('DELETE FROM api_keys WHERE id = ? AND user_id = ?');
    $st->execute([$keyId, $userId]);
    return $st->rowCount() > 0;
}

/** Revoke every key a user has. Returns how many. */
function revoke_all_api_keys(int $userId): int
{
    $st = db()->prepare('DELETE FROM api_keys WHERE user_id = ?');
    $st->execute([$userId]);
    return $st->rowCount();
}

/** A user's keys, newest first: id, name, prefix, created_via, created_at, last_used_at. */
function api_keys_for(int $userId): array
{
    $st = db()->prepare('SELECT id, name, key_prefix AS prefix, created_via, created_at, last_used_at FROM api_keys WHERE user_id = ? ORDER BY id DESC');
    $st->execute([$userId]);
    return $st->fetchAll();
}

function api_default_status(int $userId): string
{
    $st = db()->prepare('SELECT api_default_status FROM users WHERE id = ?');
    $st->execute([$userId]);
    return $st->fetchColumn() === 'published' ? 'published' : 'draft';
}

function set_api_default_status(int $userId, string $status): void
{
    db()->prepare('UPDATE users SET api_default_status = ? WHERE id = ?')
        ->execute([$status === 'published' ? 'published' : 'draft', $userId]);
}

function user_by_api_key(string $key): ?array
{
    if (!preg_match('/^' . API_KEY_PREFIX . '[0-9a-f]{48}$/', $key)) {
        return null;
    }
    $st = db()->prepare('SELECT u.id, u.username, u.display_name, u.is_admin, u.api_default_status, k.id AS key_id, k.name AS key_name, k.key_prefix
        FROM api_keys k JOIN users u ON u.id = k.user_id WHERE k.key_hash = ?');
    $st->execute([api_key_hash($key)]);
    $u = $st->fetch() ?: null;
    if ($u) {
        db()->prepare('UPDATE api_keys SET last_used_at = NOW() WHERE id = ?')->execute([$u['key_id']]);
    }
    return $u;
}

/** Flip a fix between draft and published without touching its content. */
function set_fix_status(int $id, string $status): void
{
    $publish = $status === 'published';
    db()->prepare('UPDATE fixes SET status = ?, published_at = ' . ($publish ? 'COALESCE(published_at, NOW())' : 'published_at') . ' WHERE id = ?')
        ->execute([$publish ? 'published' : 'draft', $id]);
}

function count_user_drafts(int $userId): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM fixes WHERE user_id = ? AND status = 'draft'");
    $st->execute([$userId]);
    return (int)$st->fetchColumn();
}

/* ---------- AI used ---------- */

/** "AI used" value for things people wrote themselves (scripts imported from a folder, etc.). */
const HUMAN_WRITTEN = 'Human-written';

/** Suggestions for the editor; anything else (e.g. "Claude Opus 4.5") is accepted as typed. */
const AI_SUGGESTIONS = [HUMAN_WRITTEN, 'Claude', 'ChatGPT', 'Gemini', 'Microsoft Copilot', 'GitHub Copilot', 'Grok', 'Perplexity', 'Meta AI', 'Mistral', 'DeepSeek', 'Llama', 'Qwen'];

/** Trim/collapse; canonical casing for well-known names ("chatgpt" -> "ChatGPT"); null when empty. */
function normalize_ai_used(?string $s): ?string
{
    $s = trim(preg_replace('/\s+/u', ' ', (string)$s) ?? '');
    if ($s === '') {
        return null;
    }
    if (preg_match('/^(human|humans|human[- ]?written|human[- ]?made|none|no ai|no|n\/a|by hand|hand[- ]?written|person|people)$/i', $s)) {
        return HUMAN_WRITTEN;
    }
    foreach (AI_SUGGESTIONS as $known) {
        if (strcasecmp($s, $known) === 0) {
            return $known;
        }
    }
    return $s;
}

function is_human_written(?string $aiUsed): bool
{
    return $aiUsed === HUMAN_WRITTEN;
}

/** Label for the AI's replies on a fix page. */
function ai_label(?string $aiUsed): string
{
    return ($aiUsed !== null && $aiUsed !== '') ? $aiUsed : 'AI';
}

/* ---------- test data ---------- */

/** Published fixes that are NOT test data (for the sitemap). */
function sitemap_fixes(): array
{
    return db()->query("SELECT f.id, f.slug, f.updated_at FROM fixes f LEFT JOIN users u ON u.id = f.user_id
        WHERE f.status = 'published' AND COALESCE(u.is_test_account, 0) = 0 ORDER BY f.published_at DESC LIMIT 50000")->fetchAll();
}

/** Tags with at least one published, non-test fix (for the sitemap). */
function sitemap_tags(): array
{
    return db()->query("SELECT DISTINCT t.slug FROM tags t JOIN fix_tags ft ON ft.tag_id = t.id
        JOIN fixes f ON f.id = ft.fix_id AND f.status = 'published' LEFT JOIN users u ON u.id = f.user_id
        WHERE COALESCE(u.is_test_account, 0) = 0 ORDER BY t.slug")->fetchAll(PDO::FETCH_COLUMN);
}

/** Number of published, non-test fixes on a tag (0 = tag page is test-only, so noindex it). */
function tag_real_count(int $tagId): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM fix_tags ft JOIN fixes f ON f.id = ft.fix_id AND f.status = 'published'
        LEFT JOIN users u ON u.id = f.user_id WHERE ft.tag_id = ? AND COALESCE(u.is_test_account, 0) = 0");
    $st->execute([$tagId]);
    return (int)$st->fetchColumn();
}
