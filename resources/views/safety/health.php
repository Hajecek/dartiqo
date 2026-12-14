<?php
/** @var array<string, mixed> $health */
$h = $health;
$ok = static fn (bool $v, string $yes = 'ano', string $no = 'ne'): string => $v ? '<span class="text-emerald-300">' . e($yes) . '</span>' : '<span class="text-rose-300">' . e($no) . '</span>';
$j = $h['jobs'];
$workerAge = $h['worker'] !== null && isset($h['worker']['last_run']) ? max(0, time() - (int) strtotime((string) $h['worker']['last_run'])) : null;
?>
<section class="mt-6 grid gap-4 lg:grid-cols-2">
<div class="panel">
<h2 class="text-lg">OpenAI moderace</h2>
<dl class="mt-3 grid gap-2 text-sm [&_dt]:text-zinc-400 [&>div]:flex [&>div]:justify-between [&>div]:gap-4">
<div><dt>API klíč nastavený</dt><dd><?= $ok($h['ai_configured']) ?></dd></div>
<div><dt>Model</dt><dd><code><?= e($h['model']) ?></code></dd></div>
<div><dt>Volání za 24 h</dt><dd class="num"><?= (int) $h['openai_calls'] ?></dd></div>
<div><dt>Podíl odpovědí z cache</dt><dd class="num"><?= $h['cache_ratio'] === null ? '–' : number_format((float) $h['cache_ratio'], 1, ',', '') . ' %' ?></dd></div>
<div><dt>Cache: záznamů / opakovaných použití / prošlých</dt><dd class="num"><?= (int) $h['cache']['entries'] ?> / <?= (int) $h['cache']['hits'] ?> / <?= (int) $h['cache']['expired'] ?></dd></div>
</dl>
<?php if (!$h['ai_configured']): ?>
<p class="mt-4 rounded-2xl bg-amber-500/10 px-4 py-3 text-sm text-amber-200">OpenAI není nastavené. Text kontroluje jen místní slovník a spam filtr<?= $h['ai_missing_policy'] === 'hold' ? '; podle politiky „hold“ ale obsah čeká ve stavu PENDING, dokud klíč nedoplníš' : '' ?>. Obrázky a videa bez AI jdou podle nastavení „Média, která AI nezkontrolovala“. Klíč se nastavuje proměnnou <code>OPENAI_API_KEY</code> v .env serveru.</p>
<?php endif; ?>
</div>
<div class="panel">
<h2 class="text-lg">Nástroje na serveru</h2>
<dl class="mt-3 grid gap-2 text-sm [&_dt]:text-zinc-400 [&>div]:flex [&>div]:justify-between [&>div]:gap-4">
<div><dt>OCR (tesseract)</dt><dd><?= $ok($h['ocr'], 'dostupný', 'nenalezen') ?> <?= $h['tesseract'] ? '<code class="text-xs text-zinc-500">' . e($h['tesseract']) . '</code>' : '' ?></dd></div>
<div><dt>ffmpeg</dt><dd><?= $ok($h['ffmpeg'] !== null, 'dostupný', 'nenalezen') ?> <?= $h['ffmpeg'] ? '<code class="text-xs text-zinc-500">' . e($h['ffmpeg']) . '</code>' : '' ?></dd></div>
<div><dt>ffprobe</dt><dd><?= $ok($h['ffprobe'] !== null, 'dostupný', 'nenalezen') ?> <?= $h['ffprobe'] ? '<code class="text-xs text-zinc-500">' . e($h['ffprobe']) . '</code>' : '' ?></dd></div>
</dl>
<?php if (!$h['ocr'] || !$h['video']): ?>
<p class="mt-4 text-xs text-zinc-400">Chybějící nástroje: <?= !$h['ocr'] ? 'bez tesseractu se nečte text v obrázcích. ' : '' ?><?= !$h['video'] ? 'Bez ffmpeg/ffprobe se video nedá rozebrat na snímky, takže jde podle nastavení „Média, která AI nezkontrolovala“. ' : '' ?>Cesty lze nastavit proměnnými TESSERACT_PATH, FFMPEG_PATH a FFPROBE_PATH.</p>
<?php endif; ?>
</div>
</section>

