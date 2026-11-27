<?php /** @var array $fixes @var bool $all */ $u = current_user(); ?>
<div class="page-head">
  <h1><?= $all ? 'All fixes' : 'My fixes' ?></h1>
  <div>
    <?php if ($u['is_admin']): ?>
      <a href="<?= $all ? '/my' : '/my?all=1' ?>"><?= $all ? 'Show only mine' : 'Show everyone’s' ?></a>
    <?php endif; ?>
    <a class="btn" href="/submit">Share a fix</a>
  </div>
</div>
<?php if ($fixes): ?>
<div class="table-wrap">
<table class="admin-table">
  <thead><tr><th>Title</th><?php if ($all): ?><th>By</th><?php endif; ?><th>Status</th><th>Updated</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($fixes as $f): ?>
    <tr>
      <td><a href="<?= e(fix_url($f)) ?>"><?= e($f['title']) ?></a></td>
      <?php if ($all): ?><td><?= e($f['author'] ?? '—') ?></td><?php endif; ?>
      <td><span class="badge <?= $f['status'] === 'published' ? 'badge-ok' : '' ?>"><?= e(ucfirst($f['status'])) ?></span></td>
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
