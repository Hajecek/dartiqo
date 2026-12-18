<?php

declare(strict_types=1);

namespace App\Fantasy\Pro;

use App\Core\Database;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;
use App\Fantasy\Team\RotationEngine;

/**
 * Fantasy Scout a Player Intelligence (fáze 9, kap. 21). Všechny údaje a indikátory počítá backend
 * z ověřených dat a uzamčených sestav; chybějící data = žádný indikátor (nic se nedomýšlí).
 */
final class Scout
{
    public const INDICATORS = [
        'RISING_STAR' => 'Rising Star', 'BEST_VALUE' => 'Best Value', 'HIDDEN_GEM' => 'Hidden Gem', 'IN_FORM' => 'In Form', 'PRICE_DROP' => 'Price Drop',
        'MOST_SELECTED' => 'Most Selected', 'DIFFERENTIAL' => 'Differential Pick', 'ROTATION_LOCKED' => 'Rotation Locked', 'DOUBTFUL' => 'Doubtful',
    ];
    private const SORTS = ['points', 'form', 'value', 'ownership', 'price', 'name'];

    public function __construct(private readonly Database $db, private readonly RotationEngine $rotation)
    {
    }

    /**
     * Přehled hráčů s indikátory. Filtry: indicator, category, q, sort, page, per_page.
     *
     * @param array<string, mixed> $f
     * @param array<string, mixed>|null $clubSeason pro rotaci (vlastní klub)
     * @return array<string, mixed>
     */
    public function list(int $seasonId, array $f, ?array $clubSeason): array
    {
        $all = $this->intelligence($seasonId, $clubSeason);
        $indicator = strtoupper((string) ($f['indicator'] ?? ''));
        $category = strtoupper((string) ($f['category'] ?? ''));
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $rows = array_values(array_filter($all['players'], static fn (array $p): bool => ($indicator === '' || in_array($indicator, $p['indicators'], true))
            && ($category === '' || $p['category'] === $category) && ($q === '' || str_contains(mb_strtolower($p['name']), $q))));
        $sort = in_array($f['sort'] ?? '', self::SORTS, true) ? (string) $f['sort'] : 'points';
        usort($rows, static fn (array $a, array $b): int => match ($sort) {
            'name' => strcmp($a['name'], $b['name']),
            'form' => [$b['form'] ?? -999, $a['id']] <=> [$a['form'] ?? -999, $b['id']],
            'value' => [$b['points_per_million'] ?? -1, $a['id']] <=> [$a['points_per_million'] ?? -1, $b['id']],
            'ownership' => [$b['ownership_pct'] ?? -1, $a['id']] <=> [$a['ownership_pct'] ?? -1, $b['id']],
            'price' => [$b['price']['amount'], $a['id']] <=> [$a['price']['amount'], $b['id']],
            default => [$b['season_points'], $a['id']] <=> [$a['season_points'], $b['id']],
        });
        $perPage = max(1, min(50, (int) ($f['per_page'] ?? 25)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $items = array_slice($rows, ($page - 1) * $perPage, $perPage);
        foreach ($items as &$p) {
            $p['last_results'] = $this->lastResults($p['id'], 5);
        }
        unset($p);
        $counts = [];
        foreach (array_keys(self::INDICATORS) as $code) {
            $counts[$code] = count(array_filter($all['players'], static fn (array $p): bool => in_array($code, $p['indicators'], true)));
        }

        return ['items' => $items, 'page' => $page, 'per_page' => $perPage, 'total' => count($rows), 'next_gameweek' => $all['next_gameweek'],
            'indicators' => array_map(static fn (string $c, string $n): array => ['code' => $c, 'name' => $n, 'count' => $counts[$c]], array_keys(self::INDICATORS), self::INDICATORS)];
    }

    /** Detail hráče pro Scout. @return array<string, mixed> */
    public function detail(int $seasonId, int $playerId, ?array $clubSeason, PlayerMarket $market): array
    {
        $card = $market->detail($seasonId, $playerId);
        $intel = $this->intelligence($seasonId, $clubSeason)['players'];
        $me = null;
        foreach ($intel as $p) {
            if ($p['id'] === $playerId) {
                $me = $p;
                break;
            }
        }
        if ($me === null) {
            throw FantasyException::notFound('Hráč není v této sezóně na trhu.');
        }
        $stats = $this->db->fetch(
            "SELECT COUNT(*) matches, SUM(m.winner = IF(m.player_a_id = ?, 'PLAYER_A', 'PLAYER_B')) wins, AVG(s.average) avg, SUM(s.maximums_180) m180,
                    SUM(s.checkouts_100_169) co100, SUM(s.checkouts_170) co170, MAX(s.highest_checkout) hco, AVG(s.checkout_pct) copct, COUNT(s.id) with_stats
             FROM pro_matches m LEFT JOIN pro_match_statistics s ON s.match_id = m.id AND s.player_id = ? AND s.verification_status = 'VERIFIED'
             WHERE (m.player_a_id = ? OR m.player_b_id = ?) AND m.status = 'FINISHED' AND m.result_type IN ('PLAYED', 'RETIREMENT') AND m.verification_status = 'VERIFIED'",
            [$playerId, $playerId, $playerId, $playerId]
        );
        $matches = (int) $stats['matches'];
        $withStats = (int) $stats['with_stats'];
        $points = array_map(static fn (array $r): array => ['gameweek_id' => (int) $r['id'], 'sequence' => (int) $r['sequence'], 'name' => (string) $r['name'],
            'points' => (float) $r['normalized_points'], 'matches' => (int) $r['matches_played']], $this->db->fetchAll(
            "SELECT g.id, g.sequence, g.name, pg.normalized_points, pg.matches_played FROM fantasy_player_gameweek_points pg JOIN fantasy_gameweeks g ON g.id = pg.gameweek_id
             WHERE g.season_id = ? AND g.competition = 'MAIN' AND pg.player_id = ? ORDER BY g.sequence", [$seasonId, $playerId]
        ));
        $upcoming = array_map(static fn (array $r): array => ['tournament_id' => (int) $r['id'], 'name' => (string) $r['name'], 'start_date' => $r['start_date'], 'entry' => $r['entry']],
            $this->db->fetchAll(
                "SELECT t.id, t.name, t.start_date, COALESCE(e.status, 'UNCONFIRMED') entry FROM pro_tournaments t
                 LEFT JOIN pro_tournament_entries e ON e.tournament_id = t.id AND e.player_id = ?
                 WHERE t.start_date >= CURDATE() AND t.verification_status = 'VERIFIED' AND t.fantasy_eligible = 1 ORDER BY t.start_date LIMIT 5", [$playerId]
            ));
        $m180 = $withStats > 0 ? (int) $stats['m180'] / $withStats : null;
        $co = $withStats > 0 ? ((int) $stats['co100'] + (int) $stats['co170']) / $withStats : null;
        $avg = $stats['avg'] === null ? null : (float) $stats['avg'];
        $mode = ((array) json_decode((string) ($this->db->fetch('SELECT rules_json FROM fantasy_seasons WHERE id = ?', [$seasonId])['rules_json'] ?? '{}'), true))['game_mode'] ?? 'CLASSIC';
        $role = $mode === \App\Fantasy\Tactical\Positions::MODE ? null : match (true) {
            $withStats < 3 => ['code' => 'MATCH_WINNER', 'reason' => 'Málo ověřených statistik – role za vyhrané zápasy funguje vždy.'],
            $m180 !== null && $m180 >= 3.0 => ['code' => 'MAXIMUM_HUNTER', 'reason' => sprintf('%.1f× 180 na zápas.', $m180)],
            $co !== null && $co >= 1.5 => ['code' => 'FINISHER', 'reason' => sprintf('%.1f vysokých checkoutů na zápas.', $co)],
            $avg !== null && $avg >= 98 => ['code' => 'POWER_SCORER', 'reason' => sprintf('Průměr %.1f.', $avg)],
            default => ['code' => 'MATCH_WINNER', 'reason' => 'Nejstabilnější bonus za vyhrané zápasy.'],
        };

        return $card + $me + [
            'last_results' => $this->lastResults($playerId, 5),
            'points_history' => $points,
            'stats' => ['matches' => $matches, 'win_rate' => $matches > 0 ? round((int) $stats['wins'] / $matches * 100, 1) : null, 'average' => $avg === null ? null : round($avg, 2),
                'maximums_180' => $withStats > 0 ? (int) $stats['m180'] : null, 'checkouts_100_plus' => $withStats > 0 ? (int) $stats['co100'] + (int) $stats['co170'] : null,
                'highest_checkout' => $stats['hco'] === null ? null : (int) $stats['hco'], 'checkout_pct' => $stats['copct'] === null ? null : round((float) $stats['copct'], 1),
                'matches_with_stats' => $withStats],
            'upcoming' => $upcoming,
            'recommended_role' => $role,
        ];
    }

    /**
     * Souhrn všech hráčů sezóny: cena, změna, forma, body, vlastnictví, účast a rotace v příštím kole, indikátory.
     *
     * @return array{players: list<array<string, mixed>>, next_gameweek: array<string, mixed>|null}
     */
    private function intelligence(int $seasonId, ?array $clubSeason): array
    {
        $players = $this->db->fetchAll(
            "SELECT p.id, p.display_name, p.country_code, p.photo_url, pp.price, pp.category_code, ch.ranking_position
             FROM fantasy_player_prices pp JOIN pro_players p ON p.id = pp.player_id AND p.status = 'ACTIVE'
             LEFT JOIN fantasy_player_category_history ch ON ch.season_id = pp.season_id AND ch.player_id = pp.player_id AND ch.effective_to IS NULL
             WHERE pp.season_id = ?", [$seasonId]
        );
        $lastChange = $recent = [];
        foreach ($this->db->fetchAll('SELECT player_id, change_amount FROM fantasy_player_price_history WHERE season_id = ? ORDER BY id DESC', [$seasonId]) as $h) {
            $pid = (int) $h['player_id'];
            $lastChange[$pid] ??= (int) $h['change_amount'];
            if (count($recent[$pid] ?? []) < 3) {
                $recent[$pid][] = (int) $h['change_amount'];
            }
        }
        $form = [];
        foreach ($this->db->fetchAll(
            'SELECT pc.player_id, pc.form_score FROM fantasy_price_calculations pc JOIN (SELECT player_id, MAX(id) id FROM fantasy_price_calculations WHERE season_id = ? GROUP BY player_id) x ON x.id = pc.id', [$seasonId]
        ) as $r) {
            $form[(int) $r['player_id']] = (float) $r['form_score'];
        }
        $pts = $played = $lastPts = [];
        $lastGw = $this->db->fetch("SELECT id FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status = 'COMPLETED' ORDER BY sequence DESC LIMIT 1", [$seasonId]);
        foreach ($this->db->fetchAll(
            "SELECT pg.player_id, pg.gameweek_id, pg.normalized_points, pg.matches_played FROM fantasy_player_gameweek_points pg JOIN fantasy_gameweeks g ON g.id = pg.gameweek_id
             WHERE g.season_id = ? AND g.competition = 'MAIN' AND g.status = 'COMPLETED'", [$seasonId]
        ) as $r) {
            $pid = (int) $r['player_id'];
            $pts[$pid] = ($pts[$pid] ?? 0.0) + (float) $r['normalized_points'];
            $played[$pid] = ($played[$pid] ?? 0) + ((int) $r['matches_played'] > 0 ? 1 : 0);
            if ($lastGw !== null && (int) $r['gameweek_id'] === (int) $lastGw['id']) {
                $lastPts[$pid] = (float) $r['normalized_points'];
            }
        }
        // Vlastnictví: poslední uzamčené hlavní kolo, podíl platných sestav
        $own = [];
        $ownGw = $this->db->fetch("SELECT id FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status IN ('LOCKED', 'IN_PROGRESS', 'VERIFYING', 'COMPLETED') ORDER BY sequence DESC LIMIT 1", [$seasonId]);
        if ($ownGw !== null) {
            $valid = (int) $this->db->fetch('SELECT COUNT(*) c FROM fantasy_gameweek_lineups WHERE gameweek_id = ? AND is_valid = 1', [(int) $ownGw['id']])['c'];
            foreach ($valid === 0 ? [] : $this->db->fetchAll(
                'SELECT lp.player_id, COUNT(*) c FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id AND l.is_valid = 1 WHERE l.gameweek_id = ? GROUP BY lp.player_id', [(int) $ownGw['id']]
            ) as $r) {
                $own[(int) $r['player_id']] = round((int) $r['c'] / $valid * 100, 1);
            }
            if ($valid === 0) {
                $own = null;
            }
        } else {
            $own = null;
        }
        // Příští kolo: účast a rotace
        $next = $this->db->fetch("SELECT * FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status IN ('UPCOMING', 'OPEN') ORDER BY sequence LIMIT 1", [$seasonId]);
        // Účast: snapshot otevřeného kola, jinak ověřené přihlášky jeho turnajů; bez zveřejněné listiny se nic nehádá (null)
        $entry = $next === null ? [] : array_column($this->db->fetchAll('SELECT player_id, entry_status FROM fantasy_gameweek_players WHERE gameweek_id = ?', [(int) $next['id']]), 'entry_status', 'player_id');
        if ($next !== null && $entry === []) {
            foreach ($this->db->fetchAll(
                "SELECT e.player_id, e.status FROM pro_tournament_entries e JOIN fantasy_gameweek_tournaments gt ON gt.tournament_id = e.tournament_id
                 WHERE gt.gameweek_id = ? AND e.verification_status = 'VERIFIED'", [(int) $next['id']]
            ) as $e) {
                $entry[(int) $e['player_id']] = $e['status'] === 'CONFIRMED' ? 'CONFIRMED' : (string) $e['status'];
            }
        }
        $hasList = $entry !== [];
        $rule = null;
        if ($next !== null) {
            $rj = $this->db->fetch('SELECT rules_json FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [(int) $next['id']]);
            $sr = $rj === null ? (array) json_decode((string) $this->db->fetch('SELECT rules_json FROM fantasy_seasons WHERE id = ?', [$seasonId])['rules_json'], true) : (array) json_decode((string) $rj['rules_json'], true);
            $rule = ['max_uses' => (int) ($sr['rotation']['max_uses'] ?? 3), 'window' => (int) ($sr['rotation']['window'] ?? 10)];
        }
        // Body za £1M (aspoň 2 odehraná kola)
        $ppm = [];
        foreach ($players as $p) {
            $pid = (int) $p['id'];
            if (($played[$pid] ?? 0) >= 2) {
                $ppm[$pid] = round(($pts[$pid] ?? 0) / max(1.0, (int) $p['price'] / Money::MILLION), 2);
            }
        }
        $ppmSorted = array_values($ppm);
        rsort($ppmSorted);
        $bestValueMin = $ppmSorted === [] ? null : $ppmSorted[max(0, (int) ceil(count($ppmSorted) * 0.1) - 1)];
        $catMedian = [];
        foreach ($players as $p) {
            if (isset($ppm[(int) $p['id']])) {
                $catMedian[(string) $p['category_code']]['ppm'][] = $ppm[(int) $p['id']];
            }
            $catMedian[(string) $p['category_code']]['price'][] = (int) $p['price'];
        }
        $median = static function (array $v): float {
            sort($v);
            $n = count($v);

            return $n === 0 ? 0.0 : ($n % 2 ? (float) $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2);
        };
        $ownSorted = $own === null ? [] : array_values($own);
        rsort($ownSorted);
        $mostMin = $ownSorted === [] ? null : $ownSorted[min(9, count($ownSorted) - 1)];
        $lastSorted = array_values(array_filter($lastPts, static fn (float $v): bool => $v > 0));
        rsort($lastSorted);
        $diffMin = $lastSorted === [] ? null : $lastSorted[max(0, (int) ceil(count($lastSorted) * 0.25) - 1)];
        $out = [];
        foreach ($players as $p) {
            $pid = (int) $p['id'];
            $cat = (string) $p['category_code'];
            $ownership = $own === null ? null : ($own[$pid] ?? 0.0);
            $rot = $next !== null && $clubSeason !== null && $rule !== null ? $this->rotation->status($seasonId, (int) $clubSeason['club_id'], $pid, (int) $next['sequence'], $rule) : null;
            $ind = [];
            if (array_sum($recent[$pid] ?? []) >= 500_000 && ($form[$pid] ?? 0) > 0) {
                $ind[] = 'RISING_STAR';
            }
            if ($bestValueMin !== null && isset($ppm[$pid]) && $ppm[$pid] >= $bestValueMin && $ppm[$pid] > 0) {
                $ind[] = 'BEST_VALUE';
            }
            if ($ownership !== null && $ownership < 5 && isset($ppm[$pid]) && $ppm[$pid] >= $median($catMedian[$cat]['ppm'] ?? []) && $ppm[$pid] > 0 && (int) $p['price'] <= $median($catMedian[$cat]['price'])) {
                $ind[] = 'HIDDEN_GEM';
            }
            if (($form[$pid] ?? 0) >= 25) {
                $ind[] = 'IN_FORM';
            }
            if (($lastChange[$pid] ?? 0) < 0) {
                $ind[] = 'PRICE_DROP';
            }
            if ($mostMin !== null && $ownership !== null && $ownership > 0 && $ownership >= $mostMin) {
                $ind[] = 'MOST_SELECTED';
            }
            if ($diffMin !== null && $ownership !== null && $ownership < 10 && ($lastPts[$pid] ?? 0) >= $diffMin) {
                $ind[] = 'DIFFERENTIAL';
            }
            if ($rot !== null && $rot['blocked']) {
                $ind[] = 'ROTATION_LOCKED';
            }
            if ($hasList && in_array($entry[$pid] ?? 'UNCONFIRMED', ['UNCONFIRMED', 'WITHDRAWN'], true)) {
                $ind[] = 'DOUBTFUL';
            }
            $out[] = [
                'id' => $pid, 'name' => (string) $p['display_name'], 'country' => $p['country_code'], 'photo' => $p['photo_url'],
                'world_rank' => $p['ranking_position'] === null ? null : (int) $p['ranking_position'], 'category' => $cat,
                'price' => Money::payload((int) $p['price']), 'price_change' => isset($lastChange[$pid]) ? Money::payload($lastChange[$pid]) : null,
                'form' => $form[$pid] ?? null, 'season_points' => round($pts[$pid] ?? 0.0, 2), 'last_gameweek_points' => $lastPts[$pid] ?? null,
                'points_per_million' => $ppm[$pid] ?? null, 'ownership_pct' => $ownership,
                'next_gameweek_entry' => $next === null || !$hasList ? null : ($entry[$pid] ?? 'UNCONFIRMED'),
                'rotation' => $rot === null ? null : ['used' => $rot['used'], 'max' => $rot['max'], 'remaining' => $rot['remaining'], 'blocked' => $rot['blocked'], 'available_from_sequence' => $rot['available_from_sequence']],
                'indicators' => $ind,
            ];
        }

        return ['players' => $out, 'next_gameweek' => $next === null ? null : ['id' => (int) $next['id'], 'sequence' => (int) $next['sequence'], 'name' => (string) $next['name'], 'status' => (string) $next['status']]];
    }

    /** Posledních N ověřených výsledků hráče. @return list<array<string, mixed>> */
    private function lastResults(int $playerId, int $n): array
    {
        return array_map(static function (array $m) use ($playerId): array {
            $isA = (int) $m['player_a_id'] === $playerId;

            return ['match_id' => (int) $m['id'], 'tournament' => (string) $m['tname'], 'round' => $m['round_code'], 'date' => $m['finished_at'],
                'opponent' => $isA ? $m['b_name'] : $m['a_name'], 'won' => $m['winner'] === ($isA ? 'PLAYER_A' : 'PLAYER_B'),
                'score' => $isA ? $m['score_a'] . '–' . $m['score_b'] : $m['score_b'] . '–' . $m['score_a']];
        }, $this->db->fetchAll(
            "SELECT m.id, m.player_a_id, m.player_b_id, m.winner, m.round_code, m.finished_at, IF(m.format = 'SETS', m.sets_a, m.legs_a) score_a, IF(m.format = 'SETS', m.sets_b, m.legs_b) score_b, t.name tname, pa.display_name a_name, pb.display_name b_name
             FROM pro_matches m JOIN pro_tournaments t ON t.id = m.tournament_id LEFT JOIN pro_players pa ON pa.id = m.player_a_id LEFT JOIN pro_players pb ON pb.id = m.player_b_id
             WHERE (m.player_a_id = ? OR m.player_b_id = ?) AND m.status = 'FINISHED' AND m.verification_status = 'VERIFIED'
             ORDER BY COALESCE(m.finished_at, m.scheduled_at, m.updated_at) DESC, m.id DESC LIMIT " . max(1, min(10, $n)), [$playerId, $playerId]
        ));
    }
}
