<?php /** @var string $q @var array $fixes @var int $total @var string $pager */ ?>
<h1>Search</h1>
<form class="big-search" action="/search" method="get" role="search">
  <label class="sr-only" for="sq">Search fixes</label>
  <input id="sq" type="search" name="q" value="<?= e($q) ?>" placeholder="Describe the problem…" autofocus>
  <button class="btn">Search</button>
</form>
<?php if ($q !== ''): ?>
  <p class="result-count"><?= $total ?> result<?= $total === 1 ? '' : 's' ?> for <strong><?= e($q) ?></strong></p>
  <?php if ($fixes): ?>
    <?php require __DIR__ . '/_fix_list.php'; ?>
    <?= $pager ?>
  <?php else: ?>
    <p class="empty">Nothing matched. Try fewer or different words, or <a href="/tags">browse by topic</a>.</p>
  <?php endif; ?>
<?php endif; ?>
