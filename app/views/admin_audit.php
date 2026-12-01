<?php /** @var array $rows @var int $total @var array $f @var array $actions @var string $qs @var string $pager */ ?>
<div class="page-head">
  <h1>Audit log</h1>
  <a class="btn btn-small btn-ghost" href="/admin/audit?<?= e($qs . ($qs !== '' ? '&' : '') . 'format=csv') ?>">Export CSV</a>
</div>
<p class="muted">Who did what and when: logins, edits, publishing, deletions, moderation, user administration, API keys, connected tools and webhooks. Kept for <?= (int)config('audit_retention_days', 365) ?: 'all' ?> days.</p>
<form method="get" action="/admin/audit" class="form audit-filter">
  <input name="user" value="<?= e($f['user']) ?>" placeholder="Username" aria-label="Username">
  <select name="action" aria-label="Action">
    <option value="">Any action</option>
    <?php foreach (array_unique(array_merge(array_map(fn($a) => explode('.', $a)[0], $actions), $actions)) as $a): ?>
      <option value="<?= e($a) ?>" <?= $f['action'] === $a ? 'selected' : '' ?>><?= e(str_contains($a, '.') ? $a : "$a.* (all)") ?></option>
    <?php endforeach; ?>
  </select>
  <input name="fix" value="<?= e($f['fix']) ?>" placeholder="Fix ID" inputmode="numeric" aria-label="Fix ID" size="7">
  <select name="via" aria-label="Via"><option value="">Any source</option><?php foreach (['web' => 'Web', 'api' => 'API', 'mcp' => 'MCP (AI assistant)', 'cli' => 'CLI', 'system' => 'System'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['via'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <label class="small">From <input type="date" name="from" value="<?= e($f['from']) ?>"></label>
  <label class="small">To <input type="date" name="to" value="<?= e($f['to']) ?>"></label>
  <input name="q" value="<?= e($f['q']) ?>" placeholder="Text" aria-label="Text">
  <button class="btn btn-small">Filter</button>
  <?php if ($qs !== ''): ?><a href="/admin/audit">Clear</a><?php endif; ?>
</form>
<p class="result-count"><?= number_format($total) ?> entr<?= $total === 1 ? 'y' : 'ies' ?></p>
<div class="table-wrap">
<table class="admin-table audit-table">
  <thead><tr><th>Time</th><th>User</th><th>Action</th><th>What</th><th>Via</th><th>IP</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td class="nowrap"><?= e(date('Y-m-d H:i:s', strtotime($r['created_at']))) ?></td>
      <td><?= $r['username'] !== null ? '<a href="/admin/audit?user=' . e(rawurlencode($r['username'])) . '">' . e($r['username']) . '</a>' : '<span class="muted">—</span>' ?></td>
      <td><code><?= e($r['action']) ?></code></td>
      <td><?= e($r['summary']) ?>
        <?php if ($r['fix_id']): ?> <span class="small"><?= $r['fix_slug'] !== null ? '<a href="' . e(fix_url(['id' => $r['fix_id'], 'slug' => $r['fix_slug']])) . '">#' . (int)$r['fix_id'] . '</a>' : '#' . (int)$r['fix_id'] . ' (deleted)' ?> · <a href="/admin/audit?fix=<?= (int)$r['fix_id'] ?>">its log</a></span><?php endif; ?>
        <?php if ($r['details']): ?><details class="small"><summary>Details</summary><pre><?= e(json_encode(json_decode($r['details'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></pre></details><?php endif; ?></td>
      <td><?= e(in_array($r['via'], ['api', 'mcp'], true) ? strtoupper($r['via']) : ucfirst($r['via'])) ?></td>
      <td class="muted small"><?= e($r['ip'] ?? '') ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="empty">Nothing matches.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?= $pager ?>
