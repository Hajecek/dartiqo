<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\DeterministicRandom;

/**
 * AI soupeř pro zápas hraný v aplikaci: hází šipku po šipce na skutečnou desku.
 * Cíl volí podle checkout cest (double out), zásah podle atributů hráče, takže dlouhodobě
 * hází svůj průměr a checkout %. Výsledek je reprodukovatelný ze seedu.
 */
final class DartAI
{
    /** Pořadí čísel na terči (kvůli sousedním segmentům při minutí). */
    private const BOARD = [20, 1, 18, 4, 13, 6, 10, 15, 2, 17, 3, 19, 7, 16, 8, 11, 14, 9, 12, 5];
    /** Oblíbené doubly – zbytek se jim snaží nechávat. */
    private const PREFERRED = [40, 32, 36, 16, 24, 20, 8, 12, 28, 4, 2];

    /** @var array<int, array<int, list<array{0:int,1:int}>>>|null  [zbytek][šipek] => cesta [(segment, násobek)] */
    private static ?array $routes = null;

    /**
     * @param array<string, mixed> $attr atributy hráče
     * @return array{segment:int,multiplier:int,target:array{0:int,1:int}}
     */
    public function throw(int $remaining, int $dartsLeft, array $attr, DeterministicRandom $rng, float $pressure = 0.0): array
    {
        $target = self::target($remaining, $dartsLeft);
        $profile = MatchSimulator::profile($attr);
        $avg = max(15.0, $profile['avg'] + $pressure);
        // Pravděpodobnost trefy trebla: E[šipka] = 15.6 + 44.4·t (viz rozpad výsledků níže)
        // Bodovací návštěvy musí být o něco silnější než celkový průměr, který snižuje dohazování a doubly
        $scoringAvg = $avg * (1.0 + 0.1 * max(0.0, min(1.0, ($avg - 40) / 55)));
        $treble = max(0.01, min(0.6, ($scoringAvg / 3 - 15.6) / 44.4));
        $double = max(0.05, min(0.65, $profile['checkout'] / 100 + $pressure / 200));
        [$segment, $multiplier] = $target;

        $hit = match (true) {
            $segment === 25 && $multiplier === 2 => self::bull($double, $rng),
            $segment === 25 => $rng->float() < 0.45 + $treble ? [25, 1] : [self::BOARD[$rng->int(0, 19)], 1],
            $multiplier === 3 => self::trebleThrow($segment, $treble, $rng),
            $multiplier === 2 => self::doubleThrow($segment, $double, $rng),
            default => self::singleThrow($segment, $treble, $rng),
        };

        return ['segment' => $hit[0], 'multiplier' => $hit[1], 'target' => $target];
    }

    /**
     * Na co mířit. Když jde zbytek zavřít zbylými šipkami, první šipka nejlepší cesty;
     * jinak bodovat (T20, při lichém zbytku pod 100 nachystat double).
     *
     * @return array{0:int,1:int}
     */
    public static function target(int $remaining, int $dartsLeft): array
    {
        $routes = self::routes();
        for ($n = 1; $n <= $dartsLeft; $n++) {
            if (isset($routes[$remaining][$n])) {
                return $routes[$remaining][$n][0];
            }
        }
        if ($remaining <= 100) {
            // Nechat oblíbený double na příští návštěvu
            foreach (self::PREFERRED as $leave) {
                $need = $remaining - $leave;
                if ($need >= 1 && $need <= 20) {
                    return [$need, 1];
                }
                if ($need > 20 && $need <= 60 && $need % 3 === 0 && $need / 3 <= 20) {
                    return [intdiv($need, 3), 3];
                }
            }
        }
        // Bodování: nezbustovat a nenechat si 1
        foreach ([[20, 3], [19, 3], [18, 3], [20, 1], [19, 1], [1, 1]] as [$s, $m]) {
            $after = $remaining - $s * $m;
            if ($after >= 2 || ($remaining > 180 && $after > 1)) {
                return [$s, $m];
            }
        }

        return [1, 1];
    }

