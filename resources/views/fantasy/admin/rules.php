<?php /** @var array<string, mixed>|null $season */ ?>
<section class="panel mt-6">
<div class="flex flex-wrap items-start justify-between gap-3">
<div><h2 class="text-lg">Pravidla sezóny <?= $season ? '· ' . e($season['name']) : '' ?></h2>
<p class="mt-1 text-xs text-zinc-500">Zafixovaná při založení sezóny (přestupy, rotace, ekonomika, odměny). Změny v <a class="text-sky-300 hover:underline" href="<?= e(fa_url('settings')) ?>">Nastavení</a> (skupiny <?= e(implode(', ', $settings_groups)) ?>) platí pro nové sezóny; každé kolo si navíc při otevření uloží vlastní snímek.</p></div>
<?= fa_form('leaderboards', tr_btn('Přestavět žebříčky', 'btn-ghost h-9!'), 'inline', 'Přestavět žebříčky sezóny z uložených bodů?') ?>
</div>
<?= $season_rules === null ? '<p class="mt-2 text-sm text-zinc-500">Bez aktivní sezóny.</p>' : fa_json($season_rules) ?>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Taktické karty</h2>
<p class="mt-1 text-xs text-zinc-500">Vypnutí platí jen pro nové aktivace; už aktivované karty doběhnou podle pravidel svého kola.</p>
<table class="mt-3 <?= tr_table_class() ?> min-w-[760px]">
<tr><th>Karta</th><th>Účinek</th><th>Za sezónu</th><th>Profil</th><th>Použito</th><th>Stav</th></tr>
<?php foreach ($chips as $c): ?>
<tr><td><b><?= e($c['name']) ?></b><div class="text-[11px] text-zinc-500"><?= e($c['code']) ?></div></td><td class="text-xs text-zinc-300"><?= e($c['description']) ?></td><td class="num"><?= (int) $c['per_season'] ?>×</td><td class="text-xs"><?= e($c['requires_profile']) ?></td><td class="num"><?= (int) $c['used'] ?></td>
<td><?= fa_form('chip_toggle', tr_hidden(['code' => $c['code'], 'active' => (int) $c['is_active'] ? '0' : '1']) . '<div class="flex gap-1">' . fa_reason('Důvod', 'w-36') . tr_btn((int) $c['is_active'] ? 'Vypnout' : 'Zapnout', 'btn-ghost h-8!') . '</div>', 'inline') ?></td></tr>
<?php endforeach; ?>
</table>
</section>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
<section class="panel overflow-x-auto">
<h2 class="text-lg">Taktické role</h2>
<table class="mt-3 <?= tr_table_class() ?>"><tr><th>Role</th><th>Účinek</th><th>Profil</th></tr>
<?php foreach ($roles as $r): ?><tr><td><b><?= e($r['name']) ?></b> <?= (int) $r['is_active'] ? '' : fa_badge('VYPNUTO') ?></td><td class="text-xs text-zinc-300"><?= e($r['description']) ?></td><td class="text-xs"><?= e($r['requires_profile']) ?></td></tr><?php endforeach; ?>
</table>
</section>
<section class="panel overflow-x-auto">
<h2 class="text-lg">Rotace hráčů</h2>
<p class="mt-1 text-xs text-zinc-500">Nejčastěji nasazovaní hráči v sezóně (rezervovaná a spotřebovaná nasazení).</p>
<table class="mt-3 <?= tr_table_class() ?>"><tr><th>Hráč</th><th>Nasazení</th><th>Klubů</th></tr>
<?php foreach ($rotation as $r): ?><tr><td><a class="text-sky-300 hover:underline" href="<?= e(fa_url('players', ['id' => (int) $r['player_id']])) ?>"><?= e($r['display_name']) ?></a></td><td class="num"><?= (int) $r['uses'] ?></td><td class="num"><?= (int) $r['clubs'] ?></td></tr><?php endforeach; ?>
<?php if ($rotation === []): ?><tr><td colspan="3" class="text-zinc-500">Zatím žádná nasazení.</td></tr><?php endif; ?>
</table>
</section>
</div>
