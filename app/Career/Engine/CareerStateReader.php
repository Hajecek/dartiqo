<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\GameDate;
use App\Core\Database;

/** Čte stav kariéry pro dashboard a API. Nic nemění. */
final class CareerStateReader
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $career řádek career_saves
     * @return array<string, mixed>
     */
    public function state(array $career): array
    {
        $careerId = (int) $career['id'];
        $date = (string) $career['current_game_date'];
        $season = (int) $career['current_season'];
        $player = $this->db->fetch(
            'SELECT p.*, a.three_dart_average, a.first9_average, a.checkout_pct, a.per_leg_180, a.scoring, a.finishing, a.consistency,
                    a.pressure, a.mental, a.deciding_leg, a.form, a.fatigue, a.source AS attribute_source, a.source_snapshot
             FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id
             WHERE p.career_id = ? AND p.is_user = 1',
            [$careerId]
        ) ?? [];
        $seasonRow = $this->db->fetch('SELECT * FROM career_seasons WHERE career_id = ? AND season = ?', [$careerId, $season]);
        $defending = $this->defending($careerId);
        $pending = null;
        if ($career['active_event_id'] !== null) {
            $event = $this->db->fetch('SELECT * FROM career_events WHERE id = ? AND career_id = ?', [(int) $career['active_event_id'], $careerId]);
            if ($event !== null && $event['status'] === 'awaiting_user') {
                $pending = $this->decision($event, $careerId, $defending);
            }
        }
        $upcoming = $this->db->fetchAll(
            'SELECT e.id, e.game_date, e.type, e.status, e.requires_decision, e.title, e.career_tournament_id, t.tier AS tournament_tier,
                    EXISTS (SELECT 1 FROM career_events r WHERE r.career_id = e.career_id AND r.event_key = CONCAT(\'reg:\', e.career_tournament_id)) AS has_registration
             FROM career_events e
             LEFT JOIN career_tournaments t ON t.id = e.career_tournament_id
             WHERE e.career_id = ? AND e.status = \'pending\' AND e.game_date >= ?
             ORDER BY e.game_date, e.sequence, e.id LIMIT 8',
            [$careerId, $date]
        );
        $registrations = $this->db->fetchAll(
            'SELECT t.id, t.name, t.tier, t.start_date, t.end_date, t.city, t.is_simulated
             FROM career_tournament_entries en JOIN career_tournaments t ON t.id = en.career_tournament_id
             WHERE en.career_id = ? AND en.status = \'registered\' AND t.end_date >= ?
             ORDER BY t.start_date LIMIT 10',
            [$careerId, $date]
        );
        $nextTournament = $this->db->fetch(
            'SELECT id, name, tier, category, start_date, end_date, city, venue_name, field_size, is_ranking, entry_requirement, is_simulated
             FROM career_tournaments WHERE career_id = ? AND start_date >= ? AND status = \'scheduled\'
             ORDER BY start_date, id LIMIT 1',
            [$careerId, $date]
        );
        $counts = $this->db->fetch(
            'SELECT COUNT(*) AS total, SUM(start_date >= ?) AS upcoming, SUM(is_simulated) AS simulated
             FROM career_tournaments WHERE career_id = ? AND season = ?',
            [$date, $careerId, $season]
        ) ?? [];
        $worldPlayers = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_players WHERE career_id = ? AND is_user = 0', [$careerId])['n'] ?? 0);
        $cardUntil = isset($player['tour_card_until']) && $player['tour_card_until'] !== null ? (int) $player['tour_card_until'] : null;

        return [
            'career' => self::summary($career),
            'player' => $player === [] ? null : [
                'first_name' => $player['first_name'],
                'last_name' => $player['last_name'],
                'nickname' => $player['nickname'],
                'country' => $player['country_code'],
                'birth_date' => $player['birth_date'],
                'age' => GameDate::ageOn($player['birth_date'], $date),
                'hand' => $player['hand'],
                'avatar' => $player['avatar'],
                'tour_card' => [
                    'holder' => $cardUntil !== null && $cardUntil >= $season,
                    'valid_until_season' => $cardUntil,
                ],
                'attributes' => [
                    'three_dart_average' => (float) $player['three_dart_average'],
                    'first9_average' => (float) $player['first9_average'],
                    'checkout_pct' => (float) $player['checkout_pct'],
                    'per_leg_180' => (float) $player['per_leg_180'],
                    'scoring' => (int) $player['scoring'],
                    'finishing' => (int) $player['finishing'],
                    'consistency' => (int) $player['consistency'],
                    'pressure' => (int) $player['pressure'],
                    'mental' => (int) $player['mental'],
                    'deciding_leg' => (int) $player['deciding_leg'],
                    'form' => (int) $player['form'],
                    'fatigue' => (int) $player['fatigue'],
                    'source' => $player['attribute_source'],
                    'source_snapshot' => json_decode((string) $player['source_snapshot'], true),
                ],
            ],
            'season' => $seasonRow === null ? null : [
                'season' => (int) $seasonRow['season'],
                'status' => $seasonRow['status'],
                'is_simulated' => (bool) $seasonRow['is_simulated'],
                'calendar_source' => $seasonRow['calendar_source'],
                'tournaments' => (int) ($counts['total'] ?? 0),
                'tournaments_upcoming' => (int) ($counts['upcoming'] ?? 0),
            ],
            'pending_decision' => $pending,
            'upcoming_events' => array_map(static fn (array $e): array => [
                'id' => (int) $e['id'],
                'date' => $e['game_date'],
                'type' => $e['type'],
                'title' => $e['title'],
                'requires_decision' => (bool) $e['requires_decision'],
                'tournament_id' => $e['career_tournament_id'] !== null ? (int) $e['career_tournament_id'] : null,
                'in_days' => GameDate::diffDays($date, (string) $e['game_date']),
                // Smí hráč na turnaj? open = má přihlášku, invitation = major z žebříčků, none = nesmí (např. Q-School s Tour Card)
                'access' => match (true) {
                    $e['career_tournament_id'] === null => null,
                    in_array($e['tournament_tier'], ['major', 'world_series'], true) => 'invitation',
                    (bool) $e['has_registration'] => 'open',
                    default => 'none',
                },
            ], $upcoming),
            'next_tournament' => $nextTournament === null ? null : self::tournament($nextTournament, $date, $defending),
            'registrations' => array_map(static fn (array $t): array => self::tournament($t, $date, $defending), $registrations),
            'defence_outlook' => $this->defenceOutlook($careerId, $date, $season, $defending),
            'world' => ['players' => $worldPlayers],
            'finance' => ['balance' => (float) ($career['balance'] ?? 0), 'career_earnings' => (float) ($career['career_earnings'] ?? 0)],
            'rankings' => $this->userRankings($careerId),
            'active_match_id' => $career['active_match_id'] !== null ? (int) $career['active_match_id'] : null,
            'offers' => (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_sponsors WHERE career_id = ? AND status = \'offered\'', [$careerId])['n'] ?? 0),
            'reference_snapshot' => json_decode((string) ($career['reference_snapshot'] ?? 'null'), true),
        ];
    }

    /**
     * Celý kalendář aktuální sezóny se stavem přihlášky hráče uživatele (pro kalendář na dashboardu).
     *
     * @param array<string, mixed> $career
     * @return list<array<string, mixed>>
     */
    public function calendar(array $career): array
    {
        $careerId = (int) $career['id'];
        $rows = $this->db->fetchAll(
            'SELECT t.*, en.status AS entry_status,
                    r.id AS reg_event_id, r.status AS reg_status, r.game_date AS reg_date
             FROM career_tournaments t
             LEFT JOIN career_players p ON p.career_id = t.career_id AND p.is_user = 1
             LEFT JOIN career_tournament_entries en ON en.career_tournament_id = t.id AND en.career_player_id = p.id
             LEFT JOIN career_events r ON r.career_id = t.career_id AND r.event_key = CONCAT(\'reg:\', t.id)
             WHERE t.career_id = ? AND t.season = ?
             ORDER BY t.start_date, t.id',
            [$careerId, (int) $career['current_season']]
        );
        $today = (string) $career['current_game_date'];
        $active = $career['active_event_id'] !== null ? (int) $career['active_event_id'] : null;
        $userId = (int) ($this->db->fetch('SELECT id FROM career_players WHERE career_id = ? AND is_user = 1', [$careerId])['id'] ?? 0);
        $qualification = new QualificationEngine($this->db, new RankingEngine($this->db));
        $defending = $this->defending($careerId);
        // Naplánované majory: postupoval bys, kdyby turnaj začínal dnes?
        $qualified = static function (array $t) use ($qualification, $careerId, $userId, $today): ?string {
            if ($userId === 0 || $t['status'] !== 'scheduled' || !in_array($t['tier'], ['major', 'world_series'], true)) {
                return null;
            }
            $status = $qualification->status($careerId, ['start_date' => $today] + $t, $userId);

            return $status === null ? null : ($status['qualified'] ? 'qualified' : 'not_qualified');
        };

        return array_map(static fn (array $t): array => self::tournament($t, $today, $defending) + [
            'qualification' => $qualified($t),
            'category' => $t['category'],
            // registered | declined | withdrawn | null
            'entry' => $t['entry_status'],
            // Přihlásit jde jen ve chvíli, kdy registrace právě čeká na rozhodnutí.
            'registration' => match (true) {
                $t['reg_event_id'] === null => 'not_eligible',
                $t['reg_status'] === 'awaiting_user' && (int) $t['reg_event_id'] === $active => 'open',
                $t['reg_status'] === 'pending' => 'upcoming',
                default => 'closed',
            },
            'registration_event_id' => $t['reg_event_id'] !== null ? (int) $t['reg_event_id'] : null,
            'registration_date' => $t['reg_date'],
            'date_simulated' => (bool) ($t['date_simulated'] ?? false),
            'status' => $t['status'],
        ], $rows);
    }

    /** @return array<string, array{position:int, previous_position:?int, amount:float}> */
    private function userRankings(int $careerId): array
    {
        $out = [];
        foreach ($this->db->fetchAll(
            'SELECT r.ranking_system, r.position, r.previous_position, r.amount FROM career_rankings r JOIN career_players p ON p.id = r.career_player_id
             WHERE r.career_id = ? AND p.is_user = 1',
            [$careerId]
        ) as $r) {
            $out[$r['ranking_system']] = ['position' => (int) $r['position'], 'previous_position' => $r['previous_position'] !== null ? (int) $r['previous_position'] : null, 'amount' => (float) $r['amount']];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $career
     * @return array<string, mixed>
     */
    public static function summary(array $career): array
    {
        return [
            'id' => $career['public_id'],
            'name' => $career['name'],
            'difficulty' => $career['difficulty'],
            'calibration' => $career['calibration'] ?? null,
            'career_type' => $career['career_type'],
            'start_level' => $career['start_level'],
            'ability_mode' => $career['ability_mode'],
            'start_season' => (int) $career['start_season'],
            'current_season' => (int) $career['current_season'],
            'current_game_date' => $career['current_game_date'],
            'last_simulated_game_date' => $career['last_simulated_game_date'],
            'game_status' => $career['game_status'],
            'state_version' => (int) $career['state_version'],
            'last_played_at' => $career['last_played_at'],
            'created_at' => $career['created_at'],
        ];
    }

    /**
     * @param array<string, mixed> $event
     * @return array<string, mixed>
     */
    private function decision(array $event, int $careerId, array $defending = []): array
    {
        $tournament = null;
        if ($event['career_tournament_id'] !== null) {
            $row = $this->db->fetch('SELECT * FROM career_tournaments WHERE id = ? AND career_id = ?', [(int) $event['career_tournament_id'], $careerId]);
            $tournament = $row !== null ? self::tournament($row, (string) $event['game_date'], $defending) : null;
        }

        $match = null;
        if ($event['type'] === 'round') {
            $roundId = (int) (json_decode((string) $event['payload'], true)['round_id'] ?? 0);
            $m = $this->db->fetch(
                'SELECT m.*, r.name AS round_name, r.legs_to_win, r.sets_to_win FROM career_matches m JOIN career_tournament_rounds r ON r.id = m.round_id
                 WHERE m.round_id = ? AND m.career_id = ? AND m.is_user = 1',
                [$roundId, $careerId]
            );
            if ($m !== null) {
                $user = $this->db->fetch('SELECT id FROM career_players WHERE career_id = ? AND is_user = 1', [$careerId]);
                $oppId = (int) $m['player1_id'] === (int) $user['id'] ? (int) $m['player2_id'] : (int) $m['player1_id'];
                $opp = $this->db->fetch(
                    'SELECT p.id, p.first_name, p.last_name, p.country_code, p.origin, a.three_dart_average, a.checkout_pct, a.form, r.position AS oom
                     FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id
                     LEFT JOIN career_rankings r ON r.career_player_id = p.id AND r.career_id = p.career_id AND r.ranking_system = \'pdc_order_of_merit\'
                     WHERE p.id = ?',
                    [$oppId]
                );
                $match = [
                    'id' => (int) $m['id'],
                    'status' => $m['status'],
                    'round' => $m['round_name'],
                    'legs_to_win' => (int) $m['legs_to_win'],
                    'sets_to_win' => (int) $m['sets_to_win'],
                    'opponent' => $opp === null ? null : [
                        'id' => (int) $opp['id'], 'name' => trim($opp['first_name'] . ' ' . $opp['last_name']), 'country' => $opp['country_code'],
                        'photo' => (function () use ($careerId, $opp): ?string {
                            CareerPhotos::load($this->db, $careerId);

                            return CareerPhotos::url((int) $opp['id']);
                        })(),
                        'origin' => $opp['origin'], 'average' => round((float) $opp['three_dart_average'], 1), 'checkout_pct' => round((float) $opp['checkout_pct'], 1),
                        'form' => (int) $opp['form'], 'oom' => $opp['oom'] !== null ? (int) $opp['oom'] : null,
                    ],
                ];
            }
        }

        return [
            'event_id' => (int) $event['id'],
            'match' => $match,
            'type' => $event['type'],
            'title' => $event['title'],
            'date' => $event['game_date'],
            'payload' => json_decode((string) ($event['payload'] ?? 'null'), true),
            'tournament' => $tournament,
            'options' => CalendarEngine::options((string) $event['type']),
        ];
    }

    /**
     * @param array<string, mixed> $t
     * @return array<string, mixed>
     */
    /**
     * Co hráč uživatele obhajuje, po žebříčcích a turnajích: PDC Order of Merit (ročník před dvěma lety)
     * a ProTour Order of Merit (ročník před rokem).
     *
     * @return array<string, array<int, array{amount:float, result:?string, season:int, tournament_id:int}>>
     */
    private function defending(int $careerId): array
    {
        $user = $this->db->fetch('SELECT id FROM career_players WHERE career_id = ? AND is_user = 1', [$careerId]);
        if ($user === null) {
            return [];
        }
        $rankings = new RankingEngine($this->db);
        $out = [];
        foreach (self::DEFENDED_SYSTEMS as $system) {
            $out[$system] = $rankings->defendingFor($careerId, (int) $user['id'], $system);
        }

        return $out;
    }

    /**
     * Přehled obhajoby: kolik hráč ještě letos obhajuje v obou žebříčcích a nejbližší turnaje s obhajobou.
     *
     * @param array<string, array<int, array<string, mixed>>> $defending
     * @return array{season:int, total:float, total_protour:float, count:int, next:list<array<string, mixed>>}
     */
    private function defenceOutlook(int $careerId, string $date, int $season, array $defending): array
    {
        $ids = array_unique(array_merge(...array_map(static fn (array $m): array => array_keys($m), array_values($defending) ?: [[]])));
        $rows = $ids === [] ? [] : $this->db->fetchAll(
            'SELECT id, name, tier, start_date, end_date, city, venue_name, field_size, is_ranking, entry_requirement, is_simulated, season
             FROM career_tournaments
             WHERE career_id = ? AND status <> \'cancelled\' AND status <> \'completed\' AND end_date >= ? AND id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')
             ORDER BY start_date, id',
            array_merge([$careerId, $date], $ids)
        );
        $total = 0.0;
        $totalProtour = 0.0;
        $count = 0;
        foreach ($rows as $t) {
            if ((int) $t['season'] !== $season) {
                continue;
            }
            $total += (float) ($defending['pdc_order_of_merit'][(int) $t['id']]['amount'] ?? 0);
            $totalProtour += (float) ($defending['protour_order_of_merit'][(int) $t['id']]['amount'] ?? 0);
            $count++;
        }

        return [
            'season' => $season,
            'total' => $total,
            'total_protour' => $totalProtour,
            'count' => $count,
            'next' => array_map(static fn (array $t): array => self::tournament($t, $date, $defending), array_slice($rows, 0, 4)),
        ];
    }

    /** Žebříčky, ve kterých aplikace ukazuje obhajobu (klíč v API => žebříček). */
    public const DEFENDED_SYSTEMS = ['defending' => 'pdc_order_of_merit', 'defending_protour' => 'protour_order_of_merit'];

    /** @param array<string, array<int, array<string, mixed>>> $defending */
    private static function tournament(array $t, string $today, array $defending = []): array
    {
        return [
            'id' => (int) $t['id'],
            'name' => $t['name'],
            'tier' => $t['tier'],
            'start_date' => $t['start_date'],
            'end_date' => $t['end_date'],
            'city' => $t['city'] ?? null,
            'venue' => $t['venue_name'] ?? null,
            'field_size' => isset($t['field_size']) && $t['field_size'] !== null ? (int) $t['field_size'] : null,
            'is_ranking' => (bool) ($t['is_ranking'] ?? false),
            'entry_requirement' => $t['entry_requirement'] ?? null,
            'is_simulated' => (bool) $t['is_simulated'],
            'in_days' => GameDate::diffDays($today, (string) $t['start_date']),
            // Prize money ze stejného turnaje dřív, která se s koncem turnaje odečte ze žebříčku
            'defending' => $defending['pdc_order_of_merit'][(int) $t['id']] ?? null,
            'defending_protour' => $defending['protour_order_of_merit'][(int) $t['id']] ?? null,
        ];
    }
}
