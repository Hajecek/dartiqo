# Dartiqo Career – architektura

Kariérní režim profesionálního šipkaře. Modul uvnitř existujícího Dartiqo, ne samostatná aplikace.
Tento dokument zachycuje stav po **fázích 1–4** (Foundation, Playable Career, Professional World, Career Immersion) a rozhodnutí, na kterých stojí.
Plán fází je v [CAREER_ROADMAP.md](CAREER_ROADMAP.md).

## 1. Výchozí stav projektu (analýza)

| Oblast | Co v Dartiqo existuje | Jak to kariéra používá |
|---|---|---|
| Backend | PHP 8.2, vlastní mini‑framework (`app/Core`: `Application`, `Router`, `Request`, `Database` nad PDO, `View`), bez Composeru | Kariéra je další modul ve stejném frameworku (`app/Career`). Žádný nový framework ani mikroslužba. |
| Databáze | MariaDB 10.4, DB `dartiqo`, schéma v `database/schema.sql`, ruční migrační SQL soubory | Nová DB `dartiqo_carreer` s vlastním připojením, vlastními migracemi a vlastním DB uživatelem. |
| Autentizace | Web: PHP session + remember cookie (`App\Core\Auth`), CSRF přes `X-CSRF-Token`. Mobil: Bearer token (`api_tokens`, `ApiController::requireUser`) | Kariéra nemá žádné vlastní účty. Web endpointy používají `auth()->user()`, API endpointy `ApiController::requireUser()`. |
| Role | `users.role ENUM('user','admin')`, zatím bez admin rozhraní | Career Administration (`/app/admin/career`) pouští jen `role = admin`. |
| Statistiky | `matches` + `MatchInsights::summary()` (průměr, checkout %, 180, …) | Při založení kariéry se jen **čte** souhrn a uloží se jako snapshot do kariérní DB. |
| Herní engine | X01 engine, boti, checkout logika – v iOS aplikaci (Swift: `Core/Game/GameEngine.swift`, `Core/Bot/*`). Na serveru `App\Services\OnlineX01` pro online zápasy | Fáze 2: `MatchEngine` napojí kariérní zápas na existující X01 pravidla (server ověřuje, klient hraje). Ve fázi 1 se engine nemění. |
| Frontend | Server‑rendered PHP šablony + Tailwind 4 (`src/input.css` → `assets/css/style.css`) + `assets/js/app.js`; `/app/career` byla prázdná stránka v navigaci | `/app/career` je Career Hub; detail kariéry je `/app/career/{id}`. Styl a komponenty (`panel`, `pill`, `eyebrow`, akcent `#faff00`) se přebírají. |
| iOS | SwiftUI aplikace mluví s `/api/v1/*` | Kariérní API `/api/v1/careers/*` je připravené pro budoucí iOS modul (fáze 2). |

## 2. Rozhodnutí (ADR)

### ADR‑1: Oddělená databáze `dartiqo_carreer`
- Kariéra má vlastní DB s přesným názvem `dartiqo_carreer` (záměrně s „rr“, tak zní zadání).
- Připojení: `config/career.php`, proměnné `CAREER_DB_HOST`, `CAREER_DB_PORT`, `CAREER_DB_DATABASE`, `CAREER_DB_USERNAME`, `CAREER_DB_PASSWORD`. Hodnoty se berou z prostředí nebo z `.env` v kořeni projektu (gitignored, Apache ho nevydá – `.htaccess` blokuje soubory začínající tečkou). Ve zdrojovém kódu nejsou žádná hesla.
- DB uživatel `dartiqo_career` má práva **jen** na `dartiqo_carreer` (a `dartiqo_carreer_test` pro testy). Do `dartiqo` nemůže zapisovat ani číst – vše z hlavní DB čte aplikace přes hlavní připojení. Setup: `database/career/setup.sql` (spouští admin DB).
- `Application::careerDb()` / helper `career_db()` – líně vytvořené druhé PDO připojení. Hlavní `db()` se nemění.

