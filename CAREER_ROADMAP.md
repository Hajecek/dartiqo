# Dartiqo Career – roadmapa

Architektura a rozhodnutí: [CAREER_ARCHITECTURE.md](CAREER_ARCHITECTURE.md).
Další fáze začíná, až předchozí spolehlivě funguje (testy + ověřený vertikální průchod).

## Rizika a závislosti zjištěné při analýze

| Riziko / mezera | Dopad | Opatření |
|---|---|---|
| V projektu nejsou **žádná PDC JSON data** | bez nich nejsou skuteční hráči ani oficiální kalendář 2026 | importér a formát jsou hotové (`docs` níže); dokud data nedorazí, kariéra používá vygenerovaný kalendář označený jako simulovaný. **Potřeba: dodat JSON soubory.** |
| Herní X01 engine a boti jsou v iOS (Swift), na serveru je jen `OnlineX01` | server musí výsledky kariérních zápasů ověřovat, ne jim slepě věřit | fáze 2: `MatchEngine` nad serverovou X01 validací (`OnlineX01`), klient posílá náhozy, server počítá stav |
| Backend nemá testovací framework ani Composer | žádné automatické testy | fáze 1 přidává bezzávislostní runner `tests/career/run.php` proti `dartiqo_carreer_test` |
| Migrace v hlavní DB jsou ruční SQL soubory | riziko omylu při spuštění | kariéra má vlastní migrátor s pojistkou na název DB |
| Neexistuje admin rozhraní | Career Administration nemá na co navázat | minimální `/app/admin/career` s kontrolou `users.role = 'admin'` |
| Tailwind se kompiluje ručně (`npm run build`) | nové třídy se bez buildu neprojeví | build je součástí změn |
| Reálné PDC prize money a pravidla se mění po sezónách | napevno zadaná pravidla by zastarala | pravidla a prize money jsou data verzovaná sezónou (import), ne kód |

## Fáze 1 – Foundation ✅ (tato větev)

- [x] Analýza projektu, `CAREER_ARCHITECTURE.md`, `CAREER_ROADMAP.md`
- [x] DB `dartiqo_carreer` + omezený DB uživatel (`database/career/setup.sql`)
- [x] Druhé DB připojení (`config/career.php`, `career_db()`), `.env` loader
- [x] Migrátor + migrace `0001_foundation.sql` (referenční + herní tabulky fáze 1)
- [x] Propojení s uživateli Dartiqo (bez nových účtů), `CareerAccess`
- [x] Data Importer (validace, duplicity, verzování dávek, log chyb, opakovaný import, dry‑run)
- [x] Vytvoření kariéry (průvodce), více kariér na uživatele, snapshot statistik
- [x] Virtuální čas (`CalendarEngine`), posun den / další událost / další turnaj / do data, zastavení na rozhodnutí
- [x] Základní autosave (transakce, zámek, verze stavu, idempotence, checkpointy)
- [x] Career Hub + Career Dashboard (web), JSON API pro web i iOS
- [x] Career Administration (import, úplnost dat, diagnostika uložených her)
- [x] Testy + vertikální průchod

**Vědomě mimo fázi 1:** hraní a simulace zápasů, pavouk, prize money, žebříčky. Událost „turnaj začíná“ u přihlášeného turnaje proto zatím nabízí jen odstoupení; volby *Odehrát* a *Simulovat* přijdou ve fázi 2.

## Fáze 2 – Playable Career ✅

- Databáze hráčů v kariéře (procházení, profil soupeře), generované doplnění pole hráčů, je‑li referenčních málo
- `TournamentEngine`, `DrawEngine` (nasazení, volné postupy, formáty kol), `career_tournament_draws/rounds`
- `MatchEngine`: `career_matches`, `career_match_legs`, `career_match_visits`; autosave po každém náhozu, legu, setu; obnova rozehraného zápasu
- AI soupeři: profil atributů → simulace návštěv (deterministicky ze seedu), napojení na existující X01 pravidla
- `SimulationEngine`: simulace ostatních zápasů turnaje, `career_simulation_jobs` pro dlouhé, obnovitelné simulace
- Prize money jako transakce (`career_ranking_transactions`, unikátní klíč turnaj + hráč + kolo → právě jednou)
- `RankingEngine`: Order of Merit podle pravidel z dat (okna započítání a expirace podle herního data)
- iOS modul Career nad `/api/v1/careers/*`

## Fáze 3 – Professional World ✅

- Q‑School, Challenge / Development Tour, regionální kvalifikace (`QualificationEngine`)
- Tour Card: získání, platnost, udržení, ztráta (`TourCardEngine`), pravidla verzovaná sezónou
- Více sezón (`SeasonEngine`: uzavření sezóny, nový kalendář, věk hráčů), historie výsledků

## Fáze 4 – Career Immersion ✅

- Finance (příjmy, výdaje, startovné, cestování), sponzoři, smlouvy
- Trénink, forma, únava, vývoj hráčů, nové talenty, konce kariér
- Rivality, zprávy, trofeje, rekordy

## Stav po fázích 2–4

