<?php /** @var list<array<string, mixed>> $matches */ ?>
<section class="panel mt-6 overflow-x-auto">
<div class="flex flex-wrap items-end justify-between gap-3">
<h2 class="text-lg">Výsledky a opravy</h2>
<form method="get" action="<?= e(fa_url('results')) ?>" class="flex flex-wrap gap-1">
<select name="t" class="w-auto! h-8! text-xs"><option value="">Všechny turnaje v kolech</option><?php foreach ($tournaments as $t): ?><option value="<?= (int) $t['id'] ?>"<?= (int) $t['id'] === $tournament_id ? ' selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select>
<select name="filter" class="w-auto! h-8! text-xs"><option value="">Vše</option><option value="unverified"<?= $filter === 'unverified' ? ' selected' : '' ?>>Odehrané neověřené</option></select>
<button class="btn-ghost h-8!">Filtrovat</button>
</form>
</div>
<p class="mt-1 text-xs text-zinc-500">Oprava zapíše novou revizi zápasu (s původním stavem), označí ji jako ručně ověřenou se zdrojem a zařadí přepočet bodů všech kol s turnajem. Výsledky se nedomýšlejí: oprav jen podle oficiálního zdroje.</p>
<table class="mt-3 <?= tr_table_class() ?> min-w-[980px]">
<tr><th>Zápas</th><th>Kolo turnaje</th><th>Výsledek</th><th>Stav</th><th>Rev.</th><th>Oprava</th></tr>
<?php foreach ($matches as $m): ?>
<tr><td><b><?= e($m['a_name']) ?></b> – <b><?= e((string) ($m['b_name'] ?? 'bye')) ?></b><div class="text-[11px] text-zinc-500"><?= e($m['tournament_name']) ?> · <?= e((string) ($m['scheduled_at'] ?? '')) ?></div></td>
<td class="text-xs"><?= e($m['round_code']) ?></td>
<td class="num text-sm"><?= $m['sets_a'] !== null ? (int) $m['sets_a'] . ':' . (int) $m['sets_b'] . ' s · ' : '' ?><?= $m['legs_a'] !== null ? (int) $m['legs_a'] . ':' . (int) $m['legs_b'] : '–' ?><div class="text-[11px] text-zinc-500"><?= e((string) $m['result_type']) ?> <?= $m['winner'] === 'PLAYER_A' ? '← vítěz' : ($m['winner'] === 'PLAYER_B' ? 'vítěz →' : '') ?></div></td>
<td><?= fa_badge($m['status']) ?> <?= fa_badge($m['verification_status']) ?></td><td class="num"><?= (int) $m['revision'] ?></td>
<td><details><summary class="cursor-pointer text-xs text-sky-300">Opravit</summary>
<?= fa_form('match_correct', tr_hidden(['match' => (int) $m['id']]) . '<div class="mt-2 flex flex-wrap items-center gap-1 text-xs">'
    . '<select name="result_type" class="w-auto! h-8! text-xs">' . implode('', array_map(static fn (string $x): string => '<option' . ($x === ($m['result_type'] ?? 'PLAYED') ? ' selected' : '') . '>' . $x . '</option>', ['PLAYED', 'WALKOVER', 'RETIREMENT', 'BYE'])) . '</select>'
    . 'legy <input name="legs_a" type="number" min="0" max="99" value="' . e((string) $m['legs_a']) . '" class="h-8! w-14 text-xs">:<input name="legs_b" type="number" min="0" max="99" value="' . e((string) $m['legs_b']) . '" class="h-8! w-14 text-xs">'
    . ' sety <input name="sets_a" type="number" min="0" max="99" value="' . e((string) $m['sets_a']) . '" class="h-8! w-14 text-xs">:<input name="sets_b" type="number" min="0" max="99" value="' . e((string) $m['sets_b']) . '" class="h-8! w-14 text-xs">'
    . '<select name="winner" class="w-auto! h-8! text-xs"><option value="PLAYER_A"' . ($m['winner'] === 'PLAYER_A' ? ' selected' : '') . '>vítěz A</option><option value="PLAYER_B"' . ($m['winner'] === 'PLAYER_B' ? ' selected' : '') . '>vítěz B</option></select></div>'
    . '<div class="mt-1 flex gap-1"><input name="note" required minlength="5" maxlength="400" placeholder="Zdroj opravy (URL)" class="h-8! w-64 text-xs">' . tr_btn('Uložit opravu', 'btn-primary h-8!') . '</div>', 'block', 'Opravit výsledek? Vznikne nová revize a body se přepočítají.') ?>
</details></td></tr>
<?php endforeach; ?>
<?php if ($matches === []): ?><tr><td colspan="6" class="text-zinc-500">Žádné zápasy.</td></tr><?php endif; ?>
</table>
</section>
