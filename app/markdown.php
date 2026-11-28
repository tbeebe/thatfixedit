<?php
declare(strict_types=1);

/**
 * Small, safe Markdown renderer. All text is HTML-escaped; raw HTML in the
 * source is never passed through. Supports: fenced code, headings, lists
 * (nested), blockquotes, tables, hr, paragraphs, inline code, bold, italic,
 * links (http/https only) and bare URLs.
 *
 * $headingShift pushes headings down (an "# H1" inside a chat becomes <h3>)
 * so they never compete with the page title.
 */
function md(string $src, int $headingShift = 2): string
{
    $src = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $src);
    $lines = explode("\n", $src);
    $n = count($lines);
    $out = [];
    $i = 0;

    while ($i < $n) {
        $line = $lines[$i];

        // Fenced code block
        if (preg_match('/^\s*(`{3,}|~{3,})\s*([\w+#.-]*)(?:\s+(?:(?:title|file|filename)=)?["\']?(\w[\w.-]{0,99})["\']?)?/', $line, $m)) {
            $fence = $m[1];
            $lang = $m[2];
            $fileName = $m[3] ?? '';
            // ```load_test.sql : a filename where the language goes; the language comes from its extension
            if ($fileName === '' && preg_match('/^\w[\w-]*\.[A-Za-z0-9]+$/', $lang) && function_exists('script_language')
                && ($guess = script_language(null, $lang, '')) !== '') {
                [$fileName, $lang] = [$lang, $guess];
            }
            $code = [];
            $i++;
            while ($i < $n && !preg_match('/^\s*' . preg_quote($fence[0], '/') . '{' . strlen($fence) . ',}\s*$/', $lines[$i])) {
                $code[] = $lines[$i];
                $i++;
            }
            $i++; // closing fence
            $label = $lang !== '' || $fileName !== ''
                ? '<span class="code-lang">' . e($lang) . ($fileName !== '' ? '<span class="code-file">' . ($lang !== '' ? ' · ' : '') . e($fileName) . '</span>' : '') . '</span>'
                : '';
            // Optional hook (app/codeblocks.php): numbers blocks, adds a Download button / warnings
            $hook = $GLOBALS['md_code_hook'] ?? null;
            $extra = $hook ? $hook($lang, implode("\n", $code), $fileName) : null;
            $tools = is_array($extra) && $extra['tools'] !== '' ? '<div class="code-tools">' . $extra['tools'] . '</div>' : '';
            $out[] = (is_array($extra) ? $extra['before'] : '')
                . '<div class="code">' . $label . $tools . '<pre><code>' . e(implode("\n", $code)) . '</code></pre></div>';
            continue;
        }

        if (trim($line) === '') {
            $i++;
            continue;
        }

        // Heading
        if (preg_match('/^\s{0,3}(#{1,6})\s+(.*?)\s*#*\s*$/', $line, $m)) {
            $lvl = min(6, strlen($m[1]) + $headingShift);
            $out[] = "<h$lvl>" . md_inline($m[2]) . "</h$lvl>";
            $i++;
            continue;
        }

        // Horizontal rule
        if (preg_match('/^\s{0,3}([-*_])(\s*\1){2,}\s*$/', $line)) {
            $out[] = '<hr>';
            $i++;
            continue;
        }

        // Blockquote
        if (preg_match('/^\s{0,3}>/', $line)) {
            $q = [];
            while ($i < $n && preg_match('/^\s{0,3}>\s?(.*)$/', $lines[$i], $m)) {
                $q[] = $m[1];
                $i++;
            }
            $out[] = '<blockquote>' . md(implode("\n", $q), $headingShift) . '</blockquote>';
            continue;
        }

        // Table: header row followed by a |---|---| delimiter row
        if (strpos($line, '|') !== false && $i + 1 < $n && md_is_table_delim($lines[$i + 1])) {
            $head = md_table_cells($line);
            $i += 2;
            $rows = [];
            while ($i < $n && trim($lines[$i]) !== '' && strpos($lines[$i], '|') !== false) {
                $rows[] = md_table_cells($lines[$i]);
                $i++;
            }
            $h = '<div class="table-wrap"><table><thead><tr>';
            foreach ($head as $c) {
                $h .= '<th>' . md_inline($c) . '</th>';
            }
            $h .= '</tr></thead><tbody>';
            foreach ($rows as $r) {
                $h .= '<tr>';
                foreach (array_pad($r, count($head), '') as $c) {
                    $h .= '<td>' . md_inline($c) . '</td>';
                }
                $h .= '</tr>';
            }
            $out[] = $h . '</tbody></table></div>';
            continue;
        }

        // List
        if (preg_match('/^(\s*)([-*+]|\d{1,9}[.)])\s+/', $line, $m)) {
            $baseIndent = strlen($m[1]);
            $ordered = ctype_digit($m[2][0]);
            $start = $ordered ? (int)$m[2] : 1;
            $items = [];
            $cur = null;
            while ($i < $n) {
                $l = $lines[$i];
                if (preg_match('/^(\s*)([-*+]|\d{1,9}[.)])\s+(.*)$/', $l, $mm) && strlen($mm[1]) <= $baseIndent
                    && ctype_digit($mm[2][0]) === $ordered) {
                    if ($cur !== null) {
                        $items[] = $cur;
                    }
                    $cur = ['lines' => [$mm[3]], 'indent' => strlen($mm[1]) + strlen($mm[2]) + 1];
                    $i++;
                    continue;
                }
                if (trim($l) === '') {
                    // blank line: continue only if the next non-blank line is indented or another item
                    $j = $i + 1;
                    while ($j < $n && trim($lines[$j]) === '') {
                        $j++;
                    }
                    if ($j < $n && (preg_match('/^\s{' . ($baseIndent + 1) . ',}\S/', $lines[$j])
                        || (preg_match('/^(\s*)([-*+]|\d{1,9}[.)])\s+/', $lines[$j], $m2) && strlen($m2[1]) <= $baseIndent
                            && ctype_digit($m2[2][0]) === $ordered))) {
                        $cur['lines'][] = '';
                        $i++;
                        continue;
                    }
                    break;
                }
                if (preg_match('/^(\s*)\S/', $l, $mi) && strlen($mi[1]) > $baseIndent) {
                    $strip = min(strlen($mi[1]), $cur['indent']);
                    $cur['lines'][] = substr($l, $strip);
                    $i++;
                    continue;
                }
                // Lazy continuation of a plain paragraph line
                if (!md_is_block_start($l, $lines[$i + 1] ?? '') && end($cur['lines']) !== '') {
                    $cur['lines'][] = $l;
                    $i++;
                    continue;
                }
                break;
            }
            if ($cur !== null) {
                $items[] = $cur;
            }
            $tag = $ordered ? 'ol' : 'ul';
            $h = $ordered && $start !== 1 ? "<ol start=\"$start\">" : "<$tag>";
            foreach ($items as $it) {
                $body = rtrim(implode("\n", $it['lines']));
                $h .= strpos($body, "\n") === false
                    ? '<li>' . md_inline($body) . '</li>'
                    : '<li>' . md($body, $headingShift) . '</li>';
            }
            $out[] = $h . "</$tag>";
            continue;
        }

        // Paragraph
        $p = [];
        while ($i < $n && trim($lines[$i]) !== '' && ($p === [] || !md_is_block_start($lines[$i], $lines[$i + 1] ?? ''))) {
            $p[] = trim($lines[$i]);
            $i++;
        }
        $out[] = '<p>' . implode("<br>\n", array_map('md_inline', $p)) . '</p>';
    }

    return implode("\n", $out);
}

