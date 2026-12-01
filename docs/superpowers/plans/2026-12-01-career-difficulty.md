# Career Difficulty Scaling Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** When a career is created, opponents' strength is scaled by the user's average and the chosen difficulty. Real PDC values are kept separately.

**Architecture:**
- At creation, one scale `k` is computed and stored in `career_saves.strength_scale`.
- `PlayerProfileFactory::scale()` rewrites the derived attributes of every non-user player (PDC seed and generated players) before they are inserted. The real values go to `source_snapshot.real`.
- Simulation code is not touched, because it already reads `career_player_attributes`.

**Tech Stack:** PHP 8 (backend, worktree `career-mode-phase1`), SwiftUI (iOS worktree `dartiqo-career-mode-8effc8`).

**Spec:** `docs/superpowers/specs/2026-12-01-career-difficulty-design.md`

## Global Constraints

- Offset `d` by difficulty: easy −6, normal 0, hard +6.
- For legend, `k = 1`.
- `k = (U + d − 20) / (88 − 20)`, clamped to [0.35, 1].
- Formulas:
  - `avg' = 20 + (avg − 20)·k`
  - `first9' = avg'·(first9/avg)`
  - `co' = 5 + (co − 5)·k`
  - `per180' = min(per180, per180For(avg'))`
- The user player is never scaled.
- Only careers created from now on are affected. No data migration of existing careers. The schema change is additive only.
- Tests: `/Applications/XAMPP/bin/php tests/career/run.php`. All must pass; there are 49 today.

## Review Focus

- **Very weak user (U = 30, easy).** `k` hits the floor of 0.35. Checkout and 180 never go negative.
- **Very strong user (U = 100, hard).** `k` is capped at 1, so nobody ends up stronger than in reality.
- **Talents generated in later seasons (SeasonCloser).** They use the career's stored `k`, not 1.
- **Order is preserved.** A stronger real player stays stronger after scaling.
- **Existing careers with `strength_scale` NULL.** They behave as `k = 1` and do not crash.

---

### Task 1: Scale function and migration

**Files:**
- Create: `database/career/migrations/0010_strength_scale.sql`
  - Contents: `ALTER TABLE career_saves ADD COLUMN strength_scale DECIMAL(5,3) NULL AFTER difficulty;`
- Modify: `app/Career/Engine/PlayerProfileFactory.php`
- Test: `tests/career/CareerWorldTest.php`

**Interfaces:**
- Produces:
  - `PlayerProfileFactory::strengthScale(float $userAverage, string $difficulty): float`
  - `PlayerProfileFactory::scale(array $attrs, float $k): array`
    - Returns `$attrs` unchanged when `$k >= 1`.
    - Otherwise returns scaled `three_dart_average`, `first9_average`, `checkout_pct`, `per_leg_180`, `scoring` and `finishing`.
    - Adds `source_snapshot['real'] = [avg, first9, checkout_pct, per_leg_180]` and `source_snapshot['strength_scale'] = k`.
    - consistency, pressure, mental and deciding_leg are kept, so the relative mental profile stays.

- [ ] **Step 1: Write the failing test** `test('obtížnost: měřítko síly podle úrovně hráče', …)` asserting:
  - `strengthScale(55, 'normal')` ≈ 0.515 (±0.001)
  - `strengthScale(55, 'legend') == 1.0`
  - `strengthScale(30, 'easy') == 0.35`
  - `strengthScale(100, 'hard') == 1.0`
  - `scale(derive(100,…), 0.515)['three_dart_average']` ≈ 61.2
  - `scale` of 90 is less than `scale` of 100
  - `source_snapshot['real']['three_dart_average'] == 100`
  - checkout ≥ 5 and per_leg_180 ≥ 0 at `k = 0.35`
- [ ] **Step 2: Run the test and confirm it fails.** Run `/Applications/XAMPP/bin/php tests/career/run.php`. Expected: FAIL, undefined method.
- [ ] **Step 3: Implement both methods.** Make `per180For` usable inside `scale`; it is already private in the same class.
- [ ] **Step 4: Run the tests and confirm they pass.**
- [ ] **Step 5: Commit** with message "Career: strength scale from user level and difficulty".

