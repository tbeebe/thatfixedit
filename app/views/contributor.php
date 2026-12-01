<?php /** @var array $person @var array $fixes @var int $total @var array $stats @var string $pager */ ?>
<h1><?= e($person['display_name']) ?></h1>
<p class="meta">Contributor since <?= e(fmt_date($person['created_at'])) ?></p>
<div class="stat-grid">
  <div class="stat"><span class="stat-n"><?= number_format((int)$stats['fixes_total']) ?></span><span class="stat-l">fixes shared</span></div>
  <div class="stat"><span class="stat-n"><?= number_format((int)$stats['helped']) ?></span><span class="stat-l">people helped<br><small>said a fix worked</small></span></div>
  <div class="stat"><span class="stat-n"><?= number_format((int)$stats['views']) ?></span><span class="stat-l">views</span></div>
</div>
<h2 class="section-title">Fixes</h2>
<?php if ($fixes): ?>
  <?php require __DIR__ . '/_fix_list.php'; ?>
  <?= $pager ?>
<?php else: ?>
  <p class="empty">No published fixes yet.</p>
<?php endif; ?>
