<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\CareerException;
use App\Career\Support\DeterministicRandom;
use App\Career\Support\GameDate;
use App\Core\Database;

/**
 * Turnaje herního světa: sestavení pole (QualificationEngine), losování a nasazení (DrawEngine),
 * kola rozložená do dní turnaje, simulace zápasů, prize money, žebříčky a Tour Card z Q-School.
 * Vše je deterministické ze seedu kariéry a idempotentní (opakované zpracování nic nezdvojí).
 */
final class TournamentEngine
{
    /** Simulační prize money (GBP) pro turnaje bez ověřených částek. V UI označené jako simulované. */
    public const SIMULATED_PRIZES = [
        'protour' => ['winner' => 15000, 'runner_up' => 10000, 'semi_final' => 5000, 'quarter_final' => 3500, 'last_16' => 2500, 'last_32' => 2000, 'last_64' => 1250],
        'european' => ['winner' => 30000, 'runner_up' => 12000, 'semi_final' => 8500, 'quarter_final' => 6000, 'last_16' => 4000, 'last_32' => 2500, 'last_64' => 1250],
        'major' => ['winner' => 100000, 'runner_up' => 50000, 'semi_final' => 25000, 'quarter_final' => 15000, 'last_16' => 10000, 'last_32' => 5000, 'last_64' => 3000, 'last_128' => 1500],
        'world_series' => ['winner' => 20000, 'runner_up' => 10000, 'semi_final' => 5000, 'quarter_final' => 2500, 'last_16' => 1250],
        'challenge' => ['winner' => 3000, 'runner_up' => 1500, 'semi_final' => 750, 'quarter_final' => 500, 'last_16' => 250, 'last_32' => 150, 'last_64' => 100],
        'development' => ['winner' => 2500, 'runner_up' => 1250, 'semi_final' => 600, 'quarter_final' => 400, 'last_16' => 200, 'last_32' => 125, 'last_64' => 75],
        'womens' => ['winner' => 2500, 'runner_up' => 1250, 'semi_final' => 600, 'quarter_final' => 400, 'last_16' => 200],
        'regional' => ['winner' => 300, 'runner_up' => 150, 'semi_final' => 75, 'quarter_final' => 40],
        'amateur' => ['winner' => 150, 'runner_up' => 75, 'semi_final' => 40],
        'other' => ['winner' => 1000, 'runner_up' => 500, 'semi_final' => 250, 'quarter_final' => 125],
        'qschool' => [],
    ];

    private readonly MatchSimulator $simulator;
    private readonly VisitSimulator $visits;
    public readonly QualificationEngine $qualification;

    public function __construct(
        private readonly Database $db,
        private readonly RankingEngine $rankings,
        private readonly FinanceEngine $finance,
        private readonly CareerChronicle $chronicle,
        private readonly CareerRules $rules,
    ) {
        $this->simulator = new MatchSimulator();
        $this->visits = new VisitSimulator();
        $this->qualification = new QualificationEngine($db, $rankings);
    }

