<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\CareerException;
use App\Career\Support\DeterministicRandom;
use App\Core\Database;
use App\Services\OnlineX01;
use InvalidArgumentException;

/**
 * Zápas uživatele hraný v aplikaci. Pravidla počítá stávající serverový X01 engine Dartiqo (OnlineX01),
 * soupeře hází DartAI. Každá šipka se hned uloží (autosave), stav jde kdykoli obnovit přehráním šipek.
 * Výsledek určuje výhradně server.
 */
final class MatchEngine
{
    /** V kolika legech živé simulace dostane uživatel výzvu na zavření. */
    private const CHALLENGE_CHANCE = 0.5;

    private readonly DartAI $ai;

    public function __construct(private readonly Database $db, private readonly TournamentEngine $tournaments, private readonly ?CareerCalibration $calibration = null)
    {
        $this->ai = new DartAI();
    }

    /**
     * Zahájí zápas (rozhodnutí „Odehrát“). Bull-up rozhodne seed; když začíná AI, rovnou hodí.
     *
     * @param array<string, mixed> $career
     * @return array<string, mixed> změny career_saves
     */
    public function begin(array $career, int $roundId, string $date): array
    {
        $careerId = (int) $career['id'];
        $m = $this->db->fetch('SELECT * FROM career_matches WHERE round_id = ? AND career_id = ? AND is_user = 1 FOR UPDATE', [$roundId, $careerId]);
        if ($m === null || !in_array($m['status'], ['scheduled', 'in_progress'], true)) {
            throw new CareerException('Zápas už nejde odehrát.', 409, 'not_available');
        }
        if ($m['status'] === 'scheduled') {
            $round = $this->db->fetch('SELECT * FROM career_tournament_rounds WHERE id = ?', [$roundId]);
            $user = $this->tournaments->userPlayer($careerId);
            $opponent = (int) $m['player1_id'] === (int) $user['id'] ? (int) $m['player2_id'] : (int) $m['player1_id'];
            $rng = DeterministicRandom::for((int) $career['simulation_seed'], 'bullup', (string) $m['id']);
            $userFirst = $rng->float() < 0.5;
            $slots = $userFirst ? [(int) $user['id'], $opponent] : [$opponent, (int) $user['id']];
            $names = $this->names($slots);
            $state = [
                'slots' => $slots,
                'userSlot' => $userFirst ? 0 : 1,
                'rules' => self::rules($round),
                'players' => [['name' => $names[$slots[0]]], ['name' => $names[$slots[1]]]],
            ];
            $state = OnlineX01::kickoff($state, $state['rules'], 0);
            $this->db->update('career_matches', [
                'status' => 'in_progress',
                'mode' => 'played',
                'state' => json_encode($state, JSON_UNESCAPED_UNICODE),
                'state_version' => 1,
                'active_slot' => 0,
                'game_date' => $date,
            ], 'id = :mid', ['mid' => (int) $m['id']]);
            $this->aiTurn($career, (int) $m['id']);
        }

        return ['game_status' => 'in_match', 'active_match_id' => (int) $m['id']];
    }

    /**
     * Šipka uživatele. Idempotentní přes dart_id; seq musí navazovat (jinak 409 a aktuální stav).
     *
     * @param array<string, mixed> $career
     * @param array<string, mixed> $input {seq, dartId, dart:{segment, multiplier}}
     * @return array<string, mixed>
     */
    public function dart(array $career, int $matchId, array $input): array
    {
        $m = $this->match($career, $matchId);
        try {
            $dart = OnlineX01::dart($input);
        } catch (InvalidArgumentException $e) {
            throw CareerException::validation(['dart' => $e->getMessage()]);
        }
        $existing = $this->db->fetch('SELECT seq FROM career_match_darts WHERE match_id = ? AND dart_id = ?', [$matchId, $dart['dartId']]);
        if ($existing !== null) {
            return ['replayed' => true, 'finished' => $m['status'] !== 'in_progress'];
        }
        if ($m['status'] !== 'in_progress') {
            throw new CareerException('Zápas už skončil.', 409, 'match_finished');
        }
        $state = json_decode((string) $m['state'], true);
        $count = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_match_darts WHERE match_id = ?', [$matchId])['n'] ?? 0);
        if ($dart['seq'] !== $count) {
            throw new CareerException('Hod je mimo pořadí. Načetl jsem aktuální stav zápasu.', 409, 'dart_sequence');
        }
        if ((int) $m['active_slot'] !== (int) $state['userSlot']) {
            throw new CareerException('Teď hází soupeř.', 409, 'not_your_turn');
        }
        $finished = $this->apply($career, $m, $state, $dart, false);
        if (!$finished) {
            $finished = $this->aiTurn($career, $matchId);
        }

        return ['replayed' => false, 'finished' => $finished];
    }

