<?php
/** @var array<string, mixed> $tournament */
$t = $tournament;
$date = $t['startDate'] !== null ? date('j. n. Y', strtotime($t['startDate'])) . ($t['endDate'] !== null && $t['endDate'] !== $t['startDate'] ? ' – ' . date('j. n. Y', strtotime($t['endDate'])) : '') : 'Termín bude upřesněn';
$time = $t['startTime'] ?? null;
$status = match ($t['status']) { 'cancelled' => 'ZRUŠENO', 'postponed' => 'ODLOŽENO', 'updated' => 'AKTUALIZOVÁNO', default => null };
?>
<main><section class="mx-auto w-full max-w-3xl px-6 md:px-12 pt-36 pb-24">
<span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">TURNAJ · <?= e($t['dartType']) ?><?= $status ? ' · ' . e($status) : '' ?></span>
<h1 class="mt-5"><?= e($t['title']) ?></h1>
<div class="mt-8 grid gap-4 rounded-3xl border border-line bg-surface p-6 md:p-8 text-sm">
<p><b>Termín:</b> <?= e($date) ?> · <?= $time !== null ? e($time) : 'Čas bude upřesněn' ?></p>
<p><b>Místo:</b> <?= e(trim(implode(', ', array_filter([$t['venueName'] ?? null, $t['street'] ?? null, $t['city'] ?? null]))) ?: 'Bude upřesněno') ?></p>
<?php if (($t['entryFee'] ?? null) !== null): ?><p><b>Startovné:</b> <?= e(rtrim(rtrim(number_format((float) $t['entryFee'], 2, ',', ' '), '0'), ',')) ?> <?= e((string) ($t['currency'] ?? '')) ?></p><?php endif; ?>
<?php if (($t['organizer']['name'] ?? '') !== ''): ?><p><b>Pořadatel:</b> <?= e($t['organizer']['name']) ?></p><?php endif; ?>
<?php if (($t['registrationUrl'] ?? null) !== null): ?><p><a class="text-accent hover:underline" href="<?= e($t['registrationUrl']) ?>" rel="noopener noreferrer nofollow" target="_blank">Registrace u pořadatele ↗</a></p><?php endif; ?>
<?php if (($t['sources'] ?? []) !== []): ?><p class="text-muted">Zdroj: <?php foreach ($t['sources'] as $i => $s): ?><?= $i > 0 ? ', ' : '' ?><a class="hover:underline" href="<?= e($s['url']) ?>" rel="noopener noreferrer nofollow" target="_blank"><?= e($s['host']) ?></a><?php endforeach; ?></p><?php endif; ?>
</div>
<p class="mt-6 text-sm text-muted">Údaje sbírá Dartiqo z veřejných zdrojů. Před cestou si je ověř u pořadatele. Turnaj si ulož a sleduj změny v aplikaci Dartiqo.</p>
</section></main>