### ADR‑2: Integrita mezi databázemi v aplikační vrstvě
- Cross‑database foreign key `career_saves.user_id → dartiqo.users.id` MariaDB technicky umí jen v jedné instanci a svazoval by obě DB (zálohy, migrace, práva). Proto **žádný** cross‑DB FK.
- `user_id` v kariérní DB nikdy nepochází od klienta: bere se vždy z ověřené session/tokenu.
- `CareerAccess::own()` načítá kariéru výhradně `WHERE id = ? AND user_id = ?`. Cizí nebo neexistující kariéra vrací stejnou 404 (neprozrazuje existenci).
- Smazání uživatele v hlavní DB kariéry nesmaže samo; `CareerDiagnostics` hlásí osiřelé kariéry (admin).

### ADR‑3: Migrace jen pro kariérní DB
- `database/career/migrations/NNNN_name.sql`, spouští `php scripts/career-migrate.php` (`CareerMigrator`).
- Evidence v `career_schema_migrations` (název + SHA‑256). Změna už aplikované migrace = chyba, ne tiché přepsání.
- Pojistka: migrátor před během ověří `SELECT DATABASE()` = nakonfigurovaná kariérní DB **a** že se liší od hlavní DB. Nikdy tedy nemůže sáhnout na `dartiqo`.

### ADR‑4: Virtuální čas
- Každá kariéra má `current_game_date`, `current_season`, `last_simulated_game_date`, `game_status`, `simulation_seed`, `state_version`, `active_*_id`.
- Reálný čas (`created_at`, `updated_at`, `last_played_at`) je jen audit. Žádný cron, žádný background job, žádný výpočet z `NOW()` v herní logice. Kariéra, kterou nikdo neotevře, stojí.
- Herní datum posouvá jen `CalendarEngine::advance()` na výslovný požadavek (den / další událost / další turnaj / do data). Události se zpracují chronologicky (`game_date`, `sequence`, `id`) a posun se zastaví na první události, která vyžaduje rozhodnutí (`requires_decision`), nebo při stavu `in_match`.
- Seed: `simulation_seed` se vygeneruje při založení; každé náhodné rozhodnutí je odvozené z `(seed, career_id, klíč události)` (`DeterministicRandom`), takže opakované zpracování dá stejný výsledek.

### ADR‑5: Ukládání, souběh a idempotence
- Každá mutace kariéry běží v transakci kariérní DB přes `SaveGameEngine::mutate()`:
  1. `SELECT … FOR UPDATE` na řádek `career_saves` (zámek proti souběžným požadavkům z více zařízení),
  2. kontrola `expected_version` (optimistická verze od klienta; nesoulad = HTTP 409 + aktuální stav),
  3. kontrola `Idempotency-Key` v `career_operations` (opakovaný požadavek vrátí uloženou odpověď a nic znovu nezpracuje),
  4. provedení operace, `state_version + 1`, checkpoint do `career_save_checkpoints`.
- Autosave = každá mutace je okamžitě trvalá. Checkpoint (malý JSON snímek stavu) se zapisuje po posunu data a po rozhodnutí; slouží k diagnostice a obnově.
- Fáze 2 rozšíří totéž na náhozy v zápase (`career_matches.state`, verze na zápase).

### ADR‑6: Referenční data PDC vs. herní svět
- Referenční tabulky `pdc_*` se plní **jen** importérem. Každý řádek nese `source_id`, `import_batch_id`, `verification_status` (`verified` / `unverified` / `incomplete`) a `verified_at`.
- Při založení kariéry se referenční data **zkopírují** do `career_*` tabulek s `career_id` (hráči, atributy, kalendář sezóny). Od té chvíle se svět vyvíjí sám. Nový import tak nikdy nezmění rozehranou kariéru ani její historii.
- Kariéra si pamatuje, z jakých import dávek vznikla (`career_saves.reference_snapshot`).
- Chybějící oficiální data se nevymýšlí. Když pro sezónu není ověřený kalendář, `SeasonEngine` vygeneruje strukturální kalendář s `is_simulated = 1` a bez prize money; UI to zřetelně označí.
- V repozitáři nejsou žádná skutečná PDC data (v projektu nebyly nalezeny žádné JSON soubory). Testovací fixture `tests/career/fixtures/pdc-fixture.json` obsahuje **smyšlené** záznamy se zdrojem `test-fixture` a stavem `unverified` – používá se jen v testech.

### ADR‑7: Normalizace oproti návrhu v zadání
Fáze 1 vytváří jen tabulky, které skutečně používá. Další přibudou migracemi v příslušných fázích.

