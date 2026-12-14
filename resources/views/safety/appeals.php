<?php
/** @var list<array<string, mixed>> $appeals @var string $status */
$labels = ['pending' => 'Čekají', 'overturned' => 'Uznané', 'upheld' => 'Zamítnuté'];
?>
<section class="mt-6 flex flex-wrap items-center justify-between gap-3">
<p class="text-sm text-zinc-400">Uznání odvolání zveřejní obsah a zruší související strike i sankci. Potvrzení vrátí obsah do původního rozhodnutí.</p>
<nav class="seg" aria-label="Stav odvolání">
<?php foreach ($labels as $key => $label): ?><a class="<?= $key === $status ? 'active' : '' ?>" href="<?= e(tsc_url('appeals', ['status' => $key])) ?>"><?= e($label) ?></a><?php endforeach; ?>
</nav>
</section>

<?php if ($appeals === []): ?>
<section class="mt-4"><?= dartiqo_empty_panel('Žádná odvolání', $status === 'pending' ? 'Nikdo teď nečeká na rozhodnutí o odvolání.' : 'V tomto výběru nejsou žádná odvolání.', 'check') ?></section>
<?php else: ?>
<div class="mt-4 grid gap-4">
<?php foreach ($appeals as $a): ?>
<section class="grid gap-3 scroll-mt-6" id="appeal-<?= (int) $a['id'] ?>">
<div class="panel">
<header class="flex flex-wrap items-start justify-between gap-3">
<div>
<p class="flex flex-wrap items-center gap-2"><strong><?= $a['job_id'] !== null ? 'Odvolání proti rozhodnutí o obsahu' : 'Odvolání proti sankci' ?></strong>
<span class="chip bg-white/10 text-zinc-300">původně <?= e((string) ($a['previous_state'] ?? '–')) ?></span></p>
<p class="mt-1 text-xs text-zinc-500"><?= tsc_user($a['user'], (int) $a['user_id']) ?> · podáno <?= tsc_time((string) $a['created_at']) ?><?php if ($a['restriction'] !== null): ?> · sankce <?= e(tsc_restriction((string) $a['restriction']['type'])) ?> (<?= e((string) $a['restriction']['status']) ?>), důvod: <?= e((string) $a['restriction']['reason']) ?><?php endif; ?></p>
</div>
<?php if ($a['status'] !== 'pending'): ?><p class="text-xs text-zinc-400"><?= $a['status'] === 'overturned' ? 'Uznáno' : 'Zamítnuto' ?> <?= tsc_time($a['resolved_at']) ?> · <?= tsc_user($a['reviewer'], (int) $a['reviewer_id']) ?></p><?php endif; ?>
</header>
<blockquote class="tile mt-3 p-3 text-sm whitespace-pre-line"><?= e((string) $a['statement']) ?></blockquote>
<?php if ($a['resolution_note']): ?><p class="mt-2 text-xs text-zinc-400">Odůvodnění: <?= e((string) $a['resolution_note']) ?></p><?php endif; ?>
<?php if ($a['status'] === 'pending'): ?>
<form method="post" action="<?= e(url('/app/admin/safety/appeals/' . (int) $a['id'])) ?>" class="mt-4 grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-end">
<?= tsc_csrf('/app/admin/safety/appeals') ?>
<label class="m-0!"><span class="mb-1 block">Odůvodnění (povinné, uloží se k rozhodnutí)</span><input name="note" required minlength="3" maxlength="500"></label>
<button class="btn-ghost h-10!" name="decision" value="uphold" type="submit">Potvrdit původní rozhodnutí</button>
<button class="btn-primary h-10!" name="decision" value="overturn" type="submit">Uznat odvolání</button>
</form>
<?php endif; ?>
</div>
<?php if ($a['job'] !== null): $job = $a['job']; $withActions = false; require __DIR__ . '/_job.php'; $withActions = true; endif; ?>
</section>
<?php endforeach; ?>
</div>
<?php endif; ?>
