# Dartiqo Safety Shield & Trust Center

Serverová moderace veškerého uživatelského obsahu (UGC) v Dartiqo. Aplikace jen zobrazuje stav;
všechna rozhodnutí padají na backendu, takže je nejde obejít upraveným klientem ani přímým voláním API.

## Co se kontroluje

| Obsah | Adaptér | Kdy se zveřejní |
|---|---|---|
| Příspěvky všech druhů (text, fotky, videa, Moments, ankety a jejich možnosti, kvízy, výzvy, místo) | `PostAdapter` | po schválení (`social_posts.moderation_state = APPROVED`, `status = visible`) |
| Komentáře a odpovědi | `CommentAdapter` | po schválení |
| Stories (texty vrstev, fotka/video pozadí) | `StoryAdapter` | po schválení (do té doby vidí jen autor) |
| Bio | `BioAdapter` | nová hodnota se zapíše až po schválení |
| Uživatelské jméno, jméno a příjmení | `ProfileNameAdapter` | změna profilu: až po schválení; registrace: místní filtr hned, AI kontrola dodatečně (zamítnuté jméno se nahradí `player_xxxx`) |
| Profilová fotka | `AvatarAdapter` | soubor čeká v `storage/safety/pending/avatars` (neveřejné), do `uploads/avatars` se přesune až po schválení |
| Nahlášený profil | `ProfileAdapter` | kontrola jména, bia a fotky najednou |

Úvodní fotky (cover) aplikace nemá. Novou funkci připojíš adaptérem (`App\Safety\Adapters\ContentAdapter`)
a voláním `SafetyShield::instance()->submit($type, $id, $authorId, 'create'|'edit')`.

## Workflow

1. Hráč odešle obsah → server ho uloží jako `PENDING` (`status = hidden`, vidí ho jen autor).
2. Vznikne job v `moderation_jobs` (unikátní podle typu, id a hashe obsahu → idempotence, žádné dvojí zpracování).
3. Job se zpracuje hned v požadavku (`inline_processing`), jinak workerem; video vždy workerem.
4. Zámek jobu (`lock_token`, `locked_until`) brání souběžnému zpracování; zaseknutý job se po 180 s převezme znovu.
5. Kontroly: filtr výrazů → spam/odkazy/podvody/duplicity → OpenAI text → obrázky (OpenAI + OCR) → video (snímky z celé délky, OCR, volitelně zvuk).
6. `DecisionEngine` z prahů v `moderation_rules` určí stav, závažnost, důvod, strike a kritičnost.
7. Výsledek se zapíše v transakci (výsledky, historie rozhodnutí, audit) a promítne do obsahu.
8. Výpadek / rate limit OpenAI → job zůstane `PENDING` s exponenciálním odstupem (respektuje `Retry-After`), po `max_attempts` přejde do `ERROR` (obsah zůstává skrytý; admin může dát Retry).
9. Úprava zveřejněného obsahu vytvoří novou kontrolu; starší joby se označí jako `superseded`.

Stavy: `PENDING, SCANNING, APPROVED, REJECTED, UNDER_REVIEW, APPEALED, REMOVED, ERROR`
(hráč vidí `SCANNING`/`ERROR` jako `PENDING`). Závažnost: `SAFE, LOW, MEDIUM, HIGH, CRITICAL`.

## OpenAI Moderation API

- `POST https://api.openai.com/v1/moderations`, model `omni-moderation-latest` (nastavitelné), endpoint je zdarma.
- Text i obrázky (base64 data URL, zmenšené na 1024 px JPEG); obrázky podporují jen kategorie sexual, violence, violence/graphic, self-harm*. Ostatní se u obrázků řeší OCR textem.
- `category_scores` nejsou pravděpodobnosti: prahy jsou v `moderation_rules` (Trust Center → Nastavení) a je potřeba je doladit na vlastních datech.
- Mezipaměť `moderation_cache` ukládá jen skóre (bez obsahu) podle SHA-256 vstupu a modelu; prahy se aplikují vždy aktuální.
- Volání se logují do `moderation_api_calls` (latence, chyby, rate limit, zbývající požadavky) – System Health.
- OpenAI nedostává jméno, e-mail ani id hráče.
- `omni-moderation-csam-latest` je dostupný jen schváleným organizacím – není použit.

