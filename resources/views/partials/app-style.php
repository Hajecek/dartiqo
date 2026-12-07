<?php
/**
 * Společný vzhled stránek aplikace.
 * Obsah leží na jedné desce vedle boční lišty. Panely jsou plné plochy s tenkým okrajem,
 * vybraná položka je bílá a žlutá zůstává hlavní akci. Výhra a prohra mají barvy terče.
 * Stránky nic měnit nemusí: první <header> přímo v <main> se stane hlavičkou stránky.
 */
?>
<style>
:root{--ui-sheet:#111113;--ui-panel:#19191c;--ui-raised:#232327;--ui-line:rgb(255 255 255 / .07);--ui-line-2:rgb(255 255 255 / .13);--ui-ink:#f4f4f5;--ui-muted:#8b8b93;--ui-accent:#faff00;--ui-win:#2fbf71;--ui-loss:#e5484d}
[data-theme=light]{--ui-sheet:#f8f8f9;--ui-panel:#fff;--ui-raised:#f1f1f3;--ui-line:#00000012;--ui-line-2:#00000024;--ui-ink:#18181b;--ui-muted:#6b6b73;--ui-accent:#8a6d00}
#app-main>main{max-width:100%!important;margin-inline:0!important}

/* Hlavička stránky: titulek, popis, akce vpravo, pod tím linka. */
#app-main>main>header:first-of-type{margin-bottom:28px!important;padding:0 0 22px;border-bottom:1px solid var(--ui-line);align-items:flex-end}
#app-main>main>header:first-of-type h1{color:var(--ui-ink);font-size:clamp(30px,2.8vw,40px);line-height:1;font-weight:800;font-stretch:125%;font-variation-settings:"wdth" 125;letter-spacing:-.035em;text-transform:none}
#app-main>main>header:first-of-type p{font-size:14px;color:var(--ui-muted)}
#app-main>main>header:first-of-type :is(.pill,.icon-btn,.btn-ghost){height:38px;font-size:13px;font-weight:600}
#app-main>main>header:first-of-type .icon-btn{width:38px}
@media (max-width:640px){#app-main>main>header:first-of-type{padding-bottom:16px;margin-bottom:20px!important}}

#app-main .eyebrow{font-size:13px;font-weight:500;letter-spacing:0;text-transform:none;color:var(--ui-muted)}
#app-main .panel{border-radius:16px;background:var(--ui-panel)!important;background-image:none!important;border-color:var(--ui-line)!important;box-shadow:none!important}
#app-main .tile{border-radius:12px;background:var(--ui-raised)!important;box-shadow:none}
#app-main .meter{border-radius:99px}
#app-main a.panel:hover,#app-main .panel-link:hover{border-color:var(--ui-line-2)!important}
#app-main h2{font-weight:700;letter-spacing:-.015em}
#app-main .seg{background:var(--ui-panel);border-color:var(--ui-line);backdrop-filter:none}
#app-main .seg>.active{background:var(--ui-ink);color:var(--ui-sheet);box-shadow:none}
#app-main .seg>.active:hover{color:var(--ui-sheet)}
#app-main :is(.pill,.icon-btn,.btn-ghost){background:var(--ui-panel);border-color:var(--ui-line)}
#app-main :is(.pill,.icon-btn,.btn-ghost):hover{border-color:var(--ui-line-2)}
#app-main .btn-primary{box-shadow:none}
#app-main :focus-visible{outline:2px solid var(--ui-ink);outline-offset:2px}

/* Stavebnice: nadpis sekce, buňka s číslem, široké písmo. */
.ios-x{font-weight:800;font-stretch:125%;font-variation-settings:"wdth" 125;letter-spacing:-.03em}
.ios-sec{display:flex;align-items:center;gap:8px;padding:0 2px;font-size:15px;font-weight:600;color:var(--ui-ink)}
.ios-sec svg{width:16px;height:16px;color:var(--ui-muted);flex:none}
.ios-sec>span{flex:1;min-width:0}
.ios-sec em{font-style:normal;font-size:13px;font-weight:500;color:var(--ui-muted)}
.ios-sec em b{color:var(--ui-ink)}
.ios-cell{display:flex;align-items:center;gap:10px;min-width:0;padding:11px 12px;border-radius:12px;background:var(--ui-raised)}
.ios-cell>span:last-child{display:flex;flex-direction:column;min-width:0}
.ios-cell strong{font-size:20px;font-weight:700;line-height:1.15;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ios-cell small{font-size:12px;color:var(--ui-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ios-cell-ico{display:grid;place-items:center;width:28px;height:28px;flex:none;border-radius:8px}
.ios-cell-ico svg{width:15px;height:15px}
</style>
