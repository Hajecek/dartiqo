<?php /** @var list<array<string, mixed>> $items */ ?>
<section class="panel mt-6">
<h2 class="text-lg">Ke kontrole (<?= count($items) ?>)</h2>
<p class="mt-1 text-xs text-zinc-500">Rozpory zdrojů, neznámí hráči, odmítnuté dávky a sekundární nesouhlas s ověřeným výsledkem. Ruční ověření zápasu vyžaduje poznámku se zdrojem; zapíše se revize a přepočet bodů.</p>
<?php if ($items === []): ?><p class="mt-4 text-sm text-zinc-400">Nic nečeká.</p><?php endif; ?>
<div class="mt-3 space-y-3">
<?php foreach ($items as $it): $payload = json_decode((string) $it['payload_json'], true); ?>
<article class="tile p-4">
<div class="flex flex-wrap items-start justify-between gap-2">
<div><?= fa_badge($it['reason_code']) ?> <b class="text-sm"><?= e($it['entity_type']) ?><?= $it['entity_id'] ? ' #' . (int) $it['entity_id'] : '' ?></b> <span class="text-xs text-zinc-500">· <?= e((string) $it['source_code']) ?> · import #<?= (int) $it['import_id'] ?> · <?= e(tr_ago($it['created_at'])) ?></span>
<p class="mt-1 text-sm text-zinc-300"><?= e($it['reason']) ?></p></div>
<div class="flex flex-wrap gap-1">
<?php if ($it['entity_type'] === 'MATCH' && $it['entity_id']): ?><a class="btn-ghost h-8!" href="<?= e(url('/app/admin/fantasy/match/' . (int) $it['entity_id'])) ?>" target="_blank">Kontrakt JSON</a><?php endif; ?>
<?php if ($it['reason_code'] === 'UNKNOWN_PLAYER'): ?><?= fa_form('create_player', tr_hidden(['id' => (int) $it['id']]) . tr_btn('Založit hráče', 'btn-ghost h-8!'), 'inline', 'Založit nového hráče „' . (string) ($payload['name'] ?? '') . '“? Ověř, že nejde o jiný zápis existujícího hráče.') ?><?php endif; ?>
</div>
</div>
<details class="mt-2"><summary class="cursor-pointer text-xs text-zinc-500">Data</summary><pre class="mt-2 max-h-64 overflow-auto rounded-xl bg-black/30 p-3 text-[11px]"><?= e(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre></details>
<div class="mt-3 flex flex-wrap items-end gap-2">
<?php if ($it['entity_type'] === 'MATCH' && $it['entity_id']): ?>
<?= fa_form('verify_match', tr_hidden(['match' => (int) $it['entity_id']]) . '<div class="flex gap-1"><input name="note" required minlength="5" maxlength="400" placeholder="Zdroj ověření (URL / poznámka)" class="h-8! w-72 text-xs">' . tr_btn('Ověřit ručně', 'btn-primary h-8!') . '</div>', 'inline', 'Potvrdit výsledek jako VERIFIED? Fantasy body se počítají jen z ověřených dat.') ?>
<?php endif; ?>
<?= fa_form('review', tr_hidden(['id' => (int) $it['id']]) . '<div class="flex gap-1"><input name="note" maxlength="400" placeholder="Poznámka" class="h-8! w-56 text-xs">' . tr_btn('Vyřízeno', 'btn-ghost h-8!', 'decision', 'RESOLVED') . tr_btn('Zamítnout', 'btn-ghost h-8!', 'decision', 'REJECTED') . '</div>') ?>
</div>
</article>
<?php endforeach; ?>
</div>
</section>
