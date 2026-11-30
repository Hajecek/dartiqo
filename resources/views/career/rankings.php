<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var array<string, mixed> $state */
/** @var array<string, mixed> $info */
$base = '/app/career/' . $state['career']['id'];
$pageTitle = $info['name'];
$pageLead = ($info['rule']['window_type'] === 'season' ? 'Počítá se prize money z aktuální sezóny.' : 'Počítá se prize money za posledních ' . ($info['rule']['window_years'] === 1 ? '12 měsíců' : $info['rule']['window_years'] . ' roky') . ' k hernímu datu.') . ' ' . ($info['rule']['notes'] ?? '');
$money = static fn (float $v): string => '£' . number_format($v, 0, ',', ' ');
?>
<main class="mx-auto w-full max-w-5xl" data-career-root data-career-base="<?= e(url($base)) ?>" data-version="<?= (int) $state['career']['state_version'] ?>">
<?php require __DIR__ . '/_section_header.php'; ?>
<div class="mb-4 flex flex-wrap gap-2">
<?php foreach ($info['systems'] as $sys): ?>
<a class="pill <?= $sys['code'] === $info['system'] ? 'border-accent! text-accent' : '' ?>" href="<?= e(url($base . '/rankings?system=' . $sys['code'])) ?>"><?= e($sys['name']) ?></a>
<?php endforeach; ?>
</div>
<?php if ($info['user']): ?>
<div class="mb-4 flex items-center gap-3 rounded-2xl bg-accent px-4 py-3 text-black">
<b class="num text-2xl leading-none">#<?= (int) $info['user']['position'] ?></b>
<span class="min-w-0 flex-1"><strong class="block text-sm">Tvoje pozice</strong><small class="block text-xs opacity-70">z <?= (int) $info['total'] ?> hráčů<?= $info['user']['previous_position'] !== null && $info['user']['previous_position'] !== $info['user']['position'] ? ', předtím #' . (int) $info['user']['previous_position'] : '' ?></small></span>
<strong class="num text-lg"><?= e($money($info['user']['amount'])) ?></strong>
</div>
<?php endif; ?>
<section class="panel p-0!">
<?php if ($info['rows'] === []): ?>
<p class="p-6 text-sm text-zinc-400">Žebříček zatím nemá žádné výsledky. Naplní se s odehranými turnaji.</p>
<?php else: ?>
<div class="grid grid-cols-[2.5rem_2rem_minmax(0,1fr)_3.5rem_3rem_6rem] items-center gap-3 border-b border-white/[.06] px-5 py-3 text-[10px] font-semibold tracking-widest text-zinc-500 uppercase">
<span>#</span><span></span><span>Hráč</span><span class="text-right">Ø</span><span class="text-right">Tituly</span><span class="text-right">Prize money</span>
</div>
<?php foreach ($info['rows'] as $row): $isMe = $row['player']['is_user']; $mv = $row['previous_position'] !== null ? $row['previous_position'] - $row['position'] : 0; ?>
<a class="grid grid-cols-[2.5rem_2rem_minmax(0,1fr)_3.5rem_3rem_6rem] items-center gap-3 border-b border-white/[.04] px-5 py-2.5 last:border-0 <?= $isMe ? 'bg-accent/[.08]' : 'hover:bg-white/[.03]' ?>" href="<?= e(url($base . '/players/' . $row['player']['id'])) ?>">
<b class="num text-sm <?= $isMe ? 'text-accent' : 'text-zinc-400' ?>"><?= (int) $row['position'] ?></b>
<span class="num text-[11px] <?= $mv > 0 ? 'text-emerald-300' : ($mv < 0 ? 'text-rose-300' : 'text-zinc-600') ?>"><?= $mv > 0 ? '▲' . $mv : ($mv < 0 ? '▼' . abs($mv) : '–') ?></span>
<span class="flex min-w-0 items-center gap-3"><?= career_player_photo($row['player'], $accountPhoto ?? null) ?><span class="min-w-0"><strong class="block truncate text-sm font-medium"><?= e($row['player']['name']) ?></strong><small class="block truncate text-xs text-zinc-500"><?= e($row['player']['country']) ?><?= $row['player']['tour_card'] ? ', Tour Card' : '' ?><?= $row['player']['origin'] === 'generated' ? ', fiktivní hráč' : '' ?></small></span></span>
<span class="num text-right text-sm text-zinc-400"><?= number_format($row['average'], 1, ',', '') ?></span>
<span class="num text-right text-sm text-zinc-400"><?= (int) $row['titles'] ?></span>
<strong class="num text-right text-sm <?= $isMe ? 'text-accent' : '' ?>"><?= e($money($row['amount'])) ?></strong>
</a>
<?php endforeach; ?>
<?php endif; ?>
</section>
<?php if ($info['pages'] > 1): ?>
<nav class="mt-4 flex items-center justify-between text-sm" aria-label="Stránky">
<?php if ($info['page'] > 1): ?><a class="btn-ghost" href="<?= e(url($base . '/rankings?system=' . $info['system'] . '&page=' . ($info['page'] - 1))) ?>">Předchozí</a><?php else: ?><span></span><?php endif; ?>
<span class="text-zinc-500">Strana <?= (int) $info['page'] ?> z <?= (int) $info['pages'] ?></span>
<?php if ($info['page'] < $info['pages']): ?><a class="btn-ghost" href="<?= e(url($base . '/rankings?system=' . $info['system'] . '&page=' . ($info['page'] + 1))) ?>">Další</a><?php else: ?><span></span><?php endif; ?>
</nav>
<?php endif; ?>
<p class="mt-4 text-xs text-zinc-500">Výchozí stav PDC Order of Merit vychází ze skutečného žebříčku (Wikipedia, 22. 11. 2026); od začátku kariéry se vyvíjí podle herních výsledků. Fiktivní hráči jsou vygenerovaní hrou.</p>
</main>
