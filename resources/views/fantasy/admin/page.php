<?php
require_once __DIR__ . '/../../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var string $tab @var string $faView @var array<string, string> $tabs @var bool $paused @var array{status: string, message: string}|null $flash */
?>
<main class="mx-auto w-full max-w-6xl">
<header class="flex flex-wrap items-end justify-between gap-3">
<div>
<p class="eyebrow">DARTIQO FANTASY</p>
<h1>Datové zdroje a automatický engine</h1>
<p class="mt-1 text-sm text-zinc-400">GPT jen vyhledává a strukturuje údaje z povolených zdrojů. Ověření, body, ceny a odměny počítá backend. Každý zásah jde do auditu.</p>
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

<nav class="seg mt-5 overflow-x-auto" aria-label="Sekce Fantasy dat">
<?php foreach ($tabs as $key => $label): ?>
<a class="<?= $key === $tab ? 'active' : '' ?>" href="<?= e(fa_url($key)) ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
</nav>

<?php if ($flash): ?>
<p class="mt-5 rounded-2xl px-4 py-3 text-sm <?= $flash['status'] === 'failed' ? 'bg-rose-500/10 text-rose-300' : 'bg-emerald-500/10 text-emerald-300' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>

<?php require __DIR__ . '/' . $faView . '.php'; ?>
</main>