| Návrh v zadání | Rozhodnutí | Důvod |
|---|---|---|
| `pdc_calendar` | sloučeno do `pdc_tournament_editions` (`start_date`, `end_date`) | kalendář = edice turnajů s daty; samostatná tabulka by data duplikovala |
| `pdc_prize_money` + `pdc_tournament_rounds` | jedna tabulka `pdc_tournament_rounds` (formát kola + prize money za kolo) | prize money je vlastnost kola konkrétní edice |
| `pdc_tournament_formats` | JSON `format` na edici + formát na kole | formáty se liší po kolech, JSON je verzovaný s edicí |
| `career_calendar` + `career_events` | jedna tabulka `career_events` | jedna časová osa, kterou `CalendarEngine` zpracovává v pořadí |
| `career_simulation_jobs` | ve fázi 1 nahrazeno `career_operations` (idempotentní operace) | fáze 1 nemá dlouhé simulace; job tabulka přijde s fází 2 |
| `career_match_sets` / `career_match_legs` / `career_match_statistics` | sloupce a JSON `summary` v `career_matches` | simulovaných zápasů jsou za sezónu tisíce; souhrn na řádku je rychlý a stačí |
| `career_match_visits` | `career_match_darts` (každá šipka, idempotentní přes `dart_id`) | aplikace hraje šipku po šipce (stejně jako online X01); návštěvy jdou ze šipek přehráním |
| `career_tour_cards`, `career_qualifications` | `career_players.tour_card_until` + `tour_card_route`, pravidla v `pdc_rules` | karta je vlastnost hráče v daném světě; historie je v trofejích a shrnutí sezón |
| `pdc_tour_card_rules`, `pdc_qualification_*`, `pdc_entry_fees` | jedna tabulka `pdc_rules` (klíč, sezóna, JSON hodnota, stav ověření) | pravidla verzovaná sezónou bez desítky malých tabulek |
| `career_player_form`, `career_player_development` | sloupce `form`, `fatigue`, `last_played_on` v atributech; vývoj při uzavření sezóny | forma je aktuální stav, ne historie |
| `career_history`, `career_records` | `career_season_summaries` + dotazy nad zápasy | rekordy a rivalita se počítají ze zápasů |
| `career_notifications`, `career_simulation_jobs`, `career_contracts` | zprávy = `career_news`; simulace běží synchronně po dnech (max 400 dní na požadavek); smlouvy = `career_sponsors` | žádná úloha na pozadí nesmí posouvat čas (ADR-4) |

## 3. Datový model (fáze 1)

```
Referenční data (pdc_*)                      Herní svět (career_*, vše s career_id)
──────────────────────────                   ─────────────────────────────────────
pdc_data_sources                             career_saves ── user_id (app-level → dartiqo.users)
pdc_import_batches ── pdc_import_errors        ├─ career_settings (1:1)
pdc_countries                                  ├─ career_seasons
pdc_venues                                     ├─ career_players ── career_player_attributes (1:1)
pdc_tournaments ── pdc_tournament_editions     ├─ career_tournaments ── career_tournament_entries
                   └─ pdc_tournament_rounds    ├─ career_events (časová osa)
pdc_players ── pdc_player_statistics           ├─ career_operations (idempotence)
          └─ pdc_tour_card_holders             └─ career_save_checkpoints
career_schema_migrations
```

Všechny `career_*` tabulky mají `career_id` s FK na `career_saves(id) ON DELETE CASCADE` a indexy začínající `career_id`. Hráč uživatele je jediný řádek s `is_user = 1` (unikátní `user_marker`).

## 4. Moduly (`app/Career`)

