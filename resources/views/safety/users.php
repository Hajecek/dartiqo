<?php
/** @var string $q @var list<array<string, mixed>> $results @var array<string, mixed>|null $case */
$strikeStatus = ['active' => ['aktivní', 'text-rose-300'], 'expired' => ['vypršel', 'text-zinc-500'], 'revoked' => ['zrušený', 'text-zinc-500']];
$restrictionStatus = ['active' => ['platí', 'text-rose-300'], 'expired' => ['vypršelo', 'text-zinc-500'], 'lifted' => ['zrušeno', 'text-zinc-500']];
?>
<form method="get" action="<?= e(tsc_url('users')) ?>" class="panel mt-6 flex flex-wrap items-end gap-3">
<label class="m-0! min-w-64 flex-1"><span class="mb-1 block">Hledat hráče (username, jméno nebo public_id)</span><input name="q" value="<?= e($q) ?>" maxlength="60" placeholder="@username"></label>
<button class="btn-primary h-12!" type="submit"><?= dartiqo_i('search') ?>Hledat</button>
</form>

<?php if ($q !== '' && $results === []): ?>
<p class="mt-4 text-sm text-zinc-400">Nikoho takového jsme nenašli.</p>
<?php elseif (count($results) > 1): ?>
<ul class="panel mt-4 grid gap-1 text-sm">
<?php foreach ($results as $u): ?>
<li class="flex flex-wrap items-center justify-between gap-2 py-1"><span><?= tsc_user($u) ?> <span class="text-zinc-500"><?= e($u['first_name'] . ' ' . $u['last_name']) ?></span></span><span class="text-xs text-zinc-500">registrace <?= tsc_time((string) $u['created_at'], false) ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>

<?php if ($case === null): ?>
<?php if ($q === '' && !isset($_GET['id'])): ?><p class="mt-4 text-sm text-zinc-400">Vyhledej hráče a uvidíš historii kontrol jeho obsahu, strikes, omezení, odvolání a poznámky moderátorů.</p><?php elseif (isset($_GET['id'])): ?><p class="mt-4 text-sm text-zinc-400">Hráč neexistuje.</p><?php endif; ?>
<?php else: $u = $case['user']; $pid = (string) $u['public_id']; $action = static fn (string $op): string => url('/app/admin/safety/users/' . rawurlencode($pid) . '/' . $op); $backPath = '/app/admin/safety/users?id=' . rawurlencode($pid); ?>
<section class="panel mt-4">
<div class="flex flex-wrap items-start justify-between gap-3">
<div>
<h2 class="text-xl">@<?= e($u['username']) ?> <span class="text-base font-normal text-zinc-400"><?= e($u['first_name'] . ' ' . $u['last_name']) ?></span></h2>
<p class="mt-1 text-xs text-zinc-500">public_id <code><?= e($pid) ?></code> · registrace <?= tsc_time((string) $u['created_at']) ?> · role <?= e($u['role']) ?> · účet <span class="<?= $u['status'] === 'blocked' ? 'text-rose-300' : 'text-emerald-300' ?>"><?= $u['status'] === 'blocked' ? 'zablokovaný' : 'aktivní' ?></span></p>
</div>
<dl class="grid grid-cols-4 gap-4 text-sm [&_dt]:text-xs [&_dt]:text-zinc-500 [&_dd]:num [&_dd]:text-xl">
<div><dt>Aktivní strikes</dt><dd class="<?= $case['standing']['active_strikes'] > 0 ? 'text-rose-300' : '' ?>"><?= (int) $case['standing']['active_strikes'] ?></dd></div>
<div><dt>Platná omezení</dt><dd><?= count($case['standing']['restrictions']) ?></dd></div>
<div><dt>Reporty na hráče</dt><dd><?= (int) $case['reports']['against'] ?></dd></div>
<div><dt>Jeho reporty</dt><dd title="z toho neopodstatněných"><?= (int) $case['reports']['filed'] ?><small class="text-xs text-zinc-500"> / <?= (int) $case['reports']['filed_dismissed'] ?> ✕</small></dd></div>
</dl>
</div>
</section>

