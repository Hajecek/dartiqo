<?php
/** @var array{groups: list<array<string, mixed>>, total: int, page: int, pages: int} $reports @var string $status */
$labels = ['open' => 'Otevřené', 'closed' => 'Uzavřené', 'all' => 'Vše'];
$statusLabel = ['open' => 'otevřený', 'reviewing' => 'v kontrole', 'actioned' => 'opodstatněný', 'dismissed' => 'neopodstatněný'];
?>
<section class="mt-6 flex flex-wrap items-center justify-between gap-3">
<p class="text-sm text-zinc-400">Reporty seskupené podle obsahu, seřazené podle součtu vah. Totožnost nahlašujících vidí jen administrátoři tady.</p>
<nav class="seg" aria-label="Stav reportů">
<?php foreach ($labels as $key => $label): ?><a class="<?= $key === $status ? 'active' : '' ?>" href="<?= e(tsc_url('reports', ['status' => $key])) ?>"><?= e($label) ?></a><?php endforeach; ?>
</nav>
</section>

<?php if ($reports['groups'] === []): ?>
<section class="mt-4"><?= dartiqo_empty_panel('Žádné reporty', $status === 'open' ? 'Teď není nic nahlášeného k vyřízení.' : 'V tomto výběru nejsou žádné reporty.', 'flag') ?></section>
<?php else: ?>
<div class="mt-4 grid gap-3">
<?php foreach ($reports['groups'] as $g): $job = $g['job']; $open = str_contains((string) $g['statuses'], 'open') || str_contains((string) $g['statuses'], 'reviewing'); ?>
<article class="panel scroll-mt-6" id="r-<?= e(md5($g['content_type'] . '|' . $g['content_id'])) ?>">
<header class="flex flex-wrap items-start justify-between gap-3">
<div>
<p class="flex flex-wrap items-center gap-2"><strong><?= e(tsc_type((string) $g['content_type'])) ?></strong>
<span class="chip bg-white/10 text-zinc-300"><?= (int) $g['reports'] ?> reportů</span>
<span class="chip bg-amber-500/15 text-amber-200">váha <?= e(number_format((float) $g['weight'], 2, ',', '')) ?></span>
<?php if ($job !== null): ?><?= tsc_state((string) $job['state']) ?><?php endif; ?></p>
<p class="mt-1 text-xs text-zinc-500">Autor obsahu: <?= tsc_user($g['target'], (int) $g['target_user_id']) ?> · první <?= tsc_time((string) $g['first_at']) ?> · poslední <?= tsc_time((string) $g['last_at']) ?> · <code><?= e((string) $g['content_id']) ?></code></p>
</div>
<?php if ($job !== null): ?><a class="btn-ghost h-9!" href="<?= e(tsc_url('queue', ['job' => $job['public_id']])) ?>">Otevřít kontrolu<?= dartiqo_i('arrow') ?></a><?php endif; ?>
</header>
<p class="mt-3 flex flex-wrap gap-2 text-xs">
<?php foreach ($g['reasons'] as $reason => $n): ?><span class="chip bg-white/[.06] text-zinc-300"><?= e(tsc_report_reason((string) $reason)) ?> × <?= (int) $n ?></span><?php endforeach; ?>
</p>
<details class="mt-3">
<summary class="cursor-pointer text-xs font-semibold text-zinc-400">Nahlašující a poznámky</summary>
<div class="mt-2 overflow-x-auto">
<table class="w-full min-w-[560px] text-left text-xs [&_td]:py-1.5 [&_td]:pr-3 [&_th]:pb-1.5 [&_th]:pr-3 [&_th]:font-medium [&_th]:text-zinc-500">
<thead><tr><th>Kdo</th><th>Důvod</th><th>Váha</th><th>Stav</th><th>Kdy</th><th>Poznámka</th></tr></thead>
<tbody class="divide-y divide-white/[.06]">
<?php foreach ($g['items'] as $item): ?>
<tr><td><?= tsc_user($item['reporter'], (int) $item['reporter_id']) ?></td><td><?= e(tsc_report_reason((string) $item['reason'])) ?></td><td><?= e(number_format((float) $item['weight'], 2, ',', '')) ?></td><td><?= e($statusLabel[(string) $item['status']] ?? (string) $item['status']) ?></td><td><?= tsc_time((string) $item['created_at']) ?></td><td class="max-w-72 break-words"><?= e((string) $item['note']) ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</details>
<?php if ($open): ?>
<form method="post" action="<?= e(url('/app/admin/safety/reports/resolve')) ?>" class="mt-4 grid gap-2 border-t border-white/[.06] pt-4 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-end">
<?= tsc_csrf(tsc_here()) ?>
<input type="hidden" name="content_type" value="<?= e((string) $g['content_type']) ?>"><input type="hidden" name="content_id" value="<?= e((string) $g['content_id']) ?>">
<label class="m-0!"><span class="mb-1 block">Poznámka k rozhodnutí</span><input name="note" maxlength="500"></label>
<button class="btn-ghost h-10!" name="outcome" value="dismissed" type="submit">Neopodstatněné</button>
<button class="btn-primary h-10!" name="outcome" value="actioned" type="submit">Opodstatněné</button>
<?php if ($job !== null && in_array($job['state'], ['UNDER_REVIEW', 'APPEALED'], true)): ?>
<p class="text-[11px] text-zinc-500 sm:col-span-3">Obsah čeká na kontrolu: „Opodstatněné“ ho odstraní, „Neopodstatněné“ ho ponechá zveřejněný. <label class="m-0! inline-flex items-center gap-1.5 text-[11px]"><input type="checkbox" name="strike" value="1" class="accent-[#faff00]">přidat autorovi strike</label></p>
<?php else: ?>
<p class="text-[11px] text-zinc-500 sm:col-span-3">Uzavře jen reporty. Zásah do obsahu udělej v kontrole obsahu (tlačítko nahoře).</p>
<?php endif; ?>
</form>
<?php endif; ?>
</article>
<?php endforeach; ?>
</div>
<?= tsc_pager('reports', ['status' => $status], $reports['page'], $reports['pages']) ?>
<?php endif; ?>
