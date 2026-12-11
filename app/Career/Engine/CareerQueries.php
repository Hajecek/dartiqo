<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\CareerAccess;
use App\Career\Support\CareerException;
use App\Career\Support\GameDate;
use App\Core\Database;

/**
 * Čtení pro obrazovky kariéry: žebříčky, databáze hráčů, profil soupeře a head-to-head,
 * turnaje a pavouk, finance, zprávy, trofeje, historie sezón. Vždy přes vlastnictví kariéry,
 * velké seznamy stránkovaně.
 */
final class CareerQueries
{
    public const PAGE = 50;

    public function __construct(private readonly Database $db, private readonly CareerAccess $access, private readonly CareerWorld $world)
    {
    }

    /** @return array<string, mixed> */
    public function rankings(int $userId, string $publicId, string $system, int $page = 1): array
    {
        $career = $this->access->own($userId, $publicId);
        CareerPhotos::load($this->db, (int) $career['id']);
        $rules = $this->world->rankings->rules();
        if (!isset($rules[$system])) {
            throw CareerException::validation(['system' => 'Neznámý žebříček.']);
        }
        $careerId = (int) $career['id'];
        $total = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_rankings WHERE career_id = ? AND ranking_system = ?', [$careerId, $system])['n'] ?? 0);
        $page = max(1, min($page, max(1, (int) ceil($total / self::PAGE))));
        $rows = $this->db->fetchAll(
            'SELECT r.position, r.previous_position, r.amount, p.id, p.first_name, p.last_name, p.country_code, p.is_user, p.origin, p.tour_card_until,
                    a.three_dart_average, a.titles
             FROM career_rankings r JOIN career_players p ON p.id = r.career_player_id
             JOIN career_player_attributes a ON a.career_player_id = p.id
             WHERE r.career_id = ? AND r.ranking_system = ?
             ORDER BY r.position, p.last_name LIMIT ' . self::PAGE . ' OFFSET ' . (($page - 1) * self::PAGE),
            [$careerId, $system]
        );
        $user = $this->db->fetch(
            'SELECT r.position, r.amount, r.previous_position FROM career_rankings r JOIN career_players p ON p.id = r.career_player_id
             WHERE r.career_id = ? AND r.ranking_system = ? AND p.is_user = 1',
            [$careerId, $system]
        );

        return [
            'system' => $system,
            'name' => $rules[$system]['name'],
            'rule' => ['window_type' => $rules[$system]['window_type'], 'window_years' => $rules[$system]['window_years'] !== null ? (int) $rules[$system]['window_years'] : null, 'notes' => $rules[$system]['notes'], 'verification' => $rules[$system]['verification_status']],
            'systems' => array_map(static fn (array $r): array => ['code' => $r['ranking_system'], 'name' => $r['name']], array_values($rules)),
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PAGE)),
            'total' => $total,
            'as_of' => $career['current_game_date'],
            'user' => $user === null ? null : ['position' => (int) $user['position'], 'amount' => (float) $user['amount'], 'previous_position' => $user['previous_position'] !== null ? (int) $user['previous_position'] : null],
            'rows' => array_map(static fn (array $r): array => [
                'position' => (int) $r['position'],
                'previous_position' => $r['previous_position'] !== null ? (int) $r['previous_position'] : null,
                'amount' => (float) $r['amount'],
                'player' => self::playerRow($r, (int) $career['current_season']),
                'average' => round((float) $r['three_dart_average'], 1),
                'titles' => (int) $r['titles'],
            ], $rows),
        ];
    }

    /**
     * Pořadí kolem uživatele (dashboard „Kolem tebe“).
     *
     * @return array<string, mixed>
     */
    public function around(array $career, string $system, int $span = 2): array
    {
        CareerPhotos::load($this->db, (int) $career['id']);
        $careerId = (int) $career['id'];
        $me = $this->db->fetch(
            'SELECT r.position FROM career_rankings r JOIN career_players p ON p.id = r.career_player_id WHERE r.career_id = ? AND r.ranking_system = ? AND p.is_user = 1',
            [$careerId, $system]
        );
        $total = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_rankings WHERE career_id = ? AND ranking_system = ?', [$careerId, $system])['n'] ?? 0);
        $from = $me === null ? 1 : max(1, (int) $me['position'] - $span);
        $rows = $this->db->fetchAll(
            'SELECT r.position, r.previous_position, r.amount, p.id, p.first_name, p.last_name, p.country_code, p.is_user, p.origin, p.tour_card_until, a.three_dart_average, a.titles
             FROM career_rankings r JOIN career_players p ON p.id = r.career_player_id JOIN career_player_attributes a ON a.career_player_id = p.id
             WHERE r.career_id = ? AND r.ranking_system = ? AND r.position >= ? ORDER BY r.position, p.last_name LIMIT ' . ($span * 2 + 1),
            [$careerId, $system, $from]
        );

        return [
            'system' => $system,
            'total' => $total,
            'user_position' => $me !== null ? (int) $me['position'] : null,
            'rows' => array_map(static fn (array $r): array => [
                'position' => (int) $r['position'],
                'previous_position' => $r['previous_position'] !== null ? (int) $r['previous_position'] : null,
                'amount' => (float) $r['amount'],
                'player' => self::playerRow($r, (int) $career['current_season']),
                'average' => round((float) $r['three_dart_average'], 1),
                'titles' => (int) $r['titles'],
            ], $rows),
        ];
    }

    /** @return array<string, mixed> */
    public function players(int $userId, string $publicId, string $search = '', string $filter = 'all', int $page = 1): array
    {
        $career = $this->access->own($userId, $publicId);
        CareerPhotos::load($this->db, (int) $career['id']);
        $careerId = (int) $career['id'];
        $season = (int) $career['current_season'];
        $where = 'p.career_id = ? AND p.status = \'active\'';
        $params = [$careerId];
        $search = trim(mb_substr($search, 0, 60));
        if ($search !== '') {
            $where .= ' AND CONCAT(p.first_name, \' \', p.last_name) LIKE ?';
            $params[] = '%' . addcslashes($search, '%_\\') . '%';
        }
        $where .= match ($filter) {
            'tour_card' => ' AND p.tour_card_until >= ' . $season,
            'pdc' => ' AND p.origin = \'pdc_reference\'',
            'generated' => ' AND p.origin = \'generated\'',
            default => '',
        };
        $total = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_players p WHERE ' . $where, $params)['n'] ?? 0);
        $page = max(1, min($page, max(1, (int) ceil($total / self::PAGE))));
        $rows = $this->db->fetchAll(
            'SELECT p.*, a.three_dart_average, a.checkout_pct, a.form, a.titles, a.matches_played, a.matches_won, a.career_earnings, r.position AS oom
             FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id
             LEFT JOIN career_rankings r ON r.career_player_id = p.id AND r.career_id = p.career_id AND r.ranking_system = \'pdc_order_of_merit\'
             WHERE ' . $where . '
             ORDER BY r.position IS NULL, r.position, a.three_dart_average DESC LIMIT ' . self::PAGE . ' OFFSET ' . (($page - 1) * self::PAGE),
            $params
        );

        return [
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PAGE)),
            'total' => $total,
            'search' => $search,
            'filter' => $filter,
            'rows' => array_map(static fn (array $r): array => self::playerRow($r, $season) + [
                'oom' => $r['oom'] !== null ? (int) $r['oom'] : null,
                'average' => round((float) $r['three_dart_average'], 1),
                'checkout_pct' => round((float) $r['checkout_pct'], 1),
                'form' => (int) $r['form'],
                'titles' => (int) $r['titles'],
                'record' => [(int) $r['matches_won'], (int) $r['matches_played'] - (int) $r['matches_won']],
                'age' => GameDate::ageOn($r['birth_date'], (string) $career['current_game_date']),
            ], $rows),
        ];
    }

    /** Profil hráče + head-to-head proti uživateli. */
    public function player(int $userId, string $publicId, int $playerId): array
    {
        $career = $this->access->own($userId, $publicId);
        CareerPhotos::load($this->db, (int) $career['id']);
        $careerId = (int) $career['id'];
        $p = $this->db->fetch(
            'SELECT p.*, a.* FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id WHERE p.id = ? AND p.career_id = ?',
            [$playerId, $careerId]
        );
        if ($p === null) {
            throw new CareerException('Hráč nenalezen.', 404, 'not_found');
        }
        $ranks = [];
        foreach ($this->db->fetchAll('SELECT ranking_system, position, amount FROM career_rankings WHERE career_id = ? AND career_player_id = ?', [$careerId, $playerId]) as $r) {
            $ranks[$r['ranking_system']] = ['position' => (int) $r['position'], 'amount' => (float) $r['amount']];
        }
        $user = $this->world->tournaments->userPlayer($careerId);
        $h2h = $user !== null && (int) $user['id'] !== $playerId ? $this->headToHead($careerId, (int) $user['id'], $playerId) : null;
        $recent = $this->db->fetchAll(
            'SELECT m.*, t.name AS tournament, r.name AS round_name FROM career_matches m
             JOIN career_tournaments t ON t.id = m.career_tournament_id JOIN career_tournament_rounds r ON r.id = m.round_id
             WHERE m.career_id = ? AND (m.player1_id = ? OR m.player2_id = ?) AND m.status = \'completed\'
             ORDER BY m.game_date DESC, m.id DESC LIMIT 10',
            [$careerId, $playerId, $playerId]
        );
        $source = json_decode((string) ($p['source_snapshot'] ?? 'null'), true);
        $pdc = null;
        if ($p['pdc_player_id'] !== null) {
            $pdc = $this->db->fetch(
                'SELECT pl.verification_status, s.name AS source_name, s.url AS source_url FROM pdc_players pl LEFT JOIN pdc_data_sources s ON s.id = pl.source_id WHERE pl.id = ?',
                [(int) $p['pdc_player_id']]
            );
        }

        return [
            'player' => self::playerRow($p, (int) $career['current_season']) + [
                'nickname' => $p['nickname'],
                'birth_date' => $p['birth_date'],
                'age' => GameDate::ageOn($p['birth_date'], (string) $career['current_game_date']),
                'hand' => $p['hand'],
                'tour_card_route' => $p['tour_card_route'],
                'status' => $p['status'],
            ],
            'attributes' => [
                'three_dart_average' => (float) $p['three_dart_average'], 'first9_average' => (float) $p['first9_average'], 'checkout_pct' => (float) $p['checkout_pct'],
                'per_leg_180' => (float) $p['per_leg_180'], 'scoring' => (int) $p['scoring'], 'finishing' => (int) $p['finishing'], 'consistency' => (int) $p['consistency'],
                'pressure' => (int) $p['pressure'], 'mental' => (int) $p['mental'], 'deciding_leg' => (int) $p['deciding_leg'], 'form' => (int) $p['form'], 'fatigue' => (int) $p['fatigue'],
                'source' => $p['source'], 'source_note' => $source['note'] ?? null, 'real' => $p['source'] === 'pdc_stats' ? ($source['real'] ?? null) : null,
            ],
            'career' => ['titles' => (int) $p['titles'], 'matches' => (int) $p['matches_played'], 'won' => (int) $p['matches_won'], 'earnings' => (float) $p['career_earnings']],
            'rankings' => $ranks,
            'reference' => $pdc,
            'photo' => CareerPhotos::credit($this->db, $playerId),
            'head_to_head' => $h2h,
            'recent' => array_map(fn (array $m): array => $this->matchRow($m, $playerId), $recent),
        ];
    }

    /** @return array<string, mixed> */
    public function headToHead(int $careerId, int $a, int $b): array
    {
        $rows = $this->db->fetchAll(
            'SELECT m.*, t.name AS tournament, r.name AS round_name FROM career_matches m
             JOIN career_tournaments t ON t.id = m.career_tournament_id JOIN career_tournament_rounds r ON r.id = m.round_id
             WHERE m.career_id = ? AND m.status IN (\'completed\', \'walkover\')
               AND ((m.player1_id = ? AND m.player2_id = ?) OR (m.player1_id = ? AND m.player2_id = ?))
             ORDER BY m.game_date DESC, m.id DESC',
            [$careerId, $a, $b, $b, $a]
        );
        $wins = 0;
        $legs = [0, 0];
        foreach ($rows as $m) {
            $wins += (int) $m['winner_id'] === $a ? 1 : 0;
            $first = (int) $m['player1_id'] === $a;
            $legs[0] += $first ? (int) $m['p1_legs'] : (int) $m['p2_legs'];
            $legs[1] += $first ? (int) $m['p2_legs'] : (int) $m['p1_legs'];
        }

        return [
            'played' => count($rows),
            'won' => $wins,
            'lost' => count($rows) - $wins,
            'legs' => $legs,
            'matches' => array_map(fn (array $m): array => $this->matchRow($m, $a), array_slice($rows, 0, 10)),
        ];
    }

    /** Rivalové: soupeři, se kterými uživatel hrál nejčastěji. */
    public function rivals(array $career, int $limit = 5): array
    {
        CareerPhotos::load($this->db, (int) $career['id']);
        $careerId = (int) $career['id'];
        $user = $this->world->tournaments->userPlayer($careerId);
        if ($user === null) {
            return [];
        }
        $uid = (int) $user['id'];
        $rows = $this->db->fetchAll(
            'SELECT IF(m.player1_id = ?, m.player2_id, m.player1_id) AS opp, COUNT(*) AS n, SUM(m.winner_id = ?) AS w
             FROM career_matches m WHERE m.career_id = ? AND m.status = \'completed\' AND (m.player1_id = ? OR m.player2_id = ?)
             GROUP BY opp HAVING n >= 2 ORDER BY n DESC, w DESC LIMIT ' . (int) $limit,
            [$uid, $uid, $careerId, $uid, $uid]
        );
        $out = [];
        foreach ($rows as $r) {
            $p = $this->db->fetch('SELECT id, first_name, last_name, country_code, origin, tour_card_until, is_user FROM career_players WHERE id = ?', [(int) $r['opp']]);
            $out[] = ['player' => self::playerRow($p, (int) $career['current_season']), 'played' => (int) $r['n'], 'won' => (int) $r['w']];
        }

        return $out;
    }

    /** Turnaj s pavoukem. */
    public function tournament(int $userId, string $publicId, int $tournamentId): array
    {
        $career = $this->access->own($userId, $publicId);
        CareerPhotos::load($this->db, (int) $career['id']);
        $careerId = (int) $career['id'];
        $t = $this->db->fetch('SELECT * FROM career_tournaments WHERE id = ? AND career_id = ?', [$tournamentId, $careerId]);
        if ($t === null) {
            throw new CareerException('Turnaj nenalezen.', 404, 'not_found');
        }
        $rounds = [];
        foreach ($this->db->fetchAll('SELECT * FROM career_tournament_rounds WHERE career_tournament_id = ? ORDER BY round_no', [$tournamentId]) as $r) {
            $matches = $this->db->fetchAll('SELECT * FROM career_matches WHERE round_id = ? ORDER BY slot', [(int) $r['id']]);
            $rounds[] = [
                'id' => (int) $r['id'],
                'no' => (int) $r['round_no'],
                'stage' => $r['stage'],
                'stage_no' => $r['stage_no'] !== null ? (int) $r['stage_no'] : null,
                'name' => $r['name'],
                'result_key' => $r['result_key'],
                'date' => $r['scheduled_date'],
                'legs_to_win' => (int) $r['legs_to_win'],
                'sets_to_win' => (int) $r['sets_to_win'],
                'status' => $r['status'],
                'matches' => array_map(fn (array $m): array => $this->bracketMatch($m), $matches),
            ];
        }
        $prize = json_decode((string) ($t['prize_money'] ?? 'null'), true);
        $edition = $t['pdc_edition_id'] !== null ? $this->db->fetch(
            'SELECT e.date_status, e.prize_money_status, e.verification_status, s.name AS source_name, s.url AS source_url
             FROM pdc_tournament_editions e LEFT JOIN pdc_data_sources s ON s.id = e.source_id WHERE e.id = ?',
            [(int) $t['pdc_edition_id']]
        ) : null;
        $user = $this->world->tournaments->userPlayer($careerId);
        $entry = $user !== null ? $this->db->fetch('SELECT status FROM career_tournament_entries WHERE career_tournament_id = ? AND career_player_id = ?', [$tournamentId, (int) $user['id']]) : null;
        $winner = $t['winner_player_id'] !== null ? $this->db->fetch('SELECT id, first_name, last_name, country_code, origin, tour_card_until, is_user FROM career_players WHERE id = ?', [(int) $t['winner_player_id']]) : null;

        return [
            'tournament' => [
                'id' => (int) $t['id'], 'name' => $t['name'], 'tier' => $t['tier'], 'category' => $t['category'], 'season' => (int) $t['season'],
                'start_date' => $t['start_date'], 'end_date' => $t['end_date'], 'date_simulated' => (bool) $t['date_simulated'],
                'city' => $t['city'], 'venue' => $t['venue_name'], 'field_size' => $t['field_size'] !== null ? (int) $t['field_size'] : null,
                'entrants' => $t['entrants'] !== null ? (int) $t['entrants'] : null, 'is_ranking' => (bool) $t['is_ranking'],
                'entry_requirement' => $t['entry_requirement'], 'status' => $t['status'], 'is_simulated' => (bool) $t['is_simulated'],
                'prize_fund' => $t['prize_fund'] !== null ? (float) $t['prize_fund'] : null, 'prize_money' => $prize, 'prize_simulated' => (bool) $t['prize_simulated'],
                'ranking_systems' => $this->world->rankings->systemsFor($t),
                'winner' => $winner !== null ? self::playerRow($winner, (int) $t['season']) : null,
                'user_entry' => $entry['status'] ?? null,
            ] + array_map(
                // Co hráč uživatele u turnaje obhajuje: PDC Order of Merit (před dvěma lety), ProTour (před rokem)
                fn (string $system): ?array => $user !== null ? $this->defence($careerId, (int) $user['id'], $system, $t, (string) $career['current_game_date']) : null,
                CareerStateReader::DEFENDED_SYSTEMS
            ),
            'reference' => $edition,
            'rounds' => $rounds,
            'structure' => $t['structure'],
            'standings' => $this->standings($t, $rounds !== []),
            // Kvalifikace z žebříčků: u naplánovaného turnaje stav k dnešku, jinak ke startu turnaje
            'qualification' => $user !== null ? $this->world->tournaments->qualification->status($careerId,
                $t['status'] === 'scheduled' ? ['start_date' => (string) $career['current_game_date']] + $t : $t, (int) $user['id']) : null,
        ];
    }

    /**
     * Obhajoba u jednoho turnaje: co hráč obhajuje, kolik u turnaje získal (po skončení)
     * a kam v žebříčku spadne, když už nic nezíská (před skončením).
     *
     * @param array<string, mixed> $t
     * @return array<string, mixed>|null
     */
    private function defence(int $careerId, int $playerId, string $system, array $t, string $today): ?array
    {
        $d = $this->world->rankings->defendingFor($careerId, $playerId, $system)[(int) $t['id']] ?? null;
        if ($d === null) {
            return null;
        }
        $done = $t['status'] === 'completed';
        $earned = (float) ($this->db->fetch(
            'SELECT COALESCE(SUM(amount), 0) AS s FROM career_ranking_transactions WHERE career_id = ? AND career_player_id = ? AND ranking_system = ? AND career_tournament_id = ?',
            [$careerId, $playerId, $system, (int) $t['id']]
        )['s'] ?? 0);

        return $d + [
            'earned' => $done ? $earned : null,
            'projection' => $done || $t['status'] === 'cancelled' ? null
                : $this->world->rankings->defenceProjection($careerId, $playerId, $system, $today, (string) $t['end_date']),
        ];
    }

    /**
     * Tabulky skupin (Grand Slam) nebo ligy (Premier League) se jmény hráčů.
     *
     * @param array<string, mixed> $t
     * @return array<string, mixed>|null
     */
    private function standings(array $t, bool $started): ?array
    {
        if (!$started || !in_array($t['structure'], ['groups', 'league'], true)) {
            return null;
        }
        $te = $this->world->tournaments;
        $tid = (int) $t['id'];
        $tables = $t['structure'] === 'groups' ? $te->groupTables($tid) : ['league' => $te->leagueTable($tid)];
        $nights = $t['structure'] === 'league' ? $te->nightWins($tid) : [];
        $ids = [];
        foreach ($tables as $table) {
            foreach ($table as $row) {
                $ids[] = $row['player_id'];
            }
        }
        $players = [];
        if ($ids !== []) {
            foreach ($this->db->fetchAll('SELECT id, first_name, last_name, country_code, origin, tour_card_until, is_user FROM career_players WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $p) {
                $players[(int) $p['id']] = self::playerRow($p, (int) $t['season']);
            }
        }
        $advance = $t['structure'] === 'groups' ? 2 : TournamentStages::LEAGUE_PLAYOFF;
        $out = [];
        foreach ($tables as $key => $table) {
            $out[] = [
                'label' => $t['structure'] === 'groups' ? 'Skupina ' . chr(64 + (int) $key) : 'Tabulka',
                'rows' => array_map(static fn (array $row, int $i): array => $row + [
                    'position' => $i + 1,
                    'player' => $players[$row['player_id']] ?? null,
                    'nights_won' => $nights[$row['player_id']] ?? 0,
                    'advances' => $i < $advance,
                ], $table, array_keys($table)),
            ];
        }

        return ['type' => $t['structure'], 'advance' => $advance, 'tables' => $out];
    }

    /** @return array<string, mixed> */
    public function finance(int $userId, string $publicId, int $page = 1): array
    {
        $career = $this->access->own($userId, $publicId);
        CareerPhotos::load($this->db, (int) $career['id']);
        $careerId = (int) $career['id'];
        $total = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_financial_transactions WHERE career_id = ?', [$careerId])['n'] ?? 0);
        $page = max(1, min($page, max(1, (int) ceil($total / self::PAGE))));
        $byType = [];
        foreach ($this->db->fetchAll('SELECT type, SUM(amount) AS s FROM career_financial_transactions WHERE career_id = ? GROUP BY type', [$careerId]) as $r) {
            $byType[$r['type']] = (float) $r['s'];
        }
        $ranking = (float) ($this->db->fetch('SELECT COALESCE(SUM(amount), 0) AS s FROM career_financial_transactions WHERE career_id = ? AND type = \'prize_money\' AND is_ranking = 1', [$careerId])['s'] ?? 0);

        return [
            'balance' => (float) $career['balance'],
            'career_earnings' => (float) $career['career_earnings'],
            'prize_money' => ['ranking' => $ranking, 'non_ranking' => ($byType['prize_money'] ?? 0) - $ranking],
            'by_type' => $byType,
            'sponsors' => array_map(static fn (array $s): array => [
                'id' => (int) $s['id'], 'name' => $s['name'], 'tier' => $s['tier'], 'monthly_amount' => (float) $s['monthly_amount'], 'win_bonus' => (float) $s['win_bonus'],
                'status' => $s['status'], 'offered_on' => $s['offered_on'], 'start_date' => $s['start_date'], 'end_date' => $s['end_date'],
            ], $this->db->fetchAll('SELECT * FROM career_sponsors WHERE career_id = ? AND status IN (\'offered\', \'active\') ORDER BY status DESC, id DESC', [$careerId])),
            'equipment' => array_map(fn (string $key, array $spec): array => $spec + ['key' => $key, 'owned' => $this->db->fetch('SELECT 1 FROM career_financial_transactions WHERE career_id = ? AND tx_key = ?', [$careerId, 'equipment:' . $key]) !== null], array_keys(FinanceEngine::EQUIPMENT), FinanceEngine::EQUIPMENT),
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PAGE)),
            'transactions' => array_map(static fn (array $t): array => [
                'date' => $t['game_date'], 'type' => $t['type'], 'amount' => (float) $t['amount'], 'description' => $t['description'],
                'simulated' => (bool) $t['simulated_value'], 'ranking' => (bool) $t['is_ranking'],
            ], $this->db->fetchAll('SELECT * FROM career_financial_transactions WHERE career_id = ? ORDER BY game_date DESC, id DESC LIMIT ' . self::PAGE . ' OFFSET ' . (($page - 1) * self::PAGE), [$careerId])),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function news(array $career, int $limit = 30, bool $onlyUser = false): array
    {
        return array_map(static fn (array $n): array => [
            'id' => (int) $n['id'], 'date' => $n['game_date'], 'type' => $n['type'], 'importance' => (int) $n['importance'],
            'about_user' => (bool) $n['about_user'], 'title' => $n['title'], 'body' => $n['body'],
            // Hotový článek (AI): titulek a motiv pro přehled zpráv. Celý text vrací news/{id}/article.
            'article' => $n['headline'] !== null ? [
                'kicker' => $n['kicker'], 'headline' => $n['headline'], 'lede' => $n['lede'], 'scene' => $n['scene'], 'subject' => $n['subject'],
            ] : null,
        ], $this->db->fetchAll(
            'SELECT n.*, a.kicker, a.headline, a.lede, a.scene, a.subject FROM career_news n
             LEFT JOIN career_news_articles a ON a.news_id = n.id
             WHERE n.career_id = ?' . ($onlyUser ? ' AND n.about_user = 1' : '') . ' ORDER BY n.game_date DESC, n.importance DESC, n.id DESC LIMIT ' . max(1, min(200, $limit)),
            [(int) $career['id']]
        ));
    }

    /** @return list<array<string, mixed>> */
    public function achievements(array $career): array
    {
        return array_map(static fn (array $a): array => [
            'key' => $a['achievement_key'], 'type' => $a['type'], 'title' => $a['title'], 'detail' => $a['detail'], 'date' => $a['game_date'], 'tournament_id' => $a['career_tournament_id'] !== null ? (int) $a['career_tournament_id'] : null,
        ], $this->db->fetchAll('SELECT * FROM career_achievements WHERE career_id = ? ORDER BY game_date DESC, id DESC', [(int) $career['id']]));
    }

    /** @return list<array<string, mixed>> */
    public function history(array $career): array
    {
        return array_map(static fn (array $s): array => json_decode((string) $s['summary'], true) ?: [], $this->db->fetchAll('SELECT summary FROM career_season_summaries WHERE career_id = ? ORDER BY season DESC', [(int) $career['id']]));
    }

    /** Výsledky uživatele v sezóně (pro „Odehrané turnaje“ a graf bodů). */
    public function userResults(array $career, ?int $season = null): array
    {
        $careerId = (int) $career['id'];
        $user = $this->world->tournaments->userPlayer($careerId);
        if ($user === null) {
            return [];
        }
        $season ??= (int) $career['current_season'];
        $out = [];
        foreach ($this->db->fetchAll(
            'SELECT t.* FROM career_tournaments t JOIN career_matches m ON m.career_tournament_id = t.id
             WHERE t.career_id = ? AND t.season = ? AND t.status = \'completed\' AND (m.player1_id = ? OR m.player2_id = ?)
             GROUP BY t.id ORDER BY t.end_date',
            [$careerId, $season, (int) $user['id'], (int) $user['id']]
        ) as $t) {
            $results = $this->world->tournaments->results((int) $t['id']);
            $key = $results[(int) $user['id']] ?? null;
            $prize = (float) ($this->db->fetch('SELECT COALESCE(SUM(amount), 0) AS s FROM career_financial_transactions WHERE career_id = ? AND tx_key = ?', [$careerId, 'prize:' . $t['id']])['s'] ?? 0);
            $avg = $this->db->fetch(
                'SELECT AVG(IF(player1_id = ?, p1_average, p2_average)) AS a FROM career_matches WHERE career_tournament_id = ? AND status = \'completed\' AND (player1_id = ? OR player2_id = ?)',
                [(int) $user['id'], (int) $t['id'], (int) $user['id'], (int) $user['id']]
            );
            $out[] = [
                'tournament_id' => (int) $t['id'], 'name' => $t['name'], 'tier' => $t['tier'], 'date' => $t['end_date'],
                'result_key' => $key, 'result' => $key !== null ? TournamentEngine::resultLabel($key) : null,
                'prize' => $prize, 'ranking' => (bool) $t['is_ranking'], 'average' => $avg['a'] !== null ? round((float) $avg['a'], 1) : null,
                'prize_simulated' => (bool) $t['prize_simulated'],
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function bracketMatch(array $m): array
    {
        $names = [];
        $ids = array_values(array_filter([(int) $m['player1_id'], (int) $m['player2_id']]));
        if ($ids !== []) {
            foreach ($this->db->fetchAll('SELECT id, first_name, last_name, country_code, is_user, origin FROM career_players WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $p) {
                $names[(int) $p['id']] = ['id' => (int) $p['id'], 'name' => trim($p['first_name'] . ' ' . $p['last_name']), 'country' => $p['country_code'], 'is_user' => (bool) $p['is_user'], 'origin' => $p['origin'], 'photo' => CareerPhotos::url((int) $p['id'])];
            }
        }
        $sets = (int) $m['p1_sets'] + (int) $m['p2_sets'] > 0;

        return [
            'id' => (int) $m['id'],
            'status' => $m['status'],
            'mode' => $m['mode'],
            'is_user' => (bool) $m['is_user'],
            'p1' => $m['player1_id'] !== null ? ($names[(int) $m['player1_id']] ?? null) : null,
            'p2' => $m['player2_id'] !== null ? ($names[(int) $m['player2_id']] ?? null) : null,
            'score' => [$sets ? (int) $m['p1_sets'] : (int) $m['p1_legs'], $sets ? (int) $m['p2_sets'] : (int) $m['p2_legs']],
            'sets' => $sets,
            'averages' => [$m['p1_average'] !== null ? (float) $m['p1_average'] : null, $m['p2_average'] !== null ? (float) $m['p2_average'] : null],
            'winner_id' => $m['winner_id'] !== null ? (int) $m['winner_id'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function matchRow(array $m, int $perspective): array
    {
        $first = (int) $m['player1_id'] === $perspective;
        $oppId = $first ? $m['player2_id'] : $m['player1_id'];
        $opp = $oppId !== null ? $this->db->fetch('SELECT first_name, last_name FROM career_players WHERE id = ?', [(int) $oppId]) : null;

        return [
            'id' => (int) $m['id'],
            'date' => $m['game_date'],
            'tournament' => $m['tournament'] ?? null,
            'round' => $m['round_name'] ?? null,
            'opponent' => $opp !== null ? trim($opp['first_name'] . ' ' . $opp['last_name']) : null,
            'opponent_id' => $oppId !== null ? (int) $oppId : null,
            'won' => (int) $m['winner_id'] === $perspective,
            'score' => TournamentEngine::scoreLine($m, $perspective),
            'average' => ($first ? $m['p1_average'] : $m['p2_average']) !== null ? (float) ($first ? $m['p1_average'] : $m['p2_average']) : null,
            'mode' => $m['mode'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private static function playerRow(array $r, int $season): array
    {
        return [
            'id' => (int) $r['id'],
            'name' => trim($r['first_name'] . ' ' . $r['last_name']),
            'first_name' => $r['first_name'],
            'last_name' => $r['last_name'],
            'country' => $r['country_code'],
            'is_user' => (bool) $r['is_user'],
            'origin' => $r['origin'],
            'tour_card' => $r['tour_card_until'] !== null && (int) $r['tour_card_until'] >= $season,
            'photo' => CareerPhotos::url((int) $r['id']),
        ];
    }
}
