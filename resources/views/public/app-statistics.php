<?php
require_once __DIR__ . '/../partials/ui.php';

/** @var \App\Services\MatchInsights $insights */
if ($insights->isEmpty()) {
    echo dartiqo_empty_page('Statistiky', 'Tvoje čísla', 'Zatím žádné statistiky', 'Průměr, zavírání a mapa zásahů se tu ukážou po prvním dohraném zápase z aplikace.', 'chart');
    return;
}
$dash = $insights->statistics();
$periods = $dash['periods'];
$defaultPeriod = $dash['default'];
$active = $periods[$defaultPeriod];
$records = $insights->records();
$miles = $insights->milestones();

$minutes = static function (int $m): string {
    $h = intdiv($m, 60);
    $min = $m % 60;
    if ($h === 0) {
        return $min . ' min';
    }
    return $h . ' h ' . str_pad((string) $min, 2, '0', STR_PAD_LEFT) . ' min';
};
$timeTotal = array_sum(array_column($active['time'], 1));
$timeDaily = (int) round($timeTotal / max(1, count($active['chart'])));
$timeTop = array_reduce($active['time'], static fn (?array $top, array $row): array => $top === null || $row[1] > $top[1] ? $row : $top);
$timeShare = static fn (int $m): int => $timeTotal ? (int) round($m / $timeTotal * 100) : 0;
?>
<main class="@container/dash mx-auto w-full max-w-7xl">
<header class="mb-8 flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
<div>
<p class="eyebrow">Výkon</p>
<h1 class="mt-2">Statistiky</h1>
<p class="mt-1 max-w-xl text-sm text-zinc-400">Průměr, zavírání, skórování, terč i čas u desky. Přepni období a projdi celý výkon.</p>
</div>
<div class="flex flex-wrap items-center gap-2">
<div class="seg" role="group" aria-label="Období">
<?php foreach (array_keys($periods) as $name): ?>
<button class="<?= $name === $defaultPeriod ? 'active' : '' ?>" type="button" data-period="<?= e($name) ?>"><?= e($name) ?></button>
<?php endforeach; ?>
</div>
<a class="icon-btn" href="<?= e(url('/app/games')) ?>" aria-label="Moje hry" title="Moje hry"><?= dartiqo_i('arrow') ?></a>
</div>
</header>

