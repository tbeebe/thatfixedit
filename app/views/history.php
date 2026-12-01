<?php /** @var array $fix @var array $revs */ $isAdmin = !empty(current_user()['is_admin']); ?>
<div class="page-head">
  <h1>History</h1>
  <a href="<?= e(fix_url($fix)) ?>">&larr; Back to the fix</a>
</div>
<p class="lead"><?= e($fix['title']) ?></p>
<p class="muted small">Every saved version is kept. Only the author and admins can see this page<?= $isAdmin ? '; admins can delete a version that holds something that shouldn\'t be kept, such as a password' : '' ?>.</p>
<?php if (!$revs): ?>
  <p class="empty">No versions recorded yet. History starts with the next edit.</p>
<?php else: ?>
<div class="table-wrap">
<table class="admin-table">
  <thead><tr><th>Version</th><th>Saved</th><th>By</th><th>Status</th><th>Note</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($revs as $i => $r): ?>
    <tr>
      <td><a href="/fix/<?= (int)$fix['id'] ?>/history/<?= (int)$r['rev'] ?>">Version <?= (int)$r['rev'] ?></a><?= $i === 0 ? ' <span class="badge badge-ok">current</span>' : '' ?></td>
      <td><?= e(fmt_date($r['created_at'])) ?> <span class="muted small"><?= e(date('H:i', strtotime($r['created_at']))) ?></span></td>
      <td><?= e($r['by_name'] ?? '—') ?><?= $r['via'] !== 'web' ? ' <span class="muted small">(' . e(in_array($r['via'], ['api', 'mcp'], true) ? strtoupper($r['via']) : $r['via']) . ')</span>' : '' ?></td>
      <td><?= $r['status'] === 'published' ? 'Live' : 'Draft' ?></td>
      <td class="muted"><?= e($r['note'] ?? '') ?></td>
      <td><?php if ($i > 0): ?><a href="/fix/<?= (int)$fix['id'] ?>/history/<?= (int)$revs[0]['rev'] ?>?compare=<?= (int)$r['rev'] ?>">Compare with current</a><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
