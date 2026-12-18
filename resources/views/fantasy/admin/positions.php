<?php /** @var list<array<string, mixed>> $positions @var array<string, mixed> $scoring */ ?>
<section class="panel mt-6">
<h2 class="text-lg">Pozice Tactical Five</h2>
<p class="mt-1 text-xs text-zinc-500">Kódy pozic jsou stálé. Název, ikona, barva a popis se projeví v aplikaci hned; už uzamčené sestavy si drží vzhled z doby uzamčení. Body upravíš v <a class="text-sky-300 hover:underline" href="<?= e(fa_url('matrix')) ?>">matici bodů</a> (platí v<?= (int) $scoring['version'] ?>).</p>
<div class="mt-4 grid gap-3 lg:grid-cols-2">
<?php foreach ($positions as $p): ?>
<article class="tile p-4" style="border-left:4px solid <?= e($p['color']) ?>">
<div class="flex items-center justify-between"><b style="color:<?= e($p['color']) ?>"><?= e($p['name']) ?></b><span class="text-xs text-zinc-500"><?= e($p['code']) ?> · dovednost <?= e($p['skill']) ?></span></div>
<?php
$field = static fn (string $n, string $label, string $v, int $max, string $w = 'w-full'): string => '<label class="text-xs text-zinc-400">' . e($label) . '<input name="' . $n . '" maxlength="' . $max . '" required value="' . e($v) . '" class="h-8! ' . $w . ' text-sm"></label>';
$icons = implode('', array_map(static fn (string $i): string => '<option' . ($i === $p['icon'] ? ' selected' : '') . '>' . e($i) . '</option>', \App\Fantasy\Admin\TacticalAdmin::ICONS));
?>
<?= fa_form('position_update', tr_hidden(['code' => $p['code']]) . '<div class="mt-3 grid gap-2 sm:grid-cols-2">' . $field('name', 'Název', $p['name'], 40) . $field('short_code', 'Zkratka', $p['short_code'], 4)
    . '<label class="text-xs text-zinc-400">Ikona<select name="icon" class="h-8! w-full text-sm">' . $icons . '</select></label>' . $field('color', 'Barva', $p['color'], 7)
    . '<div class="sm:col-span-2">' . $field('tagline', 'Krátký účinek', $p['tagline'], 120) . '</div><div class="sm:col-span-2">' . $field('description', 'Popis', $p['description'], 255) . '</div></div><div class="mt-3 flex flex-wrap gap-2">' . fa_reason('Důvod změny', 'w-48') . tr_btn('Uložit', 'btn-primary h-8!') . '</div>', 'block') ?>
</article>
<?php endforeach; ?>
</div>
</section>
