# DARTIQO FANTASY – fáze 8: historická simulace, balancování, zátěž a bezpečnost

Stav k 17. 12. 2026. Všechna čísla níže pochází ze **syntetického modelu výsledků** (smyšlená data). Ověřují mechaniku a ekonomiku pravidel, ne sportovní realitu. Výchozí násobiče a odměny jsou dál jen počáteční návrh a před veřejnou sezónou je musí potvrdit simulace na ověřených historických datech (kap. 1).

## Nástroje

| Příkaz | Co dělá |
|---|---|
| `php scripts/fantasy-setup-db.php` | Založí i DB `<fantasy DB>_sim` (práva má jen uživatel Fantasy). |
| `php scripts/fantasy-simulate.php --dataset=historical` | Simulace nad **ověřenými** výsledky z provozní DB, kterou jen čte. Bere jen kompletně ověřené turnaje a nic nedomýšlí. Bez dat skončí kódem 2. |
| `php scripts/fantasy-simulate.php --dataset=synthetic --seeds=1,2,3 [--variant='{…}']` | Syntetický model se 128 hráči a 30 koly (každé 6. kolo je Major). Na stejných semínkách porovná základ s variantou pravidel. |
| `php scripts/fantasy-loadtest.php --clubs=2000 --workers=8` | Zátěžový test v `_sim` přes skutečné služby a souběžná vlna požadavků z více procesů. Na konci ověří invarianty. |
| `php tests/fantasy/run.php bezpečnost` | Bezpečnostní testy (bod 29 zadání), včetně souběhu ze samostatných procesů. |

**Jak simulace běží:**
- Pracuje v oddělené DB `*_sim`, kterou před každým během vyprázdní. Jiný název DB odmítne.
- Manažeři jednají jen přes `TeamService` (náhled, potvrzení, karty), takže server ověřuje rozpočet, rotaci, uzávěrku i idempotenci stejně jako u aplikace.
- Kola procházejí skutečným `GameweekEngine`: publish → open → lock → výsledky → settle.
- Reporty se ukládají do `storage/fantasy/simulations/` (mimo git).

**Strategie manažerů (§30):**
- favorité, vyvážená, forma, poměr cena/výkon, náhodná;
- agresivní a konzervativní obchodování;
- vstup v polovině sezóny, vynechávání kol.

Karty MONEY_BOOST a FREE_PASS se nesimulují, protože vyžadují ruční volbu dočasných hráčů.

## 1. Ověřená historie – BLOKUJE

`--dataset=historical` nad provozní DB:
- 146 turnajů, 0 dokončených, 0 s ověřeným termínem;
- 2 ověřené zápasy.

**Balancování na skutečných datech zatím nejde spustit.** Podmínka je aspoň 10 kompletně ověřených turnajů a statistiky u 80 % zápasů. Data se musí nejdřív stáhnout a ověřit (fáze 2, dva nezávislé zdroje). Do té doby report označuje každý syntetický běh jako smyšlený.

## 2. Výsledky syntetického modelu (3 semínka × 30 kol × 72 manažerů)

| Oblast | Výsledek | Stav |
|---|---|---|
| Dominantní strategie | forma 380 b./kolo, agresivní 379 b./kolo (rozdíl 0,3 %); favorité 296, náhodná 271 | ✅ žádná strategie nedominuje |
| Kapitál | medián £133M, 90. perc. £145M (poměr 1,09), Gini 0,05 | ✅ rozdíly malé, ale celkový růst +33 % (viz inflace) |
| Inflace cen (index v1) | +29,5 % za sezónu, 1 309 zdražení / 361 zlevnění; průměry ELITE, CHALLENGER i UNDERDOG přerostly pásmo kategorie | ⚠️ → **opraveno v2** (kap. 3a) |
| Rozpočet | nejdražší tým £96M < kapitál £100M | ⚠️ rozpočet nerozhoduje |
| Násobiče kategorií | průměr slotu: Superstar 80,8 b., Underdog 15,2 b. (×1,75) | ✅ outsideři nejsou zvýhodnění |
| Dostupnost sestav | 0 % neplatných sestav aktivních manažerů, 0 odmítnutých rozhodnutí | ✅ |
| Neotevřitelná kola | Major jen pro TOP 32 nemá hráče Contender/Underdog, kolo nejde otevřít | ⚠️ |
| Rotace | 1,46 povinné výměny na klub a kolo, 77 % z nich kvůli rotaci | ⚠️ |
| Nováček (vstup v kole 16) | kapitál £115M vs. medián £116M (férové); body/kolo 357 vs. 315 | ⚠️ boduje víc |
| Karty | Triple Captain +140 b. (42 % bodů kola), Maximum Storm +109 b. (33 %), All In +80 b. (24 %) | ⚠️ |
| Major | 7 % kol přineslo 18 % bodů (poměr 2,4) | ⚠️ |

