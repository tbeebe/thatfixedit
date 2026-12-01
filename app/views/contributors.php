<?php /** @var array $rows @var bool $all */ ?>
<div class="page-head">
  <h1>Top contributors</h1>
  <div class="search-filter"><?= $all ? '<a href="/contributors">Last 30 days</a> <span class="current">All time</span>' : '<span class="current">Last 30 days</span> <a href="/contributors?period=all">All time</a>' ?></div>
</div>
<p class="lead">The people whose fixes are helping others most. Ranked by how many people said a fix worked for them, then by how often their fixes were read.</p>
<?php if ($rows): ?>
<ol class="contributor-list">
  <?php foreach ($rows as $i => $c): ?>
    <li>
      <span class="rank"><?= $i + 1 ?></span>
      <a class="contributor-name" href="<?= e(contributor_url($c)) ?>"><?= e($c['display_name']) ?></a>
      <span class="contributor-stats">
        <span title="People who said a fix worked for them">✓ <strong><?= number_format((int)$c['helped']) ?></strong> helped</span>
        <span><strong><?= number_format((int)$c['views']) ?></strong> views</span>
        <span><strong><?= (int)($all ? $c['fixes_total'] : $c['fixes']) ?></strong> <?= $all ? 'fixes' : 'new' ?></span>
      </span>
    </li>
  <?php endforeach; ?>
</ol>
<?php else: ?>
  <p class="empty">Nothing to show for this period yet.</p>
<?php endif; ?>
