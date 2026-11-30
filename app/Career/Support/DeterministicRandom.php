<?php

declare(strict_types=1);

namespace App\Career\Support;

/**
 * Reprodukovatelná náhoda: stejný seed + stejný klíč = stejná posloupnost čísel.
 * Nezávisí na mt_rand ani na globálním stavu PHP, takže opakované zpracování události dá stejný výsledek.
 */
final class DeterministicRandom
{
    private int $counter = 0;

    public function __construct(private readonly string $key)
    {
    }

    public static function for(int $seed, string ...$parts): self
    {
        return new self($seed . '|' . implode('|', $parts));
    }

    /** Rovnoměrně v [0, 1). */
    public function float(): float
    {
        $hash = hash('sha256', $this->key . '#' . $this->counter++);

        // 52 bitů = přesnost double
        return hexdec(substr($hash, 0, 13)) / 4503599627370496;
    }

    public function int(int $min, int $max): int
    {
        return $min + (int) floor($this->float() * ($max - $min + 1));
    }

    /** Normální rozdělení (Box–Muller). */
    public function gaussian(float $mean = 0.0, float $sd = 1.0): float
    {
        $u = max($this->float(), 1e-12);
        $v = $this->float();

        return $mean + $sd * sqrt(-2.0 * log($u)) * cos(2.0 * M_PI * $v);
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

    public static function newSeed(): int
    {
        // Kladné 63bitové číslo; vzniká jednou při založení kariéry
        return random_int(1, PHP_INT_MAX);
    }
}