## 3. Návrhy změn pravidel (k rozhodnutí, NEJSOU zapnuté)

Pravidla sezóny se fixují při jejím založení, takže nic z níže uvedeného se tiše nemění. Každá změna se zapne až novou verzí pravidel nebo v nové sezóně.

1. ~~Cenový index – středové vyvážení~~ → **hotovo, PriceEngine v2** (kap. 3a).
2. **Počáteční kapitál £100M → ~£88M** (alternativa: rozšířit pásma Superstar/Elite). **Dopad:** manažer musí volit mezi favority a levnějšími hráči.
3. **Major jen pro TOP 32/64** spojit do kola s Players Championship / European Tour, nebo zavést šablonu sestavy bez nižších kategorií. **Dopad:** Majory jdou hrát a Major násobič se uplatní.
4. **Rotace 3 → 4 nasazení v okně 10 kol.** **Dopad:** méně vynucených výměn. Zároveň to zmenší výhodu nováčka, kterého rotace zatím neomezuje.
5. **Major násobič 1,5 → 1,25.** **Dopad:** sezónu nerozhoduje pár kol.
6. **Triple Captain:** 2 → 1 kus za sezónu, nebo ×3 → ×2,5. **Dopad:** karty rozhodují méně, víc rozhoduje sestava.

Srovnání varianty (návrhy 2, 4 a 5) se základem je v kap. 4.

## 3a. Cenový index v2 (zapnuto)

V1 měla v průměru tyto hodnoty faktorů:
- aktivita +18,3, protože každý hráč, který hrál, dostal +20;
- fantasy +16,5, protože se porovnávala s mediánem a měla asymetrický limit −50…+100;
- forma: pevná tabulka očekávání podle kategorie, která se nemusí shodovat se skutečností. Challenger a Elite pak zdražovaly celé, v průměru o +29 a +21;
- poptávka −8,7, protože pevný střed vlastnictví byl 20 %.

V2 (`PriceEngine::VERSION = 'v2'`) každý faktor vycentruje na průměr kategorie:

| Faktor | v2 |
|---|---|
| Forma | Očekávání = průměr výher a průměru kategorie z ověřených zápasů (aspoň 5 hráčů s daty, jinak výchozí tabulka). |
| Fantasy výkon | (body za £1M − průměr kategorie v kole) / směrodatná odchylka · 50, symetricky ±100 |
| Poptávka | vlastnictví vůči průměrnému vlastnictví kategorie |
| Aktivita | účast = 0, dvě odhlášení po sobě = −50 |

Váhy, tabulka změn i mez £3–40M zůstaly podle zadání. Ceny se přepočítávají jednou za kolo bez ohledu na verzi algoritmu, takže přechod na v2 kolo nepřepočítá podruhé.

**Výsledek (3 semínka × 30 kol):**

| | v1 | v2 |
|---|---:|---:|
| Inflace cen za sezónu | +29,5 % | **+9,8 %** |
| Průměr indexu (forma / fantasy / poptávka / aktivita) | −0,7 / +16,5 / −8,7 / +18,3 | 0,0 / ~0 / −1,2 / 0,0 |
| Superstar / Elite / Challenger / Contender (průměrná cena start → konec) | 29,9→31,3 / 21,5→25,5 / 14,9→19,5 / 8,9→11,3 | 29,9→29,6 / 21,5→21,8 / 14,9→15,0 / 8,9→8,9 |
| Underdog | 4,4 → 6,9 | 4,4 → 6,2 |
| Kapitál na konci (medián / 90. perc.) | £133M / £145M | £130M / £140M |

Zbývající růst je jen u Underdogů. Nejde o chybu indexu, ale o spodní mez ceny £3M: 454 zlevnění se na minimu zastavilo, zdražit jde dál. Pokud by to vadilo, lze zúžit pásmo Underdog nebo zpomalit růst u minima. Kapitál dál roste (medián +30 %) z odměn (~£10M) a z prodeje hráčů, kteří zdražili výkonem, tedy z rozhodnutí manažera.

## 4. Varianta: kapitál £88M + Major ×1,25 + rotace 4/10 (index v1, 3 semínka)

| Ukazatel | Základ | Varianta |
|---|---:|---:|
| Body/kolo – favorité | 296 | 163 |
| Body/kolo – forma | 380 | 283 |
| Body/kolo – cena/výkon | 350 | 340 |
| Body/kolo – agresivní | 379 | 322 |
| Průměr slotu Superstar | 80,8 | 56,9 |
| Povinné výměny na klub a kolo | 1,46 | 1,48 |