    /**
     * Živá simulace: server hází i za uživatele (DartAI s jeho atributy), aplikace šipky přehrává animovaně.
     * V interaktivním režimu dostane uživatel občas výzvu: v náhodném legu ho simulace dostane na náhodné
     * číslo na zavření (2–170) a on má jeden pokus na tři šipky přes dart(). Po té návštěvě simulace hraje dál;
     * skip nechá výzvu dohrát simulací. Zápas se do kalibrace nepočítá (šipky nejsou jeho).
     *
     * @param array<string, mixed> $career
     * @param array{interactive?:bool, skip?:bool} $input
     * @return array{finished:bool, awaiting_checkout:bool}
     */
    public function autoplay(array $career, int $matchId, array $input): array
    {
        $interactive = (bool) ($input['interactive'] ?? false);
        $skip = (bool) ($input['skip'] ?? false);
        $m = $this->match($career, $matchId);
        if ($m['status'] !== 'in_progress') {
            return ['finished' => true, 'awaiting_checkout' => false];
        }
        $state = json_decode((string) $m['state'], true);
        if (($state['live'] ?? null) === null) {
            $state['live'] = $interactive ? 'interactive' : 'auto';
            $this->saveState($matchId, $state);
        }
        $skipVisit = null;
        for ($guard = 0; $guard < 3000; $guard++) {
            $m = $this->db->fetch('SELECT * FROM career_matches WHERE id = ?', [$matchId]);
            if ($m['status'] !== 'in_progress') {
                return ['finished' => true, 'awaiting_checkout' => false];
            }
            $state = json_decode((string) $m['state'], true);
            $slot = (int) $m['active_slot'];
            if ($slot !== (int) $state['userSlot']) {
                if ($this->aiTurn($career, $matchId)) {
                    return ['finished' => true, 'awaiting_checkout' => false];
                }
                continue;
            }
            $visit = $state['visit'] ?? [];
            // Návštěva = leg + počet šipek uživatele před ní; skip platí jen pro tu, ve které byl zadán
            $visitKey = ((int) ($state['set'] ?? 1)) . ':' . ((int) $state['leg']) . ':' . ((int) $state['players'][$slot]['darts'] - count($visit));
            if ($skip && $skipVisit === null) {
                $skipVisit = $visitKey;
            }
            if ($interactive) {
                if ($visit !== []) {
                    // Rozehraná návštěva: dohazuje ten, kdo ji začal (uživatel, nebo simulace)
                    $last = $this->db->fetch('SELECT by_ai FROM career_match_darts WHERE match_id = ? ORDER BY seq DESC LIMIT 1', [$matchId]);
                    if ($last !== null && (int) $last['by_ai'] === 0) {
                        return ['finished' => false, 'awaiting_checkout' => true];
                    }
                } else {
                    $step = $this->challengeStep($career, $m, $state, $visitKey, $skipVisit === $visitKey);
                    if ($step === 'await') {
                        return ['finished' => false, 'awaiting_checkout' => true];
                    }
                    if ($step === 'setup') {
                        continue;
                    }
                }
            }
            $this->userAutoDart($career, $m, $state);
        }

        return ['finished' => false, 'awaiting_checkout' => false];
    }

