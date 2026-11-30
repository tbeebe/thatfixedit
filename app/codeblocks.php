<?php
/*
 * Downloadable scripts and "review before running" warnings for code blocks on fix pages.
 *
 * A code block can be downloaded only if:
 *   - it's tagged with an allowlisted language (```bash, ```python …), which fixes the extension;
 *   - languages Windows runs on double-click (batch, VBScript, JavaScript, .reg) get ".txt" added;
 *   - it's valid UTF-8 text under 100 KB, with no control characters (every binary format has them),
 *     no hidden bidirectional/zero-width characters ("Trojan Source" tricks), and no long
 *     base64/hex runs that could smuggle a binary payload to be decoded and run.
 * Downloads are served by the site as text/plain attachments with a server-chosen filename,
 * straight from the stored text: nothing a user uploads is ever passed through as a file.
 *
 * Blocks are numbered by rendering the fix through md() in page order (summary, then the script
 * of a script entry, then each message), so the numbers always match what the page shows, nested blocks included.
 */

const CODE_DL_MAX_BYTES = 100_000;

/** language tag => [extension, runs on double-click in Windows (so ".txt" is appended)] */
const CODE_DL_LANGS = [
    'bash' => ['sh', false], 'sh' => ['sh', false], 'shell' => ['sh', false], 'ksh' => ['sh', false], 'zsh' => ['zsh', false],
    'python' => ['py', false], 'py' => ['py', false], 'python3' => ['py', false],
    'php' => ['php', false], 'ruby' => ['rb', false], 'rb' => ['rb', false], 'perl' => ['pl', false], 'pl' => ['pl', false],
    'powershell' => ['ps1', false], 'ps1' => ['ps1', false], 'pwsh' => ['ps1', false], 'ps' => ['ps1', false],
    'sql' => ['sql', false], 'mysql' => ['sql', false], 'postgresql' => ['sql', false], 'psql' => ['sql', false], 'tsql' => ['sql', false],
    'yaml' => ['yaml', false], 'yml' => ['yaml', false], 'json' => ['json', false], 'toml' => ['toml', false],
    'ini' => ['ini', false], 'conf' => ['conf', false], 'cfg' => ['conf', false], 'nginx' => ['conf', false],
    'apache' => ['conf', false], 'apacheconf' => ['conf', false], 'systemd' => ['service', false],
    'dockerfile' => ['Dockerfile', false], 'makefile' => ['mk', false], 'make' => ['mk', false],
    'go' => ['go', false], 'rust' => ['rs', false], 'rs' => ['rs', false], 'c' => ['c', false], 'cpp' => ['cpp', false],
    'c++' => ['cpp', false], 'java' => ['java', false], 'csharp' => ['cs', false], 'cs' => ['cs', false], 'c#' => ['cs', false],
    'typescript' => ['ts', false], 'ts' => ['ts', false], 'lua' => ['lua', false], 'awk' => ['awk', false], 'sed' => ['sed', false],
    'azurecli' => ['sh', false], 'azurecli-interactive' => ['sh', false],
    'azurepowershell' => ['ps1', false], 'azurepowershell-interactive' => ['ps1', false],
    'terraform' => ['tf', false], 'hcl' => ['tf', false], 'xml' => ['xml', false], 'csv' => ['csv', false],
    // Windows Script Host / cmd.exe / regedit run these on double-click: download as .txt
    'bat' => ['bat', true], 'batch' => ['bat', true], 'cmd' => ['cmd', true], 'dos' => ['bat', true],
    'vbs' => ['vbs', true], 'vbscript' => ['vbs', true], 'vb' => ['vbs', true],
    'javascript' => ['js', true], 'js' => ['js', true], 'node' => ['js', true], 'jsx' => ['jsx', true], 'mjs' => ['mjs', true],
    'reg' => ['reg', true], 'registry' => ['reg', true],
    // Not offered at all: html/svg (can run script when opened locally), console/output/text (not scripts).
];

