<?php /** @var int $days @var array $totals @var array $topViewed @var array $topDownloaded @var array $topWorked @var array $zeroSearches @var array $topSearches @var array $contributors @var array $neverViewed */
$fixLink = fn($r) => '<a href="' . e(fix_url($r)) . '">' . e($r['title']) . '</a>';
$pct = $totals['searches'] ? round(100 * $totals['zero'] / $totals['searches']) : 0; ?>
<div class="page-head">
  <h1>Analytics</h1>
  <div class="search-filter">Last <?php foreach ([7, 30, 90, 365] as $d): ?><?= $d === $days ? "<span class=\"current\">$d days</span>" : "<a href=\"/admin/analytics?days=$d\">$d days</a>" ?> <?php endforeach; ?></div>
</div>
<div class="stat-grid">
  <div class="stat"><span class="stat-n"><?= number_format($totals['published']) ?></span><span class="stat-l">published fixes<br><small><?= number_format($totals['new']) ?> new</small></span></div>
  <div class="stat"><span class="stat-n"><?= number_format($totals['views']) ?></span><span class="stat-l">page views</span></div>
  <div class="stat"><span class="stat-n"><?= number_format($totals['worked']) ?></span><span class="stat-l">“worked for me”</span></div>
  <div class="stat"><span class="stat-n"><?= number_format($totals['downloads']) ?></span><span class="stat-l">code downloads</span></div>
  <div class="stat"><span class="stat-n"><?= number_format($totals['searches']) ?></span><span class="stat-l">searches<br><small><?= $pct ?>% found nothing</small></span></div>
  <div class="stat"><span class="stat-n"><?= number_format($totals['contributors']) ?></span><span class="stat-l">people published</span></div>
</div>
<p class="muted small">Views count each visitor once per fix per day, not counting the author or search-engine crawlers. Test-account content is left out of the totals on the live site.</p>

<div class="analytics-grid">
<section class="card">
  <h2>Searches that found nothing</h2>
  <p class="muted small">What people needed and couldn't find: the best list of what to write next.</p>
  <?php if ($zeroSearches): ?><table class="admin-table"><thead><tr><th>Search</th><th>Times</th><th>Last</th></tr></thead><tbody>
  <?php foreach ($zeroSearches as $s): ?><tr><td><a href="/search?q=<?= e(rawurlencode($s['q'])) ?>"><?= e($s['q']) ?></a></td><td class="num"><?= (int)$s['n'] ?></td><td class="small"><?= e(fmt_date($s['last'])) ?></td></tr><?php endforeach; ?>
  </tbody></table><?php else: ?><p class="empty">None in this period.</p><?php endif; ?>
</section>
<section class="card">
  <h2>Most viewed</h2>
  <?php if ($topViewed): ?><table class="admin-table"><tbody><?php foreach ($topViewed as $r): ?><tr><td><?= $fixLink($r) ?></td><td class="num"><?= number_format((int)$r['n']) ?></td></tr><?php endforeach; ?></tbody></table><?php else: ?><p class="empty">No views recorded yet.</p><?php endif; ?>
</section>
<section class="card">
  <h2>Most confirmed</h2>
  <?php if ($topWorked): ?><table class="admin-table"><tbody><?php foreach ($topWorked as $r): ?><tr><td><?= $fixLink($r) ?></td><td class="num">✓ <?= (int)$r['n'] ?></td></tr><?php endforeach; ?></tbody></table><?php else: ?><p class="empty">No confirmations in this period.</p><?php endif; ?>
</section>
<section class="card">
  <h2>Most downloaded code</h2>
  <?php if ($topDownloaded): ?><table class="admin-table"><tbody><?php foreach ($topDownloaded as $r): ?><tr><td><?= $fixLink($r) ?><?= $r['kind'] === 'script' ? ' <span class="badge badge-script">Script</span>' : '' ?></td><td class="num"><?= number_format((int)$r['n']) ?></td></tr><?php endforeach; ?></tbody></table><?php else: ?><p class="empty">No downloads in this period.</p><?php endif; ?>
</section>
<section class="card">
  <h2>Top searches</h2>
  <?php if ($topSearches): ?><table class="admin-table"><thead><tr><th>Search</th><th>Times</th><th>Avg. results</th></tr></thead><tbody><?php foreach ($topSearches as $s): ?><tr><td><a href="/search?q=<?= e(rawurlencode($s['q'])) ?>"><?= e($s['q']) ?></a></td><td class="num"><?= (int)$s['n'] ?></td><td class="num"><?= (int)$s['avg_results'] ?></td></tr><?php endforeach; ?></tbody></table><?php else: ?><p class="empty">No searches in this period.</p><?php endif; ?>
</section>
<section class="card">
  <h2>Top contributors</h2>
  <?php if ($contributors): ?><table class="admin-table"><thead><tr><th>Person</th><th title="People who said a fix worked">Helped</th><th>Views</th><th>Published</th></tr></thead><tbody><?php foreach ($contributors as $c): ?><tr><td><a href="<?= e(contributor_url($c)) ?>"><?= e($c['display_name']) ?></a></td><td class="num"><?= (int)$c['helped'] ?></td><td class="num"><?= number_format((int)$c['views']) ?></td><td class="num"><?= (int)$c['fixes'] ?></td></tr><?php endforeach; ?></tbody></table><?php else: ?><p class="empty">Nobody yet.</p><?php endif; ?>
</section>
<section class="card">
  <h2>Not read in 90 days</h2>
  <p class="muted small">Published over a month ago and not viewed since: candidates to improve, retitle or retire.</p>
  <?php if ($neverViewed): ?><table class="admin-table"><tbody><?php foreach ($neverViewed as $r): ?><tr><td><?= $fixLink($r) ?></td><td class="small"><?= e(fmt_date($r['published_at'])) ?></td></tr><?php endforeach; ?></tbody></table><?php else: ?><p class="empty">None.</p><?php endif; ?>
</section>
</div>
