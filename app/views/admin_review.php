<?php /** @var array $rows @var array $reports @var array $reportHistory @var bool $history @var array $terms @var ?string $error @var array $builtin */ ?>
<h1>Review</h1>
<p class="muted"><strong>Reports</strong> are readers flagging published fixes. Below them are submissions caught by the hate-speech filter. <strong>Blocked</strong> ones were refused (only logged here). <strong>Held</strong> ones were saved as hidden drafts and need your decision. Profanity is never flagged.</p>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

<p class="tabs">
  <?php if ($history): ?><a href="/admin/review">Open</a> · <strong>History</strong><?php else: ?><strong>Open (<?= count($rows) + count($reports) ?>)</strong> · <a href="/admin/review?view=history">History</a><?php endif; ?>
</p>

<?php if (!$history): ?>
  <h2 class="review-section">Reader reports <span class="count"><?= count($reports) ?></span></h2>
  <?php if (!$reports): ?>
    <p class="empty">No open reports.</p>
  <?php else: ?>
    <ul class="review-list">
    <?php foreach ($reports as $g): ?>
      <li class="review-item review-report<?= isset($g['counts']['dangerous']) ? ' review-dangerous' : '' ?>">
        <div class="review-head">
          <?php foreach (REPORT_REASONS as $k => [$label]): ?><?php if (!empty($g['counts'][$k])): ?>
            <span class="badge report-<?= e($k) ?>"><?= e($label) ?><?= $g['counts'][$k] > 1 ? ' ×' . $g['counts'][$k] : '' ?></span>
          <?php endif; ?><?php endforeach; ?>
          <a href="<?= e(fix_url(['id' => $g['fix_id'], 'slug' => $g['slug']])) ?>"><strong><?= e($g['title']) ?></strong></a>
          <?php if ($g['fix_status'] !== 'published'): ?><span class="badge">Not live</span><?php endif; ?>
        </div>
        <p class="meta"><span>by <?= e($g['owner_name'] ?? 'former contributor') ?><?php if ($g['owner_username']): ?> (<?= e($g['owner_username']) ?>)<?php endif; ?></span>
          <span><?= count($g['reports']) ?> report<?= count($g['reports']) === 1 ? '' : 's' ?>, latest <?= e(fmt_date($g['latest'])) ?></span></p>
        <ul class="excerpts">
          <?php foreach ($g['reports'] as $r): ?>
            <li><span class="excerpt-where"><?= e(REPORT_REASONS[$r['reason']][0]) ?> · <?= $r['reporter_name'] ? e($r['reporter_name']) . ' (' . e($r['reporter_username']) . ')' : 'anonymous reader' ?> · <?= e(fmt_date($r['created_at'])) ?></span>
              <?= $r['details'] ? nl2br(e($r['details'])) : '<span class="muted">No details given.</span>' ?></li>
          <?php endforeach; ?>
        </ul>
        <form method="post" action="/admin/review" class="review-actions-form">
          <?= csrf_field() ?><input type="hidden" name="fix_id" value="<?= (int)$g['fix_id'] ?>">
          <label class="note-label">Note to the author <span class="muted">(optional; sent with Ask, Unpublish or Delete)</span>
            <textarea name="note" rows="2" maxlength="2000" placeholder="e.g. Step 3 deletes the whole volume group, please add a warning."></textarea></label>
          <div class="review-actions">
            <button class="btn btn-small btn-ghost" name="action" value="report_keep" title="Close the reports and leave the fix as it is. The author isn't told.">Keep (dismiss reports)</button>
            <button class="btn btn-small btn-ghost" name="action" value="report_ask" title="Message the author asking them to review it; it stays live">Ask author to update</button>
            <button class="btn btn-small" name="action" value="report_unpublish" data-confirm="Unpublish this fix? The author is told why.">Unpublish</button>
            <button class="linklike danger" name="action" value="report_delete" data-confirm="Delete this fix permanently? The author is told it was removed.">Delete fix</button>
          </div>
        </form>
      </li>
    <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <h2 class="review-section">Hate-speech filter <span class="count"><?= count($rows) ?></span></h2>