    /**
     * Výzva na zavření na začátku návštěvy uživatele. Každý leg si los určí, jestli výzva bude a na jaké číslo;
     * jakmile je zbytek do 180 nad cílem, simulace hodí návštěvu přesně na cíl a další návštěva je uživatelova.
     *
     * @return 'await'|'setup'|'none'
     */
    private function challengeStep(array $career, array $m, array $state, string $visitKey, bool $skipped): string
    {
        $matchId = (int) $m['id'];
        $slot = (int) $m['active_slot'];
        $legKey = ((int) ($state['set'] ?? 1)) . ':' . ((int) $state['leg']);
        $c = $state['challenge'] ?? null;
        if (!is_array($c) || ($c['leg'] ?? null) !== $legKey) {
            $rng = DeterministicRandom::for((int) $career['simulation_seed'], 'challenge', (string) $matchId, $legKey);
            $c = ['leg' => $legKey, 'status' => 'none'];
            if ($rng->float() < self::CHALLENGE_CHANCE) {
                $targets = array_values(array_filter(range(2, 170), static fn (int $t): bool => self::hint($t, 3) !== null));
                $c = ['leg' => $legKey, 'status' => 'planned', 'target' => $targets[$rng->int(0, count($targets) - 1)]];
            }
            $state['challenge'] = $c;
            $this->saveState($matchId, $state);
        }
        $remaining = (int) $state['players'][$slot]['remaining'];
        if ($c['status'] === 'planned') {
            $target = $this->reachableTarget($remaining, (int) $c['target']);
            if ($target === null) {
                return 'none';
            }
            $state['challenge'] = ['status' => 'ready', 'target' => $target] + $c;
            $this->saveState($matchId, $state);
            if ($remaining === $target) {
                return $this->challengeStep($career, $this->db->fetch('SELECT * FROM career_matches WHERE id = ?', [$matchId]), $state, $visitKey, $skipped);
            }
            $this->setupVisit($career, $matchId, $remaining - $target);

            return 'setup';
        }
        if ($c['status'] === 'ready') {
            if (($c['visit'] ?? $visitKey) === $visitKey && !$skipped) {
                $state['challenge']['visit'] = $visitKey;
                $this->saveState($matchId, $state);

                return 'await';
            }
            $state['challenge']['status'] = 'done';
            $this->saveState($matchId, $state);
        }

        return 'none';
    }

    /** Cíl výzvy, na který jde ze zbytku dojít jednou návštěvou (cíl se případně posune o pár bodů výš). */
    private function reachableTarget(int $remaining, int $target): ?int
    {
        if ($remaining - $target > 180) {
            return null;
        }
        for ($t = min($target, $remaining); $t <= min(170, $remaining); $t++) {
            if (self::hint($t, 3) !== null && self::visitDarts($remaining - $t) !== null) {
                return $t;
            }
        }

        return null;
    }

    /** Simulace hodí za uživatele návštěvu přesně za $points bodů (připraví mu výzvu). */
    private function setupVisit(array $career, int $matchId, int $points): void
    {
        $seq = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_match_darts WHERE match_id = ?', [$matchId])['n'] ?? 0);
        $rng = DeterministicRandom::for((int) $career['simulation_seed'], 'challenge-setup', (string) $matchId, (string) $seq);
        $darts = self::visitDarts($points, $rng) ?? [];
        foreach ($darts as $i => [$segment, $multiplier]) {
            $m = $this->db->fetch('SELECT * FROM career_matches WHERE id = ?', [$matchId]);
            $state = json_decode((string) $m['state'], true);
            $this->apply($career, $m, $state, [
                'seq' => $seq + $i,
                'dartId' => self::uuid($rng),
                'segment' => $segment,
                'multiplier' => $multiplier,
                'label' => '',
                'score' => $segment * $multiplier,
            ], true);
        }
    }

