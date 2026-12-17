<?php /** @var array<string, mixed>|null $detail */ ?>
<?php if ($detail !== null):
$c = $detail['club'];
?>
<p class="mt-6 text-sm"><a class="text-sky-300 hover:underline" href="<?= e(fa_url('clubs')) ?>">← Kluby</a></p>
<section class="panel mt-3">
<h2 class="text-lg"><?= e($c['name']) ?> <?= fa_badge($c['status']) ?></h2>
<p class="mt-1 text-xs text-zinc-500">Klub #<?= (int) $c['id'] ?> · uživatel #<?= (int) $c['user_id'] ?> · založen <?= tr_date($c['founded_at']) ?> · profil <?= e($c['profile_visibility']) ?> · úroveň <?= (int) $c['manager_level'] ?> (<?= (int) $c['manager_xp'] ?> XP)</p>
<table class="mt-3 <?= tr_table_class() ?>">
<tr><th>Sezóna</th><th>Body</th><th>Pořadí</th><th>Kol</th><th>Hotovost</th><th>Kapitál / odměny</th><th>Stav</th></tr>
<?php foreach ($detail['seasons'] as $s): ?>
<tr><td><?= e($s['season_name']) ?></td><td class="num"><?= e((string) $s['total_points']) ?></td><td class="num"><?= $s['global_rank'] ? '#' . (int) $s['global_rank'] : '–' ?></td><td class="num"><?= (int) $s['gameweeks_played'] ?></td><td class="num"><?= fa_money($s['cash']) ?></td><td class="num text-xs"><?= fa_money($s['starting_capital']) ?> / <?= fa_money($s['rewards_total']) ?></td><td><?= fa_badge($s['status']) ?></td></tr>
<?php endforeach; ?>
</table>
</section>
<div class="mt-4 grid gap-4 lg:grid-cols-2">
<section class="panel overflow-x-auto"><h2 class="text-lg">Sestava</h2>
<table class="mt-3 <?= tr_table_class() ?>"><tr><th>Slot</th><th>Hráč</th><th>Nákup</th><th>Role</th></tr>
<?php foreach ($detail['squad'] as $p): ?><tr><td><?= fa_badge($p['slot_code']) ?></td><td><a class="text-sky-300 hover:underline" href="<?= e(fa_url('players', ['id' => (int) $p['player_id']])) ?>"><?= e($p['display_name']) ?></a></td><td class="num"><?= fa_money($p['purchase_price']) ?></td><td class="text-xs"><?= e((string) $p['role_code']) ?></td></tr><?php endforeach; ?>
</table></section>
<section class="panel overflow-x-auto"><h2 class="text-lg">Body po kolech</h2>
<table class="mt-3 <?= tr_table_class() ?>"><tr><th>Kolo</th><th>Body</th><th>Penalizace</th><th>Pořadí</th><th>Stav</th></tr>
<?php foreach ($detail['points'] as $p): ?><tr><td class="text-xs"><?= e($p['gameweek_name']) ?></td><td class="num"><?= e((string) $p['total_points']) ?></td><td class="num"><?= (float) $p['transfer_penalty'] > 0 ? '−' . e((string) $p['transfer_penalty']) : '–' ?></td><td class="num"><?= $p['gameweek_rank'] ? '#' . (int) $p['gameweek_rank'] : '–' ?></td><td><?= fa_badge($p['status']) ?></td></tr><?php endforeach; ?>
</table></section>
</div>
<section class="panel mt-4 overflow-x-auto"><h2 class="text-lg">Přestupy</h2><?php $transfersList = $detail['transfers']; require __DIR__ . '/_transfers.php'; ?></section>
<div class="mt-4 grid gap-4 lg:grid-cols-2">
<section class="panel overflow-x-auto"><h2 class="text-lg">Peněženka</h2>
<table class="mt-3 <?= tr_table_class() ?>"><tr><th>Kdy</th><th>Druh</th><th>Částka</th><th>Zůstatek</th><th>Poznámka</th></tr>
<?php foreach ($detail['wallet'] as $w): ?><tr><td class="text-xs"><?= e(tr_ago($w['created_at'])) ?></td><td><?= fa_badge($w['kind']) ?></td><td class="num <?= (int) $w['amount'] < 0 ? 'text-rose-300' : 'text-emerald-300' ?>"><?= fa_money($w['amount']) ?></td><td class="num"><?= fa_money($w['balance_after']) ?></td><td class="text-xs text-zinc-400"><?= e((string) $w['note']) ?></td></tr><?php endforeach; ?>
</table><p class="mt-2 text-[11px] text-zinc-500">Virtuální měna je nevyplatitelná a nejde koupit za skutečné peníze.</p></section>
<section class="panel"><h2 class="text-lg">Ligy</h2>
<ul class="mt-2 space-y-1 text-sm"><?php foreach ($detail['leagues'] as $l): ?><li><?= e($l['name']) ?> · <?= e($l['role']) ?> <?= fa_badge($l['status']) ?></li><?php endforeach; ?><?= $detail['leagues'] === [] ? '<li class="text-zinc-500">Žádné.</li>' : '' ?></ul></section>
</div>

<?php else: ?>
<section class="panel mt-6 overflow-x-auto">
<div class="flex flex-wrap items-end justify-between gap-3">
<h2 class="text-lg">Kluby</h2>
<form method="get" action="<?= e(fa_url('clubs')) ?>" class="flex gap-1"><input name="q" value="<?= e($query) ?>" placeholder="Název, ID klubu nebo uživatele" class="h-8! w-64 text-xs"><button class="btn-ghost h-8!">Hledat</button></form>
</div>
<table class="mt-3 <?= tr_table_class() ?> min-w-[760px]">
<tr><th>Klub</th><th>Uživatel</th><th>Body</th><th>Pořadí</th><th>Kol</th><th>Hotovost</th><th>Profil</th></tr>
<?php foreach ($clubs as $c): ?>
<tr><td><a class="text-sky-300 hover:underline" href="<?= e(fa_url('clubs', ['id' => (int) $c['id']])) ?>"><?= e($c['name']) ?></a></td><td class="num text-xs">#<?= (int) $c['user_id'] ?></td><td class="num"><?= $c['cs_id'] ? e((string) $c['total_points']) : '–' ?></td><td class="num"><?= $c['global_rank'] ? '#' . (int) $c['global_rank'] : '–' ?></td><td class="num"><?= (int) $c['gameweeks_played'] ?></td><td class="num"><?= $c['cs_id'] ? fa_money($c['cash']) : '–' ?></td><td class="text-xs"><?= e($c['profile_visibility']) ?></td></tr>
<?php endforeach; ?>
<?php if ($clubs === []): ?><tr><td colspan="7" class="text-zinc-500">Žádné kluby.</td></tr><?php endif; ?>
</table>
</section>
<section class="panel mt-4 overflow-x-auto"><h2 class="text-lg">Poslední přestupy</h2><?php $transfersList = $transfers; require __DIR__ . '/_transfers.php'; ?></section>
<?php endif; ?>
