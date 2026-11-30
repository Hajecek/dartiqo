<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
$statusClass = static fn (string $s): string => match ($s) { 'completed' => 'text-emerald-300', 'failed' => 'text-rose-300', 'dry_run' => 'text-sky-300', default => 'text-zinc-300' };
$t = $diagnostics['totals'];
?>
<main class="mx-auto w-full max-w-6xl">
<a class="link-accent mb-6" href="<?= e(url('/app/career')) ?>"><?= dartiqo_i('back') ?>Kariéra</a>
<h1>Správa kariéry</h1>
<p class="mt-1 text-sm text-zinc-400">Referenční data PDC, importy a stav uložených her v databázi dartiqo_carreer.</p>

<?php if ($flash): ?>
<p class="mt-5 rounded-2xl px-4 py-3 text-sm <?= $flash['status'] === 'failed' ? 'bg-rose-500/10 text-rose-300' : 'bg-emerald-500/10 text-emerald-300' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>

<section class="mt-6 grid gap-4 lg:grid-cols-12">
<form class="panel grid gap-4 lg:col-span-5" method="post" action="<?= e(url('/app/admin/career/import')) ?>" enctype="multipart/form-data">
<h2 class="text-lg">Import JSON dat</h2>
<p class="text-sm text-zinc-400">Formát dartiqo.pdc/1 (popis v CAREER_ROADMAP.md). Stejný soubor se podruhé nenaimportuje a rozehrané kariéry se nezmění.</p>
<input type="hidden" name="_csrf" value="<?= e(auth()->csrfToken()) ?>">
<div><label for="dataset">Soubor</label><input id="dataset" name="dataset" type="file" accept="application/json,.json" required class="block w-full text-sm text-zinc-300 file:mr-3 file:rounded-full file:border-0 file:bg-white/10 file:px-4 file:py-2 file:text-zinc-100"></div>
<label class="m-0! flex items-center gap-2 text-sm text-zinc-300"><input type="checkbox" name="dry_run" value="1" class="accent-[#faff00]">Jen zkontrolovat, nic neukládat</label>
<button class="btn-primary justify-self-start" type="submit">Importovat</button>
</form>

<div class="panel lg:col-span-7">
<h2 class="text-lg">Referenční data</h2>
<dl class="mt-4 grid grid-cols-2 gap-4 text-sm sm:grid-cols-5 [&_dt]:text-xs [&_dt]:text-zinc-500 [&_dd]:num [&_dd]:text-xl">
<div><dt>Hráči</dt><dd><?= (int) $reference['players'] ?></dd></div>
<div><dt>Bez statistik</dt><dd><?= (int) $reference['players_without_stats'] ?></dd></div>
<div><dt>Turnaje</dt><dd><?= (int) $reference['tournaments'] ?></dd></div>
<div><dt>Tour Cards</dt><dd><?= (int) $reference['tour_cards'] ?></dd></div>
<div><dt>Zdroje</dt><dd><?= (int) $reference['sources'] ?></dd></div>
</dl>
<?php if ($completeness === []): ?>
<p class="mt-5 text-sm text-zinc-400">Zatím žádné turnajové edice. Bez nich kariéry používají simulovaný kalendář.</p>
<?php else: ?>
<table class="mt-5 w-full text-left text-sm [&_td]:py-2 [&_th]:pb-2 [&_th]:text-xs [&_th]:font-medium [&_th]:text-zinc-500">
<thead><tr><th>Sezóna</th><th>Edice</th><th>Ověřené</th><th>Neúplné</th><th>Bez kol</th><th>Bez prize money</th><th>Bez místa</th></tr></thead>
<tbody class="divide-y divide-white/[.06]">
<?php foreach ($completeness as $row): ?>
<tr><td class="num"><?= (int) $row['season'] ?></td><td><?= (int) $row['editions'] ?></td><td><?= (int) $row['verified'] ?></td><td><?= (int) $row['incomplete'] ?></td><td><?= (int) $row['without_rounds'] ?></td><td><?= (int) $row['without_prize'] ?></td><td><?= (int) $row['without_venue'] ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
</div>
</section>

