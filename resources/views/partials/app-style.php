<?php
/**
 * Společný vzhled stránek aplikace podle domovské obrazovky iOS:
 * obsah přes celou šířku, hlavička stránky jako žlutá karta a panely jako karty z Přehledu.
 * Stránky nic měnit nemusí: první <header> přímo v <main> se stane žlutou hlavičkou.
 */
?>
<style>
@media (min-width:1024px){#app-main{padding:20px 20px 32px 0!important}}
#app-main>main{max-width:100%!important;margin-inline:0!important}

/* Hlavička stránky: žlutá karta s tečkami a zářemi, černé písmo. */
#app-main>main>header:first-of-type{position:relative;isolation:isolate;margin-bottom:16px!important;min-height:200px;padding:26px 30px 28px;border-radius:30px;color:#000;align-items:flex-end;
  background:
    radial-gradient(38% 90% at 88% -10%,rgb(255 122 0 / .45),transparent 70%),
    radial-gradient(40% 80% at 100% 110%,rgb(255 90 0 / .4),transparent 70%),
    radial-gradient(30% 70% at 0% 110%,rgb(255 255 255 / .55),transparent 70%),
    linear-gradient(150deg,#fbff3d 0%,#faff00 30%,#f3d000 62%,#e19a00 100%)}
#app-main>main>header:first-of-type::before{content:"";position:absolute;inset:0;z-index:-1;border-radius:inherit;pointer-events:none;background-image:radial-gradient(rgb(0 0 0 / .09) 1.2px,transparent 1.4px);background-size:9px 9px;-webkit-mask:linear-gradient(100deg,#000 0%,#0006 40%,transparent 65%);mask:linear-gradient(100deg,#000 0%,#0006 40%,transparent 65%)}
#app-main>main>header:first-of-type h1{color:#000;font-size:clamp(40px,4.8vw,76px);line-height:.9;font-weight:900;font-stretch:125%;font-variation-settings:"wdth" 125;letter-spacing:-.03em;text-transform:uppercase}
#app-main>main>header:first-of-type :is(.eyebrow,.rk-eyebrow){color:rgb(0 0 0 / .6)!important;font-weight:700;font-size:12px;letter-spacing:.1em}
#app-main>main>header:first-of-type :is(p,.rk-muted,[class*=text-zinc]){color:rgb(0 0 0 / .64)!important}
#app-main>main>header:first-of-type p{font-size:15px;font-weight:500}
#app-main>main>header:first-of-type :is(b,strong).text-zinc-100{color:#000!important}
#app-main>main>header:first-of-type :is(.link-accent,.text-accent){color:#000!important}
#app-main>main>header:first-of-type :is(.pill,.icon-btn,.btn-ghost){height:44px;background:rgb(0 0 0 / .08)!important;border-color:rgb(0 0 0 / .1)!important;color:#000!important;font-size:14px;font-weight:600}
#app-main>main>header:first-of-type :is(.pill,.icon-btn,.btn-ghost):hover{background:rgb(0 0 0 / .16)!important}
#app-main>main>header:first-of-type .icon-btn{width:44px}
#app-main>main>header:first-of-type .pill b{background:#000;color:#faff00;border-radius:999px;min-width:22px;height:22px;display:grid;place-items:center;padding:0 6px;font-size:12px}
#app-main>main>header:first-of-type .btn-primary{background:#000!important;color:#faff00!important;box-shadow:none}
#app-main>main>header:first-of-type .seg{background:rgb(0 0 0 / .08)!important;border-color:rgb(0 0 0 / .1)!important;backdrop-filter:none}
#app-main>main>header:first-of-type .seg>*{color:rgb(0 0 0 / .66)!important;font-weight:600}
#app-main>main>header:first-of-type .seg>.active{background:#000!important;color:#faff00!important}
#app-main>main>header:first-of-type details>div{color:#f4f4f5}
#app-main>main>header:first-of-type img{box-shadow:0 0 0 3px rgb(0 0 0 / .12)}
@media (max-width:640px){#app-main>main>header:first-of-type{min-height:0;padding:18px;border-radius:26px}}

/* Panely a dlaždice jako karty z Přehledu. */
#app-main .panel{border-radius:26px}
html:not([data-theme=light]) #app-main .panel{background:linear-gradient(180deg,#1b1b1b,#121212);border-color:rgb(255 255 255 / .07)}
html:not([data-theme=light]) #app-main a.panel:hover,html:not([data-theme=light]) #app-main .panel-link:hover{border-color:rgb(250 255 0 / .25)}
#app-main .eyebrow{font-weight:600;letter-spacing:.1em;font-size:12px}
#app-main h2{font-weight:900;font-stretch:125%;font-variation-settings:"wdth" 125;letter-spacing:-.02em}
#app-main .tile{border-radius:18px}
</style>
