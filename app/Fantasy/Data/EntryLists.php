<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\Support\Clock;

/** Startovní listiny: kolik hráčů se čeká a které listiny čekají na potvrzení administrátorem. */
final class EntryLists
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Očekávaný počet hráčů: velikost pole, jinak počet hráčů v posledním ročníku téhož turnaje (u European Tour kteréhokoli). Null = nevíme.
     *
     * @param array<string, mixed> $t řádek pro_tournaments (external_code, season, category, field_size)
     */
    public function expected(array $t): ?int
    {
        if ($t['field_size'] !== null) {
            return (int) $t['field_size'];
        }
        $key = explode(':', (string) $t['external_code'], 2)[1] ?? '';
        $r = $this->db->fetch(
            "SELECT COUNT(*) n FROM pro_tournaments p JOIN pro_tournament_entries e ON e.tournament_id = p.id AND e.status = 'CONFIRMED'
             WHERE p.season < ? AND p.status = 'COMPLETED' AND (SUBSTRING_INDEX(p.external_code, ':', -1) = ? OR (p.category = 'EUROPEAN_TOUR' AND p.category = ?))
             GROUP BY p.id, p.external_code, p.start_date ORDER BY SUBSTRING_INDEX(p.external_code, ':', -1) = ? DESC, p.start_date DESC LIMIT 1",
            [(int) $t['season'], $key, (string) $t['category'], $key]
        );

        return $r === null ? null : (int) $r['n'];
    }

    /**
     * Listiny neotevřených a otevřených kol, které začnou do $days dnů a mají nepotvrzené hráče.
     *
     * @return list<array{id: int, name: string, start_date: string, gameweek_id: int, gameweek: string, deadline_at: string|null, listed: int, pending: int, expected: int|null, sources: string}>
     */
    public function pending(int $days = 14): array
    {
        $rows = $this->db->fetchAll(
            "SELECT t.id, t.name, t.start_date, t.external_code, t.season, t.category, t.field_size, g.id gameweek_id, g.name gameweek, g.deadline_at,
                SUM(e.status IN ('CONFIRMED', 'UNCONFIRMED')) listed, SUM(e.verification_status IN ('PENDING', 'PROVISIONAL', 'MANUAL_REVIEW')) pending, GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ', ') sources
             FROM fantasy_gameweeks g JOIN fantasy_seasons fs ON fs.id = g.season_id JOIN fantasy_gameweek_tournaments gt ON gt.gameweek_id = g.id JOIN pro_tournaments t ON t.id = gt.tournament_id
             JOIN pro_tournament_entries e ON e.tournament_id = t.id LEFT JOIN pro_data_sources s ON s.id = e.source_id
             WHERE fs.status IN ('UPCOMING', 'ACTIVE') AND g.status IN ('DRAFT', 'UPCOMING', 'OPEN') AND t.start_date BETWEEN ? AND ?
             GROUP BY t.id, t.name, t.start_date, t.external_code, t.season, t.category, t.field_size, g.id, g.name, g.deadline_at HAVING pending > 0 ORDER BY t.start_date",
            [Clock::now()->format('Y-m-d'), Clock::now()->modify('+' . $days . ' days')->format('Y-m-d')]
        );

        return array_map(fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'start_date' => (string) $r['start_date'], 'gameweek_id' => (int) $r['gameweek_id'], 'gameweek' => (string) $r['gameweek'],
            'deadline_at' => $r['deadline_at'], 'listed' => (int) $r['listed'], 'pending' => (int) $r['pending'], 'expected' => $this->expected($r), 'sources' => (string) $r['sources']], $rows);
    }
}
