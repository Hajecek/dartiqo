<?php
/** @var array<string, mixed> $tournament @var list<array<string, mixed>> $links @var list<array<string, mixed>> $verification @var list<array<string, mixed>> $changes
 *  @var list<array<string, mixed>> $imports @var list<array<string, mixed>> $reports @var list<array<string, mixed>> $duplicates @var array<string, mixed> $evaluation @var array<string, mixed> $counts */
$t = $tournament;
$id = (int) $t['id'];
$locked = \App\Tournaments\TournamentRepository::locked($t);
$tv = $t;
foreach (['start_time', 'registration_time'] as $k) {
    $tv[$k] = $t[$k] !== null ? substr((string) $t[$k], 0, 5) : null;
}
$tv['registration_deadline'] = $t['registration_deadline'] !== null ? substr((string) $t['registration_deadline'], 0, 16) : null;
$reasonInput = '<input name="reason" placeholder="Důvod (volitelně)" maxlength="255" class="h-9!">';
?>
<section class="mt-6 flex flex-wrap items-start justify-between gap-4">
<div>
<p class="text-xs text-zinc-500">#<?= $id ?> · <?= e($t['uuid']) ?> · <?= e($t['import_method']) ?><?= (int) $t['is_test'] === 1 ? ' · <b class="text-amber-200">TEST</b>' : '' ?></p>
<h2 class="mt-1 text-2xl"><?= e($t['title']) ?></h2>
<p class="mt-2 flex flex-wrap items-center gap-2 text-sm"><?= tr_status((string) $t['status']) ?> <?= tr_type((string) $t['dart_type']) ?>
<span class="text-zinc-400"><?= tr_date($t['start_date'], $t['start_time']) ?><?= $t['start_time'] === null ? ' · čas bude upřesněn' : '' ?></span>
<span class="text-zinc-400">· <?= e(trim(($t['city'] ?? '–') . ', ' . ($t['venue_name'] ?? ''), ', ')) ?></span>
<span class="text-xs text-zinc-500">· ověření <?= e($t['verification_status']) ?> · důvěra <?= (int) $t['source_trust'] ?> · AI <?= $t['ai_confidence'] !== null ? number_format((float) $t['ai_confidence'], 2) : '–' ?></span></p>
<?php if ($t['status_reason']): ?><p class="mt-1 text-xs text-zinc-500"><?= e($t['status_reason']) ?></p><?php endif; ?>
<p class="mt-1 text-xs text-zinc-500">Uloženo <?= (int) $counts['saved'] ?> · jde <?= (int) $counts['going'] ?> · zajímá <?= (int) $counts['interested'] ?> · poloha <?= e($t['geo_precision']) ?><?= $t['lat'] !== null ? ' (' . e($t['lat']) . ', ' . e($t['lng']) . ')' : '' ?></p>
</div>
<div class="flex flex-wrap gap-2">
<?php if (!in_array($t['status'], ['published', 'updated'], true)): ?>
<?= tr_form('status', tr_hidden(['id' => $id, 'status' => 'published']) . tr_btn('Schválit a publikovat', 'btn-primary h-9!')) ?>
<?php endif; ?>
<?= tr_form('reverify', tr_hidden(['id' => $id]) . tr_btn('Znovu ověřit')) ?>
</div>
</section>

<section class="panel mt-4">
<h3 class="text-sm font-semibold">Změnit stav</h3>
<div class="mt-2 flex flex-wrap gap-2">
<?php foreach (['pending_review' => 'Vrátit ke kontrole', 'postponed' => 'Odloženo', 'cancelled' => 'Zrušeno', 'rejected' => 'Zamítnout', 'archived' => 'Archivovat'] as $s => $label): if ($s === $t['status']) { continue; } ?>
<?= tr_form('status', tr_hidden(['id' => $id, 'status' => $s]) . '<div class="flex gap-1">' . $reasonInput . tr_btn($label) . '</div>', 'inline', in_array($s, ['cancelled', 'postponed'], true) ? 'Hráči, kteří turnaj uložili nebo na něj jdou, dostanou upozornění. Pokračovat?' : null) ?>
<?php endforeach; ?>
</div>
</section>

<section class="panel mt-4">
<h3 class="text-sm font-semibold">Ověření (aktuální vyhodnocení)</h3>
<p class="mt-1 text-xs text-zinc-500">Skóre <?= e((string) ($evaluation['score'] ?? '–')) ?> · rozhodnutí <?= e((string) ($evaluation['decision'] ?? '–')) ?></p>
<ul class="mt-2 grid gap-1 text-xs sm:grid-cols-2">
<?php foreach (($evaluation['checks'] ?? []) as $name => $c): ?>
<li><span class="<?= ($c['ok'] ?? false) ? 'text-emerald-300' : 'text-amber-200' ?>"><?= ($c['ok'] ?? false) ? '✓' : '•' ?></span> <b><?= e((string) $name) ?></b> <span class="text-zinc-400"><?= e((string) ($c['note'] ?? '')) ?></span></li>
<?php endforeach; ?>
</ul>
</section>

<section class="panel mt-4">
<div class="flex flex-wrap items-center justify-between gap-2">
<h3 class="text-sm font-semibold">Údaje turnaje</h3>
<?php if ($locked !== []): ?>
<?= tr_form('unlock', tr_hidden(['id' => $id]) . implode('', array_map(static fn (string $f): string => '<input type="hidden" name="fields[]" value="' . e($f) . '">', $locked)) . tr_btn('Odemknout pole: ' . implode(', ', $locked))) ?>
<?php endif; ?>
</div>
<p class="mt-1 text-xs text-zinc-500">Změněná pole se zamknou – automatický import je už nepřepíše (rozdíly se objeví jako konflikt).</p>
<?= tr_form('edit', tr_hidden(['id' => $id]) . '<div class="mt-3">' . (static function () use ($tv): string { ob_start(); require __DIR__ . '/_fields.php'; return (string) ob_get_clean(); })() . '</div><div class="mt-4">' . tr_btn('Uložit změny', 'btn-primary h-10!') . '</div>', 'block') ?>
</section>

