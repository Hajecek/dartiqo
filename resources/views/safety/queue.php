<?php
/** @var array{items: list<array<string, mixed>>, total: int, page: int, pages: int} $queue @var array<string, mixed> $filters @var list<string> $types @var bool $single */
$allStates = ['UNDER_REVIEW' => 'Ke kontrole', 'APPEALED' => 'Odvolání', 'ERROR' => 'Chyba', 'PENDING' => 'Čeká', 'SCANNING' => 'Kontroluje se', 'REJECTED' => 'Zamítnuto', 'REMOVED' => 'Odstraněno', 'APPROVED' => 'Schváleno'];
$query = ['state' => $filters['states'], 'type' => $filters['type'], 'severity' => $filters['severity']];
?>
<?php if (!$single): ?>
<form method="get" action="<?= e(tsc_url('queue')) ?>" class="panel mt-6 grid gap-4">
<fieldset class="flex flex-wrap gap-x-4 gap-y-2">
<legend class="mb-2 text-xs font-medium text-zinc-400">Stav</legend>
<?php foreach ($allStates as $key => $label): ?>
<label class="m-0! flex items-center gap-2 text-sm text-zinc-300"><input type="checkbox" name="state[]" value="<?= $key ?>"<?= in_array($key, $filters['states'], true) ? ' checked' : '' ?> class="accent-[#faff00]"><?= e($label) ?></label>
<?php endforeach; ?>
</fieldset>
<div class="grid gap-3 sm:grid-cols-[12rem_12rem_auto] sm:items-end">
<label class="m-0!"><span class="mb-1 block">Druh obsahu</span><select name="type"><option value="">vše</option><?php foreach ($types as $t): ?><option value="<?= e($t) ?>"<?= $filters['type'] === $t ? ' selected' : '' ?>><?= e(tsc_type($t)) ?></option><?php endforeach; ?></select></label>
<label class="m-0!"><span class="mb-1 block">Závažnost</span><select name="severity"><option value="">vše</option><?php foreach (['CRITICAL', 'HIGH', 'MEDIUM', 'LOW', 'SAFE'] as $sv): ?><option<?= $filters['severity'] === $sv ? ' selected' : '' ?>><?= $sv ?></option><?php endforeach; ?></select></label>
<div class="flex gap-2"><button class="btn-primary h-10!" type="submit">Filtrovat</button><a class="btn-ghost h-10!" href="<?= e(tsc_url('queue')) ?>">Výchozí</a></div>
</div>
<p class="text-xs text-zinc-500">Řazení: kritické, pak priorita (0 = nejvyšší), pak nejstarší. Výchozí fronta: ke kontrole, odvolání a chyby. Starší verze obsahu se nezobrazují.</p>
</form>
<p class="mt-4 text-sm text-zinc-400">Nalezeno: <strong class="text-zinc-100"><?= (int) $queue['total'] ?></strong></p>
<?php else: ?>
<p class="mt-6"><a class="link-accent" href="<?= e(tsc_url('queue')) ?>"><?= dartiqo_i('back') ?>Celá fronta</a></p>
<?php endif; ?>

<?php if ($queue['items'] === []): ?>
<section class="mt-4"><?= dartiqo_empty_panel($single ? 'Job nenalezen' : 'Fronta je prázdná', $single ? 'Tahle kontrola neexistuje.' : 'Nic s vybranými filtry teď nečeká na moderátora.', 'check') ?></section>
<?php else: ?>
<div class="mt-4 grid gap-4">
<?php foreach ($queue['items'] as $job): ?>
<?php require __DIR__ . '/_job.php'; ?>
<?php endforeach; ?>
</div>
<?= tsc_pager('queue', $query, $queue['page'], $queue['pages']) ?>
<?php endif; ?>
