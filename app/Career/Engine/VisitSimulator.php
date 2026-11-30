<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\DeterministicRandom;

/**
 * Model zápasu návštěva po návštěvě (dosimulování zápasu uživatele a předpověď výsledku).
 *
 * Bodování (zbývá víc než 170): součet tří šipek je náhodná veličina
 *   S = 180 s pravděpodobností q180 = per_leg_180 / 6,
 *   jinak S ~ N(μ, σ) zaokrouhleno a ořezáno na skóre, které jde hodit (0–177),
 *   μ = (1,06 × P − 180 × q180) / (1 − q180), kde P = průměr hráče + forma dne + forma legu + tlak, σ = 17 + (100 − konzistence) × 0,24.
 * Zakončení (zbývá 170 a méně): šipka po šipce. Hráč míří na nachystání oblíbeného doublu
 *   (T s pravděpodobností p_T = (průměr − 30) / 125, S 0,9), pak na double s pravděpodobností
 *   checkout % (bull 0,55 × checkout %). Netrefená šipka padne do singlu nebo mimo, přehoz vrací skóre.
 * Forma dne ~ N(0; 1,8) bodu průměru na zápas, forma legu ~ N(0; 2,5). Rozhodující leg a pozdní kola
 * posouvají μ i checkout podle psychiky (pressure, deciding_leg).
 */
final class VisitSimulator
{
    public const MODEL = 'visit-v1';

    /** Bodovací návštěvy jsou o kus vyšší než celkový průměr (ten zahrnuje i zakončení). */
    private const K = 1.06;
    private const IMPOSSIBLE = [163, 166, 169, 172, 173, 175, 176, 178, 179];
    private const BOGEY = [159, 162, 163, 165, 166, 168, 169];
    private const DOUBLES = [40, 32, 36, 24, 20, 16, 38, 34, 30, 28, 26, 22, 18, 12, 8, 10, 14, 6, 4, 2];

    /**
     * @param array<string, mixed> $a atributy hráče 1
     * @param array<string, mixed> $b atributy hráče 2
     * @param array{legs_to_win:int, sets_to_win:int, stage?:float, from?:array<string,mixed>} $format
     * @return array<string, mixed> stejné klíče jako MatchSimulator + timeline a stats
     */
    public function simulate(array $a, array $b, array $format, DeterministicRandom $rng): array
    {
        $legsToWin = max(1, (int) $format['legs_to_win']);
        $setsToWin = max(1, (int) $format['sets_to_win']);
        $stage = (float) ($format['stage'] ?? 0.0);
        $from = $format['from'] ?? [];
        $pl = [MatchSimulator::profile($a), MatchSimulator::profile($b)];
        $dayForm = [$rng->gaussian(0, 1.8), $rng->gaussian(0, 1.8)];

        $legs = [(int) ($from['p1_legs'] ?? 0), (int) ($from['p2_legs'] ?? 0)];
        $sets = [(int) ($from['p1_sets'] ?? 0), (int) ($from['p2_sets'] ?? 0)];
        $legNo = (int) ($from['leg'] ?? 1);
        $opening = isset($from['opening']) ? (int) $from['opening'] : ($rng->float() < 0.5 ? 0 : 1);
        $stats = [self::emptyStats(), self::emptyStats()];
        foreach ([0, 1] as $p) {
            foreach (($from['played'][$p] ?? []) as $k => $v) {
                $stats[$p][$k] = $v;
            }
        }
        $timeline = $from['timeline'] ?? [];
        $resume = isset($from['remaining']) ? $from : null;

        while ($sets[0] < $setsToWin && $sets[1] < $setsToWin) {
            $starter = ($opening + $legNo - 1) % 2;
            $deciding = $legs[0] === $legsToWin - 1 && $legs[1] === $legsToWin - 1
                && ($setsToWin === 1 || ($sets[0] === $setsToWin - 1 && $sets[1] === $setsToWin - 1));
            $leg = $this->leg($pl, $starter, $rng, $stage, $deciding, $dayForm, $stats, $resume);
            $resume = null;
            $w = $leg['winner'];
            $legs[$w]++;
            $stats[$w]['legs']++;
            $timeline[] = [
                'set' => array_sum($sets) + 1, 'leg' => $legNo, 'starter' => $starter, 'winner' => $w,
                'darts' => $leg['darts'][$w], 'checkout' => $leg['checkout'], 'left' => $leg['left'],
                'avg' => $leg['avg'], 'simulated' => true,
            ];
            $legNo++;
            if ($legs[$w] >= $legsToWin) {
                $sets[$w]++;
                if ($setsToWin > 1 && $sets[$w] < $setsToWin) {
                    $legs = [0, 0];
                }
            }
            if ($setsToWin === 1 && $legs[$w] >= $legsToWin) {
                break;
            }
        }
        $winner = $setsToWin > 1 ? ($sets[0] > $sets[1] ? 0 : 1) : ($legs[0] > $legs[1] ? 0 : 1);
        $out = [
            'winner' => $winner,
            'p1_legs' => $setsToWin > 1 ? $stats[0]['legs'] : $legs[0],
            'p2_legs' => $setsToWin > 1 ? $stats[1]['legs'] : $legs[1],
            'p1_sets' => $setsToWin > 1 ? $sets[0] : 0,
            'p2_sets' => $setsToWin > 1 ? $sets[1] : 0,
            'legs' => array_map(static fn (array $l): array => [$l['winner'], $l['darts'], $l['checkout']], $timeline),
            'timeline' => $timeline,
            'stats' => [self::publicStats($stats[0]), self::publicStats($stats[1])],
        ];
        foreach ([0, 1] as $p) {
            $k = $p === 0 ? 'p1' : 'p2';
            $out[$k . '_average'] = $out['stats'][$p]['average'];
            $out[$k . '_180s'] = $stats[$p]['s180'];
            $out[$k . '_high_checkout'] = $stats[$p]['high'];
            $out[$k . '_checkout_pct'] = $out['stats'][$p]['checkout_pct'];
        }

        return $out;
    }

