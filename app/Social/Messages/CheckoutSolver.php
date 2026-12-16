<?php

declare(strict_types=1);

namespace App\Social\Messages;

/**
 * Deterministický výpočet zavření (double out) pro asistenta v chatu (`@dartiqo checkout 121`).
 * Projde všechny cesty na 1–3 šipky končící doublem nebo bullem a seřadí je podle počtu šipek,
 * oblíbenosti koncového doublu a „bezpečnosti“ přípravných šipek. Bez AI, bez externí služby.
 */
final class CheckoutSolver
{
    public const MIN = 2;
    public const MAX = 170;

    /** Pořadí oblíbených koncových doublů (menší index = lepší). */
    private const DOUBLE_RANK = [20, 16, 8, 18, 12, 10, 4, 14, 6, 2, 25, 19, 17, 15, 13, 11, 9, 7, 5, 3, 1];

    /** @var list<array{label: string, score: int, kind: string, segment: int, multiplier: int}>|null */
    private static ?array $darts = null;

    /**
     * Doporučená a alternativní cesta, nebo `routes = []`, když skóre nejde zavřít.
     *
     * @return array{score: int, routes: list<array{darts: list<array<string, mixed>>, steps: list<string>}>, setup: ?array<string, mixed>}
     */
    public static function solve(int $score): array
    {
        if ($score < self::MIN || $score > self::MAX) {
            throw new \InvalidArgumentException('Checkout počítám pro skóre 2–170.');
        }
        $found = [];
        foreach (self::finishers() as $last) {
            $need = $score - $last['score'];
            if ($need === 0) {
                $found[] = [$last];
                continue;
            }
            foreach (self::darts() as $first) {
                if ($first['score'] === $need) {
                    $found[] = [$first, $last];
                }
                $rest = $need - $first['score'];
                if ($rest <= 0) {
                    continue;
                }
                foreach (self::darts() as $second) {
                    if ($second['score'] === $rest) {
                        $found[] = [$first, $second, $last];
                    }
                }
            }
        }
        usort($found, static fn (array $a, array $b): int => self::cost($a) <=> self::cost($b));
        $routes = [];
        foreach ($found as $route) {
            $labels = array_column($route, 'label');
            sort($labels);
            if ($routes !== []) {
                $best = array_column($routes[0]['darts'], 'label');
                sort($best);
                // Alternativa: jiné šipky než doporučená cesta (ne jen prohozené pořadí).
                if ($labels === $best) {
                    continue;
                }
            }
            $routes[] = ['darts' => array_map(self::public(...), $route), 'steps' => self::steps($score, $route)];
            if (count($routes) === 2) {
                break;
            }
        }

        return ['score' => $score, 'routes' => $routes, 'setup' => $routes === [] ? self::setup($score) : null];
    }

    /** Přípravná návštěva pro nezavřitelné skóre: T20, ať zbude co nejlepší zavření. @return array<string, mixed> */
    private static function setup(int $score): array
    {
        $bestLeave = null;
        foreach ([60, 57, 54, 51, 50, 40, 38, 36, 32] as $points) {
            $leave = $score - $points;
            if ($leave >= self::MIN && self::solve($leave)['routes'] !== [] && ($bestLeave === null || count(self::solve($leave)['routes'][0]['darts']) < count(self::solve($bestLeave['leave'])['routes'][0]['darts']))) {
                $bestLeave = ['points' => $points, 'leave' => $leave];
            }
        }
        $points = $bestLeave['points'] ?? 60;
        $dart = self::byScore($points);

        return ['dart' => $dart === null ? null : self::public($dart), 'leave' => $score - $points];
    }

    /** @param list<array<string, mixed>> $route @return list<string> */
    private static function steps(int $score, array $route): array
    {
        $left = $score;
        $out = [];
        foreach ($route as $i => $dart) {
            $left -= $dart['score'];
            $out[] = $i === count($route) - 1
                ? $dart['label'] . ' (' . $dart['score'] . ') – zavřeno'
                : $dart['label'] . ' (' . $dart['score'] . ') → zbývá ' . $left;
        }

        return $out;
    }

    /** @param list<array<string, mixed>> $route */
    private static function cost(array $route): float
    {
        $last = end($route);
        $segment = $last['segment'];
        $rank = array_search($segment, self::DOUBLE_RANK, true);
        $cost = count($route) * 1000 + ($rank === false ? 30 : $rank) * 4;
        foreach (array_slice($route, 0, -1) as $i => $dart) {
            // Malý příplatek za pořadí: „bezpečnější“ šipka jde první.
            $cost += self::setupPenalty($dart) * ($i === 0 ? 1.01 : 1.0);
        }

        return $cost;
    }

    /** Čím „normálnější“ přípravná šipka, tím menší penalizace. @param array<string, mixed> $dart */
    private static function setupPenalty(array $dart): float
    {
        $n = $dart['segment'];
        return match ($dart['kind']) {
            'T' => match ($n) { 20 => 0, 19 => 2, 18 => 5, 17 => 6, 16 => 8, default => 12 + (20 - $n) * 0.5 },
            'S' => 6 + (20 - min($n, 20)) * 0.3,
            'D' => 18 + (20 - $n) * 0.3,
            'B' => $dart['score'] === 25 ? 22 : 26,
            default => 50,
        };
    }

    /** @return list<array<string, mixed>> */
    private static function finishers(): array
    {
        return array_values(array_filter(self::darts(), static fn (array $d): bool => $d['kind'] === 'D' || $d['score'] === 50));
    }

    /** @return array<string, mixed>|null */
    private static function byScore(int $score): ?array
    {
        $best = null;
        foreach (self::darts() as $dart) {
            if ($dart['score'] === $score && ($best === null || self::setupPenalty($dart) < self::setupPenalty($best))) {
                $best = $dart;
            }
        }

        return $best;
    }

    /** @param array<string, mixed> $dart @return array<string, mixed> */
    private static function public(array $dart): array
    {
        return ['label' => $dart['label'], 'score' => $dart['score'], 'segment' => $dart['segment'], 'multiplier' => $dart['multiplier']];
    }

    /** @return list<array{label: string, score: int, kind: string, segment: int, multiplier: int}> */
    private static function darts(): array
    {
        if (self::$darts !== null) {
            return self::$darts;
        }
        $all = [];
        for ($n = 20; $n >= 1; $n--) {
            $all[] = ['label' => 'T' . $n, 'score' => 3 * $n, 'kind' => 'T', 'segment' => $n, 'multiplier' => 3];
            $all[] = ['label' => 'D' . $n, 'score' => 2 * $n, 'kind' => 'D', 'segment' => $n, 'multiplier' => 2];
            $all[] = ['label' => (string) $n, 'score' => $n, 'kind' => 'S', 'segment' => $n, 'multiplier' => 1];
        }
        $all[] = ['label' => 'Bull', 'score' => 50, 'kind' => 'B', 'segment' => 25, 'multiplier' => 2];
        $all[] = ['label' => '25', 'score' => 25, 'kind' => 'B', 'segment' => 25, 'multiplier' => 1];

        return self::$darts = $all;
    }
}
