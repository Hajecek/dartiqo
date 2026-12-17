<?php

declare(strict_types=1);

namespace App\Fantasy\Simulation;

/** Deterministický generátor (xorshift64*) – stejné semínko = stejná simulace, nezávisle na globálním mt_rand. */
final class Rng
{
    private int $state;

    public function __construct(int $seed)
    {
        $this->state = $seed === 0 ? 0x2545F4914F6CDD1D : $seed;
        for ($i = 0; $i < 8; $i++) {
            $this->next();
        }
    }

    private function next(): int
    {
        $x = $this->state;
        $x ^= ($x << 13);
        $x ^= (($x >> 7) & 0x01FFFFFFFFFFFFFF);
        $x ^= ($x << 17);
        $this->state = $x;

        return $x & 0x7FFFFFFFFFFFFFFF;
    }

    /** Rovnoměrně [0, 1). */
    public function float(): float
    {
        return ($this->next() >> 11) / 4503599627370496.0;
    }

    /** Celé číslo v [min, max]. */
    public function int(int $min, int $max): int
    {
        return $min + (int) floor($this->float() * ($max - $min + 1));
    }

    public function chance(float $p): bool
    {
        return $this->float() < $p;
    }

    public function gaussian(float $mean = 0.0, float $sd = 1.0): float
    {
        $u = max(1e-12, $this->float());

        return $mean + $sd * sqrt(-2.0 * log($u)) * cos(2.0 * M_PI * $this->float());
    }

    public function poisson(float $lambda): int
    {
        $l = exp(-max(0.0, $lambda));
        $k = 0;
        $p = 1.0;
        do {
            $k++;
            $p *= $this->float();
        } while ($p > $l && $k < 200);

        return $k - 1;
    }

    public function binomial(int $n, float $p): int
    {
        $k = 0;
        for ($i = 0; $i < $n; $i++) {
            $k += $this->chance($p) ? 1 : 0;
        }

        return $k;
    }

    /**
     * @template T
     * @param list<T> $items
     * @return T
     */
    public function pick(array $items): mixed
    {
        return $items[$this->int(0, count($items) - 1)];
    }

    /**
     * @template T
     * @param list<T> $items
     * @return list<T>
     */
    public function shuffle(array $items): array
    {
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = $this->int(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return $items;
    }
}
