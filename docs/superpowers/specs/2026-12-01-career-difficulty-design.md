# Obtížnost kariéry podle úrovně hráče

## Proč
Soupeři v kariéře hrají se skutečnými průměry PDC (85–100). Na takové soupeře běžný hráč nestačí. Výběr obtížnosti se při založení kariéry ukládá, ale nic nemění.

## Cíl
- Síla soupeřů se při založení kariéry přepočítá podle průměru uživatele a zvolené obtížnosti.
- Pořadí hráčů zůstane stejné jako ve skutečnosti.
- Skutečná data PDC se nemění a zůstávají zvlášť.

**Mimo rozsah:** kariéry založené dřív. Ty se přepočítají až po samostatném schválení.

## Přístupy
1. **Podle úrovně hráče (zvoleno).** Měřítko je spočítané z průměru uživatele. Funguje pro začátečníka i pro silného hráče.
2. Pevné stupně se stejným poměrem pro každého. Zamítnuto, protože hráči s průměrem 45 to pořád nesedí.
3. Přepočet až při simulaci místo uložení. Zamítnuto, protože by se musel opakovat na mnoha místech (MatchSimulator, VisitSimulator, DartAI, forecast, výpisy).

## Návrh
**Měřítko** `k` se počítá jednou při založení kariéry a uloží se do `careers.strength_scale`. Jde o nový sloupec, ALTER ADD, nic se nemaže.

- Cíl: `T = U + d`.
  - `U` je průměr uživatelova profilu.
  - `d` podle obtížnosti: easy −6, normal 0, hard +6.
- Kotva: typický držitel Tour Card má průměr 88.
- Měřítko: `k = (T − 20) / (88 − 20)`, omezené na rozmezí 0,35–1.
- Obtížnost Legenda nechává `k = 1`, tedy skutečné průměry.

**Přepočet každého soupeře.** Platí pro hráče PDC i generované amatéry, a to při založení kariéry i u hráčů vygenerovaných v dalších sezónách.
- `avg' = 20 + (avg − 20)·k`
- `first9' = avg'·(first9/avg)`
- `co' = 5 + (co − 5)·k`
- 180 na leg se dopočítá z `avg'` stejným vztahem jako dnes, nanejvýš na původní hodnotu.
- Odvozené atributy 0–100 se počítají z přepočtených hodnot.

**Skutečné hodnoty** zůstanou v `source_snapshot.real` (avg, first9, checkout, 180). V profilu hráče se ukážou jako „Skutečnost PDC“ vedle kariérního průměru.

Příklad pro `U = 55`, obtížnost normal (`k ≈ 0,51`):
- 100 → 61
- 90 → 56
- 80 → 51
- 68 → 45

**Uživatel** se nepřepočítává.

**Aplikace:**
- Picker obtížnosti dostane popisky (Snadná / Normální / Těžká / Legenda – skutečné průměry PDC).
- Profil hráče ukáže skutečné hodnoty, pokud se liší.

## Na stavitele
- Přesné místo zápisu měřítka v SaveGame/seed.
- Formát popisků v aplikaci.
- Testy: měřítko, zachované pořadí a obtížnost Legenda beze změny.
