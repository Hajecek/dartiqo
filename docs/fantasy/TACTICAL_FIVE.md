# TACTICAL FIVE – podklady, stav a výsledky

> Five players. Five roles. Endless strategies.

Úprava existujícího modulu DARTIQO FANTASY (DB `dartiqo_fantasy`). Nic se nezakládá podruhé: stejná databáze, služby,
API `/api/v1/fantasy`, kluby, ekonomika i automatika. Stav po implementaci a výsledky simulace jsou na konci dokumentu.

## 1. Analýza existujícího řešení

| Oblast | Stav před změnou | Použití v Tactical Five |
|---|---|---|
| Sestava (`TeamService`, `fantasy_squads`, `fantasy_squad_players`) | 5 hráčů, slot = kategorie, kapitán + vicekapitán + role | Slot = pozice. Vlastnictví, nákupní cena, idempotence, zámky a kontrola uzávěrky zůstávají |
| Rotace (`RotationEngine`) | 3 nasazení v okně 10 kol, vždy zapnutá | Vypnutá přepínačem `rotation.enabled`, kód i historie zůstávají |
| Bodování (`ScoringEngine`) | události → normalizace → role → kategorie → kapitán ×2 → karta → násobič turnaje | Stejné události, pokrytí a normalizace; místo rolí, kategorií a násobiče kapitána matice pozic |
| Herní kola (`GameweekEngine`) | stavový automat, snímek pravidel a cen při otevření | Snímek navíc obsahuje celou matici pozic a její verzi |
| Ceny (`PriceEngine` v2) | forma, fantasy, poptávka, žebříček, aktivita vůči kategorii | v3: výkon na pozicích vůči ostatním na téže pozici, bez kategorií |
| Data (`Data/*`) | web search + validátor, chybějící údaj = NULL | Beze změny |
| Karty, mise, trofeje, ligy, H2H, divize | hotové | Zůstávají; karty závislé na kategoriích a rotaci jen v režimu CLASSIC |
| Simulátor | spouští skutečné služby v `*_sim` | Rozšířený o výběr podle pozic |

**Zjištění z dat (provozní DB, 12/2026):** sezóna 2027 je `DRAFT`, bez kol, klubů a sestav – přechod neovlivní žádnou živou
soutěž. Z 12 odehraných zápasů jsou 2 ověřené; z 24 řádků statistik mají všechny průměr, ale **žádný nemá 180 ani checkouty**.
Historická simulace ze skutečných dat tedy zatím nejde spustit a skills budou „LIMITED DATA“, dokud data nepřibydou.

**Nalezená chyba:** API předávalo `expected_version`, služba četla `version`, takže ochrana proti změně z jiného zařízení nefungovala. Opraveno.

## 2. Seznam změněných mechanik

1. Povinné kategorie → pět pozic CAPTAIN, POWER, FINISHER, SNIPER, WARRIOR, každá právě jednou.
2. Kategorie zůstávají jako informativní údaj a filtr; nenásobí body a neomezují nákup.
3. Role, vicekapitán a násobič kapitána se v Tactical Five nepoužívají (požadavek s nimi server odmítne).
4. Výměna pozic je do uzávěrky volná: bez přestupu a beze změny nákupní ceny.
5. Rotace je vypnutá (`rotation.enabled = false`), lze zapnout nastavením pro novou sezónu.
6. Body pozic podle verzované matice; kolo drží vlastní snímek.
7. Karty Power Surge, Big Fish, Perfect Aim, Warrior Mode, Wildcard; Giant Killer, Free Pass a Maximum Storm jen v CLASSIC.
8. Cenový engine v3, nově skills, OVR, Position Fit, Expected Points, Value Score a optimizer.

**Režim.** `game_mode` (`TACTICAL_FIVE` / `CLASSIC`) je v pravidlech sezóny, kolo ho zapíše do `lineup_template`. Odehraná kola
CLASSIC se dál počítají svým kódem – historie se nepřepočítává.

**Chybějící statistiky.** Platí dosavadní zásada: údaj, který chybí u kteréhokoli zápasu kola, se nepočítá nikomu. Pozice, jejíž
klíčová statistika takto vypadne (Power → 180, Finisher → checkouty, Sniper → průměr), se v tom kole počítá podle předem
zveřejněného řádku `FALLBACK` (vyšší body za výhru a legy). Nikdo tak neprohraje kvůli nedostupnému zdroji.

