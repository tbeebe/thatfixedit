<?php /** @var array $tags @var bool $showAll @var string $sort @var int $tagTotal */
$qs = fn(bool $all, string $s) => '/tags' . (($p = http_build_query(array_filter(['all' => $all ? '1' : null, 'sort' => $s === 'name' ? 'name' : null]))) ? '?' . $p : '');
?>
<h1>All topics</h1>
<?php if ($tags): ?>
  <div class="tag-bar">
    <p class="result-count">
      <?php if ($showAll || $tagTotal <= count($tags)): ?>
        All <?= number_format($tagTotal) ?> topics
      <?php else: ?>
        Top <?= count($tags) ?> of <?= number_format($tagTotal) ?> topics
      <?php endif; ?>
    </p>
    <p class="per-page">Sort:
      <?php if ($sort === 'count'): ?><span class="current">most fixes</span><?php else: ?><a href="<?= e($qs($showAll, 'count')) ?>">most fixes</a><?php endif; ?>
      <?php if ($sort === 'name'): ?><span class="current">A–Z</span><?php else: ?><a href="<?= e($qs($showAll, 'name')) ?>">A–Z</a><?php endif; ?>
    </p>
  </div>
  <ul class="tag-index">
  <?php foreach ($tags as $t): ?>
    <li><a href="/tag/<?= e($t['slug']) ?>"><?= e($t['name']) ?></a> <span class="count"><?= (int)$t['n'] ?></span></li>
  <?php endforeach; ?>
  </ul>
  <?php if (!$showAll && $tagTotal > count($tags)): ?>
    <p class="show-all"><a class="btn btn-ghost" href="<?= e($qs(true, $sort)) ?>">Show all <?= number_format($tagTotal) ?> topics</a></p>
  <?php elseif ($showAll && $tagTotal > TAGS_TOP): ?>
    <p class="show-all"><a href="<?= e($qs(false, $sort)) ?>">Show only the top <?= TAGS_TOP ?></a></p>
  <?php endif; ?>
<?php else: ?>
  <p class="empty">No topics yet.</p>
<?php endif; ?>