<section class="mt-4 grid gap-4 lg:grid-cols-2">
<div class="panel">
<h3 class="text-base">Zásah moderátora</h3>
<div class="mt-3 grid gap-3">
<form method="post" action="<?= e($action('warn')) ?>" class="tile grid gap-2 p-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
<?= tsc_csrf($backPath) ?>
<label class="m-0!"><span class="mb-1 block">Oficiální varování (důvod)</span><input name="reason" maxlength="500" placeholder="Oficiální varování moderátora"></label>
<button class="btn-ghost h-10!" type="submit">Varovat</button>
</form>
<form method="post" action="<?= e($action('strike')) ?>" class="tile grid gap-2 p-3 sm:grid-cols-[8rem_9rem_minmax(0,1fr)_auto] sm:items-end">
<?= tsc_csrf($backPath) ?>
<label class="m-0!"><span class="mb-1 block">Závažnost</span><select name="severity"><option>LOW</option><option selected>MEDIUM</option><option>HIGH</option><option>CRITICAL</option></select></label>
<label class="m-0!"><span class="mb-1 block">Kategorie</span><input name="category" value="community_guidelines" maxlength="40"></label>
<label class="m-0!"><span class="mb-1 block">Důvod (povinný)</span><input name="reason" required maxlength="500"></label>
<button class="btn-ghost h-10!" type="submit">Přidat strike</button>
</form>
<form method="post" action="<?= e($action('restrict')) ?>" class="tile grid gap-2 p-3 sm:grid-cols-[11rem_6rem_minmax(0,1fr)_auto] sm:items-end">
<?= tsc_csrf($backPath) ?>
<label class="m-0!"><span class="mb-1 block">Omezení</span><select name="type"><option value="publish_ban">Zákaz publikování</option><option value="suspension">Pozastavení účtu</option><option value="account_review">Přezkoumání účtu</option></select></label>
<label class="m-0!"><span class="mb-1 block">Hodin</span><input name="hours" type="number" min="1" max="8760" value="24"></label>
<label class="m-0!"><span class="mb-1 block">Důvod</span><input name="reason" maxlength="500"></label>
<button class="btn-ghost h-10!" type="submit">Omezit</button>
</form>
<details class="tile p-3">
<summary class="cursor-pointer text-sm font-medium text-rose-300">Permanentní ban…</summary>
<form method="post" action="<?= e($action('ban')) ?>" class="mt-3 grid gap-2">
<?= tsc_csrf($backPath) ?>
<label class="m-0!"><span class="mb-1 block">Důvod (povinný)</span><textarea name="reason" required minlength="5" maxlength="500" rows="2" class="h-auto! py-2!"></textarea></label>
<label class="m-0!"><span class="mb-1 block">Pro potvrzení napiš BAN</span><input name="confirm" required pattern="BAN" autocomplete="off"></label>
<p class="text-[11px] text-zinc-500">Účet se zablokuje, odhlásí ze všech zařízení a zůstane zablokovaný, dokud ban někdo nezruší.</p>
<button class="btn-ghost h-10! border-rose-400/40! text-rose-300!" type="submit">Zablokovat natrvalo</button>
</form>
</details>
</div>
</div>
<div class="panel">
<h3 class="text-base">Poznámky moderátorů</h3>
<form method="post" action="<?= e($action('note')) ?>" class="mt-3 grid gap-2">
<?= tsc_csrf($backPath) ?>
<label class="m-0!"><span class="sr-only">Nová poznámka</span><textarea name="note" required minlength="2" maxlength="1000" rows="2" class="h-auto! py-2!" placeholder="Interní poznámka (hráč ji nevidí)"></textarea></label>
<button class="btn-ghost h-10! justify-self-start" type="submit">Přidat poznámku</button>
</form>
<?php if ($case['notes'] === []): ?><p class="mt-3 text-xs text-zinc-500">Zatím žádné poznámky.</p><?php else: ?>
<ul class="mt-3 grid gap-2 text-sm">
<?php foreach ($case['notes'] as $n): ?><li class="tile p-3"><p class="whitespace-pre-line"><?= e((string) $n['note']) ?></p><p class="mt-1 text-[11px] text-zinc-500"><?= tsc_user($n['author'], (int) $n['author_id']) ?> · <?= tsc_time((string) $n['created_at']) ?></p></li><?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
</section>

<section class="panel mt-4">
<h3 class="text-base">Omezení</h3>
<?php if ($case['restrictions'] === []): ?><p class="mt-2 text-xs text-zinc-500">Žádná omezení.</p><?php else: ?>
<div class="mt-3 overflow-x-auto">
<table class="w-full min-w-[720px] text-left text-sm [&_td]:py-2 [&_td]:pr-3 [&_th]:pb-2 [&_th]:pr-3 [&_th]:text-xs [&_th]:font-medium [&_th]:text-zinc-500">
<thead><tr><th>Typ</th><th>Stav</th><th>Od</th><th>Do</th><th>Důvod</th><th>Udělil</th><th></th></tr></thead>
<tbody class="divide-y divide-white/[.06]">
<?php foreach ($case['restrictions'] as $r): [$label, $cls] = $restrictionStatus[$r['status']] ?? [$r['status'], '']; ?>
<tr><td><?= e(tsc_restriction((string) $r['type'])) ?></td><td class="<?= $cls ?>"><?= e($label) ?></td><td><?= tsc_time((string) $r['starts_at']) ?></td><td><?= $r['ends_at'] === null ? '<span class="text-zinc-500">bez konce</span>' : tsc_time((string) $r['ends_at']) ?></td><td class="max-w-64 break-words text-xs"><?= e((string) $r['reason']) ?></td><td class="text-xs"><?= $r['created_by'] === null ? '<span class="text-zinc-500">automaticky</span>' : tsc_user($case['people'][(int) $r['created_by']] ?? null, (int) $r['created_by']) ?></td>
<td><?php if ($r['status'] === 'active'): ?>
<form method="post" action="<?= e($action('lift')) ?>" class="flex gap-1"><?= tsc_csrf($backPath) ?><input type="hidden" name="restriction_id" value="<?= (int) $r['id'] ?>"><input name="reason" placeholder="důvod" class="h-9! w-32" maxlength="500"><button class="btn-ghost h-9! px-3!" type="submit">Zrušit</button></form>
<?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</section>