**Základ a specializace.** Matice obsahuje i řádek `BASE` (shodný s profilem ADVANCED v1). Cena, forma a trh pracují se základními
body, takže dvojnásobné hodnoty Captaina hráče nezdražují. Specializace = body pozice − základní body.

## 3. Návrh databázových migrací

`0017_tactical_five.sql`
- nové: `fantasy_positions`, `fantasy_position_scoring_versions`, `fantasy_position_scoring_rules`, `fantasy_player_skills`,
  `fantasy_player_skill_history`, `fantasy_player_position_fit`, `fantasy_player_position_fit_history`,
  `fantasy_player_match_position_points`, `fantasy_player_gameweek_position_points`, `fantasy_position_change_history`,
  `fantasy_player_expected_points`, `fantasy_player_value_scores`;
- `fantasy_squad_players.position_id` (unikátní v sestavě), `fantasy_squads.positions_status`;
- `fantasy_gameweek_lineup_players`: `position_id`, `position_snapshot`, `position_scoring_version_id`, `skill_snapshot`,
  `position_fit_snapshot` (cenu už drží `price_at_lock`); trigger zakazuje změnu uzamčené pozice;
- `fantasy_chips.game_mode`, `fantasy_transfers.kind` + `WILDCARD`;
- sezóny ve stavu `DRAFT` bez kol a klubů přejdou na Tactical Five, ostatní si drží svá pravidla.

Migrace jen přidává; žádný sloupec ani řádek historie se nemaže.

**Přenos klubů.** Při otevření prvního kola Tactical Five dostanou sestavy z kategorií návrh pozic od optimizeru (`PROPOSED`).
Hráči, nákupní ceny i hotovost zůstávají. Manažer návrh potvrdí nebo změní; nepotvrzený návrh platí, aby klub nepřišel o kolo.

## 4. Seznam ovlivněných souborů

Backend – nové `app/Fantasy/Tactical/*`, `resources/views/fantasy/admin/{positions,intelligence,balance}.php`,
`tests/fantasy/tactical.php`; upravené `Team/TeamService.php`, `Team/RotationEngine.php`, `Scoring/{ScoringEngine,PriceEngine}.php`,
`Gameweek/{GameweekEngine,GameweekCatalog}.php`, `Data/GameweekReadiness.php`, `Season/SeasonService.php`, `FantasySettings.php`,
`Fantasy.php`, `Club/ClubService.php`, `Progression/*`, `Community/ShareCards.php`, `Admin/GameAdmin.php`, `Simulation/*`,
`FantasyController.php`, `FantasyAdminController.php`, `routes/web.php`.

iOS – `Dartiqo/Features/Fantasy/*` (sestava, trh, detail hráče, kolo, žebříčky, demo data) a `Dartiqo/Data/Online/Fantasy*.swift`.

## 5. Technický plán

| Fáze | Obsah | Hotovo, když |
|---|---|---|
| Core | migrace, pozice, validace, výměny, režim sezóny | jde sestavit tým z libovolných pěti hráčů, CLASSIC testy prochází |
| Scoring | matice, body 5 pozic na zápas, snímek v kole | referenční zápas = 80 / 55 / 48 / 52 / 54 |
| Player Intelligence | skills, OVR, fit, očekávané body, value | deterministické, bez dat „LIMITED DATA“ |
| Economy | cenový engine v3, trh, Smart Transfer | ceny bez jednostranného driftu |
| iOS | Team Builder, trh, detail hráče, kolo | build a kontrola v simulátoru |
| Advanced | optimizer, analýza, karty, žebříčky pozic, admin | pokryto testy |
| Testing | simulace strategií, vyvážení, zabezpečení | report v `BALANCING.md` |

Body, ceny, skills i doporučení počítá jen PHP backend deterministicky. GPT pouze sbírá data.

## 6. Analýza rizik migrace

