<?php
declare(strict_types=1);
/*
 * Imports a folder of scripts into That Fixed It, one entry per script, through the public API.
 * Standalone: copy this one file to any machine with PHP 8.1+ (openssl for https).
 *
 *   php import-scripts.php DIR --site=https://thatfixedit.info --dry-run
 *   TFI_API_KEY=tfi_... php import-scripts.php DIR --site=https://thatfixedit.info
 *
 * Options:
 *   --site=URL           site to import into (required unless --dry-run)
 *   --key=KEY            API key (better: the TFI_API_KEY environment variable, so it isn't in your shell history)
 *   --dry-run            show what would be imported or skipped; send nothing (no key needed)
 *   --ai=NAME            "AI used" for every entry (default: Human-written)
 *   --tags=a,b           extra tags for every entry
 *   --license=NAME       add "License: NAME" to every description (e.g. MIT)
 *   --source=NAME        name of this collection, part of each file's id (default: the folder's name).
 *                        Re-running with the same source updates changed scripts instead of duplicating them.
 *   --publish            ask to publish (your account's draft setting still applies; default: draft)
 *   --exclude=GLOB       skip matching paths (repeatable as a comma list, e.g. --exclude='old/*,*.test.sh')
 *   --limit=N            stop after N entries sent (for a trial run)
 *   --delay=SECONDS      pause between requests (default 0.25)
 *   --no-tool-tags       don't add tags for well-known tools a script uses (rsync, docker, ...)
 *   --report=FILE        also write the results as JSON
 *
 * Every entry goes through the site's normal checks (private-info scan, slur filter, download safety).
 * Files are skipped when they're binary, over 100 KB, empty, not a known script type, or marked
 * confidential/proprietary near the top.
 */

const MAX_BYTES = 100_000;
const SKIP_DIRS = ['.git', '.svn', '.hg', 'node_modules', 'vendor', '__pycache__', '.venv', 'venv', '.tox', '.idea', '.vscode', 'dist', 'build', 'target'];
const GENERIC_DIRS = ['scripts', 'script', 'bin', 'sbin', 'src', 'lib', 'misc', 'other', 'old', 'tmp', 'temp', 'tools', 'utils', 'util', 'files', 'stuff', 'archive', 'backup-old', 'new'];

/** extension => [language tag, comment style] */
const EXT_LANGS = [
    'sh' => ['bash', 'hash'], 'bash' => ['bash', 'hash'], 'zsh' => ['zsh', 'hash'], 'ksh' => ['ksh', 'hash'],
    'py' => ['python', 'py'], 'rb' => ['ruby', 'hash'], 'pl' => ['perl', 'hash'], 'pm' => ['perl', 'hash'],
    'php' => ['php', 'c'], 'ps1' => ['powershell', 'ps'], 'psm1' => ['powershell', 'ps'],
    'sql' => ['sql', 'sql'], 'lua' => ['lua', 'sql'],
    'yml' => ['yaml', 'hash'], 'yaml' => ['yaml', 'hash'], 'toml' => ['toml', 'hash'], 'ini' => ['ini', 'ini'],
    'conf' => ['conf', 'hash'], 'cfg' => ['conf', 'hash'], 'service' => ['systemd', 'hash'], 'timer' => ['systemd', 'hash'],
    'mk' => ['makefile', 'hash'], 'tf' => ['terraform', 'hash'], 'awk' => ['awk', 'hash'], 'sed' => ['sed', 'hash'],
    'go' => ['go', 'c'], 'rs' => ['rust', 'c'], 'c' => ['c', 'c'], 'h' => ['c', 'c'], 'cpp' => ['cpp', 'c'], 'cc' => ['cpp', 'c'],
    'java' => ['java', 'c'], 'cs' => ['csharp', 'c'], 'ts' => ['typescript', 'c'], 'js' => ['javascript', 'c'], 'mjs' => ['javascript', 'c'],
    'bat' => ['bat', 'bat'], 'cmd' => ['cmd', 'bat'], 'vbs' => ['vbs', 'vbs'], 'reg' => ['reg', 'ini'],
];
const SHEBANG_LANGS = ['bash' => 'sh', 'sh' => 'sh', 'dash' => 'sh', 'zsh' => 'zsh', 'ksh' => 'ksh', 'python' => 'py',
    'perl' => 'pl', 'ruby' => 'rb', 'php' => 'php', 'node' => 'js', 'pwsh' => 'ps1', 'awk' => 'awk', 'lua' => 'lua'];

