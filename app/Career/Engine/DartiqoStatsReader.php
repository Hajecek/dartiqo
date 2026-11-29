<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Core\Database;
use App\Services\MatchInsights;

/**
 * Čte skutečné statistiky uživatele z hlavní DB Dartiqo. Pouze SELECT – kariéra hlavní DB nikdy nemění
 * (proto ne MatchRepository::allForUser, který mimochodem maže opuštěné zápasy).
 */
final class DartiqoStatsReader
{
    public function __construct(private readonly Database $mainDb)
    {
    }

    /** @return array<string, mixed> */
    public function snapshot(int $userId): array
    {
        $rows = $this->mainDb->fetchAll(
            'SELECT public_id, status, kind, mode, title, is_solo, result, average, play_seconds, started_at, finished_at,
                    JSON_REMOVE(log, \'$.board\') AS log
             FROM matches
             WHERE user_id = :user AND status = \'finished\' AND JSON_EXTRACT(log, \'$.version\') IS NOT NULL
             ORDER BY started_at DESC, id DESC
             LIMIT 500',
            ['user' => $userId]
        );
        foreach ($rows as &$row) {
            $row['log'] = json_decode((string) $row['log'], true) ?: [];
        }
        unset($row);

        return (new MatchInsights($rows))->careerSnapshot() + ['taken_from' => 'dartiqo.matches', 'match_limit' => 500];
    }
}
