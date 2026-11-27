<?php /** @var ?string $error */ $u = current_user(); ?>
<section class="card narrow-card">
  <h1>Account</h1>
  <p class="muted">Logged in as <strong><?= e($u['username']) ?></strong> (shown publicly as “<?= e($u['display_name']) ?>”).</p>
  <h2>Change password</h2>
  <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="/account" class="form">
    <?= csrf_field() ?>
    <label>Current password <input type="password" name="current_password" autocomplete="current-password" required></label>
    <label>New password <small>(10+ characters)</small> <input type="password" name="new_password" minlength="10" autocomplete="new-password" required></label>
    <label>Confirm new password <input type="password" name="confirm_password" minlength="10" autocomplete="new-password" required></label>
    <button class="btn">Change password</button>
  </form>
</section>