    /**
     * Předpověď: n simulací od aktuálního stavu.
     *
     * @return array{p1_win: float, outcomes: list<array{p1:int,p2:int,probability:float}>, p1_average: float, p2_average: float, runs: int}
     */
    public function forecast(array $a, array $b, array $format, int $seed, string $key, int $runs = 400): array
    {
        $wins = 0;
        $scores = [];
        $avg = [0.0, 0.0];
        $sets = (int) $format['sets_to_win'] > 1;
        for ($i = 0; $i < $runs; $i++) {
            $r = $this->simulate($a, $b, $format, DeterministicRandom::for($seed, 'forecast', $key, (string) $i));
            $wins += $r['winner'] === 0 ? 1 : 0;
            $k = $sets ? $r['p1_sets'] . ':' . $r['p2_sets'] : $r['p1_legs'] . ':' . $r['p2_legs'];
            $scores[$k] = ($scores[$k] ?? 0) + 1;
            $avg[0] += (float) $r['p1_average'];
            $avg[1] += (float) $r['p2_average'];
        }
        arsort($scores);
        $outcomes = [];
        foreach ($scores as $k => $n) {
            [$x, $y] = array_map('intval', explode(':', (string) $k));
            $outcomes[] = ['p1' => $x, 'p2' => $y, 'probability' => round($n / $runs, 3)];
        }

        return [
            'p1_win' => round($wins / $runs, 3),
            'outcomes' => $outcomes,
            'p1_average' => round($avg[0] / $runs, 1),
            'p2_average' => round($avg[1] / $runs, 1),
            'runs' => $runs,
        ];
    }

