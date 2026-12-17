<?php

declare(strict_types=1);

namespace App\Fantasy\Club;

/** Manager XP → úroveň. XP nikdy neovlivňuje rozpočet ani body. */
final class ManagerLevel
{
    /** @var list<array{level: int, name: string, xp: int}> */
    public const LEVELS = [
        ['level' => 1, 'name' => 'Rookie', 'xp' => 0],
        ['level' => 2, 'name' => 'Contender', 'xp' => 1_000],
        ['level' => 3, 'name' => 'Professional', 'xp' => 5_000],
        ['level' => 4, 'name' => 'Elite Manager', 'xp' => 15_000],
        ['level' => 5, 'name' => 'Master', 'xp' => 40_000],
        ['level' => 6, 'name' => 'Legend', 'xp' => 100_000],
    ];

    /** @return array{level: int, name: string, xp: int, current_floor: int, next_at: int|null} */
    public static function forXp(int $xp): array
    {
        $current = self::LEVELS[0];
        $next = null;
        foreach (self::LEVELS as $i => $l) {
            if ($xp >= $l['xp']) {
                $current = $l;
                $next = self::LEVELS[$i + 1] ?? null;
            }
        }

        return ['level' => $current['level'], 'name' => $current['name'], 'xp' => $xp, 'current_floor' => $current['xp'], 'next_at' => $next['xp'] ?? null];
    }
}
