<?php /** @var int $season @var list<int|string> $seasons @var list<array<string, mixed>> $tournaments @var array<string, mixed> $proposal @var list<array<string, mixed>> $fantasySeasons @var array<string, mixed>|null $detail */ ?>
<section class="panel mt-6">
<div class="flex flex-wrap items-center justify-between gap-2">
<h2 class="text-lg">Turnaje sezóny <?= (int) $season ?></h2>
<nav class="flex flex-wrap gap-1 text-xs"><?php foreach ($seasons as $s): ?><a class="rounded-full px-2 py-1 <?= (int) $s === $season ? 'bg-white/15' : 'bg-white/5' ?>" href="<?= e(fa_url('data', ['season' => (int) $s])) ?>"><?= (int) $s ?></a><?php endforeach; ?></nav>
</div>
<div class="mt-3 overflow-x-auto">
<table class="<?= tr_table_class() ?> min-w-[980px]">
<tr><th>Turnaj</th><th>Termín</th><th>Kategorie</th><th>Ověření</th><th>Zápasy (VERIFIED)</th><th>Listina</th><th>Sync</th></tr>
<?php foreach ($tournaments as $t): ?>
<tr><td><a class="text-sky-300 hover:underline" href="<?= e(fa_url('data', ['season' => $season, 't' => (int) $t['id']])) ?>"><?= e($t['name']) ?></a><div class="text-[11px] text-zinc-500"><?= e($t['external_code']) ?><?= (int) $t['fantasy_eligible'] ? ' · fantasy' : '' ?></div></td>
<td class="text-xs"><?= $t['start_date'] ? tr_date($t['start_date']) . ' – ' . tr_date($t['end_date']) : '<span class="text-zinc-500">TBC</span>' ?><div><?= fa_badge($t['status']) ?></div></td>
<td class="text-xs"><?= e($t['category']) ?><div class="text-zinc-500"><?= e((string) $t['format_type']) ?> · <?= e((string) ($t['venue'] ?? '')) ?></div></td>
<td><?= fa_badge($t['verification_status']) ?></td><td class="num text-xs"><?= (int) $t['matches'] ?> (<?= (int) $t['verified'] ?>)</td><td class="num text-xs"><?= (int) $t['entries'] ?></td>
<td class="text-xs"><?= e(tr_ago($t['last_synced_at'])) ?><?= (int) $t['data_stale'] ? ' ' . fa_badge('NEAKTUÁLNÍ') : '' ?></td></tr>
<?php endforeach; ?>
</table>
</div>
</section>