/** Well-known tools worth a tag when a script calls them (at most 3 per script). */
const TOOL_TAGS = ['systemctl' => 'systemd', 'rsync' => 'rsync', 'docker' => 'docker', 'kubectl' => 'kubernetes', 'helm' => 'helm',
    'git' => 'git', 'ssh' => 'ssh', 'scp' => 'ssh', 'crontab' => 'cron', 'iptables' => 'iptables', 'nft' => 'nftables', 'ufw' => 'ufw',
    'nginx' => 'nginx', 'apachectl' => 'apache', 'a2enmod' => 'apache', 'mysql' => 'mysql', 'mysqldump' => 'mysql', 'mariadb' => 'mariadb',
    'psql' => 'postgresql', 'pg_dump' => 'postgresql', 'aws' => 'aws', 'az' => 'azure', 'gcloud' => 'gcp', 'terraform' => 'terraform',
    'ansible' => 'ansible', 'ansible-playbook' => 'ansible', 'ffmpeg' => 'ffmpeg', 'openssl' => 'openssl', 'certbot' => 'letsencrypt',
    'zfs' => 'zfs', 'lvcreate' => 'lvm', 'tar' => 'tar', 'journalctl' => 'systemd', 'apt' => 'apt', 'apt-get' => 'apt', 'dnf' => 'dnf', 'yum' => 'yum',
    'Get-ADUser' => 'active-directory', 'Get-WmiObject' => 'wmi', 'Get-CimInstance' => 'wmi', 'robocopy' => 'robocopy'];

/* ---------- output ---------- */

function out(string $s = ''): void { fwrite(STDOUT, $s . "\n"); }
function fail(string $s): never { fwrite(STDERR, "Error: $s\n"); exit(1); }

/* ---------- options ---------- */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$opts = [];
$dir = null;
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/s', $a, $m)) {
        $opts[$m[1]] = $m[2] ?? true;
    } elseif ($dir === null) {
        $dir = $a;
    } else {
        fail("Unexpected argument: $a (use --help)");
    }
}
if (isset($opts['help']) || $dir === null) {
    preg_match('~/\*(.*?)\*/~s', (string)file_get_contents(__FILE__), $m);
    out(trim(preg_replace('/^ \* ?/m', '', $m[1])));
    exit($dir === null && !isset($opts['help']) ? 1 : 0);
}
$root = realpath($dir);
if ($root === false || !is_dir($root)) {
    fail("Not a directory: $dir");
}
$dry = isset($opts['dry-run']);
$site = rtrim((string)($opts['site'] ?? ''), '/');
$key = (string)($opts['key'] ?? getenv('TFI_API_KEY') ?: '');
if (!$dry) {
    if (!preg_match('~^https?://[^/\s]+$~', $site)) {
        fail('Give the site to import into, e.g. --site=https://thatfixedit.info (or use --dry-run).');
    }
    if ($key === '') {
        fail('No API key: set TFI_API_KEY (or --key). Get one under Account on the site.');
    }
    if (str_starts_with($site, 'http://') && !preg_match('~^http://(localhost|127\.0\.0\.1)(:|$)~', $site)) {
        fail('Use https:// so your API key isn\'t sent in the clear.');
    }
}
$ai = (string)($opts['ai'] ?? 'Human-written');
$extraTags = array_values(array_filter(array_map('trim', explode(',', (string)($opts['tags'] ?? '')))));
$license = trim((string)($opts['license'] ?? ''));
$source = trim((string)($opts['source'] ?? basename($root)));
$excludes = array_values(array_filter(array_map('trim', explode(',', (string)($opts['exclude'] ?? '')))));
$limit = isset($opts['limit']) ? max(1, (int)$opts['limit']) : PHP_INT_MAX;
$delay = isset($opts['delay']) ? max(0.0, (float)$opts['delay']) : 0.25;
$toolTags = !isset($opts['no-tool-tags']);

/* ---------- reading a script ---------- */