<section class="panel mt-4">
<h3 class="text-base">Strikes</h3>
<?php if ($case['strikes'] === []): ?><p class="mt-2 text-xs text-zinc-500">Žádné strikes.</p><?php else: ?>
<div class="mt-3 overflow-x-auto">
<table class="w-full min-w-[720px] text-left text-sm [&_td]:py-2 [&_td]:pr-3 [&_th]:pb-2 [&_th]:pr-3 [&_th]:text-xs [&_th]:font-medium [&_th]:text-zinc-500">
<thead><tr><th>Kategorie</th><th>Závažnost</th><th>Zdroj</th><th>Stav</th><th>Uděleno</th><th>Vyprší</th><th>Důvod</th><th></th></tr></thead>
<tbody class="divide-y divide-white/[.06]">
<?php foreach ($case['strikes'] as $s): [$label, $cls] = $strikeStatus[$s['status']] ?? [$s['status'], '']; ?>
<tr><td><code class="text-xs"><?= e((string) $s['category']) ?></code></td><td><?= tsc_severity((string) $s['severity']) ?></td><td class="text-xs"><?= e((string) $s['source']) ?></td><td class="<?= $cls ?>"><?= e($label) ?></td><td><?= tsc_time((string) $s['created_at']) ?></td><td><?= tsc_time($s['expires_at']) ?></td><td class="max-w-56 break-words text-xs"><?= e((string) $s['reason']) ?></td>
<td><?php if ($s['status'] !== 'revoked'): ?>
<form method="post" action="<?= e($action('revoke')) ?>" class="flex gap-1"><?= tsc_csrf($backPath) ?><input type="hidden" name="strike_id" value="<?= (int) $s['id'] ?>"><input name="reason" placeholder="důvod" class="h-9! w-32" maxlength="500"><button class="btn-ghost h-9! px-3!" type="submit">Zrušit</button></form>
<?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</section>

<section class="mt-4 grid gap-4 lg:grid-cols-2">
<div class="panel">
<h3 class="text-base">Kontroly obsahu</h3>
<?php if ($case['jobs'] === []): ?><p class="mt-2 text-xs text-zinc-500">Hráč zatím nic nezveřejnil.</p><?php else: ?>
<ul class="mt-3 grid gap-1.5 text-sm">
<?php foreach ($case['jobs'] as $j): ?>
<li class="flex flex-wrap items-center gap-2"><a class="hover:text-accent" href="<?= e(tsc_url('queue', ['job' => $j['public_id']])) ?>"><?= e(tsc_type((string) $j['content_type'])) ?></a> <?= tsc_state((string) $j['state']) ?> <?= tsc_severity($j['severity']) ?><?= (int) $j['critical'] === 1 ? ' <span class="chip bg-rose-600 text-white">kritické</span>' : '' ?><?= (int) $j['superseded'] === 1 ? ' <span class="text-[11px] text-zinc-500">starší verze</span>' : '' ?> <code class="text-[11px] text-zinc-500"><?= e((string) ($j['reason_code'] ?? '')) ?></code> <span class="ml-auto text-xs text-zinc-500"><?= tsc_time((string) $j['created_at']) ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
<div class="panel">
<h3 class="text-base">Odvolání</h3>
<?php if ($case['appeals'] === []): ?><p class="mt-2 text-xs text-zinc-500">Žádná odvolání.</p><?php else: ?>
<ul class="mt-3 grid gap-2 text-sm">
<?php foreach ($case['appeals'] as $a): ?>
<li class="tile p-3"><p class="text-xs text-zinc-400"><?= $a['job_id'] !== null ? e(tsc_type((string) $a['content_type'])) : 'Sankce' ?> · <?= e((string) $a['status']) ?> · <?= tsc_time((string) $a['created_at']) ?><?= $a['job_public_id'] ? ' · <a class="hover:text-accent" href="' . e(tsc_url('queue', ['job' => $a['job_public_id']])) . '">kontrola</a>' : '' ?></p><p class="mt-1 whitespace-pre-line"><?= e((string) $a['statement']) ?></p><?= $a['resolution_note'] ? '<p class="mt-1 text-xs text-zinc-500">Rozhodnutí: ' . e((string) $a['resolution_note']) . '</p>' : '' ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</div>
</section>
<?php endif; ?>
