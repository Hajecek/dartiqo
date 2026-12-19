# DARTIQO FANTASY – architektura

*Build your team. Master the game.*

Celoroční fantasy manažerská hra nad skutečnými výsledky profesionálních šipkařů. Je to modul uvnitř Dartiqo (`app/Fantasy`), ne samostatná aplikace.
Dokument popisuje stav po **fázích 0–4** (data, základ, datový engine, herní jádro, ekonomika a bodování) a rozhodnutí, na kterých stojí další fáze. Herní pravidla jsou v kap. 12.

---

## 1. Analýza existujícího projektu

| Oblast | Co v Dartiqo existuje | Jak to Fantasy používá |
|---|---|---|
| Backend | PHP 8.2, vlastní mini-framework (`app/Core`: `Application`, `Router`, `Request`, `Database` nad PDO), bez Composeru | Nový modul `app/Fantasy` ve stejném frameworku. Žádný nový framework ani služba. |
| Databáze | MariaDB 10.4. Hlavní DB `dartiqo`, moduly s vlastní DB a omezeným uživatelem: `dartiqo_carreer`, `dartiqo_social`, `dartiqo_tournaments` | Nová DB **`dartiqo_fantasy`** s vlastním uživatelem `dartiqo_fantasy` (práva jen na ni + `_test`). |
| Migrace | `CareerMigrator` (SHA-256 checksum, pojistka proti hlavní DB), sdílený Social i Tournaments | Stejný migrátor s tabulkou `fantasy_schema_migrations`, soubory `database/fantasy/migrations`. |
| Autentizace | Mobil: Bearer token (`api_tokens`, `ApiController::requireUser`). Web: session + CSRF. Role `users.role` (`user`/`admin`) | Žádné vlastní účty. API `/api/v1/fantasy/*` dědí `ApiController`. `user_id` vždy z ověřeného tokenu. |
| Profesionální data | Kariéra má v repu soubory `database/career/data/*.json`: držitelé Tour Card 2026 (128), PDC Order of Merit (leden a 22. 11. 2026), katalog 146 turnajů 2026 (zdroje Wikipedia, PDPA, PDC) | Fantasy je importuje do sdílených tabulek `pro_*` (`ProDataImporter`). Kariéra má svůj herní svět (`career_*`), proto se nesdílí tabulky, jen zdrojové soubory. |
| OpenAI | Tournament Radar (`App\Tournaments\Radar\OpenAiClient`): Responses API, `web_search`, `json_schema strict`, měření tokenů, denní/měsíční rozpočet | Fantasy přebírá stejný kontrakt (`OpenAiResponsesClient`) s vlastním nastavením a rozpočtem (výchozí 25 USD/měsíc), aby výdaje Fantasy a Radaru šly hlídat zvlášť. |
| CRON | Skripty `scripts/*-cron.php` (Tournaments), fronty v DB | Fáze 2: `scripts/fantasy-cron.php` nad `fantasy_sync_jobs` (zámky, retry, DLQ). Tabulky jsou připravené. |
| Push a notifikace | `fcm_tokens`, `scripts/send-push.php`, `SocialPush` | Fáze 6: `fantasy_notifications` + preference; doručení přes existující push. |
| Sociální síť a zprávy | `dartiqo_social`: příspěvky, skupinové konverzace, výzvy | Ligy si mohou připojit existující skupinovou konverzaci (`fantasy_leagues.social_group_id`). Žádný nový chat. |
| Admin | `/app/admin/*` (Safety, Tournaments, Career), jen `role = admin`, CSRF | Fáze 7: `/app/admin/fantasy`. Do té doby je hra za přepínačem `game_open` (API pouští jen adminy). |
| iOS | SwiftUI, moduly ve `Dartiqo/Features/*`, každý se svým `Store` a API klientem | Fáze 5: `Dartiqo/Features/Fantasy`. Ve fázi 0–1 se aplikace nemění. |
| Lokalizace | Texty v kódu česky (backend), iOS katalog | Chybové kódy API jsou strojové (`error.code`), text je česky a aplikace si ho může přeložit. |

---

## 2. Rozhodnutí (ADR)

### ADR-F1: Oddělená DB `dartiqo_fantasy`
- `config/fantasy.php`, proměnné `FANTASY_DB_*` v `.env` (gitignored). `Application::fantasyDb()` / helper `fantasy_db()`.
- Založení: `php scripts/fantasy-setup-db.php` (DB, `_test` DB, uživatel s právy jen na ně, včetně `TRIGGER` kvůli append-only ledgeru).
- Migrace: `php scripts/fantasy-migrate.php`. Migrátor ověří `SELECT DATABASE()` a odmítne hlavní DB.

### ADR-F2: Integrita napříč DB v aplikační vrstvě
- `user_id` odkazuje na `dartiqo.users.id` bez cross-DB FK (stejně jako kariéra). Hodnota nikdy nepřichází od klienta.
- Uvnitř `dartiqo_fantasy` jsou všechny vztahy hlídané FK.

### ADR-F3: Sdílená profesionální vrstva `pro_*`
- `pro_*` tabulky nejsou „fantasy“, ale obecná data, která si později mohou číst i další moduly (Scout, kariéra, statistiky).
- Každý řádek má `source_id`, `import_id` a `verification_status` (`PENDING`, `PROVISIONAL`, `VERIFIED`, `CONFLICT`, `REJECTED`, `MANUAL_REVIEW`).
- Chybějící statistika je `NULL`, nikdy 0. Každá změna se zapíše do `pro_data_revisions` (append-only).

### ADR-F4: Peníze jako celé libry v `BIGINT`
- £100M = `100000000`. Žádný FLOAT. Cenový krok £0,25M a rozpětí £3M–£40M hlídá i `CHECK` v DB.
- `Money::sellingPrice()`: při růstu manažer dostane 50 % zhodnocení zaokrouhlené dolů na krok, při poklesu nese celou ztrátu.

### ADR-F5: Append-only ledger
- `fantasy_wallet_transactions` je jediná autorita pro hotovost. `fantasy_club_seasons.cash` je cache.
- `UPDATE` i `DELETE` blokují triggery (`SIGNAL 45000`). Oprava = nový protizápis.
- Každý zápis má `idempotency_key` (`UNIQUE` na klub × klíč). Opakované vyhodnocení tedy nepřipíše odměnu ani počáteční kapitál dvakrát.
- `Ledger::append` musí běžet v transakci a zamyká řádek klubu (`FOR UPDATE`). Souběžné přestupy čekají a zůstatek nikdy neklesne pod nulu (kontrola v kódu + `CHECK balance_after >= 0`).
- Stejně append-only je `fantasy_audit_logs`.

### ADR-F6: Jeden klub na uživatele navždy
- `fantasy_clubs.user_id` je `UNIQUE`. Smazání = stav `DELETED`, nové založení klub znovu aktivuje (nový název a emblém).
- Sezónní stav je ve `fantasy_club_seasons` s `UNIQUE (season_id, user_id)`. Kapitál, karty a historie nasazení se proto smazáním neobnoví.

### ADR-F7: Rotace vázaná na klub, ne na vlastnictví
- `fantasy_player_usage` má klíč (sezóna, klub, hráč, kolo). Prodej a zpětný nákup historii nesmaže.
- Stav nasazení: `RESERVED` (uzávěrka) → `CONSUMED` (hráč nastoupil) / `RELEASED` (nenastoupil) / `EXEMPT` (Free Pass, uvolnění rotace).

### ADR-F8: Neměnné snapshoty kola
- Při otevření kola se zafixují ceny a kategorie (`fantasy_gameweek_players`) a pravidla s hashem (`fantasy_gameweek_rules`).
- Při uzávěrce vznikne snapshot sestavy (`fantasy_gameweek_lineups*`). Body se počítají jen odsud, nikdy z živé sestavy.

### ADR-F9: GPT jen sbírá data, nikdy nerozhoduje
- GPT nepočítá body, ceny ani dostupnost. Vrací strukturovaná data podle JSON Schema (`Schemas`).
- `DataValidator` ověřuje strukturu, turnaj a datum, původ (URL musí být z povolené domény **a** skutečně citovaná poskytovatelem), mapování hráčů a logické rozpory.
- Zápis je nejvýš `PROVISIONAL`. `VERIFIED` vznikne až shodou ≥ 2 nezávislých sběrů (`pro_match_observations`) s citací oficiálního zdroje. Rozpor znamená `CONFLICT` a ruční kontrolu a nic se tiše nepřepíše. Fixtures (`kind = FIXTURE`) se nikdy neověří.
- `DataProvider` je adaptér: GPT jde později nahradit klasickým API (DartConnect apod.) bez změny enginu.

### ADR-F10: Server rozhoduje, klient zobrazuje
- Uzávěrky, ceny, dostupnost, rozpočet, přestupy i body počítá jen server. Čas je serverový UTC (`Clock`, v testech zmrazitelný).
- Kritické operace vyžadují hlavičku `Idempotency-Key` (`fantasy_idempotency_keys`). Zápisové požadavky mají rate limit (`fantasy_rate_counters`).

