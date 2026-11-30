<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var array<string, mixed> $state */
/** @var array<string, mixed> $info */
$base = '/app/career/' . $state['career']['id'];
$pageTitle = 'Moje kariéra';
$pageLead = 'Trofeje, úspěchy, historie sezón, rivalové a všechny zprávy z tvého herního světa.';
$money = static fn (float $v): string => '£' . number_format($v, 0, ',', ' ');
$trophies = array_values(array_filter($info['achievements'], static fn ($a) => in_array($a['type'], ['title', 'major'], true)));
$milestones = array_values(array_filter($info['achievements'], static fn ($a) => !in_array($a['type'], ['title', 'major'], true)));
?>
<main class="mx-auto w-full max-w-6xl">
<?php require __DIR__ . '/_section_header.php'; ?>
<div class="grid gap-4 lg:grid-cols-12">
<section class="panel lg:col-span-7" aria-labelledby="trophies-title">
<p class="eyebrow">Vitrína</p><h2 class="mt-1" id="trophies-title">Trofeje</h2>
<?php if ($trophies === []): ?>
<p class="tile mt-4 p-5 text-sm text-zinc-400">Zatím žádný titul. První trofej čeká na regionálních turnajích.</p>
<?php else: ?>
<ul class="mt-4 grid gap-2 sm:grid-cols-2">
<?php foreach ($trophies as $t): ?>
<li class="flex items-center gap-3 rounded-2xl <?= $t['type'] === 'major' ? 'bg-accent text-black' : 'tile' ?> p-3"><?= dartiqo_i('trophy', 'size-5 shrink-0') ?><span class="min-w-0"><strong class="block truncate text-sm"><?= e(preg_replace('/^Titul: /', '', $t['title'])) ?></strong><small class="block text-xs opacity-70"><?= e(career_date($t['date'], false)) ?></small></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<h3 class="mt-6 text-sm font-semibold">Úspěchy</h3>
<ul class="mt-2 grid gap-1.5 text-sm">
<?php foreach ($milestones as $m): ?>
<li class="flex justify-between gap-3"><span><?= e($m['title']) ?><?= $m['detail'] ? ' <small class="text-zinc-500">' . e($m['detail']) . '</small>' : '' ?></span><span class="shrink-0 text-xs text-zinc-500"><?= e(career_date($m['date'], false)) ?></span></li>
<?php endforeach; ?>
<?php if ($milestones === []): ?><li class="text-zinc-500">Zatím žádné.</li><?php endif; ?>
</ul>
</section>
<section class="panel lg:col-span-5" aria-labelledby="rivals-title">
<p class="eyebrow">Rivalové</p><h2 class="mt-1" id="rivals-title">Nejčastější soupeři</h2>
<ul class="mt-4 grid gap-2">
<?php foreach ($info['rivals'] as $r): ?>
<li><a class="tile flex items-center gap-3 px-3 py-2.5 text-sm hover:bg-white/[.06]" href="<?= e(url($base . '/players/' . $r['player']['id'])) ?>"><span class="min-w-0 flex-1 truncate"><?= e($r['player']['name']) ?></span><span class="num"><?= (int) $r['won'] ?>:<?= (int) ($r['played'] - $r['won']) ?></span></a></li>
<?php endforeach; ?>
<?php if ($info['rivals'] === []): ?><li class="text-sm text-zinc-400">Rivality vzniknou po opakovaných zápasech se stejným soupeřem.</li><?php endif; ?>
</ul>
</section>
<section class="panel lg:col-span-12" aria-labelledby="history-title">
<p class="eyebrow">Historie</p><h2 class="mt-1" id="history-title">Sezóny</h2>
<?php if ($info['history'] === []): ?>
<p class="tile mt-4 p-5 text-sm text-zinc-400">První sezóna ještě běží. Shrnutí vznikne na jejím konci.</p>
<?php else: ?>
<div class="mt-4 overflow-x-auto">
<table class="w-full min-w-[560px] text-left text-sm [&_td]:py-2 [&_td]:pr-4 [&_th]:pb-2 [&_th]:pr-4 [&_th]:text-xs [&_th]:font-medium [&_th]:text-zinc-500">
<thead><tr><th>Sezóna</th><th>Zápasy</th><th>Ø</th><th>Tituly</th><th>Prize money</th><th>PDC OoM</th><th>Tour Card</th></tr></thead>
<tbody class="divide-y divide-white/[.06]">
<?php foreach ($info['history'] as $h): ?>
<tr><td class="num"><?= (int) $h['season'] ?></td><td><?= (int) $h['won'] ?>–<?= (int) ($h['matches'] - $h['won']) ?></td><td class="num"><?= $h['average'] !== null ? number_format($h['average'], 1, ',', '') : '–' ?></td><td><?= (int) $h['titles'] ?></td><td class="num"><?= e($money((float) $h['prize_money'])) ?></td><td><?= isset($h['rankings']['pdc_order_of_merit']) ? '#' . (int) $h['rankings']['pdc_order_of_merit']['position'] : '–' ?></td><td><?= $h['tour_card_until'] ? 'do ' . (int) $h['tour_card_until'] : 'ne' ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</section>
<section class="panel lg:col-span-12" aria-labelledby="allnews-title">
<p class="eyebrow">Zprávy</p><h2 class="mt-1" id="allnews-title">Co se ve světě dělo</h2>
<ul class="mt-4 grid gap-2 md:grid-cols-2">
<?php foreach ($info['news'] as $n): ?>
<li class="tile p-3 <?= $n['about_user'] ? 'ring-accent/25!' : '' ?>"><small class="block text-[11px] text-zinc-500"><?= e(career_date($n['date'], false)) ?></small><strong class="block text-sm <?= $n['importance'] >= 3 ? 'text-accent' : '' ?>"><?= e($n['title']) ?></strong><?php if ($n['body']): ?><span class="mt-0.5 block text-xs text-zinc-400"><?= e($n['body']) ?></span><?php endif; ?></li>
<?php endforeach; ?>
</ul>
</section>
</div>
</main>
