<?php /** @var list<array<string, mixed>> $schedule @var list<array<string, mixed>> $jobs @var list<array<string, mixed>> $tournaments @var array<string, mixed> $estimate @var string $statusFilter @var string $cron_timezone */
$tOptions = '<option value="">– turnaj –</option>' . implode('', array_map(static fn (array $t): string => '<option value="' . (int) $t['id'] . '">' . e($t['season'] . ' · ' . $t['name'] . ' (' . ($t['start_date'] ?? 'TBC') . ')') . '</option>', $tournaments));
?>
<section class="panel mt-6 overflow-x-auto">
<h2 class="text-lg">Plán úloh</h2>
<p class="mt-1 text-xs text-zinc-500">Interval = jak často plánovač úlohu zařadí; denní a týdenní úlohy běží v uvedený čas (<?= e($cron_timezone) ?>); turnajové úlohy se zařadí jen pro turnaje, které právě běží nebo brzy začínají. Události (EVENT) zařazuje engine sám. Úlohy bodování, žebříčků, uzávěrky a cen patří do dalších fází – runner je přeskočí.</p>
<table class="mt-3 <?= tr_table_class() ?> min-w-[900px]">
<tr><th>Úloha</th><th>Spouštění</th><th>OpenAI</th><th>Naposledy</th><th>Interval (min) · priorita · zapnuto</th></tr>
<?php foreach ($schedule as $s): ?>
<tr><td><b><?= e($s['label']) ?></b><div class="text-[11px] text-zinc-500"><?= e($s['job_type']) ?><?= (int) $s['implemented'] ? '' : ' · další fáze' ?></div></td>
<td class="text-xs"><?= $s['trigger_kind'] === 'EVENT' ? 'událost' : ($s['trigger_kind'] === 'DAILY' ? ($s['weekday'] === null ? 'denně' : ['', 'pondělí', 'úterý', 'středa', 'čtvrtek', 'pátek', 'sobota', 'neděle'][(int) $s['weekday']]) . ' ' . substr((string) $s['run_at'], 0, 5) : 'každých ' . (int) $s['interval_minutes'] . ' min') ?></td>
<td class="text-xs"><?= (int) $s['uses_openai'] ? 'placené' : '–' ?></td>
<td class="text-xs"><?= e(tr_ago($s['last_run_at'])) ?> <?= $s['last_status'] ? fa_badge($s['last_status']) : '' ?><div class="text-zinc-500">zařazeno <?= e(tr_ago($s['last_enqueued_at'])) ?></div></td>
<td><?= fa_form('schedule', tr_hidden(['job_type' => $s['job_type']]) . '<div class="flex items-center gap-2"><input name="interval_minutes" type="number" min="5" max="43200" value="' . (int) $s['interval_minutes'] . '" class="h-8! w-24 text-xs"' . ($s['trigger_kind'] !== 'INTERVAL' ? ' disabled' : '') . '><input name="priority" type="number" min="1" max="9" value="' . (int) $s['priority'] . '" class="h-8! w-14 text-xs"><input type="checkbox" name="enabled" value="1"' . ((int) $s['enabled'] ? ' checked' : '') . '>' . tr_btn('OK', 'btn-ghost h-8!') . '</div>') ?></td></tr>
<?php endforeach; ?>
</table>
<p class="mt-3 text-xs text-zinc-400">Odhad měsíčních nákladů plánu: ~<?= (int) $estimate['calls'] ?> volání × <?= tr_usd((float) $estimate['per_call']) ?> ≈ <b><?= tr_usd((float) $estimate['cost']) ?></b> (hrubý odhad z průměrné ceny volání za 30 dní; rozpočet ho stejně ořízne).</p>
</section>

<section class="panel mt-4">
<h2 class="text-lg">Spustit ručně</h2>
<?= fa_form('enqueue', '<div class="mt-3 flex flex-wrap items-end gap-2">
<label class="m-0!"><span class="mb-1 block text-xs">Úloha</span><select name="job_type" class="h-9!">' . implode('', array_map(static fn (array $s): string => (int) $s['implemented'] ? '<option value="' . e($s['job_type']) . '">' . e($s['label']) . '</option>' : '', $schedule)) . '</select></label>
<label class="m-0!"><span class="mb-1 block text-xs">Sezóna (kalendář)</span><input name="season" type="number" min="2020" max="2100" class="h-9! w-24"></label>
<label class="m-0! min-w-[260px]"><span class="mb-1 block text-xs">Turnaj</span><select name="tournament_id" class="h-9!">' . $tOptions . '</select></label>
<label class="m-0!"><span class="mb-1 block text-xs">Žebříček</span><select name="system" class="h-9!"><option value="">–</option>' . implode('', array_map(static fn (string $k): string => '<option>' . e($k) . '</option>', array_keys(\App\Fantasy\Data\Schemas::RANKING_SYSTEMS))) . '</select></label>
<label class="m-0! flex items-center gap-2 text-xs"><input type="checkbox" name="run_now" value="1">spustit hned</label>' . tr_btn('Zařadit', 'btn-primary h-9!') . '</div>', 'block', 'Zařadit úlohu? Sběr přes OpenAI web search je placený (hlídá ho rozpočet).') ?>
</section>

<section class="panel mt-4 overflow-x-auto">
<div class="flex flex-wrap items-center justify-between gap-2">
<h2 class="text-lg">Fronta</h2>
<nav class="flex flex-wrap gap-1 text-xs"><?php foreach (['' => 'vše', 'QUEUED' => 've frontě', 'RUNNING' => 'běží', 'SUCCEEDED' => 'hotovo', 'FAILED' => 'chyba', 'DEAD' => 'DEAD', 'SKIPPED' => 'přeskočeno'] as $k => $l): ?><a class="rounded-full px-2 py-1 <?= $statusFilter === $k ? 'bg-white/15' : 'bg-white/5' ?>" href="<?= e(fa_url('schedule', ['status' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?></nav>
</div>
<table class="mt-3 <?= tr_table_class() ?> min-w-[900px]">
<tr><th>#</th><th>Úloha</th><th>Stav</th><th>Pokusy</th><th>Čas</th><th>Výsledek / chyba</th><th></th></tr>
<?php foreach ($jobs as $j): ?>
<tr><td class="num text-xs"><?= (int) $j['id'] ?></td><td><b class="text-xs"><?= e($j['job_type']) ?></b><div class="text-[11px] text-zinc-500"><?= e($j['scope_key']) ?> · priorita <?= (int) $j['priority'] ?></div></td>
<td><?= fa_badge($j['status']) ?></td><td class="num text-xs"><?= (int) $j['attempts'] ?>/<?= (int) $j['max_attempts'] ?></td>
<td class="text-xs"><?= e(tr_ago($j['created_at'])) ?><div class="text-zinc-500">běh po <?= e((string) $j['run_after']) ?></div></td>
<td class="max-w-[380px] text-[11px] text-zinc-400"><?= e(mb_strimwidth((string) ($j['last_error'] ?: $j['result_json']), 0, 220, '…')) ?></td>
<td><?= in_array($j['status'], ['QUEUED', 'FAILED', 'DEAD', 'SKIPPED'], true) ? fa_form('run', tr_hidden(['job' => (int) $j['id']]) . tr_btn('Spustit', 'btn-ghost h-8!'), 'inline', 'Spustit úlohu teď? Může volat placený OpenAI web search.') : '' ?></td></tr>
<?php endforeach; ?>
</table>
</section>
