<?php
/** @var array<string, mixed> $stats */
$s = $stats;
$periods = ['24h' => '24 hodin', '7d' => '7 dní', '30d' => '30 dní', '90d' => '90 dní'];
$maxCat = max([1, ...array_column($s['categories'], 'count')]);
?>
<section class="mt-6 flex flex-wrap items-center justify-between gap-3">
<h2 class="text-lg">Přehled za <?= e($periods[$s['period']]) ?></h2>
<nav class="seg" aria-label="Období">
<?php foreach ($periods as $key => $label): ?>
<a class="<?= $key === $s['period'] ? 'active' : '' ?>" href="<?= e(tsc_url('overview', ['period' => $key])) ?>"><?= e($label) ?></a>
<?php endforeach; ?>
</nav>
</section>

<dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
<?= tsc_stat('Zkontrolováno', (string) $s['total'], 'nové kontroly v období') ?>
<?= tsc_stat('Schváleno', (string) $s['approved'], '', 'text-emerald-300') ?>
<?= tsc_stat('Zamítnuto', (string) $s['rejected'], $s['removed'] > 0 ? 'a ' . $s['removed'] . ' odstraněno' : '', 'text-rose-300') ?>
<?= tsc_stat('Kritická upozornění', (string) $s['critical'], $s['critical_open'] > 0 ? $s['critical_open'] . ' stále otevřených' : 'v období', $s['critical'] > 0 ? 'text-rose-300' : '') ?>
<?= tsc_stat('Automaticky schváleno', $s['auto_rate'] === null ? '–' : number_format((float) $s['auto_rate'], 1, ',', '') . ' %', $s['auto_decided'] > 0 ? $s['auto_approved'] . ' z ' . $s['auto_decided'] . ' automatických rozhodnutí' . ($s['auto_precision'] !== null ? ', ' . number_format((float) $s['auto_precision'], 1, ',', '') . ' % bez pozdějšího zásahu' : '') : 'zatím žádné automatické rozhodnutí') ?>
<?= tsc_stat('Průměrná doba kontroly', $s['avg_ms'] === null ? '–' : ($s['avg_ms'] >= 1000 ? number_format($s['avg_ms'] / 1000, 1, ',', ' ') . ' s' : $s['avg_ms'] . ' ms'), $s['max_ms'] !== null ? 'nejdéle ' . ($s['max_ms'] >= 1000 ? number_format($s['max_ms'] / 1000, 1, ',', ' ') . ' s' : $s['max_ms'] . ' ms') : '') ?>
</dl>

<h2 class="mt-8 text-lg">Teď čeká</h2>
<dl class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
<a class="contents" href="<?= e(tsc_url('queue', ['state' => ['PENDING', 'SCANNING', 'ERROR']])) ?>"><?= tsc_stat('Ve zpracování', (string) $s['pending'], $s['failed'] > 0 ? $s['failed'] . ' s chybou' : 'PENDING, SCANNING, ERROR', $s['failed'] > 0 ? 'text-orange-300' : '') ?></a>
<a class="contents" href="<?= e(tsc_url('queue', ['state' => ['UNDER_REVIEW']])) ?>"><?= tsc_stat('Ruční kontrola', (string) $s['review'], '', $s['review'] > 0 ? 'text-amber-200' : '') ?></a>
<a class="contents" href="<?= e(tsc_url('appeals')) ?>"><?= tsc_stat('Odvolání', (string) $s['appeals_pending'], $s['appealed'] . ' obsahů ve stavu APPEALED') ?></a>
<a class="contents" href="<?= e(tsc_url('reports')) ?>"><?= tsc_stat('Otevřené reporty', (string) $s['reports_open']) ?></a>
<?= tsc_stat('Aktivní omezení', (string) $s['restrictions'], 'sankce hráčů, které teď platí') ?>
<?= tsc_stat('Kritické otevřené', (string) $s['critical_open'], '', $s['critical_open'] > 0 ? 'text-rose-300' : '') ?>
</dl>

<section class="panel mt-6">
<div class="flex flex-wrap items-center justify-between gap-3">
<h2 class="text-lg">Výsledky v čase</h2>
<p class="flex flex-wrap gap-4 text-xs text-zinc-400">
<span class="inline-flex items-center gap-1.5"><i class="size-2.5 rounded-full bg-[#34d399]"></i>schváleno</span>
<span class="inline-flex items-center gap-1.5"><i class="size-2.5 rounded-full bg-[#fbbf24]"></i>ke kontrole / odvolání</span>
<span class="inline-flex items-center gap-1.5"><i class="size-2.5 rounded-full bg-[#fb7185]"></i>zamítnuto / odstraněno</span>
</p>
</div>
<p class="mt-1 text-xs text-zinc-500">Podle data vzniku kontroly a jejího aktuálního stavu (<?= $s['period'] === '24h' ? 'po hodinách' : 'po dnech' ?>).</p>
<div class="mt-4 text-zinc-400"><?= tsc_chart($s['series']) ?></div>
</section>

<section class="mt-4 grid gap-4 lg:grid-cols-2">
<div class="panel">
<h2 class="text-lg">Podle kategorie</h2>
<?php if ($s['categories'] === []): ?>
<p class="mt-3 text-sm text-zinc-400">V tomto období kontrola nic nezachytila.</p>
<?php else: ?>
<ul class="mt-4 grid gap-2 text-sm">
<?php foreach (array_slice($s['categories'], 0, 15) as $c): ?>
<li class="grid grid-cols-[minmax(0,12rem)_minmax(0,1fr)_3rem] items-center gap-3">
<code class="truncate text-xs"><?= e($c['category']) ?></code>
<span class="meter"><i class="bg-rose-400" style="width:<?= round($c['count'] / $maxCat * 100, 1) ?>%"></i></span>
<span class="num text-right"><?= (int) $c['count'] ?></span>
</li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
<div class="panel">
<h2 class="text-lg">Podle druhu obsahu</h2>
<?php if ($s['types'] === []): ?>
<p class="mt-3 text-sm text-zinc-400">V tomto období nevznikla žádná kontrola.</p>
<?php else: ?>
<div class="mt-4 overflow-x-auto">
<table class="w-full text-left text-sm [&_td]:py-2 [&_td]:pr-3 [&_th]:pb-2 [&_th]:pr-3 [&_th]:text-xs [&_th]:font-medium [&_th]:text-zinc-500">
<thead><tr><th>Druh</th><th>Celkem</th><th>Schváleno</th><th>Kontrola</th><th>Zamítnuto</th><th>Čeká</th></tr></thead>
<tbody class="divide-y divide-white/[.06]">
<?php foreach ($s['types'] as $t): ?>
<tr><td><?= e(tsc_type((string) $t['content_type'])) ?></td><td class="num"><?= (int) $t['total'] ?></td><td class="text-emerald-300"><?= (int) $t['approved'] ?></td><td class="text-amber-200"><?= (int) $t['review'] ?></td><td class="text-rose-300"><?= (int) $t['rejected'] ?></td><td><?= (int) $t['pending'] ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</div>
</section>
