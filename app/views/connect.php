<?php /** @var ?string $error @var ?array $req @var string $code */ ?>
<section class="card narrow-card">
  <h1>Connect a tool</h1>
  <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

  <?php if ($req): ?>
    <p>A tool that calls itself <strong>“<?= e($req['client_name']) ?>”</strong> wants to post fixes as you
      (<?= e(current_user()['display_name']) ?>).</p>
    <ul class="muted">
      <li>It will get its own API key, named “<?= e($req['client_name']) ?>”. You can revoke it at any time on your <a href="/account#api-key">Account page</a>.</li>
      <li>With it, the tool can submit fixes and read, change and delete <em>your</em> fixes. It can't change your password or other settings.</li>
      <li>Only approve this if you just started connecting this tool yourself. The name is chosen by the tool, so don't trust it on its own.</li>
    </ul>
    <p class="muted small">Code <code><?= e($req['user_code']) ?></code> · requested <?= e(fmt_date($req['created_at'])) ?></p>
    <div class="button-row">
      <form method="post" action="/connect" class="inline">
        <?= csrf_field() ?><input type="hidden" name="code" value="<?= e($req['user_code']) ?>"><input type="hidden" name="decision" value="approve">
        <button class="btn">Approve</button>
      </form>
      <form method="post" action="/connect" class="inline">
        <?= csrf_field() ?><input type="hidden" name="code" value="<?= e($req['user_code']) ?>"><input type="hidden" name="decision" value="deny">
        <button class="btn btn-ghost">Deny</button>
      </form>
    </div>
  <?php else: ?>
    <p class="muted">Enter the code your tool showed you. It looks like <code>BCDF-GHJK</code>.</p>
    <form method="post" action="/connect" class="form inline-form">
      <?= csrf_field() ?>
      <input name="code" value="<?= e($code) ?>" maxlength="20" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="XXXX-XXXX" aria-label="Code" required>
      <button class="btn">Continue</button>
    </form>
  <?php endif; ?>
</section>
