<?php /** @var array $fix @var array $messages @var ?array $modFlag @var int $workedCount @var array $workedList @var ?array $myWorked */
$isScript = $fix['kind'] === 'script';
$isArticle = $fix['kind'] === 'article';
$human = is_human_written($fix['ai_used']); ?>
<article class="fix">
  <header class="fix-header">
    <?php if ($fix['moderation'] === 'held'): ?>
      <div class="draft-bar held-bar" role="status">
        <?php $masked = $fix['moderation_terms'] ? ' (' . implode(', ', array_map('mod_mask', array_map('trim', explode(',', $fix['moderation_terms'])))) . ')' : ''; ?>
        <?php if ($modFlag && $modFlag['status'] === 'rejected'): ?>
          <div><strong>Not approved.</strong> An admin reviewed this fix and didn't approve it because of a word that is often used as a slur<?= e($masked) ?>. Edit the fix to remove it; that lifts the hold and you can publish as normal.
            <?php if ($modFlag['admin_note']): ?><blockquote class="admin-note"><span>Note from the admin:</span> <?= nl2br(e($modFlag['admin_note'])) ?></blockquote><?php endif; ?></div>
        <?php else: ?>
          <div><strong>Held for review.</strong> This fix contains a word that is often used as a slur<?= e($masked) ?>. An admin needs to approve it before it can be published. If the word shouldn't be there, edit it out and the hold is lifted.</div>
        <?php endif; ?>
        <div class="draft-bar-actions">
          <a class="btn btn-small btn-ghost" href="/fix/<?= (int)$fix['id'] ?>/edit">Edit</a>
          <?php if (current_user()['is_admin'] ?? false): ?><a class="btn btn-small" href="/admin/review">Review</a><?php endif; ?>
        </div>
      </div>
    <?php elseif ($fix['status'] !== 'published'): ?>
      <div class="draft-bar" role="status">
        <div><strong>Draft preview.</strong> This is how the page will look. Only you and admins can see it until it's published.</div>
        <div class="draft-bar-actions">
          <a class="btn btn-small btn-ghost" href="/fix/<?= (int)$fix['id'] ?>/edit">Edit</a>
          <a class="btn btn-small btn-ghost" href="/fix/<?= (int)$fix['id'] ?>/history">History</a>
          <form method="post" action="/fix/<?= (int)$fix['id'] ?>/status" class="inline">
            <?= csrf_field() ?><input type="hidden" name="status" value="published"><input type="hidden" name="return" value="fix">
            <button class="btn btn-small">Publish now</button>
          </form>
        </div>
      </div>
    <?php endif; ?>
    <?php if ($fix['is_test']): ?><p class="test-banner">Test data. This page is sample content for testing the site and is hidden from search engines.</p><?php endif; ?>
    <h1><?= e($fix['title']) ?></h1>
    <p class="meta">
      <?php foreach ($fix['tags'] as $t): ?><a class="tag" href="/tag/<?= e($t['slug']) ?>"><?= e($t['name']) ?></a><?php endforeach; ?>
      <?php if ($isScript): ?><span class="badge badge-script">Script</span><?php elseif ($isArticle): ?><span class="badge badge-article">Article</span><?php endif; ?>
      <?php if ($human): ?><span class="ai-used human">Written by a person</span>
      <?php elseif (!empty($fix['ai_used'])): ?><span class="ai-used"><?= $isScript || $isArticle ? 'Written with' : 'Solved with' ?> <?= e($fix['ai_used']) ?></span><?php endif; ?>
      <?php if (show_info() && !empty($fix['internal_name'])): ?><span class="internal-name">Internal: <?= e($fix['internal_name']) ?></span><?php endif; ?>
      <span>Shared by <?php if ($fix['user_id'] && $fix['author']): ?><a href="<?= e(contributor_url(['id' => $fix['user_id'], 'display_name' => $fix['author']])) ?>"><?= e($fix['author']) ?></a><?php else: ?>Former contributor<?php endif; ?></span>
      <?php if ($fix['published_at']): ?><span><time datetime="<?= e(iso_date($fix['published_at'])) ?>"><?= e(fmt_date($fix['published_at'])) ?></time></span><?php endif; ?>
      <?php if ($fix['published_at'] && strtotime($fix['updated_at']) - strtotime($fix['published_at']) > 86400): ?>
        <span>Updated <time datetime="<?= e(iso_date($fix['updated_at'])) ?>"><?= e(fmt_date($fix['updated_at'])) ?></time></span>
      <?php endif; ?>
    </p>
    <?php if (can_edit($fix) && $fix['status'] === 'published'): ?>
      <div class="owner-actions">
        <a class="btn btn-small btn-ghost" href="/fix/<?= (int)$fix['id'] ?>/edit">Edit</a>
        <a class="btn btn-small btn-ghost" href="/fix/<?= (int)$fix['id'] ?>/history">History</a>
        <form method="post" action="/fix/<?= (int)$fix['id'] ?>/status" class="inline js-confirm" data-confirm="Unpublish this fix? It will be hidden from the public until you publish it again.">
          <?= csrf_field() ?><input type="hidden" name="status" value="draft"><input type="hidden" name="return" value="fix">
          <button class="btn btn-small btn-ghost">Unpublish</button>
        </form>
      </div>
    <?php endif; ?>
  </header>

  <section class="the-fix" aria-labelledby="the-fix-h">
    <h2 id="the-fix-h"><span aria-hidden="true">✓</span> <?= $isScript ? 'What it does' : ($isArticle ? 'In short' : 'The fix') ?></h2>
    <?php code_tools_begin($fix); ?>
    <div class="prose"><?= md($fix['summary']) ?></div>
  </section>

  <?php $me = current_user(); $isAuthor = $me && (int)$me['id'] === (int)$fix['user_id']; ?>
  <?php if ($fix['status'] === 'published' && ($workedCount || $me)): ?>
  <section class="worked" id="worked" aria-label="Confirmations">
    <p class="worked-count"><span aria-hidden="true">✓</span>
      <?= $workedCount ? '<strong>' . $workedCount . '</strong> ' . ($workedCount === 1 ? 'person says' : 'people say') . ' this worked for them' : 'Nobody has confirmed this yet' ?></p>
    <?php if ($me && !$isAuthor): ?>
      <?php if ($myWorked): ?>
        <form method="post" action="/fix/<?= (int)$fix['id'] ?>/worked" class="inline">
          <?= csrf_field() ?><input type="hidden" name="action" value="remove">
          <span class="muted small">You confirmed this<?= $myWorked['note'] ? ' (' . e($myWorked['note']) . ')' : '' ?>.</span>
          <button class="linklike small">Undo</button>
        </form>
      <?php else: ?>
        <form method="post" action="/fix/<?= (int)$fix['id'] ?>/worked" class="inline-form worked-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="add">
          <input name="note" maxlength="200" placeholder="Optional: where you tried it, e.g. RHEL 9.4, Exchange 2019 CU14" aria-label="Where you tried it (optional)">
          <button class="btn btn-small">✓ This worked for me</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($workedList): ?>
      <ul class="worked-list">
        <?php foreach ($workedList as $w): ?>
          <li><?= e($w['display_name']) ?><?= $w['note'] ? ': <span class="worked-note">' . e($w['note']) . '</span>' : '' ?> <span class="muted small"><?= e(fmt_date($w['created_at'])) ?></span></li>
        <?php endforeach; ?>
        <?php if ($workedCount > count($workedList)): ?><li class="muted small">and <?= $workedCount - count($workedList) ?> more</li><?php endif; ?>
      </ul>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($isScript): ?>
  <section class="script" aria-labelledby="script-h">
    <h2 id="script-h">The script<?php if ($fix['script_name']): ?> <code class="script-name"><?= e($fix['script_name']) ?></code><?php endif; ?></h2>
    <div class="prose"><?= md(script_markdown((string)$fix['script_lang'], (string)$fix['script_code'])) ?></div>
  </section>
  <?php endif; ?>

  <?php if ($isArticle): ?>
  <section class="article-body" aria-label="Article">
    <div class="prose"><?= md((string)$fix['article_body']) ?></div>
  </section>
  <?php endif; ?>

  <?php if ($messages || (!$isScript && !$isArticle)): ?>
  <section class="conversation" aria-labelledby="conv-h">
    <h2 id="conv-h">The full conversation</h2>
    <p class="conv-note">The original back-and-forth<?= $human ? '' : ' with ' . e(empty($fix['ai_used']) ? 'an AI assistant' : $fix['ai_used']) ?> that led to <?= $isScript ? 'the script' : 'the fix' ?> above.</p>
    <?php foreach ($messages as $i => $m): ?>
      <div class="turn turn-<?= $m['role'] === 'assistant' ? 'claude' : 'user' ?>" id="turn-<?= $i + 1 ?>">
        <div class="turn-who"><?= $m['role'] === 'assistant' ? ($human ? 'Answer' : e(ai_label($fix['ai_used']))) : 'Question' ?></div>
        <div class="turn-body prose"><?= md($m['content']) ?></div>
      </div>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>
  <?php code_tools_end(); ?>
  <?php if ($lic = content_license()): ?>
    <p class="license-note">Shared by <?= e($fix['author'] ?? 'a former contributor') ?> under
      <?= $lic['url'] !== '' ? '<a href="' . e($lic['url']) . '" rel="license">' . e($lic['name']) . '</a>' : e($lic['name']) ?>:
      you may reuse it with credit to the author and a link to this page.</p>
  <?php endif; ?>
  <?php if ($fix['status'] === 'published' && !can_edit($fix)): ?>
    <p class="report-link">Something wrong with this fix? <a href="/fix/<?= (int)$fix['id'] ?>/report" rel="nofollow">Report it</a></p>
  <?php endif; ?>
</article>
