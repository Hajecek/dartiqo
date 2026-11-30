<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\DeterministicRandom;

/**
 * Rychlá a reprodukovatelná simulace zápasu, leg po legu.
 *
 * Každý hráč v legu potřebuje určitý počet šipek: bodovací část (≈ 441 bodů jeho průměrem)
 * s rozptylem podle konzistence, plus šipky na double podle checkout %. Leg vyhraje ten,
 * kdo potřebuje méně návštěv; při shodě ten, kdo leg začínal (hází dřív). Výsledek tak
 * odpovídá síle hráčů, výhodě začínání i formě – nejde o prosté losování vítěze.
 */
final class MatchSimulator
{
    private const FINISH_ZONE = 60;

    /**
     * @param array<string, mixed> $a atributy hráče 1 (career_player_attributes)
     * @param array<string, mixed> $b atributy hráče 2
     * @param array{legs_to_win:int, sets_to_win:int, stage?:float, from?:array<string,int>} $format
     *        stage 0–1 = jak blízko finále (tlak); from = rozehraný stav (legy/sety, kdo začínal)
     * @return array<string, mixed>
     */
    public function simulate(array $a, array $b, array $format, DeterministicRandom $rng): array
    {
        $legsToWin = max(1, (int) $format['legs_to_win']);
        $setsToWin = max(1, (int) $format['sets_to_win']);
        $stage = (float) ($format['stage'] ?? 0.0);
        $from = $format['from'] ?? [];
        $legs = [(int) ($from['p1_legs'] ?? 0), (int) ($from['p2_legs'] ?? 0)];
        $sets = [(int) ($from['p1_sets'] ?? 0), (int) ($from['p2_sets'] ?? 0)];
        // Kdo začíná první leg (bull-up)
        $legStarter = isset($from['starter']) ? (int) $from['starter'] : ($rng->float() < 0.5 ? 0 : 1);
        $players = [self::profile($a), self::profile($b)];
        $stats = [['points' => 0, 'darts' => 0, '180' => 0, 'high' => null, 'co_hits' => 0, 'co_darts' => 0], ['points' => 0, 'darts' => 0, '180' => 0, 'high' => null, 'co_hits' => 0, 'co_darts' => 0]];
        $log = [];
        $setStarter = $legStarter;
        $legNo = 0;

        while ($sets[0] < $setsToWin && $sets[1] < $setsToWin) {
            $deciding = $legs[0] === $legsToWin - 1 && $legs[1] === $legsToWin - 1 && ($setsToWin === 1 || ($sets[0] === $setsToWin - 1 && $sets[1] === $setsToWin - 1));
            $leg = $this->leg($players, $legStarter, $rng, $stage, $deciding);
            $winner = $leg['winner'];
            foreach ([0, 1] as $p) {
                $stats[$p]['points'] += $leg['points'][$p];
                $stats[$p]['darts'] += $leg['darts'][$p];
                $stats[$p]['180'] += $leg['180'][$p];
                $stats[$p]['co_darts'] += $leg['co_darts'][$p];
            }
            $stats[$winner]['co_hits']++;
            $stats[$winner]['high'] = max($stats[$winner]['high'] ?? 0, $leg['checkout']);
            $log[] = [$winner, $leg['darts'][$winner], $leg['checkout']];
            $legs[$winner]++;
            $legNo++;
            $legStarter = 1 - $legStarter;
            if ($legs[$winner] >= $legsToWin) {
                $sets[$winner]++;
                if ($setsToWin > 1) {
                    $legs = [0, 0];
                    $setStarter = 1 - $setStarter;
                    $legStarter = $setStarter;
                }
            }
            if ($setsToWin === 1 && $legs[$winner] >= $legsToWin) {
                break;
            }
        }
        $winner = $setsToWin > 1 ? ($sets[0] > $sets[1] ? 0 : 1) : ($legs[0] > $legs[1] ? 0 : 1);
        $avg = static fn (array $s): ?float => $s['darts'] > 0 ? round($s['points'] / $s['darts'] * 3, 2) : null;
        $pct = static fn (array $s): ?float => $s['co_darts'] > 0 ? round($s['co_hits'] / $s['co_darts'] * 100, 2) : null;
        $legTotals = array_count_values(array_map(static fn (array $l): int => $l[0], $log));

        return [
            'winner' => $winner,
            'p1_legs' => $setsToWin > 1 ? ($legTotals[0] ?? 0) : $legs[0],
            'p2_legs' => $setsToWin > 1 ? ($legTotals[1] ?? 0) : $legs[1],
            'p1_sets' => $setsToWin > 1 ? $sets[0] : 0,
            'p2_sets' => $setsToWin > 1 ? $sets[1] : 0,
            'p1_average' => $avg($stats[0]),
            'p2_average' => $avg($stats[1]),
            'p1_180s' => $stats[0]['180'],
            'p2_180s' => $stats[1]['180'],
            'p1_high_checkout' => $stats[0]['high'],
            'p2_high_checkout' => $stats[1]['high'],
            'p1_checkout_pct' => $pct($stats[0]),
            'p2_checkout_pct' => $pct($stats[1]),
            'legs' => $log,
        ];
    }

