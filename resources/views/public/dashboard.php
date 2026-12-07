<?php
require_once __DIR__ . '/../partials/player-games.php';
require_once __DIR__ . '/../partials/ui.php';

/**
 * Přehled: velký průměr na 3 šipky s posledními 30 dny, hráč a ranked vedle,
 * pruh čísel za 30 dní, poslední hry, kalendář aktivity a denní výzva.
 *
 * @var \App\Services\MatchInsights $insights
 * @var array{total:int,level:int,intoLevel:int,needed:int,rank:string} $progress
 */
$dash = $insights->dashboard();
$progress ??= \App\Services\PlayerXp::progress(0);
$ranked ??= null;
$recent = $insights->cards(5);
$form = $insights->form();
$tasks = $dash['tasks'];
$tasksDone = count(array_filter($tasks, static fn (array $t): bool => $t[2]));
$nextTask = current(array_filter($tasks, static fn (array $t): bool => !$t[2]));
$fmt = static fn (int|float|null $value): string => $value === null ? '–' : number_format((float) $value, 1, '.', '');
$days = static fn (int $n): string => $n === 1 ? 'den' : ($n >= 2 && $n <= 4 ? 'dny' : 'dní');
$streak = (int) $dash['streak'];
$streakDays = $dash['week'];
$k = $dash['kpis'];
$levelPct = (int) $progress['needed'] === 0 ? 0 : round($progress['intoLevel'] / $progress['needed'] * 100, 1);
$winRate = $k['wins']['value'] === '–' ? null : (int) $k['wins']['rate'];
$subtitle = match (true) {
    $insights->isEmpty() => 'Spusť zápas v aplikaci a skóre uvidíš tady živě.',
    $tasksDone === 3 => 'Denní výzva je hotová. Pěkná práce.',
    default => 'Dnes ti ve výzvě zbývá ' . (3 - $tasksDone) . ' z 3 úkolů.',
};

// Aktivita: dohrané zápasy a tréninky po dnech tohoto měsíce, klíč je počet dní zpátky.
$today = new DateTimeImmutable('today', new DateTimeZone('Europe/Prague'));
$counts = [];
foreach ($insights->cards() as $card) {
    if (in_array($card['result'], ['win', 'loss', 'draw', 'train'], true)) {
        $counts[(int) $card['days']] = ($counts[(int) $card['days']] ?? 0) + 1;
    }
}
$dom = (int) $today->format('j');
$monthLen = (int) $today->format('t');
$month = [];
for ($d = 1; $d <= $monthLen; $d++) {
    $month[] = ['count' => $d > $dom ? 0 : ($counts[$dom - $d] ?? 0), 'future' => $d > $dom, 'today' => $d === $dom];
}
$weekday = (int) $today->format('N');
$week = [];
foreach (['Po', 'Út', 'St', 'Čt', 'Pá', 'So', 'Ne'] as $i => $label) {
    $ago = $weekday - 1 - $i;
    $week[] = ['label' => $label, 'count' => $ago < 0 ? 0 : ($counts[$ago] ?? 0), 'future' => $ago < 0, 'today' => $ago === 0];
}
$activeMonth = count(array_filter($month, static fn (array $m): bool => $m['count'] > 0));
$weekTotal = array_sum(array_column($week, 'count'));
$best = max(array_column($month, 'count') ?: [0]);
$monthName = ['LEDEN', 'ÚNOR', 'BŘEZEN', 'DUBEN', 'KVĚTEN', 'ČERVEN', 'ČERVENEC', 'SRPEN', 'ZÁŘÍ', 'ŘÍJEN', 'LISTOPAD', 'PROSINEC'][(int) $today->format('n') - 1];
$playedToday = ($counts[0] ?? 0) > 0;
$activeWord = $activeMonth === 1 ? 'aktivní den' : ($activeMonth >= 2 && $activeMonth <= 4 ? 'aktivní dny' : 'aktivních dní');

$dateShort = (int) $today->format('j') . '. ' . ['led', 'úno', 'bře', 'dub', 'kvě', 'čvn', 'čvc', 'srp', 'zář', 'říj', 'lis', 'pro'][(int) $today->format('n') - 1] . ', ' . ['ne', 'po', 'út', 'st', 'čt', 'pá', 'so'][(int) $today->format('w')];

