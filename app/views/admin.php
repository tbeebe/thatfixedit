<?php /** @var array $pages @var int $reviewCount */ $pendingUsers = pending_user_count(); ?>
<h1>Admin</h1>
<div class="admin-grid">
  <?php foreach ($pages as [$path, $label, $desc]): ?>
    <a class="admin-card" href="<?= e($path) ?>">
      <strong><?= e($label) ?><?= $path === '/admin/review' && $reviewCount ? ' <span class="nav-badge nav-badge-alert">' . (int)$reviewCount . '</span>' : '' ?><?= $path === '/admin/users' && $pendingUsers ? ' <span class="nav-badge nav-badge-alert" title="Accounts waiting for approval">' . $pendingUsers . '</span>' : '' ?></strong>
      <span class="muted"><?= e($desc) ?></span>
    </a>
  <?php endforeach; ?>
</div>
