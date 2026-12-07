<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';

use App\Career\Support\CareerInput;
use App\Career\Support\GameDate;

/** @var array<string, mixed> $state */
/** @var list<array<string, mixed>> $calendar */
$c = $state['career'];
$p = $state['player'];
$a = $p['attributes'];
$pending = $state['pending_decision'];
$seasonInfo = $state['season'];
$today = (string) $c['current_game_date'];
$seasonYear = (int) $c['current_season'];
$base = '/app/career/' . $c['id'];
$monthNames = ['leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad', 'prosinec'];
$weekdaysShort = ['Ne', 'Po', 'Út', 'St', 'Čt', 'Pá', 'So'];
$playerName = trim($p['first_name'] . ' ' . $p['last_name']);
$initials = mb_substr((string) $p['first_name'], 0, 1) . mb_substr((string) $p['last_name'], 0, 1);
$shortDate = static fn (string $date): string => (int) substr($date, 8, 2) . '. ' . (int) substr($date, 5, 2) . '.';
$dayLabel = static fn (string $date): string => $weekdaysShort[(int) gmdate('w', strtotime($date . ' 12:00 UTC'))] . ' ' . $shortDate($date);

// Úrovně okruhu = barvy v kalendáři
$levels = [
    'regional' => ['Regionální', '#38bdf8'],
    'qschool' => ['Q-School', '#f472b6'],
    'challenge' => ['Challenge / Development', '#34d399'],
    'protour' => ['ProTour', '#faff00'],
    'european' => ['European Tour', '#a78bfa'],
    'world_series' => ['World Series', '#2dd4bf'],
    'major' => ['Major', '#fb923c'],
];
$levelOf = static fn (string $tier): string => match ($tier) {
    'development', 'challenge' => 'challenge',
    'amateur', 'other', 'regional' => 'regional',
    default => $tier,
};

// Sezóna: prize money do žebříčku podle herního data (z transakcí, ne ukázková data)
/** @var list<array<string, mixed>> $pointsLog */
/** @var list<array<string, mixed>> $results */
$systemNames = [
    'pdc_order_of_merit' => 'PDC Order of Merit', 'protour_order_of_merit' => 'ProTour Order of Merit', 'european_tour_order_of_merit' => 'European Tour Order of Merit',
    'players_championship_order_of_merit' => 'Players Championship OoM', 'challenge_tour_order_of_merit' => 'Challenge Tour Order of Merit',
    'development_tour_order_of_merit' => 'Development Tour Order of Merit', 'womens_series_order_of_merit' => "Women's Series OoM",
    'qschool_order_of_merit' => 'Q-School Order of Merit', 'regional_order_of_merit' => 'Regionální žebříček',
];
$myRank = $state['rankings'][$ladderSystem] ?? null;
$seasonStart = sprintf('%04d-01-01', $seasonYear);
$money = static fn (float|int $v): string => '£' . number_format((float) $v, 0, ',', ' ');
$seasonLog = array_values(array_filter($pointsLog, static fn (array $r): bool => (float) $r['amount'] > 0 && $r['earned_on'] >= $seasonStart && $r['name'] !== null));
$running = 0.0;
$chartPoints = [];
$chartDays = max(1, GameDate::diffDays($seasonStart, $today));
$toX = static fn (string $date): float => round(max(0, min(1, GameDate::diffDays($seasonStart, $date) / $chartDays)) * 100, 2);
foreach ($seasonLog as $r) {
    $running += (float) $r['amount'];
    $chartPoints[] = ['date' => $r['earned_on'], 'name' => $r['name'], 'gain' => (float) $r['amount'], 'total' => $running];
}
$chartMax = max(400, (int) (ceil($running / 4 / 100) * 100 * 4) ?: 400);
$toY = static fn (float $v): float => round(100 - $v / $chartMax * 100, 2);
foreach ($chartPoints as &$point) {
    $point['x'] = $toX($point['date']);
    $point['y'] = $toY($point['total']);
}
unset($point);
$chartLine = '0,100 ' . implode(' ', array_map(static fn (array $p): string => $p['x'] . ',' . $p['y'], $chartPoints)) . ' 100,' . $toY($running);
$chartTicks = [[$seasonStart, 0]];
for ($m = 2; $m <= 12; $m++) {
    $tick = sprintf('%04d-%02d-01', $seasonYear, $m);
    if ($tick < $today) {
        $chartTicks[] = [$tick, $toX($tick)];
    }
}
$resultByTournament = [];
foreach ($results as $r) {
    $resultByTournament[$r['tournament_id']] = $r;
}
$season = [
    'points' => $running,
    'played' => count($results),
    'wins' => count(array_filter($results, static fn (array $r): bool => in_array($r['result_key'], ['winner', 'runner_up', 'semi_final'], true))),
    'titles' => count(array_filter($results, static fn (array $r): bool => $r['result_key'] === 'winner')),
    'registered' => count(array_filter($calendar, static fn (array $t): bool => $t['entry'] === 'registered')),
];

// Kariérní mapa podle skutečného stavu hráče
$tiers = [
    ['Amatér', 'Regionální open turnaje'],
    ['Regionální okruh', 'Challenge a Development Tour'],
    ['Q-School', 'Boj o Tour Card'],
    ['Tour Card', 'ProTour a European Tour'],
    ['Major turnaje', 'Pozvánky podle žebříčku'],
    ['Mistr světa', 'World Championship'],
];
$currentTier = $p['tour_card']['holder'] ? 3 : match ($c['start_level']) { 'regional' => 1, 'qschool' => 2, 'tour_card' => 3, default => 0 };