    /**
     * @param array{0:array<string,float>,1:array<string,float>} $players
     * @return array<string, mixed>
     */
    private function leg(array $players, int $starter, DeterministicRandom $rng, float $stage, bool $deciding): array
    {
        $need = [];
        $coDarts = [];
        foreach ([0, 1] as $p) {
            $pl = $players[$p];
            // Tlak: rozhodující leg a pozdní fáze turnaje víc prověří psychiku
            $pressure = ($deciding ? ($pl['deciding'] - 50) * 0.06 : 0) + $stage * ($pl['pressure'] - 50) * 0.04;
            $avg = max(20.0, $pl['avg'] + $pressure);
            // Šipky na double: geometrické rozdělení podle checkout %, plus občas šipka na nachystání
            $hit = max(0.05, min(0.65, $pl['checkout'] / 100 + $pressure / 200));
            // Průměr už obsahuje i šipky na double: celkem ≈ 1503 / průměr šipek na leg
            // +1 šipka vyrovná výběrový efekt (vítěz legu je ten s rychlejším legem)
            $scoringMean = max(6.0, 1503 / $avg - 0.45 - 1 / $hit + 1.0);
            $spread = $scoringMean * (0.07 + (100 - $pl['consistency']) / 100 * 0.12);
            $scoring = max(6, (int) round($rng->gaussian($scoringMean, $spread)));
            $doubles = 1;
            while ($rng->float() > $hit && $doubles < 30) {
                $doubles++;
            }
            $setup = $rng->float() < 0.45 ? 1 : 0;
            $need[$p] = $scoring + $setup + $doubles;
            $coDarts[$p] = $doubles;
        }
        $visits = [(int) ceil($need[0] / 3), (int) ceil($need[1] / 3)];
        $other = 1 - $starter;
        $winner = $visits[$starter] <= $visits[$other] ? $starter : $other;
        $loser = 1 - $winner;
        // Poražený hodil tolik návštěv, kolik stihl, než soupeř zavřel
        $loserVisits = $winner === $starter ? $visits[$winner] - 1 : $visits[$winner];
        $darts = [0, 0];
        $points = [0, 0];
        $darts[$winner] = $need[$winner];
        $points[$winner] = 501;
        $darts[$loser] = max(0, $loserVisits * 3);
        $loserPace = $players[$loser]['avg'] / 3 * $rng->gaussian(1.0, 0.08);
        $points[$loser] = (int) max(0, min(499, round($darts[$loser] * $loserPace)));
        // Poražený na double házel jen pokud se do zóny dostal
        $coDarts[$loser] = $points[$loser] >= 501 - self::FINISH_ZONE ? min($coDarts[$loser], max(0, $darts[$loser] - (int) round((501 - self::FINISH_ZONE) / max(1, $players[$loser]['avg'] / 3)))) : 0;

        $v180 = [0, 0];
        foreach ([0, 1] as $p) {
            $lambda = $players[$p]['per180'] * ($darts[$p] / 15);
            $v180[$p] = self::poisson($lambda, $rng);
        }

        return [
            'winner' => $winner,
            'darts' => $darts,
            'points' => $points,
            '180' => $v180,
            'co_darts' => $coDarts,
            'checkout' => self::checkoutValue($players[$winner]['avg'], $rng),
        ];
    }

    /** @return array<string, float> */
    public static function profile(array $attr): array
    {
        $form = (float) ($attr['form'] ?? 50);
        $fatigue = (float) ($attr['fatigue'] ?? 0);

        return [
            'avg' => (float) $attr['three_dart_average'] + ($form - 50) * 0.06 - $fatigue * 0.04,
            'checkout' => (float) $attr['checkout_pct'],
            'consistency' => (float) $attr['consistency'],
            'pressure' => (float) $attr['pressure'],
            'deciding' => (float) $attr['deciding_leg'],
            'per180' => (float) $attr['per_leg_180'],
        ];
    }

    private static function poisson(float $lambda, DeterministicRandom $rng): int
    {
        if ($lambda <= 0) {
            return 0;
        }
        $l = exp(-$lambda);
        $k = 0;
        $p = 1.0;
        do {
            $k++;
            $p *= $rng->float();
        } while ($p > $l && $k < 20);

        return $k - 1;
    }

    /** Hodnota zavřeného checkoutu: lepší hráči častěji zavírají vysoká čísla. */
    private static function checkoutValue(float $avg, DeterministicRandom $rng): int
    {
        $r = $rng->float();
        $skill = max(0.0, min(1.0, ($avg - 50) / 50));

        return match (true) {
            $r < 0.48 - 0.1 * $skill => 2 * $rng->int(1, 20),
            $r < 0.82 - 0.05 * $skill => $rng->int(41, 80),
            $r < 0.96 => $rng->int(81, 120),
            default => $rng->pick([121, 124, 127, 130, 132, 136, 140, 144, 150, 156, 160, 161, 164, 167, 170]),
        };
    }
}
