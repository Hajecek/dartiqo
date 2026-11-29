<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var list<int> $seasons */
/** @var list<int> $referenceSeasons */
$countries = ['CZE' => 'Česko', 'SVK' => 'Slovensko', 'POL' => 'Polsko', 'GER' => 'Německo', 'AUT' => 'Rakousko', 'NED' => 'Nizozemsko', 'BEL' => 'Belgie', 'ENG' => 'Anglie', 'SCO' => 'Skotsko', 'WAL' => 'Wales', 'NIR' => 'Severní Irsko', 'IRL' => 'Irsko', 'HUN' => 'Maďarsko', 'LAT' => 'Lotyšsko', 'LTU' => 'Litva', 'SWE' => 'Švédsko', 'DEN' => 'Dánsko', 'FRA' => 'Francie', 'ESP' => 'Španělsko', 'POR' => 'Portugalsko', 'ITA' => 'Itálie', 'CRO' => 'Chorvatsko', 'USA' => 'USA', 'CAN' => 'Kanada', 'AUS' => 'Austrálie', 'NZL' => 'Nový Zéland', 'JPN' => 'Japonsko', 'RSA' => 'Jihoafrická republika'];
$user = auth()->user();
$levels = [
    'amateur' => 'Klubové a regionální turnaje, první pokus o Q-School.',
    'regional' => 'Regionální okruh, Challenge a Development Tour.',
    'qschool' => 'Startuješ těsně před Q-School s cílem získat Tour Card.',
    'tour_card' => 'Máš Tour Card na dvě sezóny a hraješ ProTour.',
];
$abilities = [
    'dartiqo_stats' => 'Průměr, checkout a 180 z tvých dohraných X01 zápasů. Uloží se jako snímek, pozdější hry kariéru nezmění.',
    'beginner' => 'Průměr kolem 42, checkout 16 %.',
    'advanced' => 'Průměr kolem 66, checkout 28 %.',
    'professional' => 'Průměr kolem 90, checkout 38 %.',
    'custom' => 'Zadáš si průměr a checkout sám.',
];
$avatars = ['dart' => 'Iniciály', 'target' => 'Terč', 'flame' => 'Plamen', 'crown' => 'Pohár', 'bolt' => 'Blesk', 'star' => 'Vlajka'];
if (!empty($user['avatar_path'])) {
    $avatars['account'] = 'Moje fotka';
}
$steps = ['Hráč', 'Start kariéry', 'Schopnosti'];
?>
<main class="mx-auto w-full max-w-3xl">
<a class="link-accent mb-6" href="<?= e(url('/app/career')) ?>"><?= dartiqo_i('back') ?>Kariéra</a>
<h1>Nová kariéra</h1>
<p class="mt-1 text-sm text-zinc-400">Tři kroky. Všechno kromě jména a země jde nechat ve výchozím nastavení.</p>

<ol class="mt-6 flex gap-2 text-xs" data-wizard-steps aria-label="Kroky průvodce">
<?php foreach ($steps as $i => $step): ?>
<li class="flex flex-1 items-center gap-2 rounded-full border border-white/[.08] px-3 py-2 text-zinc-500 [&.current]:border-accent/60 [&.current]:text-zinc-100 [&.done]:text-zinc-300" data-step-label="<?= $i ?>"><span class="grid size-5 place-items-center rounded-full bg-white/10 text-[10px] font-bold"><?= $i + 1 ?></span><?= e($step) ?></li>
<?php endforeach; ?>
</ol>

<form class="mt-6" data-career-create action="<?= e(url('/app/career/new')) ?>" novalidate>
<fieldset class="panel grid gap-5" data-step="0">
<legend class="sr-only">Hráč</legend>
<div class="grid gap-4 sm:grid-cols-2">
<div><label for="f-first">Jméno</label><input id="f-first" name="first_name" maxlength="80" required autocomplete="given-name" value="<?= e($user['first_name'] ?? '') ?>"></div>
<div><label for="f-last">Příjmení</label><input id="f-last" name="last_name" maxlength="80" required autocomplete="family-name" value="<?= e($user['last_name'] ?? '') ?>"></div>
<div><label for="f-nick">Přezdívka <span class="text-zinc-600">(nepovinné)</span></label><input id="f-nick" name="nickname" maxlength="80" placeholder="např. The Rocket"></div>
<div><label for="f-country">Národnost</label>
<select id="f-country" name="country" required>
<?php foreach ($countries as $code => $name): ?><option value="<?= e($code) ?>"<?= $code === 'CZE' ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
</select></div>
<div><label for="f-age">Věk na začátku sezóny</label><input id="f-age" name="age" type="number" min="14" max="80" value="21" inputmode="numeric"></div>
<div><label for="f-birth">nebo datum narození</label><input id="f-birth" name="birth_date" type="date"></div>
</div>
<div>
<span class="mb-2 block text-xs font-medium text-zinc-400">Dominantní ruka</span>
<div class="seg" role="radiogroup">
<label class="m-0! inline-flex h-8 cursor-pointer items-center rounded-full px-3.5 text-xs has-checked:bg-accent has-checked:text-black"><input class="sr-only" type="radio" name="hand" value="right" checked>Pravák</label>
<label class="m-0! inline-flex h-8 cursor-pointer items-center rounded-full px-3.5 text-xs has-checked:bg-accent has-checked:text-black"><input class="sr-only" type="radio" name="hand" value="left">Levák</label>
</div>
</div>
<div>
<span class="mb-2 block text-xs font-medium text-zinc-400">Avatar</span>
<div class="flex flex-wrap gap-2">
<?php foreach ($avatars as $key => $label): ?>
<label class="m-0! flex cursor-pointer flex-col items-center gap-1.5 rounded-2xl border border-white/[.08] p-2 text-[11px] text-zinc-400 has-checked:border-accent has-checked:text-zinc-100 has-focus-visible:ring-2 has-focus-visible:ring-accent">
<input class="sr-only" type="radio" name="avatar" value="<?= e($key) ?>"<?= $key === 'dart' ? ' checked' : '' ?>>
<?= career_avatar($key, 'AB', $user['avatar_path'] ?? null, 'size-11 text-sm') ?><?= e($label) ?>
</label>
<?php endforeach; ?>
</div>
</div>
</fieldset>

