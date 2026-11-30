<?php /** @var array $row */ ?>
<div class="card ai-import-wait" id="ai-import-wait"
     data-run="/submit/import/<?= (int)$row['id'] ?>/run" data-status="/submit/import/<?= (int)$row['id'] ?>/status" data-csrf="<?= e(csrf_token()) ?>">
  <h1>Converting<?= $row['source_name'] !== '' ? ' ' . e($row['source_name']) : '' ?>…</h1>
  <p><span class="spinner" aria-hidden="true"></span> Claude is turning it into a draft. This usually takes under a minute; long threads can take a few.
    Keep this page open: the editor opens by itself when it's ready.</p>
  <noscript><p class="alert">This page needs JavaScript to start the conversion.</p></noscript>
  <p class="muted" id="ai-import-slow" hidden>Still working. Long documents take longer.</p>
</div>
