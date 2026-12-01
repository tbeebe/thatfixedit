<?php /** @var array $groups @var array $errors @var array $readonly */
$src = ['site' => ['set here', 'badge-ok'], 'file' => ['config.php', ''], 'default' => ['default', '']]; ?>
<div class="page-head"><h1>Site settings</h1><a href="/admin">&larr; Admin</a></div>
<p class="muted">Changes here take effect immediately and override <code>app/config.php</code>, which isn't edited. Each setting shows where its
  current value comes from; <strong>Reset</strong> goes back to the config.php value (or the built-in default). Every change is recorded in the audit log.</p>
<?php if (signup_mode() === 'open' && auth_only()): ?><div class="alert alert-warn"><strong>Anyone can sign up and then read everything.</strong> Open sign-up is on while the library is members-only. Choose Admin approval or a Sign-up code if the content should stay private to the people you let in.</div><?php endif; ?>
<?php if ($errors): ?><div class="alert"><strong>Nothing was saved:</strong><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<form method="post" action="/admin/settings" class="form settings-form">
  <?= csrf_field() ?>
  <?php foreach ($groups as $group => $defs): ?>
  <fieldset class="settings-group">
    <legend><?= e($group) ?></legend>
    <?php foreach ($defs as $name => $d): $cur = site_setting_current($name); $s = site_setting_source($name); ?>
    <div class="setting"<?= isset($d['show_if']) ? ' data-show-if="' . e($d['show_if'][0] . '=' . $d['show_if'][1]) . '"' : '' ?>>
      <div class="setting-head">
        <label for="s-<?= e($name) ?>"><?= e($d['label']) ?></label>
        <span class="badge <?= $src[$s][1] ?>" title="Where the current value comes from"><?= $src[$s][0] ?></span>
        <?php if ($s === 'site'): ?>
          <label class="check small setting-reset"><input type="checkbox" name="<?= e($name) ?>__reset" value="1"> Reset to <?= array_key_exists($name, $GLOBALS['config_file']) ? 'config.php' : 'default' ?> (<?= e(site_setting_display($name, site_setting_base($name))) ?>)</label>
        <?php endif; ?>
      </div>
      <?php switch ($d['type']):
        case 'bool': $on = site_setting_display($name, $cur) === 'on'; ?>
          <label class="check"><input type="checkbox" id="s-<?= e($name) ?>" name="<?= e($name) ?>" value="1" <?= $on ? 'checked' : '' ?>> On</label>
        <?php break; case 'enum': ?>
          <div class="setting-enum">
            <?php foreach ($d['options'] as $ov => $ol): ?>
              <label class="check"><input type="radio" name="<?= e($name) ?>" value="<?= e($ov) ?>" <?= (string)$cur === (string)$ov ? 'checked' : '' ?>> <?= e($ol) ?></label>
            <?php endforeach; ?>
          </div>
        <?php break; case 'int': ?>
          <input type="number" id="s-<?= e($name) ?>" name="<?= e($name) ?>" value="<?= (int)$cur ?>" min="<?= (int)$d['min'] ?>" max="<?= (int)$d['max'] ?>" required class="setting-num">
        <?php break; case 'secret': ?>
          <div class="setting-secret">
            <span class="muted"><?= e(site_setting_display($name, $cur)) ?></span>
            <input type="password" id="s-<?= e($name) ?>" name="<?= e($name) ?>" value="" placeholder="Paste a new key to replace it" autocomplete="new-password">
            <?php if ((string)$cur !== ''): ?><label class="check small"><input type="checkbox" name="<?= e($name) ?>__clear" value="1"> Remove the key (turns the feature off)</label><?php endif; ?>
          </div>
        <?php break; case 'license': $l = is_array($cur) ? $cur : ['name' => '', 'url' => '']; ?>
          <div class="form-row">
            <input id="s-<?= e($name) ?>" name="<?= e($name) ?>__name" value="<?= e($l['name'] ?? '') ?>" maxlength="60" placeholder="Name, e.g. CC BY 4.0 (empty = none)" aria-label="Licence name">
            <input name="<?= e($name) ?>__url" value="<?= e($l['url'] ?? '') ?>" maxlength="300" placeholder="https://creativecommons.org/licenses/by/4.0/" aria-label="Licence link">
          </div>
        <?php break; default: ?>
          <input id="s-<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e((string)$cur) ?>" maxlength="<?= (int)($d['max'] ?? 200) ?>">
      <?php endswitch; ?>
      <?php if (!empty($d['help'])): ?><p class="muted small setting-help"><?= e($d['help']) ?></p><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </fieldset>
  <?php endforeach; ?>
  <div class="form-actions"><button class="btn">Save settings</button></div>
</form>

<section class="card settings-readonly">
  <h2>Set in app/config.php only</h2>
  <p class="muted small">These can lock everyone out if they're wrong, so they're changed on the server, in <code>app/config.php</code>.</p>
  <dl class="key-meta">
    <?php foreach ($readonly as [$label, $value]): ?><dt><?= e($label) ?></dt><dd><code><?= e($value) ?></code></dd><?php endforeach; ?>
  </dl>
</section>