    /**
     * Rozehraný zápas (stav OnlineX01) jako výchozí bod simulace: skóre, kdo hází, odehrané statistiky a legy.
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    public static function fromState(array $state, int $p1Slot, int $activeSlot): array
    {
        $toP = [$p1Slot => 0, 1 - $p1Slot => 1];
        $rules = $state['rules'] ?? [];
        $legsToWin = max(1, (int) ($rules['legsToWin'] ?? 1));
        $played = [self::emptyStats(), self::emptyStats()];
        $timeline = [];
        $legStats = [];
        $setLegs = [0, 0];
        $setNo = 1;
        $visitNo = [];
        foreach ($state['visits'] ?? [] as $v) {
            $p = $toP[(int) $v['player']];
            $leg = (int) $v['leg'];
            $n = count($v['darts']);
            $score = (int) $v['score'];
            self::countVisit($played[$p], $score, $n, ($visitNo[$leg][$p] = ($visitNo[$leg][$p] ?? 0) + 1) <= 3);
            $legStats[$leg]['darts'][$p] = ($legStats[$leg]['darts'][$p] ?? 0) + $n;
            $legStats[$leg]['points'][$p] = ($legStats[$leg]['points'][$p] ?? 0) + $score;
            $legStats[$leg]['left'][$p] = (int) $v['remaining'];
            $legStats[$leg]['starter'] ??= $p;
            if ($v['checkout']) {
                $played[$p]['co_hit']++;
                $played[$p]['legs']++;
                $played[$p]['high'] = max($played[$p]['high'] ?? 0, $score);
                $played[$p]['best'] = min($played[$p]['best'] ?? 999, $legStats[$leg]['darts'][$p]);
                $ls = $legStats[$leg];
                $timeline[] = [
                    'set' => $setNo, 'leg' => $leg, 'starter' => $ls['starter'], 'winner' => $p,
                    'darts' => $ls['darts'][$p], 'checkout' => $score, 'left' => $ls['left'][1 - $p] ?? 501,
                    'avg' => [self::avgOf($ls, 0), self::avgOf($ls, 1)], 'simulated' => false,
                ];
                $legStats[$leg]['closed'] = true;
                $setLegs[$p]++;
                if ($setLegs[$p] >= $legsToWin) {
                    $setLegs = [0, 0];
                    $setNo++;
                }
            }
        }
        $players = $state['players'];
        $visit = $state['visit'] ?? [];
        $current = $legStats[(int) ($state['leg'] ?? 1)] ?? null;
        $openLeg = $current !== null && !isset($current['closed']);

        return [
            'p1_legs' => (int) $players[$p1Slot]['legs'], 'p2_legs' => (int) $players[1 - $p1Slot]['legs'],
            'p1_sets' => (int) ($players[$p1Slot]['sets'] ?? 0), 'p2_sets' => (int) ($players[1 - $p1Slot]['sets'] ?? 0),
            'leg' => (int) ($state['leg'] ?? 1),
            'opening' => $toP[0],
            'remaining' => [(int) $players[$p1Slot]['remaining'], (int) $players[1 - $p1Slot]['remaining']],
            'to_throw' => $toP[$activeSlot],
            'leg_darts' => $openLeg ? [(int) ($current['darts'][0] ?? 0), (int) ($current['darts'][1] ?? 0)] : [0, 0],
            'leg_points' => $openLeg ? [(int) ($current['points'][0] ?? 0), (int) ($current['points'][1] ?? 0)] : [0, 0],
            'leg_visits' => [(int) ($visitNo[(int) ($state['leg'] ?? 1)][0] ?? 0), (int) ($visitNo[(int) ($state['leg'] ?? 1)][1] ?? 0)],
            'visit_darts' => count($visit),
            'visit_points' => array_sum(array_column($visit, 'score')),
            'visit_start' => (int) ($state['visitStart'] ?? 0),
            'played' => $played,
            'timeline' => $timeline,
        ];
    }

    // ───────────── leg a návštěva ─────────────

    /**
     * @param array<int, array<string, int|float|null>> $stats
     * @param array<string, mixed>|null $resume rozehraný leg
     * @return array<string, mixed>
     */
    private function leg(array $pl, int $starter, DeterministicRandom $rng, float $stage, bool $deciding, array $dayForm, array &$stats, ?array $resume): array
    {
        $ctx = [];
        foreach ([0, 1] as $p) {
            $pressure = ($deciding ? ($pl[$p]['deciding'] - 50) * 0.06 : 0) + $stage * ($pl[$p]['pressure'] - 50) * 0.04;
            $avg = max(25.0, $pl[$p]['avg'] + $dayForm[$p] + $rng->gaussian(0, 2.5) + $pressure);
            $q180 = max(0.002, min(0.14, $pl[$p]['per180'] / 6 * (1 + ($avg - $pl[$p]['avg']) / 60)));
            $ctx[$p] = [
                'avg' => $avg,
                // Střední hodnota bez 180, aby celkový průměr návštěvy zůstal K × průměr hráče
                'mu' => ($avg * self::K - 180 * $q180) / (1 - $q180),
                'sigma' => 17 + (100 - $pl[$p]['consistency']) * 0.24,
                'q180' => $q180,
                'h' => max(0.08, min(0.7, $pl[$p]['checkout'] / 100 + $pressure / 200)),
                'pT' => max(0.12, min(0.6, ($avg - 30) / 125)),
            ];
        }
        $rem = [501, 501];
        $darts = [0, 0];
        $points = [0, 0];
        $visits = [0, 0];
        $turn = $starter;
        if ($resume !== null) {
            $rem = $resume['remaining'];
            $turn = $resume['to_throw'] ?? $starter;
            $darts = $resume['leg_darts'] ?? [0, 0];
            $points = $resume['leg_points'] ?? [0, 0];
            $visits = $resume['leg_visits'] ?? [0, 0];
            if (($resume['visit_darts'] ?? 0) > 0) {
                $p = $turn;
                $v = $this->visit($ctx[$p], $rem[$p], 3 - (int) $resume['visit_darts'], $rng, (int) $resume['visit_start']);
                $score = (int) $resume['visit_points'] + $v['score'];
                if ($v['bust']) {
                    $score = 0;
                    $rem[$p] = (int) $resume['visit_start'];
                } else {
                    $rem[$p] -= $v['score'];
                }
                // Rozehraná návštěva: šipky hozené v aplikaci + zbytek dosimulovaný
                $thrown = (int) $resume['visit_darts'] + $v['darts'];
                $visits[$p]++;
                self::countVisit($stats[$p], $score, $thrown, $visits[$p] <= 3);
                $stats[$p]['co_att'] += $v['att'];
                $darts[$p] += $thrown;
                $points[$p] += $score;
                if ($v['checkout']) {
                    return $this->closeLeg($p, $v, $stats, $darts, $points, $rem);
                }
                $turn = 1 - $p;
            }
        }
        while (true) {
            $p = $turn;
            $v = $this->visit($ctx[$p], $rem[$p], 3, $rng, $rem[$p]);
            $visits[$p]++;
            $score = $v['bust'] ? 0 : $v['score'];
            if (!$v['bust']) {
                $rem[$p] -= $v['score'];
            }
            $darts[$p] += $v['darts'];
            $points[$p] += $score;
            self::countVisit($stats[$p], $score, $v['darts'], $visits[$p] <= 3);
            $stats[$p]['co_att'] += $v['att'];
            if ($v['checkout']) {
                return $this->closeLeg($p, $v, $stats, $darts, $points, $rem);
            }
            $turn = 1 - $p;
        }
    }

