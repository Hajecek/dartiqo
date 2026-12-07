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
$icon = static function (string $d): string {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . $d . '"/></svg>';
};
$activeFor = static function (string $id) use ($path): bool {
    return match ($id) {
        'profile' => $path === '/app/profile',
        'stats' => $path === '/app/statistics',
        'ranked' => $path === '/app/ranked',
        'games' => $path === '/app/games' || str_starts_with($path, '/app/games/'),
        'career' => $path === '/app/career' || str_starts_with($path, '/app/career/') || $path === '/app/admin/career',
        'friends' => $path === '/app/friends',
        'home' => $path === '/app',
        default => false,
    };
};
?>
<?php require_once __DIR__ . '/ui.php'; ?>
<style>
/* Rozvržení aplikace: nahoře lišta s logem, záložkami uprostřed a ikonami vpravo,
   vlevo úzká kapsle s rychlými akcemi. Vybraná položka je bílá, žlutá patří jen akcím. */
@media (min-width:1024px){
html .app-shell,html[data-rail=closed] .app-shell{--rail:3.5rem;--rail-inset:.75rem}
#app-main>main.dq{max-width:100%}
#app-main{padding-top:86px!important}
}
.topbar{--nv-surface:#151619;--nv-line:rgb(255 255 255 / .08);--nv-ink:#f4f4f5;--nv-muted:#8e9098;position:absolute;z-index:41;top:12px;left:var(--rail-inset,.75rem);right:14px;height:60px;align-items:center;gap:16px}
[data-theme=light] .topbar,[data-theme=light] .dock{--nv-surface:#fff;--nv-line:#00000014;--nv-ink:#18181b;--nv-muted:#71717a}
.tb-brand{display:flex;align-items:center;gap:11px;min-width:0;flex:none;color:inherit}
.tb-brand img{width:40px;height:40px;border-radius:12px}
.tb-brand strong{display:block;font-family:var(--font-display);font-size:22px;font-weight:700;letter-spacing:-.04em;line-height:1}
.tb-brand small{display:block;margin-top:3px;font-size:12px;color:var(--nv-muted)}
.tb-tabs{display:flex;align-items:center;gap:2px;margin:0 auto;padding:4px;border-radius:999px;background:var(--nv-surface);border:1px solid var(--nv-line);overflow-x:auto;scrollbar-width:none;max-width:100%}
.tb-tabs::-webkit-scrollbar{display:none}
.tb-tabs a{display:inline-flex;align-items:center;gap:8px;height:40px;padding:0 18px;border-radius:999px;font-size:14px;font-weight:500;white-space:nowrap;color:var(--nv-muted);transition:background .18s,color .18s}
.tb-tabs a:hover{color:var(--nv-ink)}
.tb-tabs a.active{background:var(--nv-ink);color:var(--nv-surface)!important;font-weight:600}
.tb-tabs a b{display:grid;place-items:center;min-width:22px;height:20px;padding:0 6px;border-radius:999px;background:#fb7185;color:#fff;font-size:11px}
.tb-tools{display:flex;align-items:center;gap:8px;flex:none}
.tb-ico{position:relative;display:grid;place-items:center;width:42px;height:42px;border-radius:999px;color:var(--nv-ink);background:var(--nv-surface);border:1px solid var(--nv-line);transition:border-color .18s,color .18s,transform .18s}
.tb-ico:hover{border-color:rgb(255 255 255 / .2)}
[data-theme=light] .tb-ico:hover{border-color:#00000033}
.tb-ico:active{transform:scale(.94)}
.tb-ico svg{width:18px;height:18px}
.tb-ico.danger{color:var(--nv-muted)}
.tb-ico.danger:hover{color:#fb7185;border-color:rgb(251 113 133 / .4)}
.tb-ico .dot{position:absolute;top:8px;right:9px;width:8px;height:8px;border-radius:50%;background:#fb7185;box-shadow:0 0 0 2px var(--nv-surface)}
.tb-avatar{display:grid;place-items:center;width:44px;height:44px;overflow:hidden;border-radius:999px;background:var(--nv-surface);color:var(--nv-ink);font-weight:700;box-shadow:0 0 0 1px var(--nv-line)}
.tb-avatar img{width:100%;height:100%;object-fit:cover}
@media (max-width:1279px){.tb-brand small{display:none}.tb-tabs a{padding:0 13px}}

.dock{--nv-surface:#151619;--nv-line:rgb(255 255 255 / .08);--nv-ink:#f4f4f5;--nv-muted:#8e9098;position:fixed;z-index:40;left:var(--rail-inset,.75rem);top:calc(50% + 43px);transform:translateY(-50%);width:3.5rem;flex-direction:column;align-items:center;gap:4px;padding:8px 0;border-radius:999px;background:var(--nv-surface);border:1px solid var(--nv-line)}
.dock-item{position:relative;display:grid;place-items:center;width:2.5rem;height:2.5rem;flex:none;border-radius:999px;color:var(--nv-muted);background:none;border:0;transition:background .18s,color .18s,transform .18s}
.dock-item svg{width:19px;height:19px}
.dock-item:hover{color:var(--nv-ink);background:rgb(255 255 255 / .06)}
[data-theme=light] .dock-item:hover{background:#0000000a}
.dock-item:active{transform:scale(.92)}
.dock-item.search{color:#000;background:#faff00;margin-bottom:2px}
.dock-item.search:hover{color:#000;background:#faff00;filter:brightness(1.05)}
.dock-item.active{background:var(--nv-ink);color:var(--nv-surface)}
.dock-item .dock-tip{position:absolute;left:calc(100% + 16px);top:50%;transform:translate(-6px,-50%);padding:6px 11px;border-radius:999px;background:var(--nv-ink);color:var(--nv-surface);font-size:12px;font-weight:600;white-space:nowrap;pointer-events:none;opacity:0;transition:opacity .15s,transform .15s}
.dock-item:hover .dock-tip,.dock-item:focus-visible .dock-tip{opacity:1;transform:translate(0,-50%)}
.dock-sep{width:1.8rem;height:1px;flex:none;margin:5px 0;background:var(--nv-line)}
@media (max-height:640px){.dock{gap:2px}.dock-item{width:2.3rem;height:2.3rem}}
nav.app-tabbar a.active{color:var(--color-zinc-100)!important}
@media (prefers-reduced-motion:reduce){.tb-ico,.dock-item,.dock-tip{transition:none}}
</style>
<?php
$gear = 'M12 15.2a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4Z M12 3.5v2 M12 18.5v2 M4.8 6.2l1.5 1.5 M17.7 16.3l1.5 1.5 M3.5 12h2 M18.5 12h2 M4.8 17.8l1.5-1.5 M17.7 7.7l1.5-1.5';
$topTabs = array_values(array_filter($tabs, static fn (array $t): bool => $t[0] !== 'profile'));
$rail = [
    ['search', 'Najít hráče', '/app/friends?find=1', 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Z M20 20l-4-4', $path === '/app/friends' && (string) app()->request()->input('find') === '1'],
    ['plus', 'Přidat kamaráda', '/app/friends?folder=requests', 'M12 5v14 M5 12h14', false],
    ['star', 'Ranked', '/app/ranked', 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9L12 3.5Z', false],
    ['live', 'Živý zápas', '/app/live', 'M4 12h3l2-5 4 10 2-5h5', false],
    ['games', 'Moje hry', '/app/games', 'M8 6h12M8 12h12M8 18h8M4 6h.01M4 12h.01M4 18h.01', false],
    ['stats', 'Statistiky', '/app/statistics', 'M5 20h14 M7 16v-4 M12 16V8 M17 16v-6', false],
    ['career', 'Kariéra', '/app/career', 'M8 4h8v5a4 4 0 0 1-8 0V4Z M8 6H5a3 3 0 0 0 3 4 M16 6h3a3 3 0 0 1-3 4 M12 13v4 M8 20h8', false],
    ['profile', 'Profil', '/app/profile', 'M12 12a3.6 3.6 0 1 0 0-7.2 3.6 3.6 0 0 0 0 7.2Z M5.5 20.2a6.5 6.5 0 0 1 13 0', $path === '/app/profile'],
    ['settings', 'Nastavení', '/app/settings', $gear, $path === '/app/settings'],
];
?>
<header class="topbar hidden lg:flex" aria-label="Dartiqo">
<a class="tb-brand" href="<?= e(url('/app')) ?>"><img src="<?= e(asset('images/logo.png')) ?>" alt=""><span><strong>dartiqo</strong><small data-player-user>Hráč</small></span></a>
<nav class="tb-tabs" aria-label="Sekce">
<?php foreach ($topTabs as [$id, $label, $href]): ?>
<a class="<?= $activeFor($id) ? 'active' : '' ?>" data-tab="<?= e($id) ?>" href="<?= e(url($href)) ?>"<?= $activeFor($id) ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
</nav>
<div class="tb-tools">
<a class="tb-ico" href="<?= e(url('/app/live')) ?>" aria-label="Živý zápas" title="Živý zápas"><?= $icon('M4 12h3l2-5 4 10 2-5h5') ?></a>
<a class="tb-ico" href="<?= e(url('/app/friends?folder=requests')) ?>" aria-label="Žádosti o přátelství" title="Žádosti o přátelství"><?= $icon('M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9 M10.3 21a1.94 1.94 0 0 0 3.4 0') ?></a>
<?= dartiqo_theme_toggle('tb-ico') ?>
<button class="tb-ico danger" type="button" data-logout aria-label="Odhlásit se" title="Odhlásit se"><?= $icon('M10 7V5H5v14h5v-2 M10 12h9 M16 8l4 4-4 4') ?></button>
<a class="tb-avatar" href="<?= e(url('/app/profile')) ?>" aria-label="Můj profil" title="Můj profil" data-player-avatar>A</a>
</div>
</header>
<aside id="app-dock" class="dock hidden lg:flex" aria-label="Rychlé akce">
<?php foreach ($rail as $i => [$id, $label, $href, $d, $on]): ?>
<?php if ($i === 3 || $i === 7): ?><span class="dock-sep" aria-hidden="true"></span><?php endif; ?>
<a class="dock-item<?= $id === 'search' ? ' search' : '' ?><?= $on ? ' active' : '' ?>" href="<?= e(url($href)) ?>" aria-label="<?= e($label) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= $icon($d) ?><span class="dock-tip"><?= e($label) ?></span></a>
<?php endforeach; ?>
</aside>
<nav class="app-tabbar fixed inset-x-0 bottom-0 z-40 grid grid-cols-7 border-t border-white/10 bg-zinc-950/95 px-1 py-1 backdrop-blur-xl lg:hidden [&_a]:flex [&_a]:flex-col [&_a]:items-center [&_a]:gap-1 [&_a]:py-1 [&_a]:text-[10px] [&_a]:text-zinc-500 [&_a.active]:text-accent [&_svg]:size-5" aria-label="Hlavní sekce">
<?php foreach ($tabs as [$id, $label, $href, $d]): ?>
<a class="<?= $activeFor($id) ? 'active' : '' ?>" data-tab="<?= e($id) ?>" href="<?= e(url($href)) ?>"><?= $icon($d) ?><span><?= e($label) ?></span></a>
<?php endforeach; ?>
</nav>
