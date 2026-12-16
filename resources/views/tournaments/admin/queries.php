<?php /** @var list<array<string, mixed>> $queries @var list<array<string, mixed>> $queryStats */ ?>
<section class="panel mt-6">
<h2 class="text-lg">Rotace vyhledávacích dotazů</h2>
<p class="mt-1 text-xs text-zinc-500">Plánovač generuje dotazy pro každý kraj ČR a SR (CZ/SK/EN, STEEL/SOFT). Každý běh vezme nejdéle nespuštěné; vlastní dotazy mají přednost.</p>
<div class="mt-3 flex flex-wrap gap-2"><?php foreach ($queryStats as $q): ?><span class="tile px-3 py-2 text-sm"><?= e($q['channel']) ?>: <b class="num"><?= (int) $q['n'] ?></b> <span class="text-xs text-zinc-500">aktivních <?= (int) $q['active'] ?>, spuštěno <?= (int) $q['ran'] ?></span></span><?php endforeach; ?></div>
<?= tr_form('query_add', '<div class="mt-4 flex flex-wrap items-end gap-2"><label class="m-0! min-w-[300px] flex-1"><span class="mb-1 block text-xs">Nový dotaz</span><input name="query" required maxlength="255" class="h-9!" placeholder="šipkový turnaj Zlín leden"></label>
<label class="m-0!"><span class="mb-1 block text-xs">Kanál</span><select name="channel" class="h-9!"><option value="web">Web</option><option value="facebook">Facebook (veřejné)</option></select></label>
<label class="m-0!"><span class="mb-1 block text-xs">Země</span><select name="country" class="h-9!"><option value="">–</option><option>CZ</option><option>SK</option></select></label>
<label class="m-0!"><span class="mb-1 block text-xs">Priorita</span><input name="priority" type="number" min="1" max="100" value="80" class="h-9! w-20"></label>' . tr_btn('Přidat', 'btn-primary h-9!') . '</div>', 'block') ?>
</section>
<section class="panel mt-4 overflow-x-auto">
<table class="<?= tr_table_class() ?> min-w-[860px]"><tr><th>Dotaz</th><th>Kanál</th><th>Oblast</th><th>Původ</th><th>Běhy</th><th>Nalezeno / nové</th><th>Naposledy</th><th></th></tr>
<?php foreach ($queries as $q): ?>
<tr class="<?= (int) $q['active'] === 1 ? '' : 'opacity-50' ?>"><td><?= e($q['query']) ?></td><td class="text-xs"><?= e($q['channel']) ?></td><td class="text-xs"><?= e(trim(($q['country_code'] ?? '') . ' ' . ($q['region'] ?? '') . ' ' . ($q['city'] ?? ''))) ?></td><td class="text-xs"><?= e($q['origin']) ?></td>
<td class="num"><?= (int) $q['runs'] ?></td><td class="num"><?= (int) $q['results_total'] ?> / <?= (int) $q['new_total'] ?></td><td class="text-xs text-zinc-400"><?= e(tr_ago($q['last_run_at'])) ?></td>
<td><?= tr_form('query_toggle', tr_hidden(['query' => (int) $q['id'], 'on' => (int) $q['active'] === 1 ? '0' : '1']) . tr_btn((int) $q['active'] === 1 ? 'Vypnout' : 'Zapnout', 'btn-ghost h-8!')) ?></td></tr>
<?php endforeach; ?></table>
</section>