/** [lang, comment style] for a file, or null if it isn't a script type we import. */
function detect_type(string $name, string $code): ?array
{
    if (preg_match('/^(dockerfile|containerfile)(\..*)?$/i', $name)) {
        return ['dockerfile', 'hash'];
    }
    if (preg_match('/^(gnu)?makefile$/i', $name)) {
        return ['makefile', 'hash'];
    }
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (isset(EXT_LANGS[$ext])) {
        return EXT_LANGS[$ext];
    }
    if ($ext === '' && preg_match('~^#!\s*(?:\S*/)?([a-z]+)[0-9.]*(?:\s+(?:-\S+\s+)*([a-z]+)[0-9.]*)?~', $code, $m)) {
        $interp = $m[1] === 'env' ? ($m[2] ?? '') : $m[1];
        return isset(SHEBANG_LANGS[$interp]) ? EXT_LANGS[SHEBANG_LANGS[$interp]] : null;
    }
    return null;
}

/** Why a file can't be imported, or null if it's fine. */
function skip_reason(string $code): ?string
{
    if (trim($code) === '') {
        return 'empty';
    }
    if (strlen($code) > MAX_BYTES) {
        return 'over 100 KB';
    }
    if (!preg_match('//u', $code) || preg_match('/[\x00-\x08\x0E-\x1F\x7F]/', $code)) {
        return 'binary or not UTF-8 text';
    }
    $head = implode("\n", array_slice(explode("\n", $code), 0, 40));
    if (preg_match('/\b(confidential|proprietary|internal use only|do not (distribute|share|publish))\b/i', $head)) {
        return 'marked confidential/proprietary';
    }
    return null;
}

/** The comment block at the top of a script, as plain lines (shebang, pragmas and blank edges removed). */
function header_comment(string $code, string $style): array
{
    $lines = explode("\n", str_replace("\r", '', $code));
    $i = 0;
    $n = count($lines);
    // things that come before the description
    while ($i < $n && (preg_match('/^#!|^<\?php\s*$|^\s*(@echo off|setlocal\b)|^\s*(set -[euxo]+|set -o \w+)\s*$|^\s*(declare\(strict_types|namespace |use strict|\'use strict\')|^\s*(Option Explicit)\s*$|^\s*$/i', $lines[$i]))) {
        $i++;
    }
    $out = [];
    if ($style === 'py' && $i < $n && preg_match('/^\s*[rRuU]?("""|\'\'\')(.*)$/', $lines[$i], $m)) {
        $q = $m[1];
        $rest = $m[2];
        if (($p = strpos($rest, $q)) !== false) {
            return [trim(substr($rest, 0, $p))];
        }
        $out[] = $rest;
        for ($i++; $i < $n; $i++) {
            if (($p = strpos($lines[$i], $q)) !== false) {
                $out[] = substr($lines[$i], 0, $p);
                break;
            }
            $out[] = $lines[$i];
        }
        return clean_comment($out);
    }
    if (in_array($style, ['c', 'ps'], true) && $i < $n && preg_match('~^\s*(/\*\*?|<#)(.*)$~', $lines[$i], $m)) {
        $close = $m[1] === '<#' ? '#>' : '*/';
        $rest = $m[2];
        if (($p = strpos($rest, $close)) !== false) {
            return clean_comment([substr($rest, 0, $p)]);
        }
        $out[] = $rest;
        for ($i++; $i < $n; $i++) {
            $l = $lines[$i];
            if (($p = strpos($l, $close)) !== false) {
                $out[] = preg_replace('~^\s*\*\s?~', '', substr($l, 0, $p));
                break;
            }
            $out[] = preg_replace('~^\s*\*\s?~', '', $l);
        }
        return clean_comment($out);
    }
    $marker = match ($style) {
        'hash', 'py', 'ps' => '#',
        'c' => '//',
        'sql' => '--',
        'ini' => '[;#]',
        'bat' => '(?:::|rem\b|@rem\b)',
        'vbs' => "(?:'|rem\b)",
        default => '#',
    };
    for (; $i < $n; $i++) {
        if (!preg_match('~^\s*' . $marker . '[ \t]?(.*)$~i', $lines[$i], $m)) {
            break;
        }
        $out[] = $m[1];
    }
    return clean_comment($out);
}