    private function closeLeg(int $p, array $v, array &$stats, array $darts, array $points, array $rem): array
    {
        $stats[$p]['co_hit']++;
        $stats[$p]['high'] = max($stats[$p]['high'] ?? 0, $v['score_total'] ?? $v['score']);
        $stats[$p]['best'] = min($stats[$p]['best'] ?? 999, $darts[$p]);

        return [
            'winner' => $p,
            'darts' => $darts,
            'checkout' => $v['score_total'] ?? $v['score'],
            'left' => $rem[1 - $p],
            'avg' => [
                $darts[0] > 0 ? round($points[0] / $darts[0] * 3, 1) : null,
                $darts[1] > 0 ? round($points[1] / $darts[1] * 3, 1) : null,
            ],
        ];
    }

    /**
     * Jedna návštěva (nebo její zbytek).
     *
     * @return array{score:int, darts:int, bust:bool, checkout:bool, att:int, score_total?:int}
     */
    private function visit(array $c, int $remaining, int $dartsLeft, DeterministicRandom $rng, int $visitStart): array
    {
        if ($remaining > 170 && $dartsLeft === 3) {
            $s = $rng->float() < $c['q180'] ? 180 : self::possible((int) round($rng->gaussian($c['mu'], $c['sigma'])));
            if ($remaining - $s < 2) {
                $s = $remaining - 40;
            }

            return ['score' => $s, 'darts' => 3, 'bust' => false, 'checkout' => false, 'att' => 0];
        }
        $r = $remaining;
        $thrown = 0;
        $att = 0;
        // Body už hozené v rozehrané návštěvě (pro hodnotu checkoutu)
        $carried = $visitStart - $remaining;
        while ($thrown < $dartsLeft) {
            $thrown++;
            $left = $dartsLeft - $thrown;
            if ($r > 170) {
                $score = $this->throwAt('T', 20, $c, $rng);
            } elseif (($r <= 40 && $r % 2 === 0) || $r === 50) {
                $att++;
                $d = $r === 50 ? 25 : $r / 2;
                $hit = $rng->float() < ($r === 50 ? $c['h'] * 0.55 : $c['h']);
                if ($hit) {
                    return ['score' => $remaining, 'darts' => $thrown, 'bust' => false, 'checkout' => true, 'att' => $att, 'score_total' => $carried + $remaining];
                }
                $score = $rng->float() < 0.55 ? $d : 0;
            } else {
                [$kind, $n] = self::aim($r, $left);
                $score = $this->throwAt($kind, $n, $c, $rng);
            }
            $next = $r - $score;
            if ($next < 0 || $next === 1 || $next === 0) {
                // Přehoz (nula jde zavřít jen doublem a ten se řeší výše)
                return ['score' => 0, 'darts' => $thrown, 'bust' => true, 'checkout' => false, 'att' => $att];
            }
            $r = $next;
        }

        return ['score' => $remaining - $r, 'darts' => $thrown, 'bust' => false, 'checkout' => false, 'att' => $att];
    }

