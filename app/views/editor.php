<?php /** @var array $form @var array $errors @var array $warnings @var ?array $fix @var ?array $aiPanel @var array $import */
$action = $fix ? '/fix/' . (int)$fix['id'] . '/edit' : '/submit';
?>
<div class="page-head">
  <h1><?= $fix ? 'Edit fix' : 'Share a fix' ?></h1>
  <?php if ($fix): ?><a href="<?= e(fix_url($fix)) ?>">View page &rarr;</a><?php endif; ?>
</div>

<?php if ($errors): ?>
  <div class="alert"><strong>Please fix the following:</strong><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if (!empty($import['import_done'])): $done = $import['import_done']; ?>
  <div class="alert alert-info">
    <strong>Converted<?= $done['source'] !== '' ? ' from ' . e($done['source']) : '' ?> by Claude<?= !empty($done['article']) ? ' as an article' : '' ?>.</strong>
    <?php if (!empty($done['article'])): ?>Check that the article below matches your original (nothing left out or reworded) and that the "In short" summary is right.
    <?php elseif (show_info()): ?>Check everything before saving. Names, contact details and customer names were kept (this is an internal copy); passwords and other secrets were removed.
    <?php else: ?>Check everything before saving, especially that names, addresses and other private details were removed.<?php endif; ?> It's set to save as a draft.
    <?php if (!$done['resolved']): ?><br><strong>The document doesn't show a confirmed fix.</strong> Only share it if you know what solved it.<?php endif; ?>
    <?php if ($done['note'] !== ''): ?><br>Claude's note: <?= e($done['note']) ?><?php endif; ?>
  </div>
  <?php $chk = $done['check'] ?? []; ?>
  <?php if (!empty($chk['links']) || !empty($chk['code'])): ?>
  <div class="alert alert-warn">
    <strong>Check these carefully: they're in the draft but not in your document.</strong>
    They may be harmless rewording, but text hidden in an email can try to get links or commands added. Remove anything you don't recognise.
    <ul>
      <?php foreach ($chk['links'] ?? [] as $l): ?><li>Link: <code><?= e($l) ?></code></li><?php endforeach; ?>
      <?php foreach ($chk['code'] ?? [] as $c): ?><li>Code: <code><?= e($c) ?></code></li><?php endforeach; ?>
    </ul>
  </div>
  <?php elseif (!empty($chk['pdf'])): ?>
  <div class="alert alert-warn">Links and commands in a PDF can't be checked automatically: compare them with the original before saving.</div>
  <?php endif; ?>
<?php endif; ?>

<?php if ($aiPanel): ?>
<details class="card ai-import"<?= !empty($import['import_error']) ? ' open' : '' ?>>
  <summary>Import from an email or document <small class="muted">(converted by Claude)</small></summary>
  <?php if (!empty($import['import_error'])): ?><div class="alert"><?= e($import['import_error']) ?></div><?php endif; ?>
  <p class="muted">Upload or paste an email thread, support ticket, chat transcript, notes or an article you wrote, and Claude will turn it
    into a draft below: title, summary, tags, and the conversation (<?= show_info() ? 'keeping names, contact details and customer names, since this is an internal copy' : 'with names, addresses and other personal details replaced' ?>) or the article. Nothing is saved until you
    review it and click Save. The document is sent to Anthropic to be converted.</p>
  <form method="post" action="/submit/import" enctype="multipart/form-data" class="form" id="ai-import-form">
    <?= csrf_field() ?>
    <label>File <small>— .eml, .pdf, .docx, .txt, .md or .html, up to <?= e($aiPanel['max_mb']) ?> MB. Outlook: save the email as .eml or print it to PDF.</small>
      <input type="file" name="doc" accept=".eml,.pdf,.docx,.txt,.text,.md,.log,.html,.htm">
    </label>
    <label>…or paste the text
      <textarea name="pasted" rows="5" placeholder="Paste an email thread, chat or article here"></textarea>
    </label>
    <div class="ai-import-go">
      <button class="btn"<?= $aiPanel['left'] > 0 ? '' : ' disabled' ?>>Convert with Claude</button>
      <span class="muted"><?= (int)$aiPanel['left'] ?> of <?= (int)$aiPanel['limit'] ?> conversions left in the last 24 hours</span>
    </div>
  </form>
