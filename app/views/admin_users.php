<?php /** @var array $users @var ?string $error @var array $choices */ $me = current_user(); ?>
<h1>Manage users</h1>
<p class="muted">Only these accounts can post. Anyone can read.</p>
<?php if (show_info()): ?><p class="alert alert-warn"><strong>Internal copy mode is on</strong> (<code>show_info</code> in <code>app/config.php</code>): document imports keep people's names, contact details and customer names, and the private-info scan doesn't flag email addresses or phone numbers. Don't use this on a public site.</p><?php endif; ?>
<?php if (!ai_import_enabled()): ?><p class="muted">Document import (Claude) is off for the whole site: there's no <code>anthropic_api_key</code> in <code>app/config.php</code>. Accounts allowed to use it get it once a key is added.</p><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

<div class="table-wrap">
<table class="admin-table">
  <thead><tr><th>Username</th><th>Display name</th><th>Email</th><th>Role</th><th>Fixes</th><th>Last login</th><th>API key</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <tr>
      <td><?= e($u['username']) ?></td>
      <td><?= e($u['display_name']) ?></td>
      <td class="small"><!--email_off--><?= $u['email'] ? '<a href="mailto:' . e($u['email']) . '">' . e($u['email']) . '</a>' : '<span class="muted">—</span>' ?><!--/email_off--></td>
      <td><?php if (!$u['approved']): ?><span class="badge badge-held">Waiting for approval</span>
          <form method="post" action="/admin/users" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>"><button class="btn btn-small">Approve</button></form>
          <form method="post" action="/admin/users" class="inline js-confirm" data-confirm="Reject <?= e($u['username']) ?> and delete the account?"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>"><button class="linklike danger">Reject</button></form><br>
        <?php endif; ?><?= $u['is_admin'] ? '<span class="badge badge-ok">Admin</span>' : 'Contributor' ?><?= $u['is_test_account'] ? ' <span class="badge badge-test">Test account</span>' : '' ?><?= $u['allow_ai_import'] ? ' <span class="badge">AI import</span>' : '' ?></td>
      <td><?= (int)$u['fix_count'] ?></td>
      <td><?= e($u['last_login_at'] ? fmt_date($u['last_login_at']) : 'never') ?></td>
      <td>
        <?php if ($u['key_count'] > 0): ?>
          <?= (int)$u['key_count'] ?> key<?= $u['key_count'] == 1 ? '' : 's' ?><br><small class="muted">used <?= e($u['key_last_used'] ? fmt_date($u['key_last_used']) : 'never') ?></small>
          <form method="post" action="/admin/users" class="inline js-confirm" data-confirm="Revoke all of <?= e($u['username']) ?>’s API keys?">
            <?= csrf_field() ?><input type="hidden" name="action" value="revoke_key"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button class="linklike danger">Revoke all</button>
          </form>
        <?php else: ?><span class="muted">none</span><?php endif; ?>
      </td>
      <td class="actions">
        <details>
          <summary>Edit</summary>
          <form method="post" action="/admin/users" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="details"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <input name="display_name" value="<?= e($u['display_name']) ?>" maxlength="100" required aria-label="Display name">
            <input type="email" name="email" value="<?= e($u['email'] ?? '') ?>" maxlength="254" placeholder="email (optional)" aria-label="Email">
            <button class="btn btn-small">Save</button>
          </form>
        </details>
        <details>
          <summary>Reset password</summary>
          <form method="post" action="/admin/users" class="inline-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <input type="password" name="password" minlength="10" placeholder="New password" autocomplete="new-password" required>
            <button class="btn btn-small">Set</button>
          </form>
        </details>
        <details>
          <summary>Message</summary>
          <form method="post" action="/admin/users" class="message-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="message"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <input name="subject" maxlength="200" placeholder="Subject" required>
            <textarea name="body" rows="4" maxlength="5000" placeholder="Message to <?= e($u['display_name']) ?>" required></textarea>
            <button class="btn btn-small">Send</button>
          </form>
        </details>
        <form method="post" action="/admin/users" class="inline">
          <?= csrf_field() ?><input type="hidden" name="action" value="toggle_ai_import"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
          <button class="linklike" title="Lets this account upload emails and documents for Claude to turn into a draft (uses the site's Anthropic API key)"><?= $u['allow_ai_import'] ? 'Disallow AI import' : 'Allow AI scanned uploads' ?></button>
        </form>
        <?php if ((int)$u['id'] !== (int)$me['id']): ?>
          <form method="post" action="/admin/users" class="inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle_admin"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button class="linklike"><?= $u['is_admin'] ? 'Remove admin' : 'Make admin' ?></button>
          </form>
          <form method="post" action="/admin/users" class="inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle_test"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button class="linklike" title="Test accounts' fixes are labelled test data, noindexed and left out of the sitemap"><?= $u['is_test_account'] ? 'Unmark test' : 'Mark as test' ?></button>
          </form>
          <?php $others = array_filter($choices, fn($c) => (int)$c['id'] !== (int)$u['id']); ?>
          <?php if ($u['fix_count'] > 0): ?>
          <details>
            <summary>Hand over fixes</summary>
            <form method="post" action="/admin/users" class="inline-form js-confirm" data-confirm="Hand over all <?= (int)$u['fix_count'] ?> of <?= e($u['username']) ?>’s fixes?">
              <?= csrf_field() ?><input type="hidden" name="action" value="transfer"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
              <select name="transfer_to" required aria-label="New owner"><option value="">to…</option><?php foreach ($others as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['display_name']) ?> (<?= e($c['username']) ?>)</option><?php endforeach; ?></select>
              <button class="btn btn-small">Hand over <?= (int)$u['fix_count'] ?></button>
            </form>
          </details>
          <?php endif; ?>
          <details>
            <summary class="danger">Delete</summary>
            <form method="post" action="/admin/users" class="inline-form js-confirm" data-confirm="Delete user <?= e($u['username']) ?>? This can't be undone.">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
              <?php if ($u['fix_count'] > 0): ?>
              <select name="transfer_to" aria-label="Give their fixes to"><option value="">Keep fixes as “Former contributor”</option><?php foreach ($others as $c): ?><option value="<?= (int)$c['id'] ?>">Give fixes to <?= e($c['display_name']) ?></option><?php endforeach; ?></select>
              <?php endif; ?>
              <button class="btn btn-small btn-danger">Delete user</button>
            </form>
          </details>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<section class="card">
  <h2>Add a contributor</h2>
  <form method="post" action="/admin/users" class="form form-grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <label>Username <input name="username" pattern="[a-zA-Z0-9_.\-]{3,50}" required></label>
    <label>Display name <small>(shown publicly)</small> <input name="display_name" maxlength="100"></label>
    <label>Email <small>(optional, not shown publicly)</small> <input type="email" name="email" maxlength="254"></label>
    <label>Password <small>(10+ characters)</small> <input type="password" name="password" minlength="10" autocomplete="new-password" required></label>
    <label class="check"><input type="checkbox" name="is_admin" value="1"> Admin</label>
    <button class="btn">Create user</button>
  </form>
</section>
