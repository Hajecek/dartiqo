<?php
/** @var list<array<string, mixed>> $pending @var list<array<string, mixed>> $duplicates @var list<array<string, mixed>> $conflicts @var list<array<string, mixed>> $reports */
?>
<section class="panel mt-6 overflow-x-auto">
<h2 class="text-lg">Čeká na schválení (<?= count($pending) ?>)</h2>
<p class="mt-1 text-xs text-zinc-500">Nízká jistota AI, chybějící údaje, návrhy hráčů a skeny plakátů. Turnaj bez data, místa nebo zdroje nejde publikovat.</p>
<table class="mt-3 <?= tr_table_class() ?> min-w-[860px]"><tr><th>Turnaj</th><th>Termín</th><th>Místo</th><th>Typ</th><th>Zdroj</th><th></th></tr>
<?php foreach ($pending as $t): ?>
<tr><td><a class="font-semibold hover:underline" href="<?= e(url('/app/admin/tournaments/t/' . (int) $t['id'])) ?>"><?= e($t['title']) ?></a><div class="text-[11px] text-zinc-500"><?= e((string) $t['status_reason']) ?> · <?= e($t['import_method']) ?></div></td>
<td class="whitespace-nowrap"><?= tr_date($t['start_date'], $t['start_time']) ?></td><td><?= e((string) ($t['city'] ?? '–')) ?></td><td><?= tr_type((string) $t['dart_type']) ?></td><td><?= tr_link($t['primary_source_url'], 34) ?></td>
<td class="whitespace-nowrap"><?= tr_form('status', tr_hidden(['id' => (int) $t['id'], 'status' => 'published']) . tr_btn('Publikovat', 'btn-primary h-8!')) ?> <?= tr_form('status', tr_hidden(['id' => (int) $t['id'], 'status' => 'rejected']) . tr_btn('Zamítnout', 'btn-ghost h-8!')) ?></td></tr>
<?php endforeach; ?></table>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Možné duplicity (<?= count($duplicates) ?>)</h2>
<table class="mt-3 <?= tr_table_class() ?> min-w-[900px]"><tr><th>A</th><th>B</th><th>Skóre</th><th></th></tr>
<?php foreach ($duplicates as $d): $reasons = json_decode((string) $d['reasons'], true) ?: []; ?>
<tr><?php foreach (['a' => (int) $d['tournament_id'], 'b' => (int) $d['other_id']] as $k => $tid): ?>
<td><a class="hover:underline" href="<?= e(url('/app/admin/tournaments/t/' . $tid)) ?>">#<?= $tid ?> <?= e($d[$k . '_title']) ?></a>
<div class="text-[11px] text-zinc-500"><?= tr_date($d[$k . '_date'], $d[$k . '_time']) ?> · <?= e((string) $d[$k . '_city']) ?> · <?= e((string) $d[$k . '_venue']) ?> · <?= e($d[$k . '_status']) ?></div><div class="text-[11px]"><?= tr_link($d[$k . '_url'], 40) ?></div></td>
<?php endforeach; ?>
<td class="num"><?= e($d['score']) ?><div class="text-[11px] text-zinc-500"><?= e(implode(', ', array_map('strval', array_keys($reasons)))) ?></div></td>
<td class="whitespace-nowrap">
<?= tr_form('duplicate', tr_hidden(['candidate' => (int) $d['id'], 'decision' => 'merge', 'keep' => (int) $d['tournament_id']]) . tr_btn('Ponechat A', 'btn-ghost h-8!'), 'inline', 'Sloučit B do A?') ?>
<?= tr_form('duplicate', tr_hidden(['candidate' => (int) $d['id'], 'decision' => 'merge', 'keep' => (int) $d['other_id']]) . tr_btn('Ponechat B', 'btn-ghost h-8!'), 'inline', 'Sloučit A do B?') ?>
<?= tr_form('duplicate', tr_hidden(['candidate' => (int) $d['id'], 'decision' => 'distinct']) . tr_btn('Různé', 'btn-ghost h-8!')) ?></td></tr>
<?php endforeach; ?></table>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Konflikty zdrojů (<?= count($conflicts) ?>)</h2>
<p class="mt-1 text-xs text-zinc-500">Zdroj hlásí jinou hodnotu, než je u turnaje (zamčené pole nebo méně důvěryhodný zdroj).</p>
<table class="mt-3 <?= tr_table_class() ?> min-w-[760px]"><tr><th>Turnaj</th><th>Pole</th><th>Stávající → navrhovaná</th><th>Zdroj</th><th></th></tr>
<?php foreach ($conflicts as $c): ?>
<tr><td><a class="hover:underline" href="<?= e(url('/app/admin/tournaments/t/' . (int) $c['tournament_id'])) ?>"><?= e($c['title']) ?></a></td><td class="text-xs"><?= e($c['field']) ?></td>
<td class="text-xs"><span class="text-zinc-500"><?= e((string) $c['old_value']) ?></span> → <b><?= e((string) $c['new_value']) ?></b></td><td class="text-xs"><?= tr_link($c['source_url'], 30) ?></td>
<td class="whitespace-nowrap"><?= tr_form('conflict', tr_hidden(['change' => (int) $c['id'], 'decision' => 'accept']) . tr_btn('Přijmout', 'btn-ghost h-8!')) ?> <?= tr_form('conflict', tr_hidden(['change' => (int) $c['id'], 'decision' => 'dismiss']) . tr_btn('Ponechat', 'btn-ghost h-8!')) ?></td></tr>
<?php endforeach; ?></table>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Hlášení hráčů (<?= count($reports) ?>)</h2>
<table class="mt-3 <?= tr_table_class() ?> min-w-[700px]"><tr><th>Turnaj</th><th>Důvod</th><th>Poznámka</th><th></th></tr>
<?php foreach ($reports as $r): ?>
<tr><td><a class="hover:underline" href="<?= e(url('/app/admin/tournaments/t/' . (int) $r['tournament_id'])) ?>"><?= e($r['title']) ?></a></td><td class="text-xs"><?= e(\App\Tournaments\Community\Reports::REASONS[$r['reason']] ?? $r['reason']) ?></td><td class="text-xs"><?= e((string) $r['note']) ?></td>
<td class="whitespace-nowrap"><?= tr_form('report', tr_hidden(['report' => (int) $r['id'], 'decision' => 'resolve']) . tr_btn('Vyřešeno', 'btn-ghost h-8!')) ?> <?= tr_form('report', tr_hidden(['report' => (int) $r['id'], 'decision' => 'dismiss']) . tr_btn('Neopodstatněné', 'btn-ghost h-8!')) ?></td></tr>
<?php endforeach; ?></table>
</section>
