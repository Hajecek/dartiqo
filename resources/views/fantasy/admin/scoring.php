<?php /** @var list<array<string, mixed>> $rules */
$active = array_values(array_filter($rules, static fn (array $r): bool => $r['status'] === 'ACTIVE'));
$template = $active === [] ? '' : (string) json_encode(json_decode((string) $active[0]['rules_json'], true), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>
<section class="panel mt-6">
<h2 class="text-lg">Bodovací pravidla</h2>
<p class="mt-1 text-xs text-zinc-500">Verze se nikdy nepřepisují. Úprava = nový koncept (DRAFT) → aktivace s důvodem. Aktivní verze platí jen pro kola otevřená <b>po</b> aktivaci; otevřená, uzamčená i uzavřená kola počítají podle svého zafixovaného snímku.</p>
<div class="mt-3 space-y-3">
<?php foreach ($rules as $r): ?>
<article class="tile p-4">
<div class="flex flex-wrap items-start justify-between gap-2">
<div><b><?= e($r['profile']) ?> v<?= (int) $r['version'] ?></b> <?= fa_badge($r['status']) ?> <span class="text-xs text-zinc-500">· použito v <?= (int) $r['gameweeks'] ?> kolech · <?= e(tr_ago($r['created_at'])) ?></span>
<?php if ($r['notes']): ?><p class="mt-1 text-xs text-zinc-400"><?= e($r['notes']) ?></p><?php endif; ?></div>
<?php if ($r['status'] === 'DRAFT'): ?><div class="flex flex-wrap gap-1">
<?= fa_form('rule_activate', tr_hidden(['rule' => (int) $r['id']]) . '<div class="flex gap-1">' . fa_reason('Důvod aktivace', 'w-48') . tr_btn('Aktivovat', 'btn-primary h-8!') . '</div>', 'inline', 'Aktivovat verzi? Platí jen pro kola otevřená od teď.') ?>
<?= fa_form('rule_delete', tr_hidden(['rule' => (int) $r['id']]) . tr_btn('Smazat koncept', 'btn-ghost h-8!'), 'inline', 'Smazat koncept?') ?>
</div><?php endif; ?>
</div>
<details class="mt-2"><summary class="cursor-pointer text-xs text-zinc-500">Pravidla</summary><?= fa_json(json_decode((string) $r['rules_json'], true)) ?></details>
</article>
<?php endforeach; ?>
</div>
</section>

<section class="panel mt-4">
<h2 class="text-lg">Nová verze (koncept)</h2>
<p class="mt-1 text-xs text-zinc-500">Kontroluje se struktura: <code>events</code> (MATCH_WIN, MATCH_LOSS, LEG_WON povinné; body −100…100), <code>normalization</code>, <code>major_multiplier</code> 1–3 a pásma průměru.</p>
<?= fa_form('rule_create', '<div class="mt-3 flex flex-wrap gap-2"><select name="profile" class="w-auto! h-9! text-sm"><option>BASIC</option><option>ADVANCED</option></select><input name="notes" maxlength="500" placeholder="Co se mění a proč" class="h-9! w-96 text-sm"></div>'
    . '<textarea name="rules_json" rows="16" required class="mt-2 w-full font-mono text-xs">' . e($template) . '</textarea><div class="mt-2">' . tr_btn('Uložit koncept', 'btn-primary h-9!') . '</div>', 'block') ?>
</section>
