<?php /** @var array<string, mixed> $d */
$season = $d['season'];
$cur = $d['current'];
$gw = $d['gameweeks'];
$open = (int) ($gw['OPEN'] ?? 0);
$m = $d['matches'];
$cron = $d['cron'];
$ai = $d['openai'];
$maxBucket = max([1, ...array_column($d['budget_distribution'], 'count')]);
?>
<?php if (!$d['game_open']): ?>
<p class="mt-5 rounded-2xl bg-amber-500/10 px-4 py-3 text-sm text-amber-200">Fantasy je pro hráče zavřená (nastavení <code>game_open</code>). Administrace funguje, aplikace zobrazí „brzy“.</p>
<?php endif; ?>
<dl class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
<?= tr_stat('Manažeři', (string) $d['managers'], $d['club_seasons'] . ' klubů v sezóně') ?>
<?= tr_stat('Aktivní kluby', (string) $d['active_clubs'], 'platná sestava v posledních 3 kolech') ?>
<?= tr_stat('Sezóna', $season ? (string) $season['code'] : 'žádná', $season ? $season['name'] . ' · ' . $season['status'] : 'založ v Sezónách', $season ? '' : 'text-amber-200') ?>
<?= tr_stat('Aktuální kolo', $cur ? '#' . (int) $cur['sequence'] : '–', $cur ? $cur['name'] . ' · ' . $cur['status'] : 'žádné kolo') ?>
<?= tr_stat('Otevřená kola', (string) $open, (int) ($gw['SUSPENDED'] ?? 0) . ' pozastavených · ' . (int) ($gw['COMPLETED'] ?? 0) . ' uzavřených', (int) ($gw['SUSPENDED'] ?? 0) > 0 ? 'text-amber-200' : '') ?>
<?= tr_stat('Odehrané zápasy', (string) $m['finished'], $m['verified'] . ' ověřených · ' . $m['unverified'] . ' neověřených', $m['unverified'] > 0 ? 'text-amber-200' : '') ?>
<?= tr_stat('CRON', $cron['paused'] ? 'pozastaven' : ($cron['last'] ? tr_ago($cron['last']['started_at']) : 'nikdy'), $cron['queued'] . ' ve frontě · ' . $cron['failed_24h'] . ' chyb za 24 h', $cron['paused'] || $cron['failed_24h'] > 0 ? 'text-amber-200' : '') ?>
<?= tr_stat('OpenAI', $ai['available'] ? tr_usd((float) $ai['month']['cost']) : 'klíč chybí', $ai['available'] ? $ai['month_pct'] . ' % měsíčního rozpočtu ' . tr_usd((float) $ai['budget']) : 'Nastavení a klíče', $ai['available'] ? ($ai['month_pct'] >= 80 ? 'text-amber-200' : '') : 'text-rose-300') ?>
</dl>

<?php if ($d['entry_lists'] !== []): ?>
<section class="panel mt-4">
<h2 class="text-lg">Startovní listiny k potvrzení</h2>
<p class="mt-1 text-xs text-zinc-500">Bez potvrzené listiny se kolo neotevře. Hráči, kteří v ní nejsou, budou v kole označení jako neúčastníci.</p>
<?php foreach ($d['entry_lists'] as $l): $short = $l['expected'] !== null && $l['listed'] < $l['expected']; ?>
<div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-white/5 pt-3">
<div><a class="text-sm font-semibold text-sky-300 hover:underline" href="<?= e(fa_url('gameweeks', ['id' => $l['gameweek_id']])) ?>"><?= e($l['name']) ?></a>
<p class="mt-1 text-xs <?= $short ? 'text-amber-200' : 'text-zinc-400' ?>"><?= $l['listed'] ?> hráčů<?= $l['expected'] !== null ? ' z ' . $l['expected'] . ' očekávaných' : '' ?><?= $short ? ', listina ještě není celá' : '' ?> · <?= e($l['sources']) ?> · uzávěrka <?= e((string) ($l['deadline_at'] ?? '–')) ?> UTC</p></div>
<?= fa_form('entry_approve', tr_hidden(['tournament' => $l['id']]) . tr_btn('Potvrdit listinu', ($short ? 'btn-ghost' : 'btn-primary') . ' h-8!'), 'inline', $short ? 'Listina ještě není celá (' . $l['listed'] . ' z ' . $l['expected'] . '). Opravdu potvrdit?' : 'Potvrdit startovní listinu turnaje ' . $l['name'] . '?') ?>
</div>
<?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($d['review'] > 0): ?>
<p class="mt-4 text-sm"><a class="text-amber-200 hover:underline" href="<?= e(fa_url('review')) ?>"><?= (int) $d['review'] ?> položek čeká na kontrolu dat →</a></p>
<?php endif; ?>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
<section class="panel">
<h2 class="text-lg">Rozdělení hodnoty klubů</h2>
<p class="mt-1 text-xs text-zinc-500">Hotovost + aktuální tržní hodnota sestavy. Pomáhá hlídat inflaci ekonomiky.</p>
<?php if ($d['budget_distribution'] === []): ?><p class="mt-3 text-sm text-zinc-500">Zatím žádné kluby.</p><?php endif; ?>
<ul class="mt-3 space-y-1.5 text-xs">
<?php foreach ($d['budget_distribution'] as $b): ?>
<li class="flex items-center gap-2"><span class="w-24 shrink-0 text-zinc-400"><?= e($b['label']) ?></span><span class="h-3 rounded bg-sky-400/60" style="width: <?= round(100 * $b['count'] / $maxBucket) ?>%"></span><span class="num"><?= (int) $b['count'] ?></span></li>
<?php endforeach; ?>
</ul>
</section>
<section class="panel overflow-x-auto">
<h2 class="text-lg">Nejoblíbenější hráči</h2>
<table class="mt-3 <?= tr_table_class() ?>">
<tr><th>Hráč</th><th>Kategorie</th><th>Cena</th><th>Vlastní</th></tr>
<?php foreach ($d['popular'] as $p): ?>
<tr><td><a class="text-sky-300 hover:underline" href="<?= e(fa_url('players', ['id' => (int) $p['id']])) ?>"><?= e($p['display_name']) ?></a></td><td><?= fa_badge($p['category_code']) ?></td><td class="num"><?= fa_money($p['price']) ?></td><td class="num"><?= (int) $p['n'] ?> · <?= e((string) $p['pct']) ?> %</td></tr>
<?php endforeach; ?>
<?php if ($d['popular'] === []): ?><tr><td colspan="4" class="text-zinc-500">Zatím nikdo nemá sestavu.</td></tr><?php endif; ?>
</table>
</section>
</div>