/** Drops pragmas/decorations and private bits (emails) from comment lines; trims blank edges. */
function clean_comment(array $lines): array
{
    $keep = [];
    foreach ($lines as $l) {
        $l = rtrim((string)$l);
        if (preg_match('/-\*-.*-\*-|^\s*(vim?:|shellcheck |pylint:|noqa|eslint|@ts-|type: ignore|SPDX-FileCopyrightText)/i', $l)) {
            continue;
        }
        if (preg_match('/^\s*[-=#*~_\/]{4,}\s*$/', $l)) { // ##### or ----- rules
            $l = '';
        }
        $l = preg_replace('/^\s*[#*]+\s?/', '', $l);    // leftover "# " from "##" lines
        $l = preg_replace('/\s*<?[\w.+-]+@[\w-]+(\.[\w-]+)+>?/', '', $l); // no email addresses
        $keep[] = $l;
    }
    while ($keep && trim($keep[0]) === '') {
        array_shift($keep);
    }
    while ($keep && trim(end($keep)) === '') {
        array_pop($keep);
    }
    return $keep;
}

/**
 * PowerShell comment-based help (.SYNOPSIS, .DESCRIPTION, .PARAMETER, .EXAMPLE) to plain lines:
 * section text is un-indented, examples stay indented (so they become code).
 */
function powershell_help(array $lines): array
{
    if (!preg_grep('/^\s*\.(SYNOPSIS|DESCRIPTION)\s*$/i', $lines)) {
        return $lines;
    }
    $out = [];
    $section = '';
    foreach ($lines as $l) {
        if (preg_match('/^\s*\.(SYNOPSIS|DESCRIPTION|NOTES|PARAMETER|EXAMPLE|INPUTS|OUTPUTS|LINK|COMPONENT|ROLE|FUNCTIONALITY)\b\s*(.*)$/i', $l, $m)) {
            $section = strtoupper($m[1]);
            if ($section === 'PARAMETER') {
                $out[] = '';
                $out[] = 'Parameter `-' . trim($m[2]) . '`:';
            } elseif ($section === 'EXAMPLE') {
                $out[] = '';
                $out[] = 'Example:';
            } elseif (in_array($section, ['NOTES', 'DESCRIPTION'], true) && $out) {
                $out[] = '';
            }
            continue;
        }
        if (in_array($section, ['INPUTS', 'OUTPUTS', 'LINK', 'COMPONENT', 'ROLE', 'FUNCTIONALITY'], true)) {
            continue;
        }
        $out[] = $section === 'EXAMPLE' ? '    ' . trim($l) : trim($l);
    }
    return $out;
}

/** "rotate_nginx-logs.sh" -> "Rotate nginx logs" */
function title_from_filename(string $name): string
{
    $stem = preg_replace('/\.[A-Za-z0-9]+$/', '', $name);
    $stem = preg_replace('/([a-z])([A-Z])/', '$1 $2', $stem);
    $t = trim(preg_replace('/[\s_.-]+/', ' ', $stem));
    return $t === '' ? $name : ucfirst($t);
}

/**
 * Title and description from the header comment. Returns [title, description, license].
 * Lines like "Author:", "Version:", "Date:" are dropped; "Usage:" sections are kept as code.
 */
function describe(array $header, string $name): array
{
    $license = null;
    $body = [];
    $header = powershell_help($header);
    foreach ($header as $l) {
        if (preg_match('/^\s*SPDX-License-Identifier:\s*(\S+)/i', $l, $m)) {
            $license = $m[1];
            continue;
        }
        if (preg_match('/^\s*(author|maintainer|created|modified|date|version|last (edited|modified|updated)|written by|copyright|\(c\))\b\s*[:=]?/i', $l)) {
            continue;
        }
        $body[] = $l;
    }
    // A first line like "rotate_logs.sh - Rotate the nginx logs" or "rotate_logs.sh: ..."
    $title = null;
    $stemRe = preg_quote(preg_replace('/\.[A-Za-z0-9]+$/', '', $name), '/');
    if ($body) {
        $first = trim($body[0]);
        $first = trim(preg_replace('/^(' . preg_quote($name, '/') . '|' . $stemRe . ')\s*([-:–—]+|\s)\s*/i', '', $first));
        $first = preg_replace('/^(synopsis|description|purpose|summary)\s*[:.]\s*/i', '', $first);
        if ($first !== '' && !preg_match('/^(usage|example|options?)\b/i', $first)) {
            $sentence = preg_split('/(?<=[.!?])\s+/', $first, 2)[0];
            $sentence = rtrim($sentence, '.');
            if (strlen($sentence) >= 8 && strlen($sentence) <= 150) {
                $title = ucfirst($sentence);
                array_shift($body);
                $after = trim(substr($first, strlen($sentence)), " .\t");
                if ($after !== '') {
                    array_unshift($body, $after);
                }
            }
        }
    }
    $title ??= title_from_filename($name);

    // Format: indented or "Usage:" blocks become code, the rest stays as text.
    $md = [];
    $inCode = false;
    foreach ($body as $l) {
        $isCode = preg_match('/^(\s{2,}|\t)\S/', $l) || preg_match('/^\s*(usage|example|examples)\s*:\s*\S/i', $l);
        if ($isCode && !$inCode) {
            $md[] = '```';
            $inCode = true;
        } elseif (!$isCode && $inCode && trim($l) !== '') {
            $md[] = '```';
            $inCode = false;
        }
        $md[] = $inCode ? $l : trim($l);
    }
    if ($inCode) {
        while ($md && trim(end($md)) === '') {
            array_pop($md);
        }
        $md[] = '```';
    }
    $desc = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $md)));
    return [substr($title, 0, 200), $desc, $license];
}