    /**
     * Tři šipky se součtem $points (0–180), nebo null, když to nejde. Bez generátoru jen ověří, že to jde.
     *
     * @return list<array{0:int,1:int}>|null
     */
    private static function visitDarts(int $points, ?DeterministicRandom $rng = null): ?array
    {
        static $values = null;
        if ($values === null) {
            $values = [[0, 1], [25, 1], [25, 2]];
            for ($s = 1; $s <= 20; $s++) {
                foreach ([1, 2, 3] as $mul) {
                    $values[] = [$s, $mul];
                }
            }
        }
        $found = [];
        foreach ($values as $a) {
            foreach ($values as $b) {
                $rest = $points - $a[0] * $a[1] - $b[0] * $b[1];
                foreach ($values as $c) {
                    if ($c[0] * $c[1] === $rest) {
                        if ($rng === null) {
                            return [$a, $b, $c];
                        }
                        $found[] = [$a, $b, $c];
                        break;
                    }
                }
            }
        }
        if ($found === []) {
            return null;
        }
        // Přednost mají návštěvy bez minele, ať to vypadá jako normální hod
        $clean = array_values(array_filter($found, static fn (array $v): bool => $v[0][0] > 0 && $v[1][0] > 0 && $v[2][0] > 0));
        $pool = $clean !== [] ? $clean : $found;

        return $pool[$rng->int(0, count($pool) - 1)];
    }

    private function saveState(int $matchId, array $state): void
    {
        $this->db->update('career_matches', ['state' => json_encode($state, JSON_UNESCAPED_UNICODE)], 'id = :mid', ['mid' => $matchId]);
    }

    /** Jedna šipka za uživatele podle jeho atributů. */
    private function userAutoDart(array $career, array $m, array $state): bool
    {
        $matchId = (int) $m['id'];
        $slot = (int) $m['active_slot'];
        $pid = (int) $state['slots'][$slot];
        $seq = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_match_darts WHERE match_id = ?', [$matchId])['n'] ?? 0);
        $attrs = $this->tournaments->attributes([$pid]);
        $rng = DeterministicRandom::for((int) $career['simulation_seed'], 'user-dart', (string) $matchId, (string) $seq);
        $p = $state['players'][$slot];
        $deciding = (int) $state['players'][0]['legs'] === (int) $state['rules']['legsToWin'] - 1 && (int) $state['players'][1]['legs'] === (int) $state['rules']['legsToWin'] - 1;
        $pressure = $deciding ? ((float) $attrs[$pid]['deciding_leg'] - 50) * 0.06 : 0.0;
        $throw = $this->ai->throw((int) $p['remaining'], 3 - count($state['visit'] ?? []), $attrs[$pid], $rng, $pressure);

        return $this->apply($career, $m, $state, [
            'seq' => $seq,
            'dartId' => self::uuid($rng),
            'segment' => $throw['segment'],
            'multiplier' => $throw['multiplier'],
            'label' => '',
            'score' => $throw['segment'] * $throw['multiplier'],
        ], true);
    }

    /** Vrátí poslední šipku uživatele, pokud je z rozehrané návštěvy a soupeř po ní ještě neházel. */
    public function undo(array $career, int $matchId): void
    {
        $m = $this->match($career, $matchId);
        if ($m['status'] !== 'in_progress') {
            throw new CareerException('Zápas už skončil.', 409, 'match_finished');
        }
        $state = json_decode((string) $m['state'], true);
        $last = $this->db->fetch('SELECT * FROM career_match_darts WHERE match_id = ? ORDER BY seq DESC LIMIT 1', [$matchId]);
        if ($last === null || (int) $last['by_ai'] === 1 || ($state['visit'] ?? []) === []) {
            throw new CareerException('Vrátit jde jen šipku z tvé rozehrané návštěvy.', 409, 'undo_unavailable');
        }
        $this->db->query('DELETE FROM career_match_darts WHERE id = ?', [(int) $last['id']]);
        $this->rebuild($matchId);
    }

