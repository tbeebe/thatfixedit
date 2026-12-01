<?php /** @var ?string $error @var string $username @var string $next */ ?>
<section class="card narrow-card">
  <?php if (auth_only()): ?>
  <h1>Log in</h1>
  <p class="muted">This library is for members only. Log in to read, search and share fixes.<?= allow_signup() ? '' : ' Ask an admin if you need an account.' ?></p>
  <?php else: ?>
  <h1>Contributor log in</h1>
  <p class="muted">Anyone can read and search. Logging in is only needed to share fixes.</p>
  <?php endif; ?>
  <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="/login" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <label>Username <input name="username" value="<?= e($username) ?>" autocomplete="username" required autofocus></label>
    <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
    <button class="btn">Log in</button>
  </form>
  <?php if (allow_signup()): ?><p class="muted">No account yet? <a href="/signup<?= $next !== '/' ? '?next=' . e(rawurlencode($next)) : '' ?>">Create one</a>.</p><?php endif; ?>
</section>