// Kalendář: měsíce sezóny, začíná se měsícem herního data
$calMonths = array_map(static fn (int $m): string => sprintf('%04d-%02d', $seasonYear, $m), range(1, 12));
$startMonth = (int) (array_search(substr($today, 0, 7), $calMonths, true) ?: 0);
$eventsByDay = [];
foreach ($calendar as $t) {
    for ($d = $t['start_date']; $d <= $t['end_date']; $d = GameDate::addDays($d, 1)) {
        $eventsByDay[$d][] = $t;
    }
}
$format = static function (array $t): string {
    $parts = [];
    $parts[] = $t['end_date'] !== $t['start_date'] ? ((int) substr($t['start_date'], 8, 2) . '.–' . (int) substr($t['end_date'], 8, 2) . '. ' . (int) substr($t['end_date'], 5, 2) . '.') : '1 den';
    if ($t['city']) {
        $parts[] = $t['city'];
    }
    $parts[] = career_label('requirement', $t['entry_requirement']);

    return implode(', ', $parts);
};
$advanceMin = GameDate::addDays($today, 1);
$advanceMax = GameDate::addDays($today, CareerInput::MAX_ADVANCE_DAYS);
?>
<main class="@container/dash mx-auto w-full max-w-7xl" data-career-root data-career-base="<?= e(url($base)) ?>" data-version="<?= (int) $c['state_version'] ?>">
<header class="mb-8 flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
<div class="min-w-0">
<a class="link-accent" href="<?= e(url('/app/career')) ?>"><?= dartiqo_i('back') ?>Všechny kariéry</a>
<h1 class="mt-3 truncate"><?= e($c['name']) ?></h1>
<p class="mt-1 max-w-xl text-sm text-zinc-400">Herní den <b class="text-zinc-100"><?= e(career_weekday($today)) ?> <?= (int) substr($today, 8, 2) ?>. <?= e(career_month($today)) ?> <?= e(substr($today, 0, 4)) ?></b>. Čas běží jen když hraješ, ukládá se automaticky.</p>
</div>
<div class="flex flex-wrap items-center gap-2">
<span class="pill"><?= dartiqo_i('trophy', 'text-accent') ?><span>Tituly</span><b><?= $season['titles'] ?></b></span>
<?php if ($pending === null): ?>
<details class="relative">
<summary class="pill cursor-pointer list-none"><?= dartiqo_i('clock') ?><span>Posunout čas</span></summary>
<div class="absolute top-12 right-0 z-30 flex w-64 flex-col gap-1 rounded-2xl border border-white/10 bg-zinc-900 p-2 shadow-xl">
<button class="rounded-xl px-3 py-2 text-left text-sm hover:bg-white/[.06]" type="button" data-advance="day">O jeden den</button>
<button class="rounded-xl px-3 py-2 text-left text-sm hover:bg-white/[.06]" type="button" data-advance="next_tournament">K nejbližšímu turnaji</button>
<form class="flex flex-col gap-2 border-t border-white/[.06] p-2 pt-3" data-advance-until>
<label class="m-0!" for="until">Simulovat do data</label>
<input id="until" type="date" name="until" min="<?= e($advanceMin) ?>" max="<?= e($advanceMax) ?>" required>
<button class="btn-primary h-9!" type="submit">Posunout</button>
</form>
</div>
</details>
<button class="btn-primary" type="button" data-advance="next_event"><?= dartiqo_i('arrow') ?>Pokračovat</button>
<?php else: ?>
<span class="pill text-accent"><?= dartiqo_i('clock') ?><span>Čas stojí, čeká rozhodnutí</span></span>
<?php endif; ?>
</div>
</header>
<?php require __DIR__ . '/_nav.php'; ?>

<?php if ($c['game_status'] === 'in_match'): ?>
<section class="panel mb-4 border-accent/50!" aria-label="Rozehraný zápas">
<p class="eyebrow">Rozehraný zápas</p>
<h2 class="mt-1">Zápas běží v aplikaci Dartiqo</h2>
<p class="mt-2 text-sm text-zinc-400">Dohraj ho v aplikaci, nebo ho tady nech dosimulovat od aktuálního skóre. Herní čas mezitím stojí.</p>
<div class="mt-4 flex flex-wrap gap-2" data-decision="<?= (int) ($pending['event_id'] ?? 0) ?>">
<button class="btn-primary" type="button" data-choice="simulate">Dosimulovat zápas</button>
<button class="btn-ghost" type="button" data-choice="withdraw">Vzdát zápas</button>
</div>
</section>
<?php elseif ($pending !== null): $t = $pending['tournament']; ?>
<section class="panel mb-4 border-accent/50!" aria-labelledby="decision-title" data-decision="<?= (int) $pending['event_id'] ?>">
<span class="pointer-events-none absolute -top-24 -left-16 -z-10 size-72 rounded-full bg-accent/15 blur-3xl" aria-hidden="true"></span>
<div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
<div class="min-w-0">
<p class="eyebrow"><?= e(career_label('event', $pending['type'])) ?>, <?= e($dayLabel($pending['date'])) ?></p>
<h2 id="decision-title" class="mt-1"><?= e($t['name'] ?? $pending['title']) ?></h2>
<?php if ($t): ?>
<p class="mt-2 text-sm text-zinc-400"><?= e(career_label('tier', $t['tier'])) ?>, začíná <?= e($dayLabel($t['start_date'])) ?><?= $t['city'] ? ', ' . e($t['city']) : '' ?><?= $t['field_size'] ? ', ' . (int) $t['field_size'] . ' hráčů' : '' ?>.<?= !empty($pending['payload']['deadline_simulated']) ? ' Uzávěrka registrace je simulovaná.' : '' ?><?= $t['is_simulated'] ? ' Turnaj vygenerovala hra, nejde o oficiální turnaj PDC.' : '' ?></p>
<?php endif; ?>
<?php if ($pending['type'] === 'round' && $pending['match']): $mm = $pending['match']; $op = $mm['opponent']; ?>
<div class="tile mt-4 flex flex-wrap items-center gap-x-6 gap-y-2 p-4 text-sm">
<span><span class="text-zinc-500"><?= e($mm['round']) ?> proti</span> <a class="font-semibold text-zinc-100 hover:text-accent" href="<?= e(url($base . '/players/' . $op['id'])) ?>"><?= e($op['name']) ?></a> <span class="text-zinc-500"><?= e($op['country']) ?><?= $op['oom'] ? ', #' . (int) $op['oom'] . ' PDC OoM' : '' ?></span></span>
<span class="text-zinc-400">průměr <b class="num text-zinc-100"><?= number_format($op['average'], 1, ',', '') ?></b>, checkout <b class="num text-zinc-100"><?= number_format($op['checkout_pct'], 1, ',', '') ?> %</b></span>
<span class="text-zinc-400"><?= $mm['sets_to_win'] > 1 ? 'Na ' . (int) $mm['sets_to_win'] . ' vítězné sety (sety na ' . (int) $mm['legs_to_win'] . ' legy)' : 'Na ' . (int) $mm['legs_to_win'] . ' vítězných legů' ?></span>
</div>
<?php elseif ($pending['type'] === 'season_end'): ?>
<p class="mt-2 text-sm text-zinc-400">Sezóna <?= $seasonYear ?> je u konce. Uzavře se žebříček, rozdají se Tour Card a vznikne kalendář další sezóny.</p>
<?php endif; ?>
</div>
<div class="flex flex-wrap gap-2 lg:justify-end">
<?php $webOptions = array_values(array_filter($pending['options'], static fn (array $o): bool => $o['choice'] !== 'play')); foreach ($webOptions as $i => $o): ?>
<button class="<?= $i === 0 && $o['available'] ? 'btn-primary' : 'btn-ghost' ?> disabled:cursor-not-allowed disabled:opacity-40" type="button" data-choice="<?= e($o['choice']) ?>"<?= $o['available'] ? '' : ' disabled title="' . e((string) $o['note']) . '"' ?>><?= e($o['label']) ?></button>
<?php endforeach; ?>
</div>
</div>
<?php if ($pending['type'] === 'round'): ?>
<p class="mt-4 text-xs text-zinc-500">Odehrát zápas osobně, šipku po šipce, můžeš v aplikaci Dartiqo (Kariéra). Tady ho můžeš nechat simulovat.</p>
<?php endif; ?>
</section>
<?php endif; ?>
<p class="mb-4 hidden rounded-2xl bg-rose-500/10 px-4 py-3 text-sm text-rose-300" data-form-error role="alert"></p>

