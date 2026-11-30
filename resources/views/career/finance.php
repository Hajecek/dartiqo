<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var array<string, mixed> $state */
/** @var array<string, mixed> $info */
$base = '/app/career/' . $state['career']['id'];
$pageTitle = 'Finance';
$pageLead = 'Herní měna bez vazby na skutečné peníze. Částky bez ověřených dat (startovné, cesty, sponzoři) jsou simulační a označené.';
$money = static fn (float $v): string => ($v < 0 ? '−' : '') . '£' . number_format(abs($v), 0, ',', ' ');
$types = ['prize_money' => 'Prize money', 'sponsor' => 'Sponzoři', 'bonus' => 'Bonusy', 'exhibition' => 'Exhibice', 'entry_fee' => 'Startovné', 'travel' => 'Cestování a ubytování', 'equipment' => 'Vybavení', 'training' => 'Trénink', 'membership' => 'Členské poplatky', 'starting_balance' => 'Počáteční zůstatek'];
?>
<main class="mx-auto w-full max-w-5xl" data-career-root data-career-base="<?= e(url($base)) ?>" data-version="<?= (int) $state['career']['state_version'] ?>">
<?php require __DIR__ . '/_section_header.php'; ?>
<p class="mb-4 hidden rounded-2xl bg-rose-500/10 px-4 py-3 text-sm text-rose-300" data-form-error role="alert"></p>
<div class="grid gap-4 lg:grid-cols-12">
<section class="panel lg:col-span-5">
<p class="eyebrow">Zůstatek</p>
<strong class="num mt-2 block text-5xl tracking-tight text-accent"><?= e($money($info['balance'])) ?></strong>
<dl class="mt-5 grid grid-cols-2 gap-3 text-sm [&_dd]:num [&_dd]:text-lg [&_dt]:text-xs [&_dt]:text-zinc-500">
<div><dt>Celkové výdělky</dt><dd><?= e($money($info['career_earnings'])) ?></dd></div>
<div><dt>Rankingové prize money</dt><dd><?= e($money($info['prize_money']['ranking'])) ?></dd></div>
<div><dt>Nerankingové prize money</dt><dd><?= e($money($info['prize_money']['non_ranking'])) ?></dd></div>
</dl>
<ul class="mt-5 grid gap-1.5 border-t border-white/[.06] pt-4 text-sm">
<?php foreach ($info['by_type'] as $type => $sum): ?>
<li class="flex justify-between gap-3"><span class="text-zinc-400"><?= e($types[$type] ?? $type) ?></span><span class="num <?= $sum < 0 ? 'text-rose-300' : 'text-emerald-300' ?>"><?= e($money($sum)) ?></span></li>
<?php endforeach; ?>
</ul>
</section>
<section class="panel lg:col-span-7" aria-labelledby="sponsors-title">
<p class="eyebrow">Sponzoři</p><h2 class="mt-1" id="sponsors-title">Smlouvy a nabídky</h2>
<ul class="mt-4 grid gap-2">
<?php foreach ($info['sponsors'] as $s): ?>
<li class="tile flex flex-wrap items-center gap-3 p-3">
<span class="min-w-0 flex-1"><strong class="block text-sm"><?= e($s['name']) ?></strong><small class="block text-xs text-zinc-500"><?= e($money($s['monthly_amount'])) ?> měsíčně, bonus za titul <?= e($money($s['win_bonus'])) ?><?= $s['status'] === 'active' ? ', do ' . e(career_date($s['end_date'], false)) : ', nabídka z ' . e(career_date($s['offered_on'], false)) ?></small></span>
<?php if ($s['status'] === 'offered'): ?>
<button class="btn-primary h-9!" type="button" data-sponsor="<?= (int) $s['id'] ?>" data-choice-value="accept">Podepsat</button>
<button class="btn-ghost h-9!" type="button" data-sponsor="<?= (int) $s['id'] ?>" data-choice-value="decline">Odmítnout</button>
<?php else: ?><span class="chip bg-emerald-400/15 text-emerald-300">Aktivní</span><?php endif; ?>
</li>
<?php endforeach; ?>
<?php if ($info['sponsors'] === []): ?><li class="tile p-4 text-sm text-zinc-400">Zatím žádný sponzor. Nabídky přicházejí s výsledky, titulem a Tour Card (simulované nabídky).</li><?php endif; ?>
</ul>
</section>
<section class="panel lg:col-span-12">
<h2 class="text-lg">Pohyby na účtu</h2>
<ul class="mt-4 grid gap-1">
<?php foreach ($info['transactions'] as $tx): ?>
<li class="flex items-center gap-3 rounded-xl px-2 py-2 text-sm hover:bg-white/[.03]"><span class="w-20 shrink-0 text-xs text-zinc-500"><?= e(career_date($tx['date'], false)) ?></span><span class="min-w-0 flex-1 truncate"><?= e($tx['description']) ?><?= $tx['simulated'] ? ' <small class="text-zinc-600">(simulační částka)</small>' : '' ?></span><span class="num shrink-0 <?= $tx['amount'] < 0 ? 'text-rose-300' : 'text-emerald-300' ?>"><?= e($money($tx['amount'])) ?></span></li>
<?php endforeach; ?>
</ul>
<?php if ($info['pages'] > 1): ?>
<nav class="mt-4 flex items-center justify-between text-sm"><?php if ($info['page'] > 1): ?><a class="btn-ghost" href="<?= e(url($base . '/finance?page=' . ($info['page'] - 1))) ?>">Novější</a><?php else: ?><span></span><?php endif; ?><span class="text-zinc-500">Strana <?= (int) $info['page'] ?> z <?= (int) $info['pages'] ?></span><?php if ($info['page'] < $info['pages']): ?><a class="btn-ghost" href="<?= e(url($base . '/finance?page=' . ($info['page'] + 1))) ?>">Starší</a><?php else: ?><span></span><?php endif; ?></nav>
<?php endif; ?>
</section>
</div>
</main>
<script src="<?= e(asset('js/career.js')) ?>" defer></script>