**Přínos varianty:**
- Varování BUDGET_NOT_BINDING a MAJOR_WEIGHT zmizela.
- Rozpočet rozhoduje: strategie „jen favorité“ ztrácí, „cena/výkon“ téměř nic.

**Co varianta nevyřešila:**
- Rotace 4/10 skoro nesnížila počet povinných výměn. Většinu dělají hráči, kteří kolo nehrají (NOT_PARTICIPATING), a rotace v okně 10 kol.
- Návrh 4 proto sám nestačí. Zvážit i kratší okno (např. 3 nasazení v 6 kolech).

## 5. Zátěžový test (2 000 klubů, 3 kola, 8 souběžných procesů)

| Operace | Čas |
|---|---|
| Rozhodnutí manažera (view + preview + confirm + karta) | průměr 26 ms, max 243 ms |
| Otevření kola (snapshot cen a pravidel) | 18 ms |
| Uzávěrka kola (stav LOCKED hned, pak snapshot sestav po klubech) | 8,8 s (~4,4 ms na klub) |
| Uzavření kola (body, odměny, ceny, žebříčky) | 19 s (~10 ms na klub) |
| Přestavba žebříčků (12 000 řádků) | 1,3 s |
| Stránka žebříčku / sestava po sezóně | 1,7 ms / 1,2 ms |
| Souběžná vlna: 8 procesů, 2 000 klubů, každý čtení + 2× stejné potvrzení | 32 s, 185 požadavků/s, potvrzení p95 176 ms, čtení p95 18 ms, **0 chyb** |

**Invarianty:** všechny nulové:
- účetní kniha sedí;
- žádný záporný zůstatek ani hotovost;
- žádná duplicitní odměna, body ani počáteční kapitál.

**Závěr:** čtení i zápisy jsou rychlé. Uzávěrka a uzavření kola rostou lineárně s počtem klubů:
- 50 000 klubů ≈ 4 min uzávěrky a 8 min uzavření v CRONu;
- uživatele to neblokuje, protože stav LOCKED platí hned při uzávěrce;
- pro velké počty zvážit dávkové zpracování (chunky po 500 klubech).

## 6. Bezpečnost (bod 29 zadání)

Testy jsou v `tests/fantasy/security.php` (+ `game.php`, `admin.php`). Souběh se testuje z **oddělených PHP procesů** (`tests/fantasy/worker.php`), které startují ve stejný okamžik.

| Ochrana | Jak je zajištěná | Test |
|---|---|---|
| Duplicitní body / odměny / ceny | Body se přepisují (unikátní klíč hráč+kolo), odměny mají idempotentní klíč v knize, ceny jen jednou za kolo, settle jen ze stavu VERIFYING | opakované score/grant/update/settle |
| Opakovaný počáteční kapitál | Jeden klub na uživatele, `joinSeason` pod `FOR UPDATE`, klíč `starting_capital:season:N` | 4 souběžné vstupy → 1 zápis |
| Cena, hotovost a klub od klienta | Vstup je jen `transfers/captain/vice_captain/roles`; cena ze snapshotu kola; klub z tokenu | podvržená pole ignorována |
| Záporný rozpočet | `Ledger::append` odmítne záporný zůstatek; náhled i potvrzení počítají s hotovostí ze serveru | přečerpání odmítnuto |
| Souběžné přestupy | Zámek klubu (`FOR UPDATE`), idempotentní klíč, verze sestavy | 5 procesů na 5 slotů; 4× stejný klíč = 1 přestup; 3× prodej téhož hráče = 1 úspěch |
| Souběžné uzavření kola | **Nové:** pojmenovaný zámek sezóny (`GET_LOCK`) kolem score a settle; stav se čte až po získání zámku | 4 procesy → 1 uzavření, odměny a ceny jednou |
| Karty | Jedna karta na kolo pod zámkem klubu | 3 různé karty souběžně → 1 aktivní |
| Neplatná sestava | Bez bodů v pořadí a bez odměny | neúplná sestava |
| Úprava po uzávěrce, reset rotace prodejem, zneužití povinných přestupů, cizí klub, neoprávněná administrace | viz `game.php` a `admin.php` (fáze 3–7) | ✓ |

**Nalezená a opravená chyba:** souběžné `settle` (např. CRON + ruční zásah v administraci) padalo na duplicitní body hráčů (`fantasy_pgp_uq`) a deadlock. Body se mažou a vkládají znovu a žebříčky se přestavují. Výpočet sezóny teď běží pod pojmenovaným zámkem MariaDB, který se uvolní i při pádu procesu.