| Riziko | Dopad | Opatření |
|---|---|---|
| Přepočet historie novými pravidly | změna odehraných výsledků | režim v kole, větvení podle `lineup_template`, matice ve snímku kola |
| Sečtení starých a nových bonusů | nadhodnocené body | oddělená větev bodování; role a vicekapitán se v Tactical Five neukládají ani nečtou |
| Živá sezóna uprostřed přechodu | nefér podmínky | migrace mění jen prázdné DRAFT sezóny |
| Dva hráči na jedné pozici při souběhu | poškozená sestava | unikátní klíč + zámek klubu + verze sestavy |
| Chybějící 180 a checkouty | znevýhodněný Power a Finisher | řádek FALLBACK zveřejněný už při otevření kola |
| Starší klient posílá kapitána a role | matoucí stav | server vrátí srozumitelnou chybu, nic nezapíše |
| Rozbitá rovnováha ekonomiky bez kategorií | levné dominantní sestavy | simulace před spuštěním, upozornění na cenovou rovnováhu |

Návrat zpět: `game_mode = CLASSIC` pro novou sezónu; tabulky Tactical Five zůstanou nevyužité.

## 7. Návrh automatizovaných testů

- referenční zápas a všechna pásma průměru (nesčítají se), normalizace, oprava výsledku, opakovaný výpočet;
- pět unikátních hráčů a pozic, libovolný hráč na libovolné pozici, rozpočet, výměna pozic zdarma, cyklická výměna;
- zákaz změny po uzávěrce, zákaz rolí a vicekapitána, kolize verzí, cizí hráč, přímá změna uzamčené pozice v DB;
- změna matice po otevření kola neovlivní kolo; CLASSIC kola počítají postaru;
- výpadek statistik → FALLBACK jen pro dotčenou pozici;
- skills: minimální vzorek, chybějící data, žádná budoucí data, determinismus; fit a očekávané body; všech 120 permutací optimizeru;
- karty: každý účinek jednou, nejvýš jedna za kolo, Money Boost bez trvalého kapitálu, Wildcard bez penalizace;
- převod sestav z kategorií se zachováním hráčů, cen a hotovosti; neaktivní manažer hraje s poslední sestavou;
- simulace sezóny: účetnictví sedí, stejný seed = stejný výsledek.

## 8. Stav po implementaci (18. 12. 2026)

| Fáze | Stav | Ověřeno |
|---|---|---|
| Databáze a pozice | hotovo, migrace `0017` a `0018` | `tests/fantasy/tactical.php`, migrace při každém testu |
| Bodovací matice a její verze | hotovo, v1 = hodnoty ze zadání | referenční zápas 80 / 55 / 48 / 52 / 54 |
| Ekonomika a ceny podle pozic | hotovo | testy + simulace |
| Skills, vhodnost, očekávané body, optimizer, analýza, Smart Transfer | hotovo | testy, administrace Doporučení |
| Karty Tactical Five | hotovo, **vypnuté** do simulace na ověřené historii | testy účinků |
| API | hotovo | test + dotaz na každou novou adresu přes HTTP |
| Administrace (Pozice, Body pozic, Dovednosti, Doporučení, Vyvážení) | hotovo | vykreslení všech stránek nad testovací DB |
| iOS | hotovo | `FantasyTacticalUITests` (4 průchody), `FantasyTacticalDecodeTests` (odpovědi skutečného serveru) |

Testy backendu spustíš `php tests/fantasy/run.php`, iOS schématem Dartiqo. UI testy běží na ukázkových datech bez účtu
(`-fantasyDemo` + `DARTIQO_FANTASY_DEMO=club`, jen DEBUG). Klasický režim v aplikaci ukáže `DARTIQO_FANTASY_MODE=classic`.

### Ochrana na serveru

Podvržené požadavky přes HTTP skončí chybou 422 a nic nezapíšou: obsazená pozice (`POSITION_TAKEN`), neznámá pozice
(`INVALID_POSITION`), stejný hráč dvakrát (`DUPLICATE_PLAYER`), staré role a samostatný kapitán (`NOT_IN_TACTICAL_FIVE`).
Cenu ani body poslané klientem server nečte.

### Co čeká

1. **Ověřená historie.** Provozní DB má 12 dohraných zápasů, 2 ověřené, žádný se 180 ani checkoutem. Vyvážení je proto
   změřené jen na syntetickém modelu (`BALANCING.md`, bod 7).
2. **Karty** zapnout v administraci až po simulaci na ověřené historii.
3. **Matice v2** (návrh v `BALANCING.md`) se zakládá v administraci jako koncept; sama se nezapne.
4. Automatický sběr z webů PDC, PDPA a DartConnect zůstává vypnutý, dokud nebudou ověřené podmínky užití.
