<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var array<string, mixed> $state */
/** @var array<string, mixed> $info */
$base = '/app/career/' . $state['career']['id'];
$a = $state['player']['attributes'];
$pageTitle = 'Tréninkové centrum';
$pageLead = 'Jeden trénink za herní den. Zlepšení se s vyšší úrovní zmenšuje a trénink unavuje; únava v zápasech snižuje výkon.';
$focuses = ['scoring' => ['Scoring', 'Trebly a bodování, zvedá průměr a prvních 9.'], 'finishing' => ['Zavírání', 'Doubly a checkout cesty, zvedá checkout %.'], 'consistency' => ['Konzistence', 'Stabilní návštěvy bez výpadků.'], 'mental' => ['Psychika', 'Tlak, rozhodující legy, hlava v koncovce.'], 'rest' => ['Odpočinek', 'Sníží únavu o 12.']];
$intensities = ['light' => 'Lehký, sám (zdarma)', 'normal' => 'S koučem (£40)', 'hard' => 'Intenzivní s koučem (£100)'];
$bars = [['Scoring', $a['scoring']], ['Zavírání', $a['finishing']], ['Konzistence', $a['consistency']], ['Tlak', $a['pressure']], ['Psychika', $a['mental']], ['Rozhodující leg', $a['deciding_leg']]];
$money = static fn (float $v): string => '£' . number_format($v, 0, ',', ' ');
?>
<main class="mx-auto w-full max-w-5xl" data-career-root data-career-base="<?= e(url($base)) ?>" data-version="<?= (int) $state['career']['state_version'] ?>">
<?php require __DIR__ . '/_section_header.php'; ?>
<p class="mb-4 hidden rounded-2xl bg-rose-500/10 px-4 py-3 text-sm text-rose-300" data-form-error role="alert"></p>
<div class="grid gap-4 lg:grid-cols-12">
<form class="panel grid gap-5 lg:col-span-7" data-action-form="/training">
<h2 class="text-lg">Dnešní trénink</h2>
<div class="grid gap-2 sm:grid-cols-2">
<?php foreach ($focuses as $key => [$label, $desc]): ?>
<label class="m-0! cursor-pointer rounded-2xl border border-white/[.08] p-4 has-checked:border-accent has-checked:bg-accent/[.06] has-focus-visible:ring-2 has-focus-visible:ring-accent">
<input class="sr-only" type="radio" name="focus" value="<?= e($key) ?>"<?= $key === 'scoring' ? ' checked' : '' ?>>
<strong class="block text-sm text-zinc-100"><?= e($label) ?></strong><span class="mt-1 block text-xs text-zinc-400"><?= e($desc) ?></span>
</label>
<?php endforeach; ?>
</div>
<div><label for="intensity">Intenzita</label><select id="intensity" name="intensity"><?php foreach ($intensities as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === 'normal' ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
<button class="btn-primary justify-self-start" type="submit">Odtrénovat den</button>
</form>
<section class="panel lg:col-span-5">
<h2 class="text-lg">Tvoje schopnosti</h2>
<dl class="mt-4 grid grid-cols-3 gap-3 [&_dd]:num [&_dd]:text-xl [&_dt]:text-xs [&_dt]:text-zinc-500">
<div><dt>Průměr</dt><dd><?= number_format($a['three_dart_average'], 1, ',', '') ?></dd></div>
<div><dt>Prvních 9</dt><dd><?= number_format($a['first9_average'], 1, ',', '') ?></dd></div>
<div><dt>Checkout</dt><dd><?= number_format($a['checkout_pct'], 1, ',', '') ?> %</dd></div>
</dl>
<ul class="mt-4 grid gap-3">
<?php foreach ($bars as [$label, $value]): ?>
<li><div class="mb-1.5 flex justify-between text-xs"><span class="text-zinc-400"><?= e($label) ?></span><span class="num"><?= (int) $value ?></span></div><div class="meter"><i class="bg-accent" style="width: <?= (int) $value ?>%"></i></div></li>
<?php endforeach; ?>
</ul>
<p class="mt-4 text-sm text-zinc-400">Forma <b class="text-zinc-100"><?= (int) $a['form'] ?></b>, únava <b class="<?= $a['fatigue'] > 30 ? 'text-rose-300' : 'text-zinc-100' ?>"><?= (int) $a['fatigue'] ?></b>, zůstatek <b class="text-zinc-100"><?= e($money($state['finance']['balance'])) ?></b>.</p>
</section>
<section class="panel lg:col-span-12">
<h2 class="text-lg">Vybavení</h2>
<div class="mt-4 grid gap-2 sm:grid-cols-3">
<?php foreach ($info['equipment'] as $eq): ?>
<div class="tile flex flex-col gap-3 p-4">
<strong class="text-sm"><?= e($eq['name']) ?></strong>
<small class="text-xs text-zinc-400"><?= e(implode(', ', array_map(static fn ($k) => ['consistency' => 'konzistence', 'scoring' => 'scoring', 'finishing' => 'zavírání', 'mental' => 'psychika'][$k] . ' +' . $eq[$k], array_values(array_filter(['consistency', 'scoring', 'finishing', 'mental'], static fn ($k) => isset($eq[$k])))))) ?></small>
<?php if ($eq['owned']): ?><span class="chip self-start bg-emerald-400/15 text-emerald-300">Máš</span><?php else: ?><button class="btn-ghost h-9! self-start" type="button" data-equipment="<?= e($eq['key']) ?>">Koupit za <?= e($money((float) $eq['cost'])) ?></button><?php endif; ?>
</div>
<?php endforeach; ?>
</div>
<p class="mt-3 text-xs text-zinc-500">Ceny vybavení a tréninku jsou simulační hodnoty.</p>
</section>
</div>
</main>
<script src="<?= e(asset('js/career.js')) ?>" defer></script>
