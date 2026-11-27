<?php /** @var array $fix @var ?string $error @var array $form */ ?>
<h1>Report a fix</h1>
<p class="muted">You're reporting <a href="<?= e(fix_url($fix)) ?>"><strong><?= e($fix['title']) ?></strong></a>. Reports go to the site's admins, who decide what to do. The author doesn't see who reported it.</p>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="/fix/<?= (int)$fix['id'] ?>/report" class="form report-form">
  <?= csrf_field() ?>
  <fieldset>
    <legend>What's the problem?</legend>
    <?php foreach (REPORT_REASONS as $key => [$label, $hint]): ?>
      <label class="report-reason">
        <input type="radio" name="reason" value="<?= e($key) ?>" required<?= $form['reason'] === $key ? ' checked' : '' ?>>
        <span><strong><?= e($label) ?></strong> <span class="muted"><?= e($hint) ?></span></span>
      </label>
    <?php endforeach; ?>
  </fieldset>
  <label>Details <span class="muted">(optional, but it helps: what's wrong, and which part?)</span>
    <textarea name="details" rows="4" maxlength="2000"><?= e($form['details']) ?></textarea></label>
  <div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
  <div class="form-actions">
    <button class="btn">Send report</button>
    <a href="<?= e(fix_url($fix)) ?>">Cancel</a>
  </div>
</form>
