<?php /** @var array $form @var array $errors @var array $warnings @var ?array $fix */
$action = $fix ? '/fix/' . (int)$fix['id'] . '/edit' : '/submit';
?>
<div class="page-head">
  <h1><?= $fix ? 'Edit fix' : 'Share a fix' ?></h1>
  <?php if ($fix): ?><a href="<?= e(fix_url($fix)) ?>">View page &rarr;</a><?php endif; ?>
</div>

<?php if ($errors): ?>
  <div class="alert"><strong>Please fix the following:</strong><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="form editor" id="fix-form">
  <?= csrf_field() ?>

  <?php if ($warnings): ?>
  <div class="alert alert-warn">
    <strong>This looks like it may contain private information:</strong>
    <ul><?php foreach ($warnings as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul>
    <p>Edit those out below (e.g. replace with <code>myhost</code>, <code>10.0.0.x</code>, <code>********</code>), or confirm they're safe to publish.</p>
    <div class="ack-row">
      <label class="check"><input type="checkbox" name="ack_sensitive" value="1" id="ack-sensitive"> I've reviewed these and it's OK to publish</label>
      <button type="submit" class="btn btn-small" id="ack-publish" hidden>Publish now</button>
    </div>
  </div>
  <?php endif; ?>

  <label>Title <small>— phrase it the way someone would search for it</small>
    <input name="title" value="<?= e($form['title']) ?>" maxlength="200" required
           placeholder="How do I change the driver used by an AIX 7.2 print queue?">
  </label>

  <label>The fix <small>— a short summary of what actually worked (Markdown supported)</small>
    <textarea name="summary" rows="7" required placeholder="Use chvirprt to change the attachment type, then restart the queue:&#10;&#10;```&#10;chvirprt -q myqueue -d myqueue_dev -a ...&#10;```"><?= e($form['summary']) ?></textarea>
  </label>

  <div class="form-row">
    <label>Tags <small>— comma separated, up to 10</small>
      <input name="tags" value="<?= e($form['tags']) ?>" placeholder="AIX, printing, AIX 7.2">
    </label>
    <label>AI used <small>— pick or type, e.g. “Claude Opus 4.5”</small>
      <input name="ai_used" value="<?= e($form['ai_used'] ?? '') ?>" maxlength="60" list="ai-suggestions" placeholder="Claude" autocomplete="off">
      <datalist id="ai-suggestions"><?php foreach (AI_SUGGESTIONS as $ai): ?><option value="<?= e($ai) ?>"><?php endforeach; ?></datalist>
    </label>
  </div>

  <fieldset class="turns">
    <legend>Conversation</legend>
    <p class="muted">One box per message, in order. Paste the AI's replies as-is: Markdown, code blocks, lists and tables are kept. Empty boxes are ignored.</p>
    <div id="turns">
      <?php foreach ($form['messages'] as $m): ?>
      <div class="turn-edit">
        <div class="turn-edit-bar">
          <select name="role[]" aria-label="Who said this">
            <option value="user" <?= $m['role'] === 'user' ? 'selected' : '' ?>>Question / me</option>
            <option value="assistant" <?= $m['role'] === 'assistant' ? 'selected' : '' ?>>AI reply</option>
          </select>
          <span class="turn-tools">
            <button type="button" class="linklike js-up" title="Move up">↑</button>
            <button type="button" class="linklike js-down" title="Move down">↓</button>
            <button type="button" class="linklike danger js-remove" title="Remove">Remove</button>
          </span>
        </div>
        <textarea name="content[]" rows="6"><?= e($m['content']) ?></textarea>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="turn-add">
      <button type="button" class="btn btn-ghost btn-small" id="add-user">+ My message</button>
      <button type="button" class="btn btn-ghost btn-small" id="add-claude">+ AI reply</button>
    </p>
  </fieldset>

  <div class="form-actions">
    <label class="check"><input type="radio" name="status" value="published" <?= $form['status'] === 'published' ? 'checked' : '' ?>> Publish</label>
    <label class="check"><input type="radio" name="status" value="draft" <?= $form['status'] === 'draft' ? 'checked' : '' ?>> Save as draft</label>
    <button class="btn">Save</button>
  </div>
</form>

<?php if ($fix): ?>
<form method="post" action="/fix/<?= (int)$fix['id'] ?>/delete" class="danger-zone js-confirm" data-confirm="Delete this fix permanently?">
  <?= csrf_field() ?><button class="linklike danger">Delete this fix</button>
</form>
<?php endif; ?>
