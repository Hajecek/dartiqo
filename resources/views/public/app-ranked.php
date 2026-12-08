<?php
require_once __DIR__ . '/../partials/ui.php';
require __DIR__ . '/../partials/ranked-ui.php';

use App\Services\RankedLeagues;

/** @var array<string, mixed>|null $ranked */
/** @var int $boardTier */
/** @var list<array<string, mixed>> $board */
$standing = $ranked['standing'] ?? null;
$history = $ranked['history'] ?? [];
$leagues = $ranked['leagues'] ?? [];
$rules = $ranked['rules'] ?? [];
$match = $rules['match'] ?? [];
?>
<main class="@container/dash mx-auto w-full max-w-5xl">
<?php if ($standing === null): ?>
<header class="mb-8">
<p class="rk-eyebrow" style="color:#faff00">Online ligy</p>
<h1 class="mt-2">Ranked</h1>
</header>
<section class="rk-panel" style="padding:24px">
<h2 class="rk-expanded" style="font-size:22px">Ranked teď není k dispozici</h2>
<p class="mt-2 text-sm rk-muted">Zkus to prosím za chvíli. Ranked zápasy se hrají v aplikaci Dartiqo.</p>
</section>
<?php else:
    $key = (string) $standing['league'];
    [$light, $mid, $dark] = ranked_colors($key);
    $myTier = (int) $standing['tier'];
    $points = (int) $standing['points'];
    $promoteAt = $standing['promoteAt'];
    $progress = $promoteAt ? max(0, min(100, $points / max(1, $promoteAt) * 100)) : 100;
    $played = (int) $standing['played'];
    $streak = (int) $standing['streak'];
    $division = $standing['division'] !== null ? (int) $standing['division'] : null;

    // Další stupeň: úroveň v lize, nebo z úrovně I do další ligy na III.
    $next = null;
    if ($myTier < RankedLeagues::top()) {
        if ($division !== null && $division > 1) {
            $next = [$myTier, $division - 1];
        } else {
            $up = $myTier + 1;
            $next = [$up, RankedLeagues::hasDivisions($up) ? RankedLeagues::DIVISIONS : null];
        }
    }

    // Pozice jako v aplikaci: v lize, celkově a nejvyšší dosažený stupeň.
    $position = [];
    if ($played === 0) {
        $positionLine = 'Odehraj první zápas a objevíš se v žebříčku';
    } else {
        if ($standing['leaguePosition'] !== null) {
            $position[] = $standing['leaguePosition'] . '. v lize';
        }
        if ($standing['position'] !== null) {
            $position[] = $standing['position'] . '. celkově';
        }
        $peakStep = RankedLeagues::step((int) $standing['peakTier'], (int) ($standing['peakDivision'] ?? 1));
        if ($peakStep > RankedLeagues::step($myTier, $division ?? 1)) {
            $position[] = 'max ' . RankedLeagues::title((int) $standing['peakTier'], (int) ($standing['peakDivision'] ?? 1));
        }
        $positionLine = implode(' · ', $position);
    }
    $winRate = $played > 0 ? (int) round($standing['wins'] / $played * 100) : null;
    $streakText = $streak === 0 ? '–' : abs($streak) . ' ' . ($streak > 0
        ? ranked_word(abs($streak), 'výhra', 'výhry', 'výher')
        : ranked_word(abs($streak), 'prohra', 'prohry', 'proher'));
?>
<header class="mb-6 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
<div>
<p class="rk-eyebrow" style="color:#faff00">Online ligy</p>
<h1 class="mt-2">Ranked</h1>
<p class="mt-2 text-sm rk-muted">Vyhrávej, sbírej body a postupuj ligami až do Legendy.</p>
</div>
<div class="flex items-center gap-3 rounded-full" style="padding:6px 16px 6px 6px;background:#161616;border:1px solid rgb(255 255 255/.08)">
<?= ranked_badge($key, $division, 40) ?>
<span>
<span class="rk-eyebrow block" style="color:#faff00;font-size:10px"><?= e($ranked['season']['name'] ?? 'Ranked') ?></span>
<span class="rk-num block text-sm font-bold"><span style="color:#34d399"><?= (int) $standing['wins'] ?> V</span> <span class="rk-muted">·</span> <span style="color:#fb6b6b"><?= (int) $standing['losses'] ?> P</span><?php if ($streak !== 0): ?> <span class="rk-muted">·</span> <span style="color:<?= $streak > 0 ? '#faff00' : 'rgb(255 255 255/.6)' ?>"><?= $streak > 0 ? '🔥' : '↓' ?><?= abs($streak) ?></span><?php endif; ?></span>
</span>
</div>
</header>

