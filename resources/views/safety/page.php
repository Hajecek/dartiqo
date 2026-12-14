<?php
require_once __DIR__ . '/../partials/ui.php';
require_once __DIR__ . '/_helpers.php';
/** @var string $tab @var array<string, string> $tabs @var bool $installed @var array{status: string, message: string}|null $flash */
?>
<main class="mx-auto w-full max-w-6xl">
<a class="link-accent mb-6" href="<?= e(url('/app/career')) ?>"><?= dartiqo_i('back') ?>Kariéra</a>
<header class="flex flex-wrap items-end justify-between gap-3">
<div>
<p class="eyebrow">Safety Shield</p>
<h1>Trust &amp; Safety Center</h1>
<p class="mt-1 text-sm text-zinc-400">Moderace obsahu, reporty, sankce hráčů a nastavení kontrol. Každý zásah se zapisuje do auditu.</p>
</div>
<a class="btn-ghost" href="<?= e(url('/app/admin/career')) ?>"><?= dartiqo_i('gear') ?>Správa kariéry</a>
</header>

<nav class="seg mt-6" aria-label="Sekce Trust &amp; Safety Center">
<?php foreach ($tabs as $key => $label): ?>
<a class="<?= $key === $tab ? 'active' : '' ?>" href="<?= e(tsc_url($key)) ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
</nav>

<?php if ($flash): ?>
<p class="mt-5 rounded-2xl px-4 py-3 text-sm <?= $flash['status'] === 'failed' ? 'bg-rose-500/10 text-rose-300' : 'bg-emerald-500/10 text-emerald-300' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>

<?php if (!$installed): ?>
<section class="panel mt-6">
<h2 class="text-lg">Safety Shield není v databázi nainstalovaný</h2>
<p class="mt-2 text-sm text-zinc-400">V DB Social chybí tabulky moderace (migrace <code>0015_safety_shield.sql</code> a <code>0016_safety_lexicon.sql</code>). Spusť na serveru:</p>
<pre class="tile mt-3 overflow-x-auto p-3 text-xs"><code>php scripts/social-migrate.php</code></pre>
</section>
<?php else: ?>
<?php require __DIR__ . '/' . $tab . '.php'; ?>
<?php endif; ?>
</main>
