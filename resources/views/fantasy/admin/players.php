<?php /** @var array<string, mixed>|null $detail */ ?>
<?php if ($detail !== null):
$p = $detail['player'];
?>
<p class="mt-6 text-sm"><a class="text-sky-300 hover:underline" href="<?= e(fa_url('players')) ?>">← Hráči a ceny</a></p>
<section class="panel mt-3">
<div class="flex flex-wrap items-start justify-between gap-3">
<div><h2 class="text-lg"><?= e($p['display_name']) ?> <?= fa_badge($p['category_code']) ?></h2>
<p class="mt-1 text-sm">Aktuální cena <b class="num"><?= fa_money($p['price']) ?></b> · <?= e((string) $p['country_code']) ?> · <?= fa_badge($p['status']) ?></p></div>
<?php if ($p['price'] !== null): ?>
<?= fa_form('price_set', tr_hidden(['player' => (int) $p['id']]) . '<div class="flex flex-wrap gap-1"><input name="price" required inputmode="decimal" placeholder="Cena v £M (krok 0,25)" class="h-8! w-44 text-xs">' . fa_reason('Důvod ručního zásahu', 'w-56') . tr_btn('Nastavit cenu', 'btn-ghost h-8!') . '</div>', 'inline', 'Ručně změnit cenu? Platí od dalšího otevřeného kola; otevřené kolo a nákupní ceny se nemění.') ?>
<?php endif; ?>
</div>
<p class="mt-3 text-xs text-zinc-500">Price Engine v1: index = <?= e(implode(' + ', array_map(static fn (string $k, float $w): string => $k . '·' . number_format($w, 2), array_keys($detail['weights']), $detail['weights']))) ?>. |index| &lt; 10 → beze změny; &lt; 25 → ±£0,25M; &lt; 50 → ±£0,5M; &lt; 75 → ±£0,75M; jinak ±£1M. Mez £3–40M.</p>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Výpočty ceny</h2>
<table class="mt-3 <?= tr_table_class() ?> min-w-[860px]">
<tr><th>Po kole</th><th>Forma</th><th>Fantasy</th><th>Poptávka</th><th>Žebříček</th><th>Aktivita</th><th>Index</th><th>Cena</th><th>Stav</th></tr>
<?php foreach ($detail['calculations'] as $c): ?>
<tr><td class="text-xs"><?= e((string) $c['gameweek_name']) ?></td>
<?php foreach (['form_score', 'fantasy_score', 'demand_score', 'ranking_score', 'activity_score'] as $k): ?><td class="num <?= (float) $c[$k] > 0 ? 'text-emerald-300' : ((float) $c[$k] < 0 ? 'text-rose-300' : '') ?>"><?= e(sprintf('%+.1f', (float) $c[$k])) ?></td><?php endforeach; ?>
<td class="num"><b><?= e(sprintf('%+.1f', (float) $c['price_index'])) ?></b></td><td class="num text-xs"><?= fa_money($c['old_price']) ?> → <?= fa_money($c['new_price']) ?></td><td><?= fa_badge($c['status']) ?></td></tr>
<?php endforeach; ?>
<?php if ($detail['calculations'] === []): ?><tr><td colspan="9" class="text-zinc-500">Engine zatím nepočítal (počítá po uzavření kola).</td></tr><?php endif; ?>
</table>
</section>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
<section class="panel overflow-x-auto">
<h2 class="text-lg">Historie ceny</h2>
<table class="mt-3 <?= tr_table_class() ?>">
<tr><th>Kdy</th><th>Druh</th><th>Změna</th><th>Důvod</th></tr>
<?php foreach ($detail['history'] as $h): ?>
<tr><td class="text-xs"><?= e(tr_ago($h['created_at'])) ?><div class="text-[11px] text-zinc-500"><?= e((string) $h['gameweek_name']) ?></div></td><td><?= fa_badge($h['kind']) ?></td><td class="num text-xs"><?= fa_money($h['old_price']) ?> → <?= fa_money($h['new_price']) ?></td><td class="text-xs text-zinc-400"><?= e((string) $h['reason']) ?></td></tr>
<?php endforeach; ?>
</table>
</section>
<section class="panel overflow-x-auto">
<h2 class="text-lg">Kategorie</h2>
<table class="mt-3 <?= tr_table_class() ?>">
<tr><th>Od</th><th>Kategorie</th><th>Žebříček</th><th>Důvod</th></tr>
<?php foreach ($detail['categories'] as $c): ?>
<tr><td class="text-xs"><?= tr_date($c['effective_from']) ?></td><td><?= fa_badge($c['category_code']) ?></td><td class="num text-xs"><?= $c['ranking_position'] ? '#' . (int) $c['ranking_position'] : '–' ?> <span class="text-zinc-500"><?= e((string) $c['ranking_as_of']) ?></span></td><td class="text-xs text-zinc-400"><?= e((string) $c['reason']) ?></td></tr>
<?php endforeach; ?>
</table>
</section>
</div>