---

## 3. ER diagram

```mermaid
erDiagram
    pro_data_sources ||--o{ pro_data_imports : "importy"
    pro_data_sources ||--o{ pro_players : "zdroj"
    pro_players ||--o{ pro_player_aliases : "aliasy"
    pro_players ||--o{ pro_player_rankings : "Order of Merit"
    pro_players ||--o{ pro_player_statistics : "agregáty"
    pro_tournaments ||--o{ pro_tournament_entries : "startovní listina"
    pro_players ||--o{ pro_tournament_entries : ""
    pro_tournaments ||--o{ pro_matches : "zápasy"
    pro_matches ||--o{ pro_match_statistics : "statistiky hráčů"
    pro_matches ||--o{ pro_match_observations : "nezávislé sběry"
    pro_data_imports ||--o{ pro_match_observations : ""

    fantasy_seasons ||--o{ fantasy_gameweeks : "kola"
    fantasy_gameweeks ||--o{ fantasy_gameweek_tournaments : ""
    pro_tournaments ||--o| fantasy_gameweek_tournaments : "patří do kola"
    fantasy_gameweeks ||--o{ fantasy_gameweek_players : "snapshot cen a dostupnosti"
    fantasy_gameweeks ||--|| fantasy_gameweek_rules : "zafixovaná pravidla"
    fantasy_player_categories ||--o{ fantasy_player_category_history : ""
    fantasy_seasons ||--o{ fantasy_player_prices : "aktuální ceny"
    fantasy_player_prices ||..o{ fantasy_player_price_history : "historie"
    fantasy_price_calculations ||--o| fantasy_player_price_history : "výpočet"

    fantasy_clubs ||--o{ fantasy_club_seasons : "sezóny klubu"
    fantasy_seasons ||--o{ fantasy_club_seasons : ""
    fantasy_club_seasons ||--|| fantasy_squads : "živá sestava"
    fantasy_squads ||--o{ fantasy_squad_players : "vlastnění hráči"
    fantasy_club_seasons ||--o{ fantasy_gameweek_lineups : "zamčené sestavy"
    fantasy_gameweek_lineups ||--o{ fantasy_gameweek_lineup_players : ""
    fantasy_clubs ||--o{ fantasy_player_usage : "rotace (klub × hráč)"
    fantasy_club_seasons ||--o{ fantasy_wallet_transactions : "append-only ledger"
    fantasy_club_seasons ||--o{ fantasy_transfers : "přestupy"
    fantasy_club_seasons ||--o{ fantasy_transfer_allowances : "bezplatné přestupy"
    fantasy_club_seasons ||--o{ fantasy_mandatory_transfer_rights : "povinné výměny slotu"
    fantasy_club_seasons ||--o{ fantasy_budget_rewards : "odměny (1× za kolo)"

    fantasy_scoring_rules ||--o{ fantasy_scoring_events : "verze pravidel"
    pro_matches ||--o{ fantasy_scoring_events : "události (event_key UNIQUE)"
    fantasy_gameweeks ||--o{ fantasy_player_gameweek_points : ""
    fantasy_gameweek_lineups ||--|| fantasy_club_gameweek_points : "body klubu"
    fantasy_club_seasons ||--o{ fantasy_leaderboards : "žebříčky"

    fantasy_leagues ||--o{ fantasy_league_members : ""
    fantasy_leagues ||--o{ fantasy_league_invites : ""
    fantasy_leagues ||--o{ fantasy_head_to_head : ""
    fantasy_chips ||--o{ fantasy_club_chips : ""
    fantasy_club_seasons ||--o{ fantasy_chip_usage : "max 1 karta / kolo"
    fantasy_clubs ||--o{ fantasy_xp_transactions : ""
    fantasy_clubs ||--o{ fantasy_club_achievements : ""
    fantasy_clubs ||--o{ fantasy_trophies : ""
    fantasy_missions ||--o{ fantasy_mission_progress : ""

    fantasy_sync_jobs ||--o{ fantasy_sync_logs : ""
```

Plné definice jsou v `database/fantasy/migrations/0001–0012`. Obsahují 76 tabulek, FK, unikátní klíče, indexy, `CHECK` omezení a triggery.

| Migrace | Obsah |
|---|---|
| 0001_pro_data | Zdroje, importy, hráči, aliasy, žebříčky, statistiky, turnaje, startovní listiny, zápasy, statistiky zápasů, revize |
| 0002_fantasy_core | Sezóny, kluby, sezónní stav klubu, kola, propojení kol a turnajů, kategorie a jejich historie, snapshot hráčů kola, pravidla kola, sestavy, zamčené sestavy, rotace |
| 0003_economy | Ceny, výpočty cen, historie cen, přestupy, ledger (+ triggery), odměny, bezplatné přestupy, práva na povinnou výměnu |
| 0004_scoring | Verzovaná pravidla, bodové události, body hráče za zápas a za kolo, body klubu, korekce, žebříčky |
| 0005_competition | Ligy, členové, pozvánky, H2H, role, karty, úspěchy, XP, trofeje, mise |
| 0006_automation | Nastavení, fronta synchronizace a logy, ruční kontrola, spotřeba API, CRON běhy, zámky, audit (+ triggery), notifikace a preference, outbox, idempotence |
| 0007_reference_seed | Zdroje dat (licence PDC/PDPA/DartConnect **neověřené**, automatizace vypnutá), kategorie, role, karty, bodovací profily BASIC/ADVANCED v1, úspěchy |
| 0008_rate_limits | Rate limit API |
| 0009_match_observations | Nezávislá pozorování výsledku (podklad pro VERIFIED / CONFLICT) |
| 0010_import_raw_payload | Model, citace a surová odpověď u každého importu |
| 0011_data_sources | Registr zdrojů (úroveň, priorita, domény, feed skupina, dostupnost), matice priorit, citace s doménou, snímky žebříčků, plán úloh, cache odpovědí, šifrované klíče, upozornění admina; rozšířené statistiky a metadata turnajů |
| 0012_tournament_observations | Pozorování termínů turnajů (ověření kalendáře jako u výsledků) |

---

## 4. Doménové služby

| Služba | Fáze | Odpovědnost |
|---|---|---|
| `Fantasy` | 1 | Skladba služeb nad jedním připojením |
| `FantasySettings` | 1 | Typované nastavení s mezemi (rozpočet API, rotace, přestupy, odměny, uzávěrka…) |
| `Support\Money`, `Clock`, `Text`, `Audit`, `RateLimit`, `IdempotencyStore`, `FantasyException` | 1 | Peníze bez floatů, serverový čas, normalizace jmen, audit, ochrana API |
| `Pro\ProDataImporter` | 1 | Idempotentní import hráčů, Tour Card, Order of Merit a katalogu turnajů |
| `Pro\PlayerMatcher` | 0 | Jméno ze zdroje na interní ID (aliasy bez diakritiky, rozlišení podle země, nikdy odhad) |
| `Pro\PlayerMarket` | 1 | Čtení trhu (filtry, stránkování, detail, historie ceny) |
| `Season\SeasonService` | 1 | Sezóny, stavy, zafixovaná pravidla, kapitál nováčka (medián realizovatelné hodnoty, mez £100–115M) |
| `Season\CategoryEngine` | 1 | Kategorie z Order of Merit, historie kategorií, deterministické počáteční ceny |
| `Club\ClubService` | 1 | Klub, vstup do sezóny (i pozdní), karty poměrně, XP, valuace (8 složek hodnoty) |
| `Economy\Ledger` | 1 | Append-only účetnictví se zámkem a idempotencí |
| `Data\OpenAiResponsesClient` | 0 | Responses API + web_search + strict schema, retry/backoff, měření a rozpočet |
| `Data\UsageMeter` | 0 | Spotřeba a cena, denní/měsíční limit, throttling nad 80 % (jen prioritní úlohy) |
| `Data\DataProvider` / `ScopedProvider` (+ `OpenAiWebSearchProvider`, `FixtureProvider`, `DartConnectApiProvider`) | 0–2 | Adaptér poskytovatelů; web search omezitelný na zdroje z registru |
| `Data\SourceRegistry` | 2 | Whitelist zdrojů, feed skupiny, matice priorit, plán hledání, dostupnost |
| `Data\DataValidator` | 0–2 | Validace výsledků, statistik, listin, kalendáře a žebříčků |
| `Data\FantasyDataCollector` + `ImportJournal` + `ConflictResolver` | 0–2 | Sběr, zápis, pozorování, citace, ověření, opravy, ruční kontrola |
| `Data\DataOrchestrator` | 2 | Primární zdroje → sekundární fallback / nezávislé potvrzení |
| `Data\SeasonCalendarImporter`, `RankingImporter` | 2 | Kalendář (+ návrh kol, překryvy), žebříčky a Tour Card |
| `Data\GameweekReadiness`, `MatchContract`, `DataCache` | 2 | Smí se kolo otevřít, jednotný kontrakt zápasu, cache a deduplikace dotazů |
| `Automation\JobScheduler`, `JobRunner`, `JobQueue` | 2 | CRON: plán, fronta, zámky, retry, DEAD, rozpočet |
| `Support\SecretStore`, `Admin\DataAdmin` | 2 | Šifrované API klíče, administrace datových zdrojů |
| `Gameweek\GameweekEngine` | 3 | Stavový automat kola: publikace, otevření (snapshot cen a pravidel), uzávěrka, průběh, ověřování, uzavření, zrušení |
| `Gameweek\GameweekCatalog` | 3 | Čtení pro API: kola, trh kola, výsledky, historie klubu |
| `Team\TeamService` | 3 | Team Builder, přestupy (INITIAL/FREE/PAID/MANDATORY), kapitán, role, karty, uzamčení sestavy, návrh sestavy |
| `Team\RotationEngine` | 3 | Limit nasazení hráče (3 v 10 kolech na klub): stav, rezervace, vypořádání |
| `Scoring\ScoringEngine` | 4 | Body hráčů ze zápasů (BASIC/ADVANCED, normalizace délky) a sestav (role, kategorie, kapitán, karty, Major), pořadí kola |
| `Scoring\RewardEngine` | 4 | Rozpočtové odměny podle percentilu, strop sezóny, opravy protizápisem |
| `Scoring\PriceEngine` | 4 | Pohyb cen po kole z 5 faktorů, krok £0,25M, meze kategorie, rovnováha trhu |
| `Scoring\LeaderboardService` | 4 | Žebříčky sezóny, kola, měsíce, země a lig |