<?php else: ?>
  <h2 class="review-section">Reader reports</h2>
  <?php if (!$reportHistory): ?>
    <p class="empty">No reports handled yet.</p>
  <?php else: ?>
    <div class="table-wrap">
    <table class="admin-table">
      <thead><tr><th>Fix</th><th>Reason</th><th>Details</th><th>Outcome</th></tr></thead>
      <tbody>
      <?php foreach ($reportHistory as $r): ?>
        <tr>
          <td><?php if ($r['fix_id'] && $r['slug']): ?><a href="<?= e(fix_url(['id' => $r['fix_id'], 'slug' => $r['slug']])) ?>"><?= e($r['fix_title']) ?></a><?php else: ?><?= e($r['fix_title']) ?> <span class="muted">(deleted)</span><?php endif; ?></td>
          <td><span class="badge report-<?= e($r['reason']) ?>"><?= e(REPORT_REASONS[$r['reason']][0]) ?></span></td>
          <td><?= $r['details'] ? e(truncate($r['details'], 120)) : '<span class="muted">—</span>' ?></td>
          <td><?= e(['kept' => 'Kept', 'asked' => 'Asked author to update', 'unpublished' => 'Unpublished', 'deleted' => 'Deleted'][$r['action_taken']] ?? $r['status']) ?>
            <?= $r['resolved_by_name'] ? 'by ' . e($r['resolved_by_name']) : '' ?>, <?= e(fmt_date($r['resolved_at'])) ?>
            <?php if ($r['admin_note']): ?><br><small class="muted">Note: <?= e(truncate($r['admin_note'], 120)) ?></small><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
  <h2 class="review-section">Hate-speech filter</h2>
<?php endif; ?>

<?php if (!$rows): ?>
  <p class="empty"><?= $history ? 'Nothing reviewed yet.' : 'Nothing to review.' ?></p>
