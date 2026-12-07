<?php
/**
 * Společný vzhled stránek aplikace.
 * Neutrální tmavé plochy, žlutá jen jako akcent: hlavní tlačítko, aktivní stav a aktuální hodnota v grafu.
 * Stránky nic měnit nemusí: první <header> přímo v <main> se stane hlavičkou stránky.
 */
?>
<style>
#app-main{--ui-surface:#151619;--ui-raised:#1d1e22;--ui-line:rgb(255 255 255 / .07);--ui-line-2:rgb(255 255 255 / .12);--ui-ink:#f4f4f5;--ui-muted:#8e9098;--ui-accent:#faff00}
[data-theme=light] #app-main{--ui-surface:#fff;--ui-raised:#f4f4f5;--ui-line:#00000012;--ui-line-2:#0000001f;--ui-ink:#18181b;--ui-muted:#71717a;--ui-accent:#a16207}
@media (min-width:1024px){#app-main{padding:14px 14px 40px 0!important}}
#app-main>main{max-width:100%!important;margin-inline:0!important}

/* Hlavička stránky: titulek v širokém řezu, popis a akce vpravo, pod tím linka. */
#app-main>main>header:first-of-type{margin-bottom:24px!important;padding:12px 4px 22px;border-bottom:1px solid var(--ui-line);align-items:flex-end}
#app-main>main>header:first-of-type h1{color:var(--ui-ink);font-size:clamp(34px,3.6vw,56px);line-height:.95;font-weight:800;font-stretch:125%;font-variation-settings:"wdth" 125;letter-spacing:-.035em;text-transform:none}
#app-main>main>header:first-of-type p{font-size:15px;color:var(--ui-muted)}
#app-main>main>header:first-of-type :is(.pill,.icon-btn,.btn-ghost){height:42px;font-size:14px;font-weight:600}
#app-main>main>header:first-of-type .icon-btn{width:42px}
@media (max-width:640px){#app-main>main>header:first-of-type{padding:4px 2px 18px;margin-bottom:18px!important}}

/* Popisky: věcné, bez kapitálek. */
#app-main .eyebrow{font-size:13px;font-weight:500;letter-spacing:0;text-transform:none;color:var(--ui-muted)}

/* Panely: plná plocha, tenký okraj, bez gradientu a stínu. */
#app-main .panel{border-radius:20px;background:var(--ui-surface)!important;background-image:none!important;border-color:var(--ui-line)!important;box-shadow:none!important}
#app-main .tile{border-radius:14px;background:var(--ui-raised)!important;box-shadow:none}
#app-main .meter{border-radius:99px}
#app-main a.panel:hover,#app-main .panel-link:hover{border-color:var(--ui-line-2)!important}
#app-main h2{font-weight:800;font-stretch:125%;font-variation-settings:"wdth" 125;letter-spacing:-.025em}

/* Ovládání: aktivní segment bílý, žlutá zůstává jen hlavnímu tlačítku. */
#app-main .seg{background:var(--ui-surface);border-color:var(--ui-line);backdrop-filter:none}
#app-main .seg>.active{background:var(--ui-ink);color:var(--ui-surface);box-shadow:none}
#app-main .seg>.active:hover{color:var(--ui-surface)}
#app-main :is(.pill,.icon-btn,.btn-ghost){background:var(--ui-surface);border-color:var(--ui-line)}
#app-main :is(.pill,.icon-btn,.btn-ghost):hover{border-color:var(--ui-line-2)}
#app-main .btn-primary{box-shadow:none}
#app-main :focus-visible{outline:2px solid var(--ui-accent);outline-offset:2px}

/* Stavebnice: nadpis sekce, buňka s číslem, široké písmo. */
.ios-x{font-weight:800;font-stretch:125%;font-variation-settings:"wdth" 125;letter-spacing:-.03em}
.ios-sec{display:flex;align-items:center;gap:8px;padding:0 4px;font-size:15px;font-weight:600;color:var(--ui-ink,#f4f4f5)}
.ios-sec svg{width:16px;height:16px;color:var(--ui-muted,#8e9098);flex:none}
.ios-sec>span{flex:1;min-width:0}
.ios-sec em{font-style:normal;font-size:13px;font-weight:500;color:var(--ui-muted,#8e9098)}
.ios-sec em b{color:var(--ui-ink,#f4f4f5)}
.ios-cell{display:flex;align-items:center;gap:10px;min-width:0;padding:11px 12px;border-radius:14px;background:var(--ui-raised,#1d1e22)}
.ios-cell>span:last-child{display:flex;flex-direction:column;min-width:0}
.ios-cell strong{font-size:20px;font-weight:700;line-height:1.15;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ios-cell small{font-size:12px;color:var(--ui-muted,#8e9098);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ios-cell-ico{display:grid;place-items:center;width:28px;height:28px;flex:none;border-radius:8px}
.ios-cell-ico svg{width:15px;height:15px}
</style>
