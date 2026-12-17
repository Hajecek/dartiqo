<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Validační kontrakty (JSON Schema, strict) pro výstupy poskytovatelů dat.
 * Strict mode OpenAI vyžaduje všechny vlastnosti v required; volitelnost se vyjadřuje typem null.
 * Úspěšná syntaktická validace NEZNAMENÁ pravdivost – obsah dál kontroluje DataValidator.
 */
final class Schemas
{
    public const VERSION = '1.0';

    private const NINT = ['type' => ['integer', 'null']];
    private const NNUM = ['type' => ['number', 'null']];
    private const NSTR = ['type' => ['string', 'null']];

    /** @return array<string, mixed> */
    public static function matchResults(): array
    {
        $player = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['name', 'country', 'legs_won', 'sets_won', 'average', 'maximums_180', 'checkouts_100_169', 'checkouts_170', 'highest_checkout', 'nine_darters'],
            'properties' => [
                'name' => ['type' => 'string'],
                'country' => self::NSTR,
                'legs_won' => self::NINT,
                'sets_won' => self::NINT,
                'average' => self::NNUM,
                'maximums_180' => self::NINT,
                'checkouts_100_169' => self::NINT,
                'checkouts_170' => self::NINT,
                'highest_checkout' => self::NINT,
                'nine_darters' => self::NINT,
            ],
        ];
        $playerOrNull = $player;
        $playerOrNull['type'] = ['object', 'null'];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['schema_version', 'tournament', 'matches', 'notes'],
            'properties' => [
                'schema_version' => ['type' => 'string', 'enum' => [self::VERSION]],
                'tournament' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'start_date', 'end_date', 'status'],
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'start_date' => self::NSTR,
                        'end_date' => self::NSTR,
                        'status' => ['type' => 'string', 'enum' => ['SCHEDULED', 'IN_PROGRESS', 'COMPLETED', 'POSTPONED', 'CANCELLED', 'UNKNOWN']],
                    ],
                ],
                'matches' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['round', 'match_status', 'result_type', 'format', 'best_of_legs', 'best_of_sets', 'player_a', 'player_b', 'winner', 'source_urls'],
                        'properties' => [
                            'round' => ['type' => 'string', 'enum' => ['PRELIM', 'ROUND_1', 'ROUND_2', 'ROUND_3', 'ROUND_4', 'LAST_128', 'LAST_64', 'LAST_32', 'LAST_16', 'QUARTER_FINAL', 'SEMI_FINAL', 'FINAL', 'GROUP', 'OTHER']],
                            'match_status' => ['type' => 'string', 'enum' => ['SCHEDULED', 'IN_PROGRESS', 'FINISHED', 'CANCELLED']],
                            'result_type' => ['type' => ['string', 'null'], 'enum' => ['PLAYED', 'WALKOVER', 'BYE', 'RETIREMENT', null]],
                            'format' => ['type' => 'string', 'enum' => ['LEGS', 'SETS']],
                            'best_of_legs' => self::NINT,
                            'best_of_sets' => self::NINT,
                            'player_a' => $player,
                            'player_b' => $playerOrNull,
                            'winner' => ['type' => ['string', 'null'], 'enum' => ['PLAYER_A', 'PLAYER_B', null]],
                            'source_urls' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                    ],
                ],
                'notes' => ['type' => 'string'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function entryList(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['schema_version', 'tournament_name', 'list_status', 'players', 'source_urls', 'notes'],
            'properties' => [
                'schema_version' => ['type' => 'string', 'enum' => [self::VERSION]],
                'tournament_name' => ['type' => 'string'],
                'list_status' => ['type' => 'string', 'enum' => ['FINAL', 'PROVISIONAL', 'NOT_PUBLISHED']],
                'players' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['name', 'country', 'status', 'seed'],
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'country' => self::NSTR,
                            'status' => ['type' => 'string', 'enum' => ['CONFIRMED', 'WITHDRAWN', 'UNCONFIRMED']],
                            'seed' => self::NINT,
                        ],
                    ],
                ],
                'source_urls' => ['type' => 'array', 'items' => ['type' => 'string']],
                'notes' => ['type' => 'string'],
            ],
        ];
    }
}