<fieldset class="panel grid gap-5" data-step="1">
<legend class="sr-only">Start kariéry</legend>
<div class="grid gap-4 sm:grid-cols-2">
<div><label for="f-name">Název uložené hry</label><input id="f-name" name="name" maxlength="80" placeholder="Výchozí: jméno hráče"></div>
<div><label for="f-season">Počáteční sezóna</label>
<select id="f-season" name="start_season">
<?php foreach ($seasons as $s): ?><option value="<?= $s ?>"><?= $s ?><?= in_array($s, $referenceSeasons, true) ? ' (kalendář z dat PDC)' : ' (simulovaný kalendář)' ?></option><?php endforeach; ?>
</select></div>
</div>
<div>
<span class="mb-2 block text-xs font-medium text-zinc-400">Odkud začínáš</span>
<div class="grid gap-2 sm:grid-cols-2">
<?php foreach ($levels as $key => $desc): ?>
<label class="m-0! cursor-pointer rounded-2xl border border-white/[.08] p-4 has-checked:border-accent has-checked:bg-accent/[.06] has-focus-visible:ring-2 has-focus-visible:ring-accent">
<input class="sr-only" type="radio" name="start_level" value="<?= e($key) ?>"<?= $key === 'amateur' ? ' checked' : '' ?>>
<strong class="block text-sm text-zinc-100"><?= e(career_label('level', $key)) ?></strong>
<span class="mt-1 block text-xs leading-relaxed text-zinc-400"><?= e($desc) ?></span>
</label>
<?php endforeach; ?>
</div>
</div>
<div class="grid gap-4 sm:grid-cols-2">
<div><label for="f-diff">Obtížnost</label>
<select id="f-diff" name="difficulty"><?php foreach (['easy', 'normal', 'hard', 'legend'] as $d): ?><option value="<?= $d ?>"<?= $d === 'normal' ? ' selected' : '' ?>><?= e(career_label('difficulty', $d)) ?></option><?php endforeach; ?></select></div>
<div><label for="f-type">Typ kariéry</label>
<select id="f-type" name="career_type"><option value="realistic">Realistická</option><option value="sandbox">Volná (sandbox)</option></select></div>
</div>
</fieldset>

<fieldset class="panel grid gap-5" data-step="2">
<legend class="sr-only">Schopnosti</legend>
<div class="grid gap-2">
<?php foreach ($abilities as $key => $desc): ?>
<label class="group m-0! flex cursor-pointer items-start gap-3 rounded-2xl border border-white/[.08] p-4 has-checked:border-accent has-checked:bg-accent/[.06] has-focus-visible:ring-2 has-focus-visible:ring-accent">
<input class="sr-only" type="radio" name="ability_mode" value="<?= e($key) ?>"<?= $key === 'dartiqo_stats' ? ' checked' : '' ?>>
<span class="mt-0.5 grid size-4 shrink-0 place-items-center rounded-full border border-white/25 group-has-checked:border-accent group-has-checked:bg-accent" aria-hidden="true"></span>
<span><strong class="block text-sm text-zinc-100"><?= e(career_label('ability', $key)) ?></strong><span class="mt-1 block text-xs leading-relaxed text-zinc-400"><?= e($desc) ?></span></span>
</label>
<?php endforeach; ?>
</div>
<div class="grid gap-4 sm:grid-cols-3" data-custom hidden>
<div><label for="f-avg">Tříšipkový průměr</label><input id="f-avg" name="custom[three_dart_average]" type="number" min="20" max="115" step="0.1" value="55"></div>
<div><label for="f-f9">Prvních 9</label><input id="f-f9" name="custom[first9_average]" type="number" min="20" max="125" step="0.1" value="60"></div>
<div><label for="f-co">Checkout %</label><input id="f-co" name="custom[checkout_pct]" type="number" min="5" max="60" step="0.1" value="25"></div>
</div>
</fieldset>

<p class="mt-4 hidden rounded-2xl bg-rose-500/10 px-4 py-3 text-sm text-rose-300" data-form-error role="alert"></p>
<div class="mt-6 flex items-center justify-between gap-3">
<button class="btn-ghost" type="button" data-wizard-back>Zpět</button>
<div class="flex gap-2">
<button class="btn-primary" type="button" data-wizard-next>Pokračovat</button>
<button class="btn-primary" type="submit" data-wizard-submit>Vytvořit kariéru</button>
</div>
</div>
</form>
</main>
<script src="<?= e(asset('js/career.js')) ?>" defer></script>