<section class="panel mt-4">
<h2 class="text-lg">Historie importů</h2>
<?php if ($batches === []): ?>
<p class="mt-3 text-sm text-zinc-400">Ještě neproběhl žádný import.</p>
<?php else: ?>
<div class="mt-4 overflow-x-auto">
<table class="w-full min-w-[640px] text-left text-sm [&_td]:py-2 [&_td]:pr-4 [&_th]:pb-2 [&_th]:pr-4 [&_th]:text-xs [&_th]:font-medium [&_th]:text-zinc-500">
<thead><tr><th>#</th><th>Soubor</th><th>Zdroj</th><th>Stav</th><th>Chyby</th><th>Varování</th><th>Spuštěno (UTC)</th></tr></thead>
<tbody class="divide-y divide-white/[.06]">
<?php foreach ($batches as $b): ?>
<tr><td class="num"><?= (int) $b['id'] ?></td><td class="max-w-56 truncate"><?= e($b['file_name']) ?></td><td><?= e($b['source_code'] ?? '–') ?></td><td class="<?= $statusClass((string) $b['status']) ?>"><?= e($b['status']) ?></td><td><?= (int) $b['error_count'] ?></td><td><?= (int) $b['warning_count'] ?></td><td class="text-zinc-400"><?= e($b['started_at']) ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
<?php if ($errors !== []): ?>
<h3 class="mt-6 text-sm font-semibold">Chyby a varování posledního problémového importu</h3>
<ul class="mt-2 grid gap-1 text-xs">
<?php foreach ($errors as $err): ?>
<li><span class="<?= $err['severity'] === 'error' ? 'text-rose-300' : 'text-amber-300' ?>"><?= $err['severity'] === 'error' ? 'Chyba' : 'Varování' ?></span> <code class="text-zinc-400"><?= e($err['path']) ?></code> <?= e($err['message']) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</section>

