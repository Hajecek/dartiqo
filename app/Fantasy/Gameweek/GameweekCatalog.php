<?php

declare(strict_types=1);

namespace App\Fantasy\Gameweek;

use App\Core\Database;
use App\Fantasy\Pro\PlayerPhoto;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;
use App\Fantasy\Tactical\Positions;
use App\Fantasy\Tactical\TacticalMarket;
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
            'data_verification' => (string) $g['data_verification'], 'mode' => $g['lineup_template'] === Positions::MODE ? Positions::MODE : Positions::CLASSIC,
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
        $tactical = $g['lineup_template'] === Positions::MODE ? (new TacticalMarket($this->db))->cards($seasonId, $gwId) : [];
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

        return ['gameweek' => self::payload($g), 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'players' => array_map(function (array $r) use ($clubSeason, $rotation, $g, $entries, $tactical): array {
            $p = (int) $r['player_id'];
            $rot = $clubSeason === null || $rotation === null ? null : $this->rotation->status((int) $clubSeason['season_id'], (int) $clubSeason['club_id'], $p, (int) $g['sequence'], $rotation);

            return [
                'player_id' => $p, 'name' => (string) $r['display_name'], 'photo' => PlayerPhoto::payload($r), 'country' => $r['country_code'], 'category' => (string) $r['category_code'],
                'price' => Money::payload((int) $r['price']), 'entry_status' => $rot !== null && $rot['blocked'] && $r['entry_status'] === 'CONFIRMED' ? 'ROTATION_LOCKED' : (string) $r['entry_status'],
                'events' => ['entered' => (int) $r['events_entered'], 'total' => (int) $r['events_total']], 'tournaments' => $entries[$p] ?? [],
                'points' => $r['points'] === null ? null : (float) $r['points'], 'selected_by' => (int) $r['selected_by'], 'rotation' => $rot,
            ] + (isset($tactical[$p]) ? ['tactical' => TacticalMarket::public($tactical[$p])] : []);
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
                        'player_id' => (int) $p['player_id'], 'name' => (string) $p['display_name'], 'photo' => PlayerPhoto::payload($p), 'slot' => (string) $p['slot_code'], 'position' => Positions::code($p['position_id']), 'category' => (string) $p['category_code'],
                        'role' => $p['role_code'], 'is_captain' => (bool) $p['is_captain'], 'is_vice_captain' => (bool) $p['is_vice_captain'], 'is_temporary' => (bool) $p['is_temporary'],
                        'played' => $p['played'] === null ? null : (bool) $p['played'], 'points' => $p['points'] === null ? null : (float) $p['points'],
                        'breakdown' => json_decode((string) ($p['breakdown_json'] ?? 'null'), true),
                    ], $this->db->fetchAll('SELECT lp.*, pl.display_name, ' . PlayerPhoto::columns('pl') . ' FROM fantasy_gameweek_lineup_players lp JOIN pro_players pl ON pl.id = lp.player_id WHERE lp.lineup_id = ? ORDER BY lp.id', [(int) $l['id']])),
                ];
            }
        }

        if ($mine !== null && $g['lineup_template'] === Positions::MODE) {
            $matches = $this->lineupMatches($gwId, array_column($mine['players'], 'position', 'player_id'));
            $mine['players'] = array_map(static fn (array $p): array => $p + ['matches' => $matches[$p['player_id']] ?? []], $mine['players']);
            $mine['updated_at'] = $this->db->fetch('SELECT MAX(computed_at) t FROM fantasy_player_gameweek_position_points WHERE gameweek_id = ?', [$gwId])['t'] ?? null;
        }

        return ['gameweek' => self::payload($g), 'top_players' => $top, 'my_lineup' => $mine];
    }

    /**
     * Všechny dohrané zápasy turnajů kola po kolech turnaje od prvního, se statistikami obou hráčů. Co zdroj neuvádí, je null.
     *
     * @return array<string, mixed>
     */
    public function matches(int $seasonId, int $gwId): array
    {
        $g = $this->db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ? AND season_id = ?', [$gwId, $seasonId]) ?? throw FantasyException::notFound('Herní kolo neexistuje.');
        $stats = [];
        foreach ($this->db->fetchAll('SELECT s.* FROM pro_match_statistics s JOIN pro_matches m ON m.id = s.match_id JOIN fantasy_gameweek_tournaments gt ON gt.tournament_id = m.tournament_id WHERE gt.gameweek_id = ?', [$gwId]) as $s) {
            $stats[(int) $s['match_id']][(int) $s['player_id']] = $s;
        }
        $players = $tournaments = [];
        foreach ($this->db->fetchAll("SELECT m.*, t.name tournament, d.name source, a.display_name a_name, a.country_code a_country, a.photo_url a_url, a.photo_credit a_credit, a.photo_license a_license,
                b.display_name b_name, b.country_code b_country, b.photo_url b_url, b.photo_credit b_credit, b.photo_license b_license
            FROM pro_matches m JOIN fantasy_gameweek_tournaments gt ON gt.tournament_id = m.tournament_id AND gt.gameweek_id = ? JOIN pro_tournaments t ON t.id = m.tournament_id
            JOIN pro_data_sources d ON d.id = m.source_id JOIN pro_players a ON a.id = m.player_a_id JOIN pro_players b ON b.id = m.player_b_id
            WHERE m.status = 'FINISHED' AND m.verification_status <> 'REJECTED' ORDER BY t.start_date, t.id, m.id", [$gwId]) as $m) {
            $unit = $m['format'] === 'SETS' ? 'sets' : 'legs';
            $row = ['id' => (int) $m['id'], 'date' => $m['finished_at'] === null ? null : substr((string) $m['finished_at'], 0, 10), 'format' => (string) $m['format'], 'result_type' => $m['result_type'],
                'winner' => $m['winner'] === null ? null : ($m['winner'] === 'PLAYER_A' ? 'A' : 'B'), 'verified' => $m['verification_status'] === 'VERIFIED', 'source' => (string) $m['source']];
            foreach (['a', 'b'] as $x) {
                $id = (int) $m["player_{$x}_id"];
                $players[$id] ??= ['id' => $id, 'name' => (string) $m["{$x}_name"], 'country' => $m["{$x}_country"],
                    'photo' => PlayerPhoto::payload(['photo_url' => $m["{$x}_url"], 'photo_credit' => $m["{$x}_credit"], 'photo_license' => $m["{$x}_license"]])];
                $s = $stats[(int) $m['id']][$id] ?? [];
                $num = static fn (string $c): int|float|null => ($s[$c] ?? null) === null ? null : $s[$c] + 0;
                $row[$x] = ['player_id' => $id, 'score' => $m["{$unit}_{$x}"] === null ? null : (int) $m["{$unit}_{$x}"], 'average' => $num('average'), 'maximums_180' => $num('maximums_180'),
                    'checkouts_100_plus' => $num('checkouts_100_169') === null || $num('checkouts_170') === null ? null : $num('checkouts_100_169') + $num('checkouts_170'),
                    'highest_checkout' => $num('highest_checkout'), 'checkout_pct' => $num('checkout_pct'), 'nine_darters' => $num('nine_darters')];
            }
            $tournaments[(int) $m['tournament_id']] ??= ['id' => (int) $m['tournament_id'], 'name' => (string) $m['tournament'], 'rounds' => []];
            $round = &$tournaments[(int) $m['tournament_id']]['rounds'][(string) $m['round_code']];
            $round ??= ['code' => (string) $m['round_code'], 'order' => (int) $m['round_order'], 'first' => $row['date'], 'matches' => []];
            $round['first'] = min($round['first'] ?? $row['date'], $row['date'] ?? $round['first']);
            $round['matches'][] = $row;
            unset($round);
        }

        return ['gameweek' => self::payload($g), 'players' => array_values($players), 'tournaments' => array_values(array_map(static function (array $t): array {
            // Turnaje s předkoly číslují kola znovu od začátku, proto rozhoduje nejdřív den
            usort($t['rounds'], static fn (array $a, array $b): int => [$a['first'], $a['order']] <=> [$b['first'], $b['order']]);
            $main = array_search('ROUND_1', array_column($t['rounds'], 'code'), true);
            foreach ($t['rounds'] as $i => &$r) {
                $r['code'] = $main !== false && $i < $main && str_starts_with($r['code'], 'LAST_') ? 'PRELIM_' . ($i + 1) : $r['code'];
                unset($r['order'], $r['first']);
            }

            return $t;
        }, $tournaments))];
    }

    /**
     * Zápasy hráčů sestavy v turnajích kola s body na jejich pozici (průběh kola).
     *
     * @param array<int, string|null> $positions hráč => pozice
     * @return array<int, list<array<string, mixed>>>
     */
    private function lineupMatches(int $gwId, array $positions): array
    {
        if ($positions === []) {
            return [];
        }
        $out = [];
        $in = implode(',', array_map('intval', array_keys($positions)));
        $points = [];
        foreach ($this->db->fetchAll("SELECT match_id, player_id, position_id, points FROM fantasy_player_match_position_points WHERE gameweek_id = ? AND player_id IN ($in)", [$gwId]) as $r) {
            $points[(int) $r['match_id']][(int) $r['player_id']][(string) Positions::code($r['position_id'])] = (float) $r['points'];
        }
        foreach ($this->db->fetchAll(
            "SELECT m.*, t.name tournament, a.display_name a_name, b.display_name b_name FROM pro_matches m JOIN fantasy_gameweek_tournaments gt ON gt.tournament_id = m.tournament_id AND gt.gameweek_id = ? JOIN pro_tournaments t ON t.id = m.tournament_id
             JOIN pro_players a ON a.id = m.player_a_id LEFT JOIN pro_players b ON b.id = m.player_b_id WHERE (m.player_a_id IN ($in) OR m.player_b_id IN ($in)) AND m.status <> 'CANCELLED' ORDER BY COALESCE(m.finished_at, m.scheduled_at), m.round_order, m.id", [$gwId]
        ) as $m) {
            foreach (['a' => 'b', 'b' => 'a'] as $me => $other) {
                $p = (int) $m["player_{$me}_id"];
                if (!array_key_exists($p, $positions)) {
                    continue;
                }
                $unit = $m['format'] === 'SETS' ? 'sets' : 'legs';
                $out[$p][] = ['id' => (int) $m['id'], 'tournament' => (string) $m['tournament'], 'round' => (string) $m['round_code'], 'opponent' => $m[$other . '_name'], 'status' => (string) $m['status'], 'result_type' => $m['result_type'],
                    'won' => $m['winner'] === null ? null : $m['winner'] === 'PLAYER_' . strtoupper($me), 'score' => $m["{$unit}_{$me}"] === null ? null : $m["{$unit}_{$me}"] . ':' . $m["{$unit}_{$other}"],
                    'verification' => (string) $m['verification_status'], 'scheduled_at' => $m['scheduled_at'], 'points' => $points[(int) $m['id']][$p][(string) $positions[$p]] ?? null];
            }
        }

        return $out;
    }

    /**
     * Body všech pěti pozic hráčů kola + matice platná pro kolo, stav ověření a čas výpočtu.
     *
     * @return array<string, mixed>
     */
    public function positionPoints(int $seasonId, int $gwId): array
    {
        $g = $this->db->fetch("SELECT * FROM fantasy_gameweeks WHERE id = ? AND season_id = ? AND status <> 'DRAFT'", [$gwId, $seasonId]) ?? throw FantasyException::notFound('Herní kolo neexistuje.');
        if ($g['lineup_template'] !== Positions::MODE) {
            throw FantasyException::conflict('NOT_TACTICAL_FIVE', 'Kolo nehraje režim Tactical Five.');
        }
        $rules = (array) json_decode((string) $this->db->fetch('SELECT rules_json FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [$gwId])['rules_json'], true);
        $players = [];
        foreach ($this->db->fetchAll(
            'SELECT pp.*, p.display_name, pg.matches_played, pg.data_status FROM fantasy_player_gameweek_position_points pp JOIN pro_players p ON p.id = pp.player_id
             JOIN fantasy_player_gameweek_points pg ON pg.gameweek_id = pp.gameweek_id AND pg.player_id = pp.player_id WHERE pp.gameweek_id = ? ORDER BY pp.base_points DESC, pp.player_id, pp.position_id', [$gwId]
        ) as $r) {
            $id = (int) $r['player_id'];
            $players[$id] ??= ['player_id' => $id, 'name' => (string) $r['display_name'], 'matches_played' => (int) $r['matches_played'], 'base_points' => (float) $r['base_points'], 'data_status' => (string) $r['data_status'], 'positions' => []];
            $players[$id]['positions'][(string) Positions::code($r['position_id'])] = ['points' => (float) $r['points'], 'specialization' => round((float) $r['points'] - (float) $r['base_points'], 2),
                'events' => json_decode((string) $r['events_json'], true), 'fallback' => (bool) $r['is_fallback']];
        }

        return ['gameweek' => self::payload($g), 'scoring' => (new \App\Fantasy\Tactical\PositionScoring((array) $rules['position_scoring']))->payload(), 'players' => array_values($players),
            'updated_at' => $this->db->fetch('SELECT MAX(computed_at) t FROM fantasy_player_gameweek_position_points WHERE gameweek_id = ?', [$gwId])['t'] ?? null];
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