    /** Přehraje uložené šipky a uloží stav (obnova po chybě, undo). */
    public function rebuild(int $matchId): array
    {
        $m = $this->db->fetch('SELECT * FROM career_matches WHERE id = ?', [$matchId]);
        $state = json_decode((string) $m['state'], true);
        $fresh = OnlineX01::kickoff(['players' => [['name' => $state['players'][0]['name']], ['name' => $state['players'][1]['name']]]] + $state, $state['rules'], 0);
        $slot = 0;
        foreach ($this->db->fetchAll('SELECT * FROM career_match_darts WHERE match_id = ? ORDER BY seq', [$matchId]) as $d) {
            $r = OnlineX01::apply($fresh, $fresh['rules'], $slot, ['dartId' => $d['dart_id'], 'segment' => (int) $d['segment'], 'multiplier' => (int) $d['multiplier'], 'label' => '', 'score' => (int) $d['score']]);
            $fresh = $r['state'];
            $slot = $r['activeSlot'];
        }
        $this->db->update('career_matches', ['state' => json_encode($fresh, JSON_UNESCAPED_UNICODE), 'active_slot' => $slot, 'state_version' => (int) $m['state_version'] + 1], 'id = :mid', ['mid' => $matchId]);

        return $fresh;
    }

    /**
     * Stav zápasu pro aplikaci.
     *
     * @return array<string, mixed>
     */
    public function view(array $career, int $matchId): array
    {
        $m = $this->match($career, $matchId);
        $state = $m['state'] !== null ? json_decode((string) $m['state'], true) : null;
        $round = $this->db->fetch('SELECT r.name, r.legs_to_win, r.sets_to_win, t.name AS tournament FROM career_tournament_rounds r JOIN career_tournaments t ON t.id = r.career_tournament_id WHERE r.id = ?', [(int) $m['round_id']]);
        $darts = $this->db->fetchAll('SELECT seq, dart_id, slot, by_ai, set_no, leg_no, segment, multiplier, score FROM career_match_darts WHERE match_id = ? ORDER BY seq', [$matchId]);
        $names = $this->names([(int) $m['player1_id'], (int) $m['player2_id']]);
        CareerPhotos::load($this->db, (int) $career['id']);
        $attrs = $this->tournaments->attributes([(int) $m['player1_id'], (int) $m['player2_id']]);

        return [
            'id' => (int) $m['id'],
            'status' => $m['status'],
            'tournament' => $round['tournament'] ?? null,
            'round' => $round['name'] ?? null,
            'legs_to_win' => (int) ($round['legs_to_win'] ?? 0),
            'sets_to_win' => (int) ($round['sets_to_win'] ?? 1),
            'active_slot' => (int) $m['active_slot'],
            'user_slot' => $state !== null ? (int) $state['userSlot'] : null,
            // Po simulaci se živý stav maže; kdo je uživatel, musí aplikace poznat i u dohraného zápasu
            'user_player_id' => (int) ($this->tournaments->userPlayer((int) $career['id'])['id'] ?? 0) ?: null,
            'next_seq' => count($darts),
            'state_version' => (int) $m['state_version'],
            'players' => $state === null ? [] : array_map(static fn (int $i) => [
                'photo' => CareerPhotos::url((int) $state['slots'][$i]),
                'id' => $state['slots'][$i],
                'name' => $state['players'][$i]['name'],
                'remaining' => (int) $state['players'][$i]['remaining'],
                'legs' => (int) $state['players'][$i]['legs'],
                'sets' => (int) ($state['players'][$i]['sets'] ?? 0),
                'darts' => (int) $state['players'][$i]['darts'],
                // Body rozehrané návštěvy se do points připíšou až po třetí šipce; pro průměr je započítat hned
                'average' => (int) $state['players'][$i]['darts'] > 0 ? round(((int) $state['players'][$i]['points'] + ($i === (int) $m['active_slot'] ? array_sum(array_column($state['visit'] ?? [], 'score')) : 0)) / (int) $state['players'][$i]['darts'] * 3, 2) : null,
                'last' => $state['players'][$i]['last'],
                'skill_average' => isset($attrs[$state['slots'][$i]]) ? (float) $attrs[$state['slots'][$i]]['three_dart_average'] : null,
            ], [0, 1]),
            'visit' => $state['visit'] ?? [],
            'leg' => (int) ($state['leg'] ?? 1),
            'set' => (int) ($state['set'] ?? 1),
            'winner_id' => $m['winner_id'] !== null ? (int) $m['winner_id'] : null,
            'mode' => $m['mode'],
            'live' => $state['live'] ?? (($m['summary'] !== null ? (json_decode((string) $m['summary'], true)['live'] ?? null) : null)),
            'simulation' => self::simulation($m),
            'result' => $m['status'] === 'completed' ? [
                'p1' => ['id' => (int) $m['player1_id'], 'photo' => CareerPhotos::url((int) $m['player1_id']), 'name' => $names[(int) $m['player1_id']] ?? '', 'legs' => (int) $m['p1_legs'], 'sets' => (int) $m['p1_sets'], 'average' => $m['p1_average'] !== null ? (float) $m['p1_average'] : null, 's180' => (int) $m['p1_180s'], 'high_checkout' => $m['p1_high_checkout'] !== null ? (int) $m['p1_high_checkout'] : null],
                'p2' => ['id' => (int) $m['player2_id'], 'photo' => CareerPhotos::url((int) $m['player2_id']), 'name' => $names[(int) $m['player2_id']] ?? '', 'legs' => (int) $m['p2_legs'], 'sets' => (int) $m['p2_sets'], 'average' => $m['p2_average'] !== null ? (float) $m['p2_average'] : null, 's180' => (int) $m['p2_180s'], 'high_checkout' => $m['p2_high_checkout'] !== null ? (int) $m['p2_high_checkout'] : null],
            ] : null,
            'darts' => array_map(static fn (array $d): array => [
                'seq' => (int) $d['seq'], 'slot' => (int) $d['slot'], 'ai' => (bool) $d['by_ai'], 'set' => (int) $d['set_no'], 'leg' => (int) $d['leg_no'],
                'segment' => (int) $d['segment'], 'multiplier' => (int) $d['multiplier'], 'score' => (int) $d['score'],
            ], $darts),
            'checkout_hint' => $state !== null && $m['status'] === 'in_progress' ? self::hint((int) $state['players'][(int) $state['userSlot']]['remaining'], 3 - count($state['visit'] ?? [])) : null,
        ];
    }