<?php else: ?>
  <ul class="review-list">
  <?php foreach ($rows as $r): ?>
    <li class="review-item review-<?= e($r['kind']) ?>">
      <div class="review-head">
        <span class="badge <?= $r['kind'] === 'blocked' ? 'badge-blocked' : 'badge-held' ?>"><?= $r['kind'] === 'blocked' ? 'Blocked' : 'Held' ?></span>
        <?php if ($r['fix_id'] && $r['slug']): ?>
          <a href="<?= e(fix_url(['id' => $r['fix_id'], 'slug' => $r['slug']])) ?>"><strong><?= e($r['title'] ?: '(untitled)') ?></strong></a>
        <?php else: ?>
          <strong><?= e($r['title'] ?: '(untitled)') ?></strong><?php if ($r['kind'] === 'blocked'): ?> <span class="muted">(not saved)</span><?php endif; ?>
        <?php endif; ?>
      </div>
      <p class="meta">
        <span>by <?= e($r['display_name'] ?? 'deleted user') ?><?php if ($r['username']): ?> (<?= e($r['username']) ?>)<?php endif; ?></span>
        <span>via <?= $r['source'] === 'api' ? 'API' : 'website' ?></span>
        <span><?= e(fmt_date($r['last_seen_at'])) ?></span>
        <?php if ($r['attempts'] > 1): ?><span class="badge"><?= (int)$r['attempts'] ?> attempts</span><?php endif; ?>
        <?php if ($r['kind'] === 'held'): ?><span>author wanted: <?= $r['requested_status'] === 'published' ? 'publish' : 'draft' ?></span><?php endif; ?>
        <?php if ($history): ?><span><?= e(['approved' => 'Approved', 'rejected' => 'Not approved', 'dismissed' => 'Reviewed', 'resolved' => 'Resolved'][$r['status']] ?? ucfirst($r['status'])) ?><?= $r['resolved_by_name'] ? ' by ' . e($r['resolved_by_name']) : ' (author edited it)' ?></span><?php endif; ?>
      </p>
      <p>Flagged: <?php foreach (array_map('trim', explode(',', $r['terms'])) as $t): ?><code class="flag-term"><?= e(mod_mask($t)) ?></code> <?php endforeach; ?></p>
      <?php // Held items are usually innocent uses: show the context open. Blocked ones are real slurs: keep it collapsed. ?>
      <details class="context"<?= $r['kind'] === 'held' ? ' open' : '' ?>>
        <summary><?= $r['kind'] === 'held' ? 'Context' : 'Show context (contains the flagged words)' ?></summary>
        <ul class="excerpts">
          <?php foreach ($r['excerpts'] as $x): ?>
            <li><span class="excerpt-where"><?= e($x['where']) ?></span>
              <q><?php if (isset($x['hit'])): ?><?= e($x['before']) ?><mark class="flag-hit"><?= e($x['hit']) ?></mark><?= e($x['after']) ?><?php else: ?><?= e($x['text'] ?? '') ?><?php endif; ?></q></li>
          <?php endforeach; ?>
        </ul>
        <?php if ($r['kind'] === 'held' && $r['fix_id'] && $r['slug']): ?><p class="muted small">Open the fix to read the whole conversation before deciding.</p><?php endif; ?>
      </details>
      <?php if (!$history): ?>
        <form method="post" action="/admin/review" class="review-actions-form">
          <?= csrf_field() ?><input type="hidden" name="flag_id" value="<?= (int)$r['id'] ?>">
          <?php if ($r['kind'] === 'held' && $r['fix_id']): ?>
            <label class="note-label">Note to the author <span class="muted">(optional, included in the message they're sent)</span>
              <textarea name="note" rows="2" maxlength="2000" placeholder="e.g. Approved: &quot;tranny&quot; here means a car transmission."></textarea></label>
            <div class="review-actions">
              <button class="btn btn-small" name="action" value="approve">Approve<?= $r['requested_status'] === 'published' ? ' &amp; publish' : '' ?></button>
              <button class="btn btn-small btn-ghost" name="action" value="reject">Don't approve (keep hidden)</button>
              <button class="linklike danger" name="action" value="delete_fix" data-confirm="Delete this fix permanently? The author is told it was removed.">Delete fix</button>
              <?php if ($r['username']): ?><a href="/admin/users">Manage user</a><?php endif; ?>
            </div>
            <p class="muted small">The author gets a message either way.</p>
          <?php else: ?>
            <div class="review-actions">
              <button class="btn btn-small btn-ghost" name="action" value="dismiss">Mark reviewed</button>
              <?php if ($r['username']): ?><a href="/admin/users">Manage user</a><?php endif; ?>
            </div>
          <?php endif; ?>
        </form>
      <?php else: ?>
        <?php if (!empty($r['admin_note'])): ?><blockquote class="admin-note"><span>Note sent:</span> <?= nl2br(e($r['admin_note'])) ?></blockquote><?php endif; ?>
        <?php if ($r['kind'] === 'held' && $r['status'] === 'rejected' && $r['fix_id'] && $r['fix_moderation'] === 'held'): ?>
          <form method="post" action="/admin/review" class="inline"><?= csrf_field() ?><input type="hidden" name="flag_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="reopen">
            <button class="btn btn-small btn-ghost">Reopen</button></form>
        <?php endif; ?>
      <?php endif; ?>
    </li>
  <?php endforeach; ?>
  </ul>
<?php endif; ?>

<h2 id="terms">Filter terms</h2>
<p class="muted">Built in: <?= $builtin['block'] ?> blocked terms, <?= $builtin['review'] ?> held-for-review terms and <?= $builtin['allow'] ?> allowed phrases (in <code>app/moderation.php</code>). Add your own below. Matching ignores case, accents, leetspeak (n1gg3r), repeated letters and separators (n.i.g.g.e.r), and covers plurals.</p>
<ul class="muted small-list">
  <li><strong>Block</strong>: submission is refused and logged here.</li>
  <li><strong>Review</strong>: saved but held as a draft until an admin approves it. Use this for words with innocent meanings too.</li>
  <li><strong>Allow</strong>: a phrase that is never flagged, to fix false positives (e.g. "chink in the armor").</li>
</ul>
<form method="post" action="/admin/review" class="inline-form term-form">
  <?= csrf_field() ?><input type="hidden" name="action" value="add_term">
  <label class="sr-only" for="term">Term</label><input id="term" name="term" maxlength="100" required placeholder="word or phrase">
  <label class="sr-only" for="tier">List</label>
  <select id="tier" name="tier"><option value="block">Block</option><option value="review">Review</option><option value="allow">Allow</option></select>
  <button class="btn btn-small">Add</button>
</form>
<?php if ($terms): ?>
  <div class="table-wrap">
  <table class="admin-table">
    <thead><tr><th>Term</th><th>List</th><th>Added</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($terms as $t): ?>
      <tr>
        <td><details><summary><code><?= e(mod_mask($t['term'])) ?></code></summary><code><?= e($t['term']) ?></code></details></td>
        <td><?= e(ucfirst($t['tier'])) ?></td>
        <td><?= e(fmt_date($t['created_at'])) ?><?= $t['username'] ? ' by ' . e($t['username']) : '' ?></td>
        <td><form method="post" action="/admin/review" class="inline js-confirm" data-confirm="Remove this term?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_term"><input type="hidden" name="term_id" value="<?= (int)$t['id'] ?>"><button class="linklike danger">Remove</button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
<?php else: ?>
  <p class="muted">No custom terms yet.</p>
<?php endif; ?>
