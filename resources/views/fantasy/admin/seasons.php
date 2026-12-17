<?php /** @var list<array<string, mixed>> $seasons */
$next = ['DRAFT' => ['UPCOMING', 'ACTIVE'], 'UPCOMING' => ['ACTIVE', 'DRAFT'], 'ACTIVE' => ['FINISHED'], 'FINISHED' => ['ARCHIVED'], 'ARCHIVED' => []];
?>
<section class="panel mt-6 overflow-x-auto">
<h2 class="text-lg">Sezóny</h2>
<p class="mt-1 text-xs text-zinc-500">Pravidla sezóny (velikost týmu, přestupy, rotace, odměny) se zafixují při založení podle aktuálního nastavení. Pozdější změna nastavení je nepřepíše.</p>
<table class="mt-3 <?= tr_table_class() ?> min-w-[860px]">
<tr><th>Kód</th><th>Název</th><th>Stav</th><th>Období</th><th>Kapitál</th><th>Kola / kluby</th><th>Změna stavu</th></tr>
<?php foreach ($seasons as $s): ?>
<tr><td><b><?= e($s['code']) ?></b><div class="text-[11px] text-zinc-500">PDC <?= (int) $s['pro_season'] ?></div></td><td><?= e($s['name']) ?></td><td><?= fa_badge($s['status']) ?></td>
<td class="text-xs"><?= tr_date($s['starts_on']) ?> – <?= tr_date($s['ends_on']) ?></td><td class="num"><?= fa_money($s['starting_budget']) ?></td>
<td class="num"><a class="text-sky-300 hover:underline" href="<?= e(fa_url('gameweeks', ['season' => (int) $s['id']])) ?>"><?= (int) $s['gameweeks'] ?></a> / <?= (int) $s['clubs'] ?></td>
<td><?php if ($next[$s['status']] !== []): ?><?= fa_form('season_status', tr_hidden(['season' => (int) $s['id']]) . '<div class="flex gap-1"><select name="status" class="w-auto! h-8! text-xs">' . implode('', array_map(static fn (string $o): string => '<option>' . $o . '</option>', $next[$s['status']])) . '</select>' . fa_reason('Důvod', 'w-40') . tr_btn('Změnit', 'btn-ghost h-8!') . '</div>', 'inline', 'Změnit stav sezóny?') ?><?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if ($seasons === []): ?><tr><td colspan="7" class="text-zinc-500">Žádná sezóna.</td></tr><?php endif; ?>
</table>
</section>

<section class="panel mt-4">
<h2 class="text-lg">Nová sezóna</h2>
<?= fa_form('season_create', '<div class="mt-3 grid gap-2 sm:grid-cols-6">
<input name="code" required pattern="[A-Za-z0-9_-]{2,16}" placeholder="Kód (např. 2027)" class="text-sm">
<input name="name" required minlength="3" maxlength="80" placeholder="Název" class="text-sm sm:col-span-2">
<input name="pro_season" type="number" min="2000" max="2100" required placeholder="Rok PDC" class="text-sm">
<input name="starts_on" type="date" class="text-sm"><input name="ends_on" type="date" class="text-sm">
</div><div class="mt-3">' . tr_btn('Založit sezónu (DRAFT)', 'btn-primary h-9!') . '</div>', 'block') ?>
<p class="mt-2 text-xs text-zinc-500">Kalendář turnajů importuješ v <a class="text-sky-300 hover:underline" href="<?= e(fa_url('data')) ?>">Turnaje a data</a>; z návrhu kalendáře pak vzniknou kola.</p>
</section>