    /**
     * Zahájení turnaje: pole, pavouk a naplánovaná kola. Idempotentní.
     *
     * @param array<string, mixed> $career
     */
    public function start(array $career, int $tournamentId, string $date): void
    {
        $careerId = (int) $career['id'];
        $t = $this->tournament($careerId, $tournamentId, true);
        if ($t['status'] !== 'scheduled') {
            return;
        }
        $user = $this->userPlayer($careerId);
        $prize = $t['prize_money'] !== null ? json_decode((string) $t['prize_money'], true) : null;
        $simulated = !is_array($prize) || $prize === [];
        $structure = $simulated ? 'knockout' : TournamentStages::structureFor($prize);
        $league = $this->leagueFormat((int) $t['season']);
        if ($structure === 'league') {
            $t['field_size'] = $league['players'];
        }
        $field = $this->field($career, $t, $user);
        // Formát s pevným počtem hráčů; když pole nesedí, hraje se pavouk
        if ($structure === 'league' && count($field) !== $league['players']) {
            $structure = 'knockout';
        }
        // Liga deseti hráčů: výplaty za 9. a 10. místo, které katalog (tabulka 2026) nemá, doplní odhad z pravidel
        if ($structure === 'league' && $league['eliminated'] > 0) {
            $extra = $this->rules->get('premier_league_extra_place_prizes', (int) $t['season'], []);
            foreach (is_array($extra) ? $extra : [] as $key => $amount) {
                if (!isset($prize[$key]) && (is_int($amount) || is_float($amount))) {
                    $prize[$key] = $amount;
                }
            }
        }
        if ($structure === 'groups' && !in_array(count($field), [16, 32, 64], true)) {
            $structure = 'knockout';
        }
        if (count($field) < 2) {
            $this->db->update('career_tournaments', ['status' => 'cancelled', 'entrants' => count($field)], 'id = :tid', ['tid' => $tournamentId]);
            $this->chronicle->news($careerId, $date, 'tournament', $t['name'] . ' se nekoná', 'Turnaj nemá dost hráčů.', 'cancel:' . $tournamentId);
            // Přihlášený hráč dostane zaplacené startovné zpět
            if ($user !== null && $this->db->fetch(
                'SELECT 1 FROM career_tournament_entries WHERE career_tournament_id = ? AND career_player_id = ? AND status = \'registered\'',
                [$tournamentId, (int) $user['id']]
            ) !== null) {
                $this->finance->refundEntry($career, $t, $date);
            }

            return;
        }
        $rng = DeterministicRandom::for((int) $career['simulation_seed'], 'draw', (string) $tournamentId);
        $days = max(1, GameDate::diffDays((string) $t['start_date'], (string) $t['end_date']) + 1);
        $format = $t['format'] !== null ? (json_decode((string) $t['format'], true) ?: []) : [];
        $groups = [];
        $slots = [];
        if ($structure === 'groups') {
            $groups = TournamentStages::groups($field, $rng);
            $groupDays = max(1, min($days - 1, intdiv($days * 4, 9)));
            $specs = [];
            foreach (array_keys(TournamentStages::GROUP_MATCHDAYS) as $i) {
                $specs[] = ['stage' => 'group', 'stage_no' => $i + 1, 'result_key' => 'group', 'name' => 'Skupiny: ' . ($i + 1) . '. kolo',
                    'legs' => 5, 'sets' => 1, 'offset' => (int) round($i * max(0, $groupDays - 1) / 2)];
            }
            $specs = array_merge($specs, $this->knockoutSpecs($t, count($groups) * 2, $format, min($groupDays, $days - 1), $days - 1));
        } elseif ($structure === 'league') {
            $nights = max(1, (int) $this->rules->get('premier_league_nights', (int) $t['season'], 16));
            $after = $league['after_night'];
            $specs = [];
            for ($n = 1; $n <= $nights; $n++) {
                $offset = (int) round(($n - 1) * ($days - 1) / $nights);
                // Vyřazovací večery: po posledním z nich (after) končí spodek tabulky, další rozhoduje o finálovém večeru
                $night = $n . '. večer' . ($after > 0 && $n >= $after ? ' (vyřazovací)' : '');
                foreach ([['night_qf', 'čtvrtfinále'], ['night_sf', 'semifinále'], ['night_final', 'finále']] as [$key, $label]) {
                    $specs[] = ['stage' => 'night', 'stage_no' => $n, 'result_key' => $key, 'name' => $night . ': ' . $label, 'legs' => 6, 'sets' => 1, 'offset' => $offset];
                }
            }
            $finals = $after > 0 ? 'Finálový večer' : 'Play-off';
            $specs[] = ['stage' => 'playoff', 'stage_no' => null, 'result_key' => 'semi_final', 'name' => $finals . ': semifinále', 'legs' => 10, 'sets' => 1, 'offset' => $days - 1];
            $specs[] = ['stage' => 'playoff', 'stage_no' => null, 'result_key' => 'runner_up', 'name' => $finals . ': finále', 'legs' => 11, 'sets' => 1, 'offset' => $days - 1];
        } else {
            $size = 2;
            while ($size < count($field)) {
                $size *= 2;
            }
            $slots = $this->draw($field, $size, $rng);
            $specs = $this->knockoutSpecs($t, $size, $format, 0, $days - 1);
        }

        $roundIds = [];
        $roundDates = [];
        foreach ($specs as $i => $spec) {
            $r = $i + 1;
            $roundDates[$r] = GameDate::addDays((string) $t['start_date'], $spec['offset']);
            $roundIds[$r] = $this->db->insert('career_tournament_rounds', [
                'career_id' => $careerId,
                'career_tournament_id' => $tournamentId,
                'round_no' => $r,
                'stage' => $spec['stage'],
                'stage_no' => $spec['stage_no'],
                'result_key' => $spec['result_key'],
                'name' => $spec['name'],
                'legs_to_win' => $spec['legs'],
                'sets_to_win' => $spec['sets'],
                'scheduled_date' => $roundDates[$r],
            ]);
            $this->db->query(
                'INSERT IGNORE INTO career_events (career_id, game_date, sequence, type, status, requires_decision, career_tournament_id, title, payload, event_key)
                 VALUES (?, ?, ?, \'round\', \'pending\', 0, ?, ?, ?, ?)',
                [$careerId, $roundDates[$r], 60 + $r, $tournamentId, mb_substr($t['name'] . ': ' . $spec['name'], 0, 200), json_encode(['round_id' => $roundIds[$r]]), 'round:' . $roundIds[$r]]
            );
        }
        if ($structure === 'groups') {
            // Všechny zápasy skupin jsou známé předem (každý s každým)
            foreach ($groups as $g => $members) {
                foreach (TournamentStages::GROUP_MATCHDAYS as $md => $pairs) {
                    foreach ($pairs as $k => [$x, $y]) {
                        $this->createMatch($careerId, $tournamentId, $roundIds[$md + 1], $md + 1, $g * 2 + $k, $members[$x], $members[$y], $user, $roundDates[$md + 1], $g + 1);
                    }
                }
            }
        } elseif ($structure === 'league') {
            $this->db->update('career_tournaments', ['league_seeds' => json_encode($field)], 'id = :tid', ['tid' => $tournamentId]);
            $pairs = count($field) === TournamentStages::LEAGUE_SIZE ? TournamentStages::nightPairs($field, 1) : TournamentStages::tenPlayerNightPairs($field, 1);
            foreach ($pairs as $k => [$a, $b]) {
                $this->createMatch($careerId, $tournamentId, $roundIds[1], 1, $k, $a, $b, $user, $roundDates[1]);
            }
        } else {
            for ($i = 0; $i < count($slots); $i += 2) {
                $this->createMatch($careerId, $tournamentId, $roundIds[1], 1, intdiv($i, 2), $slots[$i], $slots[$i + 1], $user, (string) $t['start_date']);
            }
        }
        $this->db->update('career_tournaments', [
            'status' => 'in_progress',
            'structure' => $structure,
            'entrants' => count($field),
            'prize_money' => json_encode($simulated ? (self::SIMULATED_PRIZES[$t['tier']] ?? []) : $prize),
            'prize_simulated' => $simulated ? 1 : 0,
        ], 'id = :tid', ['tid' => $tournamentId]);

        if ($user !== null && in_array((int) $user['id'], $field, true)) {
            $this->finance->travel($career, $t, $date);
            $this->chronicle->news($careerId, $date, 'tournament', 'Začíná ' . $t['name'], 'Jsi v poli ' . count($field) . ' hráčů.', 'start-user:' . $tournamentId, 2, true);
        }
    }

    /**
     * Odehraje kolo. Když v něm má zápas uživatel a ještě nerozhodl, vrátí 'awaiting_user'.
     *
     * @param array<string, mixed> $career
     */
    public function playRound(array $career, int $roundId, string $date): string
    {
        $careerId = (int) $career['id'];
        $round = $this->db->fetch('SELECT * FROM career_tournament_rounds WHERE id = ? AND career_id = ? FOR UPDATE', [$roundId, $careerId]);
        if ($round === null || $round['status'] === 'completed') {
            return 'resolved';
        }
        $t = $this->tournament($careerId, (int) $round['career_tournament_id']);
        if ($t['status'] !== 'in_progress') {
            return 'resolved';
        }
        $this->db->query('UPDATE career_tournament_rounds SET status = \'in_progress\' WHERE id = ?', [$roundId]);
        $matches = $this->db->fetchAll('SELECT * FROM career_matches WHERE round_id = ? ORDER BY slot', [$roundId]);
        foreach ($matches as $m) {
            if ($m['status'] !== 'scheduled') {
                continue;
            }
            if ((int) $m['is_user'] === 1) {
                continue;
            }
            $this->simulateMatch($career, $t, $round, $m, $date);
        }
        $userMatch = $this->db->fetch('SELECT * FROM career_matches WHERE round_id = ? AND is_user = 1 AND status IN (\'scheduled\', \'in_progress\')', [$roundId]);
        if ($userMatch !== null) {
            return 'awaiting_user';
        }

        return $this->finishRound($career, $t, $round, $date);
    }

    /**
     * Rozhodnutí o zápase uživatele: simulovat nebo odstoupit. (Odehrání řeší MatchEngine.)
     *
     * @param array<string, mixed> $career
     */
    public function resolveUserMatch(array $career, int $roundId, string $choice, string $date): void
    {
        $careerId = (int) $career['id'];
        $round = $this->db->fetch('SELECT * FROM career_tournament_rounds WHERE id = ? AND career_id = ?', [$roundId, $careerId]);
        $m = $this->db->fetch('SELECT * FROM career_matches WHERE round_id = ? AND is_user = 1 FOR UPDATE', [$roundId]);
        if ($round === null || $m === null) {
            throw new CareerException('Zápas nenalezen.', 404, 'not_found');
        }
        $t = $this->tournament($careerId, (int) $round['career_tournament_id']);
        if ($m['status'] === 'completed' || $m['status'] === 'walkover') {
            $this->finishRound($career, $t, $round, $date);

            return;
        }
        if ($choice === 'withdraw') {
            $user = $this->userPlayer($careerId);
            $winner = (int) $m['player1_id'] === (int) $user['id'] ? (int) $m['player2_id'] : (int) $m['player1_id'];
            $this->db->update('career_matches', ['status' => 'walkover', 'winner_id' => $winner, 'game_date' => $date, 'state' => null], 'id = :mid', ['mid' => (int) $m['id']]);
            $this->chronicle->news($careerId, $date, 'match', 'Odstoupil jsi ze zápasu: ' . $t['name'], null, 'withdraw:' . $m['id'], 1, true);
        } else {
            $this->simulateMatch($career, $t, $round, $m, $date, $this->resumeFrom($m));
        }
        $this->finishRound($career, $t, $round, $date);
    }

    /**
     * Zápas uživatele odehraný v aplikaci skončil: dosimulovat kolo a pokračovat pavoukem.
     *
     * @param array<string, mixed> $career
     */
    public function afterPlayedMatch(array $career, int $matchId, string $date): void
    {
        $m = $this->db->fetch('SELECT * FROM career_matches WHERE id = ? AND career_id = ?', [$matchId, (int) $career['id']]);
        $round = $this->db->fetch('SELECT * FROM career_tournament_rounds WHERE id = ?', [(int) $m['round_id']]);
        $t = $this->tournament((int) $career['id'], (int) $round['career_tournament_id']);
        $this->applyForm((int) $career['id'], $m, $date);
        $this->finishRound($career, $t, $round, $date);
    }

    /** @param array<string, mixed> $career */
    private function finishRound(array $career, array $t, array $round, string $date): string
    {
        $careerId = (int) $career['id'];
        $open = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_matches WHERE round_id = ? AND status IN (\'scheduled\', \'in_progress\')', [(int) $round['id']])['n'] ?? 0);
        if ($open > 0) {
            return 'awaiting_user';
        }
        $this->db->query('UPDATE career_tournament_rounds SET status = \'completed\' WHERE id = ?', [(int) $round['id']]);
        $this->db->query('UPDATE career_events SET status = \'resolved\', resolution = ?, resolved_on_game_date = ? WHERE career_id = ? AND event_key = ? AND status <> \'resolved\'', [json_encode(['round' => 'completed']), $date, $careerId, 'round:' . $round['id']]);
        $matches = $this->db->fetchAll('SELECT * FROM career_matches WHERE round_id = ? ORDER BY slot', [(int) $round['id']]);
        $next = $this->db->fetch('SELECT * FROM career_tournament_rounds WHERE career_tournament_id = ? AND round_no = ?', [(int) $t['id'], (int) $round['round_no'] + 1]);
        if ($next === null) {
            $this->complete($career, $t, $matches[0] ?? null, $date);

            return 'resolved';
        }
        $user = $this->userPlayer($careerId);
        $tid = (int) $t['id'];
        $stage = (string) $round['stage'];
        $nextStage = (string) $next['stage'];
        if ($round['result_key'] === 'night_final' && isset($matches[0]['winner_id'])) {
            $this->nightWinnerNews($careerId, $t, $round, (int) $matches[0]['winner_id'], $user, $date);
        }
        if ($nextStage === 'group') {
            return 'resolved'; // zápasy skupin vznikly při startu
        }
        if ($stage === 'group') {
            $qualified = array_map(static fn (array $table): array => [$table[0]['player_id'], $table[1]['player_id']], array_values($this->groupTables($tid)));
            foreach (TournamentStages::knockoutFromGroups($qualified) as $slot => [$a, $b]) {
                $this->createMatch($careerId, $tid, (int) $next['id'], (int) $next['round_no'], $slot, $a, $b, $user, (string) $next['scheduled_date']);
            }
            $this->stageNews($careerId, $t, $user, array_merge(...$qualified), 'Postup ze skupiny', 'groups-done:' . $tid, $date);

            return 'resolved';
        }
        if ($nextStage === 'night' && (int) $next['stage_no'] !== (int) $round['stage_no']) {
            $nights = (int) $this->db->fetch('SELECT MAX(stage_no) AS n FROM career_tournament_rounds WHERE career_tournament_id = ? AND stage = \'night\'', [$tid])['n'];
            $seeds = $this->leagueSeeds($tid);
            $nextNight = (int) $next['stage_no'];
            if (count($seeds) === TournamentStages::LEAGUE_SIZE) {
                $standings = TournamentStages::isStandingsNight($nextNight, $nights) ? array_column($this->leagueTable($tid), 'player_id') : [];
                $pairs = TournamentStages::nightPairs($seeds, $nextNight, $nights, $standings);
            } else {
                $format = $this->leagueFormat((int) $t['season']);
                if ($format['after_night'] > 0 && $nextNight > $format['after_night']) {
                    // Po vyřazení hraje zbylá osmička pavouk podle tabulky (1.–8., 4.–5., 2.–7., 3.–6.)
                    $table = $this->leagueTable($tid);
                    if ($nextNight === $format['after_night'] + 1) {
                        $out = array_values(array_filter($table, static fn (array $r): bool => $r['eliminated']));
                        $this->eliminationNews($careerId, $t, $user, array_column($out, 'player_id'), $format['after_night'], $date);
                    }
                    $standings = array_column(array_filter($table, static fn (array $r): bool => !$r['eliminated']), 'player_id');
                    $pairs = TournamentStages::standingsPairs(array_slice($standings, 0, TournamentStages::LEAGUE_SIZE));
                } else {
                    $pairs = TournamentStages::tenPlayerNightPairs($seeds, $nextNight);
                }
            }
            foreach ($pairs as $slot => [$a, $b]) {
                $this->createMatch($careerId, $tid, (int) $next['id'], (int) $next['round_no'], $slot, $a, $b, $user, (string) $next['scheduled_date']);
            }

            return 'resolved';
        }
        if ($stage === 'night' && $nextStage === 'playoff') {
            $top = array_column(array_slice($this->leagueTable($tid), 0, TournamentStages::LEAGUE_PLAYOFF), 'player_id');
            $this->createMatch($careerId, $tid, (int) $next['id'], (int) $next['round_no'], 0, $top[0], $top[3], $user, (string) $next['scheduled_date']);
            $this->createMatch($careerId, $tid, (int) $next['id'], (int) $next['round_no'], 1, $top[1], $top[2], $user, (string) $next['scheduled_date']);
            $this->stageNews($careerId, $t, $user, $top, $this->leagueFormat((int) $t['season'])['after_night'] > 0 ? 'Postup na finálový večer' : 'Postup do play-off', 'playoff:' . $tid, $date);

            return 'resolved';
        }
        for ($i = 0; $i < count($matches); $i += 2) {
            $a = $matches[$i]['winner_id'] !== null ? (int) $matches[$i]['winner_id'] : null;
            $b = isset($matches[$i + 1]) && $matches[$i + 1]['winner_id'] !== null ? (int) $matches[$i + 1]['winner_id'] : null;
            $this->createMatch($careerId, (int) $t['id'], (int) $next['id'], (int) $next['round_no'], intdiv($i, 2), $a, $b, $user, (string) $next['scheduled_date']);
        }
        // Další kolo téhož dne se odehraje hned (událost má stejné datum a vyšší pořadí)
        return 'resolved';
    }