---

## 5. API kontrakty

Namespace `/api/v1/fantasy/`, autentizace `Authorization: Bearer <token>` (stávající přihlášení Dartiqo).

Chybová odpověď je vždy `{"ok": false, "error": {"code": "STROJOVÝ_KÓD", "message": "text", "details": {…}?}}`:

| Stav | Kódy |
|---|---|
| 401 | (stávající `ApiController`) |
| 403 | `FANTASY_NOT_OPEN` (hra není otevřená, pouští jen admina) |
| 404 | `NOT_FOUND` |
| 409 | `CLUB_EXISTS`, `IDEMPOTENCY_MISMATCH`, `SEASON_CLOSED`, … |
| 422 | `INVALID_NAME`, `INVALID_EMBLEM`, `INVALID_COLOR`, `IDEMPOTENCY_KEY_REQUIRED`, `INSUFFICIENT_FUNDS`, … |
| 429 | `RATE_LIMITED` (+ `Retry-After`) |

Peněžní hodnoty se vždy vracejí jako `{"amount": 24750000, "display": "£24.75M"}`.

### Hotovo ve fázi 1

| Metoda | Cesta | Popis |
|---|---|---|
| GET | `/dashboard` | `onboarding: true` (+ sezóna, počáteční rozpočet, emblémy), nebo klub se sezónou a financemi. Klub z minulé sezóny vstoupí do nové automaticky. |
| GET | `/seasons` | Veřejné sezóny |
| GET | `/emblems` | Emblémy (zamčené podle úrovně a úspěchů) |
| GET | `/club` | Klub: emblém, manažer (úroveň, XP), trofeje, sezóna a finance |
| POST | `/club` | `{name, emblem, primary_color?, secondary_color?, country?}` + `Idempotency-Key`. Vrací 201. |
| POST | `/club/update` | Změna názvu, emblému a barev |
| POST | `/club/delete` | `{confirm: "DELETE"}`. Kapitál, karty ani historie se novým založením neobnoví. |
| GET | `/club/wallet?before_id=` | Rozpad financí + účetní historie (stránkování podle id) |
| GET | `/market/players?category&q&min_price&max_price&sort&page&per_page` | Trh (jen čtení) |
| GET | `/market/players/{id}` | Detail: kategorie, cena, pořadí, historie žebříčku a ceny |
| GET | `/market/players/{id}/prices` | Historie ceny |

`finance` v klubu: `starting_capital`, `rewards_total`, `cash`, `squad_purchase_value`, `squad_market_value`, `squad_selling_value`, `realized_profit`, `total_available_value`.

### Hotovo ve fázích 3–4

| Metoda | Cesta | Popis |
|---|---|---|
| GET | `/gameweeks`, `/gameweeks/{id}` | Kola sezóny (bez DRAFT) s turnaji, uzávěrkou a profilem bodování |
| GET | `/gameweeks/{id}/players?category&status&q&sort&page&per_page` | Trh kola: zafixovaná cena a kategorie, účast po turnajích, rotace pro můj klub, výběrovost |
| GET | `/gameweeks/{id}/results` | Nejlepší hráči kola a moje sestava s rozpadem bodů, pořadím a odměnou |
| GET | `/gameweeks/{id}/matches` | Všechny dohrané zápasy turnajů kola po kolech od prvního, se statistikami obou hráčů a zdrojem |
| GET | `/team` | Sestava, prodejní ceny, finance, přestupy (zdarma/placené/penalizace), povinné výměny, rotace, karta, `version` |
| POST | `/team/preview`, `/transfers/preview` | `{transfers: [{out?, in?}], captain?, vice_captain?, roles?: {player_id: ROLE}}` – jen výpočet, nic neukládá |
| POST | `/team/confirm`*, `/transfers/confirm`*, `/team/captain`*, `/team/roles`* | Totéž s uložením; volitelně `expected_version` (409 `SQUAD_CHANGED`) |
| POST | `/team/autopick` | Jen návrh sestavy, nic nekupuje |
| GET | `/transfers/history` | Historie přestupů |
| GET | `/chips` | Karty: přiděleno / použito / aktivní v kole |
| POST | `/chips/activate`, `/chips/deactivate` | `{chip, target_player_id?, temporary?: {KATEGORIE: player_id}}`; zrušení jen před uzávěrkou |
| GET | `/leaderboards?scope=SEASON\|GAMEWEEK\|MONTH\|COUNTRY\|LEAGUE&key&page&per_page` | Stránkovaný žebříček + `me` |
| GET | `/club/history` | Body, pořadí, karta a odměna po kolech |

`/dashboard` nově vrací `next_gameweek`. \* vyžaduje `Idempotency-Key`.
Nové chybové kódy: 409 `DEADLINE_PASSED`, `GAMEWEEK_NOT_OPEN`, `SQUAD_CHANGED`, `CHIP_ALREADY_ACTIVE`; 422 `SLOT_TAKEN`, `CATEGORY_MISMATCH`, `SWAP_REQUIRED`, `PLAYER_NOT_AVAILABLE`, `ROTATION_LOCKED`, `CAPTAIN_REQUIRED`, `ROLE_NOT_AVAILABLE`, `INSUFFICIENT_FUNDS`, `CHIP_NOT_AVAILABLE`.

### Hotovo ve fázích 5–6 (komunita)

| Metoda | Cesta | Popis |
|---|---|---|
| POST | `/club/logo`, `/club/logo/remove`; GET `/clubs/{id}/logo` | Vlastní logo klubu (jen obrázek, kontrola typu a velikosti) |
| GET | `/leagues`, `/leagues/public` | Moje ligy + pozvánky; veřejné ligy |
| POST | `/leagues`* | `{name, logo, description?, visibility, type: CLASSIC\|HEAD_TO_HEAD, max_members?}`; H2H nejvýš 20 členů |
| POST | `/leagues/join`, `/leagues/invites/{id}/respond` | Vstup kódem / přijetí či odmítnutí pozvánky |
| GET | `/leagues/{id}` | Detail: pořadí, historie kol, u H2H `head_to_head` (tabulka, zápasy kola, moje zápasy) |
| POST | `/leagues/{id}/update`, `/invite`, `/leave`, `/members/{clubId}/remove` | Správa ligy (správce) |
| GET | `/leagues/{id}/members/{clubId}/lineup` | Uzamčená sestava člena (jen po uzávěrce, podle soukromí) |
| GET | `/friends`, `/clubs/{id}`, `/users/{id}/club` | Porovnání s přáteli, veřejný profil klubu podle soukromí |
| POST | `/club/privacy` | Kdo vidí profil a sestavu (`EVERYONE` / `FRIENDS` / `NOBODY`) |
| GET/POST | `/notifications`, `/notifications/read`, `/notifications/preferences` | Fantasy notifikace přes stávající infrastrukturu Dartiqo |
| POST | `/share/preview` | Náhled sdílení do Social – nic se neodešle bez potvrzení uživatele |

### Hotovo ve fázi 9