/** Patterns that earn a "Review before running" note. Download is still allowed. */
const CODE_DANGER_PATTERNS = [
    'pipes a download straight into a shell' => '/\b(curl|wget|fetch)\b[^\n|]*\|\s*(sudo\s+(-\S+\s+)*)?(ba|z|k|da)?sh\b/i',
    'runs a downloaded script (PowerShell)'  => '/\b(iex|invoke-expression)\b[^\n]*\b(downloadstring|iwr|irm|invoke-webrequest|invoke-restmethod)\b|\b(iwr|irm|invoke-webrequest|invoke-restmethod)\b[^\n]*\|\s*(iex|invoke-expression)\b/i',
    'decodes and runs hidden code'           => '/base64\s+(-d|--decode|-D)\b[^\n]*\|\s*(sudo\s+)?(ba|z)?sh\b|\beval\s*\(\s*base64_decode\s*\(|-EncodedCommand\b|\bexec\s*\(\s*base64\b/i',
    'recursively deletes / or your home directory' => '/\brm\s+(-[a-zA-Z]*[rR][a-zA-Z]*\s+|--recursive\s+)+(-\S+\s+)*(--no-preserve-root\s+)?["\']?(\/|\/\*|~\/?|\$HOME\/?|\/\s*\*)["\']?(\s|;|$)/',
    'formats or overwrites a disk'           => '/\bmkfs(\.\w+)?\s|\bwipefs\b|\bdd\b[^\n]*\bof=\/dev\/(sd|hd|vd|xvd|nvme|mmcblk|disk)|>\s*\/dev\/(sd[a-z]|nvme\d|hd[a-z]|vd[a-z])\b|\b(Format-Volume|Clear-Disk)\b|\bformat\s+[a-z]:/i',
    'makes everything world-writable'        => '/\bchmod\s+(-[a-zA-Z]*R[a-zA-Z]*\s+)?0?777\s+(-R\s+)?\/(\s|$)|\bchmod\s+-R\s+0?777\s+\/(\s|$)/',
    'turns off SELinux'                      => '/\bsetenforce\s+0\b|^\s*SELINUX\s*=\s*disabled/mi',
    'turns off the firewall'                 => '/\bsystemctl\s+(stop|disable|mask)\s+(--now\s+)?(firewalld|ufw|iptables|nftables)\b|\bufw\s+disable\b|\biptables\s+-F\b|\bnft\s+flush\s+ruleset\b|Set-NetFirewallProfile[^\n]*-Enabled\s+False|netsh\s+advfirewall\s+set\s+\w+\s+state\s+off/i',
    'weakens Windows security'               => '/Set-ExecutionPolicy\s+(-ExecutionPolicy\s+)?(Unrestricted|Bypass)|Set-MpPreference[^\n]*-Disable\w+\s+\$?(true|1)\b|Add-MpPreference\s+-ExclusionPath/i',
    'is a fork bomb'                         => '/:\s*\(\s*\)\s*\{\s*:\s*\|\s*:\s*&\s*\}\s*;\s*:/',
    'deletes a whole database'               => '/\bDROP\s+(DATABASE|SCHEMA)\b/i',
];

/**
 * Can this block be downloaded? Returns ['ok' => true, 'ext' => 'sh'] or
 * ['ok' => false, 'reason' => '…' | null] (null = just not a script language: no note shown).
 */
function code_download_check(string $lang, string $code): array
{
    $info = CODE_DL_LANGS[strtolower($lang)] ?? null;
    if ($info === null || trim($code) === '') {
        return ['ok' => false, 'reason' => null];
    }
    if (strlen($code) > CODE_DL_MAX_BYTES) {
        return ['ok' => false, 'reason' => 'too large to download (over 100 KB)'];
    }
    if (!preg_match('//u', $code) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $code)) {
        return ['ok' => false, 'reason' => 'contains binary or control characters'];
    }
    if (preg_match('/[\x{202A}-\x{202E}\x{2066}-\x{2069}\x{200B}-\x{200F}\x{2060}\x{FEFF}]/u', $code)) {
        return ['ok' => false, 'reason' => 'contains hidden Unicode characters that can make code look different from what runs'];
    }
    if (code_has_payload($code)) {
        return ['ok' => false, 'reason' => 'contains a large block of encoded (base64/hex) data'];
    }
    return ['ok' => true, 'ext' => $info[1] ? $info[0] . '.txt' : $info[0]];
}

