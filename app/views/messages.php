<?php /** @var array $msgs */ ?>
<h1>Messages</h1>
<p class="muted">Updates from the admins about your fixes: reviews, approvals and anything they need you to know.</p>
<?php if (!$msgs): ?>
  <p class="empty">No messages yet.</p>
<?php else: ?>
  <ul class="msg-list">
  <?php foreach ($msgs as $m): ?>
    <li class="msg msg-<?= e($m['kind']) ?><?= $m['read_at'] === null ? ' msg-unread' : '' ?>">
      <div class="msg-head">
        <span class="badge msg-kind"><?= e(MESSAGE_KINDS[$m['kind']] ?? 'Message') ?></span>
        <?php if ($m['read_at'] === null): ?><span class="badge badge-new">New</span><?php endif; ?>
        <strong class="msg-subject"><?= e($m['subject']) ?></strong>
      </div>
      <p class="meta">
        <span>From <?= $m['sender_id'] ? 'admin ' . e($m['sender_name'] ?? '') : e(config('site_name')) ?></span>
        <span><time datetime="<?= e(iso_date($m['created_at'])) ?>"><?= e(fmt_date($m['created_at'])) ?></time></span>
      </p>
      <div class="msg-body"><?= nl2br(e($m['body'])) ?></div>
      <?php if ($m['note']): ?><blockquote class="admin-note"><span>Note from the admin:</span> <?= nl2br(e($m['note'])) ?></blockquote><?php endif; ?>
      <div class="msg-actions">
        <?php if ($m['fix_id'] && $m['fix_slug']): ?>
          <?php if ($m['kind'] === 'comment'): ?>
          <a href="<?= e(fix_url(['id' => $m['fix_id'], 'slug' => $m['fix_slug']])) ?>#comments">See the comments</a>
          <?php else: ?>
          <a href="<?= e(fix_url(['id' => $m['fix_id'], 'slug' => $m['fix_slug']])) ?>">View the fix</a>
          <a href="/fix/<?= (int)$m['fix_id'] ?>/edit">Edit</a>
          <?php endif; ?>
        <?php elseif (!in_array($m['kind'], ['note', 'removed', 'comment'], true)): ?>
          <span class="muted">The fix has since been deleted.</span>
        <?php endif; ?>
        <form method="post" action="/messages" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="linklike">Delete</button></form>
      </div>
    </li>
  <?php endforeach; ?>
  </ul>
  <form method="post" action="/messages" class="js-confirm" data-confirm="Delete all your messages?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_all"><button class="linklike danger">Delete all messages</button></form>
<?php endif; ?>