Bez `OPENAI_API_KEY`: `ai_missing_policy = local_only` (text rozhodne místní filtr) nebo `hold` (vše čeká);
média podle `unverified_media_policy` (`review` = ruční kontrola, výchozí; `approve` = zveřejnit). Systém nikdy
nepředstírá, že AI kontrola proběhla – System Health ukáže „není nastaveno“.

## Filtr výrazů (Smart Profanity Filter)

`TextNormalizer` odstraní neviditelné znaky, sjednotí Unicode (fullwidth, matematické a kroužkované znaky,
cyrilské/řecké „dvojníky“), diakritiku, leetspeak (`0→o`, `@→a`, `*`), opakovaná písmena a spojí rozdělená
písmena (`k.u.r.v.a`, `k u r v a`). `ProfanityFilter` hledá výrazy po slovech (word / prefix / phrase), takže
nevadí „Scunthorpe“ ani „shiitake“; výjimky (whitelist `exception`) a šipkový kontext (whitelist
`darts_context`: kill the game, bullseye, double trouble, 180, checkout, death group, přezdívky…).
Šipkový kontext jen zvedne prahy violence/harassment – nikdy nepřebije výhrůžky, nenávist ani sexuální obsah.
Obcházení filtru zvyšuje závažnost. Jazyky: cs, sk, en, de, nl, pl (+ `any`), správa v Trust Center → Výrazy.

## CSAM podezření

`sexual/minors` nad prahem kontroly = vždy zamítnutí, `CRITICAL`, okamžité uzamčení publikování
(`account_review`), přesun souborů do `storage/safety/critical` (práva 0600), bez možnosti odvolání v aplikaci,
audit `critical.*`, náhled v adminu jen pro id v `critical_reviewer_ids`. Nahlášení příslušným orgánům
(v EU/ČR podle platných zákonů, v USA NCMEC) je **ruční krok** odpovědné osoby – systém ho neprovádí sám.

## Strikes a sankce

Výchozí žebříček (nastavitelný): 1. upozornění, 2. oficiální varování, 3. zákaz publikování 24 h,
4. zákaz 7 dní, 5. přezkoumání účtu. Strikes vyprší po 90 dnech. Jeden job = nejvýš jeden strike.
Automaticky nikdy nevznikne permanentní ban (ani když ho někdo dá do žebříčku). Suspendace a permanentní
ban zablokují účet a odhlásí ho (smaže API tokeny); permanentní ban jen adminem s povinným důvodem.
Uznané odvolání vrátí obsah, zruší strike i navázanou sankci. Self-harm obsah se netrestá (jde k člověku).

## Reporty a blokování

9 důvodů (spam, offensive_language, harassment, hate_speech, nudity, violence, impersonation, scam, other).
Jeden hráč = jeden report na obsah, limit reportů za den, váha podle spolehlivosti (nový účet a hráč s
převahou neopodstatněných reportů 0,25). Součet vah ≥ 3 → kontrola moderátorem, ≥ 5 → dočasné skrytí do
rozhodnutí. Počet reportů sám porušení nedokazuje (žádný strike). Identita nahlašujícího se autorovi nezobrazí.
Blokování platí oběma směry (příspěvky, Stories, profil, komentáře, zruší sledování); „Skrýt“ skryje jeden obsah.

## Spam a podvody

Rate limity na hráče (příspěvky, komentáře, Stories, změny profilu, reporty), duplicity přes otisky textu
(vlastní opakování → zamítnutí, stejný text z mnoha účtů → kontrola), odkazy (blokované/povolené domény,
punycode, IP adresy, zkracovače, rizikové TLD, napodobení značek, příliš mnoho odkazů, odkazy u nových účtů),
podvodné fráze (výhry, ověření účtu, kryptoměny…). Odkazy se nikdy neotevírají (žádné SSRF).

