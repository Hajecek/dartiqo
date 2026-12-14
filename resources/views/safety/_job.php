<?php
/**
 * Karta jednoho jobu: obsah, výsledky kontroly, historie a akce moderátora.
 *
 * @var array<string, mixed> $job
 * @var bool $withActions
 */
$withActions ??= true;
$jid = (string) $job['public_id'];
$back = tsc_here('job-' . $jid);
$p = $job['preview'];
$r = $job['reports'];
$severities = ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'];
?>
<article class="panel scroll-mt-6" id="job-<?= e($jid) ?>">
<header class="flex flex-wrap items-start justify-between gap-3">
<div class="flex flex-wrap items-center gap-2">
<strong class="text-base"><?= e(tsc_type((string) $job['content_type'])) ?></strong>
<?= tsc_state((string) $job['state']) ?>
<?= tsc_severity($job['severity']) ?>
<?php if ((int) $job['critical'] === 1): ?><span class="chip bg-rose-600 text-white">Kritické</span><?php endif; ?>
<?php if ((int) $job['superseded'] === 1): ?><span class="chip bg-white/10 text-zinc-400">starší verze</span><?php endif; ?>
<?php if ((int) $job['content_hidden'] === 1): ?><span class="chip bg-white/10 text-zinc-300">skryto kvůli reportům</span><?php endif; ?>
</div>
<div class="text-right text-xs text-zinc-500">
<div>Autor: <?= tsc_user($job['author'], (int) $job['author_id']) ?></div>
<div><?= tsc_time((string) $job['created_at']) ?> · <?= e((string) $job['trigger_source']) ?> · priorita <?= (int) $job['priority'] ?> · pokusů <?= (int) $job['attempts'] ?></div>
</div>
</header>

<p class="mt-3 text-sm">
<span class="text-zinc-500">Důvod:</span> <code><?= e((string) ($job['reason_code'] ?? '–')) ?></code>
<?php if ($job['category_map'] !== []): ?>
<span class="ml-3 text-zinc-500">Kategorie:</span>
<?php foreach ($job['category_map'] as $cat => $sev): ?><code class="mr-2 text-xs"><?= e(is_int($cat) ? (string) $sev : $cat . ' (' . (string) (is_scalar($sev) ? $sev : '') . ')') ?></code><?php endforeach; ?>
<?php endif; ?>
<?php if ($r !== null && (int) $r['total'] > 0): ?>
<a class="ml-3 text-zinc-300 hover:text-accent" href="<?= e(tsc_url('reports', ['status' => 'all'])) ?>#r-<?= e(md5($job['content_type'] . '|' . $job['content_id'])) ?>">Reporty: <?= (int) $r['open'] ?> otevřených / <?= (int) $r['total'] ?> (váha <?= e(number_format((float) $r['weight'], 2, ',', '')) ?>)</a>
<?php endif; ?>
<?php if ($job['last_error']): ?><span class="ml-3 text-orange-300">Chyba: <?= e(tsc_redact((string) $job['last_error'])) ?></span><?php endif; ?>
</p>

<div class="tile mt-4 p-4">
<?php if ($job['preview_restricted']): ?>
<p class="flex items-center gap-2 text-sm text-rose-300"><?= dartiqo_i('lock', 'size-4') ?>Kritický obsah. Náhled vidí jen určení recenzenti (nastavení <code>critical_reviewer_ids</code>). Soubory jsou v karanténě.</p>
<?php elseif ($job['preview_error']): ?>
<p class="text-sm text-orange-300"><?= e($job['preview_error']) ?></p>
<?php elseif ($p !== null): ?>
<p class="text-xs font-semibold text-zinc-400"><?= e((string) $p['title']) ?></p>
<?php if ((string) $p['text'] !== ''): ?><p class="mt-2 text-sm break-words whitespace-pre-line"><?= e(mb_substr((string) $p['text'], 0, 2000)) ?></p><?php else: ?><p class="mt-2 text-xs text-zinc-500">Bez textu.</p><?php endif; ?>
<?php if ($p['media'] !== []): ?>
<div class="mt-3 flex flex-wrap gap-3">
<?php foreach ($p['media'] as $m): $src = url('/app/admin/safety/media/' . rawurlencode($jid) . '/' . (int) $m['index']); ?>
<?php if ($m['restricted']): ?>
<span class="grid size-32 place-items-center rounded-xl bg-rose-500/10 p-2 text-center text-[11px] text-rose-300">Soubor v karanténě (jen kritický recenzent)</span>
<?php elseif (!$m['exists']): ?>
<span class="grid size-32 place-items-center rounded-xl bg-white/5 p-2 text-center text-[11px] text-zinc-500">Soubor chybí</span>
<?php elseif ($m['kind'] === 'video'): ?>
<video class="h-48 max-w-full rounded-xl bg-black" src="<?= e($src) ?>" controls preload="metadata"></video>
<?php else: ?>
<a href="<?= e($src) ?>" target="_blank" rel="noopener"><img class="h-48 max-w-full rounded-xl object-contain bg-black/40" src="<?= e($src) ?>" alt="Médium obsahu" loading="lazy"></a>
<?php endif; ?>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php else: ?>
<p class="text-xs text-zinc-500">Obsah už neexistuje.</p>
<?php endif; ?>
</div>

