<?php /** @var array $tags */ ?>
<h1>All topics</h1>
<?php if ($tags): ?>
  <ul class="tag-index">
  <?php foreach ($tags as $t): ?>
    <li><a href="/tag/<?= e($t['slug']) ?>"><?= e($t['name']) ?></a> <span class="count"><?= (int)$t['n'] ?></span></li>
  <?php endforeach; ?>
  </ul>
<?php else: ?>
  <p class="empty">No topics yet.</p>
<?php endif; ?>
