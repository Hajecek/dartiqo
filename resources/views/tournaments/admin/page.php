<?php
require_once __DIR__ . '/../../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var string $tab @var string $radarView @var array<string, string> $tabs @var bool $paused @var array{status: string, message: string}|null $flash */
$jobs = [
    'ai_discovery' => 'Run AI Discovery', 'facebook_discovery' => 'Scan Facebook', 'known_sources' => 'Scan Known Sources',
    'verification' => 'Verify Tournaments', 'find_duplicates' => 'Find Duplicates', 'process_queue' => 'Process Queue',
    'refresh_sources' => 'Refresh Sources', 'maintenance' => 'Maintenance',
];
?>
<main class="mx-auto w-full max-w-6xl">
<header class="flex flex-wrap items-end justify-between gap-3">
<div>
<p class="eyebrow">DartRadar AI</p>
<h1>Tournament Radar Control Center</h1>
<p class="mt-1 text-sm text-zinc-400">Automatické vyhledávání reálných turnajů, ověřování, zdroje a náklady. Každý zásah se zapisuje do auditu.</p>
</div>
<div class="flex flex-wrap gap-2">
<a class="btn-ghost" href="<?= e(url('/app/admin/safety')) ?>">Trust &amp; Safety</a>
<a class="btn-ghost" href="<?= e(url('/app')) ?>"><?= dartiqo_i('back') ?>Zpět do aplikace</a>
</div>
</header>

<section class="panel mt-5">
<div class="flex flex-wrap items-center justify-between gap-3">
<p class="text-sm"><?= $paused ? '<span class="font-semibold text-amber-200">Radar je pozastavený</span> – automatické CRON úlohy (kromě údržby) neběží. Ruční spuštění funguje.' : '<span class="font-semibold text-emerald-300">Radar běží</span> podle harmonogramu.' ?></p>
<?= $paused ? tr_form('resume', tr_btn('Resume Radar', 'btn-primary h-9!')) : tr_form('pause', tr_btn('Pause Radar'), 'inline', 'Pozastavit automatické úlohy radaru?') ?>
</div>
<div class="mt-3 flex flex-wrap gap-2">
<?php foreach ($jobs as $job => $label): ?>
<?= tr_form('job', tr_hidden(['job' => $job]) . tr_btn($label), 'inline', in_array($job, ['ai_discovery', 'facebook_discovery'], true) ? 'Spustit ' . $label . '? Volání OpenAI web search je placené (hlídá ho denní rozpočet).' : null) ?>
<?php endforeach; ?>
</div>
</section>

<nav class="seg mt-5 overflow-x-auto" aria-label="Sekce Control Center">
<?php foreach ($tabs as $key => $label): ?>
<a class="<?= $key === $tab ? 'active' : '' ?>" href="<?= e(tr_url($key)) ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
</nav>

<?php if ($flash): ?>
<p class="mt-5 rounded-2xl px-4 py-3 text-sm <?= $flash['status'] === 'failed' ? 'bg-rose-500/10 text-rose-300' : 'bg-emerald-500/10 text-emerald-300' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>

<?php require __DIR__ . '/' . $radarView . '.php'; ?>
</main>