<div class="grid gap-4 @4xl/dash:grid-cols-12">

<section class="panel flex flex-col sm:p-7! @4xl/dash:col-span-8" id="season-points" aria-labelledby="season-title">
<span class="pointer-events-none absolute -top-32 -left-24 -z-10 size-96 rounded-full bg-accent/20 blur-3xl" aria-hidden="true"></span>
<span class="pointer-events-none absolute -right-24 -bottom-32 -z-10 size-80 rounded-full bg-emerald-400/10 blur-3xl" aria-hidden="true"></span>
<div class="flex flex-wrap items-center justify-between gap-3">
<p class="eyebrow" id="season-title">Prize money do žebříčku · Sezóna <?= $seasonYear ?></p>
<?php if ($myRank): ?>
<span class="chip bg-accent text-black shadow-[0_6px_18px_-6px_#faff0080]"><?= dartiqo_i('trophy', 'size-3') ?>#<?= (int) $myRank['position'] ?> <?= e($systemNames[$ladderSystem] ?? '') ?></span>
<?php else: ?>
<span class="chip bg-white/[.06] text-zinc-300"><?= dartiqo_i('trophy', 'size-3') ?>Zatím bez pozice</span>
<?php endif; ?>
</div>
<div class="mt-5 flex flex-wrap items-end gap-x-5 gap-y-3">
<strong class="num block text-[4rem] leading-[.8] tracking-[-.06em] text-accent drop-shadow-[0_0_30px_#faff0040] sm:text-[6rem]"><?= e($money($season['points'])) ?></strong>
<small class="block pb-1 text-sm text-zinc-400">v sezóně do žebříčku<span class="block text-xs text-zinc-500">stav k <?= e($shortDate($today)) ?> (herní datum)<?= $myRank ? ', v žebříčku celkem ' . e($money($myRank['amount'])) : '' ?></span></small>
</div>

<div class="mt-8 grid grid-cols-[2.5rem_minmax(0,1fr)] gap-x-2">
<div class="relative h-44 text-right text-[10px] text-zinc-500 sm:h-52" aria-hidden="true">
<?php for ($g = 0; $g <= 4; $g++): ?>
<span class="num absolute right-0 -translate-y-1/2" style="top:<?= 100 - $g * 25 ?>%"><?= e($chartMax >= 4000 ? number_format($chartMax / 4 * $g / 1000, 0, ',', ' ') . 'k' : number_format($chartMax / 4 * $g, 0, ',', ' ')) ?></span>
<?php endfor; ?>
</div>
<div class="relative h-44 sm:h-52" role="img" aria-label="Vývoj prize money v sezóně: <?= e($money($running)) ?>">
<svg class="absolute inset-0 h-full w-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
<defs><linearGradient id="season-area" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#faff00" stop-opacity=".3"/><stop offset="1" stop-color="#faff00" stop-opacity="0"/></linearGradient></defs>
<?php for ($g = 0; $g <= 4; $g++): ?>
<line x1="0" x2="100" y1="<?= $g * 25 ?>" y2="<?= $g * 25 ?>" stroke="#ffffff0d" stroke-width="1" vector-effect="non-scaling-stroke"/>
<?php endfor; ?>
<?php foreach (array_slice($chartTicks, 1) as [, $tx]): ?>
<line x1="<?= e((string) $tx) ?>" x2="<?= e((string) $tx) ?>" y1="0" y2="100" stroke="#ffffff40" stroke-width="1" stroke-dasharray="2 4" vector-effect="non-scaling-stroke"/>
<?php endforeach; ?>
<polygon points="<?= e($chartLine) ?> 100,100" fill="url(#season-area)"/>
<polyline points="<?= e($chartLine) ?>" fill="none" stroke="#faff00" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
</svg>
<?php foreach ($chartPoints as $i => $pt): $isLast = $i === count($chartPoints) - 1; ?>
<span class="group/pt absolute z-10 -translate-1/2 p-2" style="left:<?= e((string) $pt['x']) ?>%;top:<?= e((string) $pt['y']) ?>%">
<i class="block rounded-full ring-2 ring-zinc-900 <?= $isLast ? 'size-3.5 shadow-[0_0_14px_#faff00]' : 'size-2.5' ?>" style="background:#faff00"></i>
<span class="pointer-events-none absolute top-full left-1/2 z-20 mt-1 hidden -translate-x-1/2 rounded-lg bg-zinc-100 px-2 py-1 text-left text-[10px] leading-tight whitespace-nowrap text-zinc-950 group-hover/pt:block"><b class="block"><?= e($shortDate($pt['date'])) ?>: +<?= e($money($pt['gain'])) ?></b><?= e($pt['name']) ?></span>
</span>
<?php endforeach; ?>
<?php if ($chartPoints === []): ?><p class="absolute inset-x-0 top-1/3 text-center text-sm text-zinc-500">Prize money přibude s prvními výsledky v turnajích.</p><?php endif; ?>
</div>
<span></span>
<div class="relative mt-2 h-4 text-[10px] text-zinc-500" aria-hidden="true">
<?php foreach ($chartTicks as $i => [$tickDate, $tx]): ?>
<span class="num absolute whitespace-nowrap <?= $i === 0 ? '' : '-translate-x-1/2' ?>" style="left:<?= e((string) $tx) ?>%"><?= e($i === 0 ? $shortDate($tickDate) : $monthNames[(int) substr($tickDate, 5, 2) - 1]) ?></span>
<?php endforeach; ?>
<span class="num absolute right-0 font-semibold whitespace-nowrap text-zinc-300">dnes</span>
</div>
</div>

