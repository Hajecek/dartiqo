<?php /** @var list<array<string, mixed>> $leagues */ ?>
<section class="panel mt-6 overflow-x-auto">
<div class="flex flex-wrap items-end justify-between gap-3">
<h2 class="text-lg">Ligy</h2>
<form method="get" action="<?= e(fa_url('leagues')) ?>" class="flex gap-1"><input name="q" value="<?= e($query) ?>" placeholder="Název nebo kód" class="h-8! w-56 text-xs"><button class="btn-ghost h-8!">Hledat</button></form>
</div>
<table class="mt-3 <?= tr_table_class() ?> min-w-[860px]">
<tr><th>Liga</th><th>Typ</th><th>Viditelnost</th><th>Vlastník</th><th>Členové</th><th>Od kola</th><th>Stav</th><th></th></tr>
<?php foreach ($leagues as $l): ?>
<tr><td><b><?= e($l['name']) ?></b><div class="text-[11px] text-zinc-500"><?= e((string) $l['description']) ?></div></td><td class="text-xs"><?= e($l['type']) ?></td><td class="text-xs"><?= e($l['visibility']) ?></td>
<td class="text-xs"><?= $l['owner_club_id'] ? '<a class="text-sky-300 hover:underline" href="' . e(fa_url('clubs', ['id' => (int) $l['owner_club_id']])) . '">' . e((string) $l['owner_name']) . '</a>' : '–' ?></td>
<td class="num"><?= (int) $l['members'] ?> / <?= (int) $l['max_members'] ?></td><td class="num"><?= (int) $l['start_gameweek_sequence'] ?></td><td><?= fa_badge($l['status']) ?></td>
<td><?php if ($l['status'] === 'ACTIVE'): ?><?= fa_form('league_archive', tr_hidden(['league' => (int) $l['id']]) . '<div class="flex gap-1">' . fa_reason('Důvod (např. nevhodný název)', 'w-48') . tr_btn('Archivovat', 'btn-ghost h-8!') . '</div>', 'inline', 'Archivovat ligu? Zmizí z výpisů, pozvánky se zruší.') ?><?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if ($leagues === []): ?><tr><td colspan="8" class="text-zinc-500">Žádné ligy.</td></tr><?php endif; ?>
</table>
</section>