$friendWord = static fn (int $n): string => $n === 1 ? 'nová žádost' : ($n < 5 ? $n . ' nové žádosti' : $n . ' nových žádostí');
?>
<?php
// Průměr po dnech za 30 dní: sloupce, dnešek a nejlepší den zvýrazněné.
$trend = $dash['trend'];
$trendValues = array_values(array_filter($trend, static fn (?float $v): bool => $v !== null));
$trendMax = $trendValues === [] ? 0 : max($trendValues);
$trendMin = $trendValues === [] ? 0 : min($trendValues) - 6;
$trendSpan = ($trendMax - $trendMin) ?: 1;
$monthAvg = $dash['monthAverage'];
$trendDays = count($trendValues);
$formWins = count(array_filter($form, static fn (string $r): bool => $r === 'win'));
$monthStart = (int) $today->modify('first day of this month')->format('N') - 1;
$monthLabel = mb_convert_case($monthName, MB_CASE_TITLE);
$avgDelta = $dash['averageDelta'];
$deltaDown = str_starts_with((string) $avgDelta, '-');
$trendDaysWord = $trendDays === 1 ? 'hrací den' : ($trendDays >= 2 && $trendDays <= 4 ? 'hrací dny' : 'hracích dní');
$kpis = [
    ['Výhry', $winRate === null ? '–' : $winRate . ' %', $k['wins']['value'] === '–' ? 'zatím bez zápasu' : $k['wins']['label'] . ' zápasů', $k['wins']['delta'], dartiqo_line($k['wins']['line'], '#2fbf71', ['ref' => 50, 'refLabel' => '50 %', 'unit' => ' %'])],
    ['Zavírání', $k['closing']['value'], $k['closing']['value'] === '–' ? 'zatím bez pokusu' : $k['closing']['label'] . ' na double', $k['closing']['delta'], $k['closing']['bars'] === [] ? '' : dartiqo_bars($k['closing']['bars'], '#8b8b93', ['unit' => ' %'])],
    ['Maxima 180', $k['max']['value'], 'za 30 dní', $k['max']['delta'], $k['max']['bars'] === [] ? '' : dartiqo_bars($k['max']['bars'], '#8b8b93', ['unit' => '×'])],
];
?>
<style>
.db{--db-hero:clamp(92px,9vw,148px)}
.db-x{font-weight:800;font-stretch:125%;font-variation-settings:"wdth" 125;letter-spacing:-.04em}
.db-num{font-variant-numeric:tabular-nums}
.db-muted{color:var(--ui-muted)}
.db-head{display:flex;align-items:center;gap:10px;margin-bottom:16px}
.db-head h2{flex:1;min-width:0;margin:0;font-size:15px;font-weight:600}
.db-head a,.db-head em{font-style:normal;font-size:13px;font-weight:500;color:var(--ui-muted)}
.db-head a:hover{color:var(--ui-ink)}
.db-box{min-width:0;padding:22px;border-radius:16px;background:var(--ui-panel);border:1px solid var(--ui-line)}
.db-grid{display:grid;gap:14px;grid-template-columns:minmax(0,1fr)}
@media (min-width:1180px){.db-grid{grid-template-columns:repeat(12,minmax(0,1fr))}.c8{grid-column:span 8}.c7{grid-column:span 7}.c5{grid-column:span 5}.c4{grid-column:span 4}.c12{grid-column:1/-1}}
.db-btn{display:inline-flex;align-items:center;gap:8px;height:38px;padding:0 15px;border-radius:10px;font-size:13px;font-weight:600;white-space:nowrap;background:var(--ui-panel);border:1px solid var(--ui-line);color:var(--ui-ink);transition:border-color .15s,filter .15s}
.db-btn:hover{border-color:var(--ui-line-2)}
.db-btn svg{width:16px;height:16px}
.db-btn.go{background:#faff00;border-color:#faff00;color:#000}
.db-btn.go:hover{filter:brightness(1.05)}

/* Průměr: jediné velké číslo stránky a pod ním 30 dní po dnech. */
.db-avg{display:flex;flex-direction:column}
.db-avg-top{display:grid;gap:18px 32px;align-items:end}
@media (min-width:760px){.db-avg-top{grid-template-columns:minmax(0,1fr) auto}}
.db-big{display:block;margin-top:6px;font-size:var(--db-hero);line-height:.82}
.db-delta{display:inline-flex;align-items:center;height:24px;padding:0 9px;border-radius:99px;font-size:12px;font-weight:700;background:rgb(47 191 113 / .13);color:#4fd18b}
.db-delta.down{background:rgb(229 72 77 / .13);color:#f2777b}
.db-facts{display:grid;grid-template-columns:repeat(3,auto);gap:0 28px}
@media (min-width:760px){.db-facts{grid-template-columns:auto;gap:14px;text-align:right}}
.db-facts strong{display:block;font-size:22px;font-weight:700;line-height:1.1}
.db-facts span{font-size:12px;color:var(--ui-muted)}
.db-chart{position:relative;display:flex;align-items:flex-end;gap:3px;height:150px;margin-top:auto;padding-top:28px}
.db-chart>span{position:relative;flex:1;border-radius:4px 4px 2px 2px;background:var(--ui-line-2);transform-origin:bottom;animation:db-grow .7s cubic-bezier(.2,.7,.2,1) both}
.db-chart>span.none{background:var(--ui-line)}
.db-chart>span.best{background:var(--ui-muted)}
.db-chart>span.now{background:#faff00}
.db-chart>span:hover:not(.none){background:var(--ui-ink)}
.db-chart>span b{position:absolute;left:50%;bottom:calc(100% + 6px);transform:translateX(-50%);display:none;padding:3px 7px;border-radius:6px;background:var(--ui-ink);color:var(--ui-sheet);font-size:11px;white-space:nowrap;z-index:1}
.db-chart>span:hover b{display:block}
.db-ref{position:absolute;left:0;right:0;border-top:1px dashed var(--ui-line-2);pointer-events:none}
.db-ref em{position:absolute;right:0;top:-18px;font-style:normal;font-size:11px;color:var(--ui-muted)}
.db-axis{display:flex;justify-content:space-between;margin-top:8px;font-size:11px;color:var(--ui-muted)}
@keyframes db-grow{from{transform:scaleY(0)}}

/* Hráč: avatar, level a XP. */
.db-side{display:flex;flex-direction:column;gap:14px;min-width:0}
.db-me{display:flex;align-items:center;gap:14px}
.db-ava{display:grid;place-items:center;width:56px;height:56px;flex:none;overflow:hidden;border-radius:50%;background:var(--ui-raised);font-size:22px;font-weight:700}
.db-ava img{width:100%;height:100%;object-fit:cover}
.db-me strong{display:block;font-size:18px;font-weight:700;line-height:1.2}
.db-lvl{display:flex;align-items:baseline;justify-content:space-between;margin-top:18px;font-size:13px;color:var(--ui-muted)}
.db-lvl b{font-size:15px;color:var(--ui-ink)}
.db-xp{height:6px;margin-top:8px;border-radius:99px;background:var(--ui-raised);overflow:hidden}
.db-xp i{display:block;height:100%;border-radius:inherit;background:#faff00}
.db-cta{display:flex;align-items:center;gap:14px;color:inherit}
.db-cta:hover{border-color:var(--ui-line-2)}

/* Čísla za 30 dní v jednom pruhu. */
.db-kpis{display:grid;grid-template-columns:minmax(0,1fr);padding:0}
@media (min-width:760px){.db-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (min-width:1180px){.db-kpis{grid-template-columns:repeat(4,minmax(0,1fr))}}
.db-kpis>div{min-width:0;padding:20px 22px;border-top:1px solid var(--ui-line)}
.db-kpis>div:first-child{border-top:0}
@media (min-width:760px){.db-kpis>div:nth-child(-n+2){border-top:0}.db-kpis>div:nth-child(even){border-left:1px solid var(--ui-line)}}
@media (min-width:1180px){.db-kpis>div{border-top:0}.db-kpis>div+div{border-left:1px solid var(--ui-line)}}
.db-kpis small{display:block;font-size:13px;color:var(--ui-muted)}
.db-kpis strong{display:block;margin-top:6px;font-size:32px;line-height:1}
.db-kpis .row{display:flex;align-items:center;justify-content:space-between;gap:8px}
.db-kpis .chart{height:44px;margin-top:14px}
.db-form{display:flex;gap:5px;margin-top:12px}
.db-form i{flex:1;height:36px;border-radius:8px;display:grid;place-items:center;font-style:normal;font-size:12px;font-weight:800;background:var(--ui-raised);color:var(--ui-muted)}
.db-form i.win{background:rgb(47 191 113 / .16);color:#4fd18b}
.db-form i.loss{background:rgb(229 72 77 / .14);color:#f2777b}
.db-form i.empty{background:none;border:1px dashed var(--ui-line-2)}

/* Aktivita: kalendář měsíce, výzva dne. */
.db-cal{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:5px}
.db-cal>b{font-size:11px;font-weight:500;color:var(--ui-muted);text-align:center;padding-bottom:2px}
.db-cal>i{aspect-ratio:1;max-height:44px;border-radius:7px;background:var(--ui-raised);display:grid;place-items:center;font-style:normal;font-size:11px;color:var(--ui-muted)}
.db-cal>i.l1{background:rgb(250 255 0 / .25);color:var(--ui-ink)}
.db-cal>i.l2{background:rgb(250 255 0 / .55);color:#000}
.db-cal>i.l3{background:#faff00;color:#000;font-weight:700}
.db-cal>i.f{opacity:.35}
.db-cal>i.t{box-shadow:inset 0 0 0 1.5px var(--ui-ink)}
.db-cal>span{aspect-ratio:1}
.db-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));margin-top:18px;padding-top:16px;border-top:1px solid var(--ui-line)}
.db-stats strong{display:block;font-size:22px;font-weight:700;line-height:1.1}
.db-stats span{font-size:12px;color:var(--ui-muted)}
.db-tasks{display:flex;flex-direction:column;gap:6px}
.db-task{display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:12px;background:var(--ui-raised)}
.db-task>b{display:grid;place-items:center;width:22px;height:22px;flex:none;border-radius:50%;border:1.5px solid var(--ui-line-2)}
.db-task>b svg{width:13px;height:13px}
.db-task.done>b{background:#2fbf71;border-color:#2fbf71;color:#000}
.db-task.done strong{color:var(--ui-muted);text-decoration:line-through}
.db-task>span{flex:1;min-width:0}
.db-task strong{display:block;font-size:14px;font-weight:600}
.db-task small{display:block;font-size:12px;color:var(--ui-muted)}
.db-task em{font-style:normal;font-size:12px;font-weight:600;color:var(--ui-muted)}
.db-games{display:flex;flex-direction:column;gap:6px}
.db-empty{display:flex;flex-direction:column;align-items:center;gap:8px;padding:40px 20px;border-radius:12px;border:1px dashed var(--ui-line-2);text-align:center}
[data-theme=light] .db-cal>i.l1{background:rgb(202 180 0 / .25)}
[data-theme=light] .db-delta{color:#178a4c}
[data-theme=light] .db-delta.down,[data-theme=light] .db-form i.loss{color:#c22f34}
[data-theme=light] .db-form i.win{color:#178a4c}
@media (prefers-reduced-motion:reduce){.db *{animation:none!important}}
</style>

<main class="db w-full">

<header class="flex flex-wrap items-end justify-between gap-4">
<div>
<p class="eyebrow">Dnes, <?= e($dateShort) ?></p>
<h1 class="mt-2">Vítej, <span data-player-first></span></h1>
<p class="mt-2"><?= e($subtitle) ?></p>
</div>
<div class="flex flex-wrap gap-2">
<a class="db-btn" href="<?= e(url('/app/games')) ?>"><?= dartiqo_i('clock') ?>Moje hry</a>
<a class="db-btn" href="<?= e(url('/app/statistics')) ?>"><?= dartiqo_i('chart') ?>Statistiky</a>
<a class="db-btn go" href="<?= e(url('/app/live')) ?>"><?= dartiqo_i('target') ?>Živý zápas</a>
</div>
</header>

<?php if (($incomingFriends ?? 0) > 0): ?>
<a class="db-box db-cta mb-4" href="<?= e(url('/app/friends?folder=requests')) ?>" style="padding:14px 18px">
<span class="grid size-10 shrink-0 place-items-center rounded-full" style="background:var(--ui-raised)"><?= dartiqo_i('users', 'size-5') ?></span>
<span class="min-w-0 flex-1"><strong class="block text-sm">Máš <?= e($friendWord((int) $incomingFriends)) ?> o přátelství</strong><span class="db-muted block text-xs">Otevři žádosti a potvrď je, nebo je odmítni.</span></span>
<?= dartiqo_i('chevron', 'size-4 shrink-0 db-muted') ?>
</a>
<?php endif; ?>

<div id="live-hero" class="mb-4" data-href="<?= e(url('/app/live')) ?>" data-reload-on-finish hidden></div>

<div class="db-grid">

<section class="db-box db-avg c8" aria-labelledby="avg-title">
<div class="db-avg-top">
<div>
<div class="flex flex-wrap items-center gap-3"><h2 id="avg-title" class="m-0 text-[15px] font-semibold">Průměr na 3 šipky</h2><?php if ($avgDelta !== '–'): ?><span class="db-delta<?= $deltaDown ? ' down' : '' ?>"><?= e($avgDelta) ?> za 30 dní</span><?php endif; ?></div>
<strong class="db-big db-x db-num"><span data-count="<?= e($fmt($dash['average'])) ?>" data-dec="1"><?= e($fmt($dash['average'])) ?></span></strong>
</div>
<div class="db-facts">
<div><strong class="db-num"><?= e($fmt($monthAvg)) ?></strong><span>průměr za 30 dní</span></div>
<div><strong class="db-num"><?= e($fmt($trendValues === [] ? null : $trendMax)) ?></strong><span>nejlepší den</span></div>
<div><strong class="db-num"><?= $trendDays ?></strong><span><?= e($trendDaysWord) ?></span></div>
</div>
</div>
<div class="db-chart" role="img" aria-label="Denní průměr na 3 šipky za posledních 30 dní">
<?php if ($monthAvg !== null): ?><div class="db-ref" style="bottom:<?= e((string) round((round($monthAvg, 1) - $trendMin) / $trendSpan * 122, 1)) ?>px"><em>Ø <?= e($fmt($monthAvg)) ?></em></div><?php endif; ?>
<?php foreach ($trend as $i => $value): $isLast = $i === count($trend) - 1; ?>
<?php if ($value === null): ?><span class="none" style="height:3%;animation-delay:<?= $i * 15 ?>ms" title="Bez hry"></span>
<?php else: ?><span class="<?= $isLast ? 'now' : ($value === $trendMax ? 'best' : '') ?>" style="height:<?= e((string) max(5, round(($value - $trendMin) / $trendSpan * 100, 1))) ?>%;animation-delay:<?= $i * 15 ?>ms"><b><?= e((string) $value) ?>, <?= $isLast ? 'dnes' : 'před ' . (29 - $i) . ' d' ?></b></span><?php endif; ?>
<?php endforeach; ?>
</div>
<div class="db-axis"><span>před 30 dny</span><span>dnes</span></div>
</section>

<div class="db-side c4">
<a class="db-box db-cta" href="<?= e(url('/app/profile')) ?>" style="display:block">
<span class="db-me"><span class="db-ava" data-player-avatar>A</span><span class="min-w-0"><strong data-player-full>Hráč</strong><span class="db-muted block text-sm"><?= e($progress['rank']) ?></span></span></span>
<span class="db-lvl"><span>Level <b class="db-num"><?= (int) $progress['level'] ?></b></span><span class="db-num"><?= e(number_format((int) $progress['intoLevel'], 0, ',', ' ')) ?> / <?= e(number_format((int) $progress['needed'], 0, ',', ' ')) ?> XP</span></span>
<span class="db-xp" style="display:block"><i style="width:<?= e((string) $levelPct) ?>%"></i></span>
</a>
<?php if (!empty($ranked['standing'])): ?>
<?php require __DIR__ . '/../partials/ranked-card.php'; ?>
<?php else: ?>
<a class="db-box db-cta" href="<?= e(url('/app/ranked')) ?>">
<span class="grid size-12 shrink-0 place-items-center rounded-full" style="background:var(--ui-raised)"><?= dartiqo_i('trophy', 'size-6') ?></span>
<span class="min-w-0 flex-1"><strong class="block">Ranked</strong><span class="db-muted block text-sm">Hraj o ligy od Bronzu po Legendu.</span></span>
<?= dartiqo_i('chevron', 'size-4 shrink-0 db-muted') ?>
</a>
<?php endif; ?>
</div>

<section class="db-box db-kpis c12" aria-label="Posledních 30 dní">
<?php foreach ($kpis as [$label, $value, $note, $delta, $chart]): ?>
<div>
<div class="row"><small><?= e($label) ?></small><?php if ($delta !== '–'): ?><span class="db-delta<?= str_starts_with($delta, '-') ? ' down' : '' ?>"><?= e($delta) ?></span><?php endif; ?></div>
<strong class="db-x db-num<?= $value === '–' ? ' opacity-40' : '' ?>"><?= e($value) ?></strong>
<span class="db-muted mt-1 block text-xs"><?= e($note) ?></span>
<div class="chart"><?= $chart ?></div>
</div>
<?php endforeach; ?>
<div>
<div class="row"><small>Forma</small><span class="db-muted text-xs"><?= $form === [] ? 'posledních 5' : $formWins . ' z ' . count($form) . ' vyhráno' ?></span></div>
<strong class="db-x db-num"><?= $form === [] ? '–' : $formWins . '/' . count($form) ?></strong>
<span class="db-muted mt-1 block text-xs">posledních 5 zápasů</span>
<div class="db-form" aria-label="Forma výher a proher">
<?php for ($i = 0; $i < 5; $i++): $result = $form[$i] ?? null; ?>
<?php if ($result === null): ?><i class="empty"></i>
<?php else: ?><i class="<?= $result === 'win' ? 'win' : ($result === 'loss' ? 'loss' : '') ?>"><?= e(dartiqo_result($result)['mark']) ?></i><?php endif; ?>
<?php endfor; ?>
</div>
</div>
</section>

<section class="db-box c7" aria-labelledby="recent-title">
<div class="db-head"><h2 id="recent-title">Poslední hry</h2><?php if ($recent !== []): ?><a href="<?= e(url('/app/games')) ?>">Všechny hry</a><?php endif; ?></div>
<?php if ($recent !== []): ?>
<div class="db-games">
<?php foreach ($recent as $game): ?>
<?php $attrs = ''; require __DIR__ . '/../partials/game-row.php'; ?>
<?php endforeach; ?>
</div>
<?php else: ?>
<div class="db-empty"><strong class="text-sm">Zatím žádné hry</strong><p class="db-muted max-w-sm text-sm">Dohraj zápas v aplikaci a objeví se tady.</p></div>
<?php endif; ?>
</section>

<div class="db-side c5">
<section class="db-box" aria-label="Aktivita, <?= e($monthLabel) ?>: <?= $activeMonth ?> <?= e($activeWord) ?>">
<div class="db-head"><h2>Aktivita</h2><em><?= e($monthLabel) ?></em></div>
<div class="db-cal">
<?php foreach (['Po', 'Út', 'St', 'Čt', 'Pá', 'So', 'Ne'] as $label): ?><b><?= $label ?></b><?php endforeach; ?>
<?php for ($i = 0; $i < $monthStart; $i++): ?><span></span><?php endfor; ?>
<?php foreach ($month as $d => $m): $lvl = $m['count'] === 0 ? '' : ' l' . min(3, $m['count']); ?><i class="<?= trim($lvl . ($m['future'] ? ' f' : '') . ($m['today'] ? ' t' : '')) ?>" title="<?= $d + 1 ?>. — <?= $m['count'] ?>×"><?= $d + 1 ?></i><?php endforeach; ?>
</div>
<div class="db-stats">
<div><strong class="db-num"><?= $activeMonth ?></strong><span><?= e($activeWord) ?></span></div>
<div><strong class="db-num"><?= $weekTotal ?></strong><span>her tento týden</span></div>
<div><strong class="db-num"><?= $streak ?></strong><span>série, nejdelší <?= (int) $dash['longestStreak'] ?></span></div>
</div>
</section>
<section class="db-box" aria-labelledby="daily-title">
<div class="db-head"><h2 id="daily-title">Denní výzva</h2><em><?= $tasksDone ?> ze 3</em></div>
<div class="db-tasks">
<?php foreach ($tasks as [$name, $meta, $done]): ?>
<div class="db-task<?= $done ? ' done' : '' ?>"><b><?= $done ? dartiqo_i('check') : '' ?></b><span><strong><?= e($name) ?></strong><small><?= e($meta) ?></small></span><?php if (!$done): ?><em>+50 XP</em><?php endif; ?></div>
<?php endforeach; ?>
</div>
</section>
</div>

</div>
</main>

<script>
(() => {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  document.querySelectorAll('.db [data-count]').forEach((el) => {
    const target = parseFloat(el.dataset.count);
    if (!Number.isFinite(target)) return;
    const dec = parseInt(el.dataset.dec || '0', 10);
    const start = performance.now() + 200;
    const tick = (now) => {
      const t = Math.min(1, Math.max(0, (now - start) / 1100));
      el.textContent = (target * (1 - Math.pow(1 - t, 3))).toFixed(dec);
      if (t < 1) requestAnimationFrame(tick);
    };
    el.textContent = (0).toFixed(dec);
    requestAnimationFrame(tick);
  });
})();
</script>
