<?php /** @var list<array<string, mixed>> $sources @var array<string, list<array{code: string, rank: int}>> $matrix @var array<string, string> $types @var array<string, array{primary: list<string>, secondary: list<string>}> $plans */
$codes = array_values(array_filter(array_column($sources, 'code'), static fn (string $c): bool => !in_array($c, ['openai_web_search', 'admin_manual', 'test_fixture'], true)));
?>
<section class="panel mt-6 text-sm text-zinc-300">
<h2 class="text-lg">Pravidla</h2>
<ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-zinc-400">
<li><b>Web search</b> prohledává jen zapnuté zdroje; nejdřív primární vrstvu podle matice, sekundární jen jako doplnění nebo nezávislé potvrzení. Blogy, fóra a sociální sítě nejsou v registru, a jejich URL proto nejsou platný zdroj.</li>
<li><b>Feed skupina</b>: weby se stejným datovým feedem (Flashscore, Livesport, Darts24) jsou pro ověření jeden zdroj. <b>Potvrzuje</b> = zdroj se počítá do shody nezávislých zdrojů.</li>
<li><b>Automatizované využití</b> (API, přímé stahování) jde povolit jen se schválenou licencí (ALLOWED). Podmínky užití každého webu musí ověřit člověk – licence u všech zdrojů jsou zatím UNKNOWN.</li>
<li>Doména s <code>www.</code> platí jen pro přesný host (www.pdc.tv ≠ tv.pdc.tv); bez <code>www.</code> zahrnuje subdomény.</li>
</ul>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Zdroje</h2>
<table class="mt-3 <?= tr_table_class() ?> min-w-[1100px]">
<tr><th>Zdroj</th><th>Úroveň / priorita</th><th>Domény / feed</th><th>Přepínače</th><th>Licence</th><th>robots / API</th><th></th></tr>
<?php foreach ($sources as $s): if ($s['tier'] === 'INTERNAL') { continue; } $c = (string) $s['code']; ?>
<tr>
<td colspan="7" class="p-0!">
<?= fa_form('source_update', tr_hidden(['code' => $c]) . '<div class="grid grid-cols-[180px_130px_220px_170px_220px_150px_70px] items-start gap-3 py-2">
<div><b>' . e($s['name']) . '</b><div class="text-[11px] text-zinc-500">' . e($c) . ' · ' . e((string) $s['kind']) . '</div><input name="s[name]" value="' . e((string) $s['name']) . '" class="mt-1 h-8! text-xs" maxlength="120"></div>
<div class="space-y-1"><select name="s[tier]" class="h-8! text-xs"><option' . ($s['tier'] === 'PRIMARY' ? ' selected' : '') . '>PRIMARY</option><option' . ($s['tier'] === 'SECONDARY' ? ' selected' : '') . '>SECONDARY</option></select><input name="s[priority]" type="number" min="0" max="255" value="' . (int) $s['priority'] . '" class="h-8! w-20 text-xs" title="Priorita (nižší = dřív)"></div>
<div class="space-y-1"><input name="s[domains]" value="' . e((string) $s['domains']) . '" class="h-8! text-xs" placeholder="domena.cz, www.domena.cz"><input name="s[feed_group]" value="' . e((string) $s['feed_group']) . '" class="h-8! text-xs" placeholder="feed skupina"></div>
<div class="space-y-1">' . fa_check('is_active', (bool) (int) $s['is_active'], 'aktivní', 's') . fa_check('search_enabled', (bool) (int) $s['search_enabled'], 'web search', 's') . fa_check('corroborates', (bool) (int) $s['corroborates'], 'potvrzuje (nezávislý)', 's') . fa_check('automation_allowed', (bool) (int) $s['automation_allowed'], 'automatizace / API', 's') . '</div>
<div class="space-y-1"><select name="s[license_status]" class="h-8! text-xs">' . implode('', array_map(static fn (string $o): string => '<option' . ($s['license_status'] === $o ? ' selected' : '') . '>' . $o . '</option>', ['UNKNOWN', 'ALLOWED', 'RESTRICTED', 'FORBIDDEN'])) . '</select><textarea name="s[license_notes]" rows="2" class="text-[11px]" maxlength="500">' . e((string) $s['license_notes']) . '</textarea></div>
<div class="text-[11px] text-zinc-500">' . e((string) ($s['robots_status'] ?? '–')) . '<input name="s[api_base_url]" value="' . e((string) $s['api_base_url']) . '" class="mt-1 h-8! text-[11px]" placeholder="https://api…"><div>API: ' . e((string) $s['api_auth']) . '</div></div>
<div>' . tr_btn('Uložit', 'btn-ghost h-8!') . '</div></div>', 'block') ?>
</td></tr>
<?php endforeach; ?>
</table>
</section>

<section class="panel mt-4">
<h2 class="text-lg">Přidat zdroj</h2>
<p class="mt-1 text-xs text-zinc-500">Nový zdroj vznikne jako sekundární a vypnutý pro web search. Zapni ho až po kontrole funkčnosti webu, dostupnosti údajů a podmínek užití.</p>
<?= fa_form('source_add', '<div class="mt-3 flex flex-wrap items-end gap-2">
<label class="m-0!"><span class="mb-1 block text-xs">Kód *</span><input name="code" required pattern="[a-z0-9_]{2,32}" class="h-9! w-32"></label>
<label class="m-0!"><span class="mb-1 block text-xs">Název *</span><input name="name" required maxlength="120" class="h-9!"></label>
<label class="m-0! min-w-[240px] flex-1"><span class="mb-1 block text-xs">Domény *</span><input name="domains" required class="h-9!" placeholder="example.com"></label>
<label class="m-0!"><span class="mb-1 block text-xs">Feed skupina</span><input name="feed_group" class="h-9! w-36"></label>' . tr_btn('Přidat', 'btn-primary h-9!') . '</div>', 'block') ?>
</section>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Matice priorit</h2>
<p class="mt-1 text-xs text-zinc-500">Pořadí 1 = první. Pořadí 0 zdroj z typu údaje odebere. Vpravo je skutečný plán hledání (jen zapnuté zdroje).</p>
<table class="mt-3 <?= tr_table_class() ?> min-w-[900px]">
<tr><th>Typ údaje</th><th>Matice</th><th>Plán: primární → sekundární</th><th>Upravit</th></tr>
<?php foreach ($types as $type => $label): ?>
<tr><td><b><?= e($label) ?></b><div class="text-[11px] text-zinc-500"><?= e($type) ?></div></td>
<td class="text-xs"><?= e(implode(', ', array_map(static fn (array $r): string => $r['rank'] . '. ' . $r['code'], $matrix[$type] ?? []))) ?: '–' ?></td>
<td class="text-xs"><?= e(implode(' → ', $plans[$type]['primary']) ?: '–') ?> <span class="text-zinc-500">|</span> <?= e(implode(' → ', $plans[$type]['secondary']) ?: '–') ?></td>
<td><?= fa_form('priority', tr_hidden(['data_type' => $type]) . '<div class="flex gap-1"><select name="code" class="h-8! text-xs">' . implode('', array_map(static fn (string $c): string => '<option>' . e($c) . '</option>', $codes)) . '</select><input name="rank" type="number" min="0" max="9" value="1" class="h-8! w-14 text-xs">' . tr_btn('OK', 'btn-ghost h-8!') . '</div>') ?></td></tr>
<?php endforeach; ?>
</table>
</section>
