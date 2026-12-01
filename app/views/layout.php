<?php
/** @var string $content  @var array $meta */
$site = config('site_name');
$pageTitle = !empty($meta['title']) ? $meta['title'] . ' | ' . $site : $site . ' — ' . config('tagline');
$user = current_user();
$flash = flash();
$q = $q ?? '';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<?php if (!empty($meta['description'])): ?>
<meta name="description" content="<?= e($meta['description']) ?>">
<?php endif; ?>
<?php if (is_test_site()): ?>
<meta name="robots" content="noindex, nofollow">
<?php elseif (!empty($meta['robots'])): ?>
<meta name="robots" content="<?= e($meta['robots']) ?>">
<?php endif; ?>
<?php if (!empty($meta['canonical'])): ?>
<link rel="canonical" href="<?= e($meta['canonical']) ?>">
<meta property="og:url" content="<?= e($meta['canonical']) ?>">
<?php endif; ?>
<meta property="og:site_name" content="<?= e($site) ?>">
<meta property="og:title" content="<?= e($meta['title'] ?? $site) ?>">
<meta property="og:type" content="<?= e($meta['og_type'] ?? 'website') ?>">
<?php if (!empty($meta['description'])): ?>
<meta property="og:description" content="<?= e($meta['description']) ?>">
<?php endif; ?>
<meta name="twitter:card" content="summary">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/style.css?v=26">
<?php if (!empty($meta['jsonld'])): ?>
<script type="application/ld+json"><?= json_encode($meta['jsonld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<?php if (is_test_site()): ?><div class="env-banner">Test site: data here is for testing only and may be wiped at any time.</div><?php endif; ?>
<header class="site-header">
  <div class="wrap header-inner">
    <a class="brand" href="/"><span class="brand-mark" aria-hidden="true">✓</span> <?= e($site) ?></a>
    <?php $canRead = $user || !auth_only(); ?>
    <?php if ($canRead): ?>
    <form class="header-search" action="/search" method="get" role="search">
      <label class="sr-only" for="hq">Search fixes</label>
      <input id="hq" type="search" name="q" value="<?= e($q) ?>" placeholder="Search fixes…" autocomplete="off">
    </form>
    <?php endif; ?>
    <nav class="nav">
      <?php if ($canRead): ?>
      <a href="/tags">Topics</a>
      <a href="/contributors">Contributors</a>
      <?php endif; ?>
      <?php if ($user): ?>
        <a href="/submit" class="btn btn-small">Share a fix</a>
        <?php $draftCount = count_user_drafts((int)$user['id']); ?>
        <a href="/my" class="nav-my"<?= $draftCount ? ' title="' . $draftCount . ' draft' . ($draftCount === 1 ? '' : 's') . ' waiting to be published"' : '' ?>>My fixes<?php if ($draftCount): ?><span class="nav-badge" aria-label="<?= $draftCount ?> draft<?= $draftCount === 1 ? '' : 's' ?> waiting"><?= $draftCount > 99 ? '99+' : $draftCount ?></span><?php endif; ?></a>
        <?php $unread = unread_message_count((int)$user['id']); ?>
        <a href="/messages" class="nav-my"<?= $unread ? ' title="' . $unread . ' unread message' . ($unread === 1 ? '' : 's') . '"' : '' ?>>Messages<?php if ($unread): ?><span class="nav-badge" aria-label="<?= $unread ?> unread"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?></a>
        <?php if ($user['is_admin']): ?>
          <?php $reviewCount = mod_open_count() + ($pendingUsers = pending_user_count()); ?>
          <details class="nav-menu">
            <summary class="nav-my"<?= $reviewCount ? ' title="' . $reviewCount . ' item' . ($reviewCount === 1 ? '' : 's') . ' to review"' : '' ?>>Admin<?php if ($reviewCount): ?><span class="nav-badge nav-badge-alert" aria-label="<?= $reviewCount ?> to review"><?= $reviewCount > 99 ? '99+' : $reviewCount ?></span><?php endif; ?></summary>
            <div class="nav-menu-list">
              <a href="/admin">Overview</a>
              <?php foreach (admin_pages() as [$path, $label]): ?><a href="<?= e($path) ?>"><?= e($label) ?><?= $path === '/admin/review' && $reviewCount - $pendingUsers ? ' (' . ($reviewCount - $pendingUsers) . ')' : '' ?><?= $path === '/admin/users' && $pendingUsers ? ' (' . $pendingUsers . ' waiting)' : '' ?></a><?php endforeach; ?>
            </div>
          </details>
        <?php endif; ?>
        <a href="/account" title="Account"><?= e($user['display_name']) ?></a>
        <form action="/logout" method="post" class="inline"><?= csrf_field() ?><button class="linklike">Log out</button></form>
      <?php else: ?>
        <a href="/about">About</a>
        <a href="/login">Log in</a>
        <?php if (allow_signup()): ?><a href="/signup" class="btn btn-small">Sign up</a><?php endif; ?>
      <?php endif; ?>
    </nav>
  </div>
</header>

<main id="main" class="wrap">
<?php if ($flash): ?><div class="flash" role="status"><?= e($flash) ?></div><?php endif; ?>
<?= $content ?>
</main>

<footer class="site-footer">
  <div class="wrap">
    <p><?= e($site) ?> · Solutions worked out in conversations with Claude or other AI Providers and confirmed by the person who asked. Always test on a non-production system first.</p>
    <p><a href="/about">About</a><?php if ($canRead): ?> · <a href="/tags">Topics</a><?php endif; ?><?php if (!auth_only()): ?> · <a href="/sitemap.xml">Sitemap</a><?php endif; ?></p>
  </div>
</footer>
<?php foreach (['/assets/site.js?v=5', ...($meta['scripts'] ?? [])] as $src): ?>
<script src="<?= e($src) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
