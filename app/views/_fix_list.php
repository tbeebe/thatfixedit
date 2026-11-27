<?php /** @var array $fixes */ ?>
<ol class="fix-list">
<?php foreach ($fixes as $f): ?>
  <li class="fix-item">
    <h2 class="fix-item-title"><a href="<?= e(fix_url($f)) ?>"><?= e($f['title']) ?></a>
      <?php if ($f['status'] !== 'published'): ?><span class="badge">Draft</span><?php endif; ?>
      <?php if (!empty($f['is_test'])): ?><span class="badge badge-test">Test data</span><?php endif; ?></h2>
    <p class="fix-item-summary"><?= e(truncate(plain_text($f['summary']), 220)) ?></p>
    <p class="meta">
      <?php foreach ($f['tags'] as $t): ?><a class="tag" href="/tag/<?= e($t['slug']) ?>"><?= e($t['name']) ?></a><?php endforeach; ?>
      <?php if (!empty($f['ai_used'])): ?><span class="ai-used"><?= e($f['ai_used']) ?></span><?php endif; ?>
      <span><?= e(fmt_date($f['published_at'] ?? $f['updated_at'])) ?></span>
    </p>
  </li>
<?php endforeach; ?>
</ol>