<section class="mt-4 grid gap-4 lg:grid-cols-12">
<div class="panel lg:col-span-7">
<h2 class="text-lg">Diagnostika uložených her</h2>
<dl class="mt-4 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4 [&_dt]:text-xs [&_dt]:text-zinc-500 [&_dd]:num [&_dd]:text-xl">
<div><dt>Aktivní kariéry</dt><dd><?= $t['active'] ?? 0 ?></dd></div>
<div><dt>Smazané</dt><dd><?= $t['deleted'] ?? 0 ?></dd></div>
<div><dt>Uživatelé</dt><dd><?= $t['users'] ?? 0 ?></dd></div>
<div><dt>Čekají na rozhodnutí</dt><dd><?= $t['awaiting'] ?? 0 ?></dd></div>
</dl>
<?php if ($diagnostics['problems'] === []): ?>
<p class="mt-5 text-sm text-emerald-300">Žádné poškozené uložené hry.</p>
<?php else: ?>
<ul class="mt-5 grid gap-2 text-sm">
<?php foreach ($diagnostics['problems'] as $pr): ?>
<li class="flex gap-3"><code class="shrink-0 text-xs text-zinc-500"><?= e($pr['career']) ?></code><span class="text-xs text-zinc-500">uživatel <?= (int) $pr['user_id'] ?></span><span><?= e($pr['problem']) ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
<div class="panel lg:col-span-5">
<h2 class="text-lg">Schéma databáze</h2>
<ul class="mt-4 grid gap-1 text-sm">
<?php foreach ($migrations as $m): ?>
<li class="flex justify-between gap-3"><code><?= e($m['name']) ?></code><span class="text-xs text-zinc-500"><?= e($m['applied_at']) ?></span></li>
<?php endforeach; ?>
</ul>
<p class="mt-4 text-xs text-zinc-500">Simulace běží synchronně na požadavek hráče (posun času, rozhodnutí), bez úloh na pozadí; herní čas se sám nikdy neposouvá.</p>
</div>
</section>
<section class="panel mt-4" id="rules" aria-labelledby="rules-title">
<h2 class="text-lg" id="rules-title">Pravidla kariérního postupu</h2>
<p class="mt-1 text-sm text-zinc-400">Verzovaná podle sezóny (prázdná sezóna = výchozí). Hodnota je JSON. Platí pro nově zakládané kariéry a další zpracování.</p>
<div class="mt-4 grid gap-2">
<?php foreach ($rules as $r): ?>
<form class="tile grid items-end gap-2 p-3 sm:grid-cols-[12rem_4rem_minmax(0,1fr)_8rem_auto]" method="post" action="<?= e(url('/app/admin/career/rule/' . $r['id'])) ?>">
<input type="hidden" name="_csrf" value="<?= e(auth()->csrfToken()) ?>"><input type="hidden" name="_back" value="#rules">
<span class="text-sm"><code><?= e($r['rule_key']) ?></code><small class="block text-xs text-zinc-500"><?= e((string) $r['notes']) ?></small></span>
<span class="text-xs text-zinc-500"><?= $r['season'] !== null ? (int) $r['season'] : 'vše' ?></span>
<label class="m-0!"><span class="sr-only">Hodnota</span><input name="value" value="<?= e((string) $r['value']) ?>"></label>
<label class="m-0!"><span class="sr-only">Stav</span><select name="verification_status"><?php foreach (['verified', 'unverified', 'incomplete', 'simulated'] as $v): ?><option<?= $r['verification_status'] === $v ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
<input type="hidden" name="notes" value="<?= e((string) $r['notes']) ?>">
<button class="btn-ghost h-10!" type="submit">Uložit</button>
</form>
<?php endforeach; ?>
</div>
<h3 class="mt-6 text-sm font-semibold">Žebříčky</h3>
<div class="mt-2 grid gap-2">
<?php foreach ($rankingRules as $r): ?>
<form class="tile grid items-end gap-2 p-3 sm:grid-cols-[14rem_9rem_4rem_minmax(0,1fr)_7rem_auto]" method="post" action="<?= e(url('/app/admin/career/ranking/' . $r['ranking_system'])) ?>">
<input type="hidden" name="_csrf" value="<?= e(auth()->csrfToken()) ?>"><input type="hidden" name="_back" value="#rules">
<span class="text-sm"><?= e($r['name']) ?><small class="block text-xs text-zinc-500"><?= e($r['verification_status']) ?></small></span>
<select name="window_type" aria-label="Okno"><option value="rolling_years"<?= $r['window_type'] === 'rolling_years' ? ' selected' : '' ?>>klouzavé roky</option><option value="season"<?= $r['window_type'] === 'season' ? ' selected' : '' ?>>sezóna</option></select>
<input name="window_years" type="number" min="1" max="5" value="<?= e((string) ($r['window_years'] ?? '')) ?>" aria-label="Počet let">
<input name="tiers" value="<?= e((string) $r['tiers']) ?>" aria-label="Úrovně turnajů">
<label class="m-0! flex items-center gap-2 text-xs"><input type="checkbox" name="ranking_only" value="1"<?= $r['ranking_only'] ? ' checked' : '' ?>>jen ranking</label>
<button class="btn-ghost h-10!" type="submit">Uložit</button>
</form>
<?php endforeach; ?>
</div>
</section>

