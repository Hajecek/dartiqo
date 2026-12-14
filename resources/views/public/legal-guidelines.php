<?php /** @var string $contactEmail @var bool $aiConfigured @var array<string,int> $retention */ ?>
<main><section class="mx-auto w-full max-w-3xl px-6 md:px-12 pt-36 pb-24 [&_h2]:mt-12 [&_h2]:text-2xl [&_h2]:font-bold [&_p]:mt-4 [&_p]:text-sm [&_li]:text-sm [&_ul]:mt-4 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:space-y-2">
<span class="text-[10px] font-bold uppercase tracking-[.22em] text-muted">DARTIQO COMMUNITY GUIDELINES</span>
<h1 class="mt-5">Pravidla komunity</h1>
<p>Dartiqo je místo pro hráče šipek. Sdílej zápasy, tréninky, Stories a Moments tak, aby se tu každý cítil vítaný. Pravidla platí pro příspěvky, komentáře a odpovědi, Stories, Moments, profilové fotky, jména, přezdívky, bio, ankety a jejich možnosti.</p>

<h2>Co sem nepatří</h2>
<ul>
<li><strong>Vulgární a urážlivý jazyk</strong> namířený proti ostatním, včetně maskovaných nadávek.</li>
<li><strong>Obtěžování a šikana</strong> – zesměšňování, výhrůžky, opakované nevyžádané kontaktování.</li>
<li><strong>Nenávistné projevy</strong> proti lidem kvůli původu, národnosti, náboženství, pohlaví, orientaci, zdravotnímu postižení nebo jiné skupinové příslušnosti.</li>
<li><strong>Nahota a sexuální obsah.</strong> Jakýkoli sexuální obsah týkající se nezletilých je zakázaný bez výjimky; takový obsah okamžitě blokujeme, účet uzamkneme a postupujeme podle zákonných povinností.</li>
<li><strong>Násilí a krutost</strong> – skutečné výhrůžky, oslava násilí, drastické záběry.</li>
<li><strong>Nelegální činnost</strong> – návody a nabídky nelegálního zboží či služeb.</li>
<li><strong>Spam a podvody</strong> – hromadně opakovaný obsah, reklama, falešné soutěže, phishing, podezřelé odkazy, vydávání se za jiného hráče nebo za Dartiqo.</li>
</ul>

<h2>Šipkový slang je v pořádku</h2>
<p>„Kill the game“, „Bullseye“, „Double trouble“, „Destroyed my opponent“, „Killer“, „Knockout“, „Death group“ nebo „180!“ jsou běžná šipková mluva a nepovažujeme je za násilí. Kontext ale nepřebije skutečné výhrůžky, nenávist ani sexuální obsah.</p>

<h2>Když se ti nedaří</h2>
<p>Pokud píšeš o tom, že ti není dobře, nebo podporuješ někoho jiného, netrestáme tě. Takový obsah může zkontrolovat člověk z našeho týmu, aby mohl nabídnout odkazy na pomoc. Pokud jsi v ohrožení, kontaktuj prosím místní linku pomoci nebo tísňové číslo 112.</p>

<h2>Jak kontrolujeme obsah</h2>
<p>Nový a upravený obsah před zveřejněním automaticky kontroluje systém Dartiqo Safety Shield: vlastní filtr výrazů ve více jazycích<?= $aiConfigured ? ', automatická klasifikace textu a obrázků přes službu OpenAI Moderation API' : '' ?> a rozpoznání textu v obrázcích. Dokud kontrola neskončí, vidíš obsah jen ty. Sporné případy posuzuje člověk z moderátorského týmu. Automatický výsledek sám nikdy nevede k trvalému zablokování účtu.</p>

<h2>Následky porušení</h2>
<ul>
<li>Obsah, který pravidla porušuje, nezveřejníme nebo ho odstraníme. Upozorníme tě, o jaký typ porušení jde, a obsah můžeš upravit.</li>
<li>Za opakovaná porušení dostáváš body (strikes): 1. upozornění, 2. oficiální varování, 3. zákaz publikování na 24 hodin, 4. zákaz na 7 dní, 5. přezkoumání účtu. Strikes po čase vyprší.</li>
<li>Velmi závažná porušení vedou k okamžitému zablokování a urgentní kontrole týmem.</li>
</ul>

<h2>Nahlášení, blokování a odvolání</h2>
<p>Příspěvek, komentář, Story, Moment nebo profil můžeš nahlásit z jeho nabídky. Tvoje identita se nahlášenému hráči nezobrazí. Samotný počet nahlášení o porušení nerozhoduje – vždy posuzujeme obsah. Hráče můžeš zablokovat: navzájem se pak neuvidíte a nebudete moct reagovat na obsah toho druhého. Proti rozhodnutí o svém obsahu nebo proti sankci se můžeš do 30 dnů odvolat přímo v aplikaci.</p>

<h2>Kontakt</h2>
<p>Otázky k moderaci a bezpečnosti: <a class="text-accent" href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a>. Další informace najdeš v <a class="text-accent" href="<?= e(url('/terms')) ?>">Podmínkách používání</a> a v <a class="text-accent" href="<?= e(url('/privacy')) ?>">Zásadách ochrany osobních údajů</a>.</p>
</section></main>
