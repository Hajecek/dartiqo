<?php
require_once __DIR__ . '/../partials/player-games.php';
require_once __DIR__ . '/../partials/ui.php';

/**
 * Přehled ve stylu domovské obrazovky iOS aplikace: žlutá hlavička s pozdravem a čísly,
 * Ranked karta, aktivita za měsíc, poslední hry a mozaika dalších částí.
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

// Vějíř čárek kolem data jako na iOS: plochý oblouk velkého kruhu.
$ticks = '';
foreach ([-1, 1] as $side) {
    for ($step = 0; $step < 22; $step++) {
        $a = deg2rad((7.5 + $step * 0.72) * $side);
        $fade = 1 - $step / 24;
        [$cx, $cy] = [300, 60 * 0.42 + 560];
        $ticks .= sprintf(
            '<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke-opacity="%.2f"/>',
            $cx + sin($a) * 552, $cy - cos($a) * 552, $cx + sin($a) * 582, $cy - cos($a) * 582, 0.5 * $fade
        );
    }
}
$dateShort = (int) $today->format('j') . '. ' . ['led', 'úno', 'bře', 'dub', 'kvě', 'čvn', 'čvc', 'srp', 'zář', 'říj', 'lis', 'pro'][(int) $today->format('n') - 1] . ', ' . ['ne', 'po', 'út', 'st', 'čt', 'pá', 'so'][(int) $today->format('w')];

$cell = static function (string $icon, string $label): string {
    return '<span class="dq-cell-head">' . dartiqo_i($icon, 'dq-cell-icon') . '<span>' . e($label) . '</span><i aria-hidden="true">▸</i></span>';
};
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
$kpiCards = [
    ['target', 'Průměr', $k['average']['value'], $k['average']['delta'], '#faff00', null, dartiqo_line($k['average']['line'], '#faff00', ['ref' => $monthAvg !== null ? round($monthAvg, 1) : null])],
    ['trophy', 'Výhry', $k['wins']['value'], $k['wins']['delta'], '#34d399', $k['wins']['value'] === '–' ? null : $k['wins']['label'] . ' zápasů', dartiqo_line($k['wins']['line'], '#34d399', ['ref' => 50, 'refLabel' => '50 %', 'unit' => ' %'])],
    ['check', 'Zavírání', $k['closing']['value'], $k['closing']['delta'], '#38bdf8', $k['closing']['value'] === '–' ? null : $k['closing']['label'] . ' na double', $k['closing']['bars'] === [] ? '' : dartiqo_bars($k['closing']['bars'], '#38bdf8', ['unit' => ' %'])],
    ['flame', 'Maximum 180', $k['max']['value'], $k['max']['delta'], '#f472b6', null, $k['max']['bars'] === [] ? '' : dartiqo_bars($k['max']['bars'], '#f472b6', ['unit' => '×'])],
];
$formWins = count(array_filter($form, static fn (string $r): bool => $r === 'win'));
?>
<style>
.dq{--dq-cell:#141414;--dq-line:rgb(255 255 255 / .07);--dq-muted:rgb(255 255 255 / .5)}
[data-theme=light] .dq{--dq-cell:#fff;--dq-line:#00000014;--dq-muted:#71717a}
@media (min-width:1024px){#app-main:has(>main.dq){padding:20px 20px 32px 0}}
.dq-x{font-weight:900;font-stretch:125%;letter-spacing:-.03em;font-variation-settings:"wdth" 125}
.dq-num{font-variant-numeric:tabular-nums}
.dq-label{font-size:12px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;color:var(--dq-muted)}
.dq-y{color:#faff00}
[data-theme=light] .dq-y{color:#a16207}
.dq-sub{font-size:13px;color:var(--dq-muted)}

/* Hlavička: celá žlutá, bez černých ploch. Pozdrav vlevo, čísla vpravo. */
.dq-hero{position:relative;isolation:isolate;overflow:hidden;border-radius:30px;color:#000;padding:22px 26px 24px;display:grid;gap:22px;align-items:end;background:linear-gradient(150deg,#fbff3d 0%,#faff00 30%,#f3d000 62%,#e19a00 100%)}
@media (min-width:1100px){.dq-hero{grid-template-columns:minmax(0,1fr) minmax(0,1.05fr);padding:26px 30px 28px}}
.dq-hero::before{content:"";position:absolute;inset:0;z-index:-1;background-image:radial-gradient(rgb(0 0 0 / .09) 1.2px,transparent 1.4px);background-size:9px 9px;-webkit-mask:linear-gradient(100deg,#000 0%,#0006 45%,transparent 70%);mask:linear-gradient(100deg,#000 0%,#0006 45%,transparent 70%)}
.dq-glow{position:absolute;z-index:-1;border-radius:50%;pointer-events:none;animation:dq-in 1.4s .2s cubic-bezier(.2,.7,.2,1) both}
.dq-glow i{display:block;width:100%;height:100%;border-radius:50%}
.dq-glow.a{width:420px;height:420px;right:8%;top:-160px;filter:blur(80px)}.dq-glow.a i{background:#ff7a0070;animation:dq-a 10s 1.4s ease-in-out infinite alternate}
.dq-glow.b{width:360px;height:360px;left:-80px;bottom:-200px;filter:blur(70px)}.dq-glow.b i{background:#ffffffa0;animation:dq-b 12s 1.4s ease-in-out infinite alternate}
.dq-glow.c{width:380px;height:380px;right:-120px;bottom:-180px;filter:blur(80px)}.dq-glow.c i{background:#ff5a0060;animation:dq-c 14s 1.4s ease-in-out infinite alternate}
@keyframes dq-in{from{opacity:0;transform:scale(.3)}to{opacity:1;transform:none}}
@keyframes dq-a{to{transform:translate(-160px,90px) scale(1.15)}}
@keyframes dq-b{to{transform:translate(220px,-40px) scale(.9)}}
@keyframes dq-c{to{transform:translate(-120px,-60px)}}
@media (prefers-reduced-motion:reduce){.dq *{animation:none!important}}
.dq-top{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.dq-date{display:flex;align-items:center;gap:10px;font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:rgb(0 0 0 / .6)}
.dq-date i{width:28px;height:2px;border-radius:2px;background:rgb(0 0 0 / .35)}
.dq-chip{display:inline-flex;align-items:center;gap:8px;height:40px;padding:0 14px;border-radius:999px;font-size:14px;font-weight:600;color:#000;background:rgb(0 0 0 / .08);border:1px solid rgb(0 0 0 / .08);transition:background .2s}
.dq-chip:hover{background:rgb(0 0 0 / .16)}
.dq-chip svg{width:16px;height:16px}
.dq-chip b{display:grid;place-items:center;min-width:22px;height:22px;padding:0 6px;border-radius:999px;background:#000;color:#faff00;font-size:12px}
.dq-chip.icon{width:40px;padding:0;justify-content:center}
.dq-top .icon-btn{width:40px;height:40px;color:#000;background:rgb(0 0 0 / .08);border-color:rgb(0 0 0 / .08)}
.dq-hello h1{margin:0;font-size:clamp(40px,5.4vw,84px);line-height:.88;text-transform:uppercase;color:#000}
.dq-hello p{margin-top:14px;font-size:15px;font-weight:500;color:rgb(0 0 0 / .62)}
.dq-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:20px}
.dq-btn{display:inline-flex;align-items:center;gap:9px;height:48px;padding:0 20px;border-radius:999px;font-size:15px;white-space:nowrap;transition:transform .2s,background .2s}
.dq-btn:hover{transform:translateY(-1px)}
.dq-btn:active{transform:scale(.97)}
.dq-btn svg{width:17px;height:17px;flex:none}
.dq-btn.main{background:#000;color:#faff00}
.dq-btn.alt{background:rgb(0 0 0 / .08);color:#000;border:1px solid rgb(0 0 0 / .1)}
.dq-glass{display:grid;grid-template-columns:1.3fr 1fr 1fr 1fr;border-radius:26px;background:rgb(10 10 10 / .86);color:#fff;border:1px solid rgb(255 255 255 / .08);box-shadow:0 24px 50px -24px rgb(0 0 0 / .6);backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px)}
.dq-glass>div{padding:20px 22px;min-width:0}
.dq-glass>div+div{border-left:1px solid rgb(255 255 255 / .09)}
.dq-glass strong{display:block;font-size:30px;line-height:1}
.dq-glass .big strong{font-size:clamp(40px,3.6vw,56px)}
.dq-glass .big strong em{font-style:normal;font-size:.45em;color:#faff00;margin-right:6px}
.dq-glass .dq-label{display:block;margin-top:8px;font-size:11px;color:rgb(255 255 255 / .5)}
.dq-glass small{display:block;margin-top:4px;font-size:12px;color:rgb(255 255 255 / .55)}
.dq-lvl{margin-top:10px;height:5px;border-radius:99px;background:rgb(255 255 255 / .14);overflow:hidden}
.dq-lvl i{display:block;height:100%;border-radius:inherit;background:#faff00;box-shadow:0 0 10px #faff00aa}

/* Mřížka obsahu */
.dq-grid{display:grid;gap:16px;margin-top:16px;grid-template-columns:minmax(0,1fr)}
@media (min-width:768px){.dq-grid{grid-template-columns:repeat(12,minmax(0,1fr))}}
.s12{grid-column:1/-1}
@media (min-width:768px){.s3{grid-column:span 6}.s4,.s5,.s7,.s8{grid-column:1/-1}}
@media (min-width:1200px){.s3{grid-column:span 3}.s4{grid-column:span 4}.s5{grid-column:span 5}.s7{grid-column:span 7}.s8{grid-column:span 8}}
.dq-card{position:relative;overflow:hidden;min-width:0;border-radius:26px;padding:22px;background:linear-gradient(180deg,#1b1b1b,#121212);border:1px solid var(--dq-line);color:inherit}
[data-theme=light] .dq-card{background:#fff}
a.dq-card,button.dq-card{text-align:left;transition:transform .2s,border-color .2s}
a.dq-card:hover,button.dq-card:hover{transform:translateY(-2px);border-color:rgb(250 255 0 / .25)}
.dq-head{display:flex;align-items:center;gap:8px;font-size:12px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;color:var(--dq-muted)}
.dq-head>span{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dq-head a,.dq-head em{font-style:normal;letter-spacing:0;text-transform:none;font-size:13px;font-weight:600}
.dq-head a{color:#faff00}
[data-theme=light] .dq-head a{color:#a16207}
.dq-ico{width:15px;height:15px;flex:none}
.dq-stack{display:flex;flex-direction:column;gap:16px;min-width:0}

/* KPI */
.dq-kpi strong{font-size:40px;line-height:1}
.dq-kpi .chart{height:64px;margin-top:16px}
.dq-delta{display:inline-flex;align-items:center;height:24px;padding:0 9px;border-radius:99px;font-size:12px;font-weight:700}
.dq-delta.up{background:rgb(52 211 153 / .12);color:#6ee7b7}.dq-delta.down{background:rgb(251 113 133 / .12);color:#fda4af}

/* Průměr po dnech */
.dq-trend{position:relative;display:flex;align-items:flex-end;gap:4px;height:190px;margin-top:22px}
.dq-trend>span{position:relative;flex:1;border-radius:6px 6px 3px 3px;background:rgb(255 255 255 / .09);transform-origin:bottom;animation:dq-grow .8s cubic-bezier(.2,.7,.2,1) both}
[data-theme=light] .dq-trend>span{background:#0000000f}
.dq-trend>span.none{background:rgb(255 255 255 / .035)}
.dq-trend>span.best{background:rgb(250 255 0 / .55)}
.dq-trend>span.now{background:#faff00;box-shadow:0 0 18px #faff0066}
.dq-trend>span:hover:not(.none){background:rgb(250 255 0 / .8)}
.dq-trend>span b{position:absolute;left:50%;bottom:calc(100% + 6px);transform:translateX(-50%);display:none;padding:2px 7px;border-radius:7px;background:#fafafa;color:#09090b;font-size:11px;white-space:nowrap}
.dq-trend>span:hover b{display:block}
.dq-ref{position:absolute;left:0;right:0;border-top:1px dashed rgb(255 255 255 / .22);pointer-events:none}
.dq-ref em{position:absolute;right:0;top:-20px;font-style:normal;font-size:11px;color:var(--dq-muted)}
@keyframes dq-grow{from{transform:scaleY(0)}}

/* Aktivita */
.dq-bars{display:flex;align-items:flex-end;gap:10px;margin-top:22px}
.dq-bars>span{flex:1;display:flex;flex-direction:column;align-items:center;gap:8px;font-size:12px;font-weight:500;color:var(--dq-muted)}
.dq-bars .bar{position:relative;width:100%;max-width:34px;height:110px;border-radius:12px;background:rgb(255 255 255 / .07);overflow:hidden}
[data-theme=light] .dq-bars .bar{background:#0000000d}
.dq-bars .bar.future{opacity:.45}
.dq-bars .bar.today{box-shadow:inset 0 0 0 1.5px #faff00}
.dq-bars .bar i{position:absolute;left:0;right:0;bottom:0;border-radius:12px;background:linear-gradient(180deg,#faff00,#ff9e00);box-shadow:0 0 14px #faff0059;transform-origin:bottom;animation:dq-grow .9s cubic-bezier(.2,.7,.2,1) both}
.dq-bars .bar em{position:absolute;inset:auto 0 6px;font-style:normal;font-size:11px;font-weight:800;color:#000;text-align:center}
.dq-bars .is-today{color:#faff00;font-weight:700}
.dq-strip{display:flex;align-items:center;gap:3px;height:14px;margin-top:20px}
.dq-strip i{flex:1;height:8px;border-radius:99px;background:rgb(255 255 255 / .14)}
[data-theme=light] .dq-strip i{background:#00000017}
.dq-strip i.f{opacity:.4}.dq-strip i.on{background:#faff00}.dq-strip i.t{height:14px}
.dq-mini{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-top:18px}
.dq-mini>div{padding:12px 14px;border-radius:16px;background:rgb(255 255 255 / .04);border:1px solid var(--dq-line)}
[data-theme=light] .dq-mini>div{background:#00000006}
.dq-mini strong{display:block;font-size:24px;font-weight:800;line-height:1.1}
.dq-mini span{display:block;margin-top:2px;font-size:11px;color:var(--dq-muted)}

/* Výzva, série, forma, další */
.dq-pair{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.dq-ring{position:relative;width:64px;height:64px;flex:none}
.dq-ring svg{width:100%;height:100%;transform:rotate(-90deg)}
.dq-ring b{position:absolute;inset:0;display:grid;place-items:center;font-size:15px;font-weight:800}
.dq-form{display:flex;gap:6px;margin-top:16px}
.dq-form i{flex:1;height:42px;border-radius:12px;display:grid;place-items:center;font-style:normal;font-size:12px;font-weight:800}
.dq-games{display:flex;flex-direction:column;gap:6px;margin-top:16px}
.dq-more{display:grid;gap:16px;grid-template-columns:repeat(2,minmax(0,1fr))}
@media (min-width:1200px){.dq-more{grid-template-columns:repeat(4,minmax(0,1fr))}}
.dq-soon{border-style:dashed!important}
.dq-soon b{height:24px;padding:0 10px;border-radius:99px;display:inline-grid;place-items:center;background:#faff00;color:#000;font-size:12px;letter-spacing:.08em}
.dq-cta{display:flex;align-items:center;gap:16px;background:radial-gradient(60% 140% at 0% 0%,#b5683a40,transparent 70%),var(--dq-cell)}
@media (max-width:640px){.dq-hero{padding:16px;border-radius:26px}.dq-glass{grid-template-columns:1fr 1fr}.dq-glass>div:nth-child(3){border-left:0}.dq-glass>div:nth-child(n+3){border-top:1px solid rgb(255 255 255 / .09)}.dq-top .dq-chip span{display:none}.dq-mini{grid-template-columns:1fr 1fr}.dq-pair{grid-template-columns:1fr}}
</style>

<main class="dq w-full">

<section class="dq-hero" aria-label="Úvod">
<span class="dq-glow a" aria-hidden="true"><i></i></span>
<span class="dq-glow b" aria-hidden="true"><i></i></span>
<span class="dq-glow c" aria-hidden="true"><i></i></span>

<div class="dq-top">
<span class="dq-date"><i></i>Dnes · <?= e($dateShort) ?></span>
<div class="flex flex-wrap items-center gap-2">
<button class="dq-chip" type="button" data-sheet="sheet-daily"><?= dartiqo_i('flag') ?><span>Denní výzva</span><b><?= 3 - $tasksDone ?></b></button>
<button class="dq-chip" type="button" data-sheet="sheet-streak"><?= dartiqo_i('flame') ?><span>Série</span><b><?= $streak ?></b></button>
<?= dartiqo_theme_toggle() ?>
<button class="dq-chip icon" type="button" data-logout aria-label="Odhlásit se" title="Odhlásit se"><?= dartiqo_i('logout') ?></button>
</div>
</div>

<div class="dq-hello">
<h1 class="dq-x">Vítej,<br><span data-player-first></span></h1>
<p><?= e($subtitle) ?></p>
<div class="dq-actions">
<a class="dq-btn main dq-x" href="<?= e(url('/app/games')) ?>"><?= dartiqo_i('clock') ?>Moje hry</a>
<a class="dq-btn alt dq-x" href="<?= e(url('/app/statistics')) ?>"><?= dartiqo_i('chart') ?>Statistiky</a>
<a class="dq-btn alt dq-x" href="<?= e(url('/app/live')) ?>"><?= dartiqo_i('target') ?>Živě</a>
</div>
</div>

<div class="dq-glass" role="group" aria-label="Hlavní čísla">
<div class="big"><strong class="dq-x dq-num"><em>Ø</em><span data-count="<?= e($fmt($dash['average'])) ?>" data-dec="1"><?= e($fmt($dash['average'])) ?></span></strong><span class="dq-label">Celkový průměr</span><?php if ($dash['averageDelta'] !== '–'): ?><small><?= e($dash['averageDelta']) ?> za 30 dní</small><?php endif; ?></div>
<div><strong class="dq-x dq-num"><?php if ($winRate === null): ?>–<?php else: ?><span data-count="<?= $winRate ?>"><?= $winRate ?></span>%<?php endif; ?></strong><span class="dq-label">Výhry</span><small><?= e($k['wins']['label'] ?? '') ?> · 30 dní</small></div>
<div><strong class="dq-x dq-num <?= $streak > 0 ? 'dq-y' : '' ?>" data-count="<?= $streak ?>"><?= $streak ?></strong><span class="dq-label">Série</span><small><?= e($days($streak)) ?> v řadě</small></div>
<div><strong class="dq-x dq-num" data-count="<?= (int) $progress['level'] ?>"><?= (int) $progress['level'] ?></strong><span class="dq-label">Level</span><div class="dq-lvl" title="<?= (int) $progress['intoLevel'] ?> / <?= (int) $progress['needed'] ?> XP"><i style="width:<?= e((string) $levelPct) ?>%"></i></div></div>
</div>
</section>

<?php if (($incomingFriends ?? 0) > 0): ?>
<a class="dq-card mt-4 flex items-center gap-4 p-4!" href="<?= e(url('/app/friends?folder=requests')) ?>">
<span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-accent text-black"><?= dartiqo_i('users', 'size-5') ?></span>
<span class="min-w-0 flex-1"><strong class="block text-sm">Máš <?= e($friendWord((int) $incomingFriends)) ?> o přátelství</strong><span class="dq-sub block">Otevři žádosti a potvrď je, nebo je odmítni.</span></span>
<?= dartiqo_i('arrow', 'size-4 shrink-0 text-zinc-500') ?>
</a>
<?php endif; ?>

<div id="live-hero" class="mt-4" data-href="<?= e(url('/app/live')) ?>" data-reload-on-finish hidden></div>

<div class="dq-grid">

<?php foreach ($kpiCards as $i => [$icon, $label, $value, $delta, $color, $note, $chart]): ?>
<a class="dq-card dq-kpi s3" href="<?= e(url('/app/statistics')) ?>">
<div class="dq-head"><b class="flex" style="color:<?= e($color) ?>"><?= dartiqo_i($icon, 'dq-ico') ?></b><span><?= e($label) ?></span><em class="dq-sub">30 dní</em></div>
<div class="mt-4 flex items-end justify-between gap-3">
<strong class="dq-x dq-num <?= $value === '–' ? 'opacity-40' : '' ?>"><?= e($value) ?></strong>
<?php if ($delta !== '–'): $down = str_starts_with($delta, '-'); ?><span class="dq-delta <?= $down ? 'down' : 'up' ?>"><?= e($delta) ?></span><?php endif; ?>
</div>
<?php if ($note !== null): ?><span class="dq-sub mt-1 block"><?= e($note) ?></span><?php endif; ?>
<div class="chart"><?= $chart ?></div>
</a>
<?php endforeach; ?>

<section class="dq-card s8" aria-labelledby="trend-title">
<div class="dq-head"><?= dartiqo_i('chart', 'dq-ico dq-y') ?><span id="trend-title">Průměr po dnech</span><a href="<?= e(url('/app/statistics')) ?>">Všechny statistiky →</a></div>
<div class="mt-4 flex flex-wrap items-end" style="gap:8px 36px">
<div><strong class="dq-x dq-num block" style="font-size:44px;line-height:1"><?= e($fmt($monthAvg)) ?></strong><span class="dq-sub">průměr za 30 dní</span></div>
<div><strong class="dq-num block text-2xl font-extrabold dq-y"><?= e($fmt($trendValues === [] ? null : $trendMax)) ?></strong><span class="dq-sub">nejlepší den</span></div>
<div><strong class="dq-num block text-2xl font-extrabold"><?= $trendDays ?></strong><span class="dq-sub">hracích dní</span></div>
</div>
<div class="dq-trend" role="img" aria-label="Denní průměr na 3 šipky za posledních 30 dní">
<?php if ($monthAvg !== null): ?><div class="dq-ref" style="bottom:<?= e((string) round((round($monthAvg, 1) - $trendMin) / $trendSpan * 100, 1)) ?>%"><em>Ø <?= e($fmt($monthAvg)) ?></em></div><?php endif; ?>
<?php foreach ($trend as $i => $value): $isLast = $i === count($trend) - 1; ?>
<?php if ($value === null): ?><span class="none" style="height:4%;animation-delay:<?= $i * 18 ?>ms" title="Bez hry"></span>
<?php else: ?><span class="<?= $isLast ? 'now' : ($value === $trendMax ? 'best' : '') ?>" style="height:<?= e((string) max(5, round(($value - $trendMin) / $trendSpan * 100, 1))) ?>%;animation-delay:<?= $i * 18 ?>ms"><b><?= e((string) $value) ?> · <?= $isLast ? 'dnes' : 'před ' . (29 - $i) . ' d' ?></b></span><?php endif; ?>
<?php endforeach; ?>
</div>
<div class="mt-3 flex justify-between text-[11px] font-semibold" style="color:var(--dq-muted)"><span>před 30 dny</span><span>dnes</span></div>
</section>

<div class="dq-stack s4">
<?php if (!empty($ranked['standing'])): ?>
<?php require __DIR__ . '/../partials/ranked-card.php'; ?>
<?php else: ?>
<a class="dq-card dq-cta" href="<?= e(url('/app/ranked')) ?>">
<span class="grid size-14 shrink-0 place-items-center rounded-2xl" style="background:linear-gradient(160deg,#f3b985,#b5683a);color:#4e2711"><?= dartiqo_i('trophy', 'size-7') ?></span>
<span class="min-w-0 flex-1"><span class="dq-label">Ranked</span><strong class="dq-x mt-1 block text-lg">Hraj o ligy</strong><span class="dq-sub block">Od Bronzu až po Legendu.</span></span>
</a>
<?php endif; ?>
<div class="dq-pair">
<button class="dq-card" type="button" data-sheet="sheet-daily">
<div class="dq-head"><?= dartiqo_i('flag', 'dq-ico dq-y') ?><span>Výzva</span></div>
<div class="mt-4 flex items-center gap-3">
<span class="dq-ring"><svg viewBox="0 0 64 64"><circle cx="32" cy="32" r="27" fill="none" stroke="currentColor" stroke-opacity=".12" stroke-width="7"/><circle cx="32" cy="32" r="27" fill="none" stroke="#faff00" stroke-width="7" stroke-linecap="round" stroke-dasharray="<?= round(169.6 * $tasksDone / 3, 1) ?> 170"/></svg><b class="dq-num"><?= $tasksDone ?>/3</b></span>
<span class="dq-sub leading-snug"><?= $nextTask ? 'Zbývá ' . e($nextTask[0]) : 'Vše splněno' ?></span>
</div>
</button>
<button class="dq-card" type="button" data-sheet="sheet-streak">
<div class="dq-head"><?= dartiqo_i('flame', 'dq-ico text-orange-300') ?><span>Série</span></div>
<div class="mt-4 flex items-baseline gap-1.5"><strong class="dq-x dq-num <?= $streak > 0 ? 'dq-y' : '' ?>" style="font-size:44px;line-height:1"><?= $streak ?></strong><span class="dq-sub font-semibold"><?= e($days($streak)) ?></span></div>
<span class="dq-sub mt-1 block">Nejdelší <?= (int) $dash['longestStreak'] ?> <?= e($days((int) $dash['longestStreak'])) ?></span>
</button>
</div>
<div class="dq-card">
<div class="dq-head"><?= dartiqo_i('chart', 'dq-ico dq-y') ?><span>Forma</span><em class="dq-sub"><?= $form === [] ? 'posledních 5' : $formWins . ' z ' . count($form) . ' vyhráno' ?></em></div>
<div class="dq-form" aria-label="Forma výher a proher">
<?php for ($i = 0; $i < 5; $i++): $result = $form[$i] ?? null; ?>
<?php if ($result === null): ?><i style="border:1px dashed var(--dq-line)"></i>
<?php else: ?><i style="<?= $result === 'win' ? 'background:#34d399;color:#000' : 'background:rgb(255 255 255 / .06);color:var(--dq-muted)' ?>"><?= e(dartiqo_result($result)['mark']) ?></i><?php endif; ?>
<?php endfor; ?>
</div>
</div>
</div>

<section class="dq-card s5" aria-label="Aktivita, <?= e(mb_strtolower($monthName)) ?>: <?= $activeMonth ?> <?= e($activeWord) ?>">
<div class="dq-head"><?= dartiqo_i('chart', 'dq-ico dq-y') ?><span>Aktivita</span><em class="dq-sub"><?= e(mb_convert_case($monthName, MB_CASE_TITLE)) ?></em></div>
<div class="mt-4 flex items-end gap-3">
<strong class="dq-x dq-num leading-none <?= $activeMonth > 0 ? 'dq-y' : '' ?>" style="font-size:60px" data-count="<?= $activeMonth ?>"><?= $activeMonth ?></strong>
<span class="dq-sub mb-2"><?= e($activeWord) ?> tento měsíc</span>
</div>
<div class="dq-bars" role="img" aria-label="Tento týden <?= $weekTotal ?> her">
<?php foreach ($week as $i => $w): $h = $w['count'] === 0 ? 0 : max(22, 110 * min(1, $w['count'] / max($best, 3))); ?>
<span class="<?= $w['today'] ? 'is-today' : '' ?>"><span class="bar<?= $w['future'] ? ' future' : '' ?><?= $w['today'] ? ' today' : '' ?>"><?php if ($h > 0): ?><i style="height:<?= round($h) ?>px;animation-delay:<?= $i * 60 ?>ms"></i><em><?= $w['count'] ?></em><?php endif; ?></span><?= e($w['label']) ?></span>
<?php endforeach; ?>
</div>
<div class="dq-strip" aria-hidden="true"><?php foreach ($month as $m): ?><i class="<?= $m['count'] > 0 ? 'on' : '' ?><?= $m['future'] ? ' f' : '' ?><?= $m['today'] ? ' t' : '' ?>"></i><?php endforeach; ?></div>
<div class="mt-2 flex justify-between text-[11px] font-semibold" style="color:var(--dq-muted)"><span>1.</span><span class="<?= $playedToday ? 'dq-y' : '' ?>"><?= $playedToday ? 'Dnes odehráno' : 'Dnes ještě nic' ?></span><span><?= $monthLen ?>.</span></div>
<div class="dq-mini">
<div><strong class="dq-num"><?= $weekTotal ?></strong><span>her tento týden</span></div>
<div><strong class="dq-num"><?= $best ?></strong><span>nejvíc za den</span></div>
<div><strong class="dq-num"><?= (int) $dash['monthDays'] ?></strong><span>dní v měsíci</span></div>
<div><strong class="dq-num"><?= (int) $dash['longestStreak'] ?></strong><span>nejdelší série</span></div>
</div>
</section>

<section class="dq-card s7" aria-labelledby="recent-title">
<div class="dq-head"><?= dartiqo_i('clock', 'dq-ico dq-y') ?><span id="recent-title">Moje hry</span><?php if ($recent !== []): ?><a href="<?= e(url('/app/games')) ?>">Všechny hry →</a><?php endif; ?></div>
<?php if ($recent !== []): ?>
<div class="dq-games">
<?php foreach ($recent as $game): ?>
<?php $attrs = ''; require __DIR__ . '/../partials/game-row.php'; ?>
<?php endforeach; ?>
</div>
<?php else: ?>
<div class="mt-4 flex flex-col items-center gap-3 rounded-2xl border border-dashed border-white/10 px-6 py-10 text-center">
<span class="grid size-12 place-items-center rounded-2xl bg-white/[.04] text-zinc-500 [&_svg]:size-5"><?= dartiqo_i('clock') ?></span>
<strong class="text-sm">Zatím žádné hry</strong>
<p class="dq-sub max-w-sm">Dohraj zápas v aplikaci a objeví se tady.</p>
</div>
<?php endif; ?>
</section>

<div class="dq-more s12">
<a class="dq-card" href="<?= e(url('/app/career')) ?>">
<div class="dq-head"><?= dartiqo_i('trophy', 'dq-ico dq-y') ?><span>Kariéra</span><em>›</em></div>
<strong class="dq-x mt-4 block text-2xl">Kariéra</strong><span class="dq-sub">Až po Tour Card</span>
</a>
<a class="dq-card" href="<?= e(url('/app/friends')) ?>">
<div class="dq-head"><?= dartiqo_i('users', 'dq-ico dq-y') ?><span>Kamarádi</span><em>›</em></div>
<strong class="dq-x mt-4 block text-2xl">Kamarádi</strong><span class="dq-sub"><?= ($incomingFriends ?? 0) > 0 ? e($friendWord((int) $incomingFriends)) : 'Přidej a porovnej se' ?></span>
</a>
<a class="dq-card" href="<?= e(url('/app/profile')) ?>">
<div class="dq-head"><?= dartiqo_i('bolt', 'dq-ico dq-y') ?><span>Profil</span><em>›</em></div>
<strong class="dq-x mt-4 block text-2xl"><?= e($progress['rank']) ?></strong><span class="dq-sub dq-num"><?= e(number_format((int) $progress['intoLevel'], 0, ',', ' ')) ?> / <?= e(number_format((int) $progress['needed'], 0, ',', ' ')) ?> XP do levelu <?= (int) $progress['level'] + 1 ?></span>
</a>
<a class="dq-card dq-soon" href="<?= e(url('/tournaments')) ?>">
<div class="dq-head"><?= dartiqo_i('flag', 'dq-ico') ?><span>Turnaje</span><b>BRZY</b></div>
<strong class="dq-x mt-4 block text-2xl opacity-60">Turnaje</strong><span class="dq-sub">Připravujeme</span>
</a>
</div>

</div>
</main>

<script>
(() => {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  document.querySelectorAll('.dq [data-count]').forEach((el) => {
    const target = parseFloat(el.dataset.count);
    if (!Number.isFinite(target)) return;
    const dec = parseInt(el.dataset.dec || '0', 10);
    const start = performance.now() + 450;
    const tick = (now) => {
      const t = Math.min(1, Math.max(0, (now - start) / 1600));
      const eased = 1 - Math.pow(1 - t, 3);
      el.textContent = (target * eased).toFixed(dec);
      if (t < 1) requestAnimationFrame(tick);
    };
    el.textContent = (0).toFixed(dec);
    requestAnimationFrame(tick);
  });
})();
</script>

<dialog class="m-auto max-h-[min(860px,calc(100svh-2rem))] w-[min(520px,calc(100%-2rem))] overflow-auto rounded-[28px] border border-white/10 bg-zinc-950 p-5 text-left text-zinc-100 shadow-2xl backdrop:bg-black/70 backdrop:backdrop-blur-sm open:animate-reveal" id="sheet-daily">
<div class="mb-4 flex items-center justify-between gap-3"><p class="eyebrow">Dnes</p><button class="icon-btn size-9" type="button" data-sheet-close aria-label="Zavřít">×</button></div>
<div class="relative overflow-hidden rounded-3xl bg-accent p-6 text-black">
<span class="pointer-events-none absolute -right-8 -bottom-8 size-36 rounded-full border-[14px] border-black/[.06]" aria-hidden="true"></span>
<span class="text-[11px] font-semibold tracking-[.16em] uppercase opacity-60">Denní výzva</span>
<strong class="num mt-3 block text-6xl leading-none"><?= $tasksDone ?> <small class="text-2xl opacity-50">/ 3</small></strong>
<span class="mt-3 block text-sm opacity-75">Splň všechny tři v aplikaci. Za hotový úkol přibude 50 XP.</span>
<div class="mt-5 flex gap-1.5"><?php foreach ($tasks as $task): ?><i class="h-1.5 flex-1 rounded-full <?= $task[2] ? 'bg-black' : 'bg-black/15' ?>"></i><?php endforeach; ?></div>
</div>
<div class="mt-3 flex flex-col gap-2">
<?php foreach ($tasks as [$name, $meta, $done]): ?>
<div class="flex items-center gap-3 rounded-2xl p-3 <?= $done ? 'tile opacity-70' : 'bg-accent/[.06] ring-1 ring-accent/30 ring-inset' ?>">
<b class="grid size-9 shrink-0 place-items-center rounded-xl <?= $done ? 'bg-emerald-400/15 text-emerald-300' : 'bg-accent/15 text-accent' ?>"><?= $done ? dartiqo_i('check', 'size-4') : dartiqo_i('target', 'size-4') ?></b>
<span class="min-w-0 flex-1"><strong class="block text-sm <?= $done ? 'line-through decoration-zinc-600' : '' ?>"><?= e($name) ?></strong><small class="block text-xs text-zinc-500"><?= e($meta) ?></small></span>
<?php if (!$done): ?><span class="chip bg-accent text-black">+50 XP</span><?php endif; ?>
</div>
<?php endforeach; ?>
</div>
</dialog>

<dialog class="m-auto max-h-[min(860px,calc(100svh-2rem))] w-[min(520px,calc(100%-2rem))] overflow-auto rounded-[28px] border border-white/10 bg-zinc-950 p-5 text-left text-zinc-100 shadow-2xl backdrop:bg-black/70 backdrop:backdrop-blur-sm open:animate-reveal" id="sheet-streak">
<div class="mb-4 flex items-center justify-between gap-3"><p class="eyebrow">Série</p><button class="icon-btn size-9" type="button" data-sheet-close aria-label="Zavřít">×</button></div>
<div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-orange-300 to-orange-500 p-6 text-black">
<span class="text-[11px] font-semibold tracking-[.16em] uppercase opacity-60">Série hracích dní</span>
<strong class="num mt-3 block text-6xl leading-none"><?= $dash['streak'] ?> <small class="text-2xl opacity-50"><?= $days($dash['streak']) ?></small></strong>
<span class="mt-3 block text-sm opacity-75"><?= $dash['playedToday'] ? 'Dnešek máš odehraný.' : 'Dnešek ještě chybí. Sérii udržíš zápasem v aplikaci.' ?></span>
<div class="mt-5 grid grid-cols-7 gap-1.5 text-center">
<?php foreach ($streakDays as $day): ?>
<div>
<small class="block text-[9px] font-semibold opacity-60"><?= e($day['label']) ?></small>
<i class="mx-auto mt-1 grid aspect-square w-full max-w-9 place-items-center rounded-xl text-xs not-italic <?= $day['trained'] ? 'bg-black text-orange-300' : ($day['today'] ? 'border-2 border-dashed border-black/40' : 'bg-black/10') ?>"><?= $day['trained'] ? '✓' : '' ?></i>
</div>
<?php endforeach; ?>
</div>
</div>
<div class="mt-3 grid grid-cols-2 gap-2">
<div class="tile p-4"><span class="eyebrow">Nejdelší série</span><strong class="num mt-1 block text-2xl"><?= $dash['longestStreak'] ?> <?= $days($dash['longestStreak']) ?></strong></div>
<div class="tile p-4"><span class="eyebrow">Tento měsíc</span><strong class="num mt-1 block text-2xl"><?= $dash['monthDays'] ?> <?= $days($dash['monthDays']) ?></strong></div>
</div>
</dialog>