function tags_for_file(string $rel, string $lang, string $code, array $extra, bool $toolTags): array
{
    $tags = [$lang];
    foreach (array_slice(explode('/', $rel), 0, -1) as $d) {
        $d = strtolower(trim($d));
        if ($d !== '' && !in_array($d, GENERIC_DIRS, true) && preg_match('/^[a-z0-9][a-z0-9 ._+-]{0,40}$/', $d)) {
            $tags[] = $d;
        }
    }
    if ($toolTags) {
        $found = 0;
        foreach (TOOL_TAGS as $cmd => $tag) {
            // a command at the start of a line or after a pipe/;/&&/$( (not inside prose words)
            if ($found < 3 && !in_array($tag, $tags, true)
                && preg_match('/(^|[|;&(`]\s*|\bsudo\s+|^\s*)' . preg_quote($cmd, '/') . '(\s|$)/m', $code)) {
                $tags[] = $tag;
                $found++;
            }
        }
    }
    return array_slice(array_values(array_unique([...$tags, ...$extra])), 0, 10);
}

/* ---------- sending ---------- */

function api_post(string $site, string $key, array $body): array
{
    $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\nAuthorization: Bearer $key\r\nAccept: application/json\r\nUser-Agent: thatfixedit-import-scripts/1.0\r\n",
        'content' => $json,
        'timeout' => 60,
        'ignore_errors' => true,
        'follow_location' => 0,
    ]]);
    $resp = @file_get_contents($site . '/api/fixes', false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('~^HTTP/\S+\s+(\d{3})~', $h, $m)) {
            $status = (int)$m[1];
        }
    }
    if ($resp === false) {
        return [0, ['error' => 'Could not connect to ' . $site]];
    }
    return [$status, json_decode($resp, true) ?? ['error' => 'Unexpected response (HTTP ' . $status . '): ' . substr($resp, 0, 200)]];
}

/* ---------- main ---------- */

$it = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        fn(SplFileInfo $f) => !($f->isDir() && (in_array($f->getFilename(), SKIP_DIRS, true) || str_starts_with($f->getFilename(), '.')))
            && !$f->isLink()
    ),
);
$files = [];
foreach ($it as $f) {
    if ($f->isFile() && !str_starts_with($f->getFilename(), '.')) {
        $files[] = $f->getPathname();
    }
}
sort($files, SORT_STRING);

out(($dry ? 'Dry run: ' : '') . 'Importing ' . count($files) . " files from $root" . ($dry ? '' : " into $site") . " (source: $source)\n");
$counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'would import' => 0, 'skipped' => 0, 'error' => 0];
$report = [];
$sent = 0;
$noDesc = [];

