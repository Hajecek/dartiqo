<?php

declare(strict_types=1);

namespace App\Fantasy\Gameweek;

use App\Core\Database;
use App\Fantasy\Pro\PlayerPhoto;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;
use App\Fantasy\Team\RotationEngine;

/** Čtení herních kol pro API (seznam, detail, trh kola, výsledky klubu a historie). */
final class GameweekCatalog
{
    public function __construct(private readonly Database $db, private readonly RotationEngine $rotation)
    {
    }

    /** @return array<string, mixed> */
    public static function payload(array $g): array
    {
        return [
            'id' => (int) $g['id'], 'sequence' => (int) $g['sequence'], 'name' => (string) $g['name'], 'status' => (string) $g['status'],
            'competition' => (string) $g['competition'], 'starts_at' => $g['starts_at'], 'ends_at' => $g['ends_at'], 'deadline_at' => $g['deadline_at'],
            'month' => $g['month_key'], 'scoring_profile' => (string) $g['scoring_profile'], 'tournament_multiplier' => (float) $g['tournament_multiplier'],
            'data_verification' => (string) $g['data_verification'],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function list(int $seasonId): array
    {
        $tournaments = [];
        foreach ($this->db->fetchAll(
            "SELECT gt.gameweek_id, t.id, t.name, t.category, t.start_date, t.end_date, t.venue, t.status FROM fantasy_gameweek_tournaments gt
             JOIN pro_tournaments t ON t.id = gt.tournament_id JOIN fantasy_gameweeks g ON g.id = gt.gameweek_id WHERE g.season_id = ? AND g.competition = 'MAIN' ORDER BY t.start_date", [$seasonId]
        ) as $t) {
            $tournaments[(int) $t['gameweek_id']][] = ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'category' => (string) $t['category'],
                'start_date' => $t['start_date'], 'end_date' => $t['end_date'], 'venue' => $t['venue'], 'status' => (string) $t['status']];
        }

        return array_map(fn (array $g): array => self::payload($g) + ['tournaments' => $tournaments[(int) $g['id']] ?? []],
            $this->db->fetchAll("SELECT * FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status <> 'DRAFT' ORDER BY sequence", [$seasonId]));
    }

    /** @return array<string, mixed> */
    public function find(int $seasonId, int $id): array
    {
        $g = $this->db->fetch("SELECT * FROM fantasy_gameweeks WHERE id = ? AND season_id = ? AND status <> 'DRAFT'", [$id, $seasonId]) ?? throw FantasyException::notFound('Herní kolo neexistuje.');
        foreach ($this->list($seasonId) as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        return self::payload($g);
    }

    /**
     * Trh kola: zafixovaná cena a kategorie, účast po turnajích a (pro klub) rotace.
     *
     * @param array<string, mixed> $q category, status, q, sort (price_desc|price_asc|points|name), page, per_page
     * @return array<string, mixed>
     */
    public function players(int $seasonId, int $gwId, array $q, ?array $clubSeason): array
    {
        $g = $this->db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ? AND season_id = ?', [$gwId, $seasonId]) ?? throw FantasyException::notFound('Herní kolo neexistuje.');
        $where = ['gp.gameweek_id = ?'];
        $params = [$gwId];
        if (!empty($q['category'])) {
            $where[] = 'gp.category_code = ?';
            $params[] = strtoupper((string) $q['category']);
        }
        if (!empty($q['status'])) {
            $where[] = 'gp.entry_status = ?';
            $params[] = strtoupper((string) $q['status']);
        }
        if (!empty($q['q'])) {
            $where[] = 'p.display_name LIKE ?';
            $params[] = '%' . mb_substr((string) $q['q'], 0, 40) . '%';
        }
        $order = match ((string) ($q['sort'] ?? 'price_desc')) {
            'price_asc' => 'gp.price ASC', 'points' => 'points DESC', 'name' => 'p.display_name ASC', default => 'gp.price DESC',
        };
        $perPage = max(1, min(100, (int) ($q['per_page'] ?? 50)));
        $page = max(1, (int) ($q['page'] ?? 1));
        $total = (int) ($this->db->fetch('SELECT COUNT(*) c FROM fantasy_gameweek_players gp JOIN pro_players p ON p.id = gp.player_id WHERE ' . implode(' AND ', $where), $params)['c'] ?? 0);
        $rows = $this->db->fetchAll(
            'SELECT gp.*, p.display_name, p.country_code, ' . PlayerPhoto::columns('p') . ', COALESCE(pg.normalized_points, NULL) points,
                    (SELECT COUNT(*) FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE l.gameweek_id = gp.gameweek_id AND lp.player_id = gp.player_id AND l.status <> \'VOID\') selected_by
             FROM fantasy_gameweek_players gp JOIN pro_players p ON p.id = gp.player_id
             LEFT JOIN fantasy_player_gameweek_points pg ON pg.gameweek_id = gp.gameweek_id AND pg.player_id = gp.player_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $order . ', p.display_name LIMIT ? OFFSET ?', [...$params, $perPage, ($page - 1) * $perPage]
        );
        $rule = $this->db->fetch('SELECT rules_json FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [$gwId]);
        $rotation = $rule === null ? null : ((array) json_decode((string) $rule['rules_json'], true))['rotation'] ?? null;
        $entries = [];
        $ids = array_map(static fn (array $r): int => (int) $r['player_id'], $rows);
        if ($ids !== []) {
            foreach ($this->db->fetchAll(
                'SELECT e.player_id, t.id, t.name, e.status FROM pro_tournament_entries e JOIN fantasy_gameweek_tournaments gt ON gt.tournament_id = e.tournament_id JOIN pro_tournaments t ON t.id = e.tournament_id
                 WHERE gt.gameweek_id = ? AND e.player_id IN (' . implode(',', $ids) . ')', [$gwId]
            ) as $e) {
                $entries[(int) $e['player_id']][] = ['tournament_id' => (int) $e['id'], 'tournament' => (string) $e['name'], 'status' => (string) $e['status']];
            }
        }

        return ['gameweek' => self::payload($g), 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'players' => array_map(function (array $r) use ($clubSeason, $rotation, $g, $entries): array {
            $p = (int) $r['player_id'];
            $rot = $clubSeason === null || $rotation === null ? null : $this->rotation->status((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], $p, (int) $g['sequence'], $rotation);

            return [
                'player_id' => $p, 'name' => (string) $r['display_name'], 'photo' => PlayerPhoto::payload($r), 'country' => $r['country_code'], 'category' => (string) $r['category_code'],
                'price' => Money::payload((int) $r['price']), 'entry_status' => $rot !== null && $rot['blocked'] && $r['entry_status'] === 'CONFIRMED' ? 'ROTATION_LOCKED' : (string) $r['entry_status'],
                'events' => ['entered' => (int) $r['events_entered'], 'total' => (int) $r['events_total']], 'tournaments' => $entries[$p] ?? [],
                'points' => $r['points'] === null ? null : (float) $r['points'], 'selected_by' => (int) $r['selected_by'], 'rotation' => $rot,
            ];
        }, $rows)];
    }

    /**
     * Výsledky kola: moje sestava po hráčích (rozpad bodů) a pořadí. Body hráčů jsou veřejné, sestavy jen vlastní.
     *
     * @return array<string, mixed>
     */
    public function results(int $seasonId, int $gwId, ?array $clubSeason): array
    {
        $g = $this->db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ? AND season_id = ?', [$gwId, $seasonId]) ?? throw FantasyException::notFound('Herní kolo neexistuje.');
        $top = array_map(static fn (array $r): array => ['player_id' => (int) $r['player_id'], 'name' => (string) $r['display_name'], 'points' => (float) $r['normalized_points'],
            'matches_played' => (int) $r['matches_played'], 'data_status' => (string) $r['data_status']], $this->db->fetchAll(
                'SELECT pg.*, p.display_name FROM fantasy_player_gameweek_points pg JOIN pro_players p ON p.id = pg.player_id WHERE pg.gameweek_id = ? ORDER BY pg.normalized_points DESC LIMIT 20', [$gwId]
            ));
        $mine = null;
        if ($clubSeason !== null) {
            $l = $this->db->fetch('SELECT l.*, p.total_points, p.players_points, p.transfer_penalty, p.gameweek_rank, p.percentile, p.status points_status
                FROM fantasy_gameweek_lineups l LEFT JOIN fantasy_club_gameweek_points p ON p.lineup_id = l.id WHERE l.gameweek_id = ? AND l.club_season_id = ?', [$gwId, (int) $clubSeason['id']]);
            if ($l !== null) {
                $participants = (int) ($this->db->fetch('SELECT COUNT(*) c FROM fantasy_club_gameweek_points p JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id WHERE p.gameweek_id = ? AND l.is_valid = 1', [$gwId])['c'] ?? 0);
                $reward = $this->db->fetch('SELECT band, granted_amount FROM fantasy_budget_rewards WHERE club_season_id = ? AND gameweek_id = ?', [(int) $clubSeason['id'], $gwId]);
                $mine = [
                    'status' => (string) $l['status'], 'valid' => (bool) $l['is_valid'], 'invalid_reason' => $l['invalid_reason'], 'chip' => $l['chip_code'],
                    'total_points' => $l['total_points'] === null ? null : (float) $l['total_points'], 'players_points' => $l['players_points'] === null ? null : (float) $l['players_points'],
                    'transfer_penalty' => (float) $l['transfer_penalty'], 'rank' => $l['gameweek_rank'] === null ? null : (int) $l['gameweek_rank'], 'participants' => $participants,
                    'percentile' => $l['percentile'] === null ? null : (float) $l['percentile'], 'points_status' => $l['points_status'],
                    'effective_captain_player_id' => $l['effective_captain_player_id'] === null ? null : (int) $l['effective_captain_player_id'],
                    'reward' => $reward === null ? null : ['band' => (string) $reward['band'], 'amount' => Money::payload((int) $reward['granted_amount'])],
                    'players' => array_map(static fn (array $p): array => [
                        'player_id' => (int) $p['player_id'], 'name' => (string) $p['display_name'], 'photo' => PlayerPhoto::payload($p), 'slot' => (string) $p['slot_code'], 'category' => (string) $p['category_code'],
                        'role' => $p['role_code'], 'is_captain' => (bool) $p['is_captain'], 'is_vice_captain' => (bool) $p['is_vice_captain'], 'is_temporary' => (bool) $p['is_temporary'],
                        'played' => $p['played'] === null ? null : (bool) $p['played'], 'points' => $p['points'] === null ? null : (float) $p['points'],
                        'breakdown' => json_decode((string) ($p['breakdown_json'] ?? 'null'), true),
                    ], $this->db->fetchAll('SELECT lp.*, pl.display_name, ' . PlayerPhoto::columns('pl') . ' FROM fantasy_gameweek_lineup_players lp JOIN pro_players pl ON pl.id = lp.player_id WHERE lp.lineup_id = ? ORDER BY lp.id', [(int) $l['id']])),
                ];
            }
        }

        return ['gameweek' => self::payload($g), 'top_players' => $top, 'my_lineup' => $mine];
    }

    /** @return list<array<string, mixed>> historie klubu po kolech */
    public function clubHistory(int $clubSeasonId): array
    {
        return array_map(static fn (array $r): array => [
            'gameweek_id' => (int) $r['gameweek_id'], 'sequence' => (int) $r['sequence'], 'name' => (string) $r['name'], 'points' => (float) $r['total_points'],
            'rank' => $r['gameweek_rank'] === null ? null : (int) $r['gameweek_rank'], 'percentile' => $r['percentile'] === null ? null : (float) $r['percentile'],
            'status' => (string) $r['status'], 'chip' => $r['chip_code'], 'paid_transfers' => (int) $r['paid_transfers'],
            'reward' => $r['granted_amount'] === null ? null : Money::payload((int) $r['granted_amount']),
        ], $this->db->fetchAll(
            'SELECT p.*, g.sequence, g.name, l.chip_code, br.granted_amount FROM fantasy_club_gameweek_points p JOIN fantasy_gameweeks g ON g.id = p.gameweek_id
             JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id LEFT JOIN fantasy_budget_rewards br ON br.club_season_id = p.club_season_id AND br.gameweek_id = p.gameweek_id
             WHERE p.club_season_id = ? ORDER BY g.sequence DESC', [$clubSeasonId]
        ));
    }

    /** @return array<string, mixed>|null nejbližší kolo pro dashboard */
    public function next(int $seasonId): ?array
    {
        $g = $this->db->fetch("SELECT * FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status IN ('UPCOMING', 'OPEN', 'LOCKED', 'IN_PROGRESS', 'VERIFYING') ORDER BY sequence LIMIT 1", [$seasonId]);

        return $g === null ? null : self::payload($g);
    }
}