<?php else: ?>
<section class="panel mt-6 overflow-x-auto">
<div class="flex flex-wrap items-end justify-between gap-3">
<h2 class="text-lg">Hráči a ceny <?= $season ? '· ' . e($season['name']) : '' ?></h2>
<form method="get" action="<?= e(fa_url('players')) ?>" class="flex flex-wrap gap-1">
<input name="q" value="<?= e($query) ?>" placeholder="Hledat hráče" class="h-8! w-48 text-xs">
<select name="cat" class="w-auto! h-8! text-xs"><option value="">Všechny kategorie</option><?php foreach ($categories as $c): ?><option value="<?= e($c['code']) ?>"<?= $c['code'] === strtoupper($category) ? ' selected' : '' ?>><?= e($c['name'] ?? $c['code']) ?></option><?php endforeach; ?></select>
<button class="btn-ghost h-8!">Filtrovat</button>
</form>
</div>
<table class="mt-3 <?= tr_table_class() ?> min-w-[680px]">
<tr><th>Hráč</th><th>Kategorie</th><th>Cena</th><th>Vlastní klubů</th><th>Stav</th></tr>
<?php foreach ($players as $p): ?>
<tr><td><a class="text-sky-300 hover:underline" href="<?= e(fa_url('players', ['id' => (int) $p['id']])) ?>"><?= e($p['display_name']) ?></a> <span class="text-[11px] text-zinc-500"><?= e((string) $p['country_code']) ?></span></td><td><?= fa_badge($p['category_code']) ?></td><td class="num"><?= fa_money($p['price']) ?></td><td class="num"><?= (int) $p['owners'] ?></td><td><?= fa_badge($p['status']) ?></td></tr>
<?php endforeach; ?>
<?php if ($players === []): ?><tr><td colspan="5" class="text-zinc-500">Žádní hráči s cenou v aktuální sezóně.</td></tr><?php endif; ?>
</table>
<div class="mt-3 flex gap-2 text-xs">
<?php if ($page > 1): ?><a class="btn-ghost h-8!" href="<?= e(fa_url('players', ['q' => $query, 'cat' => $category, 'page' => $page - 1])) ?>">← Předchozí</a><?php endif; ?>
<?php if (count($players) === 50): ?><a class="btn-ghost h-8!" href="<?= e(fa_url('players', ['q' => $query, 'cat' => $category, 'page' => $page + 1])) ?>">Další →</a><?php endif; ?>
</div>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Kategorie hráčů</h2>
<table class="mt-3 <?= tr_table_class() ?>">
<tr><th>Kategorie</th><th>Pořadí OoM</th><th>Cenové pásmo</th><th>Násobič bodů</th></tr>
<?php foreach ($categories as $c): ?>
<tr><td><?= fa_badge($c['code']) ?> <?= e($c['name']) ?></td><td class="num"><?= (int) $c['rank_from'] ?>–<?= $c['rank_to'] === null ? '∞' : (int) $c['rank_to'] ?></td><td class="num"><?= fa_money($c['price_min']) ?> – <?= fa_money($c['price_max']) ?></td><td class="num">×<?= e($c['score_multiplier']) ?></td></tr>
<?php endforeach; ?>
</table>
<h3 class="mt-5 text-sm font-semibold">Přepočet kategorií</h3>
<p class="mt-1 text-xs text-zinc-500">Podle importovaného PDC Order of Merit k datu. Kategorie se mění jen v plánovaném období (čtvrtletně) nebo nouzově; ceny přeřazených hráčů se posunou do pásma nové kategorie. Otevřené kolo si drží svůj snímek.</p>
<?= fa_form('recategorize', '<div class="mt-3 flex flex-wrap gap-2"><input type="date" name="as_of" required class="h-9! text-sm">' . fa_reason() . tr_btn('Přepočítat kategorie', 'btn-ghost h-9!') . '</div>', 'block', 'Přepočítat kategorie všech hráčů?') ?>
</section>
<?php endif; ?>