<section class="rk-panel" style="background-image:radial-gradient(60% 70% at 50% 0%, <?= e($mid) ?>40, transparent 70%)">
<a class="flex flex-col items-center px-5 pt-6 text-center" href="<?= e(url('/app/ranked?liga=' . $key)) ?>" style="color:inherit">
<?= ranked_badge($key, $division, 190) ?>
<h2 class="rk-expanded mt-3" style="font-size:clamp(30px,5vw,40px);line-height:1.05;background:linear-gradient(90deg, <?= e($light) ?>, <?= e($mid) ?>);-webkit-background-clip:text;background-clip:text;color:transparent"><?= e($standing['title']) ?></h2>
<p class="mt-1.5 text-sm rk-muted"><?= e($positionLine) ?></p>
</a>
<div class="px-5 pt-6 pb-5 sm:px-7">
<div class="flex items-baseline gap-2">
<strong class="rk-expanded rk-num" style="font-size:30px"><?= $points ?></strong>
<span class="text-sm font-semibold rk-muted"><?= $promoteAt ? '/ ' . (int) $promoteAt . ' bodů' : 'bodů' ?></span>
<?php if ($next !== null): [$nTier, $nDivision] = $next; ?>
<span class="ml-auto flex items-center gap-1.5 text-xs font-semibold rk-muted">Další: <?= e(RankedLeagues::title($nTier, $nDivision ?? 1)) ?><?= ranked_badge(RankedLeagues::key($nTier), null, 32) ?></span>
<?php endif; ?>
</div>
<div class="rk-bar mt-3"><span style="width:<?= round($progress, 1) ?>%;background:linear-gradient(90deg, <?= e($light) ?>, <?= e($mid) ?>);box-shadow:0 0 12px <?= e($mid) ?>80;<?= $points === 0 && $promoteAt ? 'opacity:.25' : '' ?>"></span></div>
<?php if ((int) $standing['shield'] > 0): ?>
<p class="mt-3 text-sm font-semibold" style="color:#34d399">🛡 Ochrana po postupu: ještě <?= (int) $standing['shield'] ?> <?= ranked_word((int) $standing['shield'], 'zápas', 'zápasy', 'zápasů') ?> bez sestupu</p>
<?php elseif (!($myTier === 0 && $division === RankedLeagues::DIVISIONS) && $points < 20 && $played > 0): ?>
<p class="mt-3 text-sm font-semibold" style="color:#fb923c">⚠ Pozor, další prohra může znamenat sestup.</p>
<?php elseif ($promoteAt): ?>
<p class="mt-3 text-sm rk-muted">Do postupu chybí <?= max(0, (int) $promoteAt - $points) ?> <?= ranked_word(max(0, (int) $promoteAt - $points), 'bod', 'body', 'bodů') ?>.</p>
<?php endif; ?>
</div>
<div class="rk-stats">
<div class="rk-stat"><strong class="rk-expanded rk-num"><?= $played ?></strong><small><?= ranked_word($played, 'zápas', 'zápasy', 'zápasů') ?></small></div>
<div class="rk-stat"><strong class="rk-expanded rk-num"><?= $winRate === null ? '–' : $winRate . ' %' ?></strong><small>úspěšnost</small></div>
<div class="rk-stat"><strong class="rk-expanded rk-num"><span style="color:#34d399"><?= (int) $standing['wins'] ?></span><span class="rk-muted"> / </span><span style="color:#fb6b6b"><?= (int) $standing['losses'] ?></span></strong><small>výhry / prohry</small></div>
<div class="rk-stat"><strong class="rk-expanded rk-num" style="<?= $streak > 0 ? 'color:#faff00' : '' ?>"><?= e($streakText) ?></strong><small>série</small></div>
</div>
</section>