foreach ($files as $path) {
    $rel = str_replace('\\', '/', substr($path, strlen($root) + 1));
    $name = basename($path);
    foreach ($excludes as $g) {
        if (fnmatch($g, $rel) || fnmatch($g, $name)) {
            continue 2;
        }
    }
    $code = (string)file_get_contents($path, false, null, 0, MAX_BYTES + 1);
    $type = detect_type($name, $code);
    if ($type === null) {
        $counts['skipped']++;
        $report[] = ['file' => $rel, 'result' => 'skipped', 'reason' => 'not a script type'];
        continue; // not listed one by one: folders are full of READMEs, images, etc.
    }
    if ($reason = skip_reason($code)) {
        $counts['skipped']++;
        $report[] = ['file' => $rel, 'result' => 'skipped', 'reason' => $reason];
        out("  skip      $rel  ($reason)");
        continue;
    }
    [$lang, $style] = $type;
    $header = header_comment($code, $style);
    [$title, $desc, $spdx] = describe($header, $name);
    if ($desc === '' && trim(implode('', $header)) !== '') {
        $desc = $title . '.'; // a one-line header comment: it's both the title and the description
    } elseif ($desc === '') {
        $noDesc[] = $rel;
        $desc = "_No description was included with this script._";
    }
    $lic = $license !== '' ? $license : $spdx;
    if ($lic) {
        $desc .= "\n\nLicense: " . $lic;
    }
    $tags = tags_for_file($rel, $lang, $code, $extraTags, $toolTags);
    $body = [
        'kind' => 'script',
        'title' => $title,
        'summary' => $desc,
        'tags' => $tags,
        'ai_used' => $ai,
        'script' => ['code' => $code, 'filename' => $name, 'language' => $lang],
        'source_ref' => substr($source . ':' . $rel, 0, 255),
    ];
    if (isset($opts['publish'])) {
        $body['status'] = 'published';
    }

    if ($dry) {
        $counts['would import']++;
        $report[] = ['file' => $rel, 'result' => 'would import', 'title' => $title, 'tags' => $tags, 'language' => $lang];
        out("  import    $rel");
        out("            \"$title\"  [" . implode(', ', $tags) . ']' . (in_array($rel, $noDesc, true) ? '  (no description)' : ''));
        continue;
    }
    if ($sent >= $limit) {
        out("\nStopped after $limit (--limit).");
        break;
    }
    if ($sent > 0 && $delay > 0) {
        usleep((int)($delay * 1_000_000));
    }
    $sent++;
    [$status, $resp] = api_post($site, $key, $body);
    if ($status === 429) { // rate limited: wait and try once more
        sleep(30);
        [$status, $resp] = api_post($site, $key, $body);
    }
    if ($status === 401) {
        fail('The API key was rejected (' . ($resp['error'] ?? 'HTTP 401') . ').');
    }
    if ($status >= 200 && $status < 300) {
        $action = $resp['action'] ?? 'created';
        $counts[$action] = ($counts[$action] ?? 0) + 1;
        $note = $resp['held_for_review'] ?? false ? 'held for review' : ($resp['status'] ?? '');
        out(sprintf('  %-9s %s  -> %s (%s)', $action, $rel, $resp['url'] ?? '?', $note));
        foreach ($resp['warnings'] ?? [] as $w) {
            out("            ! $w");
        }
        $report[] = ['file' => $rel, 'result' => $action, 'url' => $resp['url'] ?? null, 'status' => $resp['status'] ?? null, 'warnings' => $resp['warnings'] ?? []];
    } else {
        $counts['error']++;
        $msg = ($resp['error'] ?? 'HTTP ' . $status) . (isset($resp['errors']) ? ': ' . implode('; ', (array)$resp['errors']) : '');
        out("  ERROR     $rel  ($msg)");
        $report[] = ['file' => $rel, 'result' => 'error', 'error' => $msg];
    }
}

out('');
out(implode(', ', array_map(fn($k, $v) => "$v $k", array_keys(array_filter($counts)), array_filter($counts))) ?: 'Nothing to do.');
if ($noDesc) {
    out("\n" . count($noDesc) . ' script(s) had no header comment, so their description is a placeholder. Add one on the site (or in the file, then re-run):');
    foreach (array_slice($noDesc, 0, 20) as $r) {
        out("  $r");
    }
    if (count($noDesc) > 20) {
        out('  ...');
    }
}
if (!$dry && ($counts['created'] || $counts['updated'])) {
    out("\nReview drafts at $site/my before publishing.");
}
if (isset($opts['report'])) {
    file_put_contents((string)$opts['report'], json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    out('Report written to ' . $opts['report']);
}
exit($counts['error'] ? 2 : 0);
