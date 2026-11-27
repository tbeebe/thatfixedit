<?php /** @var array $users @var ?string $error */ $me = current_user(); ?>
<h1>Manage users</h1>
<p class="muted">Only these accounts can post. Anyone can read.</p>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

<div class="table-wrap">
<table class="admin-table">
  <thead><tr><th>Username</th><th>Display name</th><th>Role</th><th>Fixes</th><th>Last login</th><th>API key</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <tr>
      <td><?= e($u['username']) ?></td>
      <td><?= e($u['display_name']) ?></td>
      <td><?= $u['is_admin'] ? '<span class="badge badge-ok">Admin</span>' : 'Contributor' ?><?= $u['is_test_account'] ? ' <span class="badge badge-test">Test account</span>' : '' ?></td>
      <td><?= (int)$u['fix_count'] ?></td>
      <td><?= e($u['last_login_at'] ? fmt_date($u['last_login_at']) : 'never') ?></td>
      <td>
        <?php if ($u['api_key_prefix']): ?>
          <code><?= e($u['api_key_prefix']) ?>…</code><br><small class="muted">used <?= e($u['api_key_last_used_at'] ? fmt_date($u['api_key_last_used_at']) : 'never') ?></small>
          <form method="post" action="/admin/users" class="inline js-confirm" data-confirm="Revoke <?= e($u['username']) ?>’s API key?">
            <?= csrf_field() ?><input type="hidden" name="action" value="revoke_key"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button class="linklike danger">Revoke</button>
          </form>
        <?php else: ?><span class="muted">none</span><?php endif; ?>
      </td>
      <td class="actions">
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
        <?php if ((int)$u['id'] !== (int)$me['id']): ?>
          <form method="post" action="/admin/users" class="inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle_admin"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button class="linklike"><?= $u['is_admin'] ? 'Remove admin' : 'Make admin' ?></button>
          </form>
          <form method="post" action="/admin/users" class="inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle_test"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button class="linklike" title="Test accounts' fixes are labelled test data, noindexed and left out of the sitemap"><?= $u['is_test_account'] ? 'Unmark test' : 'Mark as test' ?></button>
          </form>
          <form method="post" action="/admin/users" class="inline js-confirm" data-confirm="Delete user <?= e($u['username']) ?>? Their published fixes stay up.">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
            <button class="linklike danger">Delete</button>
          </form>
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
    <label>Password <small>(10+ characters)</small> <input type="password" name="password" minlength="10" autocomplete="new-password" required></label>
    <label class="check"><input type="checkbox" name="is_admin" value="1"> Admin</label>
    <button class="btn">Create user</button>
  </form>
</section>