Hotovo a pokryto testy (`tests/career/CareerWorldTest.php`): simulace světa (všechny turnaje sezóny), pavouk s nasazením a volnými postupy, prize money právě jednou, žebříčky podle pravidel a herního data, zápas v aplikaci šipka po šipce s AI a obnovou, Q‑School a Tour Card, konec sezóny (karty, vývoj, konce kariér, talenti, shrnutí), finance a sponzoři, trénink a vybavení, zprávy a trofeje, rivalové, H2H. Web: dashboard v původním designu + podstránky; aplikace: založení kariéry, dashboard, zápas.

Známá omezení:
- Katalog turnajů 2026 (`database/career/data/pdc-2026-catalog.json`, 146 turnajů) je naimportovaný: 115 s ověřeným datem, 31 bez data (hra jim přidělí odhadnutý termín, označený `*`). Turnaje bez zveřejněného prize money (World Series, World Cup, World Youth, Q-School, affiliate) mají simulované částky.
- Grand Slam má skupinovou fázi (8 skupin po 4, postupují dva nejlepší). Katalog uvádí výplaty `group_second` a `group_third`; protože druhý ve skupině postupuje, hra vyplácí vyšší částku 3. místu a nižší 4. místu (`TournamentStages::GROUP_PLACE_KEYS`).
- Premier League se hraje jako liga večerů (pravidla `premier_league_nights` = 16 a `premier_league_night_points` = 5/3/2), top 4 hrají play-off; vyplácí se 5.–8. místo a bonus za každý vyhraný večer. Rozpis soupeřů ve čtvrtfinále večerů je kruhový, ne oficiální rozpis PDC.
- World Youth Championship se hraje podle pravidel Development Tour (věkový limit).
- Statistiky hráčů PDC chybí (zdroje blokují stahování) → odhad z žebříčku.
- World Cup (páry) a World Series se hrají jako vyřazovací turnaje na pozvánku (zjednodušení).
- Žebříčky: PDC OoM (24 měsíců), ProTour OoM (12 měsíců, Players Championship + European Tour), European Tour OoM a Players Championship OoM (sezóna), Challenge/Development (sezóna). Výchozí stav sezóny 2026 je skutečný (Wikipedia `Module:DartsRankings`: OoM k 3. 1. 2026, ProTour k 31. 10. 2025 – novější stav na Wikipedii před sezónou není); bez rozpisu po turnajích peníze ze snímku odpadávají po měsíčních dílech.
- Kvalifikace na majory a turnaje European Tour podle tabulky PDC (Wikipedia, PDC World Rankings, revize ze 4. 1. 2026) v `pdc_qualification_rules`. Místa „kvalifikanti / vítězové TV turnajů / nominace“ a předkolo World Masters hra simuluje z žebříčků; Women's Series ve hře není.
- 125 skutečných hráčů z výchozích žebříčků, kteří neměli Tour Card 2026, je ve světě bez země a data narození (zdroj je neuvádí).
- Tie-break / sudden death ve finálovém setu MS se nesimuluje.
- Women's Series se ruší (ve světě nejsou hráčky rozlišené).

## Fáze 5 – Production Readiness

- Rozšíření testů (souběh, obnova, integrita), bezpečnostní audit, výkon (indexy, stránkování, dávkové simulace)
- Oddělené zálohy kariérní DB, produkční DB uživatel, kontrola kompatibility s Dartiqo

## Formát dat pro importér (`dartiqo.pdc/1`)

Jeden soubor může obsahovat libovolnou podmnožinu sekcí. Přirozené klíče (`slug`, `code`) zajišťují, že opakovaný import řádek aktualizuje, nevytvoří duplicitu. Stejný soubor (stejný SHA‑256) se podruhé neimportuje.

```json
{
  "schema": "dartiqo.pdc/1",
  "season": 2026,
  "source": {"code": "pdc-official", "name": "PDC", "url": "https://www.pdc.tv", "retrieved_at": "2026-01-10"},
  "verification": {"status": "verified", "verified_at": "2026-01-10"},
  "countries": [{"code": "ENG", "name": "England"}],
  "venues": [{"slug": "alexandra-palace", "name": "Alexandra Palace", "city": "London", "country": "ENG"}],
  "tournaments": [{"slug": "world-championship", "name": "PDC World Darts Championship", "category": "major", "order_of_merit": ["pdc"], "is_ranking": true}],
  "editions": [{"tournament": "world-championship", "season": 2026, "edition": 1, "name": "…", "start_date": "2025-12-11", "end_date": "2026-01-03", "venue": "alexandra-palace", "field_size": 128, "entry_fee": null, "format": {"play": "sets", "in": "straight", "out": "double"},
                "rounds": [{"order": 1, "code": "R128", "name": "First Round", "sets": 3, "legs_per_set": 5, "prize": 15000}]}],
  "players": [{"slug": "…", "first_name": "…", "last_name": "…", "nickname": null, "country": "ENG", "birth_date": "1990-01-01", "hand": "right"}],
  "player_statistics": [{"player": "…", "season": 2025, "average": 95.1, "first9_average": 102.3, "checkout_pct": 41.2, "per_leg_180": 0.32, "legs_played": 800}],
  "tour_card_holders": [{"player": "…", "season_from": 2025, "season_to": 2026, "route": "q-school"}]
}
```

Každá sekce může přepsat `verification` na úrovni řádku. Neznámé položky se zalogují jako varování; chybné řádky jako chyby (dávka skončí `failed` a nic se nezapíše).
