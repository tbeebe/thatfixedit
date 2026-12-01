<?php /** @var array $fix @var array $r @var ?array $cmp @var int $latest @var array $diff */ $isAdmin = !empty(current_user()['is_admin']); ?>
<div class="page-head">
  <h1>Version <?= (int)$r['rev'] ?><?= (int)$r['rev'] === $latest ? ' <span class="badge badge-ok">current</span>' : '' ?></h1>
  <a href="/fix/<?= (int)$fix['id'] ?>/history">&larr; All versions</a>
</div>
<p class="lead"><?= e($r['data']['title'] ?? $fix['title']) ?></p>
<p class="muted">Saved <?= e(fmt_date($r['created_at'])) ?> at <?= e(date('H:i', strtotime($r['created_at']))) ?>
  by <?= e($r['by_name'] ?? 'unknown') ?><?= $r['via'] === 'api' ? ' through the API' : ($r['via'] === 'mcp' ? ' through an AI assistant (MCP)' : '') ?> · <?= $r['status'] === 'published' ? 'Live' : 'Draft' ?>
  <?= $r['note'] ? ' · ' . e($r['note']) : '' ?></p>

<?php if ((int)$r['rev'] !== $latest): ?>
<div class="button-row">
  <form method="post" action="/fix/<?= (int)$fix['id'] ?>/history/<?= (int)$r['rev'] ?>/restore" class="inline js-confirm" data-confirm="Restore version <?= (int)$r['rev'] ?>? The current content is kept in the history.">
    <?= csrf_field() ?><button class="btn btn-small">Restore this version</button>
  </form>
  <?php if ($isAdmin): ?>
  <form method="post" action="/fix/<?= (int)$fix['id'] ?>/history/<?= (int)$r['rev'] ?>/purge" class="inline js-confirm" data-confirm="Delete version <?= (int)$r['rev'] ?> from the history for good? Use this for a version that holds a password or other private information.">
    <?= csrf_field() ?><button class="linklike danger">Delete this version for good</button>
  </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<h2><?= $cmp ? 'Changes from version ' . (int)$cmp['rev'] : 'Content of the first recorded version' ?></h2>
<?php if ($cmp && !$diff): ?>
  <p class="empty">No content changes<?= $cmp['status'] !== $r['status'] ? ' (only the status changed)' : '' ?>.</p>
<?php endif; ?>
<?php foreach ($diff as $label => $ops): ?>
  <section class="diff-field">
    <h3><?= e($label) ?></h3>
    <?php if ($ops === null): ?>
      <p class="muted">Changed, but too large to compare line by line.</p>
    <?php else: ?>
      <div class="diff"><pre><?php foreach ($ops as [$op, $line]): ?><span class="diff-line <?= $op === '+' ? 'diff-add' : ($op === '-' ? 'diff-del' : ($op === '…' ? 'diff-skip' : '')) ?>"><?= $op === '…' ? '   ⋯ ' : e($op) . ' ' ?><?= e($line) ?></span>
<?php endforeach; ?></pre></div>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
