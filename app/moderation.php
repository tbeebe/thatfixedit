<?php
/*
 * Hate-speech filter. Local word lists only; no external service.
 *
 * Profanity is deliberately NOT filtered ("I can't f***ing figure this out" is fine).
 * Only identity slurs and hate slogans are matched:
 *   block  - unambiguous slurs: the submission is refused and the attempt is logged for admins
 *   review - slurs that also have innocent meanings ("chink in the armor", "tranny" for a
 *            transmission): the fix is saved but held as a draft until an admin approves it
 *   allow  - phrases that are never flagged (removed before matching)
 * Admins can add their own terms of any tier at /admin/review.
 *
 * Matching is whole-word and survives common evasion: upper/lower case, accents and
 * look-alike letters, leetspeak (n1gg3r), repeated letters, separators (n.i.g.g.e.r,
 * n i g g e r) and zero-width characters. Plural "s"/"es" is matched automatically.
 */

const MOD_BLOCK_TERMS = [
    // anti-Black
    'nigger', 'niggers', 'nigga', 'niggas', 'nigguh', 'niggah', 'niglet', 'jigaboo', 'jiggaboo', 'porch monkey',
    'pickaninny', 'sandnigger', 'sand nigger', 'darkie', 'darky', 'coonass',
    // antisemitic
    'kike', 'kyke', 'heeb', 'hymie', 'yid',
    // anti-Hispanic / Latino
    'wetback', 'beaner', 'beaners',
    // anti-Asian
    'zipperhead', 'slant eye', 'slanteye', 'ching chong',
    // anti-Arab / Muslim / South Asian
    'raghead', 'towelhead', 'sand monkey', 'camel jockey', 'muzzie', 'dothead',
    // anti-LGBTQ
    'faggot', 'faggots', 'fagot', 'faggit', 'shemale', 'trannie',
    // anti-Roma
    'gypo', 'pikey',
    // slogans
    'heil hitler', 'sieg heil', 'gas the jews', 'white power', 'race traitor', 'kill all jews',
    'kill all muslims', 'kill all blacks', 'kill all gays',
];

const MOD_REVIEW_TERMS = [
    'chink',      // "chink in the armor"
    'coon',       // raccoon slang, coonhound
    'spic',       // acronyms; "spic and span"
    'gook',       // gunk
    'jap',        // abbreviation
    'paki',
    'dago', 'wop', 'kraut', 'polack', 'gringo', 'cracker', 'honky', 'redskin',
    'fag', 'fags', // British slang for a cigarette
    'dyke',       // embankment, surname
    'tranny',     // car transmission
    'retard', 'retards', 'retarded', // ignition/engine timing, "flame retardant" is a different word
    'mongoloid',
    'spaz', 'spastic',
    'sambo', 'golliwog', 'kaffir', 'kafir',
    'gyppo', 'gypped',
];

const MOD_ALLOW_PHRASES = [
    'chink in the armor', 'chink in the armour', 'chink in his armor', 'chink in its armor',
    'spic and span', 'spick and span', 'kaffir lime', 'kaffir limes', 'coon hound', 'coonhound',
    'flame retardant', 'fire retardant', 'retard the timing', 'timing retard', 'ignition retard', 'spark retard',
    'cracker barrel', 'graham cracker', 'graham crackers', 'saltine cracker', 'password cracker', 'hash cracker',
    'jap file', 'paki stan', 'dyke road', 'fag end',
];

/** Admin-added terms from the database, grouped by tier. Cached per request. */
function mod_custom_terms(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = ['block' => [], 'review' => [], 'allow' => []];
        try {
            foreach (db()->query('SELECT term, tier FROM moderation_terms') as $r) {
                $cache[$r['tier']][] = $r['term'];
            }
        } catch (PDOException) {
            // table missing (migration not applied yet): built-in lists only
        }
    }
    return $cache;
}

/**
 * Text variants to match against. Matching each variant catches different evasions
 * while the plain variant keeps punctuation-adjacent words ("fag!") intact.
 */
