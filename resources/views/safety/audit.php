<?php
/** @var array{items: list<array<string, mixed>>, total: int, page: int, pages: int, actions: list<string>, types: list<string>} $audit @var array<string, mixed> $filters */
$query = array_diff_key($filters, ['page' => 1]);
$subjectLink = static function (array $row): string {
    $meta = json_decode((string) ($row['meta'] ?? ''), true);
    $id = e((string) $row['subject_id']);
    if ($row['subject_type'] === 'user') {
        return '<a class="hover:text-accent" href="' . e(tsc_url('audit', ['subject_type' => 'user', 'subject_id' => $row['subject_id']])) . '">hráč #' . $id . '</a>';
    }

    return '<code class="text-xs">' . e((string) $row['subject_type']) . '</code> <span class="text-xs text-zinc-400">' . $id . '</span>'
        . (is_array($meta) && isset($meta['job_id']) ? ' <span class="text-[11px] text-zinc-500">job ' . (int) $meta['job_id'] . '</span>' : '');
};
?>
<form method="get" action="<?= e(tsc_url('audit')) ?>" class="panel mt-6 grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_10rem_minmax(0,1fr)_auto] sm:items-end">
<label class="m-0!"><span class="mb-1 block">Kdo (username, id, „system“)</span><input name="actor" value="<?= e((string) $filters['actor']) ?>" maxlength="60"></label>
<label class="m-0!"><span class="mb-1 block">Akce (začíná na)</span><input name="action" value="<?= e((string) $filters['action']) ?>" list="audit-actions" maxlength="48" placeholder="např. job., strike."><datalist id="audit-actions"><?php foreach ($audit['actions'] as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?></datalist></label>
<label class="m-0!"><span class="mb-1 block">Předmět</span><select name="subject_type"><option value="">vše</option><?php foreach ($audit['types'] as $t): ?><option<?= $filters['subject_type'] === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label>
<label class="m-0!"><span class="mb-1 block">ID předmětu</span><input name="subject_id" value="<?= e((string) $filters['subject_id']) ?>" maxlength="64"></label>
<div class="flex gap-2"><button class="btn-primary h-12!" type="submit">Filtrovat</button><a class="btn-ghost h-12!" href="<?= e(tsc_url('audit')) ?>">Zrušit</a></div>
</form>

<section class="panel mt-4">
<p class="text-sm text-zinc-400">Záznamů: <strong class="text-zinc-100"><?= (int) $audit['total'] ?></strong></p>
<?php if ($audit['items'] === []): ?>
<p class="mt-3 text-sm text-zinc-400">Žádné záznamy.</p>
<?php else: ?>
<div class="mt-3 overflow-x-auto">
<table class="w-full min-w-[860px] text-left text-sm [&_td]:py-2 [&_td]:pr-3 [&_td]:align-top [&_th]:pb-2 [&_th]:pr-3 [&_th]:text-xs [&_th]:font-medium [&_th]:text-zinc-500">
<thead><tr><th>Kdy</th><th>Kdo</th><th>Akce</th><th>Předmět</th><th>Změna</th><th>Důvod</th></tr></thead>
<tbody class="divide-y divide-white/[.06]">
<?php foreach ($audit['items'] as $row): ?>
<tr>
<td class="whitespace-nowrap text-xs"><?= tsc_time((string) $row['created_at']) ?></td>
<td class="text-xs"><?= $row['actor_id'] === null ? '<span class="text-zinc-500">systém</span>' : tsc_user($row['actor'], (int) $row['actor_id']) ?></td>
<td><code class="text-xs <?= str_starts_with((string) $row['action'], 'critical.') ? 'text-rose-300' : '' ?>"><?= e((string) $row['action']) ?></code></td>
<td><?= $subjectLink($row) ?></td>
<td class="max-w-72 text-xs break-words"><?= $row['old_value'] !== null ? '<span class="text-zinc-500">' . e((string) $row['old_value']) . '</span> → ' : '' ?><?= e((string) ($row['new_value'] ?? '')) ?></td>
<td class="max-w-64 text-xs break-words text-zinc-400"><?= e((string) ($row['reason'] ?? '')) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?= tsc_pager('audit', $query, $audit['page'], $audit['pages']) ?>
<?php endif; ?>
</section>
