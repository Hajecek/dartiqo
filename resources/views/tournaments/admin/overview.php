<?php
/** @var array<string, mixed> $d */
$st = $d['statuses'];
$visible = ($st['published'] ?? 0) + ($st['updated'] ?? 0) + ($st['postponed'] ?? 0);
$jobLabels = \App\Tournaments\Radar\JobRunner::JOBS;
?>
<?php if (!$d['openAiConfigured']): ?>
<p class="mt-5 rounded-2xl bg-amber-500/10 px-4 py-3 text-sm text-amber-200">OPENAI_API_KEY není na serveru nastavený – AI Discovery, Facebook Discovery, AI extrakce, Poster Scan a Finder jsou vypnuté. Známé zdroje se strukturovanými daty (JSON-LD, iCal) fungují dál.</p>
<?php endif; ?>
<dl class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
<?= tr_stat('Turnajů celkem', (string) $d['total'], 'bez testovacích') ?>
<?= tr_stat('Viditelné hráčům', (string) $visible, ($st['cancelled'] ?? 0) . ' zrušených', 'text-emerald-300') ?>
<?= tr_stat('Nalezeno dnes', (string) $d['foundToday']) ?>
<?= tr_stat('Příštích 30 dní', (string) $d['upcoming30'], 'publikované turnaje') ?>
<a class="contents" href="<?= e(tr_url('review')) ?>"><?= tr_stat('Ke kontrole', (string) ($st['pending_review'] ?? 0), $d['openDuplicates'] . ' duplicit, ' . $d['openConflicts'] . ' konfliktů', ($st['pending_review'] ?? 0) > 0 ? 'text-amber-200' : '') ?></a>
<?= tr_stat('Chyby za 24 h', (string) $d['errors24h'], 'importy a běhy úloh', $d['errors24h'] > 0 ? 'text-rose-300' : '') ?>
</dl>
<dl class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
<?= tr_stat('Náklady dnes', tr_usd($d['costToday']['cost']), 'limit ' . tr_usd($d['budget']['daily']) . ' · web search ' . $d['costToday']['web'] . '/' . $d['budget']['webSearch']) ?>
<?= tr_stat('Náklady za měsíc', tr_usd($d['costMonth']['cost']), 'limit ' . tr_usd($d['budget']['monthly'])) ?>
<?= tr_stat('Odhad na měsíc', tr_usd($d['estimate']['monthProjection']), 'průměr 7 dní ' . tr_usd($d['estimate']['avgDaily']) . '/den') ?>
<?= tr_stat('Aktivní zdroje', (string) ($d['sources']['active'] ?? 0), ($d['sources']['pending'] ?? 0) . ' čeká, ' . (($d['sources']['failed'] ?? 0) + ($d['sources']['blocked'] ?? 0)) . ' nefunkčních') ?>
<?= tr_stat('Fronta', (string) $d['queue']['queued'], $d['queue']['failed'] . ' selhalo, ' . $d['queue']['running'] . ' běží', $d['queue']['failed'] > 0 ? 'text-orange-300' : '') ?>
<a class="contents" href="<?= e(tr_url('claims')) ?>"><?= tr_stat('Žádosti organizátorů', (string) $d['pendingClaims'], $d['openReports'] . ' hlášení od hráčů') ?></a>
</dl>

<div class="mt-6 grid gap-4 lg:grid-cols-2">
<section class="panel">
<h2 class="text-lg">Harmonogram</h2>
<p class="mt-1 text-xs text-zinc-500">Poslední úspěšný běh: <?= e(tr_ago($d['lastSuccess'])) ?>. Časy se mění v Nastavení.</p>
<table class="mt-3 <?= tr_table_class() ?>">
<tr><th>Úloha</th><th>Další běh</th></tr>
<?php foreach ($d['nextRuns'] as $job => $at): ?>
<tr><td><?= e($jobLabels[$job]['label'] ?? $job) ?></td><td class="num"><?= e(date('j. n. H:i', strtotime($at))) ?></td></tr>
<?php endforeach; ?>
</table>
</section>
<section class="panel">
<h2 class="text-lg">Turnaje podle typu a země</h2>
<p class="mt-1 text-xs text-zinc-500">Nadcházející publikované.</p>
<div class="mt-3 flex flex-wrap gap-2"><?php foreach ($d['byType'] as $t => $n): ?><span class="tile px-3 py-2 text-sm"><?= tr_type($t) ?> <b class="num ml-1"><?= (int) $n ?></b></span><?php endforeach; ?></div>
<div class="mt-3 flex flex-wrap gap-2"><?php foreach ($d['byCountry'] as $c => $n): ?><span class="tile px-3 py-2 text-sm"><?= e($c) ?> <b class="num ml-1"><?= (int) $n ?></b></span><?php endforeach; ?></div>
<h3 class="mt-5 text-sm font-semibold">Providery</h3>
<ul class="mt-2 grid gap-1 text-sm">
<?php foreach ($d['providers'] as $p): ?>
<li class="flex items-center justify-between gap-3"><span><?= e($p['label']) ?><?= $p['paid'] ? ' <span class="text-[11px] text-zinc-500">placený</span>' : '' ?></span>
<span class="text-xs <?= $p['enabled'] && $p['usable'] ? 'text-emerald-300' : 'text-zinc-500' ?>"><?= $p['enabled'] ? ($p['usable'] ? 'zapnuto' : e('nedostupné: ' . (string) $p['reason'])) : 'vypnuto' ?></span></li>
<?php endforeach; ?>
</ul>
</section>
</div>

<section class="panel mt-4">
<h2 class="text-lg">Poslední běhy</h2>
<div class="mt-3 overflow-x-auto"><table class="<?= tr_table_class() ?> min-w-[760px]">
<tr><th>#</th><th>Úloha</th><th>Spuštění</th><th>Stav</th><th>Začátek</th><th>Výsledek</th></tr>
<?php foreach ($d['lastRuns'] as $r): $res = json_decode((string) $r['result'], true) ?: []; ?>
<tr><td class="num text-zinc-500"><?= (int) $r['id'] ?></td><td><?= e($jobLabels[$r['job']]['label'] ?? $r['job']) ?></td><td class="text-xs text-zinc-400"><?= e($r['trigger_type']) ?></td><td><?= tr_status((string) $r['status']) ?></td>
<td class="text-xs text-zinc-400"><?= e(tr_ago($r['started_at'])) ?></td><td class="max-w-[420px] text-xs text-zinc-400"><?= e(mb_strimwidth((string) ($r['last_error'] ?? json_encode($res, JSON_UNESCAPED_UNICODE)), 0, 220, '…')) ?></td></tr>
<?php endforeach; ?>
</table></div>
</section>
