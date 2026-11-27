<?php /** @var string $q @var array $fixes @var int $total @var int $allTotal @var int $per @var string $show @var int $page @var string $pager */ ?>
<h1>Search</h1>
<form class="big-search" action="/search" method="get" role="search">
  <label class="sr-only" for="sq">Search fixes</label>
  <input id="sq" type="search" name="q" value="<?= e($q) ?>" placeholder="Describe the problem…" autofocus>
  <?php if ($per !== SEARCH_PER_PAGE[0]): ?><input type="hidden" name="n" value="<?= $per ?>"><?php endif; ?>
  <?php if ($show !== ''): ?><input type="hidden" name="show" value="<?= e($show) ?>"><?php endif; ?>
  <button class="btn">Search</button>
</form>
<?php if ($q !== ''): ?>
  <?php $qs = '/search?q=' . rawurlencode($q) . ($per !== SEARCH_PER_PAGE[0] ? '&n=' . $per : ''); ?>
  <p class="search-filter">Show:
    <?php foreach (['' => 'Everything'] + array_map(fn($f) => $f[0], SEARCH_FILTERS) as $key => $label): ?>
      <?php if ($key === $show): ?><span class="current" aria-current="true"><?= e($label) ?></span>
      <?php else: ?><a href="<?= e($qs . ($key !== '' ? '&show=' . $key : '')) ?>" rel="nofollow"><?= e($label) ?></a><?php endif; ?>
    <?php endforeach; ?>
  </p>
  <div class="result-bar">
    <p class="result-count">
      <?php if ($total > 0): ?>
        <?php $from = ($page - 1) * $per + 1; $to = min($total, $page * $per); ?>
        <?php if ($from <= $total): ?><?= number_format($from) ?>–<?= number_format($to) ?> of <?php endif; ?>
        <?= number_format($total) ?> result<?= $total === 1 ? '' : 's' ?> for <strong><?= e($q) ?></strong>
        <?php if ($allTotal > 0 && $allTotal < $total): ?>
          <span class="result-note">· <?= number_format($allTotal) ?> contain all your words and are listed first</span>
        <?php endif; ?>
      <?php else: ?>
        0 results for <strong><?= e($q) ?></strong>
      <?php endif; ?>
    </p>
    <?php if ($total > SEARCH_PER_PAGE[0]): ?>
      <p class="per-page">Show
        <?php foreach (SEARCH_PER_PAGE as $n): ?>
          <?php if ($n === $per): ?>
            <span class="current" aria-current="true"><?= $n ?></span>
          <?php else: ?>
            <a href="/search?q=<?= e(rawurlencode($q)) ?><?= $n !== SEARCH_PER_PAGE[0] ? '&amp;n=' . $n : '' ?><?= $show !== '' ? '&amp;show=' . e($show) : '' ?>"><?= $n ?></a>
          <?php endif; ?>
        <?php endforeach; ?>
        per page</p>
    <?php endif; ?>
  </div>
  <?php if ($fixes): ?>
    <?php require __DIR__ . '/_fix_list.php'; ?>
    <?= $pager ?>
  <?php elseif ($total > 0): ?>
    <p class="empty">That page is past the end of the results. <a href="/search?q=<?= e(rawurlencode($q)) ?>">Back to the first page</a>.</p>
  <?php else: ?>
    <p class="empty">Nothing matched. Try fewer or different words, or <a href="/tags">browse by topic</a>.</p>
  <?php endif; ?>
<?php endif; ?>
