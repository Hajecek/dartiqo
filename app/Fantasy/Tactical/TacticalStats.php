<?php

declare(strict_types=1);

namespace App\Fantasy\Tactical;

use App\Core\Database;
use App\Fantasy\Support\Money;

/** Statistiky manažera podle pozic a speciální žebříčky. Jen čte uzamčené sestavy; hlavní body nemění. */
final class TacticalStats
{
    /** Speciální žebříčky: klíč = pozice, nebo MASTERMIND (specializace bez Captaina, jehož dvojnásobek není taktika). */
    public const BOARDS = [
        'CAPTAIN' => 'Best Captain Manager', 'POWER' => 'Power King', 'FINISHER' => 'Finishing Master', 'SNIPER' => 'Sniper Elite', 'WARRIOR' => 'Warrior Champion', 'MASTERMIND' => 'Tactical Mastermind',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /** Body klubů pro speciální žebříčky po kolech. @return list<array{club_season_id: int, board: string, points: float, base: float, sequence: int}> */
    public static function boardRows(Database $db, int $seasonId): array
    {
        $out = [];
        $mind = [];
        foreach ($db->fetchAll(
            "SELECT l.club_season_id, g.sequence, lp.position_id, lp.points, lp.base_points, lp.specialization_points FROM fantasy_gameweek_lineup_players lp
             JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id AND l.is_valid = 1 AND l.status <> 'VOID'
             JOIN fantasy_gameweeks g ON g.id = l.gameweek_id AND g.competition = 'MAIN' AND g.status <> 'CANCELLED'
             JOIN fantasy_club_seasons cs ON cs.id = l.club_season_id AND cs.status = 'ACTIVE' JOIN fantasy_clubs c ON c.id = cs.club_id AND c.status = 'ACTIVE'
             WHERE g.season_id = ? AND lp.position_id IS NOT NULL AND lp.points IS NOT NULL ORDER BY g.sequence", [$seasonId]
        ) as $r) {
            $cs = (int) $r['club_season_id'];
            $seq = (int) $r['sequence'];
            $out[] = ['club_season_id' => $cs, 'board' => (string) Positions::code($r['position_id']), 'points' => (float) $r['points'], 'base' => (float) $r['base_points'], 'sequence' => $seq];
            if ((int) $r['position_id'] !== Positions::IDS['CAPTAIN']) {
                $mind[$cs][$seq] = ($mind[$cs][$seq] ?? 0.0) + (float) $r['specialization_points'];
            }
        }
        foreach ($mind as $cs => $rounds) {
            foreach ($rounds as $seq => $v) {
                $out[] = ['club_season_id' => $cs, 'board' => 'MASTERMIND', 'points' => $v, 'base' => 0.0, 'sequence' => $seq];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function manager(int $clubSeasonId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT g.id gameweek_id, g.sequence, g.name gameweek, lp.position_id, lp.player_id, p.display_name, lp.points, lp.base_points, lp.specialization_points, lp.price_at_lock
             FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id AND l.is_valid = 1 AND l.status <> 'VOID' JOIN fantasy_gameweeks g ON g.id = l.gameweek_id AND g.status <> 'CANCELLED'
             JOIN pro_players p ON p.id = lp.player_id WHERE l.club_season_id = ? AND lp.position_id IS NOT NULL AND lp.points IS NOT NULL ORDER BY g.sequence", [$clubSeasonId]
        );
        $positions = array_fill_keys(Positions::codes(), ['points' => 0.0, 'specialization' => 0.0, 'gameweeks' => 0]);
        $best = null;
        $byPlayer = [];
        foreach ($rows as $r) {
            $c = (string) Positions::code($r['position_id']);
            $positions[$c]['points'] += (float) $r['points'];
            $positions[$c]['specialization'] += (float) $r['specialization_points'];
            $positions[$c]['gameweeks']++;
            $byPlayer[(int) $r['player_id']][(int) $r['sequence']] = (float) $r['points'];
            // Nejlepší volba se měří podle základu a specializace; Captainův dvojnásobek by jinak vyhrál vždycky
            $worth = $c === 'CAPTAIN' ? (float) $r['base_points'] : (float) $r['points'];
            if ($best === null || $worth > $best['worth']) {
                $best = ['worth' => $worth, 'player' => ['id' => (int) $r['player_id'], 'name' => (string) $r['display_name']], 'position' => $c, 'points' => (float) $r['points'],
                    'price' => Money::payload((int) $r['price_at_lock']), 'gameweek' => ['id' => (int) $r['gameweek_id'], 'sequence' => (int) $r['sequence'], 'name' => (string) $r['gameweek']]];
            }
        }
        unset($best['worth']);
        $spec = array_sum(array_column(array_diff_key($positions, ['CAPTAIN' => 1]), 'specialization'));
        $average = array_map(static fn (array $p): ?float => $p['gameweeks'] === 0 ? null : $p['points'] / $p['gameweeks'], $positions);
        // Nejlepší pozice: podíl na průměru všech manažerů téže pozice, ať nevyhrává automaticky Captain
        $all = [];
        foreach ($this->db->fetchAll(
            "SELECT lp.position_id, AVG(lp.points) a FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id AND l.is_valid = 1 AND l.status <> 'VOID'
             JOIN fantasy_club_seasons cs ON cs.id = l.club_season_id WHERE cs.season_id = (SELECT season_id FROM fantasy_club_seasons WHERE id = ?) AND lp.position_id IS NOT NULL AND lp.points IS NOT NULL GROUP BY lp.position_id", [$clubSeasonId]
        ) as $r) {
            $all[(string) Positions::code($r['position_id'])] = (float) $r['a'];
        }
        $bestPosition = null;
        $ratio = 0.0;
        foreach ($average as $c => $a) {
            if ($a !== null && ($all[$c] ?? 0.0) > 0 && $a / $all[$c] > $ratio) {
                $ratio = $a / $all[$c];
                $bestPosition = $c;
            }
        }

        return [
            'positions' => array_map(static fn (string $c, array $p): array => ['code' => $c, 'points' => round($p['points'], 2), 'average' => $average[$c] === null ? null : round($average[$c], 1),
                'manager_average' => isset($all[$c]) ? round($all[$c], 1) : null, 'specialization' => round($p['specialization'], 2), 'gameweeks' => $p['gameweeks']], array_keys($positions), $positions),
            'best_position' => $bestPosition, 'best_pick' => $best, 'best_transfer' => $this->bestTransfer($clubSeasonId, $byPlayer),
            'specialization_points' => round($spec, 2),
            'realized_profit' => Money::payload((int) $this->db->fetch("SELECT COALESCE(SUM(realized_profit), 0) s FROM fantasy_transfers WHERE club_season_id = ? AND status = 'CONFIRMED'", [$clubSeasonId])['s']),
            'position_changes' => $this->changes($clubSeasonId),
            'boards' => array_map(static fn (array $r): array => ['code' => (string) $r['scope_key'], 'name' => self::BOARDS[$r['scope_key']] ?? (string) $r['scope_key'], 'rank' => (int) $r['leaderboard_rank'], 'points' => (float) $r['points']],
                $this->db->fetchAll("SELECT scope_key, leaderboard_rank, points FROM fantasy_leaderboards WHERE club_season_id = ? AND scope = 'POSITION' ORDER BY leaderboard_rank, scope_key", [$clubSeasonId])),
        ];
    }

    /** Nákup, po kterém hráč přinesl týmu nejvíc bodů do dalšího prodeje (bez prvního týmu). @param array<int, array<int, float>> $byPlayer @return array<string, mixed>|null */
    private function bestTransfer(int $clubSeasonId, array $byPlayer): ?array
    {
        $rows = $this->db->fetchAll(
            "SELECT t.*, g.sequence, p.display_name bought, s.display_name sold FROM fantasy_transfers t JOIN fantasy_gameweeks g ON g.id = t.gameweek_id LEFT JOIN pro_players p ON p.id = t.bought_player_id LEFT JOIN pro_players s ON s.id = t.sold_player_id
             WHERE t.club_season_id = ? AND t.status = 'CONFIRMED' ORDER BY t.id", [$clubSeasonId]
        );
        $best = null;
        foreach ($rows as $i => $t) {
            if ($t['kind'] === 'INITIAL' || $t['bought_player_id'] === null) {
                continue;
            }
            $until = PHP_INT_MAX;
            foreach (array_slice($rows, $i + 1) as $later) {
                if ((int) $later['sold_player_id'] === (int) $t['bought_player_id']) {
                    $until = (int) $later['sequence'];
                    break;
                }
            }
            $points = -(float) $t['penalty_points'];
            $rounds = 0;
            foreach ($byPlayer[(int) $t['bought_player_id']] ?? [] as $seq => $v) {
                if ($seq >= (int) $t['sequence'] && $seq < $until) {
                    $points += $v;
                    $rounds++;
                }
            }
            if ($rounds > 0 && ($best === null || $points > $best['points'])) {
                $best = ['player' => ['id' => (int) $t['bought_player_id'], 'name' => (string) $t['bought']], 'sold' => $t['sold'], 'points' => round($points, 2), 'gameweeks' => $rounds, 'price' => Money::payload((int) $t['bought_price']), 'sequence' => (int) $t['sequence']];
            }
        }

        return $best;
    }

    /** @return list<array<string, mixed>> posledních 20 změn pozice (bez nákupů a prodejů) */
    private function changes(int $clubSeasonId): array
    {
        return array_map(static fn (array $r): array => ['player' => ['id' => (int) $r['player_id'], 'name' => (string) $r['display_name']], 'from' => Positions::code($r['from_position_id']), 'to' => Positions::code($r['to_position_id']),
            'sequence' => $r['sequence'] === null ? null : (int) $r['sequence'], 'at' => str_replace(' ', 'T', (string) $r['created_at']) . 'Z'], $this->db->fetchAll(
                "SELECT h.*, p.display_name, g.sequence FROM fantasy_position_change_history h JOIN pro_players p ON p.id = h.player_id LEFT JOIN fantasy_gameweeks g ON g.id = h.gameweek_id
                 WHERE h.club_season_id = ? AND h.reason = 'SWITCH' ORDER BY h.id DESC LIMIT 20", [$clubSeasonId]
            ));
    }
}
