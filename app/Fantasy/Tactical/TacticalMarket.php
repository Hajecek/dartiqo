<?php

declare(strict_types=1);

namespace App\Fantasy\Tactical;

use App\Core\Database;
use App\Fantasy\Pro\PlayerPhoto;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;

/**
 * Trh a profil hráče pro Tactical Five: skills, vhodnost, očekávané body, hodnota a odznaky ze skutečných statistik.
 * Pozice jen řadí a doporučuje – koupit jde vždy kteréhokoli hráče a nasadit ho na kteroukoli pozici.
 */
final class TacticalMarket
{
    public const SORTS = ['fit', 'skill', 'points', 'expected', 'maximums', 'value', 'price', 'price_asc', 'form', 'ovr', 'rank', 'name'];
    public const BADGES = [
        'BEST_CAPTAIN' => 'Best Captain', 'POWER_BEAST' => 'Power Beast', 'CLINICAL_FINISHER' => 'Clinical Finisher', 'ELITE_SNIPER' => 'Elite Sniper', 'PROVEN_WARRIOR' => 'Proven Warrior',
        'HIDDEN_GEM' => 'Hidden Gem', 'BEST_VALUE' => 'Best Value', 'RISING_STAR' => 'Rising Star', 'IN_FORM' => 'In Form',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /** Kolo, ke kterému se vztahují ceny a očekávané body: otevřené, jinak poslední Tactical Five kolo sezóny. @return array<string, mixed>|null */
    public function gameweek(int $seasonId): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND lineup_template = 'TACTICAL_FIVE' AND status NOT IN ('DRAFT', 'CANCELLED') ORDER BY status = 'OPEN' DESC, sequence DESC LIMIT 1", [$seasonId]
        );
    }

    /**
     * Taktické údaje všech hráčů sezóny (nebo vybraných). Chybějící data = null, nikdy odhad.
     *
     * @param list<int>|null $only
     * @return array<int, array<string, mixed>>
     */
    public function cards(int $seasonId, ?int $gwId, ?array $only = null): array
    {
        $out = [];
        foreach ($this->db->fetchAll(
            "SELECT pp.player_id, COALESCE(gp.price, pp.price) price, s.leadership, s.power, s.finishing, s.accuracy, s.winning, s.ovr, s.ovr_previous, s.data_status, s.sample_matches, s.inputs_json, s.computed_at
             FROM fantasy_player_prices pp LEFT JOIN fantasy_player_skills s ON s.player_id = pp.player_id LEFT JOIN fantasy_gameweek_players gp ON gp.gameweek_id = ? AND gp.player_id = pp.player_id WHERE pp.season_id = ?", [$gwId ?? 0, $seasonId]
        ) as $r) {
            $int = static fn (string $k): ?int => $r[$k] === null ? null : (int) $r[$k];
            $power = json_decode((string) $r['inputs_json'], true)['power'] ?? null;
            $out[(int) $r['player_id']] = [
                'ovr' => $int('ovr'), 'ovr_change' => $r['ovr'] === null || $r['ovr_previous'] === null ? null : (int) $r['ovr'] - (int) $r['ovr_previous'],
                'limited_data' => $r['data_status'] !== 'OK', 'sample_matches' => (int) $r['sample_matches'], 'skills_updated_at' => $r['computed_at'],
                'skills' => ['leadership' => $int('leadership'), 'power' => $int('power'), 'finishing' => $int('finishing'), 'accuracy' => $int('accuracy'), 'winning' => $int('winning')],
                'maximums_per_leg' => isset($power['per_leg']) ? round((float) $power['per_leg'], 2) : null, 'best_position' => null, 'form' => null, 'price_change' => 0,
                'positions' => array_fill_keys(Positions::codes(), ['fit' => null, 'expected_points' => null, 'reliable' => false, 'value_score' => null, 'average_points' => null, 'gameweeks' => 0]), 'badges' => [], 'price_raw' => (int) $r['price'],
            ];
        }
        foreach ($this->db->fetchAll('SELECT player_id, position_id, fit, is_best, components_json FROM fantasy_player_position_fit WHERE season_id = ?', [$seasonId]) as $r) {
            $p = (int) $r['player_id'];
            $c = (string) Positions::code($r['position_id']);
            if (isset($out[$p])) {
                $out[$p]['positions'][$c]['fit'] = (int) $r['fit'];
                if ((int) $r['is_best'] === 1) {
                    $out[$p]['best_position'] = $c;
                    $out[$p]['form'] = json_decode((string) $r['components_json'], true)['form'] ?? null;
                }
            }
        }
        foreach ($gwId === null ? [] : $this->db->fetchAll(
            'SELECT e.player_id, e.position_id, e.expected_points, e.is_reliable, v.value_score FROM fantasy_player_expected_points e LEFT JOIN fantasy_player_value_scores v ON v.gameweek_id = e.gameweek_id AND v.player_id = e.player_id AND v.position_id = e.position_id WHERE e.gameweek_id = ?', [$gwId]
        ) as $r) {
            $p = (int) $r['player_id'];
            if (isset($out[$p])) {
                $x = &$out[$p]['positions'][(string) Positions::code($r['position_id'])];
                $x['expected_points'] = $r['expected_points'] === null ? null : round((float) $r['expected_points'], 1);
                $x['reliable'] = (bool) $r['is_reliable'];
                $x['value_score'] = $r['value_score'] === null ? null : (int) $r['value_score'];
                unset($x);
            }
        }
        foreach ($this->db->fetchAll(
            "SELECT pp.player_id, pp.position_id, AVG(pp.points) a, COUNT(*) n FROM fantasy_player_gameweek_position_points pp JOIN fantasy_gameweeks g ON g.id = pp.gameweek_id
             JOIN fantasy_player_gameweek_points pg ON pg.gameweek_id = pp.gameweek_id AND pg.player_id = pp.player_id AND pg.matches_played > 0 WHERE g.season_id = ? GROUP BY pp.player_id, pp.position_id", [$seasonId]
        ) as $r) {
            $p = (int) $r['player_id'];
            if (isset($out[$p])) {
                $c = (string) Positions::code($r['position_id']);
                $out[$p]['positions'][$c]['average_points'] = round((float) $r['a'], 1);
                $out[$p]['positions'][$c]['gameweeks'] = (int) $r['n'];
            }
        }
        foreach ($this->db->fetchAll('SELECT h.player_id, h.change_amount FROM fantasy_player_price_history h JOIN (SELECT player_id, MAX(id) id FROM fantasy_player_price_history WHERE season_id = ? GROUP BY player_id) x ON x.id = h.id', [$seasonId]) as $r) {
            if (isset($out[(int) $r['player_id']])) {
                $out[(int) $r['player_id']]['price_change'] = (int) $r['change_amount'];
            }
        }
        $this->badges($out);

        return $only === null ? $out : array_intersect_key($out, array_flip($only));
    }

    /** @param array<int, array<string, mixed>> $cards */
    private function badges(array &$cards): void
    {
        $captains = array_filter(array_map(static fn (array $c): ?int => $c['positions']['CAPTAIN']['fit'], $cards), static fn (?int $f): bool => $f !== null);
        arsort($captains);
        $value = array_filter(array_map(static fn (array $c): int => max(array_map(static fn (array $p): int => $p['value_score'] ?? 0, $c['positions'])), $cards));
        arsort($value);
        $prices = array_column($cards, 'price_raw');
        sort($prices);
        $cheap = $prices[(int) floor(count($prices) * 0.4)] ?? 0;
        $topCaptains = array_slice(array_keys($captains), 0, 3);
        $topValue = array_slice(array_keys($value), 0, 5);
        foreach ($cards as $p => &$c) {
            $skill = static fn (string $k): bool => ($c['skills'][$k] ?? 0) >= 92;
            $c['badges'] = array_keys(array_filter([
                'BEST_CAPTAIN' => in_array($p, $topCaptains, true) && count($captains) >= 10, 'POWER_BEAST' => $skill('power'), 'CLINICAL_FINISHER' => $skill('finishing'), 'ELITE_SNIPER' => $skill('accuracy'),
                'PROVEN_WARRIOR' => $skill('winning'), 'BEST_VALUE' => in_array($p, $topValue, true), 'HIDDEN_GEM' => $c['price_raw'] <= $cheap && ($value[$p] ?? 0) >= 90,
                'RISING_STAR' => ($c['ovr_change'] ?? 0) >= 5, 'IN_FORM' => ($c['form'] ?? 0) >= 90,
            ]));
        }
    }

    /**
     * Trh pro pozici. Filtry: position, q, country, category, badge, available, min/max_price, min/max_rank, min_ovr, min_fit, min_skill,
     * min_expected, min_value, min_form, trend (up|down); řazení SORTS; page, per_page.
     *
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    public function search(int $seasonId, array $f): array
    {
        $gw = $this->gameweek($seasonId);
        $position = strtoupper((string) ($f['position'] ?? ''));
        if ($position !== '' && !isset(Positions::IDS[$position])) {
            throw FantasyException::invalid('INVALID_POSITION', 'Neznámá pozice.');
        }
        $cards = $this->cards($seasonId, $gw === null ? null : (int) $gw['id']);
        $rows = [];
        foreach ($this->db->fetchAll(
            'SELECT p.id, p.display_name, p.country_code, ' . PlayerPhoto::columns('p') . ', pp.category_code, gp.entry_status, gp.events_entered, gp.events_total, ch.ranking_position
             FROM fantasy_player_prices pp JOIN pro_players p ON p.id = pp.player_id LEFT JOIN fantasy_gameweek_players gp ON gp.gameweek_id = ? AND gp.player_id = pp.player_id
             LEFT JOIN fantasy_player_category_history ch ON ch.season_id = pp.season_id AND ch.player_id = pp.player_id AND ch.effective_to IS NULL WHERE pp.season_id = ?', [$gw === null ? 0 : (int) $gw['id'], $seasonId]
        ) as $r) {
            $c = $cards[(int) $r['id']];
            // Bez zvolené pozice se řadí a filtruje podle nejlepší pozice hráče
            $pos = $c['positions'][$position !== '' ? $position : ($c['best_position'] ?? 'CAPTAIN')];
            $skill = $c['skills'][Positions::SKILLS[$position !== '' ? $position : ($c['best_position'] ?? 'CAPTAIN')]];
            $rank = $r['ranking_position'] === null ? null : (int) $r['ranking_position'];
            $min = static fn (string $k, int|float|null $v): bool => !is_numeric($f[$k] ?? null) || ($v !== null && $v >= (float) $f[$k]);
            $max = static fn (string $k, int|float|null $v): bool => !is_numeric($f[$k] ?? null) || ($v !== null && $v <= (float) $f[$k]);
            $q = mb_strtolower(trim(mb_substr((string) ($f['q'] ?? ''), 0, 40)));
            $ok = ($q === '' || str_contains(mb_strtolower((string) $r['display_name']), $q))
                && (empty($f['country']) || $r['country_code'] === strtoupper((string) $f['country']))
                && (empty($f['category']) || $r['category_code'] === strtoupper((string) $f['category']))
                && (empty($f['badge']) || in_array(strtoupper((string) $f['badge']), $c['badges'], true))
                && (empty($f['available']) || $r['entry_status'] === 'CONFIRMED')
                && (empty($f['trend']) || ($f['trend'] === 'up' ? $c['price_change'] > 0 : $c['price_change'] < 0))
                && $min('min_price', $c['price_raw']) && $max('max_price', $c['price_raw']) && $min('min_rank', $rank) && $max('max_rank', $rank) && $min('min_ovr', $c['ovr']) && $min('min_fit', $pos['fit'])
                && $min('min_skill', $skill) && $min('min_expected', $pos['expected_points']) && $min('min_value', $pos['value_score']) && $min('min_form', $c['form']);
            if ($ok) {
                $rows[] = ['r' => $r, 'c' => $c, 'pos' => $pos, 'skill' => $skill, 'rank' => $rank];
            }
        }
        $sort = in_array($f['sort'] ?? '', self::SORTS, true) ? (string) $f['sort'] : 'fit';
        $key = static fn (array $x): mixed => match ($sort) {
            'skill' => $x['skill'], 'points' => $x['pos']['average_points'], 'expected' => $x['pos']['expected_points'], 'maximums' => $x['c']['maximums_per_leg'], 'value' => $x['pos']['value_score'],
            'price' => $x['c']['price_raw'], 'price_asc' => -$x['c']['price_raw'], 'form' => $x['c']['form'], 'ovr' => $x['c']['ovr'], 'rank' => $x['rank'] === null ? null : -$x['rank'], 'name' => null, default => $x['pos']['fit'],
        };
        usort($rows, static function (array $a, array $b) use ($key, $sort): int {
            $by = $sort === 'name' ? 0 : ((($key($b) ?? -INF) <=> ($key($a) ?? -INF)) ?: ($b['c']['price_raw'] <=> $a['c']['price_raw']));

            return $by ?: strcmp((string) $a['r']['display_name'], (string) $b['r']['display_name']);
        });
        $perPage = max(1, min(200, (int) ($f['per_page'] ?? 50)));
        $page = max(1, (int) ($f['page'] ?? 1));

        return ['gameweek_id' => $gw === null ? null : (int) $gw['id'], 'position' => $position === '' ? null : $position, 'sort' => $sort, 'total' => count($rows), 'page' => $page, 'per_page' => $perPage,
            'players' => array_map(static fn (array $x): array => ['player_id' => (int) $x['r']['id'], 'name' => (string) $x['r']['display_name'], 'photo' => PlayerPhoto::payload($x['r']), 'country' => $x['r']['country_code'],
                'category' => (string) $x['r']['category_code'], 'world_rank' => $x['rank'], 'price' => Money::payload($x['c']['price_raw']), 'entry_status' => $x['r']['entry_status'],
                'events' => ['entered' => (int) $x['r']['events_entered'], 'total' => (int) $x['r']['events_total']], 'tactical' => self::public($x['c'])], array_slice($rows, ($page - 1) * $perPage, $perPage))];
    }

    /** Bez interních polí. @param array<string, mixed> $c @return array<string, mixed> */
    public static function public(array $c): array
    {
        $c['price_change'] = Money::payload((int) $c['price_change']);
        unset($c['price_raw']);

        return $c;
    }

    /** @return array<string, mixed> skills, historie OVR a vstupní statistiky */
    public function skills(int $seasonId, int $playerId): array
    {
        $card = $this->card($seasonId, $playerId);
        $row = $this->db->fetch('SELECT inputs_json, algorithm_version, computed_at FROM fantasy_player_skills WHERE player_id = ?', [$playerId]);

        return ['player_id' => $playerId, 'ovr' => $card['ovr'], 'ovr_change' => $card['ovr_change'], 'limited_data' => $card['limited_data'], 'sample_matches' => $card['sample_matches'], 'skills' => $card['skills'],
            'weights' => SkillEngine::OVR, 'inputs' => $row === null ? null : json_decode((string) $row['inputs_json'], true), 'algorithm' => $row['algorithm_version'] ?? null, 'updated_at' => $row['computed_at'] ?? null,
            'history' => array_map(static fn (array $h): array => ['date' => (string) $h['as_of'], 'ovr' => $h['ovr'] === null ? null : (int) $h['ovr']], array_reverse($this->db->fetchAll('SELECT as_of, ovr FROM fantasy_player_skill_history WHERE player_id = ? ORDER BY as_of DESC LIMIT 30', [$playerId])))];
    }

    /** @return array<string, mixed> vhodnost na pozice se složkami */
    public function fit(int $seasonId, int $playerId): array
    {
        $card = $this->card($seasonId, $playerId);
        $components = [];
        foreach ($this->db->fetchAll('SELECT position_id, components_json FROM fantasy_player_position_fit WHERE season_id = ? AND player_id = ?', [$seasonId, $playerId]) as $r) {
            $components[(string) Positions::code($r['position_id'])] = json_decode((string) $r['components_json'], true);
        }

        return ['player_id' => $playerId, 'best_position' => $card['best_position'], 'limited_data' => $card['positions']['CAPTAIN']['fit'] === null, 'positions' => $card['positions'], 'components' => $components, 'weights' => PlayerIntelligence::FIT_WEIGHTS];
    }

    /** @return array<string, mixed> body na pozicích po kolech a průměry */
    public function performance(int $seasonId, int $playerId): array
    {
        $card = $this->card($seasonId, $playerId);
        $gws = [];
        foreach ($this->db->fetchAll(
            'SELECT g.id, g.sequence, g.name, pp.position_id, pp.points, pp.base_points, pp.is_fallback FROM fantasy_player_gameweek_position_points pp JOIN fantasy_gameweeks g ON g.id = pp.gameweek_id
             WHERE g.season_id = ? AND pp.player_id = ? ORDER BY g.sequence DESC, pp.position_id', [$seasonId, $playerId]
        ) as $r) {
            $g = (int) $r['id'];
            $gws[$g] ??= ['gameweek_id' => $g, 'sequence' => (int) $r['sequence'], 'name' => (string) $r['name'], 'base_points' => (float) $r['base_points'], 'points' => []];
            $gws[$g]['points'][(string) Positions::code($r['position_id'])] = (float) $r['points'];
        }

        return ['player_id' => $playerId, 'averages' => array_map(static fn (array $p): ?float => $p['average_points'], $card['positions']), 'gameweeks' => array_values($gws)];
    }

    /** @return array<string, mixed> */
    private function card(int $seasonId, int $playerId): array
    {
        $gw = $this->gameweek($seasonId);

        return $this->cards($seasonId, $gw === null ? null : (int) $gw['id'], [$playerId])[$playerId] ?? throw FantasyException::notFound('Hráč není v této sezóně na trhu.');
    }

    /** Posledních 10 ověřených zápasů a nadcházející turnaje hráče. @return array{matches: list<array<string, mixed>>, upcoming: list<array<string, mixed>>} */
    public function schedule(int $playerId): array
    {
        $matches = array_map(static fn (array $m): array => [
            'tournament' => (string) $m['tournament'], 'round' => (string) $m['round_code'], 'opponent' => $m['opponent'], 'won' => (bool) $m['won'], 'score' => $m['a'] === null ? null : $m['a'] . ':' . $m['b'], 'date' => $m['finished_at'] === null ? null : substr((string) $m['finished_at'], 0, 10),
            'average' => $m['average'] === null ? null : (float) $m['average'], 'maximums' => $m['maximums_180'] === null ? null : (int) $m['maximums_180'],
            'high_checkouts' => $m['checkouts_100_169'] === null || $m['checkouts_170'] === null ? null : (int) $m['checkouts_100_169'] + (int) $m['checkouts_170'],
        ], $this->db->fetchAll(
            "SELECT t.name tournament, m.round_code, o.display_name opponent, (m.winner = IF(m.player_a_id = ?, 'PLAYER_A', 'PLAYER_B')) won, m.finished_at, s.average, s.maximums_180, s.checkouts_100_169, s.checkouts_170,
                IF(m.format = 'SETS', IF(m.player_a_id = ?, m.sets_a, m.sets_b), IF(m.player_a_id = ?, m.legs_a, m.legs_b)) a, IF(m.format = 'SETS', IF(m.player_a_id = ?, m.sets_b, m.sets_a), IF(m.player_a_id = ?, m.legs_b, m.legs_a)) b
             FROM pro_matches m JOIN pro_tournaments t ON t.id = m.tournament_id LEFT JOIN pro_players o ON o.id = IF(m.player_a_id = ?, m.player_b_id, m.player_a_id) LEFT JOIN pro_match_statistics s ON s.match_id = m.id AND s.player_id = ?
             WHERE (m.player_a_id = ? OR m.player_b_id = ?) AND m.status = 'FINISHED' AND m.result_type = 'PLAYED' AND m.verification_status = 'VERIFIED' ORDER BY COALESCE(m.finished_at, m.updated_at) DESC, m.id DESC LIMIT 10", array_fill(0, 9, $playerId)
        ));
        $upcoming = array_map(static fn (array $t): array => ['name' => (string) $t['name'], 'category' => (string) $t['category'], 'start_date' => $t['start_date'], 'entry_status' => (string) $t['status']], $this->db->fetchAll(
            "SELECT t.name, t.category, t.start_date, e.status FROM pro_tournament_entries e JOIN pro_tournaments t ON t.id = e.tournament_id WHERE e.player_id = ? AND t.start_date >= ? AND t.status IN ('SCHEDULED', 'RESCHEDULED') ORDER BY t.start_date LIMIT 6",
            [$playerId, substr(Clock::nowSql(), 0, 10)]
        ));

        return ['matches' => $matches, 'upcoming' => $upcoming];
    }
}