<?php if ($detail !== null): $t = $detail['t']; ?>
<section class="panel mt-4">
<h2 class="text-lg"><?= e($t['name']) ?> <?= fa_badge($t['verification_status']) ?></h2>
<p class="mt-1 text-xs text-zinc-500">Pokrytí statistik v <?= (int) $detail['coverage']['matches'] ?> odehraných zápasech – bodovat jde jen to, co je u všech (100 %):</p>
<div class="mt-2 flex flex-wrap gap-2 text-[11px]"><?php foreach ($detail['coverage']['fields'] as $k => $v): ?><span class="rounded-full px-2 py-0.5 <?= $v >= 100 ? 'bg-emerald-500/15 text-emerald-300' : ($v > 0 ? 'bg-amber-500/15 text-amber-200' : 'bg-white/5 text-zinc-500') ?>"><?= e($k) ?> <?= e((string) $v) ?> %</span><?php endforeach; ?></div>
<?php if ($detail['citations'] !== []): ?><p class="mt-3 text-xs text-zinc-500">Zdroje termínu: <?= implode(', ', array_map(static fn (array $c): string => tr_link($c['url'], 40) . ((int) $c['is_official'] ? ' (oficiální)' : ''), array_slice($detail['citations'], 0, 6))) ?></p><?php endif; ?>
<div class="mt-3 overflow-x-auto">
<table class="<?= tr_table_class() ?> min-w-[860px]">
<tr><th>Kolo</th><th>Zápas</th><th>Skóre</th><th>Stav</th><th>Ověření</th><th>Rev.</th><th></th></tr>
<?php foreach ($detail['matches'] as $m): ?>
<tr><td class="text-xs"><?= e($m['round_code']) ?></td><td class="text-sm"><?= e((string) $m['a_name']) ?> – <?= e((string) ($m['b_name'] ?? 'bye')) ?></td>
<td class="num"><?= $m['format'] === 'SETS' ? (int) $m['sets_a'] . ':' . (int) $m['sets_b'] . ' s' : (($m['legs_a'] ?? '–') . ':' . ($m['legs_b'] ?? '–')) ?></td>
<td><?= fa_badge($m['status']) ?></td><td><?= fa_badge($m['verification_status']) ?><div class="text-[11px] text-zinc-500"><?= e((string) $m['verification_method']) ?></div></td><td class="num text-xs"><?= (int) $m['revision'] ?></td>
<td><a class="text-xs text-sky-300 hover:underline" href="<?= e(url('/app/admin/fantasy/match/' . (int) $m['id'])) ?>" target="_blank">JSON</a></td></tr>
<?php endforeach; ?>
</table>
</div>
<?php if ($detail['entries'] !== []): ?>
<details class="mt-3"><summary class="cursor-pointer text-sm">Startovní listina (<?= count($detail['entries']) ?>)</summary>
<ul class="mt-2 grid gap-1 text-xs sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($detail['entries'] as $e): ?><li><?= fa_badge($e['status']) ?> <?= e($e['display_name']) ?> <?= $e['seed'] ? '(' . (int) $e['seed'] . ')' : '' ?> <span class="text-zinc-500"><?= e($e['verification_status']) ?></span></li><?php endforeach; ?></ul>
</details>
<?php endif; ?>
</section>
<?php endif; ?>

<section class="panel mt-4">
<h2 class="text-lg">Návrh herních kol z kalendáře</h2>
<p class="mt-1 text-xs text-zinc-500">Jen turnaje s potvrzeným termínem; po sobě jdoucí Players Championship na stejném místě = jedno kolo. Kola vzniknou jako DRAFT a otevřít je jde až s ověřenou startovní listinou. <?= (int) $proposal['unverified'] ?> turnajů v návrhu zatím nemá ověřený termín.</p>
<?php if ($proposal['overlaps'] !== []): ?><p class="mt-2 text-xs text-amber-200">Překryvy: <?= e(implode('; ', array_map(static fn (array $o): string => $o['a'] . ' × ' . $o['b'], $proposal['overlaps']))) ?></p><?php endif; ?>
<?php if ($proposal['missing_dates'] !== []): ?><p class="mt-1 text-xs text-zinc-500">Bez termínu (TBC): <?= e(implode(', ', $proposal['missing_dates'])) ?></p><?php endif; ?>
<ol class="mt-3 grid gap-1 text-xs sm:grid-cols-2">
<?php foreach ($proposal['gameweeks'] as $g): ?><li><b><?= (int) $g['sequence'] ?>.</b> <?= e($g['name']) ?> · <?= tr_date($g['starts_on']) ?><?= $g['is_major'] ? ' · MAJOR' : '' ?> · <?= e($g['scoring_profile']) ?><?= array_filter($g['tournaments'], static fn (array $x): bool => !$x['verified']) ? ' <span class="text-amber-200">neověřeno</span>' : '' ?></li><?php endforeach; ?>
</ol>
<?php if ($fantasySeasons !== [] && $proposal['gameweeks'] !== []): ?>
<?= fa_form('apply_proposal', tr_hidden(['season' => $season]) . '<div class="mt-3 flex flex-wrap items-end gap-2"><label class="m-0!"><span class="mb-1 block text-xs">Fantasy sezóna</span><select name="fantasy_season" class="h-9!">' . implode('', array_map(static fn (array $s): string => '<option value="' . (int) $s['id'] . '">' . e($s['name'] . ' (' . $s['status'] . ')') . '</option>', $fantasySeasons)) . '</select></label>' . tr_btn('Založit kola (DRAFT)', 'btn-primary h-9!') . '</div>', 'block', 'Založit z návrhu herní kola ve stavu DRAFT? Turnaje, které už v nějakém kole jsou, se přeskočí.') ?>
<?php endif; ?>
</section>