function mod_variants(string $text): array
{
    // invisible characters used to split words
    $t = preg_replace('/[\x{00AD}\x{200B}-\x{200F}\x{2060}-\x{2064}\x{FEFF}\x{034F}]/u', '', $text) ?? $text;
    // Cyrillic / Greek look-alikes
    $t = strtr($t, [
        'а' => 'a', 'е' => 'e', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'х' => 'x', 'у' => 'y', 'і' => 'i', 'ј' => 'j',
        'к' => 'k', 'н' => 'h', 'т' => 't', 'г' => 'r', 'ԁ' => 'd', 'ɡ' => 'g',
        'А' => 'a', 'Е' => 'e', 'О' => 'o', 'Р' => 'p', 'С' => 'c', 'Х' => 'x', 'І' => 'i', 'К' => 'k', 'Н' => 'h',
        'Т' => 't', 'Ν' => 'n', 'Ι' => 'i', 'Κ' => 'k', 'Ε' => 'e', 'Ο' => 'o', 'Α' => 'a', 'ο' => 'o', 'ι' => 'i',
    ]);
    // accents: é -> e (full-width letters too)
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t);
    $plain = strtolower($ascii !== false ? $ascii : $t);

    // Leetspeak, but not inside hex-looking tokens (git hashes, addresses: "fa9" isn't "fag")
    $leet = preg_replace_callback('/[a-z0-9@$!|]+/', fn($m) => preg_match('/^[0-9a-f]*\d[0-9a-f]*$/', $m[0]) ? $m[0]
        : strtr($m[0], ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '9' => 'g',
            '@' => 'a', '$' => 's', '!' => 'i', '|' => 'i']), $plain) ?? $plain;
    // n.i.g.g.e.r, f-a-g, n_i_g -> joined (only between letters)
    $joined = preg_replace('/(?<=[a-z])[._\-*\'"`~^]+(?=[a-z])/', '', $leet) ?? $leet;
    // "n i g g e r": a run of 3+ single letters separated by spaces/punctuation
    $spaced = preg_replace_callback('/(?<![a-z])[a-z](?:[\s._\-*]+[a-z](?![a-z])){2,}/', fn($m) => preg_replace('/[^a-z]/', '', $m[0]), $joined) ?? $joined;

    return array_values(array_unique([$plain, $leet, $joined, $spaced]));
}

/** Regex that matches any of $terms as whole words, tolerating repeated letters, spaces and a plural. */
function mod_regex(array $terms): ?string
{
    $alts = [];
    foreach ($terms as $term) {
        $term = strtolower(trim($term));
        if ($term === '') {
            continue;
        }
        $words = preg_split('/\s+/', $term);
        $parts = [];
        foreach ($words as $w) {
            $p = '';
            foreach (str_split($w) as $ch) {
                $p .= ctype_alpha($ch) ? preg_quote($ch, '/') . '+' : preg_quote($ch, '/');
            }
            $parts[] = $p;
        }
        $alts[] = implode('[\s_\-]*', $parts);
    }
    if (!$alts) {
        return null;
    }
    usort($alts, fn($a, $b) => strlen($b) <=> strlen($a));
    return '/(?<![a-z])(?:' . implode('|', $alts) . ')(?:e?s|z)?(?![a-z])/';
}

/** "nigger" -> "n****r", "fag" -> "f*g": enough for the author to find it, without repeating it. */
function mod_mask(string $word): string
{
    $word = strtolower($word);
    $len = strlen($word);
    if ($len <= 2) {
        return str_repeat('*', $len);
    }
    return $word[0] . preg_replace('/[a-z]/', '*', substr($word, 1, -1)) . $word[$len - 1];
}

/**
 * Scans one piece of text. Returns ['block' => [term => excerpt], 'review' => [term => excerpt]],
 * where term is the matched text as normalized (lowercase) and excerpt is
 * ['before' => '…text ', 'hit' => 'Word', 'after' => ' text…'] so the match can be highlighted.
 */
