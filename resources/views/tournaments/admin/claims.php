<?php /** @var list<array<string, mixed>> $claims @var array<int, array<string, mixed>> $claimUsers */ ?>
<section class="panel mt-6 overflow-x-auto">
<h2 class="text-lg">Žádosti o správu turnaje (Claim Tournament)</h2>
<p class="mt-1 text-xs text-zinc-500">Ověř kontakt a důkaz (např. e-mail z domény pořadatele, odkaz na oficiální stránku). Po schválení může organizátor turnaj upravovat; jeho údaje import nepřepíše.</p>
<table class="mt-3 <?= tr_table_class() ?> min-w-[960px]"><tr><th>Turnaj</th><th>Hráč</th><th>Organizace / role</th><th>Kontakt a důkaz</th><th>Stav</th><th></th></tr>
<?php foreach ($claims as $c): $u = $claimUsers[(int) $c['user_id']] ?? null; ?>
<tr><td><a class="hover:underline" href="<?= e(url('/app/admin/tournaments/t/' . (int) $c['tournament_id'])) ?>"><?= e($c['title']) ?></a><div class="text-[11px] text-zinc-500"><?= tr_date($c['start_date']) ?> · <?= e((string) $c['city']) ?></div></td>
<td class="text-xs"><?= e($u['username'] ?? ('#' . $c['user_id'])) ?><div class="text-zinc-500"><?= e($u['email'] ?? '') ?></div></td>
<td class="text-xs"><?= e($c['organization']) ?><div class="text-zinc-500"><?= e((string) $c['role_title']) ?></div></td>
<td class="max-w-[280px] text-xs"><?= e($c['contact']) ?><div class="text-zinc-400"><?= e((string) $c['evidence']) ?></div></td>
<td><?= tr_status((string) $c['status']) ?><?php if ($c['admin_note']): ?><div class="text-[11px] text-zinc-500"><?= e($c['admin_note']) ?></div><?php endif; ?></td>
<td class="whitespace-nowrap"><?php if ($c['status'] === 'pending'): ?>
<?= tr_form('claim', tr_hidden(['claim' => (int) $c['id'], 'decision' => 'approve']) . tr_btn('Ověřit', 'btn-primary h-8!')) ?>
<?= tr_form('claim', tr_hidden(['claim' => (int) $c['id'], 'decision' => 'reject']) . '<input name="note" placeholder="Důvod" class="h-8! w-28">' . tr_btn('Zamítnout', 'btn-ghost h-8!')) ?>
<?php endif; ?></td></tr>
<?php endforeach; ?></table>
<?php if ($claims === []): ?><p class="py-6 text-center text-sm text-zinc-500">Zatím žádné žádosti.</p><?php endif; ?>
</section>
