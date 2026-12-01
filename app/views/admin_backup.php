<?php /** @var array $counts */ ?>
<div class="page-head"><h1>Backup</h1><a href="/admin">&larr; Admin</a></div>
<p>Download everything as a ZIP: each fix as <strong>Markdown</strong> (readable offline, e.g. during an outage) and as <strong>JSON</strong> (to import elsewhere),
  with tags, comments, confirmations and contributors. Passwords and API keys are never included.</p>
<form method="post" action="/admin/backup" class="form">
  <?= csrf_field() ?>
  <label class="check"><input type="checkbox" name="drafts" value="1" checked> Include drafts (<?= number_format($counts['all'] - $counts['published']) ?>)</label>
  <label class="check"><input type="checkbox" name="history" value="1"> Include version history (larger)</label>
  <div><button class="btn">Download backup (<?= number_format($counts['all']) ?> fixes)</button></div>
</form>
<p class="muted small">A large site can take a minute. For regular backups, run <code>php bin/backup.php --dir=/var/backups/thatfixedit --keep=14</code> from cron instead.
  This exports content; back up the database itself with your usual tools as well.</p>