| Metoda | Cesta | Popis |
|---|---|---|
| GET | `/scout?indicator&category&q&sort&page` | Karty hráčů s ukazateli (počítá server), rotací pro můj klub, posledními 5 výsledky; `indicators` s počty |
| GET | `/scout/players/{id}` | Detail: statistiky (průměr, výhry, 180, checkouty), body po kolech, historie ceny, nadcházející turnaje, doporučená role |
| GET | `/missions` | Mise aktuálního kola + průběh mého klubu |
| GET | `/progress` | Úroveň a XP, úrovně, kosmetika (vybraná / dostupná), vitrína trofejí, poslední XP |
| POST | `/club/cosmetics` | `{title?: code\|null, frame?: code\|null}`; zamčené → 422 `COSMETIC_LOCKED` |
| GET | `/clubs/{id}/trophies` | Vitrína cizího klubu (podle soukromí) |
| GET | `/hall-of-fame` | Vítězové sezón, Financial Master, rekordy; kluby se soukromím `NOBODY` anonymně |
| GET | `/divisions?id` | Moje divize (pořadí, zóny postupu a sestupu) + seznam divizí |
| GET | `/special/premier-league` | Večery Premier League Fantasy, můj výběr, tabulka |
| POST | `/special/premier-league/{gameweekId}/entry`* | `{picks: [3 id], captain}`; 422 `INVALID_PICKS`, `CAPTAIN_NOT_PICKED`, `PLAYER_NOT_AVAILABLE`; 409 `DEADLINE_PASSED` |

\* vyžaduje `Idempotency-Key`.

---

## 6. Fáze 0 – Data Feasibility (výsledek)

**Hotovo a otestováno (bez sítě):**
- Kontrakt `Schemas::matchResults()` / `entryList()` (strict JSON Schema, verze 1.0). Nedostupná statistika je `null`.
- `OpenAiResponsesClient` posílá `json_schema strict`, `web_search` s `allowed_domains` a `store: false`, ochranu proti prompt injection (`GUARD`) a retry s exponenciálním backoffem. Měří tokeny, web search i cenu.
- `DataValidator` odmítá:
  - vymyšlené nebo necitované URL a nepovolené domény,
  - jiný turnaj nebo ročník a výsledky před začátkem turnaje,
  - neshodu vítěze se skóre, skóre mimo formát, remízu a nemožné checkouty (159, 162, 163, 165, 166, 168, 169, > 170),
  - víc checkoutů než legů, statistiky u walkoveru nebo bye a duplicity v dávce.
- Neznámý nebo nejednoznačný hráč jde do `fantasy_data_review_queue` a nic se neodhaduje.
- `FantasyDataCollector` ukládá výsledky jako PROVISIONAL. VERIFIED vzniká shodou dvou sběrů a k tomu oficiální citací, nebo shodou dvou různých nezávislých webů. Rozpor vede na CONFLICT. Opakovaná synchronizace nic nezdvojí.
- Startovní listiny: neuzavřená listina nedává `CONFIRMED` a hráči, kteří ve zdroji chybí, se nedomýšlejí.
- Rozpočet: 25 USD/měsíc, denní limit, limit web search a throttling nad 80 %. Bez klíče nejde žádné volání.

**Skutečný test proti OpenAI (17. 12. 2026, Players Championship 34, gpt-5.4-mini):**

| Běh | Rozsah | Výsledek | Cena |
|---|---|---|---|
| 1 | celý turnaj | model vrátil prázdný seznam zápasů | 0.096 USD |
| 2 | celý turnaj | `incomplete`: 127 zápasů se nevejde do 16 000 výstupních tokenů | 0.158 USD |
| 3 | QF–F | 7 zápasů nalezeno, vše `NO_VALID_SOURCE`: chyběl `include` zdrojů | 0.055 USD |
| 4 | QF–F | 7 zápasů: 5 PROVISIONAL, 2 MANUAL_REVIEW (Jack Aldridge není v katalogu) | 0.116 USD |

Zjištění:
1. **Celý turnaj jedním voláním nejde.** Sběr se musí dělit po kolech (`--rounds=`, `collectMatchResults(..., $rounds)`); zápas mimo vyžádaná kola se odmítne jako `ROUND_NOT_REQUESTED`.
2. **Bez `include: ["web_search_call.action.sources"]` nejsou citace.** Strukturovaný JSON výstup nemá anotace `url_citation`. Opraveno v klientu a hlídáno testem.
3. **Statistiky floor turnajů:** zdroje uvádějí legy a průměr na tři šipky, ale ne 180, checkouty ani nejvyšší checkout. Pro Players Championship tedy jen profil BASIC (potvrzuje R2).
4. **Cena:** zhruba 0.06–0.12 USD za volání se 7 web searchi. Celý PC po kolech (cca 5 volání) ≈ 0.4–0.6 USD, plus druhý nezávislý sběr kvůli VERIFIED ≈ 1 USD za turnaj. Při 25 USD/měsíc to je zhruba 20–25 turnajů měsíčně bez živého pollingu (R4).
5. **Neznámí hráči:** hráči mimo katalog Tour Card (např. Jack Aldridge) končí v ruční kontrole. Katalog je potřeba rozšířit o Q-School a Challenge Tour hráče.
6. **Neexistující subdomény:** model cituje hosty jako `tv.pdc.tv`, `omg.pdc.tv`, `store.pdc.tv`, `developer.pdc.tv`, které nemají DNS záznam (existuje jen `www.pdc.tv`). Vznikají ve vyhledávacím indexu, protože filtr `pdc.tv` pouští i subdomény. Opraveno (R9): vyhledávání je omezené na `www.pdc.tv` a oficiální zdroj se uznává jen podle přesného hostu z `official_hosts`.
7. **Po omezení na `www.pdc.tv` vyhledávání nenašlo žádnou stránku PDC** (běh 5, 0.085 USD). Data přišla jen z dartsdatabase.co.uk a dartsorakel.com, skóre se shodovalo s předchozími běhy. Web PDC je JavaScriptová aplikace, jejíž obsah vyhledávací index zřejmě nezachycuje. Dokud se nerozhodne jinak, zápasy z web searche zůstanou PROVISIONAL a k VERIFIED se nedostanou (otevřená otázka R10).
8. Starší sběr označil `tv.pdc.tv` za oficiální podle původní volné logiky, takže 5 zápasů dostalo VERIFIED neoprávněně. `php scripts/fantasy-reverify.php` přepočte uložené citace podle aktuálního `official_hosts` a stav zápasů srovná (VERIFIED → PROVISIONAL i opačně, s revizí). Spouštět po každé změně `official_hosts`.
9. **Ověření shodou dvou zdrojů:** výsledek je VERIFIED, když ho shodně vrátí aspoň `auto_verify_min_sources` (2) sběrů a zároveň ho cituje buď oficiální host, nebo aspoň `corroborating_min_domains` (2) různé domény z `corroborating_domains`. Subdomény patří ke své doméně (`mail.dartsdatabase.co.uk` = dartsdatabase.co.uk). Revize VERIFY ukládá, na čem ověření stojí (počet sběrů, oficiální citace, domény). Na PC 34 tak prošlo semifinále a finále (dartsdatabase + dartsorakel); čtvrtfinále mají jen dartsdatabase a zůstávají PROVISIONAL.

```
php scripts/fantasy-data-poc.php --tournament=2026:players_championship_34                                   # suchý běh, zdarma
php scripts/fantasy-data-poc.php --tournament=2026:players_championship_34 --rounds=QUARTER_FINAL,SEMI_FINAL,FINAL --execute
php scripts/fantasy-data-poc.php --tournament=2026:players_championship_34 --entries --execute
```
Každý import si teď ukládá model, citace a surovou odpověď (`pro_data_imports.raw_payload`, migrace 0010).

**Licence:** zdroje `pdc`, `pdpa`, `dartconnect` mají `license_status = UNKNOWN` a `automation_allowed = 0`. Collector je odmítne (`SOURCE_NOT_APPROVED`), dokud podmínky neověří a nepovolí administrátor. Sběr přes `openai_web_search` cituje veřejné stránky. Licenci obsahu je přesto nutné ověřit před veřejným spuštěním.

---

## 7. Fáze 1 – Foundation (výsledek)

