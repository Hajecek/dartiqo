<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var array<string, mixed> $state */
/** @var array<string, mixed> $info */
$base = '/app/career/' . $state['career']['id'];
$pl = $info['player'];
$a = $info['attributes'];
$pageTitle = $pl['name'] . ($pl['nickname'] ? ' „' . $pl['nickname'] . '“' : '');
$pageLead = trim($pl['country'] . ($pl['age'] !== null ? ', ' . $pl['age'] . ' let' : '') . ($pl['tour_card'] ? ', držitel Tour Card' . ($pl['tour_card_route'] ? ' (' . $pl['tour_card_route'] . ')' : '') : '') . ($pl['origin'] === 'generated' ? ', fiktivní hráč vygenerovaný hrou' : '') . ($pl['status'] === 'retired' ? ', ukončil kariéru' : ''));
$money = static fn (float $v): string => '£' . number_format($v, 0, ',', ' ');
$systemNames = ['pdc_order_of_merit' => 'PDC Order of Merit', 'protour_order_of_merit' => 'ProTour OoM', 'european_tour_order_of_merit' => 'European Tour OoM', 'players_championship_order_of_merit' => 'Players Championship OoM', 'challenge_tour_order_of_merit' => 'Challenge Tour OoM', 'development_tour_order_of_merit' => 'Development Tour OoM', 'qschool_order_of_merit' => 'Q-School OoM', 'regional_order_of_merit' => 'Regionální žebříček', 'womens_series_order_of_merit' => "Women's Series OoM"];
$sourceLabel = match ($a['source']) {
    'pdc_stats' => 'skutečné statistiky PDC',
    'pdc_ranking_estimate' => 'odhad z pozice v PDC Order of Merit',
    'pdc_tour_card_estimate' => 'odhad podle úrovně držitelů Tour Card',
    'generated' => 'fiktivní hráč',
    'dartiqo_stats' => 'tvoje zápasy v Dartiqo',
    default => $a['source'],
};
$bars = [['Scoring', $a['scoring']], ['Zavírání', $a['finishing']], ['Konzistence', $a['consistency']], ['Tlak', $a['pressure']], ['Psychika', $a['mental']], ['Rozhodující leg', $a['deciding_leg']]];
$h2h = $info['head_to_head'];
?>
<main class="mx-auto w-full max-w-5xl">
<?php require __DIR__ . '/_section_header.php'; ?>
<div class="grid gap-4 lg:grid-cols-12">
<section class="panel lg:col-span-7">
<div class="mb-5 flex items-center gap-4">
<?= career_player_photo($pl, $accountPhoto ?? null, 'size-24 text-2xl') ?>
<div class="min-w-0 text-xs text-zinc-500">
<?php if (!empty($info['photo'])): $ph = $info['photo']; ?>
Foto: <?= e((string) ($ph['author'] ?? 'neznámý autor')) ?>, <?php if ($ph['license_url']): ?><a class="underline hover:text-zinc-300" href="<?= e($ph['license_url']) ?>" target="_blank" rel="noopener"><?= e((string) $ph['license']) ?></a><?php else: ?><?= e((string) $ph['license']) ?><?php endif; ?>, <a class="underline hover:text-zinc-300" href="<?= e((string) $ph['page_url']) ?>" target="_blank" rel="noopener">Wikimedia Commons</a>.
<?php elseif ($pl['is_user']): ?>Tvoje profilová fotka z Dartiqo.
<?php elseif ($pl['origin'] === 'generated'): ?>Fiktivní hráč, fotku nemá.
<?php else: ?>Volně licencovaná fotka tohoto hráče není k dispozici.
<?php endif; ?>
</div>
</div>
<div class="flex items-baseline justify-between gap-3"><h2 class="text-lg">Hráčský profil</h2><span class="text-xs text-zinc-500"><?= e($sourceLabel) ?></span></div>
<dl class="mt-4 grid grid-cols-3 gap-3 [&_dd]:num [&_dd]:mt-0.5 [&_dd]:text-2xl [&_dt]:text-xs [&_dt]:text-zinc-500">
<div><dt>Průměr</dt><dd><?= number_format($a['three_dart_average'], 1, ',', '') ?></dd></div>
<div><dt>Prvních 9</dt><dd><?= number_format($a['first9_average'], 1, ',', '') ?></dd></div>
<div><dt>Checkout</dt><dd><?= number_format($a['checkout_pct'], 1, ',', '') ?> %</dd></div>
</dl>
<ul class="mt-5 grid gap-3 sm:grid-cols-2">
<?php foreach ($bars as [$label, $value]): ?>
<li><div class="mb-1.5 flex justify-between text-xs"><span class="text-zinc-400"><?= e($label) ?></span><span class="num"><?= (int) $value ?></span></div><div class="meter"><i class="bg-accent" style="width: <?= (int) $value ?>%"></i></div></li>
<?php endforeach; ?>
</ul>
<p class="mt-4 text-xs text-zinc-500">Forma <?= (int) $a['form'] ?>, únava <?= (int) $a['fatigue'] ?>. <?= e((string) ($a['source_note'] ?? '')) ?></p>
<?php if ($info['reference']): ?><p class="mt-2 text-xs text-zinc-500">Referenční data: <?= e((string) $info['reference']['source_name']) ?> (<?= e($info['reference']['verification_status']) ?>).</p><?php endif; ?>
</section>
<section class="panel lg:col-span-5">
<h2 class="text-lg">Kariéra ve hře</h2>
<dl class="mt-4 grid grid-cols-2 gap-3 text-sm [&_dd]:num [&_dd]:text-xl [&_dt]:text-xs [&_dt]:text-zinc-500">
<div><dt>Tituly</dt><dd><?= (int) $info['career']['titles'] ?></dd></div>
<div><dt>Zápasy</dt><dd><?= (int) $info['career']['won'] ?>–<?= (int) ($info['career']['matches'] - $info['career']['won']) ?></dd></div>
<div class="col-span-2"><dt>Prize money ve hře</dt><dd><?= e($money($info['career']['earnings'])) ?></dd></div>
</dl>
<ul class="mt-4 grid gap-1.5 text-sm">
<?php foreach ($info['rankings'] as $sys => $r): ?>
<li class="flex justify-between gap-3"><span class="text-zinc-400"><?= e($systemNames[$sys] ?? $sys) ?></span><span class="num">#<?= (int) $r['position'] ?> · <?= e($money($r['amount'])) ?></span></li>
<?php endforeach; ?>
<?php if ($info['rankings'] === []): ?><li class="text-zinc-500">Zatím v žádném žebříčku.</li><?php endif; ?>
</ul>
</section>
<?php if ($h2h !== null): ?>
<section class="panel lg:col-span-12" aria-labelledby="h2h-title">
<div class="flex flex-wrap items-end justify-between gap-3">
<div><p class="eyebrow">Head-to-head</p><h2 class="mt-1" id="h2h-title">Ty proti hráči <?= e($pl['last_name']) ?></h2></div>
<strong class="num text-4xl"><span class="text-accent"><?= (int) $h2h['won'] ?></span><span class="text-zinc-600">:</span><?= (int) $h2h['lost'] ?></strong>
</div>
<?php if ($h2h['played'] === 0): ?>
<p class="mt-3 text-sm text-zinc-400">Zatím jste spolu nehráli.</p>
<?php else: ?>
<p class="mt-1 text-sm text-zinc-400">Legy <?= (int) $h2h['legs'][0] ?>:<?= (int) $h2h['legs'][1] ?> v <?= (int) $h2h['played'] ?> zápasech.</p>
<ul class="mt-4 grid gap-2">
<?php foreach ($h2h['matches'] as $m): ?>
<li class="tile flex items-center gap-3 px-3 py-2.5 text-sm"><b class="w-6 <?= $m['won'] ? 'text-emerald-300' : 'text-rose-300' ?>"><?= $m['won'] ? 'V' : 'P' ?></b><span class="min-w-0 flex-1 truncate"><?= e((string) $m['tournament']) ?>, <?= e((string) $m['round']) ?></span><span class="num"><?= e($m['score']) ?></span><span class="w-20 text-right text-xs text-zinc-500"><?= e(career_date($m['date'], false)) ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</section>
<?php endif; ?>
<section class="panel lg:col-span-12">
<h2 class="text-lg">Poslední zápasy</h2>
<ul class="mt-4 grid gap-2">
<?php foreach ($info['recent'] as $m): ?>
<li class="tile flex items-center gap-3 px-3 py-2.5 text-sm"><b class="w-6 <?= $m['won'] ? 'text-emerald-300' : 'text-rose-300' ?>"><?= $m['won'] ? 'V' : 'P' ?></b><span class="min-w-0 flex-1 truncate"><?= e((string) $m['opponent']) ?> <span class="text-zinc-500">· <?= e((string) $m['tournament']) ?>, <?= e((string) $m['round']) ?></span></span><span class="num"><?= e($m['score']) ?></span><span class="num w-12 text-right text-zinc-400"><?= $m['average'] !== null ? number_format($m['average'], 1, ',', '') : '' ?></span></li>
<?php endforeach; ?>
<?php if ($info['recent'] === []): ?><li class="text-sm text-zinc-400">Zatím žádný odehraný zápas.</li><?php endif; ?>
</ul>
</section>
</div>
</main>
