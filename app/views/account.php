<?php /** @var ?string $error @var ?array $apiKey @var ?string $newKey @var string $apiDefaultStatus */ $u = current_user(); ?>
<section class="card narrow-card wide-card">
  <h1>Account</h1>
  <p class="muted">Logged in as <strong><?= e($u['username']) ?></strong> (shown publicly as “<?= e($u['display_name']) ?>”).</p>

  <h2 id="api-key">API key</h2>
  <p class="muted">Lets tools and scripts (like a Claude skill or other AI integration) post fixes as you. Keep it private, like a password.</p>

  <?php if ($newKey): ?>
    <div class="key-reveal" role="alert">
      <p><strong>Copy your new key now. It won’t be shown again.</strong></p>
      <div class="key-box"><code id="new-key"><?= e($newKey) ?></code><button type="button" class="btn btn-small js-copy" data-copy-target="new-key">Copy</button></div>
      <p class="muted small">If you lose it, just reissue a new one.</p>
    </div>
  <?php endif; ?>

  <?php if ($apiKey): ?>
    <dl class="key-meta">
      <dt>Key</dt><dd><code><?= e($apiKey['prefix']) ?>…</code></dd>
      <dt>Issued</dt><dd><?= e(fmt_date($apiKey['created_at'])) ?></dd>
      <dt>Last used</dt><dd><?= e($apiKey['last_used_at'] ? fmt_date($apiKey['last_used_at']) : 'never') ?></dd>
    </dl>
    <div class="button-row">
      <form method="post" action="/account" class="inline js-confirm" data-confirm="Reissue your API key? The current key will stop working immediately.">
        <?= csrf_field() ?><input type="hidden" name="action" value="issue_key">
        <button class="btn btn-small">Reissue key</button>
      </form>
      <form method="post" action="/account" class="inline js-confirm" data-confirm="Revoke your API key? Anything using it will stop working.">
        <?= csrf_field() ?><input type="hidden" name="action" value="revoke_key">
        <button class="btn btn-small btn-ghost">Revoke</button>
      </form>
    </div>
  <?php else: ?>
    <form method="post" action="/account">
      <?= csrf_field() ?><input type="hidden" name="action" value="issue_key">
      <button class="btn btn-small">Generate API key</button>
    </form>
  <?php endif; ?>

  <form method="post" action="/account" class="form api-prefs">
    <?= csrf_field() ?><input type="hidden" name="action" value="api_prefs">
    <fieldset>
      <legend>When a fix is submitted through the API</legend>
      <label class="check radio-option">
        <input type="radio" name="api_default_status" value="draft" <?= $apiDefaultStatus !== 'published' ? 'checked' : '' ?>>
        <span><strong>Save as a draft</strong> <span class="muted">(recommended)</span><br>
        <small class="muted">You review it on the site and publish it yourself. Drafts are listed under <a href="/my">My fixes</a>.</small></span>
      </label>
      <label class="check radio-option">
        <input type="radio" name="api_default_status" value="published" <?= $apiDefaultStatus === 'published' ? 'checked' : '' ?>>
        <span><strong>Publish automatically</strong><br>
        <small class="muted">New entries go live right away, unless the tool asks for a draft or the private-info check flags something.</small></span>
      </label>
    </fieldset>
    <div><button class="btn btn-small">Save setting</button></div>
  </form>

  <details class="api-help">
    <summary>How to use it</summary>
    <p>Send the key in an <code>Authorization</code> header. Check that it works:</p>
    <div class="code"><pre><code>curl -H "Authorization: Bearer YOUR_KEY" <?= e(url('/api/me')) ?></code></pre></div>
    <p>Post a fix. The response includes the new page’s <code>url</code> and its <code>status</code>:</p>
    <div class="code"><pre><code>curl -X POST <?= e(url('/api/fixes')) ?> \
  -H "Authorization: Bearer YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "title": "How do I change the driver for an AIX 7.2 print queue?",
    "summary": "Recreate the virtual printer with mkvirprt -t &lt;model&gt;.",
    "tags": ["AIX", "printing"],
    "messages": [
      {"role": "user", "content": "How do I change the driver..."},
      {"role": "assistant", "content": "On AIX 7.2 the driver is tied to..."}
    ]
  }'</code></pre></div>
    <p>Full details for developers: <a href="https://github.com/tbeebe/thatfixedit/blob/main/docs/API.md" rel="noopener">API reference</a>.</p>
  </details>

  <h2>Change password</h2>
  <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="/account" class="form">
    <?= csrf_field() ?><input type="hidden" name="action" value="password">
    <label>Current password <input type="password" name="current_password" autocomplete="current-password" required></label>
    <label>New password <small>(10+ characters)</small> <input type="password" name="new_password" minlength="10" autocomplete="new-password" required></label>
    <label>Confirm new password <input type="password" name="confirm_password" minlength="10" autocomplete="new-password" required></label>
    <button class="btn">Change password</button>
  </form>
</section>