### Task 2: Apply the scale at creation and for later talents

**Files:**
- Modify: `app/Career/CareerEngine.php`
  - In `create()`, after `forUser`: `$k = $this->profiles->strengthScale($attrs['three_dart_average'], $input['difficulty'])`.
  - Store it with `career_saves.strength_scale = $k`, via an update after the insert, or by computing `forUser` before the insert.
  - Pass `$k` to the seeder and the generator.
- Modify: `app/Career/Engine/WorldSeeder.php`
  - New signature: `seedPlayers(int $careerId, int $season, int $seed, float $scale = 1.0)`.
  - Every `derive(...)` result goes through `$this->profiles->scale($attrs, $scale)`.
- Modify: `app/Career/Engine/WorldGenerator.php`
  - New signature: `generate(..., string $tag, float $scale = 1.0)`.
  - Same wrapping.
- Modify: `app/Career/Engine/SeasonCloser.php:39`
  - Pass `(float) ($career['strength_scale'] ?? 1)`.
- Test: `tests/career/CareerWorldTest.php`

**Interfaces:** consumes `strengthScale` and `scale` from Task 1.

- [ ] **Step 1: Write the failing test** `test('obtížnost: nová kariéra má soupeře přepočtené, legenda skutečné', …)`:
  - Create a career with `ability_mode` custom (avg 55) and difficulty normal.
  - Assert `strength_scale` ≈ 0.515.
  - Assert the career's max PDC opponent `three_dart_average` < 70.
  - Assert the user's average == 55.
  - Assert a talent generated by SeasonCloser (or `generate(..., $k)`) has `source_snapshot.real`.
  - Create a second career with difficulty legend: max opponent average > 90 and `strength_scale == 1`.
- [ ] **Step 2: Run it and confirm it fails.**
- [ ] **Step 3: Implement the wiring.**
- [ ] **Step 4: Run all tests.** Fix any existing test that relied on the real averages under the default normal difficulty: create that career with `difficulty: legend` instead of weakening its assertion.
- [ ] **Step 5: Commit** with message "Career: opponents scaled to the user's level at creation".

### Task 3: Show real values and difficulty labels in the app

**Files:**
- Modify: `app/Career/Engine/CareerQueries.php:204`
  - Add `'real' => $source['real'] ?? null` to `attributes`.
  - `$source` is the decoded `source_snapshot` already in scope; verify it.
- Modify: `Dartiqo/Data/Online/CareerModels.swift:255`
  - Add `struct RealStats: Decodable { var threeDartAverage: Double; var first9Average: Double; var checkoutPct: Double }`.
  - Add `var real: RealStats?` to the attributes model, following the model's existing key strategy.
- Modify: `Dartiqo/Features/Career/CareerPlayerView.swift:~129`
  - When `a.real` exists, show a row "Skutečnost PDC" with "průměr X · checkout Y %".
  - Add the note "Průměry v kariéře jsou přepočtené podle obtížnosti."
- Modify: `Dartiqo/Features/Career/CareerHomeView.swift:186`
  - Rename "Lehká" to "Snadná".
  - Below the picker, add a caption that depends on `draft.difficulty`:

    | Difficulty | Caption |
    |---|---|
    | easy | "Soupeři hrají o něco slabší průměr než ty." |
    | normal | "Běžný hráč Tour Card hraje zhruba tvůj průměr." |
    | hard | "Soupeři jsou o kus silnější než ty." |
    | legend | "Skutečné průměry PDC." |

- [ ] **Step 1: Write the backend test.** Extend the test from Task 2: the player detail of a PDC opponent has `attributes.real.three_dart_average` > `attributes.three_dart_average`.
- [ ] **Step 2: Implement the backend and run the tests.**
- [ ] **Step 3: Implement the Swift side.** Build with `xcodebuild … build`. Expected: BUILD SUCCEEDED.
- [ ] **Step 4: Verify in the simulator.**
  - Create a career with custom avg 55, normal.
  - The rankings list shows averages around 45–61.
  - The opponent profile shows "Skutečnost PDC".
- [ ] **Step 5: Commit both repos** with message "Career: difficulty labels and real PDC values on profiles".
