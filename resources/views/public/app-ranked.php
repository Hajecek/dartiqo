<?php
require_once __DIR__ . '/../partials/ui.php';

use App\Services\RankedLeagues;

/** @var array<string, mixed>|null $ranked */
/** @var int $boardTier */
/** @var list<array<string, mixed>> $board */
$romanOf = static fn (?int $division): string => [1 => 'I', 2 => 'II', 3 => 'III'][$division ?? 0] ?? '';
$history = $ranked['history'] ?? [];
$leagues = $ranked['leagues'] ?? [];
$myTier = (int) ($ranked['standing']['tier'] ?? 0);
$rules = $ranked['rules'] ?? [];
$match = $rules['match'] ?? [];
?>
<main class="@container/dash mx-auto w-full max-w-5xl" data-narrow>
<header class="mb-8 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
<div>
<p class="eyebrow">Soutěž</p>
<h1 class="mt-2">Ranked</h1>
</div>
<?php if ($ranked !== null): ?>
<span class="pill"><?= dartiqo_i('flag') ?><?= e($ranked['season']['name'] ?? '') ?></span>
<?php endif; ?>
</header>

<?php if ($ranked === null || empty($ranked['standing'])): ?>
<section class="panel">
<h2>Ranked teď není k dispozici</h2>
<p class="mt-2 text-sm text-zinc-400">Zkus to prosím za chvíli. Ranked zápasy se hrají v aplikaci Dartiqo.</p>
</section>
<?php else: ?>

<?php require __DIR__ . '/../partials/ranked-card.php'; ?>

<?php
$palette = ranked_palette();
$boardKey = RankedLeagues::key($boardTier);
[$bLight, $bMid] = $palette[$boardKey] ?? $palette['bronze'];
?>
<div class="mt-4 grid items-start gap-4 @3xl/dash:grid-cols-[minmax(0,.8fr)_minmax(0,1.2fr)]">
<div class="flex flex-col gap-4">
<section class="panel" aria-labelledby="leagues-title">
<h2 id="leagues-title">Ligy</h2>
<p class="mt-1 text-xs text-zinc-500">Klikni na ligu a uvidíš její žebříček.</p>
<div class="mt-4 flex flex-col gap-1">
<?php foreach (array_reverse($leagues) as $league):
    [$lLight, $lMid, $lDark] = $palette[$league['key']] ?? $palette['bronze'];
    $mine = (int) $league['tier'] === $myTier;
    $shown = (int) $league['tier'] === $boardTier;
?>
<a class="flex items-center gap-3 rounded-xl px-3 py-2 hover:bg-white/5" href="<?= e(url('/app/ranked?liga=' . $league['key'])) ?>"<?= $shown ? ' style="background: ' . e($lMid) . '1f"' : '' ?>>
<span class="size-7 shrink-0 rounded-lg" style="background: linear-gradient(135deg, <?= e($lLight) ?>, <?= e($lMid) ?> 55%, <?= e($lDark) ?>)"></span>
<span class="min-w-0 flex-1">
<strong class="block text-sm font-semibold" style="color: <?= e($lLight) ?>"><?= e($league['name']) ?><?= $mine ? ' <span class="text-zinc-500">· tvoje</span>' : '' ?></strong>
<small class="block text-[11px] text-zinc-500"><?= $league['divisions'] > 0 ? 'Úrovně III · II · I' : 'Bez stropu' ?></small>
</span>
<span class="num text-xs text-zinc-400"><?= (int) $league['players'] ?> <?= (int) $league['players'] === 1 ? 'hráč' : ((int) $league['players'] >= 2 && (int) $league['players'] <= 4 ? 'hráči' : 'hráčů') ?></span>
</a>
<?php endforeach; ?>
</div>
</section>

<section class="panel" aria-labelledby="rules-title">
<h2 id="rules-title">Jak to funguje</h2>
<ul class="mt-4 flex flex-col gap-3 text-sm text-zinc-400">
<li><strong class="text-zinc-100">Zápas:</strong> <?= (int) ($match['startingScore'] ?? 501) ?>, <?= ($match['outRule'] ?? 'double') === 'double' ? 'double out' : 'straight out' ?>, na <?= (int) ($match['legsToWin'] ?? 3) ?> vítězné legy. Stejná pravidla pro všechny.</li>
<li><strong class="text-zinc-100">Výhra:</strong> +25 bodů proti stejné lize, proti silnější víc, proti slabší míň. Od třetí výhry v řadě +5 navíc.</li>
<li><strong class="text-zinc-100">Prohra:</strong> body ubydou, se silnějším soupeřem míň. V Bronzu jen polovina.</li>
<li><strong class="text-zinc-100">Postup:</strong> při <?= (int) ($rules['promoteAt'] ?? 100) ?> bodech o úroveň výš, z úrovně I do další ligy. Po postupu do nové ligy máš <?= (int) ($rules['shieldMatches'] ?? 3) ?> zápasy ochranu proti sestupu.</li>
<li><strong class="text-zinc-100">Sestup:</strong> pod nulou o úroveň níž, začínáš na <?= (int) ($rules['relegatedPoints'] ?? 70) ?> bodech.</li>
<li><strong class="text-zinc-100">Odchod soupeře:</strong> výhra se počítá až po prvním dohraném legu. Kdo odejde, body ztratí vždycky.</li>
</ul>
</section>
</div>
<div class="flex flex-col gap-4">

