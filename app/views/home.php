<?php /** @var array $fixes @var array $tags @var string $pager @var int $page */ ?>
<?php if ($page === 1): ?>
<section class="hero">
  <h1>Real fixes for real technical problems.</h1>
  <p class="lead">Each answer here was worked out in a conversation with Claude or another AI assistant, and confirmed to work by the person who asked. Read the fix, or the whole troubleshooting conversation.</p>
  <form class="big-search" action="/search" method="get" role="search">
    <label class="sr-only" for="bq">Search fixes</label>
    <input id="bq" type="search" name="q" placeholder="e.g. change driver on AIX print queue" required>
    <button class="btn">Search</button>
  </form>
  <?php if ($tags): ?>
  <p class="tag-cloud">
    <?php foreach ($tags as $t): ?><a class="tag" href="/tag/<?= e($t['slug']) ?>"><?= e($t['name']) ?> <small><?= (int)$t['n'] ?></small></a><?php endforeach; ?>
  </p>
  <?php endif; ?>
</section>
<?php endif; ?>

<section>
  <h2 class="section-title"><?= $page === 1 ? 'Latest fixes' : 'Fixes — page ' . $page ?></h2>
  <?php if ($fixes): ?>
    <?php require __DIR__ . '/_fix_list.php'; ?>
    <?= $pager ?>
  <?php else: ?>
    <p class="empty">No fixes published yet. <?php if (current_user()): ?><a href="/submit">Share the first one.</a><?php endif; ?></p>
  <?php endif; ?>
</section>