    /**
     * Konec turnaje: prize money (transakce, právě jednou), žebříčky, trofeje, zprávy, forma.
     *
     * @param array<string, mixed> $career
     */
    private function complete(array $career, array $t, ?array $final, string $date): void
    {
        $careerId = (int) $career['id'];
        $tid = (int) $t['id'];
        $season = (int) $t['season'];
        $t = $this->tournament($careerId, $tid);
        $prize = json_decode((string) ($t['prize_money'] ?? 'null'), true) ?: [];
        $systems = $this->rankings->systemsFor($t);
        $user = $this->userPlayer($careerId);
        $userId = $user !== null ? (int) $user['id'] : 0;
        $results = $this->results($tid);
        $winnerId = $final !== null && $final['winner_id'] !== null ? (int) $final['winner_id'] : null;

        foreach ($results as $playerId => $resultKey) {
            $amount = isset($prize[$resultKey]) && (is_int($prize[$resultKey]) || is_float($prize[$resultKey])) ? (float) $prize[$resultKey] : null;
            if ($amount === null || $amount <= 0) {
                continue;
            }
            foreach ($systems as $system) {
                $this->rankings->credit($careerId, $playerId, $tid, $system, $resultKey, $amount, $date, $this->rankings->expiresOn($system, $date, $season), 'pm:' . $tid . ':' . $playerId . ':' . $system);
            }
            $this->db->query('UPDATE career_player_attributes SET career_earnings = career_earnings + ? WHERE career_player_id = ?', [$amount, $playerId]);
            if ($playerId === $userId) {
                $this->finance->book($careerId, $date, 'prize_money', $amount, 'Prize money: ' . $t['name'] . ' (' . self::resultLabel($resultKey) . ')', 'prize:' . $tid, (bool) $t['prize_simulated'], $systems !== [], $tid);
            }
        }
        $bonus = $prize['night_winner_bonus'] ?? null;
        if ((is_int($bonus) || is_float($bonus)) && $bonus > 0) {
            foreach ($this->nightWins($tid) as $playerId => $wins) {
                $amount = (float) $bonus * $wins;
                foreach ($systems as $system) {
                    $this->rankings->credit($careerId, $playerId, $tid, $system, 'night_winner_bonus', $amount, $date, $this->rankings->expiresOn($system, $date, $season), 'pmb:' . $tid . ':' . $playerId . ':' . $system);
                }
                $this->db->query('UPDATE career_player_attributes SET career_earnings = career_earnings + ? WHERE career_player_id = ?', [$amount, $playerId]);
                if ($playerId === $userId) {
                    $this->finance->book($careerId, $date, 'prize_money', $amount, 'Bonus za vítězství večera: ' . $t['name'] . ' (' . $wins . '×)', 'prize-bonus:' . $tid, (bool) $t['prize_simulated'], $systems !== [], $tid);
                }
            }
        }
        foreach ($systems as $system) {
            $this->rankings->recompute($careerId, $system, $date);
        }
        $this->db->update('career_tournaments', ['status' => 'completed', 'winner_player_id' => $winnerId], 'id = :tid', ['tid' => $tid]);
        if ($winnerId !== null) {
            $this->db->query('UPDATE career_player_attributes SET titles = titles + 1 WHERE career_player_id = ?', [$winnerId]);
            $winner = $this->db->fetch('SELECT first_name, last_name FROM career_players WHERE id = ?', [$winnerId]);
            $runnerUp = $final !== null ? ((int) $final['player1_id'] === $winnerId ? $final['player2_id'] : $final['player1_id']) : null;
            $ru = $runnerUp !== null ? $this->db->fetch('SELECT first_name, last_name FROM career_players WHERE id = ?', [(int) $runnerUp]) : null;
            $score = $final !== null ? self::scoreLine($final, $winnerId) : '';
            $this->chronicle->news($careerId, $date, 'result', $winner['first_name'] . ' ' . $winner['last_name'] . ' vyhrál ' . $t['name'],
                $ru !== null ? 'Ve finále porazil ' . $ru['first_name'] . ' ' . $ru['last_name'] . ' ' . $score . '.' : null,
                'winner:' . $tid, in_array($t['tier'], ['major'], true) ? 3 : 1, $winnerId === $userId);
        }
        if ($userId > 0 && isset($results[$userId])) {
            $key = $results[$userId];
            if ($key === 'winner') {
                $this->chronicle->achievement($careerId, $date, 'title', 'Titul: ' . $t['name'], 'Vítězství v turnaji ' . $t['name'] . '.', 'title:' . $tid, $tid);
                $this->chronicle->achievement($careerId, $date, 'first_title', 'První titul v kariéře', $t['name'], 'first_title');
                if ($t['tier'] === 'major') {
                    $this->chronicle->achievement($careerId, $date, 'major', 'Vítěz majoru', $t['name'], 'major:' . $tid, $tid);
                }
                $this->finance->winBonus($careerId, $date, $tid, (string) $t['name']);
            } else {
                $this->chronicle->news($careerId, $date, 'result', $t['name'] . ': ' . self::resultLabel($key), null, 'user-result:' . $tid, 1, true);
            }
            if ($key === 'runner_up') {
                $this->chronicle->achievement($careerId, $date, 'final', 'První finále', $t['name'], 'first_final');
            }
        }
        if ($t['tier'] === 'qschool') {
            $this->qschoolCards($career, $t, $results, $date);
        }
        $this->formAfterTournament($careerId, $tid, $date);
        $this->userMilestones($career, $date);
    }