<section class="panel" aria-labelledby="board-title">
<div class="flex items-center justify-between gap-3">
<div>
<p class="eyebrow"><?= $boardTier === $myTier ? 'Moje liga' : 'Liga' ?></p>
<h2 class="mt-1" id="board-title" style="color: <?= e($bLight) ?>">Žebříček · <?= e(RankedLeagues::name($boardTier)) ?></h2>
</div>
<?php if ($boardTier !== $myTier): ?><a class="text-xs text-zinc-400 hover:text-zinc-100" href="<?= e(url('/app/ranked')) ?>">Moje liga →</a><?php endif; ?>
</div>
<?php if ($board === []): ?>
<p class="mt-4 text-sm text-zinc-500">V téhle lize zatím nikdo nehrál. První ranked zápas tě sem posadí.</p>
<?php else: ?>
<div class="mt-4 flex flex-col gap-1">
<?php foreach ($board as $player):
    $you = !empty($player['you']);
?>
<div class="flex items-center gap-3 rounded-xl px-3 py-2<?= $you ? '' : ' hover:bg-white/5' ?>"<?= $you ? ' style="background: ' . e($bMid) . '26; box-shadow: inset 0 0 0 1px ' . e($bMid) . '66"' : '' ?>>
<span class="num w-6 text-right text-sm text-zinc-500"><?= (int) $player['position'] ?>.</span>
<span class="min-w-0 flex-1">
<strong class="block truncate text-sm font-semibold"><?= e($player['name']) ?><?= $you ? ' <span class="text-zinc-500">(ty)</span>' : '' ?></strong>
<small class="block text-[11px] text-zinc-500">@<?= e($player['username']) ?> · <?= (int) $player['wins'] ?> V · <?= (int) $player['losses'] ?> P</small>
</span>
<?php if ($player['division'] !== null): ?><span class="text-xs font-semibold" style="color: <?= e($bLight) ?>"><?= e($romanOf((int) $player['division'])) ?></span><?php endif; ?>
<span class="num w-12 text-right text-sm"><?= (int) $player['points'] ?> <span class="text-zinc-500">b.</span></span>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</section>

<section class="panel" aria-labelledby="history-title">
<h2 id="history-title">Historie zápasů</h2>
<?php if ($history === []): ?>
<p class="mt-4 text-sm text-zinc-500">Zatím žádný ranked zápas. Hledání soupeře spustíš v aplikaci.</p>
<?php else: ?>
<div class="mt-4 flex flex-col gap-1">
<?php foreach ($history as $entry):
    $void = ($entry['event'] ?? null) === 'void';
    $counted = $entry['won'] && !$void;
    $after = RankedLeagues::title((int) $entry['tierAfter'], (int) ($entry['divisionAfter'] ?? 1));
    $line = match ($entry['event'] ?? null) {
        'promoted' => 'Postup na ' . $after,
        'relegated' => 'Sestup na ' . $after,
        'shielded' => 'Ochrana zabránila sestupu',
        'void' => 'Soupeř odešel hned na začátku · nezapočítáno',
        default => $after . ' · ' . (int) $entry['pointsAfter'] . ' bodů',
    };
    $lineColor = match ($entry['event'] ?? null) {
        'promoted' => '#faff00',
        'relegated' => '#fb7185',
        'shielded' => '#34d399',
        default => '#71717a',
    };
    $delta = (int) $entry['delta'];
    $time = strtotime((string) $entry['playedAt']);
?>
<div class="flex items-center gap-3 rounded-xl px-3 py-2 hover:bg-white/5">
<span class="grid size-7 shrink-0 place-items-center rounded-lg text-xs font-bold" style="<?= $counted ? 'background: #34d399; color: #000' : 'background: rgb(255 255 255 / .1); color: ' . ($void ? '#a1a1aa' : '#fff') ?>"><?= $void ? '–' : ($entry['won'] ? 'V' : 'P') ?></span>
<span class="min-w-0 flex-1">
<strong class="block truncate text-sm font-semibold"><?= e($entry['opponent'] !== null ? 'vs ' . $entry['opponent'] : 'Ranked zápas') ?></strong>
<small class="block text-[11px]" style="color: <?= $lineColor ?>"><?= e($line) ?></small>
</span>
<small class="hidden text-[11px] text-zinc-500 sm:block"><?= $time ? e(date('j. n. Y', $time)) : '' ?></small>
<span class="num w-12 text-right text-sm font-semibold" style="color: <?= $delta > 0 ? '#34d399' : ($delta < 0 ? '#fb7185' : '#71717a') ?>"><?= $delta > 0 ? '+' . $delta : ($delta === 0 ? '±0' : (string) $delta) ?></span>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</section>
</div>

</div>
<?php endif; ?>
</main>
