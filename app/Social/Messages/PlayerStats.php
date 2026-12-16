<?php

declare(strict_types=1);

namespace App\Social\Messages;

use App\Core\Database;

/** Statistiky hráče pro kartu `player_statistics`: dohrané X01 zápasy z hlavní DB (lokální i online). */
final class PlayerStats
{
    public const PERIODS = ['7d', '30d', 'all'];
    /** Nejvýš tolik posledních zápasů (karta je přehled, ne archiv). */
    private const LIMIT = 300;

    public function __construct(private readonly Database $main)
    {
    }

    /** @return array<string, mixed> */
    public function summary(int $userId, string $period): array
    {
        $since = match ($period) {
            '7d' => gmdate('Y-m-d H:i:s', time() - 7 * 86400),
            '30d' => gmdate('Y-m-d H:i:s', time() - 30 * 86400),
            default => '1970-01-01 00:00:00',
        };
        $rows = $this->main->fetchAll(
            "SELECT result, is_solo, log FROM matches
             WHERE user_id = ? AND status = 'finished' AND mode = 'x01' AND has_bot IN (0, 1) AND finished_at >= ?
             ORDER BY finished_at DESC LIMIT " . self::LIMIT,
            [$userId, $since]
        );
        $sum = MatchLogStats::empty();
        $decided = 0;
        $wins = 0;
        foreach ($rows as $row) {
            $log = json_decode((string) $row['log'], true);
            $line = is_array($log) ? MatchLogStats::owner($log) : null;
            if ($line === null) {
                continue;
            }
            $sum = MatchLogStats::add($sum, $line, false);
            // Výhry a prohry jen ze zápasů s výsledkem (sólo trénink se nepočítá).
            if (in_array($row['result'], ['won', 'lost'], true) && (int) $row['is_solo'] === 0) {
                $decided++;
                $wins += $row['result'] === 'won' ? 1 : 0;
            }
        }
        $out = MatchLogStats::finish($sum);
        $out['wins'] = $wins;
        $out['losses'] = $decided - $wins;
        $out['winRate'] = $decided > 0 ? round($wins / $decided * 100, 1) : null;

        return $out;
    }
}
