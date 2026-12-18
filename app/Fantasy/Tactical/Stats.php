<?php

declare(strict_types=1);

namespace App\Fantasy\Tactical;

/** Malé statistické pomůcky pro skills, vhodnost a ceny. Čisté funkce. */
final class Stats
{
    /** @param list<float> $v */
    public static function mean(array $v): float
    {
        return $v === [] ? 0.0 : array_sum($v) / count($v);
    }

    /** @param list<float> $v */
    public static function sd(array $v): float
    {
        $m = self::mean($v);

        return $v === [] ? 0.0 : sqrt(array_sum(array_map(static fn (float $x): float => ($x - $m) ** 2, $v)) / count($v));
    }

    /** Průměr, ve kterém novější hodnoty váží víc (pole od nejnovější). @param list<float> $v */
    public static function recencyMean(array $v, float $decay = 0.93): float
    {
        $w = $s = 0.0;
        foreach (array_values($v) as $i => $x) {
            $k = $decay ** $i;
            $w += $k;
            $s += $k * $x;
        }

        return $w > 0 ? $s / $w : 0.0;
    }

    /**
     * Percentil 0–1 každé hodnoty vůči ostatním (shodné hodnoty dostanou střed).
     *
     * @param array<int, float> $values
     * @return array<int, float>
     */
    public static function percentiles(array $values): array
    {
        $sorted = array_values($values);
        sort($sorted);
        $n = count($sorted);
        $first = $count = [];
        foreach ($sorted as $i => $v) {
            $k = (string) $v;
            $first[$k] ??= $i;
            $count[$k] = ($count[$k] ?? 0) + 1;
        }

        return array_map(static fn (float $v): float => $n < 2 ? 0.5 : ($first[(string) $v] + ($count[(string) $v] - 1) / 2) / ($n - 1), $values);
    }

    /**
     * Přímka nejmenších čtverců y = a + b·x.
     *
     * @param list<array{0: float, 1: float}> $points
     * @return array{a: float, b: float, sd: float} sd = směrodatná odchylka zbytků
     */
    public static function line(array $points): array
    {
        $mx = self::mean(array_column($points, 0));
        $my = self::mean(array_column($points, 1));
        $xy = $xx = 0.0;
        foreach ($points as [$x, $y]) {
            $xy += ($x - $mx) * ($y - $my);
            $xx += ($x - $mx) ** 2;
        }
        $b = $xx > 1e-9 ? $xy / $xx : 0.0;
        $a = $my - $b * $mx;

        return ['a' => $a, 'b' => $b, 'sd' => self::sd(array_map(static fn (array $p): float => $p[1] - $a - $b * $p[0], $points))];
    }
}
