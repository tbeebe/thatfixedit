<?php /** @var array $rows @var ?string $error @var string $test @var ?string $expanded */ ?>
<div class="page-head"><h1>Search synonyms</h1><a href="/admin">&larr; Admin</a></div>
<p class="muted">Each group lists words or phrases that mean the same thing. A search for any of them also finds the others, on the site, in the API and for AI assistants.</p>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="/admin/synonyms" class="form inline-form">
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <input name="terms" placeholder="k8s, kubernetes" maxlength="500" required aria-label="Words that mean the same, separated by commas">
  <button class="btn btn-small">Add group</button>
</form>
<?php if ($rows): ?>
<ul class="synonym-list">
  <?php foreach ($rows as $r): ?>
    <li><?= implode(' <span class="muted">=</span> ', array_map('e', array_map('trim', explode(',', $r['terms'])))) ?>
      <form method="post" action="/admin/synonyms" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="linklike danger small">Remove</button></form></li>
  <?php endforeach; ?>
</ul>
<?php else: ?><p class="empty">No synonyms yet. Common ones: <code>k8s, kubernetes</code> · <code>ad, active directory</code> · <code>vm, virtual machine</code> · <code>db, database</code>.</p><?php endif; ?>
<h2>Try it</h2>
<form method="get" action="/admin/synonyms" class="form inline-form"><input name="test" value="<?= e($test) ?>" placeholder="a search, e.g. k8s pod crash" aria-label="Test search"><button class="btn btn-small btn-ghost">Show</button></form>
<?php if ($expanded !== null): ?><p>Searches for <code><?= e($expanded) ?></code><?= $expanded === $test ? ' <span class="muted">(no synonyms apply)</span>' : '' ?>. <a href="/search?q=<?= e(rawurlencode($test)) ?>">Run it</a></p><?php endif; ?>