    /** @param array<string, mixed> $career */
    private function userMilestones(array $career, string $date): void
    {
        $careerId = (int) $career['id'];
        $user = $this->userPlayer($careerId);
        if ($user === null) {
            return;
        }
        $pos = $this->rankings->positions($careerId, 'pdc_order_of_merit')[(int) $user['id']] ?? null;
        foreach ([128 => 'Top 128 PDC Order of Merit', 64 => 'Top 64 PDC Order of Merit', 32 => 'Top 32 PDC Order of Merit', 16 => 'Top 16 PDC Order of Merit', 1 => 'Světová jednička'] as $limit => $title) {
            if ($pos !== null && $pos <= $limit) {
                $this->chronicle->achievement($careerId, $date, 'ranking', $title, 'Pozice ' . $pos . '.', 'rank:' . $limit);
            }
        }
    }

    /**
     * Q-School: Tour Card dostanou nejlepší hráči bez karty (podle dosaženého kola, pak průměru).
     *
     * @param array<string, mixed> $career
     * @param array<int, string> $results
     */
    private function qschoolCards(array $career, array $t, array $results, string $date): void
    {
        $careerId = (int) $career['id'];
        $season = (int) $t['season'];
        $holders = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_players WHERE career_id = ? AND status = \'active\' AND tour_card_until >= ?', [$careerId, $season])['n'] ?? 0);
        $total = (int) $this->rules->get('tour_card_count', $season, 128);
        // Doplnit do 128 karet, ale vždy aspoň minimum (aby měl i nový hráč šanci)
        $cards = max((int) $this->rules->get('qschool_min_cards', $season, 8), $total - $holders);
        $order = array_flip(array_reverse(array_merge(['winner', 'runner_up', 'semi_final', 'quarter_final'], array_map(static fn (int $n): string => 'last_' . $n, [16, 32, 64, 128, 256, 512, 1024]))));
        $avg = [];
        foreach ($this->db->fetchAll('SELECT player1_id, player2_id, p1_average, p2_average FROM career_matches WHERE career_tournament_id = ?', [(int) $t['id']]) as $m) {
            foreach ([['player1_id', 'p1_average'], ['player2_id', 'p2_average']] as [$p, $a]) {
                if ($m[$p] !== null && $m[$a] !== null) {
                    $avg[(int) $m[$p]][] = (float) $m[$a];
                }
            }
        }
        $ranked = array_keys($results);
        usort($ranked, static function (int $x, int $y) use ($results, $order, $avg): int {
            $ox = $order[$results[$x]] ?? -1;
            $oy = $order[$results[$y]] ?? -1;
            if ($ox !== $oy) {
                return $oy <=> $ox;
            }
            $ax = isset($avg[$x]) ? array_sum($avg[$x]) / count($avg[$x]) : 0;
            $ay = isset($avg[$y]) ? array_sum($avg[$y]) / count($avg[$y]) : 0;

            return $ay <=> $ax;
        });
        $user = $this->userPlayer($careerId);
        $years = (int) $this->rules->get('tour_card_years', $season, 2);
        $given = 0;
        foreach ($ranked as $pid) {
            if ($given >= $cards) {
                break;
            }
            $p = $this->db->fetch('SELECT id, tour_card_until FROM career_players WHERE id = ?', [$pid]);
            if ($p['tour_card_until'] !== null && (int) $p['tour_card_until'] >= $season) {
                continue;
            }
            $this->db->update('career_players', ['tour_card_until' => $season + $years - 1, 'tour_card_route' => $season . ' Q-School'], 'id = :pid', ['pid' => $pid]);
            $given++;
            if ($user !== null && $pid === (int) $user['id']) {
                $this->chronicle->achievement($careerId, $date, 'tour_card', 'Tour Card z Q-School', 'Karta platí na sezóny ' . $season . '–' . ($season + $years - 1) . '.', 'tour_card:' . $season);
                $this->chronicle->news($careerId, $date, 'tour_card', 'Získal jsi PDC Tour Card!', 'Q-School ' . $season . ' ti otevřela profesionální okruh.', 'tc-user:' . $season, 3, true);
            }
        }
        $this->chronicle->news($careerId, $date, 'tour_card', 'Q-School rozdala ' . $given . ' Tour Card', null, 'qschool-cards:' . $t['id']);
        if ($user !== null && isset($results[(int) $user['id']]) && ($this->db->fetch('SELECT tour_card_until FROM career_players WHERE id = ?', [(int) $user['id']])['tour_card_until'] ?? null) < $season) {
            $this->chronicle->news($careerId, $date, 'tour_card', 'Tour Card tentokrát nevyšla', 'Zkus Challenge Tour, nebo Q-School příští rok.', 'tc-miss:' . $season, 2, true);
        }
    }

    // ───────────── pole hráčů a losování ─────────────

    /**
     * QualificationEngine: kdo hraje. Uživatel podle přihlášky, u turnajů na pozvánku podle žebříčku.
     *
     * @param array<string, mixed> $career
     * @param array<string, mixed>|null $user
     * @return list<int> id hráčů seřazená podle nasazení
     */
    private function field(array $career, array $t, ?array $user): array
    {
        $careerId = (int) $career['id'];
        $season = (int) $t['season'];
        // Turnaje na pozvánku: pole podle kvalifikačních pravidel z žebříčků
        $rule = $this->qualification->ruleFor($t);
        if ($rule !== null) {
            return $this->qualifiedField($career, $t, $user, $rule);
        }
        $size = (int) ($t['field_size'] ?? 0) ?: self::defaultField((string) $t['tier']);
        $minAge = (int) $this->rules->get('min_age', $season, 16);
        $players = $this->db->fetchAll(
            'SELECT p.id, p.is_user, p.tour_card_until, p.birth_date, a.three_dart_average
             FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id
             WHERE p.career_id = ? AND p.status = \'active\'',
            [$careerId]
        );
        $order = $this->seedOrder($careerId, (string) $t['tier']);
        $hasCard = static fn (array $p): bool => $p['tour_card_until'] !== null && (int) $p['tour_card_until'] >= $season;
        $age = static fn (array $p): ?int => GameDate::ageOn($p['birth_date'], (string) $t['start_date']);
        $userRegistered = $user !== null && $this->db->fetch(
            'SELECT 1 FROM career_tournament_entries WHERE career_tournament_id = ? AND career_player_id = ? AND status = \'registered\'',
            [(int) $t['id'], (int) $user['id']]
        ) !== null;

        $pool = array_values(array_filter($players, function (array $p) use ($t, $hasCard, $age, $minAge, $season): bool {
            if ((int) $p['is_user'] === 1) {
                return false;
            }
            $a = $age($p);
            if ($a !== null && $a < $minAge) {
                return false;
            }

            return match ($t['tier']) {
                'protour', 'european' => $hasCard($p),
                'major', 'world_series' => true,
                'qschool', 'challenge' => !$hasCard($p),
                'development' => !$hasCard($p) && $a !== null && $a <= (int) $this->rules->get('development_max_age', $season, 23),
                'womens' => false,
                default => !$hasCard($p),
            };
        }));
        usort($pool, static fn (array $x, array $y): int => [$order[(int) $x['id']] ?? PHP_INT_MAX, -(float) $x['three_dart_average']] <=> [$order[(int) $y['id']] ?? PHP_INT_MAX, -(float) $y['three_dart_average']]);
        $rng = DeterministicRandom::for((int) $career['simulation_seed'], 'field', (string) $t['id']);
        if ($t['tier'] === 'european' && count($pool) > $size) {
            // Top 16 nasazených + zbytek pole z ostatních držitelů karty (kvalifikace)
            $seeded = array_slice($pool, 0, 16);
            $rest = array_slice($pool, 16);
            $picked = [];
            while (count($picked) < $size - 16 && $rest !== []) {
                $i = $rng->int(0, count($rest) - 1);
                $picked[] = $rest[$i];
                array_splice($rest, $i, 1);
            }
            $pool = array_merge($seeded, $picked);
        } elseif (in_array($t['tier'], ['regional', 'amateur', 'other', 'challenge', 'development'], true) && count($pool) > $size) {
            // Otevřené turnaje: přijede náhodná část scény, ne vždy těch samých N nejlepších
            $candidates = $pool;
            $picked = [];
            while (count($picked) < $size && $candidates !== []) {
                $i = $rng->int(0, count($candidates) - 1);
                $picked[] = $candidates[$i];
                array_splice($candidates, $i, 1);
            }
            usort($picked, static fn (array $x, array $y): int => [$order[(int) $x['id']] ?? PHP_INT_MAX, -(float) $x['three_dart_average']] <=> [$order[(int) $y['id']] ?? PHP_INT_MAX, -(float) $y['three_dart_average']]);
            $pool = $picked;
        }
        $ids = array_map(static fn (array $p): int => (int) $p['id'], $pool);

        if ($user !== null) {
            $uid = (int) $user['id'];
            $invited = false;
            if ($t['entry_requirement'] === 'invitation') {
                // Pozvánka: uživatel by se do pole vešel podle žebříčku
                $rank = $order[$uid] ?? null;
                $cut = $ids[$size - 1] ?? null;
                $invited = $rank !== null && ($cut === null || $rank < ($order[$cut] ?? PHP_INT_MAX));
                if ($invited) {
                    $this->db->query(
                        'INSERT INTO career_tournament_entries (career_id, career_tournament_id, career_player_id, status, decided_on_game_date) VALUES (?, ?, ?, \'registered\', ?)
                         ON DUPLICATE KEY UPDATE status = \'registered\'',
                        [$careerId, (int) $t['id'], $uid, (string) $t['start_date']]
                    );
                    $this->chronicle->news($careerId, (string) $t['start_date'], 'invitation', 'Pozvánka na ' . $t['name'], 'Díky postavení v žebříčku hraješ v poli ' . $size . ' hráčů.', 'invite:' . $t['id'], 2, true);
                }
            }
            if ($userRegistered || $invited) {
                $ids = array_slice($ids, 0, $size - 1);
                $ids[] = $uid;
                usort($ids, static fn (int $x, int $y): int => ($order[$x] ?? PHP_INT_MAX) <=> ($order[$y] ?? PHP_INT_MAX));
            }
        }

        return array_slice($ids, 0, $size);
    }

    /**
     * Pole majoru z kvalifikace. Uživatel v něm je jen tehdy, když se kvalifikoval (pozvánka + zpráva).
     *
     * @return list<int> seřazené podle nasazení (PDC Order of Merit)
     */
    private function qualifiedField(array $career, array $t, ?array $user, array $rule): array
    {
        $careerId = (int) $career['id'];
        $result = $this->qualification->select($careerId, $t, $rule);
        $size = min((int) $rule['field_size'], (int) ($t['field_size'] ?? 0) ?: (int) $rule['field_size']);
        $declined = $user !== null && $this->db->fetch(
            'SELECT 1 FROM career_tournament_entries WHERE career_tournament_id = ? AND career_player_id = ? AND status IN (\'declined\', \'withdrawn\')',
            [(int) $t['id'], (int) $user['id']]
        ) !== null;
        $ids = array_slice(array_values(array_filter($result['ids'], static fn (int $pid): bool => !$declined || $pid !== (int) $user['id'])), 0, $size);
        // Přihlášený hráč (European Tour s Tour Card) bere kvalifikační místo, pokud nepostoupil z žebříčku
        if ($user !== null && !in_array((int) $user['id'], $ids, true) && $this->db->fetch(
            'SELECT 1 FROM career_tournament_entries WHERE career_tournament_id = ? AND career_player_id = ? AND status = \'registered\'',
            [(int) $t['id'], (int) $user['id']]
        ) !== null) {
            $last = count($ids) >= $size ? array_pop($ids) : null;
            $ids[] = (int) $user['id'];
            $result['via'][(int) $user['id']] = 'Kvalifikace držitelů Tour Card';
            unset($result['via'][$last ?? 0]);
        }
        if ($user !== null && in_array((int) $user['id'], $ids, true)) {
            $this->db->query(
                'INSERT INTO career_tournament_entries (career_id, career_tournament_id, career_player_id, status, decided_on_game_date) VALUES (?, ?, ?, \'registered\', ?)
                 ON DUPLICATE KEY UPDATE status = \'registered\'',
                [$careerId, (int) $t['id'], (int) $user['id'], (string) $t['start_date']]
            );
            $this->chronicle->news($careerId, (string) $t['start_date'], 'invitation', 'Kvalifikace na ' . $t['name'],
                'Postupuješ: ' . $result['via'][(int) $user['id']] . '. V poli je ' . count($ids) . ' hráčů.', 'invite:' . $t['id'], 3, true);
        }
        $order = $this->seedOrder($careerId, 'major');
        usort($ids, static fn (int $x, int $y): int => [$order[$x] ?? PHP_INT_MAX, $x] <=> [$order[$y] ?? PHP_INT_MAX, $y]);

        return $ids;
    }

    /** @return array<int, int> pořadí pro nasazení (nižší = výš) */
    private function seedOrder(int $careerId, string $tier): array
    {
        $systems = match ($tier) {
            'protour' => ['protour_order_of_merit', 'pdc_order_of_merit'],
            'challenge' => ['challenge_tour_order_of_merit', 'pdc_order_of_merit'],
            'development' => ['development_tour_order_of_merit'],
            'qschool', 'regional', 'amateur', 'other' => ['regional_order_of_merit'],
            default => ['pdc_order_of_merit'],
        };
        $order = [];
        $offset = 0;
        foreach ($systems as $system) {
            $positions = $this->rankings->positions($careerId, $system);
            foreach ($positions as $pid => $pos) {
                $order[$pid] ??= $offset + $pos;
            }
            $offset += 10000;
        }

        return $order;
    }

    /**
     * DrawEngine: standardní pozice nasazených (1 a 2 se mohou potkat až ve finále),
     * volné postupy pro nejvýš nasazené, nenasazení rozlosovaní ze seedu.
     *
     * @param list<int> $field seřazené podle nasazení
     * @return list<int|null> sloty pavouka
     */
    private function draw(array $field, int $size, DeterministicRandom $rng): array
    {
        $positions = [1];
        while (count($positions) < $size) {
            $m = count($positions) * 2 + 1;
            $next = [];
            foreach ($positions as $p) {
                $next[] = $p;
                $next[] = $m - $p;
            }
            $positions = $next;
        }
        $seeds = $size >= 16 ? intdiv($size, 4) : 0;
        $byes = $size - count($field);
        $seeded = array_slice($field, 0, $seeds);
        $unseeded = array_slice($field, $seeds);
        for ($i = count($unseeded) - 1; $i > 0; $i--) {
            $j = $rng->int(0, $i);
            [$unseeded[$i], $unseeded[$j]] = [$unseeded[$j], $unseeded[$i]];
        }
        // Pořadí „seed čísel“ 1…size: nasazení drží svá čísla, volné postupy dostanou nejvyšší nasazení
        $bySeed = [];
        foreach ($seeded as $i => $pid) {
            $bySeed[$i + 1] = $pid;
        }
        $n = $seeds + 1;
        foreach ($unseeded as $pid) {
            $bySeed[$n++] = $pid;
        }
        // Prázdná místa (bye) patří soupeřům nejvýš nasazených: seed čísla size, size-1, …
        $slots = [];
        foreach ($positions as $i => $seedNumber) {
            $slots[$i] = $seedNumber > $size - $byes ? null : ($bySeed[$seedNumber] ?? null);
        }

        return $slots;
    }

    private function createMatch(int $careerId, int $tournamentId, int $roundId, int $roundNo, int $slot, ?int $a, ?int $b, ?array $user, string $date, ?int $groupNo = null): void
    {
        $isUser = $user !== null && in_array((int) $user['id'], [$a, $b], true) ? 1 : 0;
        $bye = $a === null || $b === null;
        $this->db->query(
            'INSERT IGNORE INTO career_matches (career_id, career_tournament_id, round_id, round_no, slot, group_no, player1_id, player2_id, winner_id, status, is_user, game_date)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$careerId, $tournamentId, $roundId, $roundNo, $slot, $groupNo, $a, $b, $bye ? ($a ?? $b) : null, $bye ? 'bye' : 'scheduled', $bye ? 0 : $isUser, $date]
        );
    }

    /**
     * Kola vyřazovacího pavouka rozložená do dní turnaje.
     *
     * @param array<string, mixed> $t
     * @param array<string, mixed> $format
     * @return list<array<string, mixed>>
     */
    private function knockoutSpecs(array $t, int $size, array $format, int $fromDay, int $toDay): array
    {
        $total = (int) log($size, 2);
        $toDay = max($fromDay, $toDay);
        $specs = [];
        for ($r = 1; $r <= $total; $r++) {
            [$legs, $sets] = self::roundFormat($t, $r, $total, $format);
            $remaining = intdiv($size, 2 ** ($r - 1));
            $specs[] = [
                'stage' => 'knockout', 'stage_no' => null,
                'result_key' => self::resultKey($remaining), 'name' => self::roundName($remaining),
                'legs' => $legs, 'sets' => $sets,
                'offset' => $total === 1 ? $fromDay : $fromDay + (int) round(($r - 1) * ($toDay - $fromDay) / ($total - 1)),
            ];
        }

        return $specs;
    }

    // ───────────── skupiny a liga ─────────────

    /**
     * Tabulky skupin (2 body za výhru).
     *
     * @return array<int, list<array<string, int>>> podle čísla skupiny
     */
    public function groupTables(int $tournamentId): array
    {
        $byGroup = [];
        $first = [];
        foreach ($this->db->fetchAll(
            'SELECT m.*, r.stage_no FROM career_matches m JOIN career_tournament_rounds r ON r.id = m.round_id
             WHERE m.career_tournament_id = ? AND r.stage = \'group\' ORDER BY m.group_no, r.stage_no, m.slot',
            [$tournamentId]
        ) as $m) {
            $g = (int) $m['group_no'];
            $byGroup[$g][] = $m;
            if ((int) $m['stage_no'] === 1) {
                $first[$g][] = $m;
            }
        }
        $tables = [];
        foreach ($byGroup as $g => $matches) {
            $points = [];
            foreach ($matches as $m) {
                if (in_array($m['status'], ['completed', 'walkover'], true) && $m['winner_id'] !== null) {
                    $points[(int) $m['winner_id']] = ($points[(int) $m['winner_id']] ?? 0) + 2;
                }
            }
            $tables[$g] = TournamentStages::table(TournamentStages::groupMembers($first[$g]), $points, $matches);
        }
        ksort($tables);

        return $tables;
    }

    /** @return list<int> hráči ligy podle nasazení (uložení při startu, u starších lig ze čtvrtfinále prvního večera) */
    private function leagueSeeds(int $tournamentId): array
    {
        $stored = $this->db->fetch('SELECT league_seeds FROM career_tournaments WHERE id = ?', [$tournamentId])['league_seeds'] ?? null;
        $seeds = $stored !== null ? json_decode((string) $stored, true) : null;
        if (is_array($seeds) && $seeds !== []) {
            return array_map('intval', $seeds);
        }

        return TournamentStages::leagueSeeds($this->db->fetchAll(
            'SELECT m.* FROM career_matches m JOIN career_tournament_rounds r ON r.id = m.round_id
             WHERE m.career_tournament_id = ? AND r.stage = \'night\' AND r.stage_no = 1 AND r.result_key = \'night_qf\'',
            [$tournamentId]
        ));
    }

    /**
     * Formát Premier League v sezóně: 8 hráčů (2026), nebo od 2027 10 hráčů s vyřazením po večeru after_night.
     *
     * @return array{players:int, after_night:int, eliminated:int}
     */
    private function leagueFormat(int $season): array
    {
        $players = (int) $this->rules->get('premier_league_players', $season, TournamentStages::LEAGUE_SIZE);
        if ($players !== TournamentStages::LEAGUE_SIZE + count(TournamentStages::TEN_PLAYER_NIGHTS[0][0])) {
            return ['players' => TournamentStages::LEAGUE_SIZE, 'after_night' => 0, 'eliminated' => 0];
        }
        $elimination = $this->rules->get('premier_league_elimination', $season, []);
        $after = is_array($elimination) ? (int) ($elimination['after_night'] ?? 0) : 0;
        $out = is_array($elimination) ? (int) ($elimination['eliminated'] ?? 0) : 0;
        $valid = $after > 0 && $after <= count(TournamentStages::TEN_PLAYER_NIGHTS) && $players - $out === TournamentStages::LEAGUE_SIZE;

        return ['players' => $players, 'after_night' => $valid ? $after : 0, 'eliminated' => $valid ? $out : 0];
    }

    /**
     * Ligová tabulka z večerů: body podle pravidla premier_league_night_points (vítěz, finalista, semifinalista).
     * Od 2027 po vyřazovacím večeru (15.) končí spodek tabulky; vyřazení zůstávají na posledních místech (eliminated = true).
     *
     * @return list<array<string, mixed>>
     */
    public function leagueTable(int $tournamentId): array
    {
        $t = $this->db->fetch('SELECT season FROM career_tournaments WHERE id = ?', [$tournamentId]);
        $season = (int) ($t['season'] ?? 0);
        $award = $this->rules->get('premier_league_night_points', $season, [5, 3, 2]);
        $award = is_array($award) && count($award) >= 3 ? array_map('intval', $award) : [5, 3, 2];
        $matches = $this->db->fetchAll(
            'SELECT m.*, r.result_key, r.stage_no FROM career_matches m JOIN career_tournament_rounds r ON r.id = m.round_id
             WHERE m.career_tournament_id = ? AND r.stage = \'night\'',
            [$tournamentId]
        );
        $seeds = $this->leagueSeeds($tournamentId);
        $points = static function (array $matches) use ($award): array {
            $points = [];
            foreach ($matches as $m) {
                if (!in_array($m['status'], ['completed', 'walkover'], true) || $m['winner_id'] === null) {
                    continue;
                }
                $winner = (int) $m['winner_id'];
                $loser = $winner === (int) $m['player1_id'] ? (int) $m['player2_id'] : (int) $m['player1_id'];
                if ($m['result_key'] === 'night_final') {
                    $points[$winner] = ($points[$winner] ?? 0) + $award[0];
                    $points[$loser] = ($points[$loser] ?? 0) + $award[1];
                } elseif ($m['result_key'] === 'night_sf') {
                    $points[$loser] = ($points[$loser] ?? 0) + $award[2];
                }
            }

            return $points;
        };
        $table = TournamentStages::table($seeds, $points($matches), $matches);
        $format = $this->leagueFormat($season);
        $eliminated = [];
        if ($format['eliminated'] > 0 && count($seeds) === $format['players']) {
            $decided = false;
            foreach ($matches as $m) {
                if ((int) $m['stage_no'] === $format['after_night'] && $m['result_key'] === 'night_final' && in_array($m['status'], ['completed', 'walkover'], true)) {
                    $decided = true;
                }
            }
            if ($decided) {
                $before = array_values(array_filter($matches, static fn (array $m): bool => (int) $m['stage_no'] <= $format['after_night']));
                $eliminated = array_column(array_slice(TournamentStages::table($seeds, $points($before), $before), -$format['eliminated']), 'player_id');
            }
        }

        return TournamentStages::withEliminated($table, $eliminated);
    }

    /**
     * Zpráva o vyřazení po vyřazovacím večeru.
     *
     * @param array<string, mixed> $t
     * @param list<int> $out
     */
    private function eliminationNews(int $careerId, array $t, ?array $user, array $out, int $night, string $date): void
    {
        if ($out === []) {
            return;
        }
        $names = [];
        foreach ($out as $pid) {
            $p = $this->db->fetch('SELECT first_name, last_name FROM career_players WHERE id = ?', [$pid]);
            $names[] = $p['first_name'] . ' ' . $p['last_name'];
        }
        $isUser = $user !== null && in_array((int) $user['id'], $out, true);
        $title = $isUser ? 'Konec v ' . $t['name'] . ' po ' . $night . '. večeru' : implode(' a ', $names) . ' končí v ' . $t['name'];
        $this->chronicle->news($careerId, $date, 'tournament', $title,
            'Po ' . $night . '. večeru vypadávají poslední dva z tabulky. Další večer hraje zbylá osmička o čtyři místa na finálovém večeru.',
            'league-out:' . $t['id'], 2, $isUser);
    }


    /** @return array<int, int> počet vyhraných večerů podle hráče */
    public function nightWins(int $tournamentId): array
    {
        $wins = [];
        foreach ($this->db->fetchAll(
            'SELECT m.winner_id FROM career_matches m JOIN career_tournament_rounds r ON r.id = m.round_id
             WHERE m.career_tournament_id = ? AND r.result_key = \'night_final\' AND m.winner_id IS NOT NULL',
            [$tournamentId]
        ) as $m) {
            $wins[(int) $m['winner_id']] = ($wins[(int) $m['winner_id']] ?? 0) + 1;
        }

        return $wins;
    }

    /** @param array<string, mixed> $t */
    private function nightWinnerNews(int $careerId, array $t, array $round, int $winnerId, ?array $user, string $date): void
    {
        $p = $this->db->fetch('SELECT first_name, last_name FROM career_players WHERE id = ?', [$winnerId]);
        $isUser = $user !== null && (int) $user['id'] === $winnerId;
        $this->chronicle->news($careerId, $date, 'result', ($isUser ? 'Vyhrál jsi ' : $p['first_name'] . ' ' . $p['last_name'] . ' vyhrál ') . $round['stage_no'] . '. večer: ' . $t['name'], null, 'night:' . $round['id'], 1, $isUser);
    }

    /**
     * Zpráva o postupu z první fáze (jen když v turnaji hraje uživatel).
     *
     * @param array<string, mixed> $t
     * @param list<int> $advanced
     */
    private function stageNews(int $careerId, array $t, ?array $user, array $advanced, string $title, string $key, string $date): void
    {
        if ($user === null) {
            return;
        }
        $uid = (int) $user['id'];
        $inTournament = $this->db->fetch('SELECT 1 FROM career_matches WHERE career_tournament_id = ? AND (player1_id = ? OR player2_id = ?) LIMIT 1', [(int) $t['id'], $uid, $uid]) !== null;
        if ($inTournament) {
            $through = in_array($uid, $advanced, true);
            $this->chronicle->news($careerId, $date, 'tournament', ($through ? $title . ': ' : 'Konec v první fázi: ') . $t['name'], null, $key, 2, true);
        }
    }

    // ───────────── simulace ─────────────

    /**
     * Rozehraný zápas uživatele jako výchozí bod simulace (skóre v legu, odehrané statistiky).
     *
     * @param array<string, mixed> $m
     * @return array<string, mixed>|null
     */
    private function resumeFrom(array $m): ?array
    {
        if ($m['status'] !== 'in_progress' || $m['state'] === null) {
            return null;
        }
        $state = json_decode((string) $m['state'], true) ?: [];
        // Zahájený zápas bez jediné šipky uživatele je pořád celý ke simulaci
        $thrown = $this->db->fetch('SELECT 1 FROM career_match_darts WHERE match_id = ? AND by_ai = 0 LIMIT 1', [(int) $m['id']]);
        if ($thrown === null) {
            return null;
        }
        $slots = $state['slots'] ?? [(int) $m['player1_id'], (int) $m['player2_id']];

        return VisitSimulator::fromState($state, $slots[0] === (int) $m['player1_id'] ? 0 : 1, (int) $m['active_slot']);
    }

    /** @return array{legs_to_win:int, sets_to_win:int, stage:float} */
    private function format(array $t, array $round): array
    {
        $roundsTotal = (int) ($this->db->fetch('SELECT MAX(round_no) AS n FROM career_tournament_rounds WHERE career_tournament_id = ?', [(int) $t['id']])['n'] ?? 1);

        return [
            'legs_to_win' => (int) $round['legs_to_win'],
            'sets_to_win' => (int) $round['sets_to_win'],
            'stage' => $roundsTotal > 0 ? (int) $round['round_no'] / $roundsTotal : 0,
        ];
    }

    /**
     * Předpověď zápasu uživatele z aktuálního stavu (Monte Carlo modelem VisitSimulator), z pohledu uživatele.
     *
     * @param array<string, mixed> $career
     * @return array<string, mixed>
     */
    public function forecastUserMatch(array $career, int $matchId): array
    {
        $careerId = (int) $career['id'];
        $m = $this->db->fetch('SELECT * FROM career_matches WHERE id = ? AND career_id = ? AND is_user = 1', [$matchId, $careerId]);
        if ($m === null) {
            throw new CareerException('Zápas nenalezen.', 404, 'not_found');
        }
        if (!in_array($m['status'], ['scheduled', 'in_progress'], true)) {
            throw new CareerException('Zápas už skončil.', 409, 'match_finished');
        }
        $round = $this->db->fetch('SELECT * FROM career_tournament_rounds WHERE id = ?', [(int) $m['round_id']]);
        $t = $this->tournament($careerId, (int) $round['career_tournament_id']);
        $attrs = $this->attributes([(int) $m['player1_id'], (int) $m['player2_id']]);
        $from = $this->resumeFrom($m);
        $format = $this->format($t, $round) + ['from' => $from ?? []];
        $f = $this->visits->forecast($attrs[(int) $m['player1_id']], $attrs[(int) $m['player2_id']], $format, (int) $career['simulation_seed'], $m['id'] . ':' . $m['state_version']);
        $userIsP1 = (int) $m['player1_id'] === (int) ($this->userPlayer($careerId)['id'] ?? 0);
        $flip = static fn (array $o): array => ['me' => $userIsP1 ? $o['p1'] : $o['p2'], 'them' => $userIsP1 ? $o['p2'] : $o['p1'], 'probability' => $o['probability']];

        return [
            'model' => VisitSimulator::MODEL,
            'runs' => $f['runs'],
            'win_probability' => $userIsP1 ? $f['p1_win'] : round(1 - $f['p1_win'], 3),
            'outcomes' => array_map($flip, $f['outcomes']),
            'my_average' => $userIsP1 ? $f['p1_average'] : $f['p2_average'],
            'their_average' => $userIsP1 ? $f['p2_average'] : $f['p1_average'],
            'my_skill' => (float) $attrs[$userIsP1 ? (int) $m['player1_id'] : (int) $m['player2_id']]['three_dart_average'],
            'their_skill' => (float) $attrs[$userIsP1 ? (int) $m['player2_id'] : (int) $m['player1_id']]['three_dart_average'],
            'my_checkout' => (float) $attrs[$userIsP1 ? (int) $m['player1_id'] : (int) $m['player2_id']]['checkout_pct'],
            'their_checkout' => (float) $attrs[$userIsP1 ? (int) $m['player2_id'] : (int) $m['player1_id']]['checkout_pct'],
            'sets' => (int) $round['sets_to_win'] > 1,
            'resumed' => $from !== null,
        ];
    }

    /** @param array<string, mixed>|null $from */
    private function simulateMatch(array $career, array $t, array $round, array $m, string $date, ?array $from = null): void
    {
        $attrs = $this->attributes([(int) $m['player1_id'], (int) $m['player2_id']]);
        $rng = DeterministicRandom::for((int) $career['simulation_seed'], 'match', (string) $m['id']);
        $format = $this->format($t, $round) + ['from' => $from ?? []];
        // Zápas uživatele počítá podrobný model návštěva po návštěvě, ostatní zápasy rychlý model po legech
        $detailed = (int) $m['is_user'] === 1;
        $r = $detailed
            ? $this->visits->simulate($attrs[(int) $m['player1_id']], $attrs[(int) $m['player2_id']], $format, $rng)
            : $this->simulator->simulate($attrs[(int) $m['player1_id']], $attrs[(int) $m['player2_id']], $format, $rng);
        $summary = $detailed
            ? ['model' => VisitSimulator::MODEL, 'simulated' => true, 'resumed' => $from !== null, 'legs' => $r['legs'], 'timeline' => $r['timeline'], 'stats' => $r['stats']]
            : ['legs' => $r['legs'], 'simulated' => true, 'resumed_from' => $from];
        $this->db->update('career_matches', [
            'status' => 'completed',
            'mode' => 'simulated',
            'winner_id' => $r['winner'] === 0 ? (int) $m['player1_id'] : (int) $m['player2_id'],
            'p1_legs' => $r['p1_legs'], 'p2_legs' => $r['p2_legs'], 'p1_sets' => $r['p1_sets'], 'p2_sets' => $r['p2_sets'],
            'p1_average' => $r['p1_average'], 'p2_average' => $r['p2_average'],
            'p1_180s' => $r['p1_180s'], 'p2_180s' => $r['p2_180s'],
            'p1_high_checkout' => $r['p1_high_checkout'], 'p2_high_checkout' => $r['p2_high_checkout'],
            'p1_checkout_pct' => $r['p1_checkout_pct'], 'p2_checkout_pct' => $r['p2_checkout_pct'],
            'summary' => json_encode($summary),
            'game_date' => $date,
            'state' => null,
        ], 'id = :mid', ['mid' => (int) $m['id']]);
        $m = $this->db->fetch('SELECT * FROM career_matches WHERE id = ?', [(int) $m['id']]);
        if ((int) $m['is_user'] === 1) {
            $this->applyForm((int) $career['id'], $m, $date);
            $user = $this->userPlayer((int) $career['id']);
            $won = (int) $m['winner_id'] === (int) $user['id'];
            $this->chronicle->news((int) $career['id'], $date, 'match', ($won ? 'Výhra' : 'Prohra') . ' ' . self::scoreLine($m, (int) $user['id']) . ': ' . $t['name'], $round['name'] . ' (simulováno).', 'user-match:' . $m['id'], 1, true);
            if ($won) {
                $this->chronicle->achievement((int) $career['id'], $date, 'first_win', 'První vyhraný zápas', $t['name'], 'first_win');
            }
        }
    }

    /** Forma a statistiky uživatele hned po zápase (ostatní hráči souhrnně na konci turnaje). */
    private function applyForm(int $careerId, array $m, string $date): void
    {
        $userId = (int) ($this->userPlayer($careerId)['id'] ?? 0);
        foreach ([[(int) $m['player1_id'], 'p1_average'], [(int) $m['player2_id'], 'p2_average']] as [$pid, $avgCol]) {
            if ($pid === 0 || $pid !== $userId) {
                continue;
            }
            $won = (int) $m['winner_id'] === $pid;
            $a = $this->db->fetch('SELECT three_dart_average, form FROM career_player_attributes WHERE career_player_id = ?', [$pid]);
            $perf = $m[$avgCol] !== null ? ((float) $m[$avgCol] - (float) $a['three_dart_average']) : 0.0;
            $form = max(20, min(85, (int) round((int) $a['form'] + ($won ? 3 : -2) + $perf * 0.3)));
            $this->db->query(
                'UPDATE career_player_attributes SET form = ?, matches_played = matches_played + 1, matches_won = matches_won + ?, last_played_on = ? WHERE career_player_id = ?',
                [$form, $won ? 1 : 0, $date, $pid]
            );
        }
    }

    /** FormEngine + únava: všichni účastníci turnaje (kromě zápasů uživatele, ty už se započítaly). */
    private function formAfterTournament(int $careerId, int $tournamentId, string $date): void
    {
        $played = [];
        $userId = (int) ($this->userPlayer($careerId)['id'] ?? 0);
        foreach ($this->db->fetchAll('SELECT * FROM career_matches WHERE career_tournament_id = ? AND status = \'completed\'', [$tournamentId]) as $m) {
            foreach ([[(int) $m['player1_id'], 'p1_average'], [(int) $m['player2_id'], 'p2_average']] as [$pid, $col]) {
                $played[$pid]['n'] = ($played[$pid]['n'] ?? 0) + 1;
                $played[$pid]['w'] = ($played[$pid]['w'] ?? 0) + ((int) $m['winner_id'] === $pid ? 1 : 0);
                $played[$pid]['avg'][] = $m[$col] !== null ? (float) $m[$col] : null;
                $played[$pid]['user'] = $pid === $userId;
            }
        }
        foreach ($played as $pid => $p) {
            $a = $this->db->fetch('SELECT three_dart_average, form, fatigue, last_played_on FROM career_player_attributes WHERE career_player_id = ?', [$pid]);
            if ($a === null) {
                continue;
            }
            $rest = $a['last_played_on'] !== null ? max(0, GameDate::diffDays((string) $a['last_played_on'], $date)) : 30;
            $fatigue = max(0, min(60, (int) $a['fatigue'] - $rest * 2 + $p['n'] * 3));
            $avgs = array_filter($p['avg'], static fn ($v): bool => $v !== null);
            $perf = $avgs === [] ? 0 : array_sum($avgs) / count($avgs) - (float) $a['three_dart_average'];
            $form = $p['user'] ? (int) $a['form'] : max(20, min(85, (int) round((int) $a['form'] * 0.7 + 15 + $perf * 0.8 + ($p['w'] - ($p['n'] - $p['w'])) * 1.5)));
            $this->db->query(
                'UPDATE career_player_attributes SET form = ?, fatigue = ?, last_played_on = ?, matches_played = matches_played + ?, matches_won = matches_won + ? WHERE career_player_id = ?',
                [$form, $fatigue, $date, $p['user'] ? 0 : $p['n'], $p['user'] ? 0 : $p['w'], $pid]
            );
        }
    }

    /**
     * Konečný výsledek každého hráče turnaje (klíč pro prize money).
     *
     * @return array<int, string>
     */
    public function results(int $tournamentId): array
    {
        $out = [];
        $rounds = $this->db->fetchAll('SELECT id, round_no, result_key FROM career_tournament_rounds WHERE career_tournament_id = ? AND stage IN (\'knockout\', \'playoff\') ORDER BY round_no', [$tournamentId]);
        foreach ($rounds as $r) {
            foreach ($this->db->fetchAll('SELECT player1_id, player2_id, winner_id, status FROM career_matches WHERE round_id = ?', [(int) $r['id']]) as $m) {
                if ($m['status'] === 'bye' || $m['winner_id'] === null) {
                    continue;
                }
                $loser = (int) $m['winner_id'] === (int) $m['player1_id'] ? $m['player2_id'] : $m['player1_id'];
                if ($loser !== null) {
                    $out[(int) $loser] = $r['result_key'];
                }
                if ($r['result_key'] === 'runner_up') {
                    $out[(int) $m['winner_id']] = 'winner';
                }
            }
        }
        $structure = (string) ($this->db->fetch('SELECT structure FROM career_tournaments WHERE id = ?', [$tournamentId])['structure'] ?? 'knockout');
        if ($structure === 'groups') {
            foreach ($this->groupTables($tournamentId) as $table) {
                foreach ($table as $i => $row) {
                    if (isset(TournamentStages::GROUP_PLACE_KEYS[$i + 1]) && !isset($out[$row['player_id']])) {
                        $out[$row['player_id']] = TournamentStages::GROUP_PLACE_KEYS[$i + 1];
                    }
                }
            }
        } elseif ($structure === 'league') {
            foreach ($this->leagueTable($tournamentId) as $i => $row) {
                if (isset(TournamentStages::LEAGUE_PLACE_KEYS[$i + 1]) && !isset($out[$row['player_id']])) {
                    $out[$row['player_id']] = TournamentStages::LEAGUE_PLACE_KEYS[$i + 1];
                }
            }
        }

        return $out;
    }

    // ───────────── pomocné ─────────────

    /** @return array<int, array<string, mixed>> */
    public function attributes(array $ids): array
    {
        $ids = array_values(array_filter($ids));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAll('SELECT * FROM career_player_attributes WHERE career_player_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $a) {
            $out[(int) $a['career_player_id']] = $a;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function tournament(int $careerId, int $id, bool $lock = false): array
    {
        $t = $this->db->fetch('SELECT * FROM career_tournaments WHERE id = ? AND career_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id, $careerId]);

        return $t ?? throw new CareerException('Turnaj nenalezen.', 404, 'not_found');
    }

    /** @return array<string, mixed>|null */
    public function userPlayer(int $careerId): ?array
    {
        return $this->db->fetch('SELECT * FROM career_players WHERE career_id = ? AND is_user = 1', [$careerId]);
    }

    public static function defaultField(string $tier): int
    {
        return match ($tier) {
            'protour', 'challenge' => 128,
            'european' => 48,
            'major' => 32,
            'world_series' => 16,
            'qschool' => 256,
            'development' => 64,
            default => 64,
        };
    }

    /**
     * Formát kola: z importu, jinak simulační výchozí podle úrovně (legy, u MS sety).
     *
     * @param array<string, mixed> $format
     * @return array{0:int,1:int} [legů k výhře (v setu), setů k výhře]
     */
    public static function roundFormat(array $t, int $round, int $rounds, array $format): array
    {
        $fromFinal = $rounds - $round; // 0 = finále
        if (isset($format['rounds'][$round - 1]['legs_to_win'])) {
            return [(int) $format['rounds'][$round - 1]['legs_to_win'], (int) ($format['rounds'][$round - 1]['sets_to_win'] ?? 1)];
        }
        $isWorldChampionship = stripos((string) $t['name'], 'world darts championship') !== false || stripos((string) $t['name'], 'world championship') !== false;
        if ($isWorldChampionship) {
            return [3, [7, 6, 5, 4, 4, 3, 3][min(6, $fromFinal)]];
        }

        return match ($t['tier']) {
            'protour' => [$fromFinal === 0 ? 8 : 6, 1],
            'european' => [[8, 7, 7, 6, 6, 6][min(5, $fromFinal)], 1],
            'major' => [[11, 10, 9, 8, 6, 6, 6][min(6, $fromFinal)], 1],
            'world_series' => [[8, 7, 6, 6][min(3, $fromFinal)], 1],
            'qschool', 'challenge', 'development', 'womens' => [5, 1],
            default => [$fromFinal === 0 ? 5 : 4, 1],
        };
    }

    public static function resultKey(int $remaining): string
    {
        return match ($remaining) {
            2 => 'runner_up',
            4 => 'semi_final',
            8 => 'quarter_final',
            default => 'last_' . $remaining,
        };
    }

    public static function roundName(int $remaining): string
    {
        return match ($remaining) {
            2 => 'Finále',
            4 => 'Semifinále',
            8 => 'Čtvrtfinále',
            16 => 'Osmifinále',
            default => 'Kolo posledních ' . $remaining,
        };
    }

    public static function resultLabel(string $key): string
    {
        return match ($key) {
            'winner' => 'vítěz',
            'runner_up' => 'finále',
            'semi_final' => 'semifinále',
            'quarter_final' => 'čtvrtfinále',
            'last_16' => 'osmifinále',
            'group_second' => '3. místo ve skupině',
            'group_third' => '4. místo ve skupině',
            'fifth' => '5. místo v lize',
            'sixth' => '6. místo v lize',
            'seventh' => '7. místo v lize',
            'eighth' => '8. místo v lize',
            'ninth' => '9. místo v lize',
            'tenth' => '10. místo v lize',
            'night_winner_bonus' => 'bonus za večer',
            default => str_starts_with($key, 'last_') ? 'posledních ' . substr($key, 5) : $key,
        };
    }

    /** „6:4“ z pohledu hráče, u setů „3:1 v setech“. */
    public static function scoreLine(array $m, int $playerId): string
    {
        $first = (int) $m['player1_id'] === $playerId;
        if ((int) $m['p1_sets'] + (int) $m['p2_sets'] > 0) {
            return ($first ? $m['p1_sets'] . ':' . $m['p2_sets'] : $m['p2_sets'] . ':' . $m['p1_sets']) . ' v setech';
        }

        return $first ? $m['p1_legs'] . ':' . $m['p2_legs'] : $m['p2_legs'] . ':' . $m['p1_legs'];
    }
}