<?php if ($job['appeal'] !== null): ?>
<div class="mt-3 rounded-2xl bg-sky-500/10 p-3 text-sm">
<p class="text-xs font-semibold text-sky-300">Odvolání (<?= e((string) $job['appeal']['status']) ?>, <?= tsc_time((string) $job['appeal']['created_at']) ?>)</p>
<p class="mt-1 whitespace-pre-line"><?= e((string) $job['appeal']['statement']) ?></p>
<?php if ($job['appeal']['status'] === 'pending'): ?><a class="link-accent mt-2" href="<?= e(tsc_url('appeals')) ?>#appeal-<?= (int) $job['appeal']['id'] ?>">Rozhodnout v Odvoláních<?= dartiqo_i('arrow') ?></a><?php endif; ?>
</div>
<?php endif; ?>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
<div>
<h3 class="text-xs font-semibold text-zinc-400">Automatická kontrola</h3>
<?php if ($job['results'] === []): ?>
<p class="mt-2 text-xs text-zinc-500">Žádné zaznamenané kroky (čistý obsah bez nálezu, nebo kontrola ještě neproběhla).</p>
<?php else: ?>
<ul class="mt-2 grid gap-1.5 text-xs">
<?php foreach ($job['results'] as $res): ?>
<li class="leading-relaxed"><code class="text-zinc-300"><?= e((string) $res['stage']) ?></code> <?= tsc_outcome((string) $res['outcome']) ?> <?= e((string) $res['severity']) ?>
<?= $res['model'] ? '<span class="text-zinc-500">· ' . e((string) $res['model']) . '</span>' : '' ?><?= $res['latency_ms'] !== null ? '<span class="text-zinc-500"> · ' . (int) $res['latency_ms'] . ' ms</span>' : '' ?>
<?php $d = tsc_detail($res['detail']); if ($d !== ''): ?><br><span class="text-zinc-400"><?= $d ?></span><?php endif; ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<p class="mt-2 text-[11px] text-zinc-500">Ruleset v<?= (int) $job['ruleset_version'] ?><?= $job['processing_ms'] !== null ? ' · zpracování ' . (int) $job['processing_ms'] . ' ms' : '' ?> · job <?= e($jid) ?></p>
</div>
<div>
<h3 class="text-xs font-semibold text-zinc-400">Historie rozhodnutí</h3>
<?php if ($job['decisions'] === []): ?>
<p class="mt-2 text-xs text-zinc-500">Zatím bez rozhodnutí.</p>
<?php else: ?>
<ol class="mt-2 grid gap-1.5 text-xs">
<?php foreach ($job['decisions'] as $d): ?>
<li><?= tsc_time((string) $d['created_at']) ?> · <?= e((string) $d['from_state']) ?> → <strong><?= e((string) $d['to_state']) ?></strong>
<?= $d['reason_code'] ? ' <code class="text-zinc-400">' . e((string) $d['reason_code']) . '</code>' : '' ?>
· <?= $d['actor_id'] === null ? '<span class="text-zinc-500">automaticky</span>' : tsc_user($d['actor'], (int) $d['actor_id']) ?>
<?= $d['note'] ? '<br><span class="text-zinc-400">„' . e((string) $d['note']) . '“</span>' : '' ?></li>
<?php endforeach; ?>
</ol>
<?php endif; ?>
</div>
</div>

