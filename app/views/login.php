<?php /** @var ?string $error @var string $username @var string $next */ ?>
<section class="card narrow-card">
  <h1>Contributor log in</h1>
  <p class="muted">Anyone can read and search. Logging in is only needed to share fixes.</p>
  <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="/login" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <label>Username <input name="username" value="<?= e($username) ?>" autocomplete="username" required autofocus></label>
    <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
    <button class="btn">Log in</button>
  </form>
</section>