<div class="mt-6 flex flex-wrap gap-x-5 gap-y-1 border-t border-white/[.06] pt-4 text-xs text-zinc-500">
<span><b class="num text-sm text-zinc-200"><?= $season['played'] ?></b> odehraných turnajů</span>
<span><b class="num text-sm text-emerald-300"><?= $season['wins'] ?></b> semifinále a lepší</span>
<span><b class="num text-sm text-accent"><?= $season['titles'] ?></b> titulů</span>
<span><b class="num text-sm text-zinc-200"><?= $season['registered'] ?></b> přihlášek</span>
<span><b class="num text-sm text-zinc-200"><?= e($money($state['finance']['balance'])) ?></b> zůstatek</span>
</div>
</section>

<section class="panel flex flex-col @4xl/dash:col-span-4" aria-labelledby="ladder-title">
<span class="pointer-events-none absolute -top-24 -right-16 -z-10 size-64 rounded-full bg-accent/15 blur-3xl" aria-hidden="true"></span>
<div class="mb-4 flex items-center justify-between gap-3">
<div><p class="eyebrow"><?= e($systemNames[$ladderSystem] ?? 'Žebříček') ?></p><h2 class="mt-1" id="ladder-title">Kolem tebe</h2></div>
<span class="chip bg-white/[.06] text-zinc-300"><?= (int) $ladder['total'] ?> hráčů</span>
</div>
<div class="tile mb-4 flex items-end justify-between gap-3 p-4">
<div>
<small class="eyebrow block tracking-[.1em]">Tvoje pozice</small>
<strong class="num mt-1 block text-5xl leading-none tracking-[-.04em] text-accent"><?= $myRank ? '#' . (int) $myRank['position'] : '–' ?><?php if ($myRank): ?><span class="text-lg font-medium text-zinc-500"> / <?= (int) $ladder['total'] ?></span><?php endif; ?></strong>
</div>
<?php $aboveRow = null; foreach ($ladder['rows'] as $lr) { if ($myRank && $lr['position'] < $myRank['position']) { $aboveRow = $lr; } } ?>
<div class="text-right">
<?php if ($aboveRow): ?>
<small class="eyebrow block tracking-[.1em]">Na <?= (int) $aboveRow['position'] ?>. místo</small>
<strong class="num mt-1 block text-xl leading-none text-rose-300"><?= e($money($aboveRow['amount'] - $myRank['amount'])) ?></strong>
<?php else: ?>
<small class="eyebrow block tracking-[.1em]">Tour Card</small>
<strong class="mt-1 block text-xl leading-none <?= $p['tour_card']['holder'] ? 'text-emerald-300' : 'text-zinc-300' ?>"><?= $p['tour_card']['holder'] ? 'do ' . (int) $p['tour_card']['valid_until_season'] : 'ne' ?></strong>
<?php endif; ?>
</div>
</div>
<div class="flex flex-col gap-2">
<?php if ($ladder['rows'] === []): ?>
<p class="tile p-4 text-sm text-zinc-400">Žebříček zatím nemá žádné výsledky.</p>
<?php endif; ?>
<?php foreach ($ladder['rows'] as $row): $isMe = $row['player']['is_user']; $gap = $myRank ? $row['amount'] - $myRank['amount'] : 0; $mv = $row['previous_position'] !== null ? $row['previous_position'] - $row['position'] : 0; ?>
<a class="flex items-center gap-3 rounded-2xl px-3 <?= $isMe ? 'bg-accent py-3.5 text-black shadow-[0_14px_36px_-14px_#faff00]' : 'tile py-2.5 hover:bg-white/[.06]' ?>" href="<?= e(url($base . '/players/' . $row['player']['id'])) ?>">
<b class="num grid size-8 shrink-0 place-items-center rounded-lg text-xs <?= [1 => 'bg-accent text-black', 2 => 'bg-zinc-200 text-black', 3 => 'bg-orange-400 text-black'][$row['position']] ?? ($isMe ? 'bg-black text-[#faff00]' : ($gap > 0 ? 'bg-rose-400/15 text-rose-300' : 'bg-emerald-400/15 text-emerald-300')) ?>"><?= (int) $row['position'] ?></b>
<?= career_player_photo($row['player'], $accountPhoto ?? null, 'size-8 text-[10px]') ?>
<span class="min-w-0 flex-1"><strong class="block truncate text-sm"><?= e($row['player']['name']) ?></strong><small class="block truncate text-xs <?= $isMe ? 'text-black/60' : 'text-zinc-500' ?>"><?= e($row['player']['country']) ?>, Ø <?= number_format($row['average'], 1, ',', '') ?><?= $mv !== 0 ? ', ' . ($mv > 0 ? '▲' : '▼') . abs($mv) : '' ?></small></span>
<span class="w-20 shrink-0 text-right"><strong class="num block text-sm leading-tight"><?= e($money($row['amount'])) ?></strong><small class="num block text-[10px] leading-tight <?= $isMe ? 'font-semibold text-black/60' : ($gap > 0 ? 'text-rose-300' : 'text-emerald-300') ?>"><?= $isMe ? 'ty' : ($myRank ? ($gap > 0 ? '+' : '−') . e($money(abs($gap))) : '') ?></small></span>
</a>
<?php endforeach; ?>
</div>
<button class="link-accent mt-auto self-start pt-4" type="button" data-sheet="sheet-ranking">Celý žebříček <?= dartiqo_i('arrow') ?></button>
</section>

