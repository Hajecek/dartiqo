<?php /** @var array<string, mixed> $d */
$q = $d['queue'];
$m = $d['matches'];
?>
<dl class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
<?= tr_stat('OpenAI dnes', tr_usd($d['today']['cost']), $d['today']['web'] . ' / ' . $d['budget']['web_limit'] . ' web search · limit ' . tr_usd($d['budget']['daily'])) ?>
<?= tr_stat('OpenAI tento měsíc', tr_usd($d['month']['cost']), $d['month_pct'] . ' % z ' . tr_usd($d['budget']['monthly']), $d['month_pct'] >= 80 ? 'text-amber-200' : '') ?>
<?= tr_stat('Fronta', (string) ((int) ($q['QUEUED'] ?? 0) + (int) ($q['RUNNING'] ?? 0)), (int) ($q['DEAD'] ?? 0) . ' DEAD · ' . (int) ($q['SKIPPED'] ?? 0) . ' přeskočeno', (int) ($q['DEAD'] ?? 0) > 0 ? 'text-rose-300' : '') ?>
<?= tr_stat('Ke kontrole', (string) $d['review'], 'rozpory, neznámí hráči, odmítnuté dávky', $d['review'] > 0 ? 'text-amber-200' : '') ?>
<?= tr_stat('Zápasy VERIFIED', (string) (int) ($m['VERIFIED'] ?? 0), (int) ($m['PROVISIONAL'] ?? 0) . ' PROVISIONAL · ' . (int) ($m['CONFLICT'] ?? 0) . ' CONFLICT') ?>
<?= tr_stat('OpenAI klíč', $d['openai'] ? 'nastaven' : 'chybí', $d['openai'] ? 'jen na serveru' : 'Nastavení a klíče', $d['openai'] ? 'text-emerald-300' : 'text-rose-300') ?>
<?= tr_stat('Poslední CRON', $d['last_cron'] ? tr_ago($d['last_cron']['started_at']) : 'nikdy', $d['last_cron'] ? (string) $d['last_cron']['status'] : 'spusť fantasy-cron.php tick', $d['last_cron'] ? '' : 'text-amber-200') ?>
<?= tr_stat('Neaktuální data', (string) count($d['stale']), 'turnaje po vyčerpání rozpočtu nebo chybě', count($d['stale']) > 0 ? 'text-amber-200' : '') ?>
</dl>

<?php if ($d['alerts'] !== []): ?>
<section class="panel mt-4">
<h2 class="text-lg">Upozornění</h2>
<ul class="mt-2 space-y-2 text-sm">
<?php foreach ($d['alerts'] as $al): ?>
<li class="flex items-start justify-between gap-3"><span><?= fa_badge($al['level']) ?> <b class="text-xs"><?= e($al['code']) ?></b> <?= e($al['message']) ?> <span class="text-xs text-zinc-500"><?= e(tr_ago($al['created_at'])) ?></span></span><?= fa_form('ack', tr_hidden(['id' => (int) $al['id']]) . tr_btn('OK', 'btn-ghost h-8!')) ?></li>
<?php endforeach; ?>
</ul>
</section>
<?php endif; ?>

<section class="panel mt-4 overflow-x-auto">
<h2 class="text-lg">Stav zdrojů</h2>
<p class="mt-1 text-xs text-zinc-500">Úspěch = odpověď web searche zdroj citovala. Neúspěch = zdroj byl v rozsahu hledání, ale odpověď ho nepoužila (typicky JS web, který vyhledávač neindexuje) nebo selhalo API.</p>
<table class="mt-3 <?= tr_table_class() ?> min-w-[760px]">
<tr><th>Zdroj</th><th>Úroveň</th><th>Web search</th><th>Dostupnost</th><th>Úspěch / neúspěch</th><th>Poslední úspěch</th><th>Poslední chyba</th></tr>
<?php foreach ($d['sources'] as $s): if ($s['tier'] === 'INTERNAL') { continue; } ?>
<tr><td><b><?= e($s['name']) ?></b><div class="text-[11px] text-zinc-500"><?= e((string) $s['domains']) ?></div></td><td><?= fa_badge($s['tier']) ?></td>
<td><?= (int) $s['is_active'] && (int) $s['search_enabled'] ? fa_badge('ZAPNUTO') : '<span class="text-xs text-zinc-500">vypnuto</span>' ?></td>
<td><?= fa_badge($s['availability']) ?></td><td class="num"><?= (int) $s['success_count'] ?> / <?= (int) $s['failure_count'] ?></td>
<td class="text-xs"><?= e(tr_ago($s['last_success_at'])) ?></td><td class="max-w-[260px] text-[11px] text-zinc-500"><?= e(mb_strimwidth((string) $s['last_error'], 0, 120, '…')) ?></td></tr>
<?php endforeach; ?>
</table>
</section>

<section class="panel mt-4">
<h2 class="text-lg">Běžící a nejbližší turnaje</h2>
<?php if ($d['active'] === []): ?><p class="mt-2 text-sm text-zinc-500">V příštích 7 dnech nic.</p><?php endif; ?>
<ul class="mt-2 space-y-1 text-sm">
<?php foreach ($d['active'] as $t): ?>
<li><a class="text-sky-300 hover:underline" href="<?= e(fa_url('data', ['season' => (int) substr((string) $t['start_date'], 0, 4), 't' => (int) $t['id']])) ?>"><?= e($t['name']) ?></a> · <?= tr_date($t['start_date']) ?> · sync <?= e(tr_ago($t['last_synced_at'])) ?><?= (int) $t['data_stale'] ? ' ' . fa_badge('NEAKTUÁLNÍ') : '' ?></li>
<?php endforeach; ?>
</ul>
</section>
