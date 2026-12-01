<?php /** @var array $tags @var string $q @var int $total @var ?string $error @var string $pager */ ?>
<div class="page-head"><h1>Tags</h1><a href="/admin">&larr; Admin</a></div>
<p class="muted">Tidy tags so the same topic isn't split across spellings. <strong>Merge</strong> moves every fix to the other tag; <strong>rename</strong> into an existing name merges too.
  Old names keep working as <strong>aliases</strong>: tagging with an alias uses the real tag, and old tag links redirect.</p>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
<form method="get" action="/admin/tags" class="form inline-form"><input name="q" value="<?= e($q) ?>" placeholder="Find a tag" aria-label="Find a tag"><button class="btn btn-small">Find</button><?php if ($q !== ''): ?> <a href="/admin/tags">Clear</a><?php endif; ?></form>
<p class="result-count"><?= number_format($total) ?> tag<?= $total === 1 ? '' : 's' ?></p>
<div class="table-wrap">
<table class="admin-table tag-table">
  <thead><tr><th>Tag</th><th>Fixes</th><th>Aliases</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($tags as $t): $hid = '<input type="hidden" name="tag_id" value="' . (int)$t['id'] . '"><input type="hidden" name="q" value="' . e($q) . '">'; ?>
    <tr>
      <td><a href="/tag/<?= e($t['slug']) ?>"><?= e($t['name']) ?></a><br><code class="small"><?= e($t['slug']) ?></code></td>
      <td class="num"><?= (int)$t['n'] ?></td>
      <td class="small"><?php foreach (array_filter(explode(', ', (string)$t['aliases'])) as $a): ?>
        <form method="post" action="/admin/tags" class="inline"><?= csrf_field() . $hid ?><input type="hidden" name="action" value="unalias"><input type="hidden" name="alias" value="<?= e($a) ?>"><code><?= e($a) ?></code> <button class="linklike danger" title="Remove alias">×</button></form>
      <?php endforeach; ?></td>
      <td class="actions">
        <details><summary>Rename</summary><form method="post" action="/admin/tags" class="inline-form"><?= csrf_field() . $hid ?><input type="hidden" name="action" value="rename"><input name="name" value="<?= e($t['name']) ?>" maxlength="50" required><button class="btn btn-small">Rename</button></form></details>
        <details><summary>Merge into…</summary><form method="post" action="/admin/tags" class="inline-form"><?= csrf_field() . $hid ?><input type="hidden" name="action" value="merge"><input name="into" placeholder="other tag" required><button class="btn btn-small">Merge</button></form></details>
        <details><summary>Add alias</summary><form method="post" action="/admin/tags" class="inline-form"><?= csrf_field() . $hid ?><input type="hidden" name="action" value="alias"><input name="alias" placeholder="e.g. k8s" maxlength="50" required><button class="btn btn-small">Add</button></form></details>
        <form method="post" action="/admin/tags" class="inline js-confirm" data-confirm="Delete the tag “<?= e($t['name']) ?>” from all <?= (int)$t['n'] ?> fixes?"><?= csrf_field() . $hid ?><input type="hidden" name="action" value="delete"><button class="linklike danger">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= $pager ?>