| Třída | Odpovědnost | Fáze |
|---|---|---|
| `CareerEngine` | orchestrace: založení, načtení, posun času, rozhodnutí, smazání | 1 |
| `CalendarEngine` | virtuální čas, chronologické zpracování událostí, zastavení na rozhodnutí | 1 |
| `SaveGameEngine` | transakce, zámek, verze stavu, idempotence, checkpointy | 1 |
| `SeasonEngine` | kalendář sezóny z referenčních dat nebo vygenerovaný | 1 (základ) |
| `PlayerProfileFactory` | počáteční schopnosti (statistiky Dartiqo / presety / vlastní) | 1 |
| `WorldSeeder` | kopie referenčních hráčů a kalendáře do kariéry | 1 |
| `PdcDataImporter` + `PdcDatasetValidator` | validace, verzování a import JSON | 1 |
| `CareerAccess` | vlastnictví kariéry | 1 |
| `CareerMigrator`, `CareerDiagnostics` | migrace, kontrola integrity | 1 |
| `DeterministicRandom` | reprodukovatelná náhoda ze seedu | 1 |
| `MatchSimulator` (SimulationEngine) | simulace zápasu leg po legu: šipky na leg z průměru a konzistence, double podle checkout %, výhoda začínajícího, tlak v rozhodujícím legu; kalibrováno tak, že simulovaný průměr ≈ atribut | 2 |
| `DartAI` | AI soupeř pro zápas v aplikaci: šipka po šipce na terč, cíl podle checkout cest, zásah podle atributů | 2 |
| `MatchEngine` | zápas v aplikaci nad serverovým X01 enginem Dartiqo (`OnlineX01`): autosave každé šipky, idempotence, undo, obnova přehráním | 2 |
| `TournamentEngine` (+ DrawEngine, QualificationEngine) | pole podle okruhu a žebříčků, nasazení, volné postupy, kola rozložená do dní, prize money, Q‑School karty | 2–3 |
| `RankingEngine` | Order of Merit z transakcí podle pravidel a herního data, výchozí stav ze skutečného žebříčku | 2 |
| `SeasonCloser` (+ TourCardEngine, PlayerDevelopmentEngine) | konec sezóny: karty (top 64, Challenge/Development), vývoj a stárnutí, konce kariér, talenti, shrnutí | 3–4 |
| `FinanceEngine`, `CareerChronicle` (NewsEngine), `CareerWorld` | finance a sponzoři, zprávy a trofeje, měsíční zpracování | 4 |
| `CareerQueries` | čtení pro obrazovky (žebříčky, hráči, H2H, pavouk, finance, historie) | 2–4 |

## 5. API

Web (session + CSRF, JSON) pod `/app/career/*`, mobil (Bearer) pod `/api/v1/careers/*`. Obě vrstvy volají stejný `CareerEngine`.

| Metoda | Web | API | Popis |
|---|---|---|---|
| GET | `/app/career` (stránka) | `/api/v1/careers` | seznam kariér uživatele |
| POST | `/app/career/new` | `/api/v1/careers` | založení (průvodce) |
| GET | `/app/career/{id}` (stránka) | `/api/v1/careers/{id}` | stav kariéry (dashboard) |
| POST | `/app/career/{id}/advance` | `/api/v1/careers/{id}/advance` | posun času `{mode: day\|next_event\|next_tournament\|until, until?}` |
| POST | `/app/career/{id}/events/{eventId}/decide` | `/api/v1/careers/{id}/events/{eventId}/decide` | rozhodnutí `{choice}` |
| POST | `/app/career/{id}/rename` | `/api/v1/careers/{id}/rename` | přejmenování |
| POST | `/app/career/{id}/delete` | `/api/v1/careers/{id}/delete` | smazání (soft delete) |
| GET | `/app/career/{id}/{rankings,players,finance,training,career}` | `/api/v1/careers/{id}/{rankings,players,calendar,finance,news,achievements,history}` | podstránky / čtecí pohledy |
| GET | `/app/career/{id}/players/{pid}`, `/tournaments/{tid}` | totéž pod `/api/v1/careers/{id}/…` | profil s H2H, turnaj s pavoukem |
| GET | – | `/api/v1/careers/{id}/matches/{mid}` | stav zápasu v aplikaci |
| POST | – | `/api/v1/careers/{id}/matches/{mid}/darts` | šipka `{seq, dartId, dart:{segment, multiplier}}` (idempotentní) |
| POST | – | `/api/v1/careers/{id}/matches/{mid}/undo` | vrácení šipky z vlastní rozehrané návštěvy |
| POST | `/app/career/{id}/training`, `/equipment`, `/sponsors/{sid}` | totéž pod `/api/v1/careers/{id}/…` | trénink (1× za herní den), vybavení, sponzor |
| GET/POST | `/app/admin/career` (+ `/import`, `/rule/{id}`, `/ranking/{code}`, `/edition/{id}`, `/player/{id}`) | – | Career Administration (jen admin) |

Zakládání kariéry je jen v aplikaci (`POST /api/v1/careers`); web kariéry zobrazuje a hraje v nich (posun času, rozhodnutí, simulace).

