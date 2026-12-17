<?php
require_once __DIR__ . '/../../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var string $tab @var string $faView @var array<string, string> $tabs @var array<string, string> $gameTabs @var bool $paused @var array{status: string, message: string}|null $flash */
?>
<main class="mx-auto w-full max-w-6xl">
<header class="flex flex-wrap items-end justify-between gap-3">
<div>
<p class="eyebrow">DARTIQO FANTASY</p>
<h1>Fantasy Control Center</h1>
<p class="mt-1 text-sm text-zinc-400">GPT jen vyhledává a strukturuje údaje z povolených zdrojů. Ověření, body, ceny a odměny počítá backend. Uzamčená pravidla se nemění; každý zásah jde do auditu.</p>
</div>
<div class="flex flex-wrap gap-2">
<a class="btn-ghost" href="<?= e(url('/app/admin/tournaments')) ?>">Tournament Radar</a>
<a class="btn-ghost" href="<?= e(url('/app')) ?>"><?= dartiqo_i('back') ?>Zpět do aplikace</a>
</div>
</header>

<section class="panel mt-5">
<div class="flex flex-wrap items-center justify-between gap-3">
<p class="text-sm"><?= $paused ? '<span class="font-semibold text-amber-200">Automatizace je pozastavená</span> – CRON nic nezařadí ani nespustí. Ruční spuštění funguje.' : '<span class="font-semibold text-emerald-300">Automatizace běží</span> podle plánu úloh (<code>php scripts/fantasy-cron.php tick</code> každých 5 minut).' ?></p>
<div class="flex flex-wrap gap-2">
<?= fa_form('tick', tr_btn('Zařadit úlohy teď')) ?>
<?= $paused ? fa_form('resume', tr_btn('Spustit automatizaci', 'btn-primary h-9!')) : fa_form('pause', tr_btn('Pozastavit'), 'inline', 'Pozastavit automatický sběr dat?') ?>
</div>
</div>
</section>

<?php foreach (['Hra' => $gameTabs, 'Data a automatizace' => $tabs] as $faGroup => $faItems): ?>
<div class="mt-4 flex flex-wrap items-center gap-2">
<span class="w-36 shrink-0 text-[11px] font-semibold uppercase tracking-wider text-zinc-500"><?= e($faGroup) ?></span>
<nav class="seg overflow-x-auto" aria-label="<?= e($faGroup) ?>">
<?php foreach ($faItems as $faKey => $faLabel): ?>
<a class="<?= $faKey === $tab ? 'active' : '' ?>" href="<?= e(fa_url($faKey)) ?>"<?= $faKey === $tab ? ' aria-current="page"' : '' ?>><?= e($faLabel) ?></a>
<?php endforeach; ?>
</nav>
</div>
<?php endforeach; ?>

<?php if ($flash): ?>
<p class="mt-5 rounded-2xl px-4 py-3 text-sm <?= $flash['status'] === 'failed' ? 'bg-rose-500/10 text-rose-300' : 'bg-emerald-500/10 text-emerald-300' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>

<?php require __DIR__ . '/' . $faView . '.php'; ?>
</main>
