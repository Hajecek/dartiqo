<?php
/** @var array<string, mixed> $state */
/** @var string $section */
$base = '/app/career/' . $state['career']['id'];
$tabs = [
    'overview' => ['Přehled', $base],
    'rankings' => ['Žebříčky', $base . '/rankings'],
    'players' => ['Hráči', $base . '/players'],
    'finance' => ['Finance', $base . '/finance'],
    'training' => ['Trénink', $base . '/training'],
    'career' => ['Kariéra', $base . '/career'],
];
$activeTab = match ($section ?? 'overview') {
    'player' => 'players',
    'tournament' => 'overview',
    default => $section ?? 'overview',
};
?>
<nav class="seg mb-6" aria-label="Sekce kariéry">
<?php foreach ($tabs as $key => [$label, $href]): ?>
<a class="<?= $key === $activeTab ? 'active' : '' ?>" href="<?= e(url($href)) ?>"<?= $key === $activeTab ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
</nav>