<section class="panel mt-4" id="editions" aria-labelledby="editions-title">
<div class="flex flex-wrap items-end justify-between gap-3">
<div><h2 class="text-lg" id="editions-title">Turnaje a prize money</h2><p class="mt-1 text-sm text-zinc-400">Edice sezóny <?= (int) $editionSeason ?>. Prázdná data = hra turnaj umístí na typický termín (označený).</p></div>
<form method="get" action="<?= e(url('/app/admin/career')) ?>" class="flex gap-2"><input name="season" type="number" value="<?= (int) $editionSeason ?>" class="w-28" aria-label="Sezóna"><button class="btn-ghost" type="submit">Zobrazit</button></form>
</div>
<?php if ($editions === []): ?><p class="mt-4 text-sm text-zinc-400">Pro tuto sezónu nejsou importované žádné edice.</p><?php endif; ?>
<div class="mt-4 grid gap-2">
<?php foreach ($editions as $ed): ?>
<form class="tile grid items-end gap-2 p-3 lg:grid-cols-[minmax(0,1fr)_9rem_9rem_8rem_6rem_8rem_auto]" method="post" action="<?= e(url('/app/admin/career/edition/' . $ed['id'])) ?>">
<input type="hidden" name="_csrf" value="<?= e(auth()->csrfToken()) ?>"><input type="hidden" name="_back" value="?season=<?= (int) $editionSeason ?>#editions">
<span class="min-w-0 text-sm"><strong class="block truncate"><?= e($ed['name']) ?></strong><small class="text-xs text-zinc-500"><?= e($ed['category']) ?>, datum: <?= e((string) ($ed['date_status'] ?? '–')) ?></small></span>
<input name="start_date" type="date" value="<?= e((string) $ed['start_date']) ?>" aria-label="Začátek">
<input name="end_date" type="date" value="<?= e((string) $ed['end_date']) ?>" aria-label="Konec">
<input name="prize_fund" type="number" step="1" value="<?= e((string) ($ed['prize_fund'] ?? '')) ?>" placeholder="prize fund" aria-label="Prize fund">
<input name="field_size" type="number" value="<?= e((string) ($ed['field_size'] ?? '')) ?>" placeholder="pole" aria-label="Velikost pole">
<select name="verification_status" aria-label="Ověření"><?php foreach (['verified', 'unverified', 'incomplete'] as $v): ?><option<?= $ed['verification_status'] === $v ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
<button class="btn-ghost h-10!" type="submit">Uložit</button>
</form>
<?php endforeach; ?>
</div>
</section>

<section class="panel mt-4" id="players" aria-labelledby="players-title">
<div class="flex flex-wrap items-end justify-between gap-3">
<div><h2 class="text-lg" id="players-title">Hráči (referenční data)</h2><p class="mt-1 text-sm text-zinc-400">Prvních 40 výsledků hledání.</p></div>
<form method="get" action="<?= e(url('/app/admin/career')) ?>" class="flex gap-2"><input name="player" value="<?= e($playerSearch) ?>" placeholder="Jméno hráče" aria-label="Hledat hráče"><button class="btn-ghost" type="submit">Hledat</button></form>
</div>
<div class="mt-4 grid gap-2">
<?php foreach ($players as $pl): ?>
<form class="tile grid items-end gap-2 p-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_5rem_9rem_7rem_auto]" method="post" action="<?= e(url('/app/admin/career/player/' . $pl['id'])) ?>">
<input type="hidden" name="_csrf" value="<?= e(auth()->csrfToken()) ?>"><input type="hidden" name="_back" value="?player=<?= e(rawurlencode($playerSearch)) ?>#players">
<input name="first_name" value="<?= e($pl['first_name']) ?>" aria-label="Jméno">
<input name="last_name" value="<?= e($pl['last_name']) ?>" aria-label="Příjmení">
<input name="country_code" value="<?= e((string) $pl['country_code']) ?>" maxlength="3" aria-label="Země">
<input name="birth_date" type="date" value="<?= e((string) $pl['birth_date']) ?>" aria-label="Datum narození">
<select name="hand" aria-label="Ruka"><option value="">–</option><option value="right"<?= $pl['hand'] === 'right' ? ' selected' : '' ?>>pravák</option><option value="left"<?= $pl['hand'] === 'left' ? ' selected' : '' ?>>levák</option></select>
<button class="btn-ghost h-10!" type="submit">Uložit</button>
</form>
<?php endforeach; ?>
</div>
</section>
</main>