<section class="panel @4xl/dash:col-span-12" aria-labelledby="path-title">
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
<div><p class="eyebrow">Kariérní mapa</p><h2 class="mt-1" id="path-title">Cesta na vrchol</h2></div>
<span class="text-xs text-zinc-500">Úroveň <b class="text-zinc-200"><?= $currentTier + 1 ?></b> / <?= count($tiers) ?></span>
</div>
<ol class="grid grid-cols-2 gap-2 @3xl/dash:grid-cols-3 @5xl/dash:grid-cols-6">
<?php foreach ($tiers as $i => [$label, $event]): $tierState = $i < $currentTier ? 'done' : ($i === $currentTier ? 'current' : 'locked'); ?>
<li class="flex flex-col gap-3 rounded-2xl p-4 <?= $tierState === 'current' ? 'bg-accent/[.08] ring-1 ring-accent/40 ring-inset' : ($tierState === 'done' ? 'tile' : 'tile opacity-50') ?>">
<span class="flex items-center justify-between">
<b class="num text-xs text-zinc-500">0<?= $i + 1 ?></b>
<span class="grid size-7 place-items-center rounded-full <?= $tierState === 'done' ? 'bg-emerald-400/15 text-emerald-300' : ($tierState === 'current' ? 'bg-accent text-black' : 'bg-white/10 text-zinc-500') ?>"><?= dartiqo_i($tierState === 'done' ? 'check' : ($tierState === 'current' ? 'target' : 'lock'), 'size-3.5') ?></span>
</span>
<span><strong class="block text-sm"><?= e($label) ?></strong><small class="block text-xs text-zinc-500"><?= e($event) ?></small></span>
</li>
<?php endforeach; ?>
</ol>
</section>

<section class="panel scroll-mt-6 @4xl/dash:col-span-12" id="career-cal" aria-labelledby="calendar-title" data-start="<?= $startMonth ?>">
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
<div><p class="eyebrow">Kalendář<?= $seasonInfo && $seasonInfo['is_simulated'] ? ' · simulovaná sezóna' : '' ?></p><h2 class="mt-1" id="calendar-title">Turnaje v sezóně <?= $seasonYear ?></h2></div>
<div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-zinc-400">
<?php foreach ($levels as [$label, $color]): ?>
<span class="inline-flex items-center gap-1.5"><i class="size-2 rounded-full" style="background:<?= e($color) ?>"></i><?= e($label) ?></span>
<?php endforeach; ?>
<span class="inline-flex items-center gap-1.5"><i class="size-2 rounded-full ring-2 ring-emerald-400 ring-inset"></i>Přihlášen</span>
</div>
</div>

<div class="grid gap-6 @6xl/dash:grid-cols-[minmax(0,1.75fr)_minmax(0,1fr)]">
<div class="@container/cal min-w-0">
<div class="mb-4 flex items-center justify-between gap-3">
<?php foreach ($calMonths as $i => $month): ?>
<h3 class="text-2xl font-semibold capitalize sm:text-3xl" data-cal-label="<?= $i ?>"<?= $i === $startMonth ? '' : ' hidden' ?>><?= e($monthNames[(int) substr($month, 5, 2) - 1]) ?> <span class="text-zinc-500"><?= e(substr($month, 0, 4)) ?></span></h3>
<?php endforeach; ?>
<div class="seg shrink-0 p-0.5">
<button class="w-10 justify-center px-0! disabled:opacity-30" type="button" data-cal-prev aria-label="Předchozí měsíc"><?= dartiqo_i('back', 'size-4') ?></button>
<button class="w-10 justify-center px-0! disabled:opacity-30" type="button" data-cal-next aria-label="Další měsíc"><?= dartiqo_i('chevron', 'size-4') ?></button>
</div>
</div>
<div class="grid grid-cols-7 gap-1.5 pb-2 text-[10px] font-semibold tracking-widest text-zinc-500 uppercase @2xl/cal:gap-2 @2xl/cal:text-[11px]">
<?php foreach (['Po', 'Út', 'St', 'Čt', 'Pá', 'So', 'Ne'] as $wd): ?><span class="px-1 text-center @2xl/cal:px-2 @2xl/cal:text-left"><?= e($wd) ?></span><?php endforeach; ?>
</div>
<?php foreach ($calMonths as $i => $month):
    $first = strtotime($month . '-01 12:00 UTC');
    $lead = ((int) gmdate('N', $first)) - 1;
    $daysInMonth = (int) gmdate('t', $first);
    $trail = (7 - ($lead + $daysInMonth) % 7) % 7;
?>
<div class="grid grid-cols-7 gap-1.5 @2xl/cal:gap-2" data-cal-month="<?= e($month) ?>"<?= $i === $startMonth ? '' : ' hidden' ?>>
<?php for ($k = 0; $k < $lead; $k++): ?><span class="rounded-2xl bg-white/[.015]"></span><?php endfor; ?>
<?php for ($d = 1; $d <= $daysInMonth; $d++):
    $date = $month . '-' . str_pad((string) $d, 2, '0', STR_PAD_LEFT);
    $dayEvents = $eventsByDay[$date] ?? [];
    $isToday = $date === $today;
    $isPast = $date < $today;
    $isWeekend = (int) gmdate('N', strtotime($date . ' 12:00 UTC')) >= 6;
    $number = '<span class="num grid size-7 place-items-center rounded-full text-sm font-semibold ' . ($isToday ? 'bg-accent text-black' : ($isPast ? 'text-zinc-600' : ($isWeekend ? 'text-zinc-300' : 'text-zinc-200'))) . '">' . $d . '</span>';
