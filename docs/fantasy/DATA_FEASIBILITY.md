# DARTIQO FANTASY – test datové proveditelnosti (Data Engine)

Datum: 17. 12. 2026 · model `gpt-5.4-mini` + OpenAI web search · skript `php scripts/fantasy-feasibility.php`

Test šel stejnou cestou jako produkční CRON: `DataOrchestrator` → plán z matice priorit → web search omezený na
primární zdroje → sekundární fallback → `DataValidator` → zápis s pozorováním a citacemi → ověření.

## Výsledky

| Krok | Turnaj / údaj | Primární zdroje (PDC, DartConnect) | Sekundární (Darts Database, Darts Orakel) | Cena |
|---|---|---|---|---|
| Players Championship | PC 33, QF–F | 0 zápasů (9 hledání) | 7/7 zápasů, legy + průměr | 0.23 USD |
| European Tour | Dutch Darts Championship, QF–F | 0 zápasů (11 hledání) | nespuštěno – denní limit web search | 0.15 USD |
| Major | Grand Slam of Darts | nespuštěno – denní limit | | |
| Set play | World Grand Prix | nespuštěno – denní limit | | |
| Startovní listina | World Darts Championship | nespuštěno – denní limit | | |
| Žebříček | PDC Order of Merit | nespuštěno – denní limit | | |
| Kalendář | 2027 | nespuštěno – denní limit | | |

Celkem dnes 0.88 USD / 62 web search volání (s ranním PoC). Ochrana rozpočtu zafungovala správně:
po dosažení limitu 60 hledání denně skončily další kroky `BudgetExceeded` bez jediného placeného volání.

**Zbývající kroky** (Major, set play, listina, žebříček, kalendář) se doběhnou po resetu denního limitu:

```
php scripts/fantasy-feasibility.php major sets entries rankings calendar et --json=feasibility.json
```

## Zjištění

1. **Oficiální weby nejsou přes web search k dispozici.** Hledání omezené na `www.pdc.tv` a `dartconnect.com`
   nevrátilo žádný výsledek PC 33 ani Dutch Darts Championship (potvrzuje R10 z fáze 0). Každý takový pokus stál
   ~0.1 USD a 10 hledání, tedy polovinu ceny kroku. **Opraveno:** zdroj, který nevrací použitelná data, se
   započítá jako neúspěch (dříve stačila citace) a orchestrátor ho po dobu `source_cooldown_hours` (12 h)
   vynechá z primární vrstvy. Sekundární fallback běží rovnou.
2. **Players Championship = profil BASIC.** Sekundární zdroje dávají legy a průměr; 180, checkouty, first 9
   ani checkout % ne. `missing_fields` to u každého hráče eviduje jako `NULL`, nikdy 0 (pokrytí v administraci).
3. **Neúplné skóre.** U čtvrtfinále Van Duijvenbode – Zonneveld vrátil model legy jen jednoho hráče (`null : 4`).
   Validátor to dříve pustil jako „vítěz bez skóre“. **Opraveno:** skóre jen jedné strany se odmítne
   (`PARTIAL_SCORE`), záznam z testu zůstává PROVISIONAL a bez revize nepostoupí k VERIFIED.
4. **VERIFIED zatím nevzniklo.** Všech 7 zápasů PC 33 cituje jen `www.dartsdatabase.co.uk` (jedna feed skupina)
   z jednoho sběru. K ověření potřebují druhý sběr a druhou nezávislou feed skupinu (např. Darts Orakel) – to
   udělá CRON úloha `verify_pending_results` (sekundární potvrzení).
5. **Cena.** Rozumný odhad po opravě (bez zbytečných primárních hledání): ~0.12–0.15 USD za sběr kola
   s 8 zápasy, ~0.5 USD za celý floor turnaj po kolech, ×2 kvůli nezávislému potvrzení ≈ 1 USD na turnaj.
   Denní limit 60 hledání odpovídá ~5–6 sběrům; pro sezónu s 2–3 turnaji týdně je potřeba zvednout
   `daily_web_search_limit` (např. na 150) i měsíční rozpočet, nebo zúžit 15minutový polling.

## Doporučení

- Spustit zbývající kroky zítra (limit se resetuje) a doplnit tabulku.
- Pro licencovaná data (PDC/PDPA, DartConnect) jednat o přístupu – bez nich nebude ADVANCED profil
  u floor turnajů ani oficiální VERIFIED.
- Posoudit licence sekundárních zdrojů (Darts Database, Darts Orakel) člověkem před veřejným spuštěním.
