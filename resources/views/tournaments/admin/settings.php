<?php /** @var array<string, mixed> $settings @var array<string, array<string, mixed>> $schema */
$groups = [];
foreach ($schema as $key => $def) {
    $groups[$def['group'] ?? 'Ostatní'][$key] = $def;
}
$field = static function (string $key, array $def, mixed $value): string {
    $id = 'set_' . $key;
    $label = e($def['label']);
    switch ($def['type']) {
        case 'bool':
            return '<label class="m-0! flex items-center justify-between gap-3 py-1 text-sm" for="' . $id . '"><span>' . $label . '</span><input type="hidden" name="__present_' . $key . '" value="1"><input class="switch" type="checkbox" id="' . $id . '" name="' . $key . '" value="1"' . ($value ? ' checked' : '') . '></label>';
        case 'enum':
            $o = '';
            foreach ($def['options'] as $opt) {
                $o .= '<option' . ($opt === $value ? ' selected' : '') . '>' . e($opt) . '</option>';
            }

            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block text-xs">' . $label . '</span><select id="' . $id . '" name="' . $key . '">' . $o . '</select></label>';
        case 'int':
        case 'float':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block text-xs">' . $label . '</span><input id="' . $id . '" name="' . $key . '" type="number" step="' . ($def['type'] === 'int' ? '1' : 'any') . '" min="' . e((string) $def['min']) . '" max="' . e((string) $def['max']) . '" value="' . e((string) $value) . '" required></label>';
        case 'time':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block text-xs">' . $label . '</span><input id="' . $id . '" name="' . $key . '" type="time" value="' . e((string) $value) . '" required></label>';
        case 'list':
            return '<label class="m-0!" for="' . $id . '"><span class="mb-1 block text-xs">' . $label . '</span><input id="' . $id . '" name="' . $key . '" value="' . e(implode(', ', (array) $value)) . '"></label>';
        default:
            return '<label class="m-0!' . ($def['type'] === 'prices' ? ' sm:col-span-2' : '') . '" for="' . $id . '"><span class="mb-1 block text-xs">' . $label . '</span><input id="' . $id . '" name="' . $key . '" value="' . e(is_array($value) ? '' : (string) $value) . '" maxlength="500"></label>';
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
<p class="mt-6 text-sm text-zinc-400">Rozpočet se kontroluje před každým placeným voláním – po vyčerpání se discovery zastaví a položky se vrátí do fronty na později. Časy harmonogramu platí v zadaném časovém pásmu; CRON na serveru stačí spouštět každých 5 minut (<code>php scripts/tournaments-cron.php tick</code>).</p>
<?= tr_form('settings', $inner . '<div class="sticky bottom-4 mt-4">' . tr_btn('Uložit nastavení', 'btn-primary h-11!') . '</div>', 'block') ?>