    /**
     * Podrobnosti dosimulovaného zápasu (model návštěva po návštěvě): legy a statistiky p1/p2.
     *
     * @param array<string, mixed> $m
     * @return array<string, mixed>|null
     */
    private static function simulation(array $m): ?array
    {
        $s = $m['summary'] !== null ? json_decode((string) $m['summary'], true) : null;
        if (!is_array($s) || ($s['model'] ?? null) !== VisitSimulator::MODEL) {
            return null;
        }
        $ids = [(int) $m['player1_id'], (int) $m['player2_id']];

        return [
            'model' => $s['model'],
            'resumed' => (bool) ($s['resumed'] ?? false),
            'p1' => $s['stats'][0] ?? null,
            'p2' => $s['stats'][1] ?? null,
            'legs' => array_map(static fn (array $l): array => [
                'set' => (int) $l['set'], 'leg' => (int) $l['leg'],
                'winner_id' => $ids[(int) $l['winner']], 'starter_id' => $ids[(int) $l['starter']],
                'darts' => (int) $l['darts'], 'checkout' => (int) $l['checkout'], 'left' => (int) $l['left'],
                'p1_average' => $l['avg'][0] ?? null, 'p2_average' => $l['avg'][1] ?? null,
                'simulated' => (bool) $l['simulated'],
            ], $s['timeline'] ?? []),
        ];
    }

    // ───────────── interní ─────────────