## API pro aplikaci

| Metoda | Cesta | Popis |
|---|---|---|
| GET | `/api/v1/safety/content/{type}/{id}` | stav kontroly vlastního obsahu (post, comment, story, bio, profile_name, avatar) |
| POST | `/api/v1/safety/appeals` | odvolání `{jobId, statement}` nebo `{restrictionId, statement}` |
| GET | `/api/v1/safety/me` | aktivní strikes, sankce, historie, odvolání |
| POST/GET | `/api/v1/safety/reports` | nahlášení (post, comment, story, profile) / moje reporty |
| POST | `/api/v1/safety/users/{publicId}/block` · `/unblock` | blokování |
| GET | `/api/v1/safety/blocks` | zablokovaní hráči |
| POST | `/api/v1/safety/hide` · `/unhide` | skrytí obsahu jen pro mě |
| GET | `/api/v1/safety/guidelines` | odkazy na pravidla, podmínky, soukromí, kontakt |

Odpovědi publikování: `403 {error: restricted, restriction}`, `429 {error: rate_limited, retryAfter}`,
`422 {error: moderation, moderation}`. Pole `moderation` (jen autorovi): `state, jobId, reason, canAppeal,
canEdit, appeal, support` – nikdy skóre ani prahy. Web: `/community-guidelines`, `/terms`, `/privacy`.

## Proměnné prostředí

| Proměnná | Význam |
|---|---|
| `APP_URL` | veřejná adresa webu (absolutní odkazy na pravidla, podmínky a soukromí v aplikaci) |
| `OPENAI_API_KEY` | klíč OpenAI (jen server, `.env` nebo prostředí Apache/PHP-FPM) |
| `TESSERACT_PATH`, `OCR_LANGS` | OCR textu v obrázcích (zdarma, lokálně), např. `ces+slk+eng+deu+nld+pol` |
| `FFMPEG_PATH`, `FFPROBE_PATH` | snímky a zvuk z videí |

Přepis zvuku videí (`gpt-4o-mini-transcribe`) je placený, proto je ve výchozím stavu vypnutý (`check_audio`).

## Nasazení do produkce

1. Záloha DB Social.
2. `php scripts/social-migrate.php` (migrace 0015, 0016 – jen přidávají sloupce a tabulky; existující obsah dostane `APPROVED`).
3. `OPENAI_API_KEY` do prostředí serveru; volitelně `apt install tesseract-ocr tesseract-ocr-ces … ffmpeg`.
4. Worker: cron `* * * * * php /cesta/scripts/safety-worker.php` nebo služba `php scripts/safety-worker.php --loop`.
5. Zápis pro PHP do `storage/safety/` a `uploads/avatars/`; `storage/` nesmí být dostupné z webu (`storage/.htaccess`, u nginx `location /storage { deny all; }`).
6. Trust Center (`/app/admin/safety`): zkontrolovat System Health, doladit prahy na testovacích příkladech, nastavit `critical_reviewer_ids` a `contact_email`.
7. Nechat Pravidla komunity, Podmínky a Zásady ochrany osobních údajů zkontrolovat právníkem – technická implementace sama o sobě nezaručuje právní soulad ani schválení v App Store.

## Testy

`php tests/safety/run.php` (moderace, filtr, obcházení, falešné poplachy, šipkové výrazy, obrázky, OCR, video,
výpadek a rate limit OpenAI, opakované zpracování, souběh, obejití přes API, neoprávněný přístup k médiím,
strikes, reporty, odvolání, oprávnění adminů, blokování, profil). OpenAI je nahrazené `FakeModeration`
se syntetickými skóre – žádný skutečný závadný obsah. `php tests/social/run.php` pro sociální vrstvu.
