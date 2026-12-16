<?php /** @var list<array<string, mixed>> $sources */ ?>
<section class="panel mt-6">
<h2 class="text-lg">Přidat známý zdroj</h2>
<p class="mt-1 text-xs text-zinc-500">Web pořadatele, svazu, kalendář (iCal) nebo RSS. Před prvním skenem se ověří robots.txt, dostupnost a že stránka obsahuje šipkové turnaje. Soukromé Facebook skupiny ani obsah za přihlášením se nepoužívají.</p>
<?= tr_form('source_add', '<div class="mt-3 flex flex-wrap items-end gap-2">
<label class="m-0!"><span class="mb-1 block text-xs">Název</span><input name="name" maxlength="190" class="h-9!"></label>
<label class="m-0! min-w-[280px] flex-1"><span class="mb-1 block text-xs">URL *</span><input name="url" type="url" required class="h-9!"></label>
<label class="m-0!"><span class="mb-1 block text-xs">Typ</span><select name="kind" class="h-9!"><option value="website">Web</option><option value="calendar">Kalendář (iCal)</option><option value="rss">RSS</option><option value="organization">Svaz / organizace</option><option value="facebook_page">Veřejná FB stránka</option></select></label>
<label class="m-0!"><span class="mb-1 block text-xs">Důvěra 0–100</span><input name="trust" type="number" min="0" max="100" value="60" class="h-9! w-24"></label>' . tr_btn('Přidat', 'btn-primary h-9!') . '</div>', 'block') ?>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Zdroje (<?= count($sources) ?>)</h2>
<table class="mt-3 <?= tr_table_class() ?> min-w-[1000px]">
<tr><th>Zdroj</th><th>Typ / provider</th><th>Stav</th><th>Důvěra</th><th>Turnajů</th><th>Kontrola</th><th>Akce</th></tr>
<?php foreach ($sources as $s): ?>
<tr>
<td><b><?= e($s['name']) ?></b><div class="text-xs"><?= tr_link($s['url'], 50) ?></div><?php if ($s['structured_url']): ?><div class="text-[11px] text-zinc-500"><?= e($s['structured_kind']) ?>: <?= tr_link($s['structured_url'], 40) ?></div><?php endif; ?></td>
<td class="text-xs"><?= e($s['source_type']) ?><div class="text-zinc-500"><?= e($s['provider']) ?> · <?= e((string) $s['country_code']) ?> · <?= e((string) $s['discovered_by']) ?></div></td>
<td><?= tr_status((string) $s['status']) ?><?php if ($s['last_error'] || $s['verification_note']): ?><div class="mt-1 max-w-[220px] text-[11px] text-zinc-500"><?= e(mb_strimwidth((string) ($s['last_error'] ?: $s['verification_note']), 0, 140, '…')) ?></div><?php endif; ?></td>
<td><?= tr_form('source_trust', tr_hidden(['source' => (int) $s['id']]) . '<div class="flex gap-1"><input name="trust" type="number" min="0" max="100" value="' . (int) $s['trust'] . '" class="h-8! w-16">' . tr_btn('OK', 'btn-ghost h-8!') . '</div>') ?></td>
<td class="num"><?= (int) $s['tournaments_found'] ?></td>
<td class="text-xs text-zinc-400"><?= e(tr_ago($s['last_checked_at'])) ?><div>úspěch <?= e(tr_ago($s['last_success_at'])) ?></div><?= (int) $s['failures'] > 0 ? '<div class="text-rose-300">' . (int) $s['failures'] . '× chyba</div>' : '' ?></td>
<td class="whitespace-nowrap">
<?= tr_form('source_verify', tr_hidden(['source' => (int) $s['id']]) . tr_btn('Ověřit', 'btn-ghost h-8!')) ?>
<?php if ($s['status'] === 'active'): ?><?= tr_form('source_scan', tr_hidden(['source' => (int) $s['id']]) . tr_btn('Skenovat', 'btn-ghost h-8!')) ?><?= tr_form('source_status', tr_hidden(['source' => (int) $s['id'], 'status' => 'paused']) . tr_btn('Pozastavit', 'btn-ghost h-8!')) ?>
<?php elseif ($s['status'] !== 'blocked'): ?><?= tr_form('source_status', tr_hidden(['source' => (int) $s['id'], 'status' => 'active']) . tr_btn('Aktivovat', 'btn-ghost h-8!')) ?><?php endif; ?>
</td></tr>
<?php endforeach; ?>
</table>
</section>
