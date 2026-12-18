<?php

declare(strict_types=1);

namespace App\Fantasy\Tactical;

use App\Core\Database;

/**
 * Rozmístění hráčů na pozice a nejlepší pětice do rozpočtu. Čistý výpočet nad maticí hráč × pozice, nic nezapisuje.
 * Zdroj matice: EXPECTED (očekávané body), když je nemají všichni hráči FIT (vhodnost), jinak PRICE (pořadí podle ceny).
 */
final class LineupOptimizer
{
    /**
     * @param list<int> $playerIds
     * @return array{source: string, values: array<int, array<string, float>>}
     */
    public static function matrix(Database $db, int $gwId, array $playerIds): array
    {
        if ($playerIds === []) {
            return ['source' => 'PRICE', 'values' => []];
        }
        $in = implode(',', array_map('intval', $playerIds));
        $expected = $fit = $price = [];
        $hasExpected = $hasFit = 0;
        foreach ($db->fetchAll(
            "SELECT gp.player_id, pos.code, gp.price, e.expected_points, f.fit FROM fantasy_gameweek_players gp JOIN fantasy_positions pos JOIN fantasy_gameweeks g ON g.id = gp.gameweek_id
             LEFT JOIN fantasy_player_expected_points e ON e.gameweek_id = gp.gameweek_id AND e.player_id = gp.player_id AND e.position_id = pos.id
             LEFT JOIN fantasy_player_position_fit f ON f.season_id = g.season_id AND f.player_id = gp.player_id AND f.position_id = pos.id
             WHERE gp.gameweek_id = ? AND gp.player_id IN ($in)", [$gwId]
        ) as $r) {
            $p = (int) $r['player_id'];
            $c = (string) $r['code'];
            $expected[$p][$c] = (float) ($r['expected_points'] ?? 0);
            $fit[$p][$c] = (float) ($r['fit'] ?? 0);
            // Bez dat: dražší hráč na pozice s nejvyšším dopadem výsledků
            $price[$p][$c] = (int) $r['price'] / 1_000_000 * ['CAPTAIN' => 2.0, 'WARRIOR' => 1.6, 'SNIPER' => 1.2, 'POWER' => 1.1, 'FINISHER' => 1.0][$c];
            $hasExpected += $r['expected_points'] !== null ? 1 : 0;
            $hasFit += $r['fit'] !== null ? 1 : 0;
        }
        foreach ($playerIds as $p) {
            $price[$p] ??= array_fill_keys(Positions::codes(), 0.0);
            $expected[$p] ??= $price[$p];
            $fit[$p] ??= $price[$p];
        }
        $all = count($playerIds) * 5;

        return match (true) {
            $hasExpected >= $all * 0.5 => ['source' => 'EXPECTED', 'values' => $expected],
            $hasFit >= $all * 0.8 => ['source' => 'FIT', 'values' => $fit],
            default => ['source' => 'PRICE', 'values' => $price],
        };
    }

    /**
     * Nejlepší rozmístění hráčů (nejvýš pěti) – projde všechny permutace, u pěti hráčů 120. Shoda = první v pořadí.
     *
     * @param array{values: array<int, array<string, float>>} $matrix
     * @return array<int, string> player_id => pozice
     */
    public static function assign(array $matrix): array
    {
        $players = array_slice(array_keys($matrix['values']), 0, 5);
        sort($players);
        $best = ['sum' => -INF, 'map' => []];
        $walk = static function (int $i, float $sum, array $map) use (&$walk, &$best, $players, $matrix): void {
            if ($i === count($players)) {
                if ($sum > $best['sum'] + 1e-9) {
                    $best = ['sum' => $sum, 'map' => $map];
                }

                return;
            }
            foreach (Positions::codes() as $code) {
                if (!in_array($code, $map, true)) {
                    $walk($i + 1, $sum + $matrix['values'][$players[$i]][$code], $map + [$players[$i] => $code]);
                }
            }
        };
        $walk(0, 0.0, []);

        return $best['map'];
    }

    /** @param array{values: array<int, array<string, float>>} $matrix @param array<int, string> $positions */
    public static function total(array $matrix, array $positions): float
    {
        $s = 0.0;
        foreach ($positions as $p => $code) {
            $s += $matrix['values'][$p][$code] ?? 0.0;
        }

        return $s;
    }

    /**
     * Nejlepší pětice do rozpočtu: postupné skládání po pozicích, ponechávají se jen stavy, které nikdo levnější
     * nepřekoná. Kandidáti pozice = nejlepší podle bodů i podle bodů za cenu, plus nejlevnější (aby vždy šlo složit tým).
     *
     * @param array{values: array<int, array<string, float>>} $matrix
     * @param array<int, int> $prices
     * @param callable(int, string): float|null $adjust úprava hodnoty (simulace strategií, penalizace přestupů)
     * @return array<string, int>|null pozice => player_id
     */
    public static function best(array $matrix, array $prices, int $budget, ?callable $adjust = null, int $width = 22): ?array
    {
        $ids = array_keys(array_intersect_key($matrix['values'], $prices));
        if (count($ids) < 5) {
            return null;
        }
        $cheap = $ids;
        usort($cheap, static fn (int $a, int $b): int => [$prices[$a], $a] <=> [$prices[$b], $b]);
        $min = $prices[$cheap[0]];
        $states = [['cost' => 0, 'score' => 0.0, 'picks' => []]];
        $codes = Positions::codes();
        foreach ($codes as $i => $code) {
            $value = [];
            foreach ($ids as $p) {
                $value[$p] = $matrix['values'][$p][$code] + ($adjust === null ? 0.0 : $adjust($p, $code));
            }
            $byValue = $byRatio = $ids;
            usort($byValue, static fn (int $a, int $b): int => [$value[$b], $a] <=> [$value[$a], $b]);
            usort($byRatio, static fn (int $a, int $b): int => [$value[$b] / $prices[$b], $a] <=> [$value[$a] / $prices[$a], $b]);
            $candidates = array_values(array_unique([...array_slice($byValue, 0, $width), ...array_slice($byRatio, 0, $width), ...array_slice($cheap, 0, 5)]));
            $reserve = $min * (4 - $i);
            $next = [];
            foreach ($states as $st) {
                foreach ($candidates as $p) {
                    $cost = $st['cost'] + $prices[$p];
                    if ($cost + $reserve <= $budget && !in_array($p, $st['picks'], true)) {
                        $next[] = ['cost' => $cost, 'score' => $st['score'] + $value[$p], 'picks' => $st['picks'] + [$code => $p]];
                    }
                }
            }
            usort($next, static fn (array $a, array $b): int => [$a['cost'], -$a['score']] <=> [$b['cost'], -$b['score']]);
            // Tři nejlepší úrovně skóre na cenu: různé sady hráčů, aby je zákaz duplicit později neodřízl všechny
            $states = [];
            $top = [-INF, -INF, -INF];
            foreach ($next as $st) {
                if ($st['score'] > $top[2]) {
                    $top[2] = $st['score'];
                    rsort($top);
                    $states[] = $st;
                }
            }
            if ($states === []) {
                return null;
            }
            if (count($states) > 400) {
                usort($states, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
                $states = [...array_slice($states, 0, 360), ...array_slice($next, 0, 40)];
            }
        }
        usort($states, static fn (array $a, array $b): int => [$b['score'], $a['cost']] <=> [$a['score'], $b['cost']]);

        return $states[0]['picks'];
    }
}
