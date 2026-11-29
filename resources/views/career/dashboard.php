<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var array<string, mixed> $state */
$c = $state['career'];
$p = $state['player'];
$a = $p['attributes'];
$pending = $state['pending_decision'];
$season = $state['season'];
$date = (string) $c['current_game_date'];
$base = '/app/career/' . $c['id'];
$initials = mb_substr((string) $p['first_name'], 0, 1) . mb_substr((string) $p['last_name'], 0, 1);
$inDays = static fn (int $n): string => match (true) { $n === 0 => 'dnes', $n === 1 => 'zítra', $n < 5 => 'za ' . $n . ' dny', default => 'za ' . $n . ' dní' };
$bars = [
    ['Scoring', $a['scoring']], ['Zavírání', $a['finishing']], ['Konzistence', $a['consistency']],
    ['Tlak', $a['pressure']], ['Psychika', $a['mental']], ['Rozhodující leg', $a['deciding_leg']],
];
$sourceLabel = match ($a['source']) {
    'dartiqo_stats' => 'ze tvých zápasů v Dartiqo',
    'custom' => 'vlastní nastavení',
    default => ($a['source_snapshot']['fallback'] ?? null) === 'insufficient_dartiqo_stats' ? 'preset začátečníka (v Dartiqo zatím málo zápasů)' : 'preset ' . mb_strtolower(career_label('ability', $a['source_snapshot']['mode'] ?? '')),
};
?>
<main class="mx-auto w-full max-w-6xl" data-career-root data-career-base="<?= e(url($base)) ?>" data-version="<?= (int) $c['state_version'] ?>">
<a class="link-accent mb-6" href="<?= e(url('/app/career')) ?>"><?= dartiqo_i('back') ?>Všechny kariéry</a>

<section class="grid gap-4 lg:grid-cols-12">
<!-- Herní čas: srdce kariéry -->
<div class="panel p-0! lg:col-span-7">
<div class="flex flex-col gap-6 p-6 sm:flex-row sm:items-stretch sm:p-8">
<div class="flex shrink-0 flex-col items-center justify-center rounded-3xl bg-accent px-7 py-5 text-black shadow-[0_20px_50px_-24px_#faff00aa]" aria-label="Herní datum <?= e(career_date($date)) ?>">
<span class="text-xs font-semibold"><?= e(career_weekday($date)) ?></span>
<span class="num text-7xl leading-none font-bold tracking-tighter"><?= (int) substr($date, 8, 2) ?></span>
<span class="text-sm font-semibold"><?= e(career_month($date)) ?> <?= e(substr($date, 0, 4)) ?></span>
</div>
<div class="flex min-w-0 flex-1 flex-col justify-between gap-5">
<div>
<p class="text-sm text-zinc-400">Sezóna <?= (int) $c['current_season'] ?><?= $season && $season['is_simulated'] ? ', simulovaný kalendář' : ($season ? ', kalendář z dat PDC' : '') ?></p>
<h1 class="mt-1 truncate text-3xl"><?= e($c['name']) ?></h1>
<p class="mt-2 text-sm text-zinc-400">Čas běží jen když hraješ. Uloženo automaticky, verze <span class="num"><?= (int) $c['state_version'] ?></span>.</p>
</div>
<?php if ($pending === null): ?>
<div class="flex flex-wrap items-center gap-2">
<button class="btn-primary" type="button" data-advance="next_event"><?= dartiqo_i('arrow') ?>Pokračovat</button>
<button class="btn-ghost" type="button" data-advance="day">+1 den</button>
<button class="btn-ghost" type="button" data-advance="next_tournament">K dalšímu turnaji</button>
<details class="relative">
<summary class="btn-ghost cursor-pointer list-none">Do data…</summary>
<form class="absolute top-12 left-0 z-10 flex w-64 flex-col gap-2 rounded-2xl border border-white/10 bg-zinc-900 p-3 shadow-xl" data-advance-until>
<label class="m-0!" for="until">Simulovat do</label>
<input id="until" type="date" name="until" min="<?= e(\App\Career\Support\GameDate::addDays($date, 1)) ?>" max="<?= e(\App\Career\Support\GameDate::addDays($date, \App\Career\Support\CareerInput::MAX_ADVANCE_DAYS)) ?>" required>
<button class="btn-primary h-9!" type="submit">Posunout</button>
</form>
</details>
</div>
<?php else: ?>
<p class="text-sm font-medium text-accent">Čas stojí, dokud nerozhodneš událost níže.</p>
<?php endif; ?>
</div>
</div>
</div>