<section class="panel mt-4">
<h3 class="text-sm font-semibold">Sloučit s jiným turnajem</h3>
<?= tr_form('merge', tr_hidden(['keep' => $id]) . '<div class="mt-2 flex flex-wrap items-end gap-2"><label class="m-0!"><span class="mb-1 block text-xs">ID duplicitního turnaje (bude zamítnut, jeho zdroje, uložení a účasti se přesunou sem)</span><input name="drop" type="number" min="1" required class="h-9!"></label>' . tr_btn('Sloučit sem') . '</div>', 'block', 'Sloučit turnaje? Tuto akci nelze vrátit.') ?>
<?php if ($duplicates !== []): ?>
<table class="mt-3 <?= tr_table_class() ?>"><tr><th>Kandidát</th><th>Skóre</th><th>Stav</th></tr>
<?php foreach ($duplicates as $dup): $other = (int) $dup['tournament_id'] === $id ? (int) $dup['other_id'] : (int) $dup['tournament_id']; ?>
<tr><td><a class="hover:underline" href="<?= e(url('/app/admin/tournaments/t/' . $other)) ?>">#<?= $other ?> <?= e($dup['other_title']) ?></a> <span class="text-xs text-zinc-500"><?= tr_date($dup['other_date']) ?> · <?= e((string) $dup['other_city']) ?></span></td><td class="num"><?= e($dup['score']) ?></td><td><?= e($dup['status']) ?></td></tr>
<?php endforeach; ?></table>
<?php endif; ?>
</section>

<section class="panel mt-4 overflow-x-auto">
<h3 class="text-sm font-semibold">Zdroje (<?= count($links) ?>)</h3>
<table class="mt-2 <?= tr_table_class() ?> min-w-[700px]"><tr><th>Odkaz</th><th>Typ</th><th>Provider</th><th>Confidence</th><th>Naposledy</th></tr>
<?php foreach ($links as $l): ?>
<tr><td><?= tr_link($l['url'], 70) ?><?= (int) $l['is_primary'] === 1 ? ' <span class="text-[11px] text-emerald-300">primární</span>' : '' ?></td><td class="text-xs"><?= e($l['source_type']) ?></td><td class="text-xs"><?= e($l['provider']) ?></td><td class="num text-xs"><?= e((string) $l['confidence']) ?></td><td class="text-xs text-zinc-400"><?= e(tr_ago($l['last_seen_at'])) ?></td></tr>
<?php endforeach; ?></table>
</section>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
<section class="panel overflow-x-auto">
<h3 class="text-sm font-semibold">Historie změn</h3>
<table class="mt-2 <?= tr_table_class() ?>"><tr><th>Pole</th><th>Změna</th><th>Původ</th><th>Stav</th></tr>
<?php foreach ($changes as $c): ?>
<tr><td class="text-xs"><?= e($c['field']) ?></td><td class="text-xs"><span class="text-zinc-500"><?= e(mb_strimwidth((string) $c['old_value'], 0, 40, '…')) ?></span> → <?= e(mb_strimwidth((string) $c['new_value'], 0, 40, '…')) ?></td><td class="text-xs"><?= e($c['origin']) ?></td>
<td class="text-xs"><?php if ($c['state'] === 'conflict'): ?><?= tr_form('conflict', tr_hidden(['change' => (int) $c['id'], 'decision' => 'accept']) . tr_btn('Přijmout', 'btn-ghost h-7! text-xs')) ?> <?= tr_form('conflict', tr_hidden(['change' => (int) $c['id'], 'decision' => 'dismiss']) . tr_btn('Ponechat', 'btn-ghost h-7! text-xs')) ?><?php else: ?><?= e($c['state']) ?><?php endif; ?></td></tr>
<?php endforeach; ?></table>
</section>
<section class="panel overflow-x-auto">
<h3 class="text-sm font-semibold">Importy</h3>
<table class="mt-2 <?= tr_table_class() ?>"><tr><th>Kdy</th><th>Provider</th><th>Výsledek</th></tr>
<?php foreach ($imports as $i): ?>
<tr><td class="text-xs text-zinc-400"><?= e(tr_ago($i['created_at'])) ?></td><td class="text-xs"><?= e($i['provider']) ?></td><td class="text-xs"><b><?= e($i['outcome']) ?></b> <?= e(mb_strimwidth((string) $i['message'], 0, 120, '…')) ?></td></tr>
<?php endforeach; ?></table>
<h3 class="mt-4 text-sm font-semibold">Ověřovací logy</h3>
<ul class="mt-2 text-xs text-zinc-400"><?php foreach ($verification as $v): ?><li><?= e(tr_ago($v['created_at'])) ?> · <?= e($v['kind']) ?> → <b><?= e($v['decision']) ?></b> <?= e((string) $v['score']) ?></li><?php endforeach; ?></ul>
<?php if ($reports !== []): ?>
<h3 class="mt-4 text-sm font-semibold">Hlášení hráčů</h3>
<ul class="mt-2 grid gap-1 text-xs"><?php foreach ($reports as $r): ?><li><b><?= e(\App\Tournaments\Community\Reports::REASONS[$r['reason']] ?? $r['reason']) ?></b> <?= e((string) $r['note']) ?> <span class="text-zinc-500">(<?= e($r['status']) ?>)</span></li><?php endforeach; ?></ul>
<?php endif; ?>
</section>
</div>
