<?php /** @var array<string, array<string, mixed>> $schema @var array<string, mixed> $settings @var array<string, array<string, mixed>> $secrets @var bool $encryption */
$groups = [];
foreach ($schema as $key => $def) {
    $groups[$def['group'] ?? 'Ostatní'][$key] = $def;
}
$field = static function (string $key, array $def, mixed $value): string {
    $id = 'fs_' . $key;
    $label = e($def['label']);
    switch ($def['type']) {
        case 'bool':
            return '<div class="py-1">' . fa_check($key, (bool) $value, $def['label']) . '</div>';
        case 'enum':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block text-xs">' . $label . '</span><select id="' . $id . '" name="' . $key . '">' . implode('', array_map(static fn (string $o): string => '<option' . ($o === $value ? ' selected' : '') . '>' . e($o) . '</option>', $def['options'])) . '</select></label>';
        case 'int':
        case 'float':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block text-xs">' . $label . '</span><input id="' . $id . '" name="' . $key . '" type="number" step="' . ($def['type'] === 'int' ? '1' : 'any') . '" min="' . e((string) $def['min']) . '" max="' . e((string) $def['max']) . '" value="' . e((string) $value) . '" required></label>';
        case 'list':
            return '<label class="m-0! sm:col-span-2" for="' . $id . '"><span class="mb-1 block text-xs">' . $label . '</span><input id="' . $id . '" name="' . $key . '" value="' . e(is_array($value) ? implode(',', $value) : (string) $value) . '"></label>';
        default:
            return '<label class="m-0! sm:col-span-2" for="' . $id . '"><span class="mb-1 block text-xs">' . $label . '</span><input id="' . $id . '" name="' . $key . '" value="' . e((string) $value) . '" maxlength="500"></label>';
    }
};
$inner = '';
foreach ($groups as $group => $defs) {
    $inner .= '<section class="panel mt-4"><h2 class="text-base">' . e($group) . '</h2><div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">';
    foreach ($defs as $key => $def) {
        $inner .= $field($key, $def, $settings[$key] ?? null);
    }
    $inner .= '</div></section>';
}
?>
<section class="panel mt-6">
<h2 class="text-lg">API klíče</h2>
<p class="mt-1 text-xs text-zinc-500">Klíče se ukládají šifrovaně (AES-256-GCM, klíč <code>FANTASY_SECRETS_KEY</code> v .env serveru) a nikdy se neposílají do prohlížeče ani aplikace – vidíš jen poslední 4 znaky. Bez <code>FANTASY_SECRETS_KEY</code> platí jen klíče z prostředí serveru.</p>
<?php if (!$encryption): ?><p class="mt-2 text-xs text-amber-200">Na serveru chybí FANTASY_SECRETS_KEY – ukládání z administrace je vypnuté.</p><?php endif; ?>
<div class="mt-3 space-y-3">
<?php foreach ($secrets as $name => $s): ?>
<div class="tile flex flex-wrap items-end justify-between gap-3 p-3">
<div><b class="text-sm"><?= e($s['label']) ?></b><div class="text-xs text-zinc-500"><?= $s['set'] ? 'nastaveno ' . e((string) $s['hint']) . ' · ' . e($s['origin']) : 'nenastaveno' ?></div></div>
<div class="flex flex-wrap gap-2">
<?= fa_form('secret_set', tr_hidden(['name' => $name]) . '<div class="flex gap-1"><input name="value" type="password" autocomplete="off" required class="h-8! w-64 text-xs" placeholder="nový klíč"' . ($encryption ? '' : ' disabled') . '>' . tr_btn('Uložit', 'btn-ghost h-8!') . '</div>') ?>
<?= $s['origin'] === 'administrace' ? fa_form('secret_delete', tr_hidden(['name' => $name]) . tr_btn('Smazat', 'btn-ghost h-8!'), 'inline', 'Smazat klíč z administrace?') : '' ?>
</div></div>
<?php endforeach; ?>
</div>
</section>
<?= fa_form('settings', $inner . '<div class="sticky bottom-4 mt-4">' . tr_btn('Uložit nastavení', 'btn-primary h-11!') . '</div>', 'block') ?>