    /** AI hází, dokud je na tahu. Vrací true, když zápas skončil. */
    private function aiTurn(array $career, int $matchId): bool
    {
        for ($guard = 0; $guard < 60; $guard++) {
            $m = $this->db->fetch('SELECT * FROM career_matches WHERE id = ?', [$matchId]);
            if ($m['status'] !== 'in_progress') {
                return true;
            }
            $state = json_decode((string) $m['state'], true);
            $slot = (int) $m['active_slot'];
            if ($slot === (int) $state['userSlot']) {
                return false;
            }
            $seq = (int) ($this->db->fetch('SELECT COUNT(*) AS n FROM career_match_darts WHERE match_id = ?', [$matchId])['n'] ?? 0);
            $attrs = $this->tournaments->attributes([(int) $state['slots'][$slot]]);
            $rng = DeterministicRandom::for((int) $career['simulation_seed'], 'ai-dart', (string) $matchId, (string) $seq);
            $p = $state['players'][$slot];
            $deciding = (int) $state['players'][0]['legs'] === (int) $state['rules']['legsToWin'] - 1 && (int) $state['players'][1]['legs'] === (int) $state['rules']['legsToWin'] - 1;
            $pressure = $deciding ? ((float) $attrs[(int) $state['slots'][$slot]]['deciding_leg'] - 50) * 0.06 : 0.0;
            $throw = $this->ai->throw((int) $p['remaining'], 3 - count($state['visit'] ?? []), $attrs[(int) $state['slots'][$slot]], $rng, $pressure);
            $dart = [
                'seq' => $seq,
                'dartId' => self::uuid($rng),
                'segment' => $throw['segment'],
                'multiplier' => $throw['multiplier'],
                'label' => '',
                'score' => $throw['segment'] * $throw['multiplier'],
            ];
            if ($this->apply($career, $m, $state, $dart, true)) {
                return true;
            }
        }

        return false;
    }

    /** Započítá šipku, uloží ji a stav. Vrací true, když zápas skončil. */
    private function apply(array $career, array $m, array $state, array $dart, bool $byAi): bool
    {
        $slot = (int) $m['active_slot'];
        $leg = (int) $state['leg'];
        $set = (int) ($state['set'] ?? 1);
        $r = OnlineX01::apply($state, $state['rules'], $slot, $dart);
        $this->db->insert('career_match_darts', [
            'career_id' => (int) $career['id'],
            'match_id' => (int) $m['id'],
            'seq' => $dart['seq'],
            'dart_id' => $dart['dartId'],
            'slot' => $slot,
            'by_ai' => $byAi ? 1 : 0,
            'set_no' => $set,
            'leg_no' => $leg,
            'segment' => $dart['segment'],
            'multiplier' => $dart['multiplier'],
            'score' => $dart['score'],
        ]);
        $this->db->update('career_matches', [
            'state' => json_encode($r['state'], JSON_UNESCAPED_UNICODE),
            'active_slot' => $r['activeSlot'],
            'state_version' => (int) $m['state_version'] + 1,
        ], 'id = :mid', ['mid' => (int) $m['id']]);
        if ($r['finished']) {
            $this->finish($career, (int) $m['id'], $r['state']);

            return true;
        }

        return false;
    }