    /** @return array<int, array<int, list<array{0:int,1:int}>>> */
    private static function routes(): array
    {
        if (self::$routes !== null) {
            return self::$routes;
        }
        // Pořadí preferencí: treble 20/19/18…, pak bull, singly; zavírá se doublem nebo bullseye
        $setups = [];
        foreach ([20, 19, 18, 17, 16, 15, 14, 13, 12, 11, 10] as $n) {
            $setups[] = [$n, 3];
        }
        $setups[] = [25, 2];
        $setups[] = [25, 1];
        for ($n = 20; $n >= 1; $n--) {
            $setups[] = [$n, 1];
        }
        for ($n = 9; $n >= 1; $n--) {
            $setups[] = [$n, 3];
        }
        $finishes = [];
        foreach (self::PREFERRED as $value) {
            $finishes[$value] = [intdiv($value, 2), 2];
        }
        for ($n = 1; $n <= 20; $n++) {
            $finishes[$n * 2] ??= [$n, 2];
        }
        $finishes[50] = [25, 2];

        $routes = [];
        foreach ($finishes as $value => $dart) {
            $routes[$value][1] = [$dart];
        }
        foreach ([2, 3] as $darts) {
            for ($rem = 2; $rem <= 170; $rem++) {
                if (isset($routes[$rem][$darts])) {
                    continue;
                }
                foreach ($setups as $setup) {
                    $left = $rem - $setup[0] * $setup[1];
                    if ($left < 2) {
                        continue;
                    }
                    for ($k = 1; $k < $darts; $k++) {
                        if (isset($routes[$left][$k])) {
                            $routes[$rem][$darts] = [$setup, ...$routes[$left][$k]];
                            continue 3;
                        }
                    }
                }
            }
        }

        return self::$routes = $routes;
    }

    /** @return array{0:int,1:int} */
    private static function trebleThrow(int $segment, float $t, DeterministicRandom $rng): array
    {
        $r = $rng->float();
        if ($r < $t) {
            return [$segment, 3];
        }
        $r = ($r - $t) / (1 - $t);

        return match (true) {
            $r < 0.75 => [$segment, 1],
            $r < 0.95 => [self::neighbour($segment, $rng), 1],
            default => [0, 1],
        };
    }

    /** @return array{0:int,1:int} */
    private static function singleThrow(int $segment, float $t, DeterministicRandom $rng): array
    {
        $r = $rng->float();
        $single = 0.7 + $t * 0.5;

        return match (true) {
            $r < $single => [$segment, 1],
            $r < $single + 0.08 => [$segment, 3],
            $r < 0.98 => [self::neighbour($segment, $rng), 1],
            default => [0, 1],
        };
    }

    /** @return array{0:int,1:int} */
    private static function doubleThrow(int $segment, float $d, DeterministicRandom $rng): array
    {
        $r = $rng->float();
        if ($r < $d) {
            return [$segment, 2];
        }

        // Minutý double: dovnitř na single, nebo ven mimo terč
        return $rng->float() < 0.55 ? [$segment, 1] : [0, 1];
    }

    /** @return array{0:int,1:int} */
    private static function bull(float $d, DeterministicRandom $rng): array
    {
        $r = $rng->float();

        return match (true) {
            $r < $d * 0.6 => [25, 2],
            $r < $d * 0.6 + 0.4 => [25, 1],
            default => [self::BOARD[$rng->int(0, 19)], 1],
        };
    }

    private static function neighbour(int $segment, DeterministicRandom $rng): int
    {
        $i = array_search($segment, self::BOARD, true);
        if ($i === false) {
            return self::BOARD[$rng->int(0, 19)];
        }

        return self::BOARD[($i + ($rng->float() < 0.5 ? 19 : 1)) % 20];
    }
}