?>
<?php if ($dayEvents): ?>
<button class="group flex min-h-16 min-w-0 flex-col items-center gap-1.5 rounded-2xl bg-white/[.05] p-1.5 text-left ring-1 ring-white/[.08] transition ring-inset hover:bg-white/[.09] @2xl/cal:min-h-28 @2xl/cal:items-stretch @2xl/cal:p-2 [&.is-selected]:bg-accent/[.08] [&.is-selected]:ring-2 [&.is-selected]:ring-accent <?= $isPast ? 'opacity-60' : '' ?>" type="button" data-day="<?= e($date) ?>" data-day-label="<?= e($dayLabel($date)) ?>" aria-label="<?= e($dayLabel($date) . ', turnajů: ' . count($dayEvents)) ?>">
<?= $number ?>
<span class="flex gap-1 @2xl/cal:hidden">
<?php foreach ($dayEvents as $ev): ?><i class="size-1.5 rounded-full" style="background:<?= e($levels[$levelOf($ev['tier'])][1]) ?>"></i><?php endforeach; ?>
</span>
<span class="hidden min-w-0 flex-col gap-1 @2xl/cal:flex">
<?php foreach ($dayEvents as $ev): ?>
<span class="flex min-w-0 items-center gap-1.5 rounded-lg border-l-2 bg-black/30 px-2 py-1 text-[11px] leading-tight" style="border-color:<?= e($levels[$levelOf($ev['tier'])][1]) ?>">
<span class="min-w-0 flex-1"><b class="num block font-semibold text-zinc-400"><?= e($levels[$levelOf($ev['tier'])][0]) ?></b><span class="block truncate font-medium text-zinc-100"><?= e($ev['name']) ?></span></span>
<?php if ($ev['entry'] === 'registered'): ?><?= dartiqo_i('check', 'size-3 shrink-0 text-emerald-300') ?><?php endif; ?>
</span>
<?php endforeach; ?>
</span>
</button>
<?php else: ?>
<span class="flex min-h-16 flex-col items-center rounded-2xl p-1.5 ring-1 ring-white/[.04] ring-inset @2xl/cal:min-h-28 @2xl/cal:items-start @2xl/cal:p-2 <?= $isToday ? 'bg-accent/[.05] ring-accent/40!' : 'bg-white/[.02]' ?>"><?= $number ?></span>
<?php endif; ?>
<?php endfor; ?>
<?php for ($k = 0; $k < $trail; $k++): ?><span class="rounded-2xl bg-white/[.015]"></span><?php endfor; ?>
</div>
<?php endforeach; ?>
<p class="mt-4 text-xs text-zinc-500">Herní den je <b class="text-zinc-300"><?= e($dayLabel($today)) ?></b>. Klepni na den s turnajem pro detail.</p>
</div>

<div class="flex min-w-0 flex-col">
<div class="mb-3 flex items-center justify-between gap-3">
<h3 data-cal-title>Turnaje v měsíci</h3>
<button class="link-accent text-xs" type="button" data-cal-reset hidden>Celý měsíc</button>
</div>
<div class="flex max-h-[44rem] flex-col gap-2 overflow-y-auto">
<?php foreach ($calendar as $t):
    $isPast = $t['end_date'] < $today;
    $mine = $t['entry'] === 'registered';
    [$levelLabel, $levelColor] = $levels[$levelOf($t['tier'])];
    $ts = strtotime($t['start_date'] . ' 12:00 UTC');
?>
<article class="flex items-center gap-3 rounded-2xl p-3 <?= $mine && !$isPast ? 'bg-emerald-400/[.06] ring-1 ring-emerald-400/25 ring-inset' : 'tile' ?> <?= $isPast ? 'opacity-55' : '' ?>" data-event data-date="<?= e($t['start_date']) ?>" data-end="<?= e($t['end_date']) ?>" hidden>
<span class="grid w-12 shrink-0 place-items-center rounded-xl bg-white/[.05] py-2 text-center leading-none">
<small class="text-[9px] font-semibold text-zinc-500 uppercase"><?= e($weekdaysShort[(int) gmdate('w', $ts)]) ?></small>
<b class="num mt-1 text-lg"><?= (int) gmdate('j', $ts) ?></b>
</span>
<span class="min-w-0 flex-1">
<span class="flex items-center gap-1.5 text-[10px] font-semibold tracking-wider uppercase" style="color:<?= e($levelColor) ?>"><i class="size-1.5 rounded-full" style="background:<?= e($levelColor) ?>"></i><?= e(career_label('tier', $t['tier'])) ?><?= $t['is_ranking'] ? ' · ranking' : '' ?></span>
<a class="mt-0.5 block truncate text-sm font-semibold hover:text-accent" href="<?= e(url($base . '/tournaments/' . $t['id'])) ?>"><?= e($t['name']) ?></a>
<small class="block truncate text-xs text-zinc-500"><?= e($format($t)) ?><?= !empty($t['date_simulated']) && empty($t['is_simulated']) ? ', datum odhadnuté' : '' ?></small>
</span>
<span class="shrink-0 text-right">
<?php if ($isPast): ?>
<span class="chip <?= isset($resultByTournament[$t['id']]) && $resultByTournament[$t['id']]['result_key'] === 'winner' ? 'bg-accent text-black' : 'bg-white/[.06] text-zinc-400' ?>"><?= isset($resultByTournament[$t['id']]) ? e(ucfirst((string) $resultByTournament[$t['id']]['result'])) : ($t['entry'] === 'declined' ? 'Vynecháno' : ($t['status'] === 'cancelled' ? 'Zrušeno' : 'Proběhlo')) ?></span>
<?php elseif ($mine): ?>
<span class="chip bg-emerald-400/15 text-emerald-300"><?= dartiqo_i('check', 'size-3') ?>Přihlášen</span>
<?php elseif ($t['registration'] === 'open'): ?>
<button class="chip bg-accent text-black transition hover:brightness-110" type="button" data-register="<?= (int) $t['registration_event_id'] ?>">Přihlásit</button>
<?php elseif ($t['registration'] === 'upcoming'): ?>
<span class="chip bg-white/[.06] text-zinc-300">Registrace <?= e($shortDate((string) $t['registration_date'])) ?></span>
<?php elseif ($t['entry'] === 'declined' || $t['entry'] === 'withdrawn'): ?>
<span class="chip bg-white/[.06] text-zinc-400"><?= $t['entry'] === 'declined' ? 'Vynecháno' : 'Odstoupil' ?></span>
<?php else: ?>
<span class="chip bg-white/[.04] text-zinc-500"><?= $t['entry_requirement'] === 'invitation' ? 'Na pozvánku' : 'Nepřístupné' ?></span>
<?php endif; ?>
<small class="num mt-1 block text-[10px] text-zinc-500"><?= $t['field_size'] ? (int) $t['field_size'] . ' hráčů' : 'pole neuvedeno' ?></small>
</span>
</article>
<?php endforeach; ?>
<p class="tile p-4 text-center text-xs text-zinc-500" data-cal-empty hidden>V tomto měsíci nejsou žádné turnaje.</p>
</div>
</div>
</div>
</section>

