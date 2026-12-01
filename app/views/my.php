<?php /** @var array $fixes @var bool $all @var array $stats */ $u = current_user(); ?>
<div class="page-head">
  <h1><?= $all ? 'All fixes' : 'My fixes' ?></h1>
  <div>
    <?php if ($u['is_admin']): ?>
      <a href="<?= $all ? '/my' : '/my?all=1' ?>"><?= $all ? 'Show only mine' : 'Show everyone’s' ?></a>
    <?php endif; ?>
    <a class="btn" href="/submit">Share a fix</a>
  </div>
</div>
<?php $drafts = count(array_filter($fixes, fn($f) => $f['status'] !== 'published'));
$returnTo = $all ? '/my?all=1' : '/my'; ?>
<?php if ($drafts): ?>
  <p class="drafts-note"><?= $drafts ?> draft<?= $drafts === 1 ? '' : 's' ?> waiting for review. Click a title to preview it, then publish from there or right here.</p>
<?php endif; ?>
<?php if ($fixes): ?>
<div class="table-wrap">
<table class="admin-table">
  <thead><tr><th>Title</th><?php if ($all): ?><th>By</th><?php endif; ?><th>Status</th><th title="Views in the last 30 days (all time)">Views</th><th title="People who said it worked for them">Worked</th><th>Updated</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($fixes as $f): ?>
    <tr>
      <td><a href="<?= e(fix_url($f)) ?>"><?= e($f['title']) ?></a></td>
      <?php if ($all): ?><td><?= e($f['author'] ?? '—') ?></td><?php endif; ?>
      <td class="status-cell">
        <?php if ($f['moderation'] === 'held'): ?>
          <span class="badge badge-held" title="Contains a word often used as a slur. An admin must approve it before it can be published.">Held for review</span>
        <?php else: ?>
        <span class="badge <?= $f['status'] === 'published' ? 'badge-ok' : '' ?>"><?= $f['status'] === 'published' ? 'Live' : 'Draft' ?></span>
        <?php endif; ?>
        <?php if ($f['moderation'] === 'held'): ?>
        <?php elseif ($f['status'] === 'published'): ?>
          <form method="post" action="/fix/<?= (int)$f['id'] ?>/status" class="inline js-confirm" data-confirm="Unpublish “<?= e($f['title']) ?>”? It will be hidden from the public until you publish it again.">
            <?= csrf_field() ?><input type="hidden" name="status" value="draft"><input type="hidden" name="return" value="<?= e($returnTo) ?>">
            <button class="linklike">Unpublish</button>
          </form>
        <?php else: ?>
          <form method="post" action="/fix/<?= (int)$f['id'] ?>/status" class="inline">
            <?= csrf_field() ?><input type="hidden" name="status" value="published"><input type="hidden" name="return" value="<?= e($returnTo) ?>">
            <button class="btn btn-small">Publish</button>
          </form>
        <?php endif; ?>
      </td>
      <?php $st = $stats[$f['id']] ?? ['views30' => 0, 'views' => 0, 'worked' => 0]; ?>
      <td class="num"><?= $f['status'] === 'published' ? number_format($st['views30']) . ' <span class="muted small">(' . number_format($st['views']) . ')</span>' : '—' ?></td>
      <td class="num"><?= $st['worked'] ? '✓ ' . $st['worked'] : '—' ?></td>
      <td><?= e(fmt_date($f['updated_at'])) ?></td>
      <td class="actions">
        <a href="/fix/<?= (int)$f['id'] ?>/edit">Edit</a>
        <form method="post" action="/fix/<?= (int)$f['id'] ?>/delete" class="inline js-confirm" data-confirm="Delete “<?= e($f['title']) ?>” permanently?">
          <?= csrf_field() ?><button class="linklike danger">Delete</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php else: ?>
  <p class="empty">You haven’t shared anything yet. <a href="/submit">Share your first fix.</a></p>
<?php endif; ?>
