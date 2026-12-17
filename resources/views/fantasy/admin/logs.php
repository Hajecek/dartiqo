<?php /** @var list<array<string, mixed>> $imports @var list<array<string, mixed>> $usage @var list<array<string, mixed>> $logs @var list<array<string, mixed>> $cron @var list<array<string, mixed>> $audit @var array<string, mixed>|null $cache */ ?>
<section class="panel mt-6 overflow-x-auto">
<div class="flex flex-wrap items-center justify-between gap-2"><h2 class="text-lg">Importy</h2>
<div class="flex gap-2"><span class="text-xs text-zinc-500">Cache: <?= (int) ($cache['n'] ?? 0) ?> platných odpovědí, <?= (int) ($cache['hits'] ?? 0) ?> ušetřených volání</span><?= fa_form('cache_clear', tr_btn('Vymazat cache', 'btn-ghost h-8!'), 'inline', 'Vymazat cache odpovědí? Další dotazy se znovu zaplatí.') ?><?= fa_form('reverify', tr_btn('Přepočítat ověření', 'btn-ghost h-8!'), 'inline', 'Přepočítat ověření všech zápasů podle aktuálních zdrojů a feed skupin? (neplacené)') ?></div></div>
<table class="mt-3 <?= tr_table_class() ?> min-w-[980px]">
<tr><th>#</th><th>Druh</th><th>Stav</th><th>Záznamy (nové / upr. / odm.)</th><th>Poznámka</th><th>Čas</th></tr>
<?php foreach ($imports as $i): ?>
<tr><td class="num text-xs"><?= (int) $i['id'] ?></td><td class="text-xs"><?= e($i['kind']) ?><div class="text-zinc-500"><?= e((string) $i['provider']) ?> · <?= e((string) $i['model']) ?></div></td><td><?= fa_badge($i['status']) ?></td>
<td class="num text-xs"><?= (int) $i['records_seen'] ?> (<?= (int) $i['records_created'] ?> / <?= (int) $i['records_updated'] ?> / <?= (int) $i['records_rejected'] ?>)</td>
<td class="max-w-[420px] text-[11px] text-zinc-400"><?= e(mb_strimwidth((string) $i['notes'], 0, 160, '…')) ?><?= $i['error'] ? '<div class="text-rose-300">' . e(mb_strimwidth((string) $i['error'], 0, 200, '…')) . '</div>' : '' ?></td>
<td class="text-xs"><?= e(tr_ago($i['started_at'])) ?></td></tr>
<?php endforeach; ?>
</table>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Spotřeba OpenAI (30 dní)</h2>
<table class="mt-3 <?= tr_table_class() ?> min-w-[760px]">
<tr><th>Den</th><th>Operace</th><th>Model</th><th>Volání</th><th>Tokeny in / out</th><th>Web search</th><th>Cena</th><th>Chyby</th></tr>
<?php foreach ($usage as $u): ?>
<tr><td class="text-xs"><?= e($u['d']) ?></td><td class="text-xs"><?= e($u['operation']) ?></td><td class="text-xs"><?= e((string) $u['model']) ?></td><td class="num"><?= (int) $u['req'] ?></td><td class="num text-xs"><?= number_format((int) $u['i'], 0, '.', ' ') ?> / <?= number_format((int) $u['o'], 0, '.', ' ') ?></td><td class="num"><?= (int) $u['w'] ?></td><td class="num"><?= tr_usd((float) $u['cost']) ?></td><td class="num"><?= (int) $u['errors'] ?></td></tr>
<?php endforeach; ?>
</table>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Log úloh a CRON</h2>
<ul class="mt-2 space-y-1 text-xs">
<?php foreach ($cron as $c): ?><li><?= fa_badge($c['status']) ?> <?= e($c['process']) ?> · <?= e(tr_ago($c['started_at'])) ?> · <?= (int) $c['items'] ?> úloh <span class="text-zinc-500"><?= e(mb_strimwidth((string) $c['message'], 0, 160, '…')) ?></span></li><?php endforeach; ?>
</ul>
<ul class="mt-3 space-y-1 text-xs">
<?php foreach ($logs as $l): ?><li><?= fa_badge($l['level']) ?> <?= $l['job_id'] ? '#' . (int) $l['job_id'] : '' ?> <?= e($l['message']) ?> <span class="text-zinc-500"><?= e(tr_ago($l['created_at'])) ?></span></li><?php endforeach; ?>
</ul>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Audit</h2>
<ul class="mt-2 space-y-1 text-xs">
<?php foreach ($audit as $a): ?><li><b><?= e($a['action']) ?></b> <?= e($a['entity_type']) ?><?= $a['entity_id'] ? ' #' . (int) $a['entity_id'] : '' ?> · <?= e($a['actor_type']) ?> <?= $a['actor_user_id'] ? '#' . (int) $a['actor_user_id'] : '' ?> · <?= e(tr_ago($a['created_at'])) ?> <span class="text-zinc-500"><?= e(mb_strimwidth((string) $a['after_json'], 0, 140, '…')) ?></span></li><?php endforeach; ?>
</ul>
</section>
