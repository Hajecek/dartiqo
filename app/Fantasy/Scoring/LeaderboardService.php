<?php

declare(strict_types=1);

namespace App\Fantasy\Scoring;

use App\Core\Database;
use App\Fantasy\Tactical\TacticalStats;

/**
 * Žebříčky manažerů (materializované ve fantasy_leaderboards): sezóna, kolo, měsíc, země, soukromé ligy.
 * Jedna uzamčená platná sestava se započítá do všech odpovídajících soutěží. Měsíc kola je určený předem (month_key).
 * Shoda: body ↓, základní body bez karet ↓, placené přestupy ↑, jinak sdílené pořadí.
 */
final class LeaderboardService
{
    public const SCOPES = ['SEASON', 'GAMEWEEK', 'MONTH', 'COUNTRY', 'LEAGUE', 'POSITION'];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, int> počet řádků podle rozsahu */
    public function rebuild(int $seasonId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT p.club_season_id, p.gameweek_id, p.total_points, p.base_points_without_chips, p.paid_transfers, g.month_key, g.sequence, c.country_code, cs.club_id
             FROM fantasy_club_gameweek_points p
             JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id AND l.is_valid = 1
             JOIN fantasy_gameweeks g ON g.id = p.gameweek_id AND g.competition = 'MAIN' AND g.status <> 'CANCELLED'
             JOIN fantasy_club_seasons cs ON cs.id = p.club_season_id AND cs.status = 'ACTIVE'
             JOIN fantasy_clubs c ON c.id = cs.club_id AND c.status = 'ACTIVE'
             WHERE g.season_id = ? ORDER BY g.sequence", [$seasonId]
        );
        $groups = [];
        $add = static function (string $scope, string $key, array $r) use (&$groups): void {
            $g = &$groups[$scope][$key][(int) $r['club_season_id']];
            $g ??= ['points' => 0.0, 'base' => 0.0, 'paid' => 0, 'played' => 0, 'last' => null];
            $g['points'] += (float) $r['total_points'];
            $g['base'] += (float) $r['base_points_without_chips'];
            $g['paid'] += (int) $r['paid_transfers'];
            $g['played']++;
            $g['last'] = (float) $r['total_points'];
        };
        $leagues = [];
        foreach ($this->db->fetchAll("SELECT m.league_id, m.club_id, lg.start_gameweek_sequence FROM fantasy_league_members m JOIN fantasy_leagues lg ON lg.id = m.league_id WHERE lg.season_id = ? AND lg.status = 'ACTIVE' AND m.status = 'ACTIVE'", [$seasonId]) as $m) {
            $leagues[(int) $m['club_id']][] = ['id' => (int) $m['league_id'], 'from' => (int) $m['start_gameweek_sequence']];
        }
        foreach ($rows as $r) {
            $add('SEASON', '', $r);
            $add('GAMEWEEK', (string) $r['gameweek_id'], $r);
            if ($r['month_key'] !== null) {
                $add('MONTH', (string) $r['month_key'], $r);
            }
            if ($r['country_code'] !== null) {
                $add('COUNTRY', (string) $r['country_code'], $r);
            }
            // Liga počítá jen kola od svého startovního kola
            foreach ($leagues[(int) $r['club_id']] ?? [] as $lg) {
                if ((int) $r['sequence'] >= $lg['from']) {
                    $add('LEAGUE', (string) $lg['id'], $r);
                }
            }
        }
        // Speciální žebříčky Tactical Five (hlavní body neovlivňují)
        foreach (TacticalStats::boardRows($this->db, $seasonId) as $r) {
            $add('POSITION', $r['board'], ['club_season_id' => $r['club_season_id'], 'total_points' => $r['points'], 'base_points_without_chips' => $r['base'], 'paid_transfers' => 0]);
        }
        $counts = [];
        $this->db->transaction(function () use ($seasonId, $groups, &$counts): void {
            $old = [];
            foreach ($this->db->fetchAll('SELECT scope, scope_key, club_season_id, leaderboard_rank, best_rank FROM fantasy_leaderboards WHERE season_id = ?', [$seasonId]) as $o) {
                $old[$o['scope'] . '|' . $o['scope_key'] . '|' . $o['club_season_id']] = $o;
            }
            $this->db->query('DELETE FROM fantasy_leaderboards WHERE season_id = ?', [$seasonId]);
            foreach ($groups as $scope => $keys) {
                foreach ($keys as $key => $entries) {
                    $sorted = $entries;
                    uasort($sorted, static function (array $a, array $b): int {
                        return [-$a['points'], -$a['base'], $a['paid']] <=> [-$b['points'], -$b['base'], $b['paid']];
                    });
                    $rank = 0;
                    $i = 0;
                    $prev = null;
                    foreach ($sorted as $cs => $e) {
                        $i++;
                        $sig = round($e['points'], 2) . '|' . round($e['base'], 2) . '|' . $e['paid'];
                        if ($sig !== $prev) {
                            $rank = $i;
                            $prev = $sig;
                        }
                        $o = $old[$scope . '|' . $key . '|' . $cs] ?? null;
                        $this->db->insert('fantasy_leaderboards', [
                            'season_id' => $seasonId, 'scope' => $scope, 'scope_key' => (string) $key, 'club_season_id' => $cs, 'points' => round($e['points'], 2),
                            'tiebreak_base_points' => round($e['base'], 2), 'tiebreak_paid_transfers' => $e['paid'], 'leaderboard_rank' => $rank,
                            'previous_rank' => $o['leaderboard_rank'] ?? null, 'best_rank' => min($rank, (int) ($o['best_rank'] ?? $rank)),
                            'gameweeks_played' => $e['played'], 'last_gameweek_points' => $e['last'],
                        ]);
                    }
                    $counts[$scope] = ($counts[$scope] ?? 0) + count($sorted);
                }
            }
            // Cache v sezónním záznamu klubu
            $this->db->query(
                "UPDATE fantasy_club_seasons cs LEFT JOIN fantasy_leaderboards lb ON lb.club_season_id = cs.id AND lb.season_id = cs.season_id AND lb.scope = 'SEASON'
                 SET cs.total_points = COALESCE(lb.points, 0), cs.gameweeks_played = COALESCE(lb.gameweeks_played, 0), cs.global_rank = lb.leaderboard_rank,
                     cs.best_gameweek_rank = (SELECT MIN(p.gameweek_rank) FROM fantasy_club_gameweek_points p WHERE p.club_season_id = cs.id)
                 WHERE cs.season_id = ?", [$seasonId]
            );
        });

