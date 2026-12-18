<?php

declare(strict_types=1);

namespace App\Fantasy\Tactical;

use App\Core\Database;

/** Pět pozic Tactical Five. Kódy a id jsou stálé, vzhled a popisy jdou upravit v administraci (fantasy_positions). */
final class Positions
{
    public const MODE = 'TACTICAL_FIVE';
    public const CLASSIC = 'CLASSIC';
    public const IDS = ['CAPTAIN' => 1, 'POWER' => 2, 'FINISHER' => 3, 'SNIPER' => 4, 'WARRIOR' => 5];
    /** Dovednost, která s pozicí souvisí (sloupec fantasy_player_skills). */
    public const SKILLS = ['CAPTAIN' => 'leadership', 'POWER' => 'power', 'FINISHER' => 'finishing', 'SNIPER' => 'accuracy', 'WARRIOR' => 'winning'];
    /** Klíčová statistika pozice: bez ní se pozice v kole počítá podle řádku FALLBACK. */
    public const KEY_STATS = ['CAPTAIN' => [], 'POWER' => ['maximums_180'], 'FINISHER' => ['checkouts_100_169', 'checkouts_170'], 'SNIPER' => ['average'], 'WARRIOR' => []];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::IDS);
    }

    public static function code(int|string|null $id): ?string
    {
        $c = $id === null ? false : array_search((int) $id, self::IDS, true);

        return $c === false ? null : $c;
    }

    /** @param array<string, mixed> $rules pravidla kola (snímek) */
    public static function active(array $rules): bool
    {
        return ($rules['template'] ?? '') === self::MODE;
    }

    /** @return list<array<string, mixed>> */
    public static function catalog(Database $db): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'code' => (string) $r['code'], 'name' => (string) $r['name'], 'short_code' => (string) $r['short_code'], 'icon' => (string) $r['icon'],
            'color' => (string) $r['color'], 'skill' => (string) $r['skill_code'], 'tagline' => (string) $r['tagline'], 'description' => (string) $r['description'],
        ], $db->fetchAll('SELECT * FROM fantasy_positions ORDER BY sort_order'));
    }
}
