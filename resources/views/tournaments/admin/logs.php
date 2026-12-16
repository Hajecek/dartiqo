<?php /** @var list<array<string, mixed>> $runs @var list<array<string, mixed>> $failedItems @var list<array<string, mixed>> $imports @var list<array<string, mixed>> $usage @var list<array<string, mixed>> $audit @var array<string, float> $estimate */
$jobLabels = \App\Tournaments\Radar\JobRunner::JOBS; ?>
<section class="panel mt-6 overflow-x-auto">
<h2 class="text-lg">Spotřeba API (30 dní)</h2>
<p class="mt-1 text-xs text-zinc-500">Skutečné tokeny a web search volání z odpovědí API, cena podle nastavených cen modelů. Průměr 7 dní <?= e(tr_usd($estimate['avgDaily'])) ?>/den, plán podle nastavení <?= e(tr_usd($estimate['plannedDaily'])) ?>/den, odhad měsíce <?= e(tr_usd($estimate['monthProjection'])) ?>.</p>
<table class="mt-3 <?= tr_table_class() ?> min-w-[860px]"><tr><th>Den</th><th>Provider</th><th>Model</th><th>Požadavky</th><th>Vstup / cache / výstup</th><th>Web search</th><th>Chyby</th><th>Cena</th></tr>
<?php foreach ($usage as $u): ?>
<tr><td class="text-xs"><?= e($u['d']) ?></td><td class="text-xs"><?= e($u['provider']) ?></td><td class="text-xs"><?= e((string) $u['model']) ?></td><td class="num"><?= (int) $u['req'] ?></td><td class="num text-xs"><?= number_format((int) $u['i'], 0, ',', ' ') ?> / <?= number_format((int) $u['ca'], 0, ',', ' ') ?> / <?= number_format((int) $u['o'], 0, ',', ' ') ?></td><td class="num"><?= (int) $u['w'] ?></td><td class="num"><?= (int) $u['errors'] ?></td><td class="num"><?= e(tr_usd((float) $u['cost'])) ?></td></tr>
<?php endforeach; ?></table>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Běhy úloh</h2>
<table class="mt-3 <?= tr_table_class() ?> min-w-[900px]"><tr><th>#</th><th>Úloha</th><th>Spuštění</th><th>Stav</th><th>Začátek / konec</th><th>Výsledek</th></tr>
<?php foreach ($runs as $r): ?>
<tr><td class="num text-zinc-500"><?= (int) $r['id'] ?></td><td><?= e($jobLabels[$r['job']]['label'] ?? $r['job']) ?></td><td class="text-xs"><?= e($r['trigger_type']) ?><?= $r['triggered_by'] ? ' #' . (int) $r['triggered_by'] : '' ?></td><td><?= tr_status((string) $r['status']) ?></td>
<td class="text-xs text-zinc-400"><?= e((string) $r['started_at']) ?><br><?= e((string) $r['finished_at']) ?></td><td class="max-w-[440px] text-xs text-zinc-400"><?= e(mb_strimwidth((string) ($r['last_error'] ?? $r['result']), 0, 300, '…')) ?></td></tr>
<?php endforeach; ?></table>
</section>

<section class="panel mt-4 overflow-x-auto">
<div class="flex items-center justify-between gap-3"><h2 class="text-lg">Fronta (čekající a selhané položky)</h2><?= tr_form('queue_retry', tr_btn('Zkusit selhané znovu')) ?></div>
<table class="mt-3 <?= tr_table_class() ?> min-w-[800px]"><tr><th>#</th><th>Typ</th><th>Stav</th><th>Pokusy</th><th>Další pokus</th><th>Položka / chyba</th></tr>
<?php foreach ($failedItems as $i): $pl = json_decode((string) $i['payload'], true) ?: []; ?>
<tr><td class="num text-zinc-500"><?= (int) $i['id'] ?></td><td class="text-xs"><?= e($i['job']) ?></td><td><?= tr_status((string) $i['status']) ?></td><td class="num"><?= (int) $i['attempts'] ?>/<?= (int) $i['max_attempts'] ?></td><td class="text-xs"><?= e((string) $i['next_attempt_at']) ?></td>
<td class="max-w-[420px] text-xs"><?= isset($pl['url']) ? tr_link((string) $pl['url'], 60) : e(mb_strimwidth(json_encode($pl, JSON_UNESCAPED_UNICODE) ?: '', 0, 100, '…')) ?><div class="text-rose-300"><?= e(mb_strimwidth((string) $i['last_error'], 0, 200, '…')) ?></div></td></tr>
<?php endforeach; ?></table>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Import log</h2>
<table class="mt-3 <?= tr_table_class() ?> min-w-[900px]"><tr><th>Kdy</th><th>Provider</th><th>Výsledek</th><th>Turnaj</th><th>Zdroj</th><th>Zpráva</th></tr>
<?php foreach ($imports as $i): ?>
<tr><td class="text-xs text-zinc-400"><?= e(tr_ago($i['created_at'])) ?></td><td class="text-xs"><?= e($i['provider']) ?></td><td class="text-xs font-semibold <?= in_array($i['outcome'], ['failed', 'rejected'], true) ? 'text-rose-300' : ($i['outcome'] === 'created' ? 'text-emerald-300' : '') ?>"><?= e($i['outcome']) ?></td>
<td class="text-xs"><?= $i['tournament_id'] ? '<a class="hover:underline" href="' . e(url('/app/admin/tournaments/t/' . (int) $i['tournament_id'])) . '">#' . (int) $i['tournament_id'] . '</a>' : '–' ?></td><td class="text-xs"><?= tr_link($i['url'], 36) ?></td><td class="max-w-[360px] text-xs text-zinc-400"><?= e(mb_strimwidth((string) $i['message'], 0, 200, '…')) ?></td></tr>
<?php endforeach; ?></table>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Audit</h2>
<table class="mt-3 <?= tr_table_class() ?>"><tr><th>Kdy</th><th>Kdo</th><th>Akce</th><th>Předmět</th><th>Detail</th></tr>
<?php foreach ($audit as $a): ?>
<tr><td class="text-xs text-zinc-400"><?= e(tr_ago($a['created_at'])) ?></td><td class="text-xs"><?= $a['actor_id'] ? '#' . (int) $a['actor_id'] : 'systém' ?></td><td class="text-xs"><?= e($a['action']) ?></td><td class="text-xs"><?= e($a['subject_type'] . ' ' . $a['subject_id']) ?></td><td class="max-w-[380px] text-xs text-zinc-400"><?= e(mb_strimwidth((string) $a['detail'], 0, 160, '…')) ?></td></tr>
<?php endforeach; ?></table>
</section>
