<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var array<string, mixed> $state */
/** @var array<string, mixed> $info */
$base = '/app/career/' . $state['career']['id'];
$pageTitle = 'Databáze hráčů';
$pageLead = $info['total'] . ' aktivních hráčů v tvém herním světě. Skuteční hráči PDC pocházejí z referenčních dat, ostatní vygenerovala hra.';
$filters = ['all' => 'Všichni', 'tour_card' => 'S Tour Card', 'pdc' => 'Hráči PDC', 'generated' => 'Fiktivní'];
?>
<main class="mx-auto w-full max-w-5xl">
<?php require __DIR__ . '/_section_header.php'; ?>
<form class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center" method="get" action="<?= e(url($base . '/players')) ?>">
<label class="sr-only" for="search">Hledat hráče</label>
<input id="search" name="search" value="<?= e($info['search']) ?>" placeholder="Hledat podle jména" class="sm:max-w-xs">
<input type="hidden" name="filter" value="<?= e($info['filter']) ?>">
<div class="seg">
<?php foreach ($filters as $key => $label): ?><a class="<?= $info['filter'] === $key ? 'active' : '' ?>" href="<?= e(url($base . '/players?' . http_build_query(array_filter(['search' => $info['search'], 'filter' => $key === 'all' ? '' : $key])))) ?>"><?= e($label) ?></a><?php endforeach; ?>
</div>
</form>
<section class="panel p-0!">
<div class="grid grid-cols-[3rem_minmax(0,1fr)_3.5rem_3.5rem_4rem] items-center gap-3 border-b border-white/[.06] px-5 py-3 text-[10px] font-semibold tracking-widest text-zinc-500 uppercase sm:grid-cols-[3rem_minmax(0,1fr)_3rem_3.5rem_3.5rem_3rem_4rem]">
<span>OoM</span><span>Hráč</span><span class="hidden text-right sm:block">Věk</span><span class="text-right">Ø</span><span class="text-right">CO %</span><span class="hidden text-right sm:block">Forma</span><span class="text-right">Bilance</span>
</div>
<?php foreach ($info['rows'] as $p): ?>
<a class="grid grid-cols-[3rem_minmax(0,1fr)_3.5rem_3.5rem_4rem] items-center gap-3 border-b border-white/[.04] px-5 py-2.5 last:border-0 hover:bg-white/[.03] sm:grid-cols-[3rem_minmax(0,1fr)_3rem_3.5rem_3.5rem_3rem_4rem] <?= $p['is_user'] ? 'bg-accent/[.08]' : '' ?>" href="<?= e(url($base . '/players/' . $p['id'])) ?>">
<b class="num text-sm text-zinc-400"><?= $p['oom'] !== null ? '#' . (int) $p['oom'] : '–' ?></b>
<span class="flex min-w-0 items-center gap-3"><?= career_player_photo($p, $accountPhoto ?? null) ?><span class="min-w-0"><strong class="block truncate text-sm font-medium"><?= e($p['name']) ?><?= $p['is_user'] ? ' (ty)' : '' ?></strong><small class="block truncate text-xs text-zinc-500"><?= e($p['country']) ?><?= $p['tour_card'] ? ', Tour Card' : '' ?><?= $p['origin'] === 'generated' ? ', fiktivní' : '' ?><?= $p['titles'] > 0 ? ', ' . (int) $p['titles'] . '× titul' : '' ?></small></span></span>
<span class="num hidden text-right text-sm text-zinc-400 sm:block"><?= $p['age'] ?? '–' ?></span>
<span class="num text-right text-sm"><?= number_format($p['average'], 1, ',', '') ?></span>
<span class="num text-right text-sm text-zinc-400"><?= number_format($p['checkout_pct'], 1, ',', '') ?></span>
<span class="num hidden text-right text-sm sm:block <?= $p['form'] >= 60 ? 'text-emerald-300' : ($p['form'] <= 40 ? 'text-rose-300' : 'text-zinc-400') ?>"><?= (int) $p['form'] ?></span>
<span class="num text-right text-sm text-zinc-400"><?= (int) $p['record'][0] ?>–<?= (int) $p['record'][1] ?></span>
</a>
<?php endforeach; ?>
<?php if ($info['rows'] === []): ?><p class="p-6 text-sm text-zinc-400">Nikoho takového jsme nenašli.</p><?php endif; ?>
</section>
<?php if ($info['pages'] > 1): ?>
<nav class="mt-4 flex items-center justify-between text-sm" aria-label="Stránky">
<?php if ($info['page'] > 1): ?><a class="btn-ghost" href="<?= e(url($base . '/players?' . http_build_query(['search' => $info['search'], 'filter' => $info['filter'], 'page' => $info['page'] - 1]))) ?>">Předchozí</a><?php else: ?><span></span><?php endif; ?>
<span class="text-zinc-500">Strana <?= (int) $info['page'] ?> z <?= (int) $info['pages'] ?></span>
<?php if ($info['page'] < $info['pages']): ?><a class="btn-ghost" href="<?= e(url($base . '/players?' . http_build_query(['search' => $info['search'], 'filter' => $info['filter'], 'page' => $info['page'] + 1]))) ?>">Další</a><?php else: ?><span></span><?php endif; ?>
</nav>
<?php endif; ?>
</main>