<section class="panel mt-4">
<h2 class="text-lg">Zpracování jobů</h2>
<dl class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
<?= tsc_stat('Čeká (PENDING)', (string) (int) $j['pending']) ?>
<?= tsc_stat('Právě se kontroluje', (string) (int) $j['scanning'], (int) $j['stale_locks'] > 0 ? (int) $j['stale_locks'] . ' s prošlým zámkem' : '') ?>
<?= tsc_stat('Selhalo (ERROR)', (string) (int) $j['failed'], 'po ' . $h['max_attempts_setting'] . ' pokusech', (int) $j['failed'] > 0 ? 'text-orange-300' : '') ?>
<?= tsc_stat('Opakované kontroly', (string) (int) $j['retried'], 'jobů s více pokusy, max. ' . (int) $j['max_attempts']) ?>
<?= tsc_stat('Nejstarší čekající', $h['oldest_open_age'] === null ? '–' : e(tsc_age((int) $h['oldest_open_age'])), $h['oldest_open_age'] === null ? 'nic nečeká' : '') ?>
<?= tsc_stat('Verze pravidel', 'v' . (int) $h['ruleset_version']) ?>
</dl>
<div class="mt-4 text-sm">
<?php if ($h['worker'] !== null && $workerAge !== null): ?>
<p>Worker naposledy běžel <strong><?= tsc_time(gmdate('Y-m-d H:i:s', time() - $workerAge)) ?></strong> (před <?= e(tsc_age($workerAge)) ?>)<?= isset($h['worker']['processed']) ? ', zpracoval ' . (int) $h['worker']['processed'] . ' jobů' : '' ?><?= !empty($h['worker']['loop']) ? ', běží ve smyčce' : '' ?>.
<?php if ($workerAge > 900): ?><span class="text-orange-300">Je to přes 15 minut: worker zřejmě neběží.</span><?php endif; ?></p>
<?php else: ?>
<p class="text-zinc-300">Worker zatím nezaznamenal žádný běh. <?= $h['inline_processing'] ? 'Obsah se kontroluje hned při odeslání, ale opakování po výpadku, videa a údržbu (vypršení sankcí, retence) dělá worker.' : 'Okamžitá kontrola je vypnutá, takže bez workeru zůstane obsah ve stavu PENDING.' ?></p>
<?php endif; ?>
<p class="mt-2 text-xs text-zinc-500">Spuštění: <code>php scripts/safety-worker.php --loop</code> (supervisor / systemd), nebo cron každou minutu <code>php scripts/safety-worker.php</code>.</p>
</div>
<?php if ($h['recent_failures'] !== []): ?>
<h3 class="mt-5 text-sm font-semibold">Poslední selhané joby</h3>
<ul class="mt-2 grid gap-1 text-xs">
<?php foreach ($h['recent_failures'] as $f): ?>
<li><a class="hover:text-accent" href="<?= e(tsc_url('queue', ['job' => $f['public_id']])) ?>"><?= e(tsc_type((string) $f['content_type'])) ?></a> · <?= (int) $f['attempts'] ?> pokusů · <?= tsc_time((string) $f['updated_at']) ?> · <span class="text-orange-300"><?= e(tsc_redact((string) $f['last_error'])) ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</section>

<section class="panel mt-4">
<h2 class="text-lg">Volání služeb za 24 hodin</h2>
<?php if ($h['calls'] === []): ?>
<p class="mt-3 text-sm text-zinc-400">Za posledních 24 hodin se žádná externí služba nevolala.</p>
<?php else: ?>
<div class="mt-3 overflow-x-auto">
<table class="w-full text-left text-sm [&_td]:py-2 [&_td]:pr-3 [&_th]:pb-2 [&_th]:pr-3 [&_th]:text-xs [&_th]:font-medium [&_th]:text-zinc-500">
<thead><tr><th>Služba</th><th>Volání</th><th>Chyby</th><th>Rate limit</th><th>Z cache</th><th>Průměrná latence</th><th>Poslední</th></tr></thead>
<tbody class="divide-y divide-white/[.06]">
<?php foreach ($h['calls'] as $c): ?>
<tr><td><code><?= e((string) $c['provider']) ?></code></td><td class="num"><?= (int) $c['calls'] ?></td><td class="<?= (int) $c['errors'] > 0 ? 'text-rose-300' : '' ?>"><?= (int) $c['errors'] ?></td><td class="<?= (int) $c['rate_limited'] > 0 ? 'text-orange-300' : '' ?>"><?= (int) $c['rate_limited'] ?></td><td><?= (int) $c['cached'] ?></td><td><?= $c['avg_latency'] === null ? '–' : (int) round((float) $c['avg_latency']) . ' ms' ?></td><td><?= tsc_time((string) $c['last_at']) ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
<?php if ($h['last_errors'] !== []): ?>
<h3 class="mt-5 text-sm font-semibold">Poslední chyby</h3>
<ul class="mt-2 grid gap-1 text-xs">
<?php foreach ($h['last_errors'] as $err): ?>
<li><?= tsc_time((string) $err['created_at']) ?> · <code><?= e($err['provider'] . '/' . $err['operation']) ?></code><?= $err['http_status'] ? ' · HTTP ' . (int) $err['http_status'] : '' ?><?= (int) $err['rate_limited'] === 1 ? ' · <span class="text-orange-300">rate limit</span>' : '' ?> · <span class="text-zinc-400"><?= e(tsc_redact((string) $err['error'])) ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</section>
