<?php /** @var array $tag @var array $fixes @var int $total @var string $pager */ ?>
<h1><?= e($tag['name']) ?> fixes</h1>
<p class="result-count"><?= $total ?> fix<?= $total === 1 ? '' : 'es' ?> tagged <strong><?= e($tag['name']) ?></strong></p>
<?php require __DIR__ . '/_fix_list.php'; ?>
<?= $pager ?>
