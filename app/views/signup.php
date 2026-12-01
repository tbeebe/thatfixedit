<?php /** @var array $errors @var array $form @var string $next */ ?>
<section class="card narrow-card">
  <h1>Create an account</h1>
  <p class="muted"><?= auth_only() ? 'An account lets you read, search and share fixes.' : 'An account lets you share fixes, comment, and say which fixes worked for you.' ?>
    <?php if (signup_mode() === 'approval'): ?>An admin will review new accounts before they can be used.<?php endif; ?>
    Already have one? <a href="/login<?= $next !== '/' ? '?next=' . e(rawurlencode($next)) : '' ?>">Log in</a>.</p>
  <?php if ($errors): ?><div class="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" action="/signup" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <?php if (signup_mode() === 'code'): ?>
    <label>Sign-up code <small>— from whoever invited you</small>
      <input name="signup_code" value="" maxlength="64" autocomplete="off" spellcheck="false" required></label>
    <?php endif; ?>
    <label>Username <small>— for logging in: letters, numbers, . - _</small>
      <input name="username" value="<?= e($form['username']) ?>" pattern="[a-zA-Z0-9_.\-]{3,50}" maxlength="50" autocomplete="username" required autofocus></label>
    <label>Your name <small>— shown on the fixes you share</small>
      <input name="display_name" value="<?= e($form['display_name']) ?>" maxlength="100" autocomplete="name"></label>
    <label>Email <small>— optional; only admins can see it<?= signup_mode() === 'approval' ? ', and it helps them recognise you' : '' ?></small>
      <input type="email" name="email" value="<?= e($form['email'] ?? '') ?>" maxlength="254" autocomplete="email"></label>
    <label>Password <small>— 10 or more characters</small>
      <input type="password" name="password" minlength="10" autocomplete="new-password" required></label>
    <label>Password again <input type="password" name="confirm_password" minlength="10" autocomplete="new-password" required></label>
    <div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
    <button class="btn">Create account</button>
  </form>
</section>
