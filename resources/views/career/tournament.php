<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var array<string, mixed> $state */
/** @var array<string, mixed> $info */
$base = '/app/career/' . $state['career']['id'];
$t = $info['tournament'];
$pageTitle = $t['name'];
$pageLead = career_label('tier', $t['tier']) . ', ' . career_date($t['start_date'], true, false) . ($t['end_date'] !== $t['start_date'] ? ' – ' . career_date($t['end_date'], true, true) : ' ' . substr((string) $t['start_date'], 0, 4))
    . ($t['city'] ? ', ' . $t['city'] : '') . ($t['venue'] ? ' (' . $t['venue'] . ')' : '') . '.';
$money = static fn (float $v): string => '£' . number_format($v, 0, ',', ' ');
$statusLabel = ['scheduled' => 'Naplánováno', 'in_progress' => 'Probíhá', 'completed' => 'Odehráno', 'cancelled' => 'Zrušeno'][$t['status']] ?? $t['status'];
$prizeNames = \App\Career\Import\PdcCatalogAdapter::RESULT_NAMES;
if (($info['structure'] ?? '') === 'groups') {
    // Výplaty ze skupin podle místa (viz TournamentStages::GROUP_PLACE_KEYS)
    foreach (\App\Career\Engine\TournamentStages::GROUP_PLACE_KEYS as $place => $key) {
        $prizeNames[$key] = $place . '. místo ve skupině';
    }
}
$standings = $info['standings'] ?? null;
// Pavouk: u skupin jen vyřazovací část, u ligy aktuální večer a play-off
$bracketRounds = $info['rounds'];
$bracketTitle = null;
if (($info['structure'] ?? 'knockout') === 'groups') {
    $bracketRounds = array_values(array_filter($info['rounds'], static fn (array $r): bool => $r['stage'] !== 'group'));
    $bracketTitle = 'Vyřazovací část';
} elseif (($info['structure'] ?? 'knockout') === 'league') {
    $night = 1;
    foreach ($info['rounds'] as $r) {
        if ($r['stage'] === 'night' && $r['matches'] !== []) {
            $night = (int) $r['stage_no'];
        }
    }
    $bracketRounds = array_values(array_filter($info['rounds'], static fn (array $r): bool => $r['stage'] === 'playoff' || ($r['stage'] === 'night' && (int) $r['stage_no'] === $night)));
    $bracketTitle = $night . '. večer a play-off';
}
// Okno pěti kol kolem aktuálního stavu: poslední kolo s vylosovanými zápasy a kola okolo
$lastDrawn = 0;
foreach ($bracketRounds as $i => $r) {
    if ($r['matches'] !== []) {
        $lastDrawn = $i;
    }
}
$from = max(0, min($lastDrawn - 3, count($bracketRounds) - 5));
$roundsShown = array_slice($bracketRounds, $from, 5);
$systemNames = ['pdc_order_of_merit' => 'PDC Order of Merit', 'protour_order_of_merit' => 'ProTour OoM', 'european_tour_order_of_merit' => 'European Tour OoM', 'players_championship_order_of_merit' => 'Players Championship OoM', 'challenge_tour_order_of_merit' => 'Challenge Tour OoM', 'development_tour_order_of_merit' => 'Development Tour OoM', 'qschool_order_of_merit' => 'Q-School OoM', 'regional_order_of_merit' => 'regionální žebříček', 'womens_series_order_of_merit' => "Women's Series OoM"];
?>
<main class="mx-auto w-full max-w-7xl">
<?php require __DIR__ . '/_section_header.php'; ?>
<div class="grid gap-4 lg:grid-cols-12">
<section class="panel lg:col-span-4">
<div class="flex items-center justify-between gap-3"><h2 class="text-lg">O turnaji</h2><span class="chip <?= $t['status'] === 'in_progress' ? 'bg-accent text-black' : 'bg-white/[.06] text-zinc-300' ?>"><?= e($statusLabel) ?></span></div>
<dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 text-sm [&_dt]:text-xs [&_dt]:text-zinc-500">
<div><dt>Pole</dt><dd><?= $t['entrants'] !== null ? (int) $t['entrants'] . ' hráčů' : ($t['field_size'] ? (int) $t['field_size'] . ' hráčů' : '–') ?></dd></div>
<div><dt>Účast</dt><dd><?= e(career_label('requirement', $t['entry_requirement'])) ?></dd></div>
<div><dt>Ranking</dt><dd><?= $t['is_ranking'] ? 'Ano' : 'Ne' ?></dd></div>
<div><dt>Tvoje účast</dt><dd><?= e(['registered' => 'Přihlášen', 'declined' => 'Vynecháno', 'withdrawn' => 'Odstoupil'][$t['user_entry']] ?? '–') ?></dd></div>
<?php if ($t['prize_fund']): ?><div class="col-span-2"><dt>Prize fund</dt><dd class="num"><?= e($money($t['prize_fund'])) ?></dd></div><?php endif; ?>
<?php foreach (['defending' => 'světový žebříček', 'defending_protour' => 'ProTour žebříček'] as $defKey => $defLabel): if (empty($t[$defKey])) { continue; } $d = $t[$defKey]; ?><div class="col-span-2"><dt><?= $t['status'] === 'completed' ? 'Obhajoval jsi' : 'Obhajuješ' ?> · <?= e($defLabel) ?></dt><dd class="num"><?= e($money((float) $d['amount'])) ?> <small class="text-xs text-zinc-500">(<?= e($prizeNames[$d['result']] ?? (string) $d['result']) ?> v roce <?= (int) $d['season'] ?>, odečte se ze žebříčku po skončení turnaje)</small></dd></div><?php endforeach; ?>
</dl>
<?php if ($t['winner']): ?>
<a class="mt-4 flex items-center gap-3 rounded-2xl bg-accent px-4 py-3 text-black" href="<?= e(url($base . '/players/' . $t['winner']['id'])) ?>"><?= dartiqo_i('trophy', 'size-5') ?><span><small class="block text-xs opacity-70">Vítěz</small><strong><?= e($t['winner']['name']) ?></strong></span></a>
<?php endif; ?>
<?php if (is_array($t['prize_money']) && $t['prize_money'] !== []): ?>
<h3 class="mt-5 text-sm font-semibold">Prize money<?= $t['prize_simulated'] ? ' (simulované částky)' : '' ?></h3>
<ul class="mt-2 grid gap-1 text-sm">
<?php foreach (array_reverse($t['prize_money'], true) as $key => $amount): ?>
<li class="flex justify-between gap-3"><span class="text-zinc-400"><?= e($prizeNames[$key] ?? $key) ?></span><span class="num"><?= $amount !== null ? e($money((float) $amount)) : 'neuvedeno' ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if (!empty($info['qualification'])): $q = $info['qualification']; $sched = $t['status'] === 'scheduled'; ?>
<h3 class="mt-5 text-sm font-semibold">Kvalifikace (pole <?= (int) $q['field_size'] ?> hráčů)</h3>
<p class="mt-2 flex items-start gap-2 text-sm <?= $q['qualified'] ? 'text-emerald-300' : 'text-zinc-300' ?>">
<span aria-hidden="true"><?= $q['qualified'] ? '✓' : '✕' ?></span>
<span><?= e($q['qualified'] ? ($sched ? 'Teď bys postoupil' : 'Kvalifikoval ses') : ($sched ? 'Teď bys nepostoupil' : 'Nekvalifikoval ses')) ?><?php if ($q['via']): ?><small class="block text-xs text-zinc-500"><?= e($q['via']) ?></small><?php endif; ?></span>
</p>
<ul class="mt-2 grid gap-1.5 text-xs text-zinc-400">
<?php foreach ($q['paths'] as $p): if ($p['system'] === null) { continue; } ?>
<li><span class="text-zinc-300"><?= e($p['label']) ?></span><br><?= $p['position'] !== null ? 'Jsi ' . (int) $p['position'] . '.' : 'V žebříčku zatím nejsi' ?><?= $p['last_position'] !== null ? ', postupuje se do ' . (int) $p['last_position'] . '. místa' : '' ?></li>
<?php endforeach; ?>
</ul>
<?php if ($sched): ?><p class="mt-2 text-xs text-zinc-500">Podle žebříčků k dnešku, rozhoduje stav v den startu.</p><?php endif; ?>
<?php endif; ?>
<p class="mt-4 text-xs text-zinc-500">
<?= $t['is_simulated'] ? 'Turnaj vygenerovala hra, nejde o oficiální turnaj PDC. ' : '' ?>
<?= $t['date_simulated'] && !$t['is_simulated'] ? 'Datum není ověřené, hra ho umístila na typický termín. ' : '' ?>
<?php if ($info['reference']): ?>Zdroj: <?= e((string) $info['reference']['source_name']) ?>, datum <?= e((string) ($info['reference']['date_status'] ?? '–')) ?>, prize money <?= e((string) ($info['reference']['prize_money_status'] ?? '–')) ?>.<?php endif; ?>
<?= $t['ranking_systems'] !== [] ? 'Započítává se do: ' . e(implode(', ', array_map(static fn ($c) => $systemNames[$c] ?? $c, $t['ranking_systems']))) . '.' : '' ?>
</p>
</section>