Mutace přijímají `expected_version` (volitelné) a hlavičku `Idempotency-Key` (nebo pole `idempotency_key`). Odpověď vždy obsahuje aktuální `state_version`.

## 5a. Data a simulační hodnoty

- **Skutečná data (zdroj u každého řádku):** držitelé PDC Tour Card 2026 a PDC Order of Merit k 22. 11. 2026, obojí z Wikipedie (`database/career/data/*.json`, stav `unverified`). Konec platnosti karty je odvozený z dvouletého pravidla (`incomplete`).
- **Bez veřejných statistik:** DartsOrakel a DartsDatabase automatické stahování blokují. Průměr a checkout hráčů PDC jsou proto odhadnuté z pozice v Order of Merit (`source = pdc_ranking_estimate`, u hráče uvedeno). Až budou statistiky, importují se sekcí `player_statistics` a nové kariéry je použijí.
- **Katalog turnajů od uživatele** (`schema_version` 1.x) převádí `PdcCatalogAdapter`; turnaje bez ověřeného data dostanou typický termín (`date_simulated`), neznámé prize money zůstává null a hra pak použije simulovanou tabulku (`prize_simulated`).
- **Simulační hodnoty (označené v UI):** prize money turnajů bez dat, startovné, cesty, členský poplatek, počáteční zůstatek, sponzoři, ceny tréninku a vybavení, výchozí formáty kol, minimum karet z Q‑School, fiktivní hráči (amatéři a talenti).
- **Žebříčky:** výchozí PDC OoM se při založení kariéry rozloží na dvě poloviny s expirací za 1 a 2 roky (rozpis po turnajích není k dispozici). Pak už jen herní transakce.

## 6. Bezpečnost

- `user_id` vždy ze session/tokenu; `career_id` vždy ověřeno proti vlastníkovi; cizí kariéra = 404.
- Všechny dotazy parametrizované (`Database::query` s bindy). Validace vstupů v `CareerInput`.
- Web mutace vyžadují CSRF token; API jen Bearer (stejně jako zbytek Dartiqo).
- Kariérní zápisy nikdy nejdou do `dartiqo` (jiné připojení, jiný DB uživatel bez práv).
- Herní výsledky a odměny počítá jen server.

## 7. Provoz

```bash
# jednou, jako admin DB (vytvoří DB + omezeného uživatele; heslo nastav v .env)
/Applications/XAMPP/xamppfiles/bin/mysql -uroot < database/career/setup.sql
# migrace kariérní DB
php scripts/career-migrate.php
# import referenčních dat PDC (opakovatelné, idempotentní)
php scripts/career-import.php path/to/file.json [--dry-run]
# testy (běží proti dartiqo_carreer_test, kterou před během vyprázdní)
php tests/career/run.php
# vertikální průchod přes HTTP (běžící server + lokální testovací účty CAREER_E2E_* v .env)
CAREER_E2E_BASE=http://127.0.0.1:8097 php tests/career/e2e-api.php
```

Pozor při lokálním `php -S`: stránky aplikace drží otevřené SSE streamy (`/app/live/stream`, `/app/profile/stream`), takže jednovláknový vestavěný server zablokuje další požadavky. Spouštěj ho s `PHP_CLI_SERVER_WORKERS=6`. Apache v XAMPPu tím netrpí.

MariaDB dělá u DDL implicitní commit, migrace proto nejsou atomické; selhaná migrace se nezapíše do `career_schema_migrations` a po opravě se spustí znovu (piš je tak, aby to šlo).

```bash
# referenční data hráčů (Wikipedia 2026) – v tomto pořadí
php scripts/career-import.php database/career/data/pdc-2026-tour-cards.json database/career/data/pdc-2026-order-of-merit.json
```

Zálohy: `mysqldump dartiqo_carreer` zvlášť od `dartiqo`; obnova jedné DB neovlivní druhou.

Vývoj aplikace proti lokálnímu serveru s kariérou: debug build přijímá proměnnou `DARTIQO_CAREER_SERVER` (např. `SIMCTL_CHILD_DARTIQO_CAREER_SERVER=http://127.0.0.1:8097 xcrun simctl launch …`); ostatní API jde dál na nastavený server, token je stejný (sdílená DB `dartiqo`).