<?php if ($withActions): ?>
<div class="mt-5 border-t border-white/[.06] pt-4">
<form method="post" action="<?= e(url('/app/admin/safety/jobs/' . rawurlencode($jid) . '/action')) ?>" class="grid gap-3">
<?= tsc_csrf($back) ?>
<div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_10rem_9rem]">
<label class="m-0!"><span class="mb-1 block">Poznámka / důvod (vidí audit, u varování a strike hráč)</span><input name="note" maxlength="500" placeholder="např. Po kontrole v pořádku"></label>
<label class="m-0!"><span class="mb-1 block">Kód důvodu</span><input name="reason" maxlength="32" placeholder="<?= e((string) ($job['reason_code'] ?? 'community_guidelines')) ?>"></label>
<label class="m-0!"><span class="mb-1 block">Závažnost</span><select name="severity"><option value="">podle kontroly</option><?php foreach ($severities as $sv): ?><option><?= $sv ?></option><?php endforeach; ?></select></label>
</div>
<label class="m-0! flex items-center gap-2 text-xs text-zinc-300"><input type="checkbox" name="strike" value="1" class="accent-[#faff00]">Při zamítnutí / odstranění přidat strike</label>
<div class="flex flex-wrap gap-2">
<button class="btn-primary h-10!" name="action" value="approve" type="submit"><?= dartiqo_i('check') ?>Schválit</button>
<button class="btn-ghost h-10!" name="action" value="reject" type="submit">Zamítnout</button>
<button class="btn-ghost h-10!" name="action" value="remove" type="submit">Odstranit</button>
<button class="btn-ghost h-10!" name="action" value="dismiss" type="submit" title="Obsah zůstává, reporty se uzavřou jako neopodstatněné">Uzavřít bez zásahu</button>
<button class="btn-ghost h-10!" name="action" value="escalate" type="submit">Eskalovat</button>
<?php if (in_array($job['state'], ['ERROR', 'PENDING'], true)): ?><button class="btn-ghost h-10!" name="action" value="retry" type="submit">Zkusit kontrolu znovu</button><?php endif; ?>
<button class="btn-ghost h-10!" name="action" value="warn" type="submit">Udělit varování</button>
<button class="btn-ghost h-10!" name="action" value="strike" type="submit">Přidat strike</button>
</div>
</form>
<div class="mt-3 grid gap-3 lg:grid-cols-2">
<form method="post" action="<?= e(url('/app/admin/safety/jobs/' . rawurlencode($jid) . '/action')) ?>" class="tile grid gap-2 p-3 sm:grid-cols-[minmax(0,1fr)_6rem_auto] sm:items-end">
<?= tsc_csrf($back) ?><input type="hidden" name="action" value="restrict">
<label class="m-0!"><span class="mb-1 block">Omezit účet</span><select name="type"><option value="publish_ban">Zákaz publikování</option><option value="suspension">Pozastavení účtu</option><option value="account_review">Přezkoumání účtu</option></select></label>
<label class="m-0!"><span class="mb-1 block">Hodin</span><input name="hours" type="number" min="1" max="8760" value="24"></label>
<input type="hidden" name="note" value="Omezení účtu moderátorem (<?= e(tsc_type((string) $job['content_type'])) ?>)">
<button class="btn-ghost h-10!" type="submit">Omezit</button>
</form>
<details class="tile p-3">
<summary class="cursor-pointer text-sm font-medium text-rose-300">Permanentní ban autora…</summary>
<form method="post" action="<?= e(url('/app/admin/safety/jobs/' . rawurlencode($jid) . '/action')) ?>" class="mt-3 grid gap-2">
<?= tsc_csrf($back) ?><input type="hidden" name="action" value="ban">
<label class="m-0!"><span class="mb-1 block">Důvod (povinný, uloží se k banu)</span><textarea name="note" required minlength="5" maxlength="500" rows="2" class="h-auto! py-2!"></textarea></label>
<label class="m-0!"><span class="mb-1 block">Pro potvrzení napiš BAN</span><input name="confirm" required pattern="BAN" autocomplete="off"></label>
<button class="btn-ghost h-10! border-rose-400/40! text-rose-300!" type="submit">Zablokovat účet natrvalo</button>
</form>
</details>
</div>
</div>
<?php endif; ?>
</article>
