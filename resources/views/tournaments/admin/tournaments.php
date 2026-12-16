<?php
/** @var array<string, mixed> $filters @var array{items: list<array<string, mixed>>, total: int, page: int, pages: int} $list */
$f = $filters;
$statuses = ['' => 'Všechny stavy', 'visible' => 'Viditelné hráčům', 'pending_review' => 'Ke kontrole', 'published' => 'Publikované', 'updated' => 'Aktualizované',
    'postponed' => 'Odložené', 'cancelled' => 'Zrušené', 'rejected' => 'Zamítnuté', 'archived' => 'Archiv', 'processing' => 'Zpracovává se'];
$q = array_diff_key($f, ['page' => 1]);
?>
<section class="mt-6 flex flex-wrap items-end justify-between gap-3">
<form method="get" class="flex flex-wrap items-end gap-2" action="<?= e(tr_url('tournaments')) ?>">
<label class="m-0!"><span class="mb-1 block text-xs">Hledat (název, město, místo, URL, #id)</span><input name="q" value="<?= e($f['q']) ?>" maxlength="120"></label>
<label class="m-0!"><span class="mb-1 block text-xs">Stav</span><select name="status"><?php foreach ($statuses as $k => $v): ?><option value="<?= e($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
<label class="m-0!"><span class="mb-1 block text-xs">Typ</span><select name="type"><option value="">Vše</option><?php foreach (['STEEL', 'SOFT', 'BOTH', 'UNKNOWN'] as $t): ?><option<?= $f['type'] === $t ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></label>
<label class="m-0!"><span class="mb-1 block text-xs">Země</span><select name="country"><option value="">Vše</option><?php foreach (['CZ', 'SK'] as $c): ?><option<?= $f['country'] === $c ? ' selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></label>
<label class="m-0!"><span class="mb-1 block text-xs">Termín</span><select name="when"><option value="">Vše</option><option value="upcoming"<?= $f['when'] === 'upcoming' ? ' selected' : '' ?>>Nadcházející</option><option value="past"<?= $f['when'] === 'past' ? ' selected' : '' ?>>Proběhlé</option></select></label>
<label class="m-0!"><span class="mb-1 block text-xs">Řazení</span><select name="sort"><option value="">Podle data</option><option value="new"<?= $f['sort'] === 'new' ? ' selected' : '' ?>>Nejnovější</option></select></label>
<label class="m-0! flex items-center gap-2 text-xs"><input type="checkbox" name="conflict" value="1"<?= $f['conflict'] === '1' ? ' checked' : '' ?>>Jen konflikty</label>
<label class="m-0! flex items-center gap-2 text-xs"><input type="checkbox" name="test" value="1"<?= $f['test'] === '1' ? ' checked' : '' ?>>I testovací</label>
<button class="btn-primary h-10!" type="submit">Filtrovat</button>
</form>
<div class="flex flex-wrap gap-2">
<a class="btn-ghost h-9!" href="<?= e(url('/app/admin/tournaments/new')) ?>">+ Přidat turnaj</a>
<a class="btn-ghost h-9!" href="<?= e(url('/app/admin/tournaments/export') . '?' . http_build_query(['format' => 'csv'] + array_filter($q))) ?>">Export CSV</a>
<a class="btn-ghost h-9!" href="<?= e(url('/app/admin/tournaments/export') . '?' . http_build_query(['format' => 'json'] + array_filter($q))) ?>">Export JSON</a>
</div>
</section>

<p class="mt-4 text-xs text-zinc-500"><?= (int) $list['total'] ?> turnajů</p>
<div class="panel mt-2 overflow-x-auto">
<table class="<?= tr_table_class() ?> min-w-[900px]">
<tr><th>#</th><th>Turnaj</th><th>Termín</th><th>Místo</th><th>Typ</th><th>Stav</th><th>Zdroje</th><th>Důvěra</th></tr>
<?php foreach ($list['items'] as $t): ?>
<tr>
<td class="num text-zinc-500"><?= (int) $t['id'] ?></td>
<td><a class="font-semibold hover:underline" href="<?= e(url('/app/admin/tournaments/t/' . (int) $t['id'])) ?>"><?= e($t['title']) ?></a><?= (int) $t['is_test'] === 1 ? ' <span class="text-[11px] text-amber-200">TEST</span>' : '' ?>
<?php if ($t['verification_status'] === 'conflict'): ?> <span class="text-[11px] text-rose-300">konflikt</span><?php endif; ?>
<?php if ($t['status_reason']): ?><div class="text-[11px] text-zinc-500"><?= e($t['status_reason']) ?></div><?php endif; ?></td>
<td class="whitespace-nowrap"><?= tr_date($t['start_date'], $t['start_time']) ?></td>
<td><?= e(trim(($t['city'] ?? '') . ($t['venue_name'] ? ' · ' . $t['venue_name'] : ''), ' ·')) ?: '<span class="text-zinc-500">–</span>' ?> <span class="text-[11px] text-zinc-500"><?= e((string) $t['country_code']) ?></span></td>
<td><?= tr_type((string) $t['dart_type']) ?></td>
<td><?= tr_status((string) $t['status']) ?></td>
<td class="num"><?= (int) $t['link_count'] ?></td>
<td class="num text-xs"><?= (int) $t['source_trust'] ?> / <?= $t['ai_confidence'] !== null ? number_format((float) $t['ai_confidence'], 2) : '–' ?></td>
</tr>
<?php endforeach; ?>
</table>
<?php if ($list['items'] === []): ?><p class="py-6 text-center text-sm text-zinc-500">Žádné turnaje neodpovídají filtru.</p><?php endif; ?>
</div>
<?php if ($list['pages'] > 1): ?>
<nav class="mt-5 flex items-center justify-between gap-3 text-sm" aria-label="Stránkování">
<?= $list['page'] > 1 ? '<a class="btn-ghost h-9!" href="' . e(tr_url('tournaments', ['page' => $list['page'] - 1] + $q)) . '">Předchozí</a>' : '<span></span>' ?>
<span class="text-xs text-zinc-500">Strana <?= (int) $list['page'] ?> z <?= (int) $list['pages'] ?></span>
<?= $list['page'] < $list['pages'] ? '<a class="btn-ghost h-9!" href="' . e(tr_url('tournaments', ['page' => $list['page'] + 1] + $q)) . '">Další</a>' : '<span></span>' ?>
</nav>
<?php endif; ?>