function md_is_block_start(string $line, string $next): bool
{
    return (bool)(preg_match('/^\s*(`{3,}|~{3,})/', $line)
        || preg_match('/^\s{0,3}#{1,6}\s/', $line)
        || preg_match('/^\s{0,3}>/', $line)
        || preg_match('/^\s*([-*+]|\d{1,9}[.)])\s+/', $line)
        || preg_match('/^\s{0,3}([-*_])(\s*\1){2,}\s*$/', $line)
        || (strpos($line, '|') !== false && md_is_table_delim($next)));
}

function md_is_table_delim(string $line): bool
{
    return strpos($line, '-') !== false
        && (bool)preg_match('/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)+\|?\s*$|^\s*\|\s*:?-+:?\s*\|\s*$/', $line);
}

function md_table_cells(string $line): array
{
    $line = trim($line);
    $line = preg_replace('/^\||\|$/', '', $line) ?? $line;
    // split on pipes not escaped with a backslash
    $cells = preg_split('/(?<!\\\\)\|/', $line) ?: [];
    return array_map(fn($c) => str_replace('\\|', '|', trim($c)), $cells);
}

function md_inline(string $t): string
{
    $t = str_replace(["\x01", "\x02"], '', $t);
    $ph = [];
    $hold = function (string $html) use (&$ph): string {
        $ph[] = $html;
        return "\x01" . (count($ph) - 1) . "\x02";
    };

    // 1. code spans (raw, escaped once)
    $t = preg_replace_callback('/(`+)(.+?)\1/s', fn($m) => $hold('<code>' . e(trim($m[2])) . '</code>'), $t) ?? $t;

    // 2. escape everything else
    $t = e($t);

    // 3. [text](http...) links
    $t = preg_replace_callback(
        '/\[([^\]\x01]+)\]\((https?:\/\/[^\s)]+)\)/',
        fn($m) => $hold('<a href="' . $m[2] . '" rel="nofollow ugc noopener">' . $m[1] . '</a>'),
        $t
    ) ?? $t;

    // 4. bare URLs
    $t = preg_replace_callback(
        '/\bhttps?:\/\/[^\s<\x01]+/',
        function ($m) use ($hold) {
            $u = $m[0];
            $trail = '';
            while ($u !== '' && strpbrk(substr($u, -1), '.,;:!?)\'') !== false) {
                $trail = substr($u, -1) . $trail;
                $u = substr($u, 0, -1);
            }
            // don't leave a dangling escaped entity at the end
            if (preg_match('/&[a-z]*$/i', $u, $em)) {
                $trail = $em[0] . $trail;
                $u = substr($u, 0, -strlen($em[0]));
            }
            return $hold('<a href="' . $u . '" rel="nofollow ugc noopener">' . $u . '</a>') . $trail;
        },
        $t
    ) ?? $t;

    // 5. emphasis (asterisks only; underscores are too common in file/variable names)
    $t = preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/s', '<strong>$1</strong>', $t) ?? $t;
    $t = preg_replace('/(?<![*\w])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![*\w])/s', '<em>$1</em>', $t) ?? $t;

    // 6. restore placeholders (links may contain code spans)
    for ($k = 0; $k < 3 && strpos($t, "\x01") !== false; $k++) {
        $t = preg_replace_callback('/\x01(\d+)\x02/', fn($m) => $ph[(int)$m[1]] ?? '', $t) ?? $t;
    }
    return $t;
}