</details>
<?php endif; ?>

<?php $kindNow = in_array($form['kind'], FIX_KINDS, true) ? $form['kind'] : 'chat'; ?>
<form method="post" action="<?= e($action) ?>" class="form editor" id="fix-form">
  <?= csrf_field() ?>

  <fieldset class="kind-pick">
    <legend>What are you sharing?</legend>
    <label class="check"><input type="radio" name="kind" value="chat" <?= $kindNow === 'chat' ? 'checked' : '' ?>> A conversation that fixed something (with an AI, or people by email or chat)</label>
    <label class="check"><input type="radio" name="kind" value="script" <?= $kindNow === 'script' ? 'checked' : '' ?>> A script (yours or AI-made) with a description</label>
    <label class="check"><input type="radio" name="kind" value="article" <?= $kindNow === 'article' ? 'checked' : '' ?>> An article or write-up (a how-to, primer or explanation, no conversation)</label>
  </fieldset>

  <?php if ($warnings): ?>
  <div class="alert alert-warn">
    <strong>This looks like it may contain private information:</strong>
    <ul><?php foreach ($warnings as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul>
    <p>Edit those out below (e.g. replace with <code>host.example</code>, <code>192.0.2.10</code>, <code>user@example.com</code>, <code>********</code>: these documentation placeholders are never flagged), or confirm they're safe to publish.</p>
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
  <?php if (!$fix): ?><div id="similar-fixes" class="similar-fixes" hidden aria-live="polite"></div><?php endif; ?>

  <?php if (show_info()): ?>
  <label>Internal name <small>— optional: customer, project or ticket, e.g. “Acme Corp – payroll migration (case 48213)”. Internal copy only.</small>
    <input name="internal_name" value="<?= e($form['internal_name'] ?? '') ?>" maxlength="200" autocomplete="off">
  </label>
  <?php endif; ?>

  <label><span data-kind="chat">The fix <small>— a short summary of what actually worked (Markdown supported)</small></span><span data-kind="script">Description <small>— what the script does, when to use it, how to run it (Markdown supported)</small></span><span data-kind="article">In short <small>— a few sentences on what the article covers or solves; shown first and in search results (Markdown supported)</small></span>
    <textarea name="summary" rows="7" required placeholder="Use chvirprt to change the attachment type, then restart the queue:&#10;&#10;```&#10;chvirprt -q myqueue -d myqueue_dev -a ...&#10;```"><?= e($form['summary']) ?></textarea>
  </label>

  <div class="form-row">
    <label>Tags <small>— comma separated, up to 10</small>
      <input name="tags" value="<?= e($form['tags']) ?>" placeholder="AIX, printing, AIX 7.2">
    </label>
    <label>AI used <small>— pick or type, e.g. “Claude Opus 4.5”, or “Human-written”</small>
      <input name="ai_used" value="<?= e($form['ai_used'] ?? '') ?>" maxlength="60" list="ai-suggestions" placeholder="Claude" autocomplete="off">
      <datalist id="ai-suggestions"><?php foreach (AI_SUGGESTIONS as $ai): ?><option value="<?= e($ai) ?>"><?php endforeach; ?></datalist>
    </label>
  </div>
  <label>Originally published at <small>— optional: if this was first posted elsewhere, paste the original URL. It’s shown as a credit link and tells search engines the original is the canonical copy.</small>
    <input name="source_url" type="url" value="<?= e($form['source_url'] ?? '') ?>" maxlength="500" placeholder="https://example.com/original-post" inputmode="url" autocomplete="off">
  </label>

  <?php if ($fix): ?>
  <div class="form-row">
    <label>Replaced by <small>— if a newer fix supersedes this one, its number or web address. Readers are pointed to it and this one ranks lower in search.</small>
      <input name="superseded_by" value="<?= !empty($form['superseded_by']) && (int)$form['superseded_by'] > 0 ? (int)$form['superseded_by'] : '' ?>" placeholder="e.g. 1234 or <?= e(url('/fix/1234')) ?>" autocomplete="off">
    </label>
    <?php if (!empty(current_user()['is_admin'])): ?>
    <label>Hand over to <small>— admins: username of the new owner (currently <?= e($fix['author'] ?? 'nobody') ?>)</small>
      <input name="owner" value="" list="user-list" placeholder="username" autocomplete="off">
      <datalist id="user-list"><?php foreach (user_choices() as $uc): ?><option value="<?= e($uc['username']) ?>"><?= e($uc['display_name']) ?></option><?php endforeach; ?></datalist>
    </label>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <fieldset class="article-edit" data-kind="article">
    <legend>Article</legend>
    <?php $tpls = fix_templates(); if ($tpls && !$fix): ?>
    <label class="template-pick">Start from a template
      <select id="template-pick" data-templates="<?= e(json_encode($tpls, JSON_UNESCAPED_UNICODE)) ?>">
        <option value="">Blank</option>
        <?php foreach ($tpls as $k => $t): ?><option value="<?= e($k) ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <p class="muted">The full article, in Markdown: <code>##</code> headings, lists, tables and code blocks tagged with their language (<code>```sql</code>) all work.</p>
    <textarea name="article" rows="20" placeholder="## Background&#10;&#10;..."><?= e($form['article'] ?? '') ?></textarea>
  </fieldset>

  <fieldset class="script-edit" data-kind="script">
    <legend>Script</legend>
    <div class="form-row">
      <label>Filename <small>— optional; used for the download and to detect the language</small>
        <input name="script_name" value="<?= e($form['script']['name']) ?>" maxlength="150" placeholder="rotate_logs.sh" autocomplete="off">
      </label>
      <label>Language <small>— blank = detect from filename or #! line</small>
        <input name="script_lang" value="<?= e($form['script']['lang']) ?>" maxlength="30" list="script-langs" placeholder="bash" autocomplete="off">
        <datalist id="script-langs"><?php foreach (array_unique(SCRIPT_EXT_LANGS + ['d' => 'dockerfile', 'm' => 'makefile']) as $l): ?><option value="<?= e($l) ?>"><?php endforeach; ?></datalist>
      </label>
    </div>
    <textarea name="script_code" rows="14" class="mono" spellcheck="false" placeholder="#!/bin/bash&#10;..."><?= e($form['script']['code']) ?></textarea>
  </fieldset>

  <fieldset class="turns" data-kind="chat script">
    <legend>Conversation<span data-kind="script"> (optional: the AI chat that produced the script, if any)</span></legend>
    <p class="muted">One box per message, in order. Paste the AI's replies as-is: Markdown, code blocks, lists and tables are kept. Empty boxes are ignored.
      In code, write <code>{{hostname}}</code> (any name) for a value readers should fill in: the page shows a box for it.</p>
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
  <?php if ($lic = content_license()): ?>
  <p class="muted small license-note">Published fixes are shared under
    <?= $lic['url'] !== '' ? '<a href="' . e($lic['url']) . '" target="_blank" rel="license noopener">' . e($lic['name']) . '</a>' : e($lic['name']) ?>:
    anyone may reuse them with credit to you and a link back. Only publish what you have the right to share.</p>
  <?php endif; ?>
</form>

<?php if ($fix): ?>
<form method="post" action="/fix/<?= (int)$fix['id'] ?>/delete" class="danger-zone js-confirm" data-confirm="Delete this fix permanently?">
  <?= csrf_field() ?><button class="linklike danger">Delete this fix</button>
</form>
<?php endif; ?>
