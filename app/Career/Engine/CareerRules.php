<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Core\Database;

/** Pravidla kariérního postupu verzovaná sezónou (pdc_rules): sezónní hodnota má přednost před výchozí. */
final class CareerRules
{
    /** @var array<string, mixed> */
    private array $cache = [];

    public function __construct(private readonly Database $db)
    {
    }

    public function get(string $key, int $season, mixed $default = null): mixed
    {
        $cacheKey = $key . '#' . $season;
        if (!array_key_exists($cacheKey, $this->cache)) {
            $row = $this->db->fetch(
                'SELECT value FROM pdc_rules WHERE rule_key = ? AND (season = ? OR season IS NULL) ORDER BY season IS NULL, season DESC LIMIT 1',
                [$key, $season]
            );
            $this->cache[$cacheKey] = $row !== null ? json_decode((string) $row['value'], true) : $default;
        }

        return $this->cache[$cacheKey] ?? $default;
    }
}
