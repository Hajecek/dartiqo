<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var list<array<string, mixed>> $careers */
?>
<main class="mx-auto w-full max-w-5xl" data-career-root>
<header class="mb-8 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
<div>
<h1>Kariéra</h1>
<p class="mt-1 max-w-xl text-sm text-zinc-400">Začni jako amatér a probojuj se na profesionální okruh. Každá kariéra má vlastní herní kalendář, který jde dál jen tehdy, když hraješ.</p>
</div>
<div class="flex flex-wrap gap-2">
<?php if ($isAdmin): ?><a class="btn-ghost" href="<?= e(url('/app/admin/career')) ?>"><?= dartiqo_i('gear') ?>Správa kariéry</a><a class="btn-ghost" href="<?= e(url('/app/admin/safety')) ?>"><?= dartiqo_i('lock') ?>Trust &amp; Safety</a><?php endif; ?>
<span class="pill"><?= dartiqo_i('trophy', 'text-accent') ?><span>Novou kariéru založíš v aplikaci Dartiqo</span></span>
</div>
</header>

<?php if ($careers === []): ?>
<section class="panel flex flex-col items-start gap-4 p-8! sm:p-10!">
<span class="grid size-14 place-items-center rounded-2xl bg-accent text-black"><?= dartiqo_i('trophy', 'size-7') ?></span>
<h2 class="text-xl">Zatím nemáš žádnou kariéru</h2>
<p class="max-w-lg text-sm text-zinc-400">Kariéru založíš v aplikaci Dartiqo v sekci Kariéra: vytvoříš hráče, vybereš, odkud začínáš, a nastavíš schopnosti, třeba podle svých skutečných zápasů. Tady na webu ji pak uvidíš celou a můžeš v ní pokračovat.</p>
</section>
<?php else: ?>
<section aria-label="Uložené kariéry">
<p class="mb-3 text-sm text-zinc-400"><?= count($careers) === 1 ? '1 uložená kariéra' : (count($careers) < 5 ? count($careers) . ' uložené kariéry' : count($careers) . ' uložených kariér') ?>, naposledy hrané nahoře.</p>
<ul class="grid gap-3">
<?php foreach ($careers as $i => $c):
    $p = $c['player'];
    $initials = mb_substr((string) $p['first_name'], 0, 1) . mb_substr((string) $p['last_name'], 0, 1);
?>
<li class="panel p-0!">
<div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:gap-6">
<a class="flex min-w-0 flex-1 items-center gap-4" href="<?= e(url('/app/career/' . $c['id'])) ?>">
<?= career_avatar($p['avatar'], $initials) ?>
<span class="min-w-0">
<strong class="block truncate text-base"><?= e($c['name']) ?></strong>
<span class="block truncate text-sm text-zinc-400"><?= e(trim($p['first_name'] . ' ' . ($p['nickname'] ? '„' . $p['nickname'] . '“ ' : '') . $p['last_name'])) ?>, <?= e(career_label('level', $c['start_level'])) ?></span>
</span>
</a>
<dl class="grid grid-cols-3 gap-4 text-sm sm:w-[22rem] [&_dt]:text-xs [&_dt]:text-zinc-500">
<div><dt>Herní datum</dt><dd class="num mt-0.5"><?= e(career_date($c['current_game_date'], false)) ?></dd></div>
<div><dt>Sezóna</dt><dd class="num mt-0.5"><?= (int) $c['current_season'] ?></dd></div>
<div><dt>Tour Card</dt><dd class="mt-0.5"><?= $p['tour_card'] ? 'Ano' : 'Ne' ?></dd></div>
</dl>
<a class="<?= $i === 0 ? 'btn-primary' : 'btn-ghost' ?> shrink-0" href="<?= e(url('/app/career/' . $c['id'])) ?>"><?= $c['game_status'] === 'awaiting_decision' ? 'Rozhodnout' : 'Pokračovat' ?></a>
</div>
<?php if ($c['game_status'] !== 'idle'): ?>
<p class="border-t border-white/[.06] px-5 py-2.5 text-xs text-accent"><?= e(career_label('status', $c['game_status'])) ?></p>
<?php endif; ?>
</li>
<?php endforeach; ?>
</ul>
</section>
<?php endif; ?>
</main>
<script src="<?= e(asset('js/career.js')) ?>" defer></script>