- DB `dartiqo_fantasy` + `dartiqo_fantasy_test`, omezený uživatel, 9 migrací, seed referenčních dat.
- Fotky hráčů: `php scripts/fantasy-sync-photos.php [--dry-run]` převezme z DB kariéry fotky s volnou licencí (Wikimedia Commons). API je vrací jako `photo: {url, credit}`, aplikace musí u hráče uvést autora a licenci.
- Import skutečných dat (`php scripts/fantasy-import.php`): 128 hráčů s Tour Card, Order of Merit k 3. 1. a 22. 11. 2026 a katalog 146 turnajů 2026. Neověřené termíny zůstávají `NULL` / `PENDING`.
- Skutečná tour (`php scripts/fantasy-import-tour.php [--reprice-draft]`): hráči se zeměmi, 7 žebříčků (PDC Order of Merit, ProTour, Challenge, Development, Women's Series, WDF open a ženy – ty mají `points`, ne libry) a termíny turnajů. Data jsou v `database/fantasy/data`, obnoví je `php scripts/fantasy-fetch-wikipedia.php`. Zápasy se odtud berou jen u turnajů, které nejsou v `dartscores-<rok>.json`. `--reprice-draft` přepočte kategorie a ceny jen u sezóny DRAFT bez klubů.
- Výsledky od prvního kola (od 19. 12. 2026): `php scripts/fantasy-fetch-dartscores.php --season=2026 --cache=…` stáhne pavouky a statistiky z dartscores.co.uk (1 požadavek za sekundu), `php scripts/fantasy-import-dartscores.php --season=2026` je nahraje a `php scripts/fantasy-import-season.php --season=2026` přepočte kola. Zápasy, které tam chybí nebo jsou špatně, jsou v `extra-results-2026.json` (Mastercaller, Darts Database přes GPT), v klíči `averages` jen chybějící průměry. Opravy a jejich důvody jsou přímo ve skriptu.
  - Nahradí neověřený výsledek z Wikipedie i z vyhledávače, ověřený nikdy. Wikipedie se jako zdroj výsledků nepoužívá.
  - Počet 180, zavření a průměr se počítají z úplného průběhu legů (`DartScoresPage::withVisits`), protože stránka má překlepy a u části zápasů i statistiky z jiného zápasu. Průměr jen při možných počtech šipek. Bez úplného průběhu platí stránka a nespolehlivá zavření jsou `NULL`. Zápas, kterému v záznamu chybí konec, má `partial`: průměr dodá Mastercaller (`averages`) a 180 a zavření zůstanou jen tam, kde je chybějící návštěvy nemohly změnit. U setů se z průběhu berou i vyhrané legy, délka zápasu (normalizace bodů) plyne z výsledku. „Úspěšnost (visits)“ je jiná metrika a nepřebírá se.
  - Players Championship 17 a 26 nemají na dartscores u většiny zápasů statistiky. Průměry (Darts Database), počty 180 a procenta zavření (Darts Orakel) jsou dohledané přes GPT a uložené v `extra-results-2026.json` v klíči `stats`; doplňují jen prázdná pole. Stejně jsou dohledaná procenta zavření u ostatních Players Championship kromě 21 a 24, u kterých se stránka nedala otevřít (a 14 zápasů LAST_32 u PC 8). Procento se přijme, jen když odpovídá vyhraným legům děleným celým počtem pokusů. Nejvyšší zavření a zavření 100+ u těchto zápasů žádný použitelný zdroj neuvádí, zůstávají `null`. Chybí zápasy Manby – Hurrell (PC 28) a Menzies – Ross Smith (World Matchplay), u kterých zdroje nemají úplný výsledek.
  - DartConnect a DartCloud automatické čtení v podmínkách zakazují, proto se nepoužívají.
- Darts API (`DartsApiProvider`, https://dartsapi.com): výsledky, průměr, first 9, 180, zavření a denní Order of Merit. Klíč `DARTSAPI_KEY` v `.env` nebo v administraci, jen na serveru. Orchestrátor ho volá první; hromadně `php scripts/fantasy-sync-dartsapi.php [--from=] [--to=] [--limit=]`. Bezplatný klíč vidí jen včerejšek bez statistik, historie a statistiky vyžadují plán Archive nebo Complete. Počet zavření 100+ API neuvádí (zůstává `NULL`, jistá je jen nula).
- Neověřené výsledky z databází zápasů (`MatchHistory::TRUSTED`) slouží přehledům, dovednostem a doporučením. Body, ceny po kole a odměny berou dál jen `VERIFIED`.
- Chybějící fotky: `php scripts/fantasy-fetch-photos.php --dry-run --only-priced` (volné licence, nálezy projít očima). Snímek hráčů pro ukázkový režim iOS: `php scripts/fantasy-export-demo.php <soubor.swift>`.
- Sezóna `2027` ve stavu DRAFT (`--create-season=2027`): 137 hráčů v kategoriích podle OoM k 22. 11. 2026 a počáteční ceny £3M–£35M.
- Fantasy klub: založení, validace, emblémy, barvy, úprava, smazání a opětovné založení, vstup do sezóny (i pozdní), kapitál přes ledger, karty poměrně, XP za založení.
- API (11 endpointů) za přepínačem `game_open`.

**Kalendář 2027 není importovaný.** V repozitáři je jen katalog 2026 a oficiální kalendář PDC 2027 je potřeba získat (fáze 2, úloha „Import kalendáře“). Turnaje ani termíny se nevymýšlejí.

---

## 8. Rizika a otevřené otázky

| # | Riziko | Dopad | Návrh |
|---|---|---|---|
| R1 | **Rozpočet nic nerozhoduje.** Horní meze rozpětí ze zadání dávají 35 + 25 + 18 + 12 + 6 = **£96M < £100M**. Každý si na začátku koupí nejdražšího hráče ve všech kategoriích. | Chybí ekonomické rozhodování, všichni začínají stejně | Před spuštěním: snížit počáteční kapitál (např. £85M), nebo zvednout horní meze, nebo zúžit rozpětí. Ověřit historickou simulací (fáze 8). Hodnoty jsou v nastavení a v `fantasy_player_categories`. |
| R2 | Pokrytí statistik u floor turnajů (Players Championship) může být nerovnoměrné | ADVANCED profil nelze používat, role a karty závislé na statistikách nepůjdou | Rozhodnout po reálném PoC. Výchozí profil pro PC je BASIC. |
| R3 | Licence dat PDC/PDPA/DartConnect neověřené | Právní riziko | Automatizace zdrojů vypnutá, dokud ji admin nepovolí. Získat souhlas nebo licenci. Fotky hráčů jen s licencí (stejně jako kariéra). |
| R4 | Cena OpenAI web search na turnaj neznámá | Rozpočet 25 USD nemusí stačit na 15minutový polling | Polling jen v aktivních turnajích a dávkově po kolech. Throttling nad 80 %. Měřit v PoC. |
| R5 | Halucinace modelu | Falešné výsledky | Validátor + citace + 2 nezávislé sběry + oficiální zdroj. Odměny jen z VERIFIED. |
| R6 | Skutečná jména a podoby hráčů | Licence a souhlas | Stejné jako v kariéře: před veřejným spuštěním souhlas nebo licence PDC. |
| R7 | Duplicita OpenAI klienta (Radar × Fantasy) | Údržba | Později vytáhnout společné rozhraní. Teď oddělené kvůli samostatným rozpočtům a nastavení. |
| R8 | Triggery v produkci s binlogem | Založení triggeru může vyžadovat `SUPER` / `log_bin_trust_function_creators` | Ověřit na produkční MariaDB před nasazením migrací. |
| R9 | Web search s filtrem `pdc.tv` vrací neexistující subdomény (`omg.pdc.tv`, `store.pdc.tv` apod.) | Citace by vedly na neexistující hosty, případně by je validátor uznal za oficiální | **Vyřešeno:** `allowed_domains` obsahuje `www.pdc.tv` místo `pdc.tv`, oficiální zdroj = přesný host z `official_hosts` |
| R10 | Oficiální web PDC není dostupný přes web search | Bez oficiální citace by žádný výsledek nedosáhl VERIFIED | **Vyřešeno:** VERIFIED i shodou ≥ 2 různých nezávislých feed skupin z registru zdrojů ve ≥ 2 sbězích. Wikipedie se nepočítá, data přebírá. |
| R11 | Licence všech zdrojů (PDC, PDPA, DartConnect, Darts Orakel, Darts Database, Flashscore/Livesport/Darts24, Mastercaller, Darts Rankings, Darters) jsou **neověřené** | Právní riziko | Web search citací veřejných stránek je zapnutý jen u zdrojů, které už fáze 0 používala; automatizace (API, přímé stahování) jde zapnout jen s licencí ALLOWED. Podmínky musí posoudit člověk (ideálně právník) před veřejným spuštěním. |
| R11a | Darts API je v registru `ALLOWED` podle podmínek v1.2 (bod 5: vlastní produkt i komerčně, ukládání a zobrazení ano, hromadný přeprodej ne) | Změna podmínek | Před ostrým spuštěním podmínky znovu projít; vypnout jde v administraci |
| R12 | DartConnect API (`public-api.dartconnect.com`) přesměrovává na přihlášení, kontrakt není veřejný | Detailní statistiky jen přes web search | Adaptér připravený a vypnutý; mapování až s licencí a dokumentací od DartConnect. Přístup se neobchází. |
| R13 | Živý polling po 15 min je při 25 USD/měsíc drahý | Rozpočet se vyčerpá během velkých turnajů | Výchozí intervaly + cache + throttling; po vyčerpání úlohy SKIPPED, data označená jako neaktuální, admin dostane upozornění. Odhad nákladů je v administraci (Plán a fronta). |
| R14 | Doména `pdc.tv` v registru by pustila i vymyšlené subdomény (`tv.pdc.tv`) | Neoprávněná shoda zdrojů | **Vyřešeno:** doména zapsaná s `www.` platí jen pro přesný host; test hlídá `tv.pdc.tv`. Na dev DB to vrátilo 3 čtvrtfinále PC 34 z VERIFIED na PROVISIONAL. |

---

## 9. Roadmapa

| Fáze | Stav | Obsah |
|---|---|---|
| 0 Data Feasibility | **hotovo, PoC proběhl (sběr po kolech)** | Kontrakty, OpenAI klient, validátor, collector, rozpočet |
| 1 Foundation | **hotovo** | DB, migrace, import, sezóny, kategorie, ceny, klub, ledger, API |
| 2 Data Engine | **hotovo** (kap. 11) | Registr zdrojů, orchestrátor, kalendář, žebříčky, listiny, losování, výsledky, statistiky, ověření, CRON, administrace datových zdrojů |
| 3 Fantasy Core | **hotovo** (kap. 12) | Gameweek Engine (stavový automat), Team Builder, přestupy, povinné výměny, rotace, uzamykání |
| 4 Economy & Scoring | **hotovo** (kap. 12) | Scoring Engine (BASIC/ADVANCED, normalizace, pořadí bonusů), Price Engine, odměny, žebříčky |
| 5 Fantasy UI | **hotovo** | iOS `Features/Fantasy`: onboarding, dashboard, sestava, přestupy, centrum kola, klub; demo režim jen v DEBUG (`DARTIQO_FANTASY_DEMO`) |
| 6 Community | **hotovo** | Ligy, pozvánky, přátelé, soukromí, notifikace, sdílení do Social se souhlasem |
| 7 Admin Center | **hotovo** | `/app/admin/fantasy`: datové zdroje, sezóny, kola (včetně Premier League Fantasy), pravidla, bodování, ceny, kluby, ligy, audit |
| 8 Historical Testing | **hotovo** (`BALANCING.md`) | Simulátor sezóny, balancování, zátěžový a bezpečnostní test, Price Engine v2. Blokuje ověřená historie (paid pipeline – rozhodnutí uživatele) |
| 9 Advanced | **hotovo** (kap. 13) | Karty, Scout, mise, Manager XP, trofeje, Hall of Fame, divize, Head-to-Head, Premier League Fantasy |

---

## 10. Provoz

```
php scripts/fantasy-setup-db.php          # jednorázově (admin DB), heslo z FANTASY_DB_PASSWORD
php scripts/fantasy-migrate.php
php scripts/fantasy-import.php --create-season=2027
php scripts/fantasy-import-season.php --season=2026   # sezóna z odehraného ročníku (kola, účast, body), rovnou ACTIVE; opakovatelné
php scripts/fantasy-prepare-season.php 2027   # příští ročník z ručně sepsaného kalendáře, opakovatelné
php tests/fantasy/run.php                 # 125 testů, vlastní DB *_test, bez sítě
php scripts/fantasy-cron.php tick         # CRON každou minutu: plánovač + dávka fronty
php scripts/fantasy-cron.php job 123      # jedna úloha
php scripts/fantasy-cron.php enqueue sync_season_calendar season=2027
php scripts/fantasy-reverify.php          # po změně zdrojů / feed skupin / official_hosts (neplacené)
php scripts/fantasy-feasibility.php       # test datové proveditelnosti (PLACENÉ)
```
`.env`: `FANTASY_SECRETS_KEY` (64 hex) pro klíče zadané v administraci; jinak platí `OPENAI_API_KEY` / `DARTCONNECT_API_TOKEN` z prostředí serveru.
Hra je pro hráče zavřená, dokud admin nenastaví `fantasy_settings.game_open = 1`.

---

## 11. Datové zdroje a automatický engine (fáze 2)

### Architektura

```
CRON tick ─► JobScheduler ──(plán z fantasy_sync_schedule, rozsah z kalendáře)──► fantasy_sync_jobs
                                                                                     │
JobRunner (zámek, retry 5·2^n min, DEAD, rozpočet → SKIPPED + data_stale + upozornění) ◄┘
   │
   ▼
DataOrchestrator ── plán z matice priorit (SourceRegistry::plan)
   │   1. licencované API (DartConnect – vypnuté bez licence)
   │   2. web search omezený na PRIMÁRNÍ zdroje typu údaje
   │   3. SEKUNDÁRNÍ zdroje jen jako fallback nebo nezávislé potvrzení
   ▼
OpenAiWebSearchProvider ─► OpenAiResponsesClient (cache, rozpočet, strict schema, citace)
   ▼
DataValidator ─► FantasyDataCollector / SeasonCalendarImporter / RankingImporter
   │   ImportJournal: import + surová odpověď + citace (doména, zdroj, úroveň, oficiálnost)
   │   pozorování (otisk obsahu) → ověření → ConflictResolver → revize
   ▼
pro_* (PROVISIONAL → VERIFIED) ─► události: sync_match_statistics, calculate_fantasy_points (fáze 4)
```

GPT jen hledá a strukturuje. Identitu hráčů, ověření, body, ceny i odměny určuje backend.
Jednotlivé „providery“ ze zadání jsou profily jednoho poskytovatele omezené na zdroje z registru:

| Zadání | Implementace |
|---|---|
| GPTWebSearchProvider | `OpenAiWebSearchProvider` (bez omezení = všechny zapnuté zdroje) |
| PDCCalendarProvider, PDPACalendarProvider | orchestrátor: `withSources(['pdpa'])`, pak `['pdc']` pro typ `calendar` |
| PDCRankingProvider, PDCEntryListProvider | primární vrstva typů `rankings`, `tour_cards`, `entry_lists`, `withdrawals` |
| DartConnectResultsProvider | `DartConnectApiProvider` (licencované API, vypnuté) + web search na dartconnect.com |
| FlashscoreResultsProvider, DartsOrakelStatsProvider, MastercallerHistoryProvider, DartsRankingsProvider | sekundární vrstva podle matice (`withSources([...])`) |
| FantasyDataValidator / SourceRegistry / ConflictResolver / Cache | `DataValidator`, `SourceRegistry`, `ConflictResolver`, `DataCache` |
| FantasyDataOrchestrator | `DataOrchestrator` |

### Pravidla ověření

- Každý sběr je pozorování s otiskem obsahu (otisk ignoruje neuvedené statistiky, takže nová pole neruší shodu se starými sběry).
- **VERIFIED** = aspoň `auto_verify_min_sources` (2) sběrů se stejným otiskem **a** buď citace přesného oficiálního hostu (`official_hosts`), nebo aspoň `corroborating_min_domains` (2) různých **feed skupin**.
- Feed skupina: weby přebírající stejný feed jsou jeden zdroj (flashscore + livesport + darts24 = `livesport`). Darts Rankings, Darters a Wikipedie nepotvrzují.
- Statistiky uvádí každý web jinak, proto stačí i shoda samotného výsledku (vítěz, typ a skóre) ze dvou feed skupin; statistiky zůstanou ze zdroje, který je uložil.
- `ConflictResolver`: rozpracovaný zápas se smí posunout; sekundární nesouhlas s ověřeným výsledkem nic nemění (jen Review Queue `SECONDARY_DISAGREES`); první oficiální nesouhlas = CONFLICT; oprava potvrzená druhým oficiálním sběrem = revize `CORRECTION` + úloha `calculate_fantasy_points`.
- Totéž platí pro termíny turnajů (změna ověřeného termínu → `RESCHEDULED`, revize, upozornění) a snímky žebříčků.
- Testovací fixtures nikdy nejsou VERIFIED. Ruční ověření adminem vyžaduje poznámku se zdrojem (`verification_method = ADMIN`).

### Kontrakt dat

`Schemas` 1.1: výsledky (+ first 9, 140+, 100+, checkout %, external_id, časy), startovní listiny (5 stavů + entry_route), kalendář (termín jen `CONFIRMED`, jinak `TBC` bez data), žebříčky. Neuvedená statistika je `null`, nikdy 0; `pro_match_statistics.missing_fields` říká, co chybí, a `statCoverage()` ukazuje, co jde bodovat u všech zápasů. Jednotný kontrakt zápasu: `GET /app/admin/fantasy/match/{id}` (`MatchContract`).

### Herní kola z kalendáře

`SeasonCalendarImporter::proposeGameweeks()` – jen fantasy turnaje (PC, ET, Major) s potvrzeným termínem; PC ve dnech po sobě na stejném místě = jedno kolo; hlásí překryvy a turnaje bez termínu. `applyProposal()` zakládá kola jako DRAFT. `GameweekReadiness` pustí otevření kola, až je ověřený termín, ověřená finální startovní listina a z ověřených hráčů s cenou jde postavit platný tým v rámci kapitálu.

### CRON

Na serveru stačí jeden řádek crontabu (`fantasy-cron.php tick` každou minutu); kdy která úloha běží, určuje `fantasy_sync_schedule`. `INTERVAL` = po uplynutí minut, `DAILY` = v `run_at` pásma `cron_timezone` (Europe/Prague), s `weekday` jen v daný den týdne. Zmeškaný termín se dožene při dalším spuštění.

| Úloha | Kdy | Rozsah | Cena |
|---|---|---|---|
| advance_gameweeks | 5 min | posun kol (otevření, uzávěrka, průběh, ověřování) + `SeasonPlanner` (kola z kalendáře, ceny, přechod ročníku) | zdarma |
| fantasy_notifications | 5 min | notifikace ze stavu hry | zdarma |
| sync_season_calendar | pondělí 5:00 | ročník, kde ještě něco začne; od října i příští | GPT |
| sync_pdc_rankings | pondělí 5:10 | Order of Merit (Darts API, jinak GPT) | zdarma |
| sync_professional_players | pondělí 5:20, leden–únor | Tour Card po Q-School | GPT |
| sync_dartscores | denně 6:00 | los od 7 dnů předem, výsledky a statistiky, dokud turnaj není COMPLETED (nejvýš 30 dnů) | zdarma |
| sync_entry_lists | denně 6:15 | turnaje do 7 dnů, dokud není známé celé pole; ne Players Championship | GPT |
| verify_pending_results | denně 6:30 | neověřené zápasy posledních 14 dnů: nejdřív Darts API, GPT jen na zbytek; skončený turnaj hned uzavře | zdarma / GPT |
| verify_completed_tournament | denně 6:45 | skončený turnaj → COMPLETED, až je vše ověřené; jinak zítra znovu | zdarma |
| sync_withdrawals | jednou, do 2 h před uzávěrkou | turnaje otevřeného kola | GPT |
| calculate_fantasy_points | událost / 30 min v běžícím kole | průběžné (PROVISIONAL) body; po opravě výsledku přepočet | zdarma |
| settle_gameweek | událost | uzavření kola z ověřených dat | zdarma |
| update_leaderboards, update_player_prices | událost | ruční přepočet (idempotentní) | zdarma |

Vypnuté, jen ručně (nahrazuje je denní sběr): `sync_upcoming_tournaments`, `sync_tournament_draws`, `sync_active_matches`, `sync_match_statistics`.

**Denní sběr (`DartScoresSync`)** stáhne stránku turnaje a průběh legů jen u zápasů, které databáze nemá, má s jiným skóre, nebo jim do 3 dnů po odehrání chybí statistiky. Když nic nového není, nezaloží ani import. `DartScoresEvent` (adresy, pojmenování kol, opravy) sdílí s hromadným stažením ročníku. Darts API na bezplatném plánu ukazuje jen včerejší výsledky, proto ověření běží hned po sběru.

**Startovní listina:** dartscores ani GPT nejsou oficiální zdroj, takže listinu potvrzuje administrátor jedním tlačítkem (přehled Fantasy › Startovní listiny k potvrzení). Potvrzení udělá z hráčů na listině `CONFIRMED` + `VERIFIED`, zdroj se zapíše do auditu a další sběr ho nezruší.

**Players Championship** se losuje až v den turnaje. Kolo se proto otevře bez listiny, jakmile je ověřený termín: rozpočet se kontroluje na držitelích Tour Card a účast všech zůstává `UNCONFIRMED`.

**Sezóna (`SeasonPlanner`):** `php scripts/fantasy-prepare-season.php 2027` připraví ročník z `database/fantasy/data/calendar-2027.json` (ručně sepsaný, každý termín ze dvou zdrojů). CRON pak sám zveřejňuje nová kola na konci sezóny, posouvá uzávěrky po změně termínu nebo zveřejnění začátku prvního zápasu a přecení hráče podle nového Order of Merit, dokud do sezóny nevstoupí první klub. Aktivní ročník ukončí po posledním kole a spustí další. PDPA v podmínkách zakazuje automatické stahování, proto se její stránky čtou jen ručně.

### Administrace `/app/admin/fantasy`

Přehled (spotřeba, fronta, upozornění, stav zdrojů), Datové zdroje (whitelist, přepínače, licence, matice priorit, přidání zdroje), Plán a fronta (intervaly, ruční spuštění, odhad nákladů), Ke kontrole (rozpory, ruční ověření, založení hráče), Turnaje a data (stav ověření, pokrytí statistik, návrh kol), Importy a náklady, Nastavení a klíče (šifrovaně, zobrazuje se jen konec klíče). Jen admin, CSRF, audit.

### Výsledek testu datové proveditelnosti

Viz `docs/fantasy/DATA_FEASIBILITY.md`.

---

## 12. Herní jádro, ekonomika a bodování (fáze 3–4)

### Herní kolo

`DRAFT → UPCOMING → OPEN → LOCKED → IN_PROGRESS → VERIFYING → COMPLETED`, mimořádně `POSTPONED`, `CANCELLED`, `SUSPENDED` (jen admin s důvodem).

- **Publikace:** jen z ověřeného termínu turnaje. Uzávěrka = první zápas − `deadline_minutes_before` (30 min); bez známého času zápasu půlnoc místního času prvního dne − 30 min. Major → násobič 1,5.
- **Otevření:** jen když `GameweekReadiness` pustí (ověřená listina, ověřený termín, platný tým v rozpočtu). Současně se zafixují pravidla kola (`fantasy_gameweek_rules`, hash) a cenový snapshot (`fantasy_gameweek_players`); během kola se ceny nemění. Otevřené je vždy jen jedno kolo hlavní soutěže. Kolo, které se do uzávěrky neotevřelo, další neblokuje a administrátor dostane upozornění `GAMEWEEK_MISSED`.
- **Uzávěrka (server):** sestavy všech klubů se uzamknou (`fantasy_gameweek_lineups`), nasazení se rezervují, aktivní karta se zamkne, nevyužitá povinná práva vyprší. Neúplná sestava kolo vynechá.
- **Uzavření:** jen když jsou všechny turnaje dokončené a všechny zápasy ověřené. Pořadí kroků: finální body → rotace (nastoupil = CONSUMED, jinak RELEASED) → odměny → ceny → žebříčky. Každý krok je idempotentní.
- **Zrušení:** sestavy VOID, nasazení uvolněná, karty vrácené, žebříček přepočítaný.
- **Odehraný ročník** (`PastSeasonImporter`, `GameweekEngine::importPast`): kola, která začala před otevřením Fantasy, jdou z `DRAFT` rovnou do `COMPLETED` (běžící do `IN_PROGRESS`) mimo běžné přechody, s auditem `gameweek.import_past`. Spočítají se body hráčů a očekávané body k začátku kola (jen ze zápasů před ním). Nevznikají sestavy, mise, odměny ani změny cen a `data_verification` zůstává `PROVISIONAL`, protože výsledky nikdo neověřil. Účast plyne ze zápasů; v úplném pavouku je každý, kdo nehrál, `NOT_PARTICIPATING`. U běžícího MS ji dává celý los z dartscores.co.uk (`entrants`, 128 hráčů = uzavřená listina), takže potvrzený je i ten, kdo první zápas teprve čeká. Opakovaný import účast a očekávané body už uložených kol přepočte (`GameweekEngine::refreshPast`), jen ne u kol, do kterých někdo nasadil sestavu. Ceny všech importovaných kol jsou ceny ze dne importu, ne dobové.
- **Sezóna 2026** (založená 19. 12. 2026): 40 kol z 57 turnajů od World Masters po probíhající World Darts Championship. MS 2026 (12/2025–1/2026) patří do ročníku 2025, proto v ní není.

### Sestava a přestupy

- 5 hráčů, jeden z každé kategorie (slot = kategorie). Kapitán povinný, vicekapitán volitelný. Role podle profilu kola (BASIC: Match Winner; ADVANCED: Maximum Hunter, Finisher, Power Scorer), každá nejvýš jednou.
- Do první uzamčené sestavy klubu jsou změny volné (INITIAL). Potom jen výměny ve stejné kategorii: 2 zdarma na kolo, každá další −4 body (PAID). Povinná výměna (MANDATORY, zdarma) vzniká, když se hráč odhlásí / nehraje / nekvalifikoval, změnil kategorii nebo je blokovaný rotací; platí jednou a jen za toho hráče.
- Nákup za cenu snapshotu kola, prodej za `Money::sellingPrice` (polovina zisku, celá ztráta). Vše přes ledger; hotovost nikdy záporná. Souběh: zámek klubu + `version` sestavy; opakování: `Idempotency-Key`.

### Rotace

Hráč smí za klub nastoupit nejvýš **3× v 10 po sobě jdoucích kolech** (počítá se klubu, ne vlastnictví – prodej a zpětný nákup limit nesmaže). Blokovaného hráče nejde koupit; když je ve vlastnictví, v kole sedí (0 bodů, sestava zůstává platná). Výjimky: karta Free Pass, nebo nezbytné uvolnění, když v kategorii není žádný jiný potvrzený hráč bez blokace (zapíše se jako EXEMPT).

### Bodování

1. Hráč: body událostí ze zápasů (BASIC: výhra, prohra, leg, vítěz turnaje; ADVANCED navíc 180, checkouty, pásma průměru – jen nejvyšší, nine-darter). Výhra bez hry (walkover, bye) = jen výhra, bez legů a statistik. Statistika, kterou zdroje nepokryly u všech zápasů kola, se v kole nepočítá nikomu.
2. Normalizace délky zápasu: legy × (11 / délka), v mezích 0,5–1,5; sety jako 3 legy.
3. Sestava: základ → role (+50 % příslušných událostí) → násobič kategorie (1,00 / 1,15 / 1,30 / 1,50 / 1,75) → kapitán ×2 (Triple Captain ×3; když kapitán nenastoupí, přechází na vicekapitána) → karta → násobič Majoru → součet → penalizace.
4. Body se zapisují jako `PROVISIONAL` už v průběhu; `FINAL` (a s nimi odměny) jen z ověřených dat. Oprava výsledku = nová revize zápasu, staré události se označí `superseded`, kolo se přepočítá a odměna se opraví protizápisem.

### Karty

Triple Captain, Money Boost (dočasná sestava s rozpočtem +£10M, bez vlastnictví a bez pohybu hotovosti), Free Pass, Maximum Storm (jen ADVANCED), Giant Killer (Underdog ×2), All In (+25 % kladného součtu). Nejvýš jedna na kolo, zrušit jde jen před uzávěrkou.

### Odměny, ceny, žebříčky

- **Odměny** (jen hlavní soutěž, aspoň `min_managers_for_rewards` manažerů): TOP 1 % £1,5M, 5 % £1M, 10 % £0,75M, 25 % £0,5M, 50 % £0,25M; nesčítají se; strop £15M za sezónu.
- **Ceny** po uzavřeném kole: forma 40 %, fantasy body na £M 25 %, poptávka 20 % (do `min_managers_for_demand` neutrální), žebříček 10 %, aktivita 5 %. Index → změna podle tabulky (0 / ±£0,25–1M), krok £0,25M, meze kategorie. Chybějící data = neutrální faktor. Historie s důvodem; jednou za kolo a verzi. `equilibrium()` hlásí, když nejdražší tým vejde do rozpočtu (R1).
- **Žebříčky:** sezóna, kolo, měsíc, země, ligy. Pořadí: body ↓, body bez karet ↓, placené přestupy ↑, jinak sdílené místo.

---

## 13. Pokročilé funkce (fáze 9)

Migrace `0016_advanced.sql`. Vše je **kosmetické nebo samostatné** – nic z fáze 9 nemění rozpočet, ceny ani hlavní pravidla, kromě bodů za mise, které jsou pro všechny stejné.

### Mise kola (`Progression/MissionEngine`)

- Při otevření kola hlavní soutěže se vylosují mise ze šablon (BASIC i ADVANCED; `MAXIMUM_PARTY` a `BIG_FISH` jen pro ADVANCED profil). Jsou stejné pro všechny kluby.
- Vyhodnocení je krok 9 bodování: jen platná uzamčená sestava, z vypočtených událostí a efektivního kapitána. Body se zapisují do `mission_points` a počítají se i do `base_points_without_chips` (mise nejsou karta). XP za mise až po uzavření kola.

### Manager XP a trofeje (`Club/ManagerXp`, `Progression/XpLedger`, `Progression/TrophyEngine`)

- XP je idempotentní ledger (`fantasy_xp_transactions`, klíč `důvod#n`); storno zápornou položkou. Úrovně: Rookie 0, Contender 1 000, Professional 5 000, Elite Manager 15 000, Master 40 000, Legend 100 000.
- Úroveň odemyká **jen** tituly a rámečky profilu (`fantasy_clubs.title_code`, `frame_code`). Nikdy rozpočet ani soutěžní výhodu.
- Trofeje kola (Gameweek Champion, Maximum King, Giant Killer, Master Tactician, Perfect Team), měsíce (Monthly Champion) a sezóny (Season Champion, Financial Master). `reconcile` při opravě výsledku trofeje přidá nebo odebere a XP vyrovná protizápisem.
- Sezónní trofeje, konec divizí a vítězové H2H lig (`H2H_CHAMPION`, scope `league:<id>`) se udělí při přepnutí sezóny na `FINISHED` v administraci (`GameAdmin::finishSeason`, auditováno).
- Hall of Fame čte jen z trofejí a bodů; klub se soukromím `NOBODY` je anonymní.

### Head-to-Head (`Community/HeadToHead`)

- Liga typu `HEAD_TO_HEAD` (max. 20 členů). Při uzávěrce kola hlavní soutěže se rozlosují dvojice kruhovým systémem (lichý počet → volno). Tabulka `fantasy_head_to_head`.
- Výsledek se **neukládá** – odvozuje se při čtení z `fantasy_club_gameweek_points`, a to jen u kola `COMPLETED`. Oprava bodů se tak promítne sama. Neplatná sestava = 0 bodů. Výhra 3, remíza 1, prohra 0.

### Divize (`Community/Divisions`)

- Skupiny po 20 podle úrovní (Premier Division, Championship, League One, League Two; víc skupin na úrovni → písmeno A/B/C). Přiřazení při otevření kola je idempotentní a respektuje loňský postup/sestup.
- Pořadí podle bodů sezóny. Na konci sezóny 1 postupuje, 3 sestupují; postup dává trofej `DIVISION_PROMOTED`.

### Premier League Fantasy (`Special/PremierLeagueFantasy`)

- Samostatná soutěž: kola s `competition = SPECIAL`, `special_code = PREMIER_LEAGUE`, vlastní řada pořadí od 1001. Admin je vytvoří jen z ověřeného turnaje kategorie Premier League.
- Otevřít jde jen s aspoň 4 ověřenými potvrzenými hráči. Manažer vybere 3 hráče a kapitána (×2) do uzávěrky (`fantasy_special_entries`).
- Bez rozpočtu, cen, rotace a odměn; nic se nepřenáší do hlavní hry. Hlavní žebříčky, odměny, ceny a forma (Price Engine, Auto Pick, katalog kol) filtrují jen `competition = 'MAIN'`. Vítěz večera dostane trofej `PL_NIGHT_CHAMPION`.

### Scout (`Pro/Scout`)

- Ukazatele počítá server: `RISING_STAR`, `BEST_VALUE`, `HIDDEN_GEM`, `DIFFERENTIAL`, `MOST_SELECTED`, `IN_FORM`, `PRICE_DROP`, `ROTATION_LOCKED`, `DOUBTFUL`. Účast vychází ze snapshotu příštího kola, bez něj z ověřených přihlášek turnaje; `DOUBTFUL` jen když seznam existuje.
- Rotace se ukazuje jen pro klub, který se ptá. Statistiky jen z ověřených zápasů; chybějící se nedomýšlejí.

### Testy

`tests/fantasy/advanced.php` (mise, trofeje a XP, konec sezóny + Hall of Fame, Head-to-Head, divize, Premier League Fantasy, Scout). Celá sada: 94/94.

## 14. Tactical Five

Pět unikátních hráčů na pozicích CAPTAIN, POWER, FINISHER, SNIPER, WARRIOR; kdokoli kamkoli. Nahrazuje povinné kategorie,
role, vicekapitána a rotaci. Podrobnosti: `TACTICAL_FIVE.md`, vyvážení: `BALANCING.md`, bod 7.

- **Režim** drží sezóna (`game_mode`) a otisk v kole (`lineup_template`). Odehraná i klasická kola se počítají původními pravidly.
- **Matice bodů** (`Tactical/PositionScoring`) je verzovaná a po aktivaci neměnná; kolo si ji při otevření uloží. Hráč má
  přesně jednu řadu bodů – podle uzamčené pozice. Role, kategorie ani násobič kapitána se nepřičítají.
- **Náhradní řádek** (FALLBACK) platí jen pro pozici, jejíž statistiku zdroj u zápasu neuvádí.
- **Doporučení** (`SkillEngine`, `PlayerIntelligence`, `LineupOptimizer`, `TacticalAdvisor`) jsou deterministická, jen z ověřených
  zápasů. Pod minimálním vzorkem vrací `null` a `limited_data`. Do bodů ani cen nevstupují, GPT je nepočítá.
- **Výměna pozic** není přestup: je zdarma, i cyklická, do uzávěrky. Hlídá ji stejný zámek klubu a verze sestavy jako přestupy.
- **API:** `positions`, `positions/scoring`, `team/switch-positions`, `team/optimize-positions`, `team/analysis`, `market`,
  `players/{id}/skills|position-fit|position-performance|tactical`, `gameweeks/{id}/position-points`, `club/tactical-stats`,
  `leaderboards?scope=POSITION`.
