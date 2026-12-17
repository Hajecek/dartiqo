<?php /** @var list<array<string, mixed>> $transfersList */ ?>
<table class="mt-3 <?= tr_table_class() ?> min-w-[860px]">
<tr><th>Kdy</th><th>Klub</th><th>Druh</th><th>Prodej</th><th>Nákup</th><th>Zisk</th><th>Penalizace</th><th>Hotovost</th></tr>
<?php foreach ($transfersList as $t): ?>
<tr><td class="text-xs"><?= e(tr_ago($t['created_at'])) ?><div class="text-[11px] text-zinc-500"><?= e((string) $t['gameweek_name']) ?></div></td>
<td><a class="text-sky-300 hover:underline" href="<?= e(fa_url('clubs', ['id' => (int) $t['club_id']])) ?>"><?= e($t['club_name']) ?></a></td>
<td><?= fa_badge($t['kind']) ?><?= $t['mandatory_reason'] ? '<div class="text-[11px] text-zinc-500">' . e($t['mandatory_reason']) . '</div>' : '' ?><?= $t['status'] === 'REVERSED' ? ' ' . fa_badge('REVERSED') : '' ?></td>
<td class="text-xs"><?= $t['sold_name'] ? e($t['sold_name']) . ' · ' . fa_money($t['sold_price']) : '–' ?></td>
<td class="text-xs"><?= $t['bought_name'] ? e($t['bought_name']) . ' · ' . fa_money($t['bought_price']) : '–' ?></td>
<td class="num text-xs"><?= $t['realized_profit'] !== null ? fa_money($t['realized_profit']) : '–' ?></td>
<td class="num text-xs"><?= (float) $t['penalty_points'] > 0 ? '−' . e((string) $t['penalty_points']) : '–' ?></td>
<td class="num text-xs"><?= fa_money($t['cash_before']) ?> → <?= fa_money($t['cash_after']) ?></td></tr>
<?php endforeach; ?>
<?php if ($transfersList === []): ?><tr><td colspan="8" class="text-zinc-500">Žádné přestupy.</td></tr><?php endif; ?>
</table>
