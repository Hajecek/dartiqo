<?php
$path = app()->request()->path();
$tabs = [
    ['home', 'Přehled', '/app', 'M4 10.5 12 4l8 6.5V20a1 1 0 0 1-1 1h-5v-6h-4v6H5a1 1 0 0 1-1-1v-9.5Z'],
    ['stats', 'Statistiky', '/app/statistics', 'M4 19V9 M10 19V5 M16 19v-6 M22 19V8'],
    ['games', 'Moje hry', '/app/games', 'M8 6h12M8 12h12M8 18h8M4 6h.01M4 12h.01M4 18h.01'],
    ['ranked', 'Ranked', '/app/ranked', 'M12 3 4.5 6v5.5c0 4.6 3.2 8.4 7.5 9.5 4.3-1.1 7.5-4.9 7.5-9.5V6L12 3Z M12 8.5l1.2 2.5 2.7.4-2 1.9.5 2.7-2.4-1.3-2.4 1.3.5-2.7-2-1.9 2.7-.4L12 8.5Z'],
    ['career', 'Kariéra', '/app/career', 'M8 4h8v5a4 4 0 0 1-8 0V4Z M8 6H5a3 3 0 0 0 3 4 M16 6h3a3 3 0 0 1-3 4 M12 13v4 M8 20h8'],
    ['friends', 'Kamarádi', '/app/friends', 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z M22 21v-2a4 4 0 0 0-3-3.87 M16 3.13a4 4 0 0 1 0 7.75'],
    ['profile', 'Profil', '/app/profile', 'M12 12a3.6 3.6 0 1 0 0-7.2 3.6 3.6 0 0 0 0 7.2Z M5.5 20.2a6.5 6.5 0 0 1 13 0'],
];
// Admin: přepínač do administrace. V ní boční lišta ukazuje sekce správy místo sekcí aplikace.
$navUser = auth()->user();
$isAdmin = ($navUser['role'] ?? '') === 'admin' && ($navUser['status'] ?? 'active') === 'active';
$adminMode = $isAdmin && ($path === '/app/admin' || str_starts_with($path, '/app/admin/'));
$pending = $isAdmin ? \App\Safety\Admin\TrustCenter::pendingCounts() : ['queue' => 0, 'reports' => 0, 'appeals' => 0, 'total' => 0];
$shieldPath = 'M12 3 4.5 6v5.5c0 4.6 3.2 8.4 7.5 9.5 4.3-1.1 7.5-4.9 7.5-9.5V6L12 3Z M9 12l2 2 4-4';
$adminTabs = [
    ['overview', 'Přehled', '/app/admin/safety', 'M4 13h6V4H4v9Z M14 20h6v-9h-6v9Z M14 4v4h6V4h-6Z M4 20h6v-4H4v4Z', 0],
    ['queue', 'Fronta ke kontrole', '/app/admin/safety/queue', 'M4 6h16 M4 12h16 M4 18h10', $pending['queue']],
    ['reports', 'Nahlášený obsah', '/app/admin/safety/reports', 'M5 21V4 M5 4h11l-2 4 2 4H5', $pending['reports']],
    ['appeals', 'Odvolání', '/app/admin/safety/appeals', 'M3 12a9 9 0 1 0 3-6.7 M3 4v5h5', $pending['appeals']],
    ['users', 'Hráči a sankce', '/app/admin/safety/users', 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z M19 8v6 M22 11h-6', 0],
    ['keywords', 'Slovník filtru', '/app/admin/safety/keywords', 'M4 7V5h16v2 M9 19h6 M12 5v14', 0],
    ['settings', 'Nastavení kontrol', '/app/admin/safety/settings', 'M4 6h10 M18 6h2 M4 12h4 M12 12h8 M4 18h12 M20 18h0 M16 4v4 M10 10v4 M18 16v4', 0],
    ['health', 'Stav systému', '/app/admin/safety/health', 'M4 12h3l2-5 4 10 2-5h5', 0],
    ['audit', 'Audit zásahů', '/app/admin/safety/audit', 'M9 4h6v3H9z M6 6H5v15h14V6h-1 M9 12h6 M9 16h4', 0],
    ['tournaments', 'Tournament Radar', '/app/admin/tournaments', 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z M12 12l6-6', 0],
];
$adminActive = static function (string $id) use ($path): bool {
    if ($id === 'tournaments') {
        return $path === '/app/admin/tournaments' || str_starts_with($path, '/app/admin/tournaments/');
    }

    return $id === 'overview'
        ? $path === '/app/admin/safety' || $path === '/app/admin'
        : $path === '/app/admin/safety/' . $id;
};
$badge = static fn (int $n): string => $n > 0 ? '<span class="cnt">' . ($n > 99 ? '99+' : $n) . '</span>' : '';
$icon = static function (string $d): string {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . $d . '"/></svg>';
};
$activeFor = static function (string $id) use ($path): bool {
    return match ($id) {
        'profile' => $path === '/app/profile',
        'stats' => $path === '/app/statistics',
        'ranked' => $path === '/app/ranked',
        'games' => $path === '/app/games' || str_starts_with($path, '/app/games/'),
        'career' => $path === '/app/career' || str_starts_with($path, '/app/career/'),
        'friends' => $path === '/app/friends',
        'home' => $path === '/app',
        default => false,
    };
};
?>
<?php require_once __DIR__ . '/ui.php'; ?>
<style>
/* Boční lišta přes celou výšku: vlevo nahoře logo, pod ním sekce, dole účet.
   Nahoře žádné menu. Popisek ikony vyjede po najetí myší. */
@media (min-width:1024px){
html .app-shell,html[data-rail=closed] .app-shell{--rail:4.75rem;--rail-inset:14px}
#app-main>main.dq{max-width:100%}
#app-main{padding-left:0!important;padding-top:14px!important}
}
.side{position:fixed;z-index:40;top:14px;bottom:14px;left:14px;width:4.75rem;flex-direction:column;align-items:center;gap:4px;padding:12px 0;border-radius:28px;background:linear-gradient(180deg,#25282c 0%,#1c1e20 55%,#201f1a 100%);border:1px solid rgb(255 255 255 / .12);box-shadow:0 24px 60px -20px rgb(0 0 0 / .7),inset 0 1px 0 rgb(255 255 255 / .05)}
[data-theme=light] .side{background:#fff;border-color:#00000014;box-shadow:0 20px 50px -24px rgb(0 0 0 / .35)}
.side-logo{display:grid;place-items:center;width:3rem;height:3rem;flex:none;margin-bottom:14px;border-radius:15px;transition:transform .2s}
.side-logo:hover{transform:scale(1.05)}
.side-logo img{width:44px;height:44px;border-radius:13px;box-shadow:0 10px 26px -10px #faff00aa}
.side-nav{display:flex;flex-direction:column;align-items:center;gap:4px}
.side-item{position:relative;display:grid;place-items:center;width:2.9rem;height:2.9rem;flex:none;border-radius:15px;color:rgb(255 255 255 / .62);background:none;border:0;transition:background .18s,color .18s,transform .18s}
[data-theme=light] .side-item{color:#52525b}
.side-item svg{width:20px;height:20px}
.side-item:hover{color:#fff;background:rgb(255 255 255 / .07)}
[data-theme=light] .side-item:hover{color:#18181b;background:#0000000a}
.side-item:active{transform:scale(.92)}
.side-item.active{background:#faff00;color:#000!important;box-shadow:0 8px 24px -8px #faff00aa}
.side-item .tip{position:absolute;left:calc(100% + 14px);top:50%;transform:translate(-6px,-50%);padding:6px 11px;border-radius:999px;background:#fafafa;color:#09090b;font-size:12px;font-weight:600;white-space:nowrap;pointer-events:none;opacity:0;transition:opacity .15s,transform .15s;box-shadow:0 8px 20px rgb(0 0 0 / .35);z-index:2}
.side-item:hover .tip,.side-item:focus-visible .tip{opacity:1;transform:translate(0,-50%)}
.side-sep{width:2rem;height:1px;flex:none;margin:8px 0;background:rgb(255 255 255 / .1)}
[data-theme=light] .side-sep{background:#00000012}
.side-foot{display:flex;flex-direction:column;align-items:center;gap:4px;margin-top:auto}
.side-item.out:hover{color:#fb7185}
.side-item .dot{position:absolute;top:10px;right:10px;width:8px;height:8px;border-radius:50%;background:#fb7185;box-shadow:0 0 0 2px #1a1b1d}
.side-ava{display:grid;place-items:center;width:2.4rem;height:2.4rem;overflow:hidden;border-radius:999px;background:#faff00;color:#000;font-size:14px;font-weight:700;box-shadow:0 0 0 2px rgb(255 255 255 / .12)}
.side-ava img{width:100%;height:100%;object-fit:cover}
.side-item .cnt{position:absolute;top:4px;right:2px;min-width:18px;height:18px;padding:0 5px;border-radius:999px;background:#fb7185;color:#fff;font-size:10px;font-weight:700;line-height:18px;text-align:center;box-shadow:0 0 0 2px #1f2124}
.side-item.active .cnt{box-shadow:0 0 0 2px #faff00}
.side.admin{background:linear-gradient(180deg,#2a1d20 0%,#1c1a1b 55%,#1a1a1c 100%);border-color:rgb(251 113 133 / .28)}
[data-theme=light] .side.admin{background:#fff7f8;border-color:#fb718555}
.side-mode{margin:-6px 0 10px;padding:2px 7px;border-radius:999px;background:rgb(251 113 133 / .16);color:#fda4af;font-size:9.5px;font-weight:700;letter-spacing:.02em}
[data-theme=light] .side-mode{color:#be123c}
.side-item.back{color:#faff00}
.side-item.back:hover{background:rgb(250 255 0 / .1);color:#faff00}
[data-theme=light] .side-item.back{color:#18181b}
.side-item.me{width:auto;height:auto;margin-top:6px;padding:2px;border-radius:999px}
.side-item.me:hover{background:none}
@media (max-height:720px){.side,.side-nav,.side-foot{gap:1px}.side-item{width:2.6rem;height:2.6rem}.side-logo{margin-bottom:8px}}
@media (prefers-reduced-motion:reduce){.side *{transition:none!important}}
</style>
<?php
$gear = 'M12 15.2a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4Z M12 3.5v2 M12 18.5v2 M4.8 6.2l1.5 1.5 M17.7 16.3l1.5 1.5 M3.5 12h2 M18.5 12h2 M4.8 17.8l1.5-1.5 M17.7 7.7l1.5-1.5';
$sideTabs = array_values(array_filter($tabs, static fn (array $t): bool => $t[0] !== 'profile'));
$item = static function (string $label, string $href, string $svg, bool $on, string $extra = '', int $count = 0) use ($badge): string {
    $aria = $count > 0 ? $label . ', čeká ' . $count : $label;
    return '<a class="side-item' . ($on ? ' active' : '') . $extra . '" href="' . e(url($href)) . '" aria-label="' . e($aria) . '"' . ($on ? ' aria-current="page"' : '') . '>' . $svg . $badge($count) . '<span class="tip">' . e($label) . '</span></a>';
};
?>
<?php if ($adminMode): ?>
<aside class="side admin hidden lg:flex" aria-label="Menu administrace">
<a class="side-logo" href="<?= e(url('/app')) ?>" aria-label="Dartiqo, zpět do aplikace"><img src="<?= e(asset('images/logo.png')) ?>" alt=""></a>
<span class="side-mode">Admin</span>
<nav class="side-nav" aria-label="Trust &amp; Safety">
<?php foreach ($adminTabs as [$id, $label, $href, $d, $count]): ?>
<?= $item($label, $href, $icon($d), $adminActive($id), '', $count) ?>
<?php endforeach; ?>
</nav>
<span class="side-sep" aria-hidden="true"></span>
<nav class="side-nav" aria-label="Další správa">
<?= $item('Správa kariéry', '/app/admin/career', $icon('M8 4h8v5a4 4 0 0 1-8 0V4Z M8 6H5a3 3 0 0 0 3 4 M16 6h3a3 3 0 0 1-3 4 M12 13v4 M8 20h8'), $path === '/app/admin/career') ?>
<?= $item('Zpět do aplikace', '/app', $icon('M15 18l-6-6 6-6'), false, ' back') ?>
</nav>
<?php else: ?>
<aside class="side hidden lg:flex" aria-label="Hlavní menu">
<a class="side-logo" href="<?= e(url('/app')) ?>" aria-label="Dartiqo, přehled"><img src="<?= e(asset('images/logo.png')) ?>" alt=""></a>
<nav class="side-nav" aria-label="Sekce">
<?php foreach ($sideTabs as [$id, $label, $href, $d]): ?>
<?= $item($label, $href, $icon($d), $activeFor($id)) ?>
<?php endforeach; ?>
</nav>
<span class="side-sep" aria-hidden="true"></span>
<nav class="side-nav" aria-label="Rychlé akce">
<?= $item('Najít hráče', '/app/friends?find=1', $icon('M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Z M20 20l-4-4'), false) ?>
<?= $item('Živý zápas', '/app/live', $icon('M4 12h3l2-5 4 10 2-5h5'), $path === '/app/live') ?>
<?= $item('Žádosti o přátelství', '/app/friends?folder=requests', $icon('M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9 M10.3 21a1.94 1.94 0 0 0 3.4 0'), false) ?>
</nav>
<?php if ($isAdmin): ?>
<span class="side-sep" aria-hidden="true"></span>
<nav class="side-nav" aria-label="Administrace">
<?= $item('Administrace', '/app/admin', $icon($shieldPath), false, '', $pending['total']) ?>
</nav>
<?php endif; ?>
<?php endif; ?>
<div class="side-foot">
<?= dartiqo_theme_toggle('side-item') ?>
<?= $item('Nastavení', '/app/settings', $icon($gear), $path === '/app/settings') ?>
<button class="side-item out" type="button" data-logout aria-label="Odhlásit se"><?= $icon('M10 7V5H5v14h5v-2 M10 12h9 M16 8l4 4-4 4') ?><span class="tip">Odhlásit se</span></button>
<a class="side-item me<?= $path === '/app/profile' ? ' active' : '' ?>" href="<?= e(url('/app/profile')) ?>" aria-label="Můj profil"><span class="side-ava" data-player-avatar>A</span><span class="tip" data-player-full>Profil</span></a>
</div>
</aside>
<?php
// Mobil: v administraci její sekce, jinak sekce aplikace (admin má navíc vstup do administrace).
if ($adminMode) {
    $mobileTabs = [['back', 'Aplikace', '/app', 'M15 18l-6-6 6-6', 0, false]];
    foreach (array_slice($adminTabs, 0, 5) as [$id, $label, $href, $d, $count]) {
        $mobileTabs[] = [$id, explode(' ', $label)[0], $href, $d, $count, $adminActive($id)];
    }
    $mobileTabs[] = ['settings', 'Nastavení', '/app/admin/safety/settings', $adminTabs[6][3], 0, $adminActive('settings')];
} else {
    $mobileTabs = array_map(static fn (array $t): array => [$t[0], $t[1], $t[2], $t[3], 0, $activeFor($t[0])], $tabs);
    if ($isAdmin) {
        $mobileTabs[] = ['admin', 'Admin', '/app/admin', $shieldPath, $pending['total'], false];
    }
}
?>
<nav class="fixed inset-x-0 bottom-0 z-40 grid <?= count($mobileTabs) > 7 ? 'grid-cols-8' : 'grid-cols-7' ?> border-t <?= $adminMode ? 'border-rose-400/25' : 'border-white/10' ?> bg-zinc-950/95 px-1 py-1 backdrop-blur-xl lg:hidden [&_a]:relative [&_a]:flex [&_a]:flex-col [&_a]:items-center [&_a]:gap-1 [&_a]:py-1 [&_a]:text-[10px] [&_a]:text-zinc-500 [&_a.active]:text-accent [&_svg]:size-5" aria-label="<?= $adminMode ? 'Sekce administrace' : 'Hlavní sekce' ?>">
<?php foreach ($mobileTabs as [$id, $label, $href, $d, $count, $on]): ?>
<a class="<?= $on ? 'active' : '' ?>" data-tab="<?= e($id) ?>" href="<?= e(url($href)) ?>"<?= $count > 0 ? ' aria-label="' . e($label . ', čeká ' . $count) . '"' : '' ?>><?= $icon($d) ?><span><?= e($label) ?></span><?php if ($count > 0): ?><span class="absolute top-0 right-[18%] min-w-4 rounded-full bg-rose-400 px-1 text-[9px] leading-4 font-bold text-white"><?= $count > 99 ? '99+' : $count ?></span><?php endif; ?></a>
<?php endforeach; ?>
</nav>
