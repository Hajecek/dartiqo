<?php /** @var list<array<string, mixed>> $rows @var array<string, mixed> $filters */
$q = static fn (array $over): array => array_merge(['actor' => $filters['actor'] ?? '', 'action' => $filters['action'] ?? '', 'entity' => $filters['entity'] ?? '', 'entity_id' => $filters['entity_id'] ?? ''], $over);
?>
<section class="panel mt-6 overflow-x-auto">
<div class="flex flex-wrap items-end justify-between gap-3">
<h2 class="text-lg">Audit (<?= (int) $total ?>)</h2>
<form method="get" action="<?= e(fa_url('audit')) ?>" class="flex flex-wrap gap-1">
<select name="actor" class="w-auto! h-8! text-xs"><option value="">Kdokoli</option><?php foreach (['ADMIN', 'SYSTEM', 'USER'] as $a): ?><option<?= ($filters['actor'] ?? '') === $a ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select>
<input name="action" value="<?= e((string) ($filters['action'] ?? '')) ?>" placeholder="Akce (prefix, např. gameweek.)" class="h-8! w-52 text-xs">
<select name="entity" class="w-auto! h-8! text-xs"><option value="">Všechny entity</option><?php foreach ($entities as $en): ?><option<?= ($filters['entity'] ?? '') === $en ? ' selected' : '' ?>><?= e($en) ?></option><?php endforeach; ?></select>
<input name="entity_id" value="<?= e((string) ($filters['entity_id'] ?? '')) ?>" placeholder="ID" class="h-8! w-20 text-xs">
<button class="btn-ghost h-8!">Filtrovat</button>
</form>
</div>
<table class="mt-3 <?= tr_table_class() ?> min-w-[980px]">
<tr><th>Kdy (UTC)</th><th>Kdo</th><th>Akce</th><th>Entita</th><th>Důvod</th><th>Změna</th></tr>
<?php foreach ($rows as $r): ?>
<tr><td class="text-xs"><?= e($r['created_at']) ?></td><td><?= fa_badge($r['actor_type']) ?><?= $r['actor_user_id'] ? ' <span class="text-xs">#' . (int) $r['actor_user_id'] . '</span>' : '' ?></td>
<td><code class="text-xs"><?= e($r['action']) ?></code></td><td class="text-xs"><?= e($r['entity_type']) ?><?= $r['entity_id'] ? ' #' . (int) $r['entity_id'] : '' ?></td>
<td class="max-w-[260px] text-xs text-zinc-300"><?= e((string) $r['reason']) ?></td>
<td><?php if ($r['before_json'] !== null || $r['after_json'] !== null): ?><details><summary class="cursor-pointer text-xs text-sky-300">před / po</summary><div class="grid gap-2 md:grid-cols-2"><?= fa_json(json_decode((string) $r['before_json'], true)) ?><?= fa_json(json_decode((string) $r['after_json'], true)) ?></div></details><?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="6" class="text-zinc-500">Nic.</td></tr><?php endif; ?>
</table>
<div class="mt-3 flex items-center gap-2 text-xs">
<?php if ($page > 1): ?><a class="btn-ghost h-8!" href="<?= e(fa_url('audit', $q(['page' => $page - 1]))) ?>">← Novější</a><?php endif; ?>
<span class="text-zinc-500">strana <?= (int) $page ?> / <?= (int) $pages ?></span>
<?php if ($page < $pages): ?><a class="btn-ghost h-8!" href="<?= e(fa_url('audit', $q(['page' => $page + 1]))) ?>">Starší →</a><?php endif; ?>
</div>
</section>