    /** Kam mířit, aby zůstal oblíbený double. @return array{0:string,1:int} */
    private static function aim(int $r, int $dartsLeftAfter): array
    {
        if ($r <= 40) {
            // Liché číslo: single na sudý zbytek
            foreach ([32, 16, 8, 40, 36, 24, 20, 12, 4, 2] as $leave) {
                if ($r - $leave >= 1 && $r - $leave <= 20) {
                    return ['S', $r - $leave];
                }
            }

            return ['S', 1];
        }
        foreach (self::DOUBLES as $leave) {
            $x = $r - $leave;
            if ($x >= 3 && $x <= 60 && $x % 3 === 0 && $x > 20) {
                return ['T', intdiv($x, 3)];
            }
            if ($x >= 1 && $x <= 20) {
                return ['S', $x];
            }
            if ($x === 25 || $x === 50) {
                return ['B', $x];
            }
        }
        // Daleko od zavření: co nejvíc bodů, ale nenechat si bogey číslo
        return in_array($r - 60, self::BOGEY, true) || $r - 60 < 2 ? ['T', 19] : ['T', 20];
    }

    private function throwAt(string $kind, int $n, array $c, DeterministicRandom $rng): int
    {
        $u = $rng->float();

        return match ($kind) {
            'T' => $u < $c['pT'] ? 3 * $n : ($u < $c['pT'] + 0.6 * (1 - $c['pT']) ? $n : $rng->pick([1, 5, 3, 7, 19, 20, 17, 2])),
            'S' => $u < 0.9 ? $n : $rng->pick([max(1, $n - 1), min(20, $n + 1), 3 * $n <= 60 ? 3 * $n : $n, 0]),
            default => $u < 0.45 ? $n : ($u < 0.85 ? ($n === 50 ? 25 : $rng->int(1, 20)) : 0),
        };
    }

    private static function possible(int $s): int
    {
        $s = max(0, min(177, $s));
        while (in_array($s, self::IMPOSSIBLE, true)) {
            $s--;
        }

        return $s;
    }

    // ───────────── statistiky ─────────────

    /** @return array<string, int|float|null> */
    private static function emptyStats(): array
    {
        return ['points' => 0, 'darts' => 0, 's180' => 0, 's140' => 0, 's100' => 0, 'high' => null, 'best' => null,
            'co_att' => 0, 'co_hit' => 0, 'f9_points' => 0, 'f9_darts' => 0, 'legs' => 0, 'top' => 0];
    }

    private static function countVisit(array &$s, int $score, int $darts, bool $firstNine): void
    {
        $s['points'] += $score;
        $s['darts'] += $darts;
        if ($firstNine) {
            $s['f9_points'] += $score;
            $s['f9_darts'] += $darts;
        }
        self::bands($s, $score);
    }

    private static function bands(array &$s, int $score): void
    {
        $s['top'] = max($s['top'], $score);
        if ($score === 180) {
            $s['s180']++;
        } elseif ($score >= 140) {
            $s['s140']++;
        } elseif ($score >= 100) {
            $s['s100']++;
        }
    }

    private static function avgOf(array $leg, int $p): ?float
    {
        $d = $leg['darts'][$p] ?? 0;

        return $d > 0 ? round(($leg['points'][$p] ?? 0) / $d * 3, 1) : null;
    }

    /** @return array<string, int|float|null> */
    private static function publicStats(array $s): array
    {
        return [
            'average' => $s['darts'] > 0 ? round($s['points'] / $s['darts'] * 3, 2) : null,
            'first9' => $s['f9_darts'] > 0 ? round($s['f9_points'] / $s['f9_darts'] * 3, 2) : null,
            's180' => $s['s180'], 's140' => $s['s140'], 's100' => $s['s100'],
            'high_checkout' => $s['high'], 'best_leg' => $s['best'], 'top_visit' => $s['top'],
            'checkout_pct' => $s['co_att'] > 0 ? round($s['co_hit'] / $s['co_att'] * 100, 1) : null,
            'checkout_hits' => $s['co_hit'], 'checkout_attempts' => $s['co_att'],
            'darts' => $s['darts'], 'legs' => $s['legs'],
        ];
    }
}