<!-- Hráč -->
<div class="panel lg:col-span-5">
<div class="flex items-center gap-4">
<?= career_avatar($p['avatar'], $initials, $accountPhoto, 'size-14 text-lg') ?>
<div class="min-w-0">
<strong class="block truncate text-lg"><?= e($p['first_name'] . ' ' . ($p['nickname'] ? '„' . $p['nickname'] . '“ ' : '') . $p['last_name']) ?></strong>
<span class="text-sm text-zinc-400"><?= e($p['country']) ?>, <?= $p['age'] !== null ? (int) $p['age'] . ' let' : 'věk neuveden' ?>, <?= $p['hand'] === 'left' ? 'levák' : 'pravák' ?></span>
</div>
</div>
<dl class="mt-5 grid grid-cols-3 gap-3 [&_dt]:text-xs [&_dt]:text-zinc-500 [&_dd]:num [&_dd]:mt-0.5 [&_dd]:text-xl">
<div><dt>Průměr</dt><dd><?= number_format($a['three_dart_average'], 1, ',', '') ?></dd></div>
<div><dt>Prvních 9</dt><dd><?= number_format($a['first9_average'], 1, ',', '') ?></dd></div>
<div><dt>Checkout</dt><dd><?= number_format($a['checkout_pct'], 1, ',', '') ?> %</dd></div>
</dl>
<div class="mt-5 rounded-2xl border border-white/[.07] p-3 text-sm">
<?php if ($p['tour_card']['holder']): ?>
<strong class="text-accent">Držitel Tour Card</strong><span class="text-zinc-400"> do konce sezóny <?= (int) $p['tour_card']['valid_until_season'] ?></span>
<?php else: ?>
<strong>Bez Tour Card</strong><span class="text-zinc-400">, cesta vede přes Q-School</span>
<?php endif; ?>
</div>
</div>
</section>

<?php if ($pending !== null): ?>
<section class="panel mt-4 border-accent/50!" aria-labelledby="decision-title" data-decision="<?= (int) $pending['event_id'] ?>">
<div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
<div class="min-w-0">
<p class="text-sm text-accent"><?= e(career_label('event', $pending['type'])) ?>, <?= e(career_date($pending['date'])) ?></p>
<h2 id="decision-title" class="mt-1 text-2xl"><?= e($pending['tournament']['name'] ?? $pending['title']) ?></h2>
<?php if ($pending['tournament']): $t = $pending['tournament']; ?>
<p class="mt-2 text-sm text-zinc-400">
<?= e(career_label('tier', $t['tier'])) ?>, <?= e(career_date($t['start_date'], true, false)) ?><?= $t['end_date'] !== $t['start_date'] ? '–' . e(career_date($t['end_date'], true, false)) : '' ?><?= $t['city'] ? ', ' . e($t['city']) : '' ?><?= $t['field_size'] ? ', ' . (int) $t['field_size'] . ' hráčů' : '' ?>.
<?php if ($pending['type'] === 'registration' && !empty($pending['payload']['deadline_simulated'])): ?>Uzávěrka registrace je simulovaná (týden před startem).<?php endif; ?>
<?php if ($t['is_simulated']): ?> Turnaj je vygenerovaný hrou, nejde o oficiální turnaj PDC.<?php endif; ?>
</p>
<?php elseif ($pending['type'] === 'season_end'): ?>
<p class="mt-2 text-sm text-zinc-400">Sezóna <?= (int) $c['current_season'] ?> je u konce. Další sezóna dostane nový kalendář.</p>
<?php endif; ?>
</div>
<div class="flex flex-wrap gap-2 lg:justify-end">
<?php foreach ($pending['options'] as $i => $o): ?>
<button class="<?= $i === 0 && $o['available'] ? 'btn-primary' : 'btn-ghost' ?> disabled:cursor-not-allowed disabled:opacity-40" type="button" data-choice="<?= e($o['choice']) ?>"<?= $o['available'] ? '' : ' disabled title="' . e((string) $o['note']) . '"' ?>><?= e($o['label']) ?></button>
<?php endforeach; ?>
</div>
</div>
<?php $notes = array_filter(array_column($pending['options'], 'note')); if ($notes !== []): ?>
<p class="mt-4 text-xs text-zinc-500"><?= e(implode(' ', array_unique($notes))) ?></p>
<?php endif; ?>
</section>
<?php endif; ?>

<section class="mt-4 grid gap-4 lg:grid-cols-12">
<div class="panel lg:col-span-7">
<h2 class="text-lg">Nadcházející události</h2>
<?php if ($state['upcoming_events'] === []): ?>
<p class="mt-3 text-sm text-zinc-400">V kalendáři sezóny už nic nečeká.</p>
<?php else: ?>
<ol class="mt-4 grid gap-1">
<?php foreach ($state['upcoming_events'] as $e): ?>
<li class="flex items-center gap-4 rounded-2xl px-2 py-2.5 hover:bg-white/[.03]">
<span class="w-20 shrink-0 text-xs text-zinc-500"><?= e(career_date($e['date'], true, false)) ?></span>
<span class="min-w-0 flex-1 truncate text-sm"><?= e($e['title']) ?></span>
<span class="shrink-0 text-xs <?= $e['requires_decision'] ? 'text-accent' : 'text-zinc-500' ?>"><?= e($inDays($e['in_days'])) ?></span>
</li>
<?php endforeach; ?>
</ol>
<?php endif; ?>
</div>