    /** Konec zápasu: statistiky ze šipek, výsledek do pavouka, pokračování turnaje. */
    private function finish(array $career, int $matchId, array $state): void
    {
        $m = $this->db->fetch('SELECT * FROM career_matches WHERE id = ?', [$matchId]);
        $stats = [0 => ['points' => 0, 'darts' => 0, '180' => 0, 'high' => null, 'co_att' => 0, 'co_hit' => 0], 1 => ['points' => 0, 'darts' => 0, '180' => 0, 'high' => null, 'co_att' => 0, 'co_hit' => 0]];
        foreach ($state['visits'] as $v) {
            $s = (int) $v['player'];
            $stats[$s]['darts'] += count($v['darts']);
            $stats[$s]['points'] += (int) $v['score'];
            if ((int) $v['score'] === 180) {
                $stats[$s]['180']++;
            }
            if ($v['checkout']) {
                $stats[$s]['co_hit']++;
                $stats[$s]['high'] = max($stats[$s]['high'] ?? 0, (int) $v['score']);
            }
        }
        $p1Slot = $state['slots'][0] === (int) $m['player1_id'] ? 0 : 1;
        $map = [$p1Slot => 'p1', 1 - $p1Slot => 'p2'];
        $winnerSlot = (int) $state['winner'];
        $data = [
            'status' => 'completed',
            'winner_id' => (int) $state['slots'][$winnerSlot],
            // Živá simulace (server házel i za uživatele) se do kalibrace a „odehraných“ nepočítá
            'summary' => json_encode(['played' => !isset($state['live']), 'live' => $state['live'] ?? null, 'legs' => (int) $state['leg']]),
        ];
        foreach ([0, 1] as $s) {
            $k = $map[$s];
            $data[$k . '_legs'] = (int) $state['players'][$s]['legs'];
            $data[$k . '_sets'] = (int) ($state['rules']['setsToWin'] ?? 1) > 1 ? (int) ($state['players'][$s]['sets'] ?? 0) : 0;
            $data[$k . '_average'] = $stats[$s]['darts'] > 0 ? round($stats[$s]['points'] / $stats[$s]['darts'] * 3, 2) : null;
            $data[$k . '_180s'] = $stats[$s]['180'];
            $data[$k . '_high_checkout'] = $stats[$s]['high'];
        }
        if ((int) ($state['rules']['setsToWin'] ?? 1) > 1) {
            // U setů ukládáme celkový počet vyhraných legů
            $legs = [0, 0];
            foreach ($state['visits'] as $v) {
                if ($v['checkout']) {
                    $legs[(int) $v['player']]++;
                }
            }
            $data[$map[0] . '_legs'] = $legs[0];
            $data[$map[1] . '_legs'] = $legs[1];
        }
        $this->db->update('career_matches', $data, 'id = :mid', ['mid' => $matchId]);
        $this->tournaments->afterPlayedMatch($career, $matchId, (string) $m['game_date']);
        $this->calibration?->afterPlayedMatch($career, (string) $m['game_date']);
    }

    /** @return array<string, mixed> */
    private function match(array $career, int $matchId): array
    {
        $m = $this->db->fetch('SELECT * FROM career_matches WHERE id = ? AND career_id = ? AND is_user = 1 FOR UPDATE', [$matchId, (int) $career['id']]);

        return $m ?? throw new CareerException('Zápas nenalezen.', 404, 'not_found');
    }

    /** @return array<int, string> */
    private function names(array $ids): array
    {
        $ids = array_values(array_filter($ids));
        $out = [];
        if ($ids === []) {
            return $out;
        }
        foreach ($this->db->fetchAll('SELECT id, first_name, last_name FROM career_players WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $p) {
            $out[(int) $p['id']] = trim($p['first_name'] . ' ' . $p['last_name']);
        }

        return $out;
    }

    /** @return array{startingScore:int,outRule:string,legsToWin:int,setsToWin:int,format:string,doubleIn:bool} */
    public static function rules(array $round): array
    {
        return [
            'startingScore' => 501,
            'outRule' => 'double',
            'legsToWin' => (int) $round['legs_to_win'],
            'setsToWin' => (int) $round['sets_to_win'],
            'format' => 'firstTo',
            'doubleIn' => false,
        ];
    }

    /** Doporučená cesta k zavření (např. ["T20", "T20", "D20"]). */
    public static function hint(int $remaining, int $darts): ?array
    {
        if ($remaining > 170 || $remaining < 2 || $darts < 1) {
            return null;
        }
        $route = [];
        $left = $remaining;
        for ($i = 0; $i < $darts; $i++) {
            [$s, $m] = DartAI::target($left, $darts - $i);
            $route[] = match (true) {
                $s === 25 => $m === 2 ? 'BULL' : '25',
                default => ['', 'S', 'D', 'T'][$m] . $s,
            };
            $left -= $s * $m;
            if ($left === 0 && $m === 2) {
                return $route;
            }
            if ($left < 2) {
                return null;
            }
        }

        return null;
    }

    private static function uuid(DeterministicRandom $rng): string
    {
        $hex = '';
        for ($i = 0; $i < 8; $i++) {
            $hex .= str_pad(dechex($rng->int(0, 0xFFFF)), 4, '0', STR_PAD_LEFT);
        }

        return sprintf('%s-%s-4%s-a%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), substr($hex, 17, 3), substr($hex, 20, 12));
    }
}
