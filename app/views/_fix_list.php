<?php /** @var array $fixes */ ?>
<ol class="fix-list">
<?php foreach ($fixes as $f): ?>
  <li class="fix-item">
    <h2 class="fix-item-title"><a href="<?= e(fix_url($f)) ?>"><?= e($f['title']) ?></a>
      <?php if ($f['status'] !== 'published'): ?><span class="badge">Draft</span><?php endif; ?>
      <?php if (!empty($f['is_test'])): ?><span class="badge badge-test">Test data</span><?php endif; ?>
      <?php if (!empty($f['superseded_by'])): ?><span class="badge badge-replaced" title="A newer fix replaces this one">Replaced</span><?php endif; ?></h2>
    <p class="fix-item-summary"><?= e(truncate(plain_text($f['summary']), 220)) ?></p>
    <p class="meta">
      <?php foreach ($f['tags'] as $t): ?><a class="tag" href="/tag/<?= e($t['slug']) ?>"><?= e($t['name']) ?></a><?php endforeach; ?>
      <?php if (($f['kind'] ?? 'chat') === 'script'): ?><span class="badge badge-script">Script<?= !empty($f['script_lang']) ? ' · ' . e($f['script_lang']) : '' ?></span><?php elseif (($f['kind'] ?? 'chat') === 'article'): ?><span class="badge badge-article">Article</span><?php endif; ?>
      <?php if (show_info() && !empty($f['internal_name'])): ?><span class="internal-name">Internal: <?= e($f['internal_name']) ?></span><?php endif; ?>
      <?php if (!empty($f['ai_used'])): ?><span class="ai-used<?= is_human_written($f['ai_used']) ? ' human' : '' ?>"><?= e($f['ai_used']) ?></span><?php endif; ?>
      <?php if (!empty($f['worked_count'])): ?><span class="worked-badge" title="<?= (int)$f['worked_count'] ?> <?= $f['worked_count'] == 1 ? 'person says' : 'people say' ?> this worked">✓ <?= (int)$f['worked_count'] ?></span><?php endif; ?>
      <span><?= e(fmt_date($f['published_at'] ?? $f['updated_at'])) ?></span>
    </p>
  </li>
<?php endforeach; ?>
</ol>