        return $counts;
    }

    /**
     * @return array{entries: list<array<string, mixed>>, total: int, page: int, per_page: int, me: array<string, mixed>|null}
     */
    public function page(int $seasonId, string $scope, string $key, int $page, int $perPage, ?int $myClubSeasonId): array
    {
        $scope = in_array($scope, self::SCOPES, true) ? $scope : 'SEASON';
        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);
        $total = (int) ($this->db->fetch('SELECT COUNT(*) c FROM fantasy_leaderboards WHERE season_id = ? AND scope = ? AND scope_key = ?', [$seasonId, $scope, $key])['c'] ?? 0);
        $sql = 'SELECT lb.*, c.id club_id, c.name club_name, c.emblem_code, c.primary_color, c.secondary_color, c.country_code, c.manager_level, c.logo_path, c.profile_visibility
                FROM fantasy_leaderboards lb JOIN fantasy_club_seasons cs ON cs.id = lb.club_season_id JOIN fantasy_clubs c ON c.id = cs.club_id
                WHERE lb.season_id = ? AND lb.scope = ? AND lb.scope_key = ?';
        $map = static fn (array $r): array => [
            'rank' => (int) $r['leaderboard_rank'], 'previous_rank' => $r['previous_rank'] === null ? null : (int) $r['previous_rank'],
            'movement' => $r['previous_rank'] === null ? null : (int) $r['previous_rank'] - (int) $r['leaderboard_rank'],
            'best_rank' => $r['best_rank'] === null ? null : (int) $r['best_rank'], 'points' => (float) $r['points'], 'last_gameweek_points' => $r['last_gameweek_points'] === null ? null : (float) $r['last_gameweek_points'],
            'gameweeks_played' => (int) $r['gameweeks_played'],
            'club' => ['id' => (int) $r['club_id'], 'name' => (string) $r['club_name'], 'emblem' => (string) $r['emblem_code'], 'primary_color' => (string) $r['primary_color'],
                'secondary_color' => (string) $r['secondary_color'], 'country' => $r['country_code'], 'manager_level' => (int) $r['manager_level'],
                'logo' => \App\Fantasy\Club\ClubLogos::url(['id' => $r['club_id'], 'logo_path' => $r['logo_path'], 'profile_visibility' => $r['profile_visibility']])],
        ];
        $entries = array_map($map, $this->db->fetchAll($sql . ' ORDER BY lb.leaderboard_rank, lb.id LIMIT ? OFFSET ?', [$seasonId, $scope, $key, $perPage, ($page - 1) * $perPage]));
        $me = $myClubSeasonId === null ? null : $this->db->fetch($sql . ' AND lb.club_season_id = ?', [$seasonId, $scope, $key, $myClubSeasonId]);

        return ['entries' => $entries, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'me' => $me === null ? null : $map($me)];
    }
}