<section class="panel lg:col-span-8" aria-labelledby="bracket-title">
<div class="mb-4 flex items-end justify-between gap-3"><div><p class="eyebrow">Pavouk</p><h2 class="mt-1" id="bracket-title"><?= $bracketTitle !== null ? e($bracketTitle) : (count($bracketRounds) > count($roundsShown) ? 'Kola ' . ($from + 1) . '–' . ($from + count($roundsShown)) . ' z ' . count($bracketRounds) : 'Celý turnaj') ?></h2></div></div>
<?php if ($info['rounds'] === []): ?>
<p class="tile p-5 text-sm text-zinc-400">Pavouk se vylosuje v den startu turnaje.</p>
<?php else: ?>
<div class="flex gap-3 overflow-x-auto pb-2">
<?php foreach ($roundsShown as $r): ?>
<div class="flex w-56 shrink-0 flex-col">
<p class="mb-2 text-xs font-semibold text-zinc-400"><?= e($r['name']) ?> <span class="font-normal text-zinc-600"><?= e(career_date($r['date'], false, false)) ?>, <?= $r['sets_to_win'] > 1 ? 'na ' . $r['sets_to_win'] . ' sety' : 'na ' . $r['legs_to_win'] . ' legy' ?></span></p>
<div class="flex flex-1 flex-col justify-around gap-2">
<?php if ($r['matches'] === []): ?><p class="tile p-3 text-xs text-zinc-500">Los po předchozím kole.</p><?php endif; ?>
<?php foreach ($r['matches'] as $m): if ($m['status'] === 'bye' && count($r['matches']) > 8) { continue; } ?>
<div class="tile overflow-hidden text-xs <?= $m['is_user'] ? 'ring-accent/50!' : '' ?>">
<?php foreach ([['p1', 0], ['p2', 1]] as [$side, $i]): $pp = $m[$side]; $won = $pp && $m['winner_id'] === $pp['id']; ?>
<div class="flex items-center gap-2 px-2.5 py-1.5 <?= $i === 0 ? 'border-b border-white/[.05]' : '' ?> <?= $won ? 'text-zinc-100' : 'text-zinc-500' ?>">
<?php if ($pp): ?><a class="min-w-0 flex-1 truncate <?= $pp['is_user'] ? 'font-semibold text-accent' : '' ?> hover:underline" href="<?= e(url($base . '/players/' . $pp['id'])) ?>"><?= e($pp['name']) ?></a><?php else: ?><span class="flex-1 italic"><?= $m['status'] === 'bye' ? 'volný postup' : 'čeká se' ?></span><?php endif; ?>
<b class="num <?= $won ? 'text-accent' : '' ?>"><?= in_array($m['status'], ['completed', 'walkover'], true) ? ($m['status'] === 'walkover' ? ($won ? 'W' : '–') : (int) $m['score'][$i]) : '' ?></b>
</div>
<?php endforeach; ?>
</div>
<?php endforeach; ?>
</div>
</div>
<?php endforeach; ?>
</div>
<?php if ($roundsShown !== [] && $roundsShown[0]['matches'] !== [] && count($roundsShown[0]['matches']) > 16): ?><p class="mt-3 text-xs text-zinc-500">V prvních kolech velkého pole jsou volné postupy skryté.</p><?php endif; ?>
<?php endif; ?>
</section>
<?php if ($standings !== null): $league = $standings['type'] === 'league'; ?>
<section class="panel lg:col-span-12" aria-labelledby="standings-title">
<div class="mb-4 flex flex-wrap items-end justify-between gap-3">
<div><p class="eyebrow"><?= $league ? 'Liga' : 'Skupinová fáze' ?></p><h2 class="mt-1" id="standings-title"><?= $league ? 'Tabulka po večerech' : 'Skupiny' ?></h2></div>
<?php $tenLeague = $league && count($standings['tables'][0]['rows'] ?? []) > 8; ?>
<p class="text-xs text-zinc-500"><?= $league ? ($tenLeague ? 'Body za večer: vítěz, finalista, semifinalista. Po 15. večeru končí 9. a 10. místo, po 16. večeru jdou čtyři nejlepší na finálový večer.' : 'Body za večer: vítěz, finalista, semifinalista. První čtyři hrají play-off.') : '2 body za výhru, pak rozdíl legů. Dva nejlepší postupují do osmifinále.' ?></p>
</div>
<div class="grid gap-3 <?= $league ? '' : 'md:grid-cols-2' ?>">
<?php foreach ($standings['tables'] as $table): ?>
<div class="tile overflow-x-auto p-3">
<?php if (!$league): ?><p class="mb-2 text-xs font-semibold text-zinc-400"><?= e($table['label']) ?></p><?php endif; ?>
<table class="w-full text-xs">
<thead class="text-zinc-500"><tr class="text-left">
<th class="py-1 pr-2 font-normal">#</th><th class="py-1 pr-2 font-normal">Hráč</th>
<?php if ($league): ?><th class="py-1 pr-3 text-right font-normal">Večery</th><?php endif; ?>
<th class="py-1 pr-3 text-right font-normal">Z</th><th class="py-1 pr-3 text-right font-normal">V</th><th class="py-1 pr-3 text-right font-normal">Legy</th><th class="py-1 text-right font-normal">Body</th>
</tr></thead>
<tbody>
<?php foreach ($table['rows'] as $row): $pl = $row['player']; $diff = $row['legs_for'] - $row['legs_against']; ?>
<tr class="border-t border-white/[.05] <?= $row['advances'] ? 'text-zinc-100' : 'text-zinc-500' ?>">
<td class="num py-1.5 pr-2"><span class="<?= $row['advances'] ? 'text-accent' : '' ?>"><?= (int) $row['position'] ?></span></td>
<td class="w-full max-w-0 truncate py-1.5 pr-2"><?php if ($pl): ?><a class="hover:underline <?= $pl['is_user'] ? 'font-semibold text-accent' : '' ?> <?= !empty($row['eliminated']) ? 'line-through' : '' ?>" href="<?= e(url($base . '/players/' . $pl['id'])) ?>"><?= e($pl['name']) ?></a><?php endif; ?><?php if (!empty($row['eliminated'])): ?> <span class="text-[10px] uppercase tracking-wide text-red-400">vyřazen</span><?php endif; ?></td>
<?php if ($league): ?><td class="num whitespace-nowrap py-1.5 pr-3 text-right"><?= (int) $row['nights_won'] ?></td><?php endif; ?>
<td class="num whitespace-nowrap py-1.5 pr-3 text-right"><?= (int) $row['played'] ?></td>
<td class="num whitespace-nowrap py-1.5 pr-3 text-right"><?= (int) $row['won'] ?></td>
<td class="num whitespace-nowrap py-1.5 pr-3 text-right"><?= (int) $row['legs_for'] ?>:<?= (int) $row['legs_against'] ?> <span class="text-zinc-600">(<?= $diff > 0 ? '+' : '' ?><?= $diff ?>)</span></td>
<td class="num py-1.5 text-right font-semibold"><?= (int) $row['points'] ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endforeach; ?>
</div>
</section>
<?php endif; ?>
</div>
</main>