<section class="panel @4xl/dash:col-span-8" aria-labelledby="results-title">
<div class="mb-4 flex items-end justify-between gap-3">
<div><p class="eyebrow">Sezóna <?= $seasonYear ?></p><h2 class="mt-1" id="results-title">Odehrané turnaje</h2></div>
<a class="link-accent" href="<?= e(url($base . '/career')) ?>">Historie kariéry <?= dartiqo_i('arrow') ?></a>
</div>
<?php if ($results === []): ?>
<p class="tile p-5 text-sm text-zinc-400">Zatím žádný odehraný turnaj. Výsledky, kola a prize money se tu objeví, jakmile začneš hrát turnaje.</p>
<?php else: ?>
<div class="flex flex-col gap-2">
<?php $short = static fn (?string $k): string => match (true) { $k === 'runner_up' => 'F', $k === 'semi_final' => 'SF', $k === 'quarter_final' => 'ČF', $k !== null && str_starts_with($k, 'last_') => 'L' . substr($k, 5), default => '–' }; ?>
<?php foreach (array_slice(array_reverse($results), 0, 8) as $r): $won = $r['result_key'] === 'winner'; ?>
<a class="tile flex items-center gap-3 px-3 py-3 hover:bg-white/[.06]" href="<?= e(url($base . '/tournaments/' . $r['tournament_id'])) ?>">
<b class="grid size-10 shrink-0 place-items-center rounded-xl text-[10px] <?= $won ? 'bg-accent text-black' : 'bg-white/[.06] text-zinc-300' ?>"><?= $won ? dartiqo_i('trophy', 'size-4') : e($short($r['result_key'])) ?></b>
<span class="min-w-0 flex-1"><strong class="block truncate text-sm"><?= e($r['name']) ?></strong><small class="block text-xs text-zinc-500"><?= e($shortDate($r['date'])) ?>, <?= e((string) $r['result']) ?><?= $r['average'] !== null ? ', Ø ' . number_format($r['average'], 1, ',', '') : '' ?></small></span>
<span class="num shrink-0 text-sm <?= $r['prize'] > 0 ? 'text-emerald-300' : 'text-zinc-500' ?>"><?= $r['prize'] > 0 ? '+' . e($money($r['prize'])) : '–' ?></span>
</a>
<?php endforeach; ?>
</div>
<?php endif; ?>
</section>

<section class="panel flex flex-col @4xl/dash:col-span-4" aria-labelledby="news-title">
<div class="mb-4 flex items-end justify-between gap-3">
<div><p class="eyebrow">Zprávy</p><h2 class="mt-1" id="news-title">Co se děje</h2></div>
<a class="link-accent" href="<?= e(url($base . '/career')) ?>">Vše <?= dartiqo_i('arrow') ?></a>
</div>
<ul class="flex flex-col gap-2">
<?php foreach ($news as $n): ?>
<li class="tile p-3 <?= $n['about_user'] ? 'ring-accent/25!' : '' ?>"><small class="block text-[11px] text-zinc-500"><?= e($shortDate($n['date'])) ?></small><strong class="block text-sm leading-snug <?= $n['importance'] >= 3 ? 'text-accent' : '' ?>"><?= e($n['title']) ?></strong><?php if ($n['body']): ?><span class="mt-0.5 block text-xs text-zinc-400"><?= e($n['body']) ?></span><?php endif; ?></li>
<?php endforeach; ?>
<?php if ($news === []): ?><li class="tile p-3 text-sm text-zinc-400">Zatím žádné zprávy.</li><?php endif; ?>
</ul>
<details class="mt-auto border-t border-white/[.06] pt-4">
<summary class="cursor-pointer text-sm text-zinc-300">Nastavení uložené hry</summary>
<form class="mt-3 flex gap-2" data-rename>
<label class="sr-only" for="rename">Název</label>
<input id="rename" name="name" maxlength="80" value="<?= e($c['name']) ?>" required>
<button class="btn-ghost shrink-0" type="submit">Přejmenovat</button>
</form>
<p class="mt-3 text-xs text-zinc-500">Obtížnost <?= e(mb_strtolower(career_label('difficulty', $c['difficulty']))) ?>, verze uložení <?= (int) $c['state_version'] ?>.</p>
<button class="mt-2 text-sm text-rose-400 hover:text-rose-300" type="button" data-delete>Smazat kariéru</button>
</details>
</section>

</div>
</main>

