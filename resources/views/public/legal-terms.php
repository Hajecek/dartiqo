<?php /** @var string $contactEmail @var bool $aiConfigured */ ?>
<main><section class="mx-auto w-full max-w-3xl px-6 md:px-12 pt-36 pb-24 [&_h2]:mt-12 [&_h2]:text-2xl [&_h2]:font-bold [&_p]:mt-4 [&_p]:text-sm [&_li]:text-sm [&_ul]:mt-4 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:space-y-2">
<span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">DARTIQO</span>
<h1 class="mt-5">Podmínky používání</h1>
<p>Používáním aplikace a webu Dartiqo souhlasíš s těmito podmínkami a s <a class="text-accent" href="<?= e(url('/community-guidelines')) ?>">Pravidly komunity</a>.</p>

<h2>Účet</h2>
<ul>
<li>Za svůj účet a obsah, který zveřejníš, odpovídáš ty. Nevydávej se za jiného člověka ani za Dartiqo.</li>
<li>Uživatelské jméno, jméno, profilová fotka a bio musí odpovídat Pravidlům komunity a před zveřejněním procházejí kontrolou.</li>
</ul>

<h2>Obsah od uživatelů</h2>
<ul>
<li>Obsah, který nahraješ, zůstává tvůj. Dartiqo potřebuje licenci k jeho uložení, zpracování (včetně automatické kontroly) a zobrazení okruhu, který zvolíš.</li>
<li>Vůči nevhodnému obsahu a urážlivým uživatelům neuplatňujeme nulovou toleranci jen slovy: obsah filtrujeme před zveřejněním, umožňujeme nahlašování a blokování a nahlášení posuzuje moderátorský tým.</li>
<li>Obsah porušující pravidla můžeme nezveřejnit, skrýt nebo odstranit a účet dočasně omezit, zablokovat nebo po lidském přezkoumání trvale zrušit.</li>
</ul>

<h2>Automatizovaná moderace</h2>
<p>Obsah kontroluje automatický systém Dartiqo Safety Shield<?= $aiConfigured ? ' s využitím externí služby OpenAI Moderation API (zpracovatel)' : '' ?>. Rozhodnutí ti vždy vysvětlíme typem porušení a můžeš se proti němu do 30 dnů odvolat; odvolání posuzuje člověk.</p>

<h2>Kontakt</h2>
<p><a class="text-accent" href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a></p>
</section></main>
