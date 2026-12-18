<?php
/** @var list<array<string, mixed>> $versions @var list<string> $events @var int $next_sequence @var array<string, mixed>|null $simulation */
$num = static fn (float $v): string => rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',');
$codes = \App\Fantasy\Tactical\Positions::codes();
$activeVersion = null;
foreach ($versions as $v) {
    if ($v['status'] === 'ACTIVE') {
        $activeVersion = $v;
        break;
    }
}
$activeVersion ??= $versions[0];
$m = $activeVersion['matrix'];
?>
<?php if ($simulation !== null): ?>
<section class="panel mt-6">
<h2 class="text-lg">Simulace verze <?= (int) $simulation['version'] ?> na odehraných kolech</h2>
<?php if ($simulation['lineups'] === 0): ?>
<p class="mt-2 text-sm text-zinc-400">V sezóně zatím není žádné uzavřené kolo Tactical Five, takže není na čem simulovat. Syntetickou simulaci celé sezóny spustí <code>scripts/fantasy-simulate-tactical.php --variant</code>.</p>
<?php else: ?>
<p class="mt-1 text-xs text-zinc-500">Posledních <?= (int) $simulation['gameweeks'] ?> uzavřených kol, <?= (int) $simulation['lineups'] ?> sestav. Nic se neuložilo.</p>
<div class="mt-3 overflow-x-auto"><table class="<?= tr_table_class() ?>"><tr><th>Průměr na kolo</th><?php foreach ($codes as $c): ?><th><?= e($c) ?></th><?php endforeach; ?><th>Celý tým</th></tr>
<?php foreach (['now' => 'Skutečnost', 'new' => 'S touto verzí'] as $k => $label): ?><tr><td><?= e($label) ?></td><?php foreach ($codes as $c): ?><td class="num"><?= $num((float) $simulation['positions'][$c][$k]) ?></td><?php endforeach; ?><td class="num"><b><?= $num((float) $simulation['team'][$k]) ?></b></td></tr><?php endforeach; ?>
</table></div>
<?php endif; ?>
</section>
<?php endif; ?>

<section class="panel mt-6">
<h2 class="text-lg">Matice bodů podle pozic</h2>
<p class="mt-1 text-xs text-zinc-500">Aktivovaná verze je neměnná. Kolo si matici uloží při otevření, takže změna nikdy nezasáhne otevřené ani odehrané kolo.</p>
<div class="mt-3 space-y-3">
<?php foreach ($versions as $v): ?>
<article class="tile p-4">
<div class="flex flex-wrap items-start justify-between gap-2">
<div><b>v<?= (int) $v['version'] ?> · <?= e($v['name']) ?></b> <?= fa_badge($v['status']) ?> <span class="text-xs text-zinc-500">· použito v <?= (int) $v['gameweeks'] ?> kolech · <?= $v['effective_from_sequence'] === null ? 'platí hned po aktivaci' : 'platí od kola ' . (int) $v['effective_from_sequence'] ?></span>
<?php if ($v['notes']): ?><p class="mt-1 text-xs text-zinc-400"><?= e($v['notes']) ?></p><?php endif; ?></div>
<div class="flex flex-wrap gap-1"><a class="btn-ghost h-8!" href="<?= e(fa_url('matrix', ['simulate' => (int) $v['id']])) ?>">Simulovat</a>
<?php if ($v['status'] === 'DRAFT'): ?>
<?= fa_form('matrix_activate', tr_hidden(['version' => (int) $v['id']]) . '<div class="flex gap-1">' . fa_reason('Důvod aktivace', 'w-48') . tr_btn('Aktivovat', 'btn-primary h-8!') . '</div>', 'inline', 'Aktivovat verzi? Platí jen pro kola otevřená od teď.') ?>
<?= fa_form('matrix_delete', tr_hidden(['version' => (int) $v['id']]) . tr_btn('Smazat koncept', 'btn-ghost h-8!'), 'inline', 'Smazat koncept?') ?>
<?php endif; ?></div>
</div>
<?php if ($v['changes'] !== []): ?><details class="mt-2"><summary class="cursor-pointer text-xs text-zinc-500">Změny proti předchozí verzi (<?= count($v['changes']) ?>)</summary><ul class="mt-2 text-xs text-zinc-300"><?php foreach ($v['changes'] as $k => $c): ?><li><?= e($k) ?>: <?= $num($c['from']) ?> → <b><?= $num($c['to']) ?></b></li><?php endforeach; ?></ul></details><?php endif; ?>
</article>
<?php endforeach; ?>
</div>
</section>

<section class="panel mt-4">
<h2 class="text-lg">Nová verze (koncept)</h2>
<p class="mt-1 text-xs text-zinc-500">Vychází z verze <?= (int) $activeVersion['version'] ?>. Základ se používá pro ceny a formu; náhradní řádek platí v kole, kde zdroj klíčovou statistiku pozice neuvádí.</p>
<?php ob_start(); ?>
<div class="mt-3 flex flex-wrap gap-2"><input name="name" required maxlength="80" placeholder="Název verze" class="h-9! w-56 text-sm"><input name="effective" type="number" min="1" placeholder="Platí od kola (nepovinné)" class="h-9! w-56 text-sm"><input name="notes" maxlength="500" placeholder="Co se mění a proč" class="h-9! w-80 text-sm"></div>
<div class="mt-3 overflow-x-auto"><table class="<?= tr_table_class() ?> min-w-[820px]">
<tr><th>Událost</th><th>Základ</th><?php foreach ($codes as $c): ?><th><?= e($c) ?></th><?php endforeach; ?><?php foreach (array_keys($m['fallback']) as $c): ?><th>Náhr. <?= e($c) ?></th><?php endforeach; ?></tr>
<?php foreach ($events as $ev): $cell = static fn (string $n, float $x): string => '<td><input name="' . e($n) . '" value="' . e($num($x)) . '" inputmode="decimal" class="num h-8! w-16 text-sm"></td>'; ?>
<tr><td class="text-xs"><?= e($ev) ?></td><?= $cell("m[base][$ev]", (float) $m['base'][$ev]) ?><?php foreach ($codes as $c): ?><?= $cell("m[positions][$c][$ev]", (float) $m['positions'][$c][$ev]) ?><?php endforeach; ?><?php foreach (array_keys($m['fallback']) as $c): ?><?= $cell("m[fallback][$c][$ev]", (float) $m['fallback'][$c][$ev]) ?><?php endforeach; ?></tr>
<?php endforeach; ?>
</table></div>
<div class="mt-3"><?= tr_btn('Uložit koncept', 'btn-primary h-9!') ?></div>
<?php $inner = (string) ob_get_clean(); ?>
<?= fa_form('matrix_create', tr_hidden(['from' => (int) $activeVersion['id']]) . $inner, 'block') ?>
</section>
