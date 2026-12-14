<?php /** @var string $contactEmail @var bool $aiConfigured @var array<string,int> $retention */ ?>
<main><section class="mx-auto w-full max-w-3xl px-6 md:px-12 pt-36 pb-24 [&_h2]:mt-12 [&_h2]:text-2xl [&_h2]:font-bold [&_p]:mt-4 [&_p]:text-sm [&_li]:text-sm [&_ul]:mt-4 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:space-y-2">
<span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">DARTIQO</span>
<h1 class="mt-5">Ochrana osobních údajů</h1>
<p>Tato část popisuje, jak Dartiqo zpracovává údaje při moderaci obsahu (Dartiqo Safety Shield).</p>

<h2>Co zpracováváme a proč</h2>
<ul>
<li>Text a média, které zveřejňuješ (příspěvky, komentáře, Stories, Moments, profil), abychom ověřili soulad s Pravidly komunity a ochránili ostatní hráče.</li>
<li>Výsledek kontroly (stav, kategorie a závažnost porušení), strikes, sankce, nahlášení a odvolání – kvůli rozhodování o porušení a možnosti odvolání.</li>
<li>Technické údaje proti spamu (počty akcí za čas, otisky opakovaného textu).</li>
</ul>

<h2>Externí zpracovatel</h2>
<?php if ($aiConfigured): ?>
<p>Text a obrázky ke kontrole posíláme službě OpenAI Moderation API (OpenAI). Neposíláme jí tvé jméno, e-mail ani identifikátor účtu. Výsledky ukládáme jen jako číselná skóre bez původního obsahu.</p>
<?php else: ?>
<p>Automatickou kontrolu teď provádíme jen na vlastních serverech Dartiqo. Pokud začneme využívat externího zpracovatele (OpenAI Moderation API), tuto stránku aktualizujeme.</p>
<?php endif; ?>

<h2>Jak dlouho údaje uchováváme</h2>
<ul>
<li>Zamítnutý a odstraněný obsah: <?= (int) $retention['rejected'] ?> dní (déle jen při probíhajícím odvolání nebo zákonné povinnosti).</li>
<li>Podrobné výsledky automatické kontroly: <?= (int) $retention['results'] ?> dní.</li>
<li>Záznamy o rozhodnutích moderátorů (audit): <?= (int) $retention['audit'] ?> dní.</li>
</ul>

<h2>Tvoje práva</h2>
<p>Máš právo na přístup ke svým údajům, jejich opravu a výmaz, na vysvětlení automatizovaného rozhodnutí a na přezkoumání člověkem (odvolání v aplikaci). Svou historii strikes a sankcí vidíš v aplikaci. Žádosti posílej na <a class="text-accent" href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a>.</p>
</section></main>