/** A long base64 or hex run (one line, or a wrapped base64 block) that could be a smuggled binary. */
function code_has_payload(string $code): bool
{
    if (preg_match('/[A-Za-z0-9+\/]{1024,}={0,2}/', $code)            // base64, one line
        || preg_match('/(?:[0-9a-fA-F]{2}){512,}/', $code)            // plain hex
        || preg_match('/(?:\\\\x[0-9a-fA-F]{2}){128,}/', $code)       // \x41\x42 escapes
        || preg_match('/(?:0x[0-9a-fA-F]{2}\s*,\s*){128,}/', $code)) { // 0x41, 0x42, … byte arrays
        return true;
    }
    // base64 wrapped at 60-76 columns (heredocs, PEM-like blobs): 14+ such lines in a row is ~1 KB.
    // Real certificates and keys are text too, but nobody needs to download one from here.
    $run = 0;
    foreach (explode("\n", $code) as $line) {
        $run = preg_match('/^\s*[A-Za-z0-9+\/]{60,}={0,2}\s*$/', $line) ? $run + 1 : 0;
        if ($run >= 14) {
            return true;
        }
    }
    return false;
}

/** Labels of risky things the code does (empty if none). */
function code_danger_scan(string $code): array
{
    $found = [];
    foreach (CODE_DANGER_PATTERNS as $label => $re) {
        if (preg_match($re, $code)) {
            $found[] = $label;
        }
    }
    return $found;
}

/**
 * "fix-123-2.sh": built only from numbers and the allowlisted extension. A script entry's own
 * block uses its original name instead, reduced to [A-Za-z0-9_-] plus the same allowlisted
 * extension ("rotate_logs.sh", "cleanup.bat.txt"), so the name can't smuggle in another type.
 */
function code_filename(int $fixId, int $n, string $ext, ?string $scriptName = null): string
{
    if ($scriptName !== null && $scriptName !== '') {
        $stem = pathinfo(str_replace('\\', '/', $scriptName), PATHINFO_FILENAME);
        $stem = substr(trim((string)preg_replace('/[^A-Za-z0-9_-]+/', '-', $stem), '-_'), 0, 60);
        if (in_array(strtolower($stem), ['dockerfile', 'makefile'], true) && in_array($ext, ['Dockerfile', 'mk'], true)) {
            return ucfirst(strtolower($stem));
        }
        if ($stem !== '') {
            return $ext === 'Dockerfile' ? "$stem.Dockerfile" : "$stem.$ext";
        }
    }
    return $ext === 'Dockerfile' ? "fix-$fixId-$n.Dockerfile" : "fix-$fixId-$n.$ext";
}

/* ---------- script entries ---------- */

/** File extension => language tag, for script entries without an explicit language. */
const SCRIPT_EXT_LANGS = [
    'sh' => 'bash', 'bash' => 'bash', 'zsh' => 'zsh', 'ksh' => 'ksh', 'py' => 'python', 'php' => 'php', 'rb' => 'ruby',
    'pl' => 'perl', 'pm' => 'perl', 'ps1' => 'powershell', 'psm1' => 'powershell', 'sql' => 'sql',
    'yml' => 'yaml', 'yaml' => 'yaml', 'json' => 'json', 'toml' => 'toml', 'ini' => 'ini', 'conf' => 'conf', 'cfg' => 'conf',
    'service' => 'systemd', 'timer' => 'systemd', 'socket' => 'systemd', 'mk' => 'makefile', 'go' => 'go', 'rs' => 'rust',
    'c' => 'c', 'h' => 'c', 'cpp' => 'cpp', 'cc' => 'cpp', 'hpp' => 'cpp', 'java' => 'java', 'cs' => 'csharp',
    'ts' => 'typescript', 'js' => 'javascript', 'mjs' => 'javascript', 'cjs' => 'javascript', 'lua' => 'lua',
    'awk' => 'awk', 'sed' => 'sed', 'tf' => 'terraform', 'xml' => 'xml', 'csv' => 'csv',
    'bat' => 'bat', 'cmd' => 'cmd', 'vbs' => 'vbs', 'reg' => 'reg',
];

/** Interpreter on a "#!" line => language tag. */
const SCRIPT_SHEBANG_LANGS = [
    'bash' => 'bash', 'sh' => 'bash', 'dash' => 'bash', 'zsh' => 'zsh', 'ksh' => 'ksh', 'python' => 'python',
    'perl' => 'perl', 'ruby' => 'ruby', 'php' => 'php', 'node' => 'javascript', 'pwsh' => 'powershell',
    'awk' => 'awk', 'gawk' => 'awk', 'sed' => 'sed', 'lua' => 'lua',
];

/**
 * Language tag for a script: the one given (if it's a plain tag), else from the filename,
 * else from the "#!" line. '' if unknown (shown as plain code, no Download button).
 */