## 7. Tactical Five (syntetický model, 128 hráčů, 24 kol, 52 manažerů)

**Data jsou smyšlená.** Ukazují mechaniku pravidel, ne skutečnou sílu hráčů. Sloupce: v1 = matice ze zadání (3 semínka),
návrh v2 (3 semínka), v1 bez statistik 180 a checkoutů, tedy náhradní profil (2 semínka).

| Kontrola | Mez | v1 | Návrh v2 | Bez statistik |
|---|---|---:|---:|---:|
| Podíl Captaina na bodech týmu | do 38 % | 32,1 % | 32,6 % | 31,1 % |
| Specializace: nejsilnější / nejslabší pozice | do 2,0 | **2,80** | 1,20 | **2,47** |
| Nejčastější hráč v sestavách | do 70 % | **82,2 %** | **82,3 %** | **78,7 %** |
| Náskok nejlepší strategie na druhou | do 25 % | 3,2 % | 3,4 % | 2,3 % |

Další kontroly v1 jsou v mezích: pět nejdražších hráčů stojí 1,34× rozpočet, dvě sestavy mají průměrně 2,28 společného
hráče, hráči do £10M tvoří 10,7 % sestav, ceny za sezónu +3,6 %, nováček z poloviny sezóny 101,6 %, neplatné sestavy 0 %.
Promyšlené strategie dávají 617–685 b. na kolo, náhodný výběr 321, tým bez přestupů 487.

### Nález 1: v1 zvýhodňuje Power a Warrior

Body navíc za pozici u vhodných hráčů: Power 32,1 · Warrior 34,7 · Finisher 12,5 · Sniper 13,9. Kdo obsadí Finishera
nebo Snipera dobře, získá méně než polovinu toho co u druhé dvojice.

**Návrh v2** (zbytek matice beze změny):

| Pozice | Událost | v1 | v2 |
|---|---|---:|---:|
| Power | 180 | 5 | 4 |
| Finisher | checkout 100–169 | 7 | 10 |
| Finisher | checkout 170 | 16 | 20 |
| Sniper | průměr 95+ | 4 | 6 |
| Sniper | průměr 100+ | 10 | 12 |
| Warrior | výhra v zápase | 18 | 16 |
| Warrior | vyhraný leg | 2 | 1,5 |

Výsledek: Power 22,0 · Warrior 21,9 · Finisher 20,0 · Sniper 18,7. Aktivní zůstává v1 ze zadání; v2 potvrdit na
ověřené historii a pak založit v administraci (Body pozic → Nová verze). Platí až pro kola otevřená po aktivaci.

### Nález 2: jeden hráč je v 82 % sestav

Strategie v simulaci jsou deterministické a čtou stejná čísla, takže si vybírají stejné hráče. Skuteční manažeři se
rozcházejí víc. Matice to neřeší (v2 dává totéž). Sledovat po startu na stránce Vyvážení; kdyby to trvalo, zvednout
citlivost ceny na poptávku.

### Síla karet (body navíc, průměr / 90. percentil)

| Karta | v1 | Návrh v2 |
|---|---:|---:|
| All In | 144 / 216 | 142 / 213 |
| Triple Captain | 90 / 192 | 90 / 196 |
| Power Surge | 66 / 138 | 50 / 105 |
| Warrior Mode | 38 / 76 | 30 / 63 |
| Big Fish | 19 / 47 | 31 / 70 |
| Perfect Aim | 11 / 26 | 14 / 30 |

All In je proti ostatním příliš silná a Big Fish s Power Surge nemají bez statistik 180 a checkoutů žádný účinek.
Nové karty (Power Surge, Warrior Mode, Big Fish, Perfect Aim, Wildcard) proto zůstávají vypnuté.
All In, Triple Captain a Money Boost jsou z původní hry a zapnuté zůstávají; All In doporučuji před ostrou sezónou omezit nebo vypnout.

```
php scripts/fantasy-simulate-tactical.php --seeds=1,2,3 --managers=4
php scripts/fantasy-simulate-tactical.php --seeds=1,2,3 --managers=4 --variant='{"position_scoring":{"POWER":{"MAXIMUM_180":4},"FINISHER":{"CHECKOUT_100_169":10,"CHECKOUT_170":20},"SNIPER":{"AVERAGE_95":6,"AVERAGE_100":12},"WARRIOR":{"MATCH_WIN":16,"LEG_WON":1.5}}}'
php scripts/fantasy-simulate-tactical.php --seeds=1,2 --managers=4 --missing
```