<div class="rk-grid">
<div class="flex flex-col gap-8">
<section aria-labelledby="history-title">
<div class="rk-section"><h2 id="history-title">Poslední zápasy</h2></div>
<div class="rk-panel">
<?php if ($history === []): ?>
<p class="p-6 text-center text-sm rk-muted">Zatím žádný ranked zápas. Soupeře najdeš v aplikaci tlačítkem Hledat soupeře.</p>
<?php endif; ?>
<?php foreach ($history as $entry):
    $void = ($entry['event'] ?? null) === 'void';
    $counted = $entry['won'] && !$void;
    $after = RankedLeagues::title((int) $entry['tierAfter'], (int) ($entry['divisionAfter'] ?? 1));
    [$line, $lineColor] = match ($entry['event'] ?? null) {
        'promoted' => ['Postup na ' . $after, '#faff00'],
        'relegated' => ['Sestup na ' . $after, '#fb6b6b'],
        'shielded' => ['Ochrana zabránila sestupu', '#34d399'],
        'void' => ['Soupeř odešel hned na začátku · nezapočítáno', 'rgb(255 255 255/.45)'],
        default => [$after . ' · ' . (int) $entry['pointsAfter'] . ' bodů', 'rgb(255 255 255/.45)'],
    };
    $delta = (int) $entry['delta'];
    $time = strtotime((string) $entry['playedAt']);
?>
<div class="rk-row">
<span class="rk-chip" style="<?= $counted ? 'background:#34d399;color:#000' : 'background:rgb(255 255 255/.12);color:' . ($void ? 'rgb(255 255 255/.55)' : '#fff') ?>"><?= $void ? '–' : ($entry['won'] ? 'V' : 'P') ?></span>
<span class="min-w-0 flex-1">
<strong class="block truncate rk-t15 font-semibold"><?= e($entry['opponent'] !== null ? 'vs ' . $entry['opponent'] : 'Ranked zápas') ?></strong>
<small class="block truncate text-xs" style="color:<?= $lineColor ?>"><?= e($line) ?><?= $time ? ' · ' . e(date('j. n.', $time)) : '' ?></small>
</span>
<span class="rk-expanded rk-num" style="font-size:17px;color:<?= $delta > 0 ? '#34d399' : ($delta < 0 ? '#fb6b6b' : 'rgb(255 255 255/.45)') ?>"><?= $delta > 0 ? '+' . $delta : ($delta === 0 ? '±0' : (string) $delta) ?></span>
</div>
<?php endforeach; ?>
</div>
</section>

<?php [$bLight, $bMid] = ranked_colors(RankedLeagues::key($boardTier)); ?>
<section aria-labelledby="board-title">
<div class="rk-section"><h2 id="board-title">Žebříček · <?= e(RankedLeagues::name($boardTier)) ?></h2><?php if ($boardTier !== $myTier): ?><a href="<?= e(url('/app/ranked')) ?>">Moje liga ›</a><?php endif; ?></div>
<div class="rk-panel">
<?php if ($board === []): ?>
<p class="p-6 text-center text-sm rk-muted">V téhle lize zatím nikdo nehraje. Odehraj zápas a budeš první.</p>
<?php endif; ?>
<?php foreach ($board as $player):
    $you = !empty($player['you']);
    $parts = preg_split('/\s+/', trim((string) $player['name'])) ?: [];
    $initials = mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1) . mb_substr($parts[1] ?? '', 0, 1));
?>
<div class="rk-row" style="<?= $you ? 'background:' . e($bMid) . '24' : '' ?>">
<span class="rk-expanded rk-num rk-w7 text-center rk-t15" style="color:<?= (int) $player['position'] <= 3 ? e($bLight) : 'rgb(255 255 255/.5)' ?>"><?= (int) $player['position'] ?></span>
<span class="rk-avatar" style="background:<?= e($bMid) ?>59;color:#fff"><?php if (!empty($player['photo'])): ?><img src="<?= e(url(ltrim((string) $player['photo'], '/'))) ?>" alt=""><?php else: ?><?= e($initials) ?><?php endif; ?></span>
<span class="min-w-0 flex-1">
<strong class="flex items-center gap-2 rk-t15 font-semibold"><span class="truncate"><?= e($player['name']) ?></span><?php if ($you): ?><span class="rk-pill">TY</span><?php endif; ?></strong>
<small class="block truncate text-xs rk-muted"><?= $player['division'] !== null ? e(RankedLeagues::name($boardTier) . ' ' . ranked_roman((int) $player['division'])) . ' · ' : '' ?><?= (int) $player['wins'] ?>V · <?= (int) $player['losses'] ?>P</small>
</span>
<span class="rk-expanded rk-num" style="font-size:17px"><?= (int) $player['points'] ?></span><small class="text-xs rk-muted">b.</small>
</div>
<?php endforeach; ?>
</div>
</section>
</div>

