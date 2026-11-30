<?php
/** @var array<string, mixed> $state */
/** @var string $pageTitle */
$c = $state['career'];
$today = (string) $c['current_game_date'];
?>
<header class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
<div class="min-w-0">
<a class="link-accent" href="<?= e(url('/app/career/' . $c['id'])) ?>"><?= dartiqo_i('back') ?><?= e($c['name']) ?></a>
<h1 class="mt-3 truncate"><?= e($pageTitle) ?></h1>
<?php if (!empty($pageLead)): ?><p class="mt-1 max-w-2xl text-sm text-zinc-400"><?= e($pageLead) ?></p><?php endif; ?>
</div>
<span class="pill shrink-0"><?= dartiqo_i('clock') ?><span>Herní den <?= e(career_date($today)) ?></span></span>
</header>
<?php require __DIR__ . '/_nav.php'; ?>