function script_language(?string $given, ?string $filename, string $code): string
{
    $given = strtolower(trim((string)$given));
    if ($given !== '' && preg_match('/^[a-z0-9][a-z0-9#+._-]{0,29}$/', $given)) {
        return $given;
    }
    $base = basename(str_replace('\\', '/', (string)$filename));
    if (preg_match('/^(dockerfile|containerfile)(\..*)?$/i', $base)) {
        return 'dockerfile';
    }
    if (preg_match('/^(gnu)?makefile$/i', $base)) {
        return 'makefile';
    }
    $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
    if (isset(SCRIPT_EXT_LANGS[$ext])) {
        return SCRIPT_EXT_LANGS[$ext];
    }
    if (preg_match('~^#!\s*(?:\S*/)?([a-z]+)[0-9.]*(?:\s+(?:-\S+\s+)*([a-z]+)[0-9.]*)?~', $code, $m)) {
        $interp = $m[1] === 'env' ? ($m[2] ?? '') : $m[1];
        return SCRIPT_SHEBANG_LANGS[$interp] ?? '';
    }
    return '';
}

/** The script as a fenced Markdown block (fence longer than any backtick run inside it). */
function script_markdown(string $lang, string $code): string
{
    preg_match_all('/`+/', $code, $m);
    $longest = $m[0] ? max(array_map('strlen', $m[0])) : 0;
    $fence = str_repeat('`', max(3, $longest + 1));
    return $fence . $lang . "\n" . rtrim($code, "\n") . "\n" . $fence;
}

/** Block number of a script entry's script (it follows the summary's blocks); 0 for chats. */
function fix_script_block_no(array $fix): int
{
    if (($fix['kind'] ?? 'chat') !== 'script') {
        return 0;
    }
    $count = 0;
    $GLOBALS['md_code_hook'] = function () use (&$count): string {
        $count++;
        return '';
    };
    try {
        md($fix['summary']);
    } finally {
        $GLOBALS['md_code_hook'] = null;
    }
    return $count + 1;
}

/* ---------- hooking into md() ---------- */

/**
 * Renders the fix's summary and messages through md() exactly as the page does, and
 * returns every code block in order (summary, script or article, messages):
 * [['lang' => 'bash', 'code' => '…', 'name' => 'setup.sh' or '' (from ```bash setup.sh)], …] (1-based keys).
 */
function fix_code_blocks(array $fix, array $messages): array
{
    $blocks = [];
    $GLOBALS['md_code_hook'] = function (string $lang, string $code, string $name = '') use (&$blocks): string {
        $blocks[count($blocks) + 1] = ['lang' => $lang, 'code' => $code, 'name' => $name];
        return '';
    };
    try {
        md($fix['summary']);
        if (($fix['kind'] ?? 'chat') === 'script') {
            md(script_markdown((string)$fix['script_lang'], (string)$fix['script_code']));
        }
        if (($fix['kind'] ?? 'chat') === 'article') {
            md((string)$fix['article_body']);
        }
        foreach ($messages as $m) {
            md($m['content']);
        }
    } finally {
        $GLOBALS['md_code_hook'] = null;
    }
    return $blocks;
}

/** Called by the fix page before rendering: adds Download buttons and warnings to code blocks. */
function code_tools_begin(array $fix): void
{
    $fixId = (int)$fix['id'];
    $scriptN = fix_script_block_no($fix);
    $scriptName = $fix['script_name'] ?? null;
    $n = 0;
    $GLOBALS['md_code_hook'] = function (string $lang, string $code, string $name = '') use (&$n, $fixId, $scriptN, $scriptName): array {
        $n++;
        $tools = '';
        $before = '';
        $chk = code_download_check($lang, $code);
        if ($chk['ok']) {
            $file = code_filename($fixId, $n, $chk['ext'], $n === $scriptN ? $scriptName : ($name !== '' ? $name : null));
            $tools = '<a class="code-btn dl-btn" href="/fix/' . $fixId . '/code/' . $n . '/' . e($file) . '" download="' . e($file)
                . '" rel="nofollow" title="Download as ' . e($file) . ' (plain text)">Download</a>';
        } elseif ($chk['reason'] !== null) {
            $before .= '<p class="code-note">Download unavailable: this block ' . e($chk['reason']) . '.</p>';
        }
        if ($danger = code_danger_scan($code)) {
            $before = '<p class="code-warn" role="note"><strong>Review before running:</strong> this ' . e(implode('; it ', $danger)) . '.</p>' . $before;
        }
        return ['before' => $before, 'tools' => $tools];
    };
}

function code_tools_end(): void
{
    $GLOBALS['md_code_hook'] = null;
}
