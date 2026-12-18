<?php /** @var array<string, array<string, float>> $positions @var array<string, list<array<string, mixed>>> $popular @var list<array<string, mixed>> $lineups @var list<array<string, mixed>> $strategies @var list<array<string, mixed>> $availability */
$n = static fn (float $v, int $d = 1): string => number_format($v, $d, ',', ' '); ?>
<section class="panel mt-6 overflow-x-auto">
<h2 class="text-lg">Vyvážení pozic</h2>
<table class="mt-3 <?= tr_table_class() ?> min-w-[720px]"><tr><th>Pozice</th><th>Body na kolo</th><th>Základ</th><th>Specializace</th><th>Podíl na bodech</th><th>Průměrná cena</th><th>Podíl rozpočtu</th></tr>
<?php foreach ($positions as $c => $p): ?><tr><td><b><?= e($c) ?></b></td><td class="num"><?= $n($p['points']) ?></td><td class="num"><?= $n($p['base']) ?></td><td class="num"><?= $n($p['spec']) ?></td><td class="num"><?= $n($p['points_share']) ?> %</td><td class="num"><?= fa_money((int) $p['price']) ?></td><td class="num"><?= $n($p['cost_share']) ?> %</td></tr><?php endforeach; ?>
<?php if ($positions === []): ?><tr><td colspan="7" class="text-zinc-500">Zatím žádná uzamčená sestava. Vyvážení před startem ověřuje simulace (docs/fantasy/BALANCING.md).</td></tr><?php endif; ?>
</table>
<dl class="mt-4 grid gap-3 sm:grid-cols-2"><?= tr_stat('Průměrná cena hráče', fa_money($average_price)) ?><?= tr_stat('Inflace cen od začátku sezóny', $inflation === null ? '–' : $n($inflation) . ' %') ?></dl>
</section>
<div class="mt-4 grid gap-4 lg:grid-cols-2">
<section class="panel overflow-x-auto"><h2 class="text-lg">Kam týmy dávají nejdražšího hráče</h2><table class="mt-3 <?= tr_table_class() ?>"><tr><th>Pozice</th><th>Sestav</th><th>Body týmu</th></tr>
<?php foreach ($strategies as $s): ?><tr><td><?= e($s['position']) ?></td><td class="num"><?= $s['lineups'] ?></td><td class="num"><?= $n($s['points']) ?></td></tr><?php endforeach; ?></table></section>
<section class="panel overflow-x-auto"><h2 class="text-lg">Dostupnost týmů podle kol</h2><table class="mt-3 <?= tr_table_class() ?>"><tr><th>Kolo</th><th>Hráčů</th><th>Nejlevnější tým</th><th>Nejdražší tým</th><th></th></tr>
<?php foreach ($availability as $a): ?><tr><td><?= $a['sequence'] ?>. <?= e($a['name']) ?></td><td class="num"><?= $a['players'] ?></td><td class="num"><?= fa_money($a['cheapest']) ?></td><td class="num"><?= fa_money($a['dearest']) ?></td><td><?= fa_badge($a['ok'] ? 'OK' : 'WARN') ?></td></tr><?php endforeach; ?></table></section>
<?php foreach ($popular as $c => $rows): if ($rows === []) { continue; } ?>
<section class="panel overflow-x-auto"><h2 class="text-lg">Nejčastější <?= e($c) ?></h2><table class="mt-3 <?= tr_table_class() ?>"><tr><th>Hráč</th><th>Nasazení</th><th>Body</th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['display_name']) ?></td><td class="num"><?= (int) $r['n'] ?></td><td class="num"><?= $n((float) $r['points']) ?></td></tr><?php endforeach; ?></table></section>
<?php endforeach; ?>
</div>
<section class="panel mt-4 overflow-x-auto"><h2 class="text-lg">Nejčastější sestavy</h2><table class="mt-3 <?= tr_table_class() ?>"><tr><th>Captain · Power · Finisher · Sniper · Warrior</th><th>Použití</th><th>Body</th></tr>
<?php foreach ($lineups as $l): ?><tr><td class="text-xs"><?= e($l['names']) ?></td><td class="num"><?= (int) $l['n'] ?></td><td class="num"><?= $n((float) $l['points']) ?></td></tr><?php endforeach; ?></table></section>
