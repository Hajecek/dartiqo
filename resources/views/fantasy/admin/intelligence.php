<?php /** @var array<string, list<array<string, mixed>>> $top @var array<string, array<string, mixed>> $accuracy @var array<string, float> $weights */
$n = static fn (?float $v, int $d = 1): string => $v === null ? '–' : number_format($v, $d, ',', ' '); ?>
<section class="panel mt-6 overflow-x-auto">
<h2 class="text-lg">Přesnost doporučení</h2>
<p class="mt-1 text-xs text-zinc-500">Očekávané body (jen spolehlivé) proti skutečným bodům v uzavřených kolech. Doporučení do bodů nevstupují.</p>
<table class="mt-3 <?= tr_table_class() ?>"><tr><th>Pozice</th><th>Vzorků</th><th>Očekáváno</th><th>Skutečnost</th><th>Průměrná odchylka</th><th>Korelace</th></tr>
<?php foreach ($accuracy as $c => $a): ?><tr><td><?= e($c) ?></td><td class="num"><?= (int) $a['samples'] ?></td><td class="num"><?= $n($a['expected']) ?></td><td class="num"><?= $n($a['actual']) ?></td><td class="num"><?= $n($a['error']) ?></td><td class="num"><?= $n($a['correlation'], 2) ?></td></tr><?php endforeach; ?>
<?php if ($accuracy === []): ?><tr><td colspan="6" class="text-zinc-500">Zatím není uzavřené žádné kolo se spolehlivou předpovědí.</td></tr><?php endif; ?>
</table>
<details class="mt-2"><summary class="cursor-pointer text-xs text-zinc-500">Váhy Position Fit</summary><?= fa_json($weights) ?></details>
</section>
<div class="mt-4 grid gap-4 lg:grid-cols-2">
<?php foreach ($top as $c => $rows): ?>
<section class="panel overflow-x-auto"><h2 class="text-lg"><?= e($c) ?></h2>
<table class="mt-3 <?= tr_table_class() ?>"><tr><th>Hráč</th><th>Fit</th><th>Očekáváno</th><th>Value</th><th>Cena</th></tr>
<?php foreach ($rows as $r): ?><tr><td><a class="text-sky-300 hover:underline" href="<?= e(fa_url('skills', ['id' => (int) $r['player_id']])) ?>"><?= e($r['display_name']) ?></a><?= (int) $r['is_best'] ? ' <span class="text-[11px] text-amber-200">nejlepší pozice</span>' : '' ?></td><td class="num"><?= (int) $r['fit'] ?></td><td class="num"><?= $r['expected_points'] === null ? '–' : $n((float) $r['expected_points']) . ((int) $r['is_reliable'] ? '' : ' *') ?></td><td class="num"><?= $r['value_score'] === null ? '–' : (int) $r['value_score'] ?></td><td class="num"><?= fa_money($r['price']) ?></td></tr><?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="5" class="text-zinc-500">Málo ověřených dat.</td></tr><?php endif; ?>
</table></section>
<?php endforeach; ?>
</div>