<div class="grid gap-4 lg:col-span-5">
<div class="panel">
<h2 class="text-lg">Nejbližší turnaj</h2>
<?php if ($t = $state['next_tournament']): ?>
<p class="mt-3 text-base font-semibold"><?= e($t['name']) ?></p>
<p class="mt-1 text-sm text-zinc-400"><?= e(career_label('tier', $t['tier'])) ?>, <?= e(career_date($t['start_date'])) ?> (<?= e($inDays($t['in_days'])) ?>)<?= $t['city'] ? ', ' . e($t['city']) : '' ?></p>
<p class="mt-1 text-xs text-zinc-500"><?= e(career_label('requirement', $t['entry_requirement'])) ?><?= $t['is_simulated'] ? ', vygenerovaný turnaj' : '' ?></p>
<?php else: ?>
<p class="mt-3 text-sm text-zinc-400">Do konce sezóny už žádný turnaj není.</p>
<?php endif; ?>
</div>
<div class="panel">
<h2 class="text-lg">Moje přihlášky</h2>
<?php if ($state['registrations'] === []): ?>
<p class="mt-3 text-sm text-zinc-400">Nejsi přihlášený na žádný turnaj. Přihlásit se můžeš, když přijde registrace.</p>
<?php else: ?>
<ul class="mt-3 grid gap-2 text-sm">
<?php foreach ($state['registrations'] as $r): ?>
<li class="flex justify-between gap-3"><span class="truncate"><?= e($r['name']) ?></span><span class="shrink-0 text-zinc-500"><?= e(career_date($r['start_date'], false, false)) ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
</div>
</section>

<section class="mt-4 grid gap-4 lg:grid-cols-12">
<div class="panel lg:col-span-7">
<div class="flex items-baseline justify-between gap-3">
<h2 class="text-lg">Schopnosti</h2>
<span class="text-xs text-zinc-500"><?= e($sourceLabel) ?></span>
</div>
<ul class="mt-4 grid gap-3 sm:grid-cols-2">
<?php foreach ($bars as [$label, $value]): ?>
<li><div class="mb-1.5 flex justify-between text-xs"><span class="text-zinc-400"><?= e($label) ?></span><span class="num"><?= (int) $value ?></span></div><div class="meter"><i class="bg-accent" style="width: <?= (int) $value ?>%"></i></div></li>
<?php endforeach; ?>
</ul>
<p class="mt-4 text-xs text-zinc-500">Průměr, prvních 9 a checkout jsou měřené hodnoty. Tlak, psychika a rozhodující leg jsou herní odhad, zápasy je budou upřesňovat.</p>
</div>
<div class="panel lg:col-span-5">
<h2 class="text-lg">Kariéra</h2>
<dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 text-sm [&_dt]:text-xs [&_dt]:text-zinc-500">
<div><dt>Start</dt><dd><?= e(career_label('level', $c['start_level'])) ?></dd></div>
<div><dt>Obtížnost</dt><dd><?= e(career_label('difficulty', $c['difficulty'])) ?></dd></div>
<div><dt>Turnaje v sezóně</dt><dd class="num"><?= (int) ($season['tournaments'] ?? 0) ?></dd></div>
<div><dt>Hráči ve světě</dt><dd class="num"><?= (int) $state['world']['players'] ?></dd></div>
</dl>
<?php if ((int) $state['world']['players'] === 0): ?>
<p class="mt-3 text-xs text-zinc-500">Referenční data PDC zatím nejsou naimportovaná, svět proto nemá profesionální hráče.</p>
<?php endif; ?>
<details class="mt-5 border-t border-white/[.06] pt-4">
<summary class="cursor-pointer text-sm text-zinc-300">Nastavení uložené hry</summary>
<form class="mt-3 flex gap-2" data-rename>
<label class="sr-only" for="rename">Název</label>
<input id="rename" name="name" maxlength="80" value="<?= e($c['name']) ?>" required>
<button class="btn-ghost shrink-0" type="submit">Přejmenovat</button>
</form>
<button class="mt-3 text-sm text-rose-400 hover:text-rose-300" type="button" data-delete>Smazat kariéru</button>
</details>
</div>
</section>
<p class="mt-4 hidden rounded-2xl bg-rose-500/10 px-4 py-3 text-sm text-rose-300" data-form-error role="alert"></p>
</main>
<script src="<?= e(asset('js/career.js')) ?>" defer></script>
