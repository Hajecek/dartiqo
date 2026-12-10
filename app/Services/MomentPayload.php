<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/** Údaje Momentu z aplikace: zkontroluje je a převede na sloupce tabulky moments. */
final class MomentPayload
{
    public const KINDS = ['oneEighty', 'bigVisit', 'highCheckout', 'legWin', 'matchWin', 'random'];

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function parse(array $input): array
    {
        $kind = (string) ($input['kind'] ?? '');
        if (!in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('Neznámý druh Momentu.');
        }
        $matchId = strtolower((string) ($input['matchID'] ?? ''));
        if (!self::isUuid($matchId)) {
            throw new InvalidArgumentException('Neplatné id zápasu.');
        }
        $darts = $input['darts'] ?? [];
        if (!is_array($darts) || count($darts) > 3) {
            throw new InvalidArgumentException('Neplatné šipky.');
        }
        $darts = array_values(array_map(static fn ($d): string => mb_substr((string) $d, 0, 8), $darts));
        $set = $input['set'] ?? null;

        return [
            'match_client_id' => $matchId,
            'kind' => $kind,
            'comment' => self::text($input['comment'] ?? '', 500),
            'match_title' => self::text($input['matchTitle'] ?? '', 160),
            'match_started_at' => self::date($input['matchStartedAt'] ?? null),
            'player_name' => self::text($input['playerName'] ?? '', 80),
            'set_no' => $set === null ? null : self::int($set, 0, 999),
            'leg' => self::int($input['leg'] ?? 1, 0, 999),
            'visit_in_leg' => self::int($input['visitInLeg'] ?? 0, 0, 999),
            'credited' => self::int($input['credited'] ?? 0, -999, 999),
            'remaining' => self::int($input['remaining'] ?? 0, -9999, 9999),
            'darts' => json_encode($darts, JSON_UNESCAPED_UNICODE),
            'score' => self::text($input['score'] ?? '', 60),
            'duration_ms' => self::int((float) ($input['duration'] ?? 0) * 1000, 0, 60_000),
            'occurred_at' => self::date($input['createdAt'] ?? null),
        ];
    }

    public static function isUuid(string $id): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id);
    }

    private static function text(mixed $value, int $max): string
    {
        return mb_substr(trim(is_scalar($value) ? (string) $value : ''), 0, $max);
    }

    private static function int(mixed $value, int $min, int $max): int
    {
        if (!is_numeric($value)) {
            throw new InvalidArgumentException('Neplatné číslo v Momentu.');
        }

        return max($min, min($max, (int) round((float) $value)));
    }

    /** ISO 8601 z aplikace na UTC DATETIME. */
    private static function date(mixed $value): string
    {
        $time = is_string($value) ? strtotime($value) : false;
        if ($time === false) {
            throw new InvalidArgumentException('Neplatné datum v Momentu.');
        }

        return gmdate('Y-m-d H:i:s', $time);
    }
}
