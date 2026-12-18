<?php
/** @var string $query @var array<string, mixed> $totals @var array<string, mixed> $coverage @var list<array<string, mixed>> $players @var array<string, mixed>|null $player */
$cols = ['leadership' => 'Leadership', 'power' => 'Power', 'finishing' => 'Finishing', 'accuracy' => 'Accuracy', 'winning' => 'Winning', 'ovr' => 'OVR'];
$pct = static fn (float $v): string => number_format(100 * $v, 0) . ' %';
?>
<section class="panel mt-6">
<div class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="text-lg">Dovednosti hráčů</h2><p class="mt-1 text-xs text-zinc-500">Počítá backend z ověřených zápasů (algoritmus <?= e($algorithm) ?>, aspoň <?= (int) $min_matches ?> zápasů). Méně dat = LIMITED DATA, chybějící statistika se nedomýšlí.</p></div>
<?= fa_form('skills_recalculate', '<div class="flex gap-1">' . fa_reason('Důvod přepočtu', 'w-48') . tr_btn('Přepočítat', 'btn-primary h-8!') . '</div>', 'inline') ?></div>
<dl class="mt-4 grid gap-3 sm:grid-cols-4">
<?= tr_stat('Hodnocení hráči', $totals['players'] - $totals['unrated'] . ' / ' . $totals['players'], 'Naposledy ' . ($totals['computed_at'] ? tr_ago($totals['computed_at']) : '–')) ?>
<?= tr_stat('Úplná data', (string) $totals['complete'], 'Ostatní mají LIMITED DATA') ?>
<?= tr_stat('Pokrytí 180', $coverage['rows'] ? $pct($coverage['maximums']) : '–', 'Z ' . $coverage['rows'] . ' ověřených řádků statistik') ?>
<?= tr_stat('Pokrytí checkoutů', $coverage['rows'] ? $pct($coverage['checkouts']) : '–', 'Průměr: ' . ($coverage['rows'] ? $pct($coverage['average']) : '–')) ?>
</dl>
<details class="mt-3"><summary class="cursor-pointer text-xs text-zinc-500">Váhy algoritmu</summary><?= fa_json(['skills' => $weights, 'ovr' => $ovr_weights]) ?></details>
</section>

<?php if ($player !== null && $player['row'] !== null): ?>
<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg"><?= e($player['row']['display_name']) ?> · historie</h2>
<table class="mt-3 <?= tr_table_class() ?>"><tr><th>Datum</th><?php foreach ($cols as $l): ?><th><?= e($l) ?></th><?php endforeach; ?><th>Zápasů</th></tr>
<?php foreach ($player['history'] as $h): ?><tr><td><?= e($h['as_of']) ?></td><?php foreach (array_keys($cols) as $c): ?><td class="num"><?= $h[$c] === null ? '–' : (int) $h[$c] ?></td><?php endforeach; ?><td class="num"><?= (int) $h['sample_matches'] ?></td></tr><?php endforeach; ?>
</table>
<details class="mt-2"><summary class="cursor-pointer text-xs text-zinc-500">Zdrojové statistiky</summary><?= fa_json(json_decode((string) $player['row']['inputs_json'], true)) ?></details>
</section>
<?php endif; ?>

<section class="panel mt-4 overflow-x-auto">
<form method="get" action="<?= e(fa_url('skills')) ?>" class="flex gap-2"><input name="q" value="<?= e($query) ?>" placeholder="Hledat hráče" class="h-9! w-64 text-sm"><?= tr_btn('Hledat') ?></form>
<table class="mt-3 <?= tr_table_class() ?> min-w-[720px]"><tr><th>Hráč</th><?php foreach ($cols as $l): ?><th><?= e($l) ?></th><?php endforeach; ?><th>Zápasů</th><th>Data</th></tr>
<?php foreach ($players as $p): ?><tr><td><a class="text-sky-300 hover:underline" href="<?= e(fa_url('skills', ['id' => (int) $p['player_id'], 'q' => $query])) ?>"><?= e($p['display_name']) ?></a></td><?php foreach (array_keys($cols) as $c): ?><td class="num"><?= $p[$c] === null ? '–' : (int) $p[$c] ?></td><?php endforeach; ?><td class="num"><?= (int) $p['sample_matches'] ?></td><td><?= fa_badge($p['data_status'] === 'OK' ? 'OK' : 'PARTIAL') ?></td></tr><?php endforeach; ?>
<?php if ($players === []): ?><tr><td colspan="9" class="text-zinc-500">Žádný hráč. Dovednosti se poprvé spočítají při otevření kola nebo ručním přepočtem.</td></tr><?php endif; ?>
</table>
</section>
