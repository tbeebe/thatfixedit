<?php /** @var array $details @var ?string $error @var array $apiKeys @var ?string $newKey @var string $apiDefaultStatus @var ?array $webhook @var ?string $newWebhookSecret */ $u = current_user(); ?>
<section class="card narrow-card wide-card">
  <h1>Account</h1>
  <p class="muted">Logged in as <strong><?= e($u['username']) ?></strong> (shown publicly as “<?= e($u['display_name']) ?>”).</p>
  <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

  <h2 id="api-key">API keys</h2>
  <p class="muted">Let tools and scripts (like a Claude skill or other AI integration) post fixes as you. Give each tool its own key, so you can
    revoke one without affecting the others. Keep keys private, like a password. A tool can also ask for its own key:
    you'll be sent to <a href="/connect">Connect a tool</a> to approve it.</p>

  <?php if ($newKey): ?>
    <div class="key-reveal" role="alert">
      <p><strong>Copy your new key now. It won’t be shown again.</strong></p>
      <div class="key-box"><code id="new-key"><?= e($newKey) ?></code><button type="button" class="btn btn-small js-copy" data-copy-target="new-key">Copy</button></div>
      <p class="muted small">If you lose it, revoke it and create another.</p>
    </div>
  <?php endif; ?>

  <?php if ($apiKeys): ?>
  <div class="table-wrap">
    <table class="admin-table key-table">
      <thead><tr><th>Name</th><th>Key</th><th>Created</th><th>Last used</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($apiKeys as $k): ?>
        <tr>
          <td><?= e($k['name']) ?><?= $k['created_via'] === 'connect' ? ' <span class="badge" title="Approved through Connect a tool">connected</span>' : '' ?></td>
          <td><code><?= e($k['prefix']) ?>…</code></td>
          <td><?= e(fmt_date($k['created_at'])) ?></td>
          <td><?= e($k['last_used_at'] ? fmt_date($k['last_used_at']) : 'never') ?></td>
          <td>
            <form method="post" action="/account" class="inline js-confirm" data-confirm="Revoke the key “<?= e($k['name']) ?>”? Anything using it will stop working.">
              <?= csrf_field() ?><input type="hidden" name="action" value="revoke_key"><input type="hidden" name="key_id" value="<?= (int)$k['id'] ?>">
              <button class="linklike danger">Revoke</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <form method="post" action="/account" class="form inline-form key-new">
    <?= csrf_field() ?><input type="hidden" name="action" value="issue_key">
    <input name="key_name" maxlength="100" placeholder="What it's for, e.g. “Claude skill on my laptop”" aria-label="Key name">
    <button class="btn btn-small"><?= $apiKeys ? 'Create another key' : 'Create API key' ?></button>
  </form>
  <?php if (count($apiKeys) > 1): ?>
    <form method="post" action="/account" class="inline js-confirm" data-confirm="Revoke all <?= count($apiKeys) ?> API keys? Every tool using them will stop working.">
      <?= csrf_field() ?><input type="hidden" name="action" value="revoke_all_keys">
      <button class="linklike danger">Revoke all keys</button>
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

  <h2 id="mcp">Use it from an AI assistant (MCP)</h2>
  <p class="muted">Let Claude Code, Claude Desktop or another MCP client search the fixes here before solving a problem, and save new
    solutions as drafts for you to review. Create a key above for it, then add the server. For Claude Code:</p>
  <div class="code"><pre><code>claude mcp add --transport http <?= e(preg_replace('/[^a-z0-9]+/', '-', strtolower((string)config('site_name')))) ?> <?= e(url('/mcp')) ?> \
  --header "Authorization: Bearer YOUR_KEY"</code></pre></div>
  <p class="muted small">Other clients: server URL <code><?= e(url('/mcp')) ?></code> (Streamable HTTP), header <code>Authorization: Bearer YOUR_KEY</code>.
    Without a key it can still search and read. <a href="https://github.com/tbeebe/thatfixedit/blob/main/docs/API.md#mcp-server" rel="noopener">What it can do</a>.</p>

  <h2 id="webhook">Webhook</h2>
  <p class="muted">Get notified instead of polling: every new message to you (a fix held for review, approved, not approved, removed,
    published or unpublished by an admin, or a note from an admin) is sent to this URL as JSON, signed with your secret.
    <a href="https://github.com/tbeebe/thatfixedit/blob/main/docs/API.md#webhooks" rel="noopener">How to receive it</a>.</p>
  <?php if ($newWebhookSecret): ?>
    <div class="key-reveal" role="alert">
      <p><strong>Copy your signing secret now. It won’t be shown again.</strong> Use it to check the <code>X-TFI-Signature</code> header.</p>
      <div class="key-box"><code id="new-secret"><?= e($newWebhookSecret) ?></code><button type="button" class="btn btn-small js-copy" data-copy-target="new-secret">Copy</button></div>
    </div>
  <?php endif; ?>
  <?php if ($webhook && $webhook['disabled_at']): ?>
    <div class="alert">This webhook was switched off on <?= e(fmt_date($webhook['disabled_at'])) ?> after too many failed deliveries<?= $webhook['last_error'] ? ' (last error: ' . e($webhook['last_error']) . ')' : '' ?>. Fix the endpoint, then click Save to switch it back on.</div>
  <?php endif; ?>
  <form method="post" action="/account" class="form inline-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="webhook_save">
    <input type="url" name="webhook_url" maxlength="500" value="<?= e($webhook['url'] ?? '') ?>" placeholder="https://example.com/hooks/thatfixedit" aria-label="Webhook URL" required>
    <button class="btn btn-small">Save</button>
  </form>
  <?php if ($webhook): ?>
    <p class="muted small">
      Last delivery: <?= $webhook['last_attempt_at'] ? e(fmt_date($webhook['last_attempt_at'])) . ' — ' . ($webhook['last_error'] ? e($webhook['last_error']) : 'OK (HTTP ' . (int)$webhook['last_status'] . ')') : 'none yet' ?>
    </p>
    <div class="button-row">
      <form method="post" action="/account" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="webhook_test"><button class="btn btn-small btn-ghost">Send a test</button></form>
      <form method="post" action="/account" class="inline js-confirm" data-confirm="Create a new signing secret? Deliveries will be signed with the new one straight away."><?= csrf_field() ?><input type="hidden" name="action" value="webhook_rotate"><button class="btn btn-small btn-ghost">New secret</button></form>
      <form method="post" action="/account" class="inline js-confirm" data-confirm="Remove the webhook?"><?= csrf_field() ?><input type="hidden" name="action" value="webhook_delete"><button class="linklike danger">Remove</button></form>
    </div>
  <?php endif; ?>

  <h2 id="details">Your details</h2>
  <form method="post" action="/account" class="form">
    <?= csrf_field() ?><input type="hidden" name="action" value="details">
    <label>Name <small>— shown on the fixes you share</small>
      <input name="display_name" value="<?= e($details['display_name'] ?? '') ?>" maxlength="100" autocomplete="name" required></label>
    <label>Email <small>— optional; only admins can see it</small>
      <input type="email" name="email" value="<?= e($details['email'] ?? '') ?>" maxlength="254" autocomplete="email"></label>
    <button class="btn btn-small">Save details</button>
  </form>

  <h2>Change password</h2>
  <form method="post" action="/account" class="form">
    <?= csrf_field() ?><input type="hidden" name="action" value="password">
    <label>Current password <input type="password" name="current_password" autocomplete="current-password" required></label>
    <label>New password <small>(10+ characters)</small> <input type="password" name="new_password" minlength="10" autocomplete="new-password" required></label>
    <label>Confirm new password <input type="password" name="confirm_password" minlength="10" autocomplete="new-password" required></label>
    <button class="btn">Change password</button>
  </form>
</section>
