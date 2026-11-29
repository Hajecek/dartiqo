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
        $pending = null;
        if ($career['active_event_id'] !== null) {
            $event = $this->db->fetch('SELECT * FROM career_events WHERE id = ? AND career_id = ?', [(int) $career['active_event_id'], $careerId]);
            if ($event !== null && $event['status'] === 'awaiting_user') {
                $pending = $this->decision($event, $careerId);
            }
        }
        $upcoming = $this->db->fetchAll(
            'SELECT e.id, e.game_date, e.type, e.status, e.requires_decision, e.title, e.career_tournament_id
             FROM career_events e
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
            ], $upcoming),
            'next_tournament' => $nextTournament === null ? null : self::tournament($nextTournament, $date),
            'registrations' => array_map(static fn (array $t): array => self::tournament($t, $date), $registrations),
            'world' => ['players' => $worldPlayers],
            'reference_snapshot' => json_decode((string) ($career['reference_snapshot'] ?? 'null'), true),
        ];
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
    private function decision(array $event, int $careerId): array
    {
        $tournament = null;
        if ($event['career_tournament_id'] !== null) {
            $row = $this->db->fetch('SELECT * FROM career_tournaments WHERE id = ? AND career_id = ?', [(int) $event['career_tournament_id'], $careerId]);
            $tournament = $row !== null ? self::tournament($row, (string) $event['game_date']) : null;
        }

        return [
            'event_id' => (int) $event['id'],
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
    private static function tournament(array $t, string $today): array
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
        ];
    }
}
