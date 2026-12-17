<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Validační kontrakty (JSON Schema, strict) pro výstupy poskytovatelů dat.
 * Strict mode OpenAI vyžaduje všechny vlastnosti v required; volitelnost se vyjadřuje typem null.
 * Úspěšná syntaktická validace NEZNAMENÁ pravdivost – obsah dál kontroluje DataValidator.
 *
 * 1.1: rozšířené statistiky (first 9, 140+, 100+, checkout %), externí ID a časy zápasu,
 *      kalendář sezóny a žebříčky.
 */
final class Schemas
{
    public const VERSION = '1.1';

    public const ROUNDS = ['PRELIM', 'ROUND_1', 'ROUND_2', 'ROUND_3', 'ROUND_4', 'LAST_128', 'LAST_64', 'LAST_32', 'LAST_16', 'QUARTER_FINAL', 'SEMI_FINAL', 'FINAL', 'GROUP', 'OTHER'];

    public const CALENDAR_CATEGORIES = ['PLAYERS_CHAMPIONSHIP', 'EUROPEAN_TOUR', 'MAJOR', 'PREMIER_LEAGUE', 'WORLD_CUP', 'WORLD_SERIES', 'QUALIFIER', 'DEVELOPMENT', 'CHALLENGE', 'WOMEN', 'OTHER'];

    public const RANKING_SYSTEMS = [
        'pdc_order_of_merit' => 'PDC Order of Merit',
        'protour_order_of_merit' => 'ProTour Order of Merit',
        'european_tour_order_of_merit' => 'European Tour Order of Merit',
        'players_championship_order_of_merit' => 'Players Championship Order of Merit',
        'tour_card_holders' => 'PDC Tour Card holders',
    ];

    public const ENTRY_STATUSES = ['CONFIRMED', 'UNCONFIRMED', 'WITHDRAWN', 'NOT_QUALIFIED', 'NOT_PARTICIPATING'];

    private const NINT = ['type' => ['integer', 'null']];
    private const NNUM = ['type' => ['number', 'null']];
    private const NSTR = ['type' => ['string', 'null']];
    private const URLS = ['type' => 'array', 'items' => ['type' => 'string']];

    /** @return array<string, mixed> */
    public static function matchResults(): array
    {
        $player = self::object([
            'name' => ['type' => 'string'],
            'country' => self::NSTR,
            'external_id' => self::NSTR,
            'legs_won' => self::NINT,
            'sets_won' => self::NINT,
            'average' => self::NNUM,
            'first_nine_average' => self::NNUM,
            'maximums_180' => self::NINT,
            'scores_140_plus' => self::NINT,
            'scores_100_plus' => self::NINT,
            'checkouts_100_169' => self::NINT,
            'checkouts_170' => self::NINT,
            'highest_checkout' => self::NINT,
            'checkout_percentage' => self::NNUM,
            'nine_darters' => self::NINT,
        ]);
        $playerOrNull = $player;
        $playerOrNull['type'] = ['object', 'null'];

        return self::object([
            'schema_version' => ['type' => 'string', 'enum' => [self::VERSION]],
            'tournament' => self::object([
                'name' => ['type' => 'string'],
                'start_date' => self::NSTR,
                'end_date' => self::NSTR,
                'status' => ['type' => 'string', 'enum' => ['SCHEDULED', 'IN_PROGRESS', 'COMPLETED', 'POSTPONED', 'CANCELLED', 'UNKNOWN']],
            ]),
            'matches' => [
                'type' => 'array',
                'items' => self::object([
                    'external_id' => self::NSTR,
                    'round' => ['type' => 'string', 'enum' => self::ROUNDS],
                    'match_status' => ['type' => 'string', 'enum' => ['SCHEDULED', 'IN_PROGRESS', 'FINISHED', 'CANCELLED']],
                    'result_type' => ['type' => ['string', 'null'], 'enum' => ['PLAYED', 'WALKOVER', 'BYE', 'RETIREMENT', null]],
                    'format' => ['type' => 'string', 'enum' => ['LEGS', 'SETS']],
                    'best_of_legs' => self::NINT,
                    'best_of_sets' => self::NINT,
                    'scheduled_start' => self::NSTR,
                    'finished_at' => self::NSTR,
                    'player_a' => $player,
                    'player_b' => $playerOrNull,
                    'winner' => ['type' => ['string', 'null'], 'enum' => ['PLAYER_A', 'PLAYER_B', null]],
                    'source_urls' => self::URLS,
                ]),
            ],
            'notes' => ['type' => 'string'],
        ]);
    }

    /** @return array<string, mixed> */
    public static function entryList(): array
    {
        return self::object([
            'schema_version' => ['type' => 'string', 'enum' => [self::VERSION]],
            'tournament_name' => ['type' => 'string'],
            'list_status' => ['type' => 'string', 'enum' => ['FINAL', 'PROVISIONAL', 'NOT_PUBLISHED']],
            'players' => [
                'type' => 'array',
                'items' => self::object([
                    'name' => ['type' => 'string'],
                    'country' => self::NSTR,
                    'status' => ['type' => 'string', 'enum' => self::ENTRY_STATUSES],
                    'seed' => self::NINT,
                    'entry_route' => self::NSTR,
                ]),
            ],
            'source_urls' => self::URLS,
            'notes' => ['type' => 'string'],
        ]);
    }

    /** @return array<string, mixed> */
    public static function seasonCalendar(): array
    {
        return self::object([
            'schema_version' => ['type' => 'string', 'enum' => [self::VERSION]],
            'season' => ['type' => 'integer'],
            'tournaments' => [
                'type' => 'array',
                'items' => self::object([
                    'name' => ['type' => 'string'],
                    'category' => ['type' => 'string', 'enum' => self::CALENDAR_CATEGORIES],
                    'start_date' => self::NSTR,
                    'end_date' => self::NSTR,
                    'date_status' => ['type' => 'string', 'enum' => ['CONFIRMED', 'PROVISIONAL', 'TBC']],
                    'venue' => self::NSTR,
                    'city' => self::NSTR,
                    'country' => self::NSTR,
                    'format' => ['type' => 'string', 'enum' => ['LEGS', 'SETS', 'MIXED', 'UNKNOWN']],
                    'registration_deadline' => self::NSTR,
                    'prize_fund_gbp' => self::NINT,
                    'status' => ['type' => 'string', 'enum' => ['SCHEDULED', 'RESCHEDULED', 'POSTPONED', 'CANCELLED', 'IN_PROGRESS', 'COMPLETED']],
                    'source_urls' => self::URLS,
                ]),
            ],
            'notes' => ['type' => 'string'],
        ]);
    }

    /** @return array<string, mixed> */
    public static function rankings(): array
    {
        return self::object([
            'schema_version' => ['type' => 'string', 'enum' => [self::VERSION]],
            'ranking_system' => ['type' => 'string', 'enum' => array_keys(self::RANKING_SYSTEMS)],
            'as_of' => self::NSTR,
            'complete' => ['type' => 'boolean'],
            'entries' => [
                'type' => 'array',
                'items' => self::object([
                    'position' => self::NINT,
                    'name' => ['type' => 'string'],
                    'country' => self::NSTR,
                    'prize_money_gbp' => self::NINT,
                ]),
            ],
            'source_urls' => self::URLS,
            'notes' => ['type' => 'string'],
        ]);
    }

    /**
     * @param array<string, mixed> $properties
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($properties), 'properties' => $properties];
    }
}
