<?php

declare(strict_types=1);

namespace App\Safety;

/** Úrovně závažnosti SAFE < LOW < MEDIUM < HIGH < CRITICAL. */
final class Severity
{
    public const SAFE = 'SAFE';
    public const LOW = 'LOW';
    public const MEDIUM = 'MEDIUM';
    public const HIGH = 'HIGH';
    public const CRITICAL = 'CRITICAL';

    public const ORDER = [self::SAFE, self::LOW, self::MEDIUM, self::HIGH, self::CRITICAL];

    public static function rank(?string $severity): int
    {
        $index = array_search($severity ?? self::SAFE, self::ORDER, true);

        return $index === false ? 0 : (int) $index;
    }

    public static function max(string $a, string $b): string
    {
        return self::rank($a) >= self::rank($b) ? $a : $b;
    }

    /** O stupeň výš, nejvýš HIGH (CRITICAL dává jen pravidlo kategorie, ne obcházení filtru). */
    public static function raise(string $severity): string
    {
        $rank = self::rank($severity);
        if ($rank >= self::rank(self::HIGH)) {
            return $severity;
        }

        return self::ORDER[$rank + 1];
    }

    public static function valid(mixed $value): bool
    {
        return is_string($value) && in_array($value, self::ORDER, true);
    }
}