<?php $full = $ladderFull['rows']; $podium = array_slice($full, 0, 3); $tableCols = 'grid grid-cols-[2.5rem_minmax(0,1fr)_3.5rem_5.5rem] items-center gap-3'; ?>
<dialog class="m-auto w-[min(640px,calc(100%-2rem))] overflow-hidden rounded-[28px] border border-white/10 bg-zinc-950 p-0 text-left text-zinc-100 shadow-2xl backdrop:bg-black/70 backdrop:backdrop-blur-sm open:animate-reveal" id="sheet-ranking">
<div class="flex max-h-[min(860px,calc(100svh-2rem))] flex-col">
<div class="flex shrink-0 items-start justify-between gap-3 border-b border-white/[.06] px-5 py-4 sm:px-7">
<div><p class="eyebrow">Stav k <?= e($shortDate($today)) ?></p><h2 class="mt-1"><?= e($systemNames[$ladderSystem] ?? 'Žebříček') ?></h2></div>
<button class="icon-btn size-9" type="button" data-sheet-close aria-label="Zavřít">×</button>
</div>
<div class="min-h-0 flex-1 overflow-y-auto">
<?php if (count($podium) === 3): ?>
<div class="relative overflow-hidden px-5 pt-6 sm:px-7">
<span class="pointer-events-none absolute -top-40 left-1/2 size-80 -translate-x-1/2 rounded-full bg-accent/15 blur-3xl" aria-hidden="true"></span>
<ol class="relative grid grid-cols-3 items-end gap-2 sm:gap-3" aria-label="První tři místa">
<?php foreach ([1, 0, 2] as $idx): $row = $podium[$idx]; [$height, $block, $ring] = [1 => ['h-28', 'bg-accent text-black shadow-[0_0_40px_-8px_#faff0099]', 'ring-accent'], 2 => ['h-20', 'bg-zinc-200 text-black', 'ring-zinc-200'], 3 => ['h-14', 'bg-orange-400 text-black', 'ring-orange-400']][$idx + 1]; ?>
<li class="flex min-w-0 flex-col items-center text-center">
<span class="rounded-full ring-2 <?= e($ring) ?>"><?= career_player_photo($row['player'], $accountPhoto ?? null, $idx === 0 ? 'size-14 text-base' : 'size-12 text-sm') ?></span>
<strong class="mt-2 block w-full truncate text-sm"><?= e($row['player']['name']) ?></strong>
<small class="num block text-xs text-zinc-400"><?= e($money($row['amount'])) ?></small>
<span class="mt-3 grid w-full place-items-center rounded-t-2xl <?= e($height . ' ' . $block) ?>"><b class="num text-3xl leading-none"><?= (int) $row['position'] ?></b></span>
</li>
<?php endforeach; ?>
</ol>
</div>
<?php endif; ?>
<div class="<?= e($tableCols) ?> sticky top-0 z-10 border-y border-white/[.06] bg-zinc-950 px-5 py-2.5 text-[10px] font-semibold tracking-widest text-zinc-500 uppercase sm:px-7">
<span>#</span><span>Hráč</span><span class="text-right">Ø</span><span class="text-right">Prize money</span>
</div>
<div class="px-5 pb-2 sm:px-7">
<?php foreach (array_slice($full, count($podium) === 3 ? 3 : 0) as $row): $isMe = $row['player']['is_user']; ?>
<a class="<?= e($tableCols) ?> -mx-3 rounded-xl border-b border-white/[.04] px-3 py-2.5 last:border-0 <?= $isMe ? 'border-transparent bg-accent/[.08] ring-1 ring-accent/30 ring-inset' : 'hover:bg-white/[.03]' ?>" href="<?= e(url($base . '/players/' . $row['player']['id'])) ?>">
<b class="num text-sm <?= $isMe ? 'text-accent' : 'text-zinc-500' ?>"><?= (int) $row['position'] ?></b>
<span class="flex min-w-0 items-center gap-3"><?= career_player_photo($row['player'], $accountPhoto ?? null, 'size-8 text-[10px]') ?><span class="min-w-0"><strong class="block truncate text-sm font-medium"><?= e($row['player']['name']) ?></strong><small class="block truncate text-xs text-zinc-500"><?= e($row['player']['country']) ?><?= $row['player']['origin'] === 'generated' ? ', fiktivní hráč' : '' ?></small></span></span>
<span class="num text-right text-sm text-zinc-400"><?= number_format($row['average'], 1, ',', '') ?></span>
<strong class="num text-right text-sm <?= $isMe ? 'text-accent' : '' ?>"><?= e($money($row['amount'])) ?></strong>
</a>
<?php endforeach; ?>
</div>
<p class="px-5 pb-5 text-xs text-zinc-500 sm:px-7"><a class="link-accent" href="<?= e(url($base . '/rankings?system=' . $ladderSystem)) ?>">Všechny žebříčky a další stránky <?= dartiqo_i('arrow') ?></a></p>
</div>
</div>
</dialog>

<script>
(() => {
    const root = document.getElementById('career-cal');
    if (!root) return;
    const months = [...root.querySelectorAll('[data-cal-month]')];
    const labels = [...root.querySelectorAll('[data-cal-label]')];
    const events = [...root.querySelectorAll('[data-event]')];
    const title = root.querySelector('[data-cal-title]');
    const reset = root.querySelector('[data-cal-reset]');
    const empty = root.querySelector('[data-cal-empty]');
    const prev = root.querySelector('[data-cal-prev]');
    const next = root.querySelector('[data-cal-next]');
    let month = Number(root.dataset.start) || 0;
    let day = null;

    const render = () => {
        months.forEach((el, i) => { el.hidden = i !== month; });
        labels.forEach((el, i) => { el.hidden = i !== month; });
        prev.disabled = month === 0;
        next.disabled = month === months.length - 1;
        const key = months[month].dataset.calMonth;
        let shown = 0;
        events.forEach((el) => {
            const visible = day ? (el.dataset.date <= day && el.dataset.end >= day) : el.dataset.date.startsWith(key);
            el.hidden = !visible;
            if (visible) shown++;
        });
        root.querySelectorAll('[data-day]').forEach((el) => el.classList.toggle('is-selected', el.dataset.day === day));
        const selected = day && root.querySelector(`[data-day="${day}"]`);
        title.textContent = selected ? `Turnaje · ${selected.dataset.dayLabel}` : 'Turnaje v měsíci';
        reset.hidden = !day;
        empty.hidden = shown > 0;
    };

    prev.addEventListener('click', () => { month = Math.max(0, month - 1); day = null; render(); });
    next.addEventListener('click', () => { month = Math.min(months.length - 1, month + 1); day = null; render(); });
    reset.addEventListener('click', () => { day = null; render(); });
    root.querySelectorAll('[data-day]').forEach((el) => el.addEventListener('click', () => {
        day = day === el.dataset.day ? null : el.dataset.day;
        render();
    }));
    render();
})();
</script>
<script src="<?= e(asset('js/career.js')) ?>" defer></script>
