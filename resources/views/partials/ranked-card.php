<?php
/**
 * Karta rankedu: štít ligy, body do postupu, bilance a poslední zápasy.
 * Čeká $ranked z RankedRepository::overview(). $rankedLink přidá odkaz na detail.
 */
if (!function_exists('ranked_palette')) {
    /** Barvy lig stejné jako v aplikaci: světlá, střední, tmavá. */
    function ranked_palette(): array
    {
        return [
            'bronze' => ['#F3B985', '#B5683A', '#4E2711'],
            'silver' => ['#FFFFFF', '#A9B4C0', '#3D4550'],
            'gold' => ['#FFF0A0', '#F2B10C', '#6B4300'],
            'platinum' => ['#D8FFF7', '#3FC9B9', '#0E4B47'],
            'diamond' => ['#E2F1FF', '#4E9BFF', '#15277A'],
            'master' => ['#F8D6FF', '#A54BFF', '#33106B'],
            'legend' => ['#FFF6B0', '#FF7A1A', '#7A0A12'],
        ];
    }
}
$rs = $ranked['standing'];
$palette = ranked_palette();
[$light, $mid, $dark] = $palette[$rs['league']] ?? $palette['bronze'];
$promoteAt = $rs['promoteAt'];
$progress = $promoteAt ? max(0, min(100, (int) round($rs['points'] / max(1, $promoteAt) * 100))) : 100;
$roman = [1 => 'I', 2 => 'II', 3 => 'III'][$rs['division'] ?? 0] ?? '';
$streak = (int) $rs['streak'];
$rankedStats = [
    ['Bilance', $rs['played'] > 0 ? $rs['wins'] . ' V · ' . $rs['losses'] . ' P' : '–', $rs['played'] . ' ' . ($rs['played'] === 1 ? 'zápas' : ($rs['played'] >= 2 && $rs['played'] <= 4 ? 'zápasy' : 'zápasů'))],
    ['Série', $streak === 0 ? '–' : ($streak > 0 ? $streak . '× výhra' : abs($streak) . '× prohra'), 'v řadě'],
    ['Pořadí', $rs['position'] !== null ? $rs['position'] . '.' : '–', $rs['leaguePosition'] !== null ? $rs['leaguePosition'] . '. v lize ' . $rs['leagueName'] : 'po prvním zápase'],
];
$peakName = \App\Services\RankedLeagues::title((int) $rs['peakTier'], (int) ($rs['peakDivision'] ?? 1));
?>
<section class="panel overflow-hidden" aria-labelledby="ranked-title" style="background-image: radial-gradient(70% 140% at 0% 0%, <?= e($mid) ?>33, transparent 60%)">
<div class="flex flex-col gap-5 sm:flex-row sm:items-center">
<svg class="shrink-0" width="72" height="84" viewBox="0 0 100 116" aria-hidden="true">
<defs><linearGradient id="ranked-shield" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="<?= e($light) ?>"/><stop offset=".55" stop-color="<?= e($mid) ?>"/><stop offset="1" stop-color="<?= e($dark) ?>"/></linearGradient></defs>
<path d="M50 4 88 14v38c0 26-17 46-38 58C29 98 12 78 12 52V14Z" fill="url(#ranked-shield)"/>
<path d="M50 13 80 21v31c0 21-13 37-30 48-17-11-30-27-30-48V21Z" fill="<?= e($dark) ?>" opacity=".45"/>
<circle cx="50" cy="50" r="17" fill="none" stroke="<?= e($light) ?>" stroke-width="5"/><circle cx="50" cy="50" r="6" fill="<?= e($light) ?>"/>
<?php if ($roman !== ''): ?><text x="50" y="94" text-anchor="middle" font-size="17" font-weight="800" fill="<?= e($light) ?>"><?= e($roman) ?></text><?php endif; ?>
</svg>
<div class="min-w-0 flex-1">
<div class="flex items-center justify-between gap-3"><p class="eyebrow">Ranked · <?= e($ranked['season']['name'] ?? '') ?></p><?php if (!empty($rankedLink)): ?><a class="text-xs text-zinc-400 hover:text-zinc-100" href="<?= e(url('/app/ranked')) ?>">Detail rankedu →</a><?php endif; ?></div>
<h2 class="mt-1" id="ranked-title" style="color: <?= e($light) ?>"><?= e($rs['title']) ?></h2>
<div class="mt-3 flex items-center gap-3">
<span class="relative block h-2 flex-1 overflow-hidden rounded-full bg-white/[.08]"><span class="absolute inset-y-0 left-0 rounded-full" style="width: <?= $progress ?>%; background: linear-gradient(90deg, <?= e($light) ?>, <?= e($mid) ?>)"></span></span>
<span class="num text-sm" style="color: <?= e($light) ?>"><?= (int) $rs['points'] ?><?php if ($promoteAt): ?> <span class="text-zinc-500">/ <?= (int) $promoteAt ?></span><?php endif; ?></span>
</div>
<small class="mt-2 block text-[11px] text-zinc-500"><?= $promoteAt ? 'Do postupu chybí ' . max(0, $promoteAt - (int) $rs['points']) . ' bodů' : 'Legenda nemá strop, body rozhodují o pořadí' ?><?= $rs['played'] > 0 ? ' · nejvýš ' . e($peakName) : '' ?></small>
</div>
</div>
<div class="mt-5 grid grid-cols-2 gap-2 @2xl/dash:grid-cols-4">
<?php foreach ($rankedStats as [$label, $value, $note]): ?>
<div class="tile p-3"><span class="eyebrow tracking-[.12em]"><?= e($label) ?></span><strong class="num mt-1.5 block text-lg leading-none"><?= e($value) ?></strong><small class="mt-1 block text-[11px] text-zinc-500"><?= e($note) ?></small></div>
<?php endforeach; ?>
<div class="tile p-3"><span class="eyebrow tracking-[.12em]">Poslední</span>
<span class="mt-2 flex gap-1">
<?php $recent = array_slice($ranked['history'] ?? [], 0, 5); if ($recent === []): ?><strong class="num text-lg leading-none">–</strong><?php endif; ?>
<?php foreach ($recent as $entry):
    $void = ($entry['event'] ?? null) === 'void';
    $tone = $void ? 'background: rgb(255 255 255 / .1); color: #a1a1aa' : ($entry['won'] ? 'background: #34d399; color: #000' : 'background: rgb(255 255 255 / .1); color: #fff');
    $tip = ($entry['opponent'] ? 'vs ' . $entry['opponent'] . ' · ' : '') . ($void ? 'nezapočítáno' : (($entry['delta'] > 0 ? '+' : '') . $entry['delta'] . ' b.'));
?>
<span class="grid size-7 place-items-center rounded-lg text-xs font-bold" style="<?= $tone ?>" title="<?= e($tip) ?>"><?= $void ? '–' : ($entry['won'] ? 'V' : 'P') ?></span>
<?php endforeach; ?>
</span>
<small class="mt-1 block text-[11px] text-zinc-500">zápasy</small></div>
</div>
</section>
