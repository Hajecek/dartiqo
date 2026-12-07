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
<style>
.dq{--dq-y:#faff00;--dq-cell:#151515;--dq-line:rgb(255 255 255 / .06);--dq-muted:rgb(255 255 255 / .45)}
[data-theme=light] .dq{--dq-cell:#fff;--dq-line:#00000014;--dq-muted:#71717a}
.dq-x{font-weight:900;font-stretch:125%;letter-spacing:-.03em;font-variation-settings:"wdth" 125}
.dq-num{font-variant-numeric:tabular-nums}
.dq-label{font-size:12px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;color:var(--dq-muted)}
.dq-hero{position:relative;isolation:isolate;overflow:hidden;border-radius:34px;background:#000;color:#fff;padding:22px 22px 22px}
.dq-wash{position:absolute;inset:0;z-index:-1;background:linear-gradient(180deg,#faff00 0%,#edd100 12%,#9e8000 30%,#3d2e00 48%,#0f0d00 62%,#000 74%);animation:dq-pour 1.1s .15s ease-out both;transform-origin:top}
.dq-glow{position:absolute;z-index:-1;border-radius:50%;pointer-events:none;animation:dq-in 1.5s .5s cubic-bezier(.2,.7,.2,1) both}
.dq-glow i{display:block;width:100%;height:100%;border-radius:50%}
.dq-glow.a{width:360px;height:360px;right:-40px;top:-60px;filter:blur(70px)}.dq-glow.a i{background:#ff800080;animation:dq-a 9s 1.4s ease-in-out infinite alternate}
.dq-glow.b{width:300px;height:300px;left:-60px;top:-20px;filter:blur(60px)}.dq-glow.b i{background:#ffff9980;animation:dq-b 11s 1.4s ease-in-out infinite alternate}
.dq-glow.c{width:320px;height:320px;left:40%;top:60px;filter:blur(80px)}.dq-glow.c i{background:#f29e0038;animation:dq-c 15s 1.4s ease-in-out infinite alternate}
@keyframes dq-pour{from{opacity:0;transform:scaleY(.35)}to{opacity:1;transform:none}}
@keyframes dq-in{from{opacity:0;transform:scale(.2)}to{opacity:1;transform:none}}
@keyframes dq-a{to{transform:translate(-100px,120px) scale(1.18)}}
@keyframes dq-b{to{transform:translate(130px,110px) scale(.88)}}
@keyframes dq-c{to{transform:translate(-170px,80px)}}
@media (prefers-reduced-motion:reduce){.dq *{animation:none!important}}
.dq-top{display:flex;align-items:center;justify-content:flex-end;gap:10px;flex-wrap:wrap}
.dq-chip{display:inline-flex;align-items:center;gap:8px;height:40px;padding:0 14px;border-radius:999px;font-size:14px;font-weight:600;color:#000;background:rgb(0 0 0 / .1);border:1px solid rgb(0 0 0 / .08);transition:background .2s}
.dq-chip:hover{background:rgb(0 0 0 / .18)}
.dq-chip svg{width:16px;height:16px}
.dq-chip b{display:grid;place-items:center;min-width:22px;height:22px;padding:0 6px;border-radius:999px;background:#000;color:#faff00;font-size:12px}
.dq-chip.icon{width:40px;padding:0;justify-content:center}
.dq-top .icon-btn{width:40px;height:40px;color:#000;background:rgb(0 0 0 / .1);border-color:rgb(0 0 0 / .08)}
.dq-date{position:relative;margin:6px auto 0;width:min(600px,100%);height:60px;display:grid;place-items:center;text-align:center}
.dq-date svg{position:absolute;inset:0;width:100%;height:100%;stroke:#fff;stroke-width:2.4;stroke-linecap:round}
.dq-date small{display:block;font-size:12px;font-weight:600;letter-spacing:.08em;color:rgb(255 255 255 / .6)}
.dq-date strong{display:block;font-size:19px}
.dq-hello{position:relative;padding:18px 0 14px;text-align:center}
.dq-hello::before{content:"";position:absolute;inset:0;background-image:radial-gradient(rgb(255 255 255 / .1) 1.2px,transparent 1.4px);background-size:9px 9px;-webkit-mask:radial-gradient(closest-side,#000,#0009 50%,transparent);mask:radial-gradient(closest-side,#000,#0009 50%,transparent);pointer-events:none}
.dq-hello h1{position:relative;margin:0;font-size:clamp(38px,6.2vw,72px);line-height:.92;text-transform:uppercase;background:linear-gradient(180deg,#fff 0%,#e4e4e7 45%,#9a9aa2 100%);-webkit-background-clip:text;background-clip:text;color:transparent;filter:drop-shadow(0 4px 8px rgb(0 0 0 / .45))}
.dq-hello p{position:relative;margin-top:12px;font-size:14px;color:rgb(255 255 255 / .62)}
.dq-glass{display:flex;align-items:center;margin:8px auto 0;max-width:760px;padding:16px 22px;border-radius:26px;background:rgb(0 0 0 / .32);border:1px solid rgb(255 255 255 / .12);backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px);box-shadow:inset 0 1px 0 rgb(255 255 255 / .1)}
.dq-glass .sep{width:1px;height:46px;background:rgb(255 255 255 / .12);flex:none}
.dq-glass .st{flex:1;text-align:center}
.dq-glass .st strong{display:block;font-size:24px;font-weight:800}
.dq-glass .dq-label{color:rgb(255 255 255 / .5);font-size:11px}
.dq-avg{flex:1.4;display:flex;flex-direction:column}
.dq-avg strong{font-size:clamp(34px,4vw,46px);line-height:1}
.dq-avg strong em{font-style:normal;font-size:.48em;color:#faff00;margin-right:6px;font-weight:800}
.dq-lvl{margin-top:8px;height:4px;border-radius:99px;background:rgb(255 255 255 / .14);overflow:hidden}
.dq-lvl i{display:block;height:100%;border-radius:inherit;background:#faff00;box-shadow:0 0 10px #faff00aa}
.dq-grid{display:grid;gap:16px;margin-top:16px}
@media (min-width:1100px){.dq-grid{grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);align-items:start}}
.dq-col{display:flex;flex-direction:column;gap:14px;min-width:0}
.dq-sec{margin:20px 5px 0}
.dq-actions{display:grid;grid-template-columns:1.2fr 1fr 1fr;gap:12px}
.dq-btn{display:flex;align-items:center;justify-content:center;gap:9px;height:60px;border-radius:999px;font-size:16px;white-space:nowrap;transition:transform .2s,background .2s}
.dq-btn:hover{transform:translateY(-1px)}
.dq-btn:active{transform:scale(.97)}
.dq-btn svg{width:18px;height:18px;flex:none}
.dq-btn.main{background:#fff;color:#000}
.dq-btn.alt{background:var(--dq-cell);color:inherit;border:1px solid rgb(255 255 255 / .08)}
[data-theme=light] .dq-btn.main{background:#09090b;color:#fff}
.dq-card{position:relative;overflow:hidden;border-radius:26px;padding:20px;background:linear-gradient(180deg,#1c1c1c,#121212);border:1px solid var(--dq-line)}
[data-theme=light] .dq-card{background:#fff}
.dq-cell{position:relative;display:flex;flex-direction:column;gap:16px;min-width:0;padding:18px;border-radius:24px;background:var(--dq-cell);border:1px solid var(--dq-line);text-align:left;color:inherit;transition:transform .2s,border-color .2s}
a.dq-cell:hover,button.dq-cell:hover{transform:translateY(-2px);border-color:rgb(250 255 0 / .25)}
.dq-cell-head{display:flex;align-items:center;gap:8px;font-size:12px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;color:var(--dq-muted)}
.dq-cell-head span{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dq-cell-head i{font-style:normal;font-size:9px;opacity:.8}
.dq-cell-icon{width:15px;height:15px;color:#faff00;flex:none}
[data-theme=light] .dq-cell-icon{color:#a16207}
.dq-pair{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.dq-title{font-size:18px;line-height:1.1}
.dq-sub{margin-top:4px;font-size:13px;color:var(--dq-muted)}
.dq-y{color:#faff00}
[data-theme=light] .dq-y{color:#a16207}
.dq-bars{display:flex;align-items:flex-end;gap:10px}
.dq-bars>span{flex:1;display:flex;flex-direction:column;align-items:center;gap:8px;font-size:12px;font-weight:500;color:var(--dq-muted)}
.dq-bars .bar{position:relative;width:18px;height:86px;border-radius:99px;background:rgb(255 255 255 / .08);overflow:hidden}
[data-theme=light] .dq-bars .bar{background:#0000000d}
.dq-bars .bar.future{opacity:.5}
.dq-bars .bar.today{box-shadow:inset 0 0 0 1.5px #faff00}
.dq-bars .bar i{position:absolute;left:0;right:0;bottom:0;border-radius:99px;background:linear-gradient(180deg,#faff00,#ff9e00);box-shadow:0 0 12px #faff0059;transform-origin:bottom;animation:dq-grow .9s cubic-bezier(.2,.7,.2,1) both}
.dq-bars .is-today{color:#faff00;font-weight:700}
@keyframes dq-grow{from{transform:scaleY(0)}}
.dq-strip{display:flex;align-items:center;gap:3px;height:14px}
.dq-strip i{flex:1;height:8px;border-radius:99px;background:rgb(255 255 255 / .14)}
[data-theme=light] .dq-strip i{background:#00000017}
.dq-strip i.f{opacity:.4}.dq-strip i.on{background:#faff00}.dq-strip i.t{height:14px}
.dq-ring{position:relative;width:56px;height:56px;flex:none}
.dq-ring svg{width:100%;height:100%;transform:rotate(-90deg)}
.dq-ring b{position:absolute;inset:0;display:grid;place-items:center;font-size:14px;font-weight:800}
.dq-soon{display:flex;align-items:center;gap:12px;height:58px;padding:0 18px;border-radius:22px;background:var(--dq-cell);border:1px dashed rgb(255 255 255 / .1);color:var(--dq-muted);font-weight:600}
.dq-soon svg{width:17px;height:17px}
.dq-soon b{margin-left:auto;height:24px;padding:0 10px;border-radius:99px;display:grid;place-items:center;background:#faff00;color:#000;font-size:12px;letter-spacing:.08em}
.dq-form{display:flex;gap:6px}
.dq-form i{flex:1;height:38px;border-radius:12px;display:grid;place-items:center;font-style:normal;font-size:12px;font-weight:800}
.dq-games>*+*{border-top:1px solid var(--dq-line)}
.dq-games{border-radius:26px;background:var(--dq-cell);border:1px solid var(--dq-line);overflow:hidden;padding:6px}
.dq-cta{display:flex;align-items:center;gap:16px;padding:18px 20px;border-radius:26px;background:radial-gradient(60% 140% at 0% 0%,#b5683a40,transparent 70%),var(--dq-cell);border:1px solid var(--dq-line);color:inherit}
@media (max-width:640px){.dq-hero{padding:16px;border-radius:28px}.dq-glass{padding:14px 12px}.dq-glass .st strong{font-size:19px}.dq-actions{grid-template-columns:1fr 1fr}.dq-actions .main{grid-column:1/-1}.dq-top .dq-chip span{display:none}}
</style>

<main class="dq mx-auto w-full max-w-7xl">

<section class="dq-hero" aria-label="Úvod">
<span class="dq-wash" aria-hidden="true"></span>
<span class="dq-glow a" aria-hidden="true"><i></i></span>
<span class="dq-glow b" aria-hidden="true"><i></i></span>
<span class="dq-glow c" aria-hidden="true"><i></i></span>

<div class="dq-top">
<div class="flex flex-wrap items-center gap-2">
<button class="dq-chip" type="button" data-sheet="sheet-daily"><?= dartiqo_i('flag') ?><span>Denní výzva</span><b><?= 3 - $tasksDone ?></b></button>
<button class="dq-chip" type="button" data-sheet="sheet-streak"><?= dartiqo_i('flame') ?><span>Série</span><b><?= $streak ?></b></button>
<?= dartiqo_theme_toggle() ?>
<button class="dq-chip icon" type="button" data-logout aria-label="Odhlásit se" title="Odhlásit se"><?= dartiqo_i('logout') ?></button>
</div>
</div>

<div class="dq-date">
<svg viewBox="0 0 600 60" preserveAspectRatio="xMidYMid meet" aria-hidden="true"><?= $ticks ?></svg>
<span class="relative"><small>DNES</small><strong class="dq-x"><?= e($dateShort) ?></strong></span>
</div>

<div class="dq-hello">
<h1 class="dq-x">Vítej<br><span data-player-first></span></h1>
<p><?= e($subtitle) ?></p>
</div>

<div class="dq-glass" role="group" aria-label="Průměr, výhry a level">
<div class="dq-avg">
<strong class="dq-x dq-num"><em>Ø</em><span data-count="<?= e($fmt($dash['average'])) ?>" data-dec="1"><?= e($fmt($dash['average'])) ?></span></strong>
<span class="dq-label mt-1">Průměr</span>
</div>
<span class="sep"></span>
<div class="st"><strong class="dq-num"><?php if ($winRate === null): ?>–<?php else: ?><span data-count="<?= $winRate ?>"><?= $winRate ?></span> %<?php endif; ?></strong><span class="dq-label" title="Za posledních 30 dní">Výhry</span></div>
<span class="sep"></span>
<div class="st"><strong class="dq-num" data-count="<?= (int) $progress['level'] ?>"><?= (int) $progress['level'] ?></strong><span class="dq-label">Level</span><div class="dq-lvl mx-auto w-16" title="<?= (int) $progress['intoLevel'] ?> / <?= (int) $progress['needed'] ?> XP"><i style="width:<?= e((string) $levelPct) ?>%"></i></div></div>
</div>
</section>

<?php if (($incomingFriends ?? 0) > 0): ?>
<a class="dq-cell mt-4 flex-row! items-center" href="<?= e(url('/app/friends?folder=requests')) ?>">
<span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-accent text-black"><?= dartiqo_i('users', 'size-5') ?></span>
<span class="min-w-0 flex-1"><strong class="block text-sm">Máš <?= e($friendWord((int) $incomingFriends)) ?> o přátelství</strong><span class="dq-sub block">Otevři žádosti a potvrď je, nebo je odmítni.</span></span>
<?= dartiqo_i('arrow', 'size-4 shrink-0 text-zinc-500') ?>
</a>
<?php endif; ?>

<div id="live-hero" class="mt-4" data-href="<?= e(url('/app/live')) ?>" data-reload-on-finish hidden></div>

<div class="dq-grid">
<div class="dq-col">

<?php if (!empty($ranked['standing'])): ?>
<?php require __DIR__ . '/../partials/ranked-card.php'; ?>
<?php else: ?>
<a class="dq-cta" href="<?= e(url('/app/ranked')) ?>">
<span class="grid size-14 shrink-0 place-items-center rounded-2xl" style="background:linear-gradient(160deg,#f3b985,#b5683a);color:#4e2711"><?= dartiqo_i('trophy', 'size-7') ?></span>
<span class="min-w-0 flex-1"><span class="dq-label">Ranked</span><strong class="dq-x dq-title mt-1 block">Hraj o ligy</strong><span class="dq-sub block">Od Bronzu až po Legendu. Zápas najdeš v aplikaci.</span></span>
<span class="dq-y text-sm font-semibold">Detail ›</span>
</a>
<?php endif; ?>

<div class="dq-actions">
<a class="dq-btn main dq-x" href="<?= e(url('/app/games')) ?>"><?= dartiqo_i('clock') ?>Moje hry</a>
<a class="dq-btn alt dq-x" href="<?= e(url('/app/statistics')) ?>"><?= dartiqo_i('chart') ?>Statistiky</a>
<a class="dq-btn alt dq-x" href="<?= e(url('/app/live')) ?>"><?= dartiqo_i('target') ?>Živě</a>
</div>

<section class="dq-card mt-4 flex flex-col gap-5" aria-label="Aktivita, <?= e(mb_strtolower($monthName)) ?>: <?= $activeMonth ?> <?= e($activeWord) ?>">
<div class="dq-cell-head"><?= dartiqo_i('chart', 'dq-cell-icon') ?><span>Aktivita</span><em class="not-italic"><?= e($monthName) ?></em></div>
<div class="flex items-end gap-6">
<div class="flex-1">
<strong class="dq-x dq-num block leading-none <?= $activeMonth > 0 ? 'dq-y' : '' ?>" style="font-size:56px" data-count="<?= $activeMonth ?>"><?= $activeMonth ?></strong>
<span class="dq-sub block"><?= e($activeWord) ?></span>
</div>
<div class="text-right"><strong class="dq-num block text-2xl font-extrabold"><?= $weekTotal ?></strong><span class="dq-sub block" style="font-size:11px">tento týden</span></div>
<div class="text-right"><strong class="dq-num block text-2xl font-extrabold"><?= $best ?></strong><span class="dq-sub block" style="font-size:11px">nejvíc za den</span></div>
<div class="text-right"><strong class="dq-num block text-2xl font-extrabold"><?= $streak ?></strong><span class="dq-sub block" style="font-size:11px">série <?= e($days($streak)) ?></span></div>
</div>
<div class="dq-bars" role="img" aria-label="Tento týden <?= $weekTotal ?> her">
<?php foreach ($week as $i => $w): $h = $w['count'] === 0 ? 0 : max(14, 86 * min(1, $w['count'] / max($best, 3))); ?>
<span class="<?= $w['today'] ? 'is-today' : '' ?>"><span class="bar<?= $w['future'] ? ' future' : '' ?><?= $w['today'] ? ' today' : '' ?>"><?php if ($h > 0): ?><i style="height:<?= round($h) ?>px;animation-delay:<?= $i * 60 ?>ms" title="<?= $w['count'] ?>"></i><?php endif; ?></span><?= e($w['label']) ?></span>
<?php endforeach; ?>
</div>
<div>
<div class="dq-strip" aria-hidden="true"><?php foreach ($month as $m): ?><i class="<?= $m['count'] > 0 ? 'on' : '' ?><?= $m['future'] ? ' f' : '' ?><?= $m['today'] ? ' t' : '' ?>"></i><?php endforeach; ?></div>
<div class="mt-2 flex justify-between text-[11px] font-semibold" style="color:var(--dq-muted)"><span>1.</span><span class="<?= $playedToday ? 'dq-y' : '' ?>"><?= $playedToday ? 'Dnes odehráno' : 'Dnes ještě nic' ?></span><span><?= $monthLen ?>.</span></div>
</div>
</section>

<div class="dq-sec flex items-center justify-between"><h2 class="dq-label">Moje hry</h2><?php if ($recent !== []): ?><a class="link-accent text-xs" href="<?= e(url('/app/games')) ?>">Všechny <?= dartiqo_i('arrow') ?></a><?php endif; ?></div>
<?php if ($recent !== []): ?>
<div class="dq-games flex flex-col">
<?php foreach ($recent as $game): ?>
<?php $attrs = ''; require __DIR__ . '/../partials/game-row.php'; ?>
<?php endforeach; ?>
</div>
<?php else: ?>
<div class="dq-cell items-center py-10! text-center">
<span class="grid size-12 place-items-center rounded-2xl bg-white/[.04] text-zinc-500 [&_svg]:size-5"><?= dartiqo_i('clock') ?></span>
<strong class="text-sm">Zatím žádné hry</strong>
<p class="dq-sub max-w-sm">Dohraj zápas v aplikaci a objeví se tady.</p>
</div>
<?php endif; ?>

</div>
<div class="dq-col">

<h2 class="dq-label mx-[5px] max-[1099px]:mt-5">Další</h2>

<a class="dq-cell" href="<?= e(url('/app/career')) ?>">
<?= $cell('trophy', 'Kariéra') ?>
<span class="flex items-end justify-between gap-3">
<span><strong class="dq-x block" style="font-size:26px;line-height:1">Kariéra</strong><span class="dq-sub block">Až po Tour Card</span></span>
<span class="dq-y opacity-90 [&_svg]:size-14 [&_svg]:stroke-[1.2]"><?= dartiqo_i('trophy') ?></span>
</span>
</a>

<div class="dq-pair">
<button class="dq-cell" type="button" data-sheet="sheet-daily">
<?= $cell('flag', 'Výzva') ?>
<span class="flex items-center gap-3">
<span class="dq-ring"><svg viewBox="0 0 56 56"><circle cx="28" cy="28" r="24" fill="none" stroke="currentColor" stroke-opacity=".12" stroke-width="6"/><circle cx="28" cy="28" r="24" fill="none" stroke="#faff00" stroke-width="6" stroke-linecap="round" stroke-dasharray="<?= round(150.8 * $tasksDone / 3, 1) ?> 151"/></svg><b class="dq-num"><?= $tasksDone ?>/3</b></span>
<strong class="text-base leading-tight">Denní<br>výzva</strong>
</span>
</button>
<button class="dq-cell" type="button" data-sheet="sheet-streak">
<?= $cell('flame', 'Série') ?>
<span class="flex items-baseline gap-1.5"><strong class="dq-x dq-num <?= $streak > 0 ? 'dq-y' : '' ?>" style="font-size:40px;line-height:1"><?= $streak ?></strong><span class="dq-sub text-[15px]! font-semibold"><?= e($days($streak)) ?></span></span>
</button>
</div>

<div class="dq-pair">
<a class="dq-cell" href="<?= e(url('/app/friends')) ?>">
<?= $cell('users', 'Kamarádi') ?>
<span><strong class="dq-x dq-title block">Kamarádi</strong><span class="dq-sub block"><?= ($incomingFriends ?? 0) > 0 ? e($friendWord((int) $incomingFriends)) : 'Přidej a porovnej se' ?></span></span>
</a>
<a class="dq-cell" href="<?= e(url('/app/profile')) ?>">
<?= $cell('bolt', 'Profil') ?>
<span><strong class="dq-x dq-title block"><?= e($progress['rank']) ?></strong><span class="dq-sub block dq-num"><?= e(number_format((int) $progress['intoLevel'], 0, ',', ' ')) ?> / <?= e(number_format((int) $progress['needed'], 0, ',', ' ')) ?> XP</span></span>
</a>
</div>

<a class="dq-soon" href="<?= e(url('/tournaments')) ?>"><?= dartiqo_i('flag') ?>Turnaje<b>BRZY</b></a>

<h2 class="dq-label mx-[5px] mt-5">Posledních 30 dní</h2>
<div class="dq-pair">
<?php foreach ([
    ['target', 'Průměr', $k['average']['value'], $k['average']['delta'], dartiqo_line($k['average']['line'], '#faff00', ['ref' => $dash['monthAverage'] !== null ? round($dash['monthAverage'], 1) : null])],
    ['trophy', 'Výhry', $k['wins']['value'], $k['wins']['delta'], dartiqo_line($k['wins']['line'], '#34d399', ['ref' => 50, 'refLabel' => '50 %', 'unit' => ' %'])],
    ['check', 'Zavírání', $k['closing']['value'], $k['closing']['delta'], $k['closing']['bars'] === [] ? '' : dartiqo_bars($k['closing']['bars'], '#38bdf8', ['unit' => ' %'])],
    ['flame', '180', $k['max']['value'], $k['max']['delta'], $k['max']['bars'] === [] ? '' : dartiqo_bars($k['max']['bars'], '#f472b6', ['unit' => '×'])],
] as [$icon, $label, $value, $delta, $chart]): ?>
<a class="dq-cell gap-3!" href="<?= e(url('/app/statistics')) ?>">
<?= $cell($icon, $label) ?>
<span class="flex items-baseline justify-between gap-2"><strong class="dq-x dq-num" style="font-size:28px;line-height:1"><?= e($value) ?></strong><?php if ($delta !== '–'): $down = str_starts_with($delta, '-'); ?><span class="text-xs font-semibold <?= $down ? 'text-rose-300' : 'text-emerald-300' ?>"><?= e($delta) ?></span><?php endif; ?></span>
<span class="block h-10"><?= $chart ?></span>
</a>
<?php endforeach; ?>
</div>

<div class="dq-cell">
<?= $cell('chart', 'Forma') ?>
<div class="dq-form" aria-label="Forma výher a proher">
<?php for ($i = 0; $i < 5; $i++): $result = $form[$i] ?? null; ?>
<?php if ($result === null): ?><i style="border:1px dashed var(--dq-line)"></i>
<?php else: ?><i style="<?= $result === 'win' ? 'background:#34d399;color:#000' : 'background:rgb(255 255 255 / .05);color:var(--dq-muted)' ?>"><?= e(dartiqo_result($result)['mark']) ?></i><?php endif; ?>
<?php endfor; ?>
</div>
<?php $formWins = count(array_filter($form, static fn (string $r): bool => $r === 'win')); ?>
<p class="dq-sub -mt-2"><?= $form === [] ? 'Spočítá se z pěti posledních zápasů proti soupeři.' : e($formWins . ' z ' . count($form) . ' vyhráno · ' . (int) round($formWins / count($form) * 100) . ' %') ?></p>
</div>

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