<?php
$closing = $active['closing'];
$wins = $active['wins'];
$bandTotal = array_sum(array_column($active['bands'], 1));
$lost = max(0, (int) $wins['played'] - (int) $wins['won']);
$milesDone = count(array_filter($miles, static fn (array $m): bool => $m[1]));
$sec = static fn (string $icon, string $title, string $extra = ''): string => '<div class="ios-sec">' . dartiqo_i($icon) . '<span>' . e($title) . '</span>' . $extra . '</div>';
?>
<style>
/* Statistiky ve stylu iOS: sekce s ikonou a nadpisem, tmavé karty, dlaždice s čísly. */
.sx{display:grid;gap:22px;grid-template-columns:minmax(0,1fr)}
@media (min-width:1200px){.sx{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}.sx .wide{grid-column:1/-1}}
.sx>div{display:flex;flex-direction:column;gap:12px;min-width:0}
.sx-hero{display:grid;gap:22px}
@media (min-width:900px){.sx-hero{grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);align-items:center}}
.sx-ring{--p:0;position:relative;width:112px;height:112px;flex:none;border-radius:50%;background:conic-gradient(#34d399 calc(var(--p)*1%),rgb(255 255 255 / .1) 0);box-shadow:0 0 24px -6px rgb(52 211 153 / .5)}
.sx-ring::before{content:"";position:absolute;inset:9px;border-radius:50%;background:#161616}
[data-theme=light] .sx-ring::before{background:#fff}
.sx-ring>span{position:absolute;inset:0;display:grid;place-content:center;text-align:center}
.sx-ring strong{font-size:24px;font-weight:800;line-height:1}
.sx-ring small{font-size:11px;font-weight:600;color:var(--color-zinc-500);margin-top:2px}
.sx-big{font-size:clamp(56px,6vw,88px);line-height:.9}
.sx-share{display:flex;gap:3px;height:8px}
.sx-share i{display:block;height:100%;border-radius:99px;transition:width .4s}
.sx-legend{display:flex;gap:18px;flex-wrap:wrap;font-size:13px;color:var(--color-zinc-400)}
.sx-legend b{color:var(--color-zinc-100);font-weight:700;margin-right:4px}
.sx-legend i{display:inline-block;width:7px;height:7px;border-radius:50%;margin-right:6px}
.sx-cells{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
#kpi-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
@media (min-width:700px){#kpi-grid{grid-template-columns:repeat(4,minmax(0,1fr))}}
#kpi-grid>.panel{padding:12px 14px!important;border-radius:14px!important;border:0!important;background:rgb(255 255 255 / .06)!important}
#kpi-grid>.panel strong{font-size:22px!important;margin-top:4px!important}
#kpi-grid>.panel .eyebrow{font-size:11px;letter-spacing:.06em}
.sx-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding-top:14px;border-top:1px solid rgb(255 255 255 / .08);font-size:14px;color:var(--color-zinc-400)}
#win-form i{width:24px!important;height:24px!important;border-radius:7px!important;font-size:10px!important}
.sx-time{display:grid;gap:24px;align-items:center}
@media (min-width:768px){.sx-time{grid-template-columns:13rem minmax(0,1fr);gap:40px}}
.sx-time-legend{display:grid;gap:8px}
@media (min-width:1000px){.sx-time-legend{grid-template-columns:1fr 1fr}}
.sx-rec{display:grid;gap:8px;grid-template-columns:repeat(2,minmax(0,1fr))}
@media (min-width:700px){.sx-rec{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media (min-width:1400px){.sx-rec{grid-template-columns:repeat(6,minmax(0,1fr))}}
</style>

<div class="sx" id="stats" aria-labelledby="stats-title">
<h2 id="stats-title" class="sr-only">Celkový výkon</h2>

<div class="wide">
<?= $sec('chart', 'Přehled') ?>
<div class="panel sx-hero" style="background-image:radial-gradient(40% 90% at 0% 0%,rgb(250 255 0 / .12),transparent 70%)">
<div class="flex flex-col gap-5">
<div class="flex items-center gap-5">
<div class="sx-ring" id="sx-ring" style="--p:<?= (int) $wins['rate'] ?>"><span><strong class="num" id="hero-win"><?= e((string) $wins['rate']) ?> %</strong><small>výher</small></span></div>
<div class="min-w-0">
<span class="eyebrow">Průměr na 3 šipky</span>
<div class="mt-1 flex items-end gap-3"><strong id="stat-average" class="num sx-big ios-x"><?= e($active['average']) ?></strong><em id="stat-delta" class="chip mb-2 bg-emerald-400/10 text-emerald-300 not-italic ring-1 ring-emerald-400/25 ring-inset"><?= e($active['delta']) ?></em></div>
<p id="stat-delta-note" class="mt-2 text-sm text-zinc-400"><?= e($active['deltaNote']) ?></p>
</div>
</div>
<div class="flex flex-col gap-2.5">
<div class="sx-share" aria-hidden="true"><i id="win-bar" style="width:<?= e((string) $wins['rate']) ?>%;background:#34d399"></i><i style="flex:1;background:#fb7185"></i></div>
<div class="sx-legend"><span><i style="background:#34d399"></i><b id="win-won"><?= (int) $wins['won'] ?></b>výhry</span><span><i style="background:#fb7185"></i><b id="win-lost"><?= $lost ?></b>prohry</span><span><b id="win-played"><?= (int) $wins['played'] ?></b>zápasů</span></div>
</div>
</div>
<div class="flex flex-col gap-3">
<div class="sx-cells">
<div class="ios-cell"><span class="ios-cell-ico" style="color:#faff00;background:rgb(250 255 0 / .14)"><?= dartiqo_i('check') ?></span><span><strong id="hero-co" class="num"><?= e((string) $closing['rate']) ?> %</strong><small>na double</small></span></div>
<div class="ios-cell"><span class="ios-cell-ico" style="color:#34d399;background:rgb(52 211 153 / .14)"><?= dartiqo_i('trophy') ?></span><span><strong id="win-rate" class="num"><?= e((string) $wins['rate']) ?> %</strong><small>úspěšnost</small></span></div>
<div class="ios-cell"><span class="ios-cell-ico" style="color:#38bdf8;background:rgb(56 189 248 / .14)"><?= dartiqo_i('target') ?></span><span><strong id="hero-played" class="num"><?= (int) $wins['played'] ?></strong><small>zápasů</small></span></div>
</div>
<div id="kpi-grid">
<?php foreach ($active['kpis'] as [$label, $value, $detail]): ?>
<article class="panel"><span class="eyebrow"><?= e($label) ?></span><strong class="num block leading-none"><?= e($value) ?></strong><small class="mt-1 block text-xs text-zinc-500"><?= e($detail) ?></small></article>
<?php endforeach; ?>
</div>
<div class="sx-row"><span>Forma</span><span class="flex gap-1.5" id="win-form"><?php foreach ($wins['form'] as $won): ?><i class="grid size-8 place-items-center rounded-lg text-[11px] font-bold not-italic <?= $won ? 'bg-emerald-400/90 text-black' : 'bg-white/[.06] text-zinc-500' ?>"><?= $won ? 'V' : 'P' ?></i><?php endforeach; ?></span></div>
<div class="sx-row" style="border:0;padding-top:0"><span id="win-ratio"><?= (int) $wins['won'] ?> z <?= (int) $wins['played'] ?> zápasů</span><span class="text-zinc-500">v období</span></div>
</div>
</div>
</div>

<div class="wide">
<?= $sec('chart', 'Průběh po dnech') ?>
<div class="panel">
<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
<p class="text-sm text-zinc-400">Denní průměr na 3 šipky ve zvoleném období.</p>
<div class="seg p-0.5 [&>button]:h-7 [&>button]:px-3 [&>button]:text-[11px]" role="group" aria-label="Typ grafu">
<button class="active" type="button" data-trend="bar" aria-pressed="true">Sloupce</button>
<button type="button" data-trend="line" aria-pressed="false">Linka</button>
<button type="button" data-trend="area" aria-pressed="false">Plocha</button>
</div>
</div>
<div class="relative" style="height:16rem"><canvas id="stat-chart" role="img" aria-label="Denní průměr na 3 šipky"></canvas></div>
</div>
</div>

<div>
<?= $sec('check', 'Zavírání') ?>
<article class="panel">
<div class="flex items-center gap-5">
<strong id="co-rate" class="num ios-x text-accent" style="font-size:52px;line-height:1"><?= e((string) $closing['rate']) ?> %</strong>
<div class="min-w-0 flex-1"><p class="text-sm text-zinc-400">úspěšnost na double</p><div class="meter mt-2 h-2"><i id="co-bar" class="bg-accent shadow-[0_0_12px_#faff0080]" style="width:<?= e((string) $closing['rate']) ?>%"></i></div></div>
<div class="ios-cell shrink-0"><span><strong id="co-ratio" class="num"><?= e((string) $closing['hits']) ?> / <?= e((string) $closing['attempts']) ?></strong><small>zavření / šipky</small></span></div>
</div>
<div class="mt-5 grid gap-2 sm:grid-cols-2" id="co-extremes">
<?php foreach ([['Nejlepší double', $closing['best'], 'best'], ['Nejslabší double', $closing['worst'], 'worst']] as [$title, $row, $kind]): $pct = $row[2] ? (int) round($row[1] / $row[2] * 100) : 0; ?>
<div class="rounded-2xl p-4 ring-1 ring-inset <?= $kind === 'best' ? 'bg-emerald-400/[.07] ring-emerald-400/25' : 'bg-rose-400/[.07] ring-rose-400/25' ?>">
<span class="text-[10px] font-semibold tracking-widest uppercase <?= $kind === 'best' ? 'text-emerald-300' : 'text-rose-300' ?>"><?= e($title) ?></span>
<div class="mt-1 flex items-end justify-between gap-2"><strong class="num text-2xl"><?= e($row[0]) ?></strong><b class="num <?= $kind === 'best' ? 'text-emerald-300' : 'text-rose-300' ?>"><?= e((string) $pct) ?> %</b></div>
<small class="text-xs text-zinc-500"><?= e((string) $row[1]) ?> z <?= e((string) $row[2]) ?> pokusů</small>
</div>
<?php endforeach; ?>
</div>
<div class="mt-6 mb-3 flex items-end justify-between gap-3"><h3>Podle doublu</h3><span id="co-meta" class="text-xs text-zinc-500"><?= e((string) $closing['count']) ?> zavření · nejvyšší <?= e((string) $closing['highest']) ?> · Ø <?= e((string) $closing['average']) ?></span><span id="co-total" hidden><?= e((string) $closing['attempts']) ?> pokusů</span></div>
<div class="flex flex-col gap-1.5" id="co-list">
<?php foreach ($closing['doubles'] as [$name, $hits, $attempts]):
    $pct = $attempts ? (int) round($hits / $attempts * 100) : 0;
    [$fill, $ink] = $name === $closing['best'][0] ? ['#4ade80', 'text-emerald-300'] : ($name === $closing['worst'][0] ? ['#fb7185', 'text-rose-300'] : ['#faff00', 'text-zinc-100']);
?>
<div class="tile flex items-center gap-3 px-3 py-2"><strong class="num w-9 shrink-0 text-sm"><?= e($name) ?></strong><div class="meter flex-1"><i style="width:<?= e((string) $pct) ?>%;background:<?= e($fill) ?>"></i></div><small class="num w-11 shrink-0 text-right text-[11px] text-zinc-500"><?= e((string) $hits) ?>/<?= e((string) $attempts) ?></small><b class="num w-10 shrink-0 text-right text-xs <?= e($ink) ?>"><?= e((string) $pct) ?> %</b></div>
<?php endforeach; ?>
</div>
<p class="mt-5 mb-2 text-[11px] font-semibold tracking-widest text-zinc-500 uppercase">Zavření podle zbytku</p>
<div class="grid grid-cols-4 gap-2" id="co-ranges">
<?php foreach ($closing['ranges'] as [$label, $count]): ?>
<div class="tile px-2 py-2 text-center"><strong class="num block text-lg"><?= e((string) $count) ?></strong><span class="mt-0.5 block text-[10px] text-zinc-400"><?= e($label) ?></span></div>
<?php endforeach; ?>
</div>
</article>
</div>

<div>
<?= $sec('bolt', 'Skórování', '<em id="score-total">' . e((string) $bandTotal) . ' kol</em>') ?>
<article class="panel flex flex-col" style="height:100%">
<p class="text-sm text-zinc-400">Rozložení kol podle nahraných bodů ve zvoleném období.</p>
<div class="relative mt-4 min-h-64 flex-1"><div class="absolute inset-0"><canvas id="score-chart" role="img" aria-label="Rozložení kol podle skóre"></canvas></div></div>
<div class="mt-4 grid grid-cols-4 gap-2" id="score-grid">
<?php foreach ($active['bands'] as [$label, $count, $color]): ?>
<div class="tile px-2 py-2 text-center"><strong class="num block text-lg"><?= e((string) $count) ?></strong><span class="mt-0.5 inline-flex items-center gap-1 text-[10px] text-zinc-400"><i class="size-1.5 rounded-full" style="background:<?= e($color) ?>"></i><?= e($label) ?></span></div>
<?php endforeach; ?>
</div>
</article>
</div>

<div>
<?= $sec('target', 'Terč · podíl zásahů') ?>
<article class="panel">
<p class="text-sm text-zinc-400">Čím světlejší pole, tím častěji ho trefuješ. Klepni na číslo pro počty.</p>
<div id="aim-chart" class="mt-4"></div>
<div class="mt-4 flex items-center gap-3 text-[11px] text-zinc-500"><span>Méně</span><span class="h-1.5 flex-1 rounded-full bg-[linear-gradient(90deg,#221e1e,#5c2616,#d65c12,#fac800,#faff00,#feffd6)]"></span><span>Více</span></div>
<div class="mt-4 sx-cells">
<div class="ios-cell"><span><strong id="aim-min" class="num">0,0 %</strong><small>nejméně</small></span></div>
<div class="ios-cell"><span><strong id="aim-max" class="num text-accent">0 %</strong><small>nejvíce</small></span></div>
<div class="ios-cell"><span><strong id="aim-bull" class="num">0 %</strong><small>bull</small></span></div>
</div>
<div id="aim-detail" class="tile mt-2 p-4 text-xs text-zinc-500" aria-live="polite">Klepni na číslo na terči pro počty.</div>
<h3 class="mt-6">Rozložení zásahů</h3>
<div class="mt-3 flex flex-col gap-2.5" id="map-shares"></div>
</article>
</div>

<div>
<?= $sec('target', 'Terč · kam šipky padají') ?>
<article class="panel">
<div class="flex items-start justify-between gap-3">
<p class="text-sm text-zinc-400">Tečky jsou hody. Žlutě je číslo, kam míříš nejčastěji, vedle vidíš, kolik šipek uletí do stran.</p>
<div class="seg shrink-0 p-0.5">
<button class="w-8 justify-center px-0! text-base" type="button" data-heat-zoom="-0.35" aria-label="Oddálit mapu">−</button>
<button class="w-8 justify-center px-0! text-base" type="button" data-heat-zoom="0.35" aria-label="Přiblížit mapu">+</button>
</div>
</div>
<div class="mt-4 overflow-hidden rounded-3xl bg-[radial-gradient(circle_at_50%_45%,#18181c,#09090b_70%)] p-4 ring-1 ring-white/[.06] ring-inset">
<svg id="heat-board" class="mx-auto aspect-square w-full" viewBox="0 0 500 500" role="img" aria-label="Mapa dopadů šipek na terči"></svg>
</div>
<div class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-[11px] text-zinc-400">
<span class="inline-flex items-center gap-1.5"><i class="size-2 rounded-full bg-zinc-50 ring-2 ring-black"></i>Hod</span>
<span class="inline-flex items-center gap-1.5"><i class="h-1.5 w-6 rounded-full bg-[linear-gradient(90deg,#ff4800,#ffc400,#faff00,#ffffe6)]"></i>Hustota</span>
<span class="inline-flex items-center gap-1.5"><i class="size-3 rounded-[3px] border-2 border-accent"></i>Hlavní cíl</span>
<span class="inline-flex items-center gap-1.5"><i class="size-3 rounded-[3px] border border-dashed border-zinc-300"></i>Sousední čísla</span>
</div>
<div class="mt-4 flex flex-col gap-2" id="heat-stats"></div>
<h3 class="mt-6">Nejčastější pole</h3>
<div class="mt-3 grid gap-x-6 gap-y-2.5 sm:grid-flow-col sm:grid-cols-2 sm:grid-rows-3" id="map-fields"></div>
</article>
</div>

<div class="wide">
<?= $sec('clock', 'Čas u terče', '<em>Ø <b id="time-daily">' . e($minutes($timeDaily)) . '</b> denně</em>') ?>
<article class="panel">
<div class="sx-time">
<div class="relative mx-auto size-52">
<canvas id="time-chart" role="img" aria-label="Čas u terče podle způsobu hry"></canvas>
<div class="pointer-events-none absolute inset-0 grid place-content-center text-center">
<strong id="time-total" class="num text-xl leading-none"><?= e($minutes($timeTotal)) ?></strong>
<span class="mt-1.5 text-[10px] tracking-widest text-zinc-500 uppercase">celkem</span>
</div>
</div>
<div class="flex flex-col gap-2">
<div class="sx-time-legend" id="time-legend">
<?php foreach ($active['time'] as [$label, $mins, $color]): $share = $timeShare($mins); ?>
<div class="tile px-4 py-3">
<div class="flex items-center justify-between gap-3 text-sm"><span class="flex items-center gap-2.5 text-zinc-300"><i class="size-2.5 rounded-full" style="background:<?= e($color) ?>"></i><?= e($label) ?></span><span class="flex items-baseline gap-3"><b class="num text-white"><?= e($minutes($mins)) ?></b><small class="num w-9 text-right text-xs text-zinc-500"><?= e((string) $share) ?> %</small></span></div>
<div class="meter mt-2.5"><i style="width:<?= e((string) $share) ?>%;background:<?= e($color) ?>"></i></div>
</div>
<?php endforeach; ?>
</div>
<p id="time-note" class="px-1 pt-1 text-xs text-zinc-500">Nejvíc času trávíš <b class="text-zinc-200"><?= e(mb_strtolower($timeTop[0])) ?></b> – <?= e((string) $timeShare($timeTop[1])) ?> % z celku.</p>
</div>
</div>
</article>
</div>

<div class="wide" aria-labelledby="records-title">
<?= $sec('trophy', 'Rekordy') ?>
<h2 id="records-title" class="sr-only">Rekordy</h2>
<div class="sx-rec">
<?php foreach ($records as [$label, $value, $icon]): ?>
<div class="ios-cell"><span class="ios-cell-ico" style="color:#faff00;background:rgb(250 255 0 / .14)"><?= dartiqo_i($icon) ?></span><span><strong class="num"><?= e($value) ?></strong><small><?= e($label) ?></small></span></div>
<?php endforeach; ?>
</div>
</div>

<div class="wide">
<?= $sec('flag', 'Milníky', '<em><b>' . $milesDone . '</b> / ' . count($miles) . '</em>') ?>
<div class="panel">
<div class="meter mb-5"><i class="bg-accent" style="width:<?= e((string) round($milesDone / count($miles) * 100)) ?>%"></i></div>
<div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
<?php foreach ($miles as [$label, $done]): ?>
<div class="flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-xs <?= $done ? 'bg-accent/[.06] text-zinc-100 ring-1 ring-accent/25 ring-inset' : 'tile text-zinc-500' ?>"><b class="grid size-6 shrink-0 place-items-center rounded-full <?= $done ? 'bg-accent text-black' : 'bg-white/10' ?>"><?= $done ? dartiqo_i('check', 'size-3.5') : '' ?></b><?= e($label) ?></div>
<?php endforeach; ?>
</div>
</div>
<p class="mt-2 px-1 text-xs text-zinc-600">Průměr je z dohraných zápasů. Čas u terče počítá i online, včetně vzdání. Jednotlivé zápasy jsou v Moje hry.</p>
</div>
</div>
<script>
// Kroužek výher sleduje číslo, které při změně období přepisuje app.js.
(() => {
  const ring = document.getElementById('sx-ring'), value = document.getElementById('hero-win');
  if (!ring || !value) return;
  const sync = () => ring.style.setProperty('--p', parseInt(value.textContent, 10) || 0);
  new MutationObserver(sync).observe(value, {childList: true, characterData: true, subtree: true});
})();
</script>
</main>

<script src="<?= e(asset('js/vendor/chart.umd.min.js')) ?>"></script>
<script type="application/json" id="dash-data"><?= json_encode($dash, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