function mod_scan_text(string $text): array
{
    static $re = null;
    if ($re === null) {
        $custom = mod_custom_terms();
        $re = [
            'block'  => mod_regex([...MOD_BLOCK_TERMS, ...$custom['block']]),
            'review' => mod_regex([...MOD_REVIEW_TERMS, ...$custom['review']]),
            'allow'  => mod_regex([...MOD_ALLOW_PHRASES, ...$custom['allow']]),
        ];
    }
    $out = ['block' => [], 'review' => []];
    // For plain-ASCII text the first variant has the same offsets as the original,
    // so excerpts can show the author's own text (case, punctuation) instead of the normalized form.
    $ascii = !preg_match('/[^\x00-\x7F]/', $text);
    foreach (mod_variants($text) as $vi => $v) {
        $src = ($vi === 0 && $ascii && strlen($v) === strlen($text)) ? $text : $v;
        if ($re['allow']) {
            $v = preg_replace_callback($re['allow'], fn($m) => str_repeat(' ', strlen($m[0])), $v) ?? $v;
        }
        foreach (['block', 'review'] as $tier) {
            if (!$re[$tier] || !preg_match_all($re[$tier], $v, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($m[0] as [$hit, $pos]) {
                $key = preg_replace('/\s+/', ' ', trim($hit));
                if (!isset($out[$tier][$key])) {
                    $out[$tier][$key] = mod_excerpt($src, $pos, strlen($hit));
                }
            }
        }
    }
    // A word that matched "block" in one variant isn't also a "review" item
    $out['review'] = array_diff_key($out['review'], $out['block']);
    return $out;
}

/** ~80 characters either side of a match, cut at word boundaries: ['before', 'hit', 'after']. */
function mod_excerpt(string $s, int $pos, int $len, int $ctx = 80): array
{
    $flat = fn(string $x) => preg_replace('/\s+/', ' ', $x) ?? $x;
    $start = max(0, $pos - $ctx);
    $before = substr($s, $start, $pos - $start);
    if ($start > 0) {
        $before = '…' . preg_replace('/^\S*\s/', '', $before, 1);
    }
    $end = $pos + $len;
    $after = substr($s, $end, $ctx);
    if ($end + $ctx < strlen($s)) {
        $after = preg_replace('/\s\S*$/', '', $after, 1) . '…';
    }
    return ['before' => ltrim($flat($before)), 'hit' => $flat(substr($s, $pos, $len)), 'after' => rtrim($flat($after))];
}

/**
 * Scans a fix (title, summary, tags, every message). Returns
 * ['block' => [...], 'review' => [...]] where each item is
 * ['term' => 'xxx', 'where' => 'Message 3 (AI reply)', 'excerpt' => ['before', 'hit', 'after']].
 */
function mod_scan_fix(array $data): array
{
    $fields = ['Title' => $data['title'] ?? '', 'The fix (summary)' => $data['summary'] ?? '', 'Tags' => $data['tags'] ?? ''];
    if (($data['internal_name'] ?? '') !== '') {
        $fields['Internal name'] = $data['internal_name'];
    }
    if (($data['kind'] ?? 'chat') === 'script') {
        $fields['Script'] = $data['script']['code'] ?? '';
    }
    if (($data['kind'] ?? 'chat') === 'article') {
        $fields['Article'] = $data['article'] ?? '';
    }
    foreach (array_values($data['messages'] ?? []) as $i => $m) {
        $fields['Message ' . ($i + 1) . ($m['role'] === 'assistant' ? ' (AI reply)' : ' (your message)')] = $m['content'];
    }
    $found = ['block' => [], 'review' => []];
    foreach ($fields as $where => $text) {
        if (trim((string)$text) === '') {
            continue;
        }
        foreach (mod_scan_text((string)$text) as $tier => $hits) {
            foreach ($hits as $term => $excerpt) {
                $found[$tier][] = ['term' => $term, 'where' => $where, 'excerpt' => $excerpt];
            }
        }
    }
    return $found;
}

/** Unique matched terms of a tier, e.g. ['chink', 'tranny']. */
function mod_terms(array $items): array
{
    return array_values(array_unique(array_column($items, 'term')));
}

/** One line per hit for the author: 'n****r in Title'. */
function mod_describe(array $items): array
{
    return array_map(fn($i) => '"' . mod_mask($i['term']) . '" in ' . $i['where'], $items);
}

/**
 * Review-tier hits an admin hasn't already approved for this fix.
 * After approval, editing the fix again doesn't re-hold it for the same words.
 */
function mod_unapproved(array $reviewItems, ?array $fix): array
{
    if (!$fix || $fix['moderation'] !== 'approved' || !$fix['moderation_terms']) {
        return $reviewItems;
    }
    $ok = array_map('trim', explode(',', $fix['moderation_terms']));
    return array_values(array_filter($reviewItems, fn($i) => !in_array($i['term'], $ok, true)));
}

/* ---------- review list ---------- */

/** Logs a refused submission. Repeats of the same refusal within a day bump a counter instead of adding rows. */
function mod_log_blocked(int $userId, ?int $fixId, array $data, array $items, string $source): void
{
    $terms = implode(', ', mod_terms($items));
    $pdo = db();
    $st = $pdo->prepare("SELECT id FROM moderation_flags WHERE kind = 'blocked' AND status = 'open' AND user_id = ?
        AND terms = ? AND title = ? AND last_seen_at > NOW() - INTERVAL 1 DAY LIMIT 1");
    $title = substr($data['title'] ?? '', 0, 200);
    $st->execute([$userId, $terms, $title]);
    if ($id = $st->fetchColumn()) {
        $pdo->prepare('UPDATE moderation_flags SET attempts = attempts + 1, last_seen_at = NOW() WHERE id = ?')->execute([$id]);
        return;
    }
    $pdo->prepare("INSERT INTO moderation_flags (kind, fix_id, user_id, source, title, terms, excerpts, requested_status)
        VALUES ('blocked', ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$fixId, $userId, $source, $title, $terms, mod_excerpts_json($items), $data['status'] ?? 'draft']);
}

/** Marks a fix as held and opens (or refreshes) its review item. */
function mod_hold(int $fixId, int $userId, array $data, array $items, string $source, string $requestedStatus): void
{
    $pdo = db();
    $terms = mod_terms($items);
    $pdo->prepare("UPDATE fixes SET status = 'draft', moderation = 'held', moderation_terms = ? WHERE id = ?")
        ->execute([implode(', ', $terms), $fixId]);
    $st = $pdo->prepare("SELECT id FROM moderation_flags WHERE kind = 'held' AND fix_id = ? AND status = 'open' LIMIT 1");
    $st->execute([$fixId]);
    $args = [substr($data['title'] ?? '', 0, 200), implode(', ', $terms), mod_excerpts_json($items), $requestedStatus];
    if ($id = $st->fetchColumn()) {
        $pdo->prepare('UPDATE moderation_flags SET title = ?, terms = ?, excerpts = ?, requested_status = ?,
            attempts = attempts + 1, last_seen_at = NOW() WHERE id = ?')->execute([...$args, $id]);
    } else {
        $pdo->prepare("INSERT INTO moderation_flags (kind, fix_id, user_id, source, title, terms, excerpts, requested_status)
            VALUES ('held', ?, ?, ?, ?, ?, ?, ?)")->execute([$fixId, $userId, $source, ...$args]);
        // Tell the author once per hold (website users also see a flash; API users only get this)
        msg_fix_held($userId, $fixId, $data['title'] ?? '', $terms, $requestedStatus);
    }
}

/** Most recent review item for a fix (to show the author an admin's decision and note). */
function mod_latest_flag(int $fixId): ?array
{
    $st = db()->prepare("SELECT * FROM moderation_flags WHERE fix_id = ? AND kind = 'held' ORDER BY id DESC LIMIT 1");
    $st->execute([$fixId]);
    return $st->fetch() ?: null;
}

/** The author edited a held fix and the flagged words are gone: release the hold. */
function mod_release_if_clean(int $fixId, ?array $fix): void
{
    if (!$fix || $fix['moderation'] !== 'held') {
        return;
    }
    db()->prepare("UPDATE fixes SET moderation = 'none', moderation_terms = NULL WHERE id = ?")->execute([$fixId]);
    db()->prepare("UPDATE moderation_flags SET status = 'resolved', resolved_at = NOW() WHERE fix_id = ? AND kind = 'held' AND status = 'open'")
        ->execute([$fixId]);
}

function mod_excerpts_json(array $items): string
{
    return json_encode(array_map(fn($i) => ['where' => $i['where']] + $i['excerpt'], array_slice($items, 0, 10)),
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

function mod_open_count(): int
{
    try {
        return (int)db()->query("SELECT COUNT(*) FROM moderation_flags WHERE status = 'open'")->fetchColumn() + open_report_fix_count();
    } catch (PDOException) {
        return 0;
    }
}

/**
 * Runs the filter for a save. Returns:
 *   ['action' => 'block', 'items' => [...]]   refuse (already logged)
 *   ['action' => 'hold',  'items' => [...]]   save as a held draft, then call mod_hold()
 *   ['action' => 'ok']                        save normally, then call mod_release_if_clean()
 */
function mod_check(array $data, int $userId, ?array $fix, string $source): array
{
    $found = mod_scan_fix($data);
    if ($found['block']) {
        mod_log_blocked($userId, $fix ? (int)$fix['id'] : null, $data, $found['block'], $source);
        return ['action' => 'block', 'items' => $found['block']];
    }
    if ($review = mod_unapproved($found['review'], $fix)) {
        return ['action' => 'hold', 'items' => $review];
    }
    return ['action' => 'ok'];
}
