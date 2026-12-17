<?php

declare(strict_types=1);

namespace App\Fantasy\Club;

/**
 * Výchozí klubové emblémy (kreslí je klient podle kódu). Další emblémy jsou kosmetické odměny
 * za XP / úspěchy (unlock) – nikdy nedávají soutěžní výhodu.
 */
final class EmblemCatalog
{
    /** @var array<string, array{name: string, unlock: string|null}> */
    public const EMBLEMS = [
        'bullseye' => ['name' => 'Bullseye', 'unlock' => null],
        'crossed_darts' => ['name' => 'Crossed Darts', 'unlock' => null],
        'crown' => ['name' => 'Crown', 'unlock' => null],
        'lightning' => ['name' => 'Lightning', 'unlock' => null],
        'flame' => ['name' => 'Flame', 'unlock' => null],
        'shield' => ['name' => 'Shield', 'unlock' => null],
        'wolf' => ['name' => 'Wolf', 'unlock' => null],
        'eagle' => ['name' => 'Eagle', 'unlock' => null],
        'lion' => ['name' => 'Lion', 'unlock' => null],
        'star' => ['name' => 'Star', 'unlock' => null],
        'treble_twenty' => ['name' => 'Treble 20', 'unlock' => 'level:3'],
        'nine_darter' => ['name' => 'Nine-Darter', 'unlock' => 'achievement:PERFECT_TEAM'],
        'golden_crown' => ['name' => 'Golden Crown', 'unlock' => 'achievement:SEASON_CHAMPION'],
    ];

    public static function isSelectable(string $code, int $level = 1, array $achievements = []): bool
    {
        $e = self::EMBLEMS[$code] ?? null;
        if ($e === null) {
            return false;
        }
        if ($e['unlock'] === null) {
            return true;
        }
        [$type, $value] = explode(':', $e['unlock'], 2);

        return $type === 'level' ? $level >= (int) $value : in_array($value, $achievements, true);
    }

    /** @return list<array{code: string, name: string, locked: bool, unlock: string|null}> */
    public static function list(int $level = 1, array $achievements = []): array
    {
        $out = [];
        foreach (self::EMBLEMS as $code => $e) {
            $out[] = ['code' => $code, 'name' => $e['name'], 'locked' => !self::isSelectable($code, $level, $achievements), 'unlock' => $e['unlock']];
        }

        return $out;
    }
}