<div class="flex flex-col gap-8">
<section aria-labelledby="leagues-title">
<div class="rk-section"><h2 id="leagues-title">Ligy</h2></div>
<div class="rk-panel">
<?php foreach (array_reverse($leagues) as $league):
    $lKey = (string) $league['key'];
    [$lLight, $lMid] = ranked_colors($lKey);
    $lTier = (int) $league['tier'];
    $mine = $lTier === $myTier;
    $reached = $lTier <= (int) $standing['peakTier'];
    $shown = $lTier === $boardTier;
    $sub = $mine && $lTier < RankedLeagues::top()
        ? 'Teď ' . $standing['title'] . ' · ' . $points . ' bodů'
        : ($league['divisions'] > 0 ? ranked_tagline($lKey) . ' · III, II, I' : ranked_tagline($lKey));
?>
<a class="rk-row" href="<?= e(url('/app/ranked?liga=' . $lKey)) ?>" style="padding-top:8px;padding-bottom:8px;<?= $mine ? 'background:' . e($lMid) . '1f;' : ($shown ? 'background:rgb(255 255 255/.04);' : '') ?>">
<?= ranked_badge($lKey, $mine ? $division : null, 56, !$reached && !$mine) ?>
<span class="min-w-0 flex-1">
<strong class="flex items-center gap-2 rk-t17 font-bold" style="color:<?= $reached || $mine ? '#fff' : 'rgb(255 255 255/.55)' ?>"><?= e($league['name']) ?><?php if ($mine): ?><span class="rk-pill">TY</span><?php endif; ?></strong>
<small class="block truncate rk-t13" style="color:<?= $mine ? e($lLight) : 'rgb(255 255 255/.45)' ?>"><?= e($sub) ?></small>
</span>
<span class="text-right"><strong class="rk-num block text-base font-extrabold" style="color:rgb(255 255 255/.8)"><?= (int) $league['players'] ?></strong><small class="block text-[11px] rk-muted"><?= ranked_word((int) $league['players'], 'hráč', 'hráči', 'hráčů') ?></small></span>
<span class="rk-muted" aria-hidden="true">›</span>
</a>
<?php endforeach; ?>
</div>
</section>

<section aria-labelledby="rules-title">
<div class="rk-section"><h2 id="rules-title">Jak to funguje</h2></div>
<ul class="rk-panel rk-rules text-sm rk-muted">
<li><span>🎯</span><span><b>Zápas</b> <?= (int) ($match['startingScore'] ?? 501) ?>, <?= ($match['outRule'] ?? 'double') === 'double' ? 'double out' : 'straight out' ?>, na <?= (int) ($match['legsToWin'] ?? 3) ?> vítězné legy. Stejná pravidla pro všechny.</span></li>
<li><span>⬆️</span><span><b>Výhra</b> +25 bodů proti stejné lize, proti silnější víc, proti slabší míň. Od třetí výhry v řadě +5 navíc.</span></li>
<li><span>⬇️</span><span><b>Prohra</b> ubere body, se silnějším soupeřem míň. V Bronzu jen polovinu.</span></li>
<li><span>🏆</span><span><b>Postup</b> o úroveň výš na hranici úrovně: Bronz III <?= (int) ($rules['promoteAt'] ?? 100) ?> bodů, Bronz II <?= (int) \App\Services\RankedLeagues::promoteAt(0, 2) ?> a odstup roste s každou úrovní až na Mistr I <?= (int) \App\Services\RankedLeagues::promoteAt(5, 1) ?>. Z úrovně I do další ligy. Po postupu do nové ligy máš <?= (int) ($rules['shieldMatches'] ?? 3) ?> zápasy ochranu.</span></li>
<li><span>🛡</span><span><b>Sestup</b> pod nulou o úroveň níž, začínáš na <?= (int) ($rules['relegatedShare'] ?? 70) ?> % hranice nové úrovně.</span></li>
<li><span>🚪</span><span><b>Odchod soupeře</b> se počítá jako výhra až po prvním dohraném legu. Kdo odejde, body ztratí vždycky.</span></li>
</ul>
</section>
</div>
</div>
<?php endif; ?>
</main>
