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
<?php
$gear = 'M12 15.2a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4Z M12 3.5v2 M12 18.5v2 M4.8 6.2l1.5 1.5 M17.7 16.3l1.5 1.5 M3.5 12h2 M18.5 12h2 M4.8 17.8l1.5-1.5 M17.7 7.7l1.5-1.5';
$requests = (int) ($incomingFriends ?? 0);
$main = array_values(array_filter($tabs, static fn (array $t): bool => $t[0] !== 'profile'));
$account = [
    ['profile', 'Profil', '/app/profile', $tabs[6][3], $path === '/app/profile'],
    ['settings', 'Nastavení', '/app/settings', $gear, $path === '/app/settings'],
];
?>
<style>
/* Rozvržení: vlevo plná boční lišta na podkladu, vpravo obsah jako jedna zaoblená deska. */
@media (min-width:1024px){
html .app-shell,html[data-rail=closed] .app-shell{--rail:15rem;--rail-inset:0rem}
body[data-app]{background:var(--sb-canvas)}
#app-main{margin:10px 10px 10px var(--rail)!important;min-height:calc(100svh - 20px);padding:30px 38px 56px!important;border-radius:22px;background:var(--ui-sheet);border:1px solid var(--ui-line)}
}
:root{--sb-canvas:#0a0a0b;--sb-ink:#f4f4f5;--sb-muted:#8b8b93;--sb-hover:rgb(255 255 255 / .05);--sb-on:rgb(255 255 255 / .08);--sb-line:rgb(255 255 255 / .07)}
[data-theme=light]{--sb-canvas:#ececee;--sb-ink:#18181b;--sb-muted:#6b6b73;--sb-hover:#0000000a;--sb-on:#fff;--sb-line:#00000012}
.sb{position:fixed;z-index:40;inset:0 auto 0 0;width:15rem;flex-direction:column;padding:18px 12px 12px 14px;color:var(--sb-ink)}
.sb-brand{display:flex;align-items:center;gap:10px;padding:2px 6px 18px}
.sb-brand img{width:32px;height:32px;border-radius:9px}
.sb-brand strong{font-family:var(--font-display);font-size:21px;font-weight:700;letter-spacing:-.04em;line-height:1}
.sb-find{display:flex;align-items:center;gap:10px;height:38px;margin-bottom:14px;padding:0 12px;border-radius:10px;font-size:14px;color:var(--sb-muted);background:var(--sb-hover);border:1px solid var(--sb-line);transition:border-color .15s,color .15s}
.sb-find:hover{color:var(--sb-ink);border-color:rgb(255 255 255 / .14)}
.sb-find svg{width:16px;height:16px}
.sb-nav{display:flex;flex-direction:column;gap:2px}
.sb-nav+.sb-nav{margin-top:14px;padding-top:14px;border-top:1px solid var(--sb-line)}
.sb-link{display:flex;align-items:center;gap:11px;height:40px;padding:0 10px;border-radius:10px;font-size:14px;font-weight:500;color:var(--sb-muted);transition:background .15s,color .15s}
.sb-link svg{width:18px;height:18px;flex:none}
.sb-link:hover{color:var(--sb-ink);background:var(--sb-hover)}
.sb-link.active{color:var(--sb-ink)!important;background:var(--sb-on);font-weight:600}
[data-theme=light] .sb-link.active{box-shadow:0 1px 2px #0000000f}
.sb-link.active svg{color:var(--sb-ink)}
.sb-link span{flex:1;min-width:0}
.sb-link b{display:grid;place-items:center;min-width:20px;height:20px;padding:0 6px;border-radius:99px;background:#e5484d;color:#fff;font-size:11px}
.sb-live{display:flex;align-items:center;gap:10px;margin-top:auto;padding:12px;border-radius:14px;background:var(--sb-hover);border:1px solid var(--sb-line);font-size:13px;color:var(--sb-muted);transition:border-color .15s}
.sb-live:hover{border-color:rgb(255 255 255 / .14)}
.sb-live strong{display:block;font-size:14px;color:var(--sb-ink)}
.sb-live i{width:8px;height:8px;flex:none;border-radius:50%;background:#e5484d;box-shadow:0 0 0 4px rgb(229 72 77 / .18)}
.sb-me{display:flex;align-items:center;gap:10px;margin-top:10px;padding:8px 4px 0 6px}
.sb-ava{display:grid;place-items:center;width:34px;height:34px;flex:none;overflow:hidden;border-radius:50%;background:var(--sb-on);font-size:14px;font-weight:700}
.sb-ava img{width:100%;height:100%;object-fit:cover}
.sb-me>span{flex:1;min-width:0;line-height:1.2}
.sb-me strong{display:block;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sb-me small{display:block;font-size:12px;color:var(--sb-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sb-btn{display:grid;place-items:center;width:30px;height:30px;flex:none;border-radius:8px;color:var(--sb-muted);background:none;border:0;transition:background .15s,color .15s}
.sb-btn:hover{color:var(--sb-ink);background:var(--sb-hover)}
.sb-btn.out:hover{color:#e5484d}
.sb-btn svg{width:16px;height:16px}
nav.app-tabbar a.active{color:var(--color-zinc-100)!important}
@media (max-height:700px){.sb-link{height:36px}.sb-live{display:none}}
@media (prefers-reduced-motion:reduce){.sb *{transition:none!important}}
</style>
<aside class="sb hidden lg:flex" aria-label="Hlavní menu">
<a class="sb-brand" href="<?= e(url('/app')) ?>"><img src="<?= e(asset('images/logo.png')) ?>" alt=""><strong>dartiqo</strong></a>
<a class="sb-find" href="<?= e(url('/app/friends?find=1')) ?>"><?= $icon('M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Z M20 20l-4-4') ?>Najít hráče</a>
<nav class="sb-nav" aria-label="Sekce">
<?php foreach ($main as [$id, $label, $href, $d]): $on = $activeFor($id); ?>
<a class="sb-link<?= $on ? ' active' : '' ?>" data-tab="<?= e($id) ?>" href="<?= e(url($href)) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= $icon($d) ?><span><?= e($label) ?></span><?php if ($id === 'friends' && $requests > 0): ?><b><?= $requests ?></b><?php endif; ?></a>
<?php endforeach; ?>
</nav>
<nav class="sb-nav" aria-label="Účet">
<?php foreach ($account as [$id, $label, $href, $d, $on]): ?>
<a class="sb-link<?= $on ? ' active' : '' ?>" href="<?= e(url($href)) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= $icon($d) ?><span><?= e($label) ?></span></a>
<?php endforeach; ?>
</nav>
<a class="sb-live" href="<?= e(url('/app/live')) ?>"><i aria-hidden="true"></i><span><strong>Živý zápas</strong>Sleduj skóre z aplikace</span></a>
<div class="sb-me">
<a class="sb-ava" href="<?= e(url('/app/profile')) ?>" aria-label="Můj profil" data-player-avatar>A</a>
<span><strong data-player-full>Hráč</strong><small data-player-user></small></span>
<?= dartiqo_theme_toggle('sb-btn') ?>
<button class="sb-btn out" type="button" data-logout aria-label="Odhlásit se" title="Odhlásit se"><?= $icon('M10 7V5H5v14h5v-2 M10 12h9 M16 8l4 4-4 4') ?></button>
</div>
</aside>
<nav class="app-tabbar fixed inset-x-0 bottom-0 z-40 grid grid-cols-7 border-t border-white/10 bg-zinc-950/95 px-1 py-1 backdrop-blur-xl lg:hidden [&_a]:flex [&_a]:flex-col [&_a]:items-center [&_a]:gap-1 [&_a]:py-1 [&_a]:text-[10px] [&_a]:text-zinc-500 [&_a.active]:text-accent [&_svg]:size-5" aria-label="Hlavní sekce">
<?php foreach ($tabs as [$id, $label, $href, $d]): ?>
<a class="<?= $activeFor($id) ? 'active' : '' ?>" data-tab="<?= e($id) ?>" href="<?= e(url($href)) ?>"><?= $icon($d) ?><span><?= e($label) ?></span></a>
<?php endforeach; ?>
</nav>
