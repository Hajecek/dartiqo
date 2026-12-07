<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\CareerException;
use App\Career\Support\CareerInput;
use App\Career\Support\GameDate;
use App\Core\Database;

/**
 * Virtuální čas kariéry (ADR-4). Datum se posouvá jen tady a jen na požadavek uživatele.
 * Události se zpracují chronologicky; posun se zastaví na první, která potřebuje rozhodnutí.
 */
final class CalendarEngine
{
    private const BATCH = 200;

    public function __construct(
        private readonly Database $db,
        private readonly SeasonEngine $seasons,
        private readonly ?CareerWorld $world = null,
    ) {
    }

    /**
     * Volby k rozhodnutí podle typu události. `available = false` znamená funkci pozdější fáze.
     *
     * @return list<array{choice:string,label:string,available:bool,note:?string}>
     */
    public static function options(string $type): array
    {
        return match ($type) {
            'registration' => [
                ['choice' => 'register', 'label' => 'Přihlásit se', 'available' => true, 'note' => null],
                ['choice' => 'decline', 'label' => 'Vynechat turnaj', 'available' => true, 'note' => null],
            ],
            // Starší uložené hry (fáze 1) mohou mít čekající start turnaje
            'tournament_start' => [
                ['choice' => 'withdraw', 'label' => 'Odstoupit', 'available' => true, 'note' => null],
                ['choice' => 'continue', 'label' => 'Pokračovat v turnaji', 'available' => true, 'note' => null],
            ],
            'round' => [
                ['choice' => 'play', 'label' => 'Odehrát v aplikaci', 'available' => true, 'note' => 'Zápas se hraje v aplikaci Dartiqo, šipku po šipce.'],
                ['choice' => 'simulate', 'label' => 'Simulovat zápas', 'available' => true, 'note' => null],
                ['choice' => 'withdraw', 'label' => 'Odstoupit', 'available' => true, 'note' => null],
            ],
            'season_end' => [
                ['choice' => 'continue', 'label' => 'Pokračovat do další sezóny', 'available' => true, 'note' => null],
            ],
            default => [],
        };
    }

    /**
     * @param array<string, mixed> $career zamčený řádek career_saves
     * @param array{mode:string,until:?string} $request
     * @return array{changes:array<string, mixed>, result:array<string, mixed>, reason:string}
     */
    public function advance(array $career, array $request): array
    {
        if ($career['game_status'] !== 'idle') {
            throw new CareerException(match ($career['game_status']) {
                'in_match' => 'Probíhá zápas. Herní čas stojí, dokud ho nedohraješ.',
                default => 'Nejdřív rozhodni čekající událost.',
            }, 409, 'decision_pending');
        }
        $careerId = (int) $career['id'];
        $from = (string) $career['current_game_date'];
        $limit = GameDate::addDays($from, CareerInput::MAX_ADVANCE_DAYS);
        $target = match ($request['mode']) {
            'day' => GameDate::addDays($from, 1),
            'next_event' => $limit,
            'next_tournament' => $this->nextTournamentDate($careerId, $from) ?? $limit,
            'until' => (string) $request['until'],
        };
        if ($target <= $from && !($request['mode'] === 'next_tournament' && $target === $from)) {
            throw CareerException::validation(['until' => 'Datum musí být po aktuálním herním datu.']);
        }
        if ($target > $limit) {
            throw CareerException::validation(['until' => 'Najednou lze posunout nejvýše o ' . CareerInput::MAX_ADVANCE_DAYS . ' dní.']);
        }

        $settings = $this->settings($careerId);
        $this->seasons->ensureWorldEvents($careerId, $from);
        $processed = [];
        $stop = null;
        // Zpracované události se vyřeší, nově vzniklé (kola turnaje) se načtou v dalším průchodu
        while ($stop === null) {
            $events = $this->db->fetchAll(
                'SELECT * FROM career_events WHERE career_id = ? AND status = \'pending\' AND game_date <= ?
                 ORDER BY game_date, sequence, id LIMIT ' . self::BATCH,
                [$careerId, $target]
            );
            if ($events === []) {
                break;
            }
            foreach ($events as $event) {
                $career['current_game_date'] = $event['game_date'];
                $outcome = $this->process($career, $event, $settings);
                if (count($processed) < 300) {
                    $processed[] = ['id' => (int) $event['id'], 'date' => $event['game_date'], 'type' => $event['type'], 'title' => $event['title'], 'outcome' => $outcome];
                }
                if ($outcome === 'awaiting_user') {
                    $stop = $event;
                    break;
                }
                // Start turnaje naplánoval kola (i na dnešek): načíst události znovu, ať jde vše chronologicky
                if ($event['type'] === 'tournament_start') {
                    continue 2;
                }
            }
        }

        $date = $stop !== null ? (string) $stop['game_date'] : $target;
        $changes = [
            'current_game_date' => $date,
            'last_simulated_game_date' => $date,
            'game_status' => $stop !== null ? 'awaiting_decision' : 'idle',
            'active_event_id' => $stop !== null ? (int) $stop['id'] : null,
            'active_tournament_id' => $stop !== null && $stop['career_tournament_id'] !== null ? (int) $stop['career_tournament_id'] : null,
        ];

        return [
            'changes' => $changes,
            'result' => [
                'from' => $from,
                'to' => $date,
                'days' => GameDate::diffDays($from, $date),
                'mode' => $request['mode'],
                'processed' => $processed,
                'stopped_on' => $stop !== null ? ['event_id' => (int) $stop['id'], 'type' => $stop['type'], 'title' => $stop['title']] : null,
            ],
            'reason' => 'advance',
        ];
    }

    /**
     * @param array<string, mixed> $career zamčený řádek career_saves
     * @return array{changes:array<string, mixed>, result:array<string, mixed>, reason:string}
     */
    public function decide(array $career, int $eventId, string $choice): array
    {
        $careerId = (int) $career['id'];
        $event = $this->db->fetch('SELECT * FROM career_events WHERE id = ? AND career_id = ? FOR UPDATE', [$eventId, $careerId]);
        if ($event === null) {
            throw new CareerException('Událost nenalezena.', 404, 'not_found');
        }
        if ($event['status'] !== 'awaiting_user' || (int) ($career['active_event_id'] ?? 0) !== $eventId) {
            throw new CareerException('Tahle událost už rozhodnutí nečeká.', 409, 'not_awaiting');
        }
        $option = current(array_filter(self::options((string) $event['type']), static fn (array $o): bool => $o['choice'] === $choice));
        if ($option === false) {
            throw CareerException::validation(['choice' => 'Tuhle volbu u této události nejde použít.']);
        }
        if (!$option['available']) {
            throw new CareerException((string) $option['note'], 409, 'not_available');
        }

        $date = (string) $career['current_game_date'];
        $changes = ['game_status' => 'idle', 'active_event_id' => null, 'active_tournament_id' => null];
        $result = ['event_id' => $eventId, 'type' => $event['type'], 'choice' => $choice];
        $tournamentId = $event['career_tournament_id'] !== null ? (int) $event['career_tournament_id'] : null;

        switch ($event['type']) {
            case 'registration':
                if ($choice === 'register' && $this->world !== null) {
                    $t = $this->db->fetch('SELECT * FROM career_tournaments WHERE id = ? AND career_id = ?', [(int) $tournamentId, $careerId]);
                    $this->world->finance->entryFee($career, $t, $date);
                }
                $this->entry($careerId, (int) $tournamentId, $choice === 'register' ? 'registered' : 'declined', $date);
                break;
            case 'tournament_start':
                if ($choice === 'withdraw') {
                    $this->entry($careerId, (int) $tournamentId, 'withdrawn', $date);
                    // Odstoupení před prvním zápasem: startovné se vrací
                    if ($this->world !== null) {
                        $t = $this->db->fetch('SELECT * FROM career_tournaments WHERE id = ? AND career_id = ?', [(int) $tournamentId, $careerId]);
                        $this->world->finance->refundEntry($career, $t, $date);
                    }
                }
                break;
            case 'round':
                $roundId = (int) (json_decode((string) $event['payload'], true)['round_id'] ?? 0);
                if ($choice === 'play') {
                    // Zápas běží v aplikaci; událost zůstává aktivní, dokud zápas neskončí
                    $changes = $this->world->matches->begin($career, $roundId, $date) + ['active_event_id' => $eventId, 'active_tournament_id' => $tournamentId];
                    $result['match'] = $changes['active_match_id'];

                    return ['changes' => $changes, 'result' => $result, 'reason' => 'match_start'];
                }
                $this->world->tournaments->resolveUserMatch($career, $roundId, $choice, $date);
                $changes['active_match_id'] = null;
                $result['round'] = $roundId;

                return ['changes' => $changes, 'result' => $result, 'reason' => 'decision:round'];
            case 'season_end':
                $season = (int) $career['current_season'];
                $next = $season + 1;
                $nextStart = GameDate::addDays($date, 1);
                $result['summary'] = $this->world?->closer->close($career, $season, $date);
                $this->db->query('UPDATE career_seasons SET status = \'completed\' WHERE career_id = ? AND season = ?', [$careerId, $season]);
                $player = $this->db->fetch('SELECT * FROM career_players WHERE career_id = ? AND is_user = 1', [$careerId]) ?? [];
                $opened = $this->seasons->openSeason($career, $next, $player, $nextStart);
                $this->world?->rankings->alignToCorrespondingEvents($careerId);
                if ($this->world !== null && $player !== [] && $player['tour_card_until'] !== null && (int) $player['tour_card_until'] >= $next) {
                    $this->world->finance->membership($career, $next, $nextStart);
                }
                $changes['current_season'] = $next;
                $changes['current_game_date'] = $nextStart;
                $changes['last_simulated_game_date'] = $nextStart;
                $result['new_season'] = $opened;
                break;
        }
        $this->resolve($eventId, ['choice' => $choice], $date);

        return ['changes' => $changes, 'result' => $result, 'reason' => 'decision:' . $event['type']];
    }

    /**
     * Zpracuje jednu událost. Vrací 'awaiting_user', když čeká na rozhodnutí, jinak 'resolved'.
     *
     * @param array<string, mixed> $career
     * @param array<string, mixed> $event
     * @param array<string, mixed> $settings
     */
    private function process(array $career, array $event, array $settings): string
    {
        $careerId = (int) $career['id'];
        $date = (string) $event['game_date'];
        switch ($event['type']) {
            case 'registration':
                // Starší uložené hry mají v kalendáři i turnaje, které kariéra nehraje (Women's Series)
                $tier = $this->db->fetch('SELECT tier FROM career_tournaments WHERE id = ? AND career_id = ?', [(int) $event['career_tournament_id'], $careerId])['tier'] ?? null;
                if (in_array($tier, SeasonEngine::UNPLAYED_TIERS, true)) {
                    $this->entry($careerId, (int) $event['career_tournament_id'], 'declined', $date);
                    $this->resolve((int) $event['id'], ['auto' => 'not_played'], $date);

                    return 'resolved';
                }
                if (($settings['stop_on']['registration'] ?? true) === false) {
                    $this->entry($careerId, (int) $event['career_tournament_id'], 'declined', $date);
                    $this->resolve((int) $event['id'], ['auto' => 'declined'], $date);

                    return 'resolved';
                }

                return $this->await($event);
            case 'tournament_start':
                if ($this->world === null) {
                    $this->resolve((int) $event['id'], ['participating' => false], $date);

                    return 'resolved';
                }
                $this->world->tournaments->start($career, (int) $event['career_tournament_id'], $date);
                $this->resolve((int) $event['id'], ['started' => true], $date);

                return 'resolved';
            case 'round':
                $roundId = (int) (json_decode((string) $event['payload'], true)['round_id'] ?? 0);
                $outcome = $this->world?->tournaments->playRound($career, $roundId, $date) ?? 'resolved';
                if ($outcome === 'awaiting_user') {
                    return $this->await($event);
                }
                $this->resolve((int) $event['id'], ['round' => 'completed'], $date);

                return 'resolved';
            case 'month':
                $this->world?->monthly($career, $date);
                $this->resolve((int) $event['id'], ['month' => substr($date, 0, 7)], $date);

                return 'resolved';
            case 'season_end':
                return $this->await($event);
            default:
                $this->resolve((int) $event['id'], ['ignored' => true], $date);

                return 'resolved';
        }
    }

    /** @param array<string, mixed> $event */
    private function await(array $event): string
    {
        $this->db->query('UPDATE career_events SET status = \'awaiting_user\' WHERE id = ?', [(int) $event['id']]);

        return 'awaiting_user';
    }

    /** @param array<string, mixed> $resolution */
    private function resolve(int $eventId, array $resolution, string $date): void
    {
        $this->db->query(
            'UPDATE career_events SET status = \'resolved\', resolution = ?, resolved_on_game_date = ? WHERE id = ?',
            [json_encode($resolution), $date, $eventId]
        );
    }

    private function entry(int $careerId, int $tournamentId, string $status, string $date): void
    {
        $player = $this->db->fetch('SELECT id FROM career_players WHERE career_id = ? AND is_user = 1', [$careerId]);
        if ($player === null || $tournamentId < 1) {
            throw new CareerException('Hráč kariéry chybí. Spusť diagnostiku uložené hry.', 500, 'corrupt_save');
        }
        $this->db->query(
            'INSERT INTO career_tournament_entries (career_id, career_tournament_id, career_player_id, status, decided_on_game_date)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), decided_on_game_date = VALUES(decided_on_game_date)',
            [$careerId, $tournamentId, (int) $player['id'], $status, $date]
        );
    }

    private function nextTournamentDate(int $careerId, string $from): ?string
    {
        $row = $this->db->fetch(
            'SELECT MIN(start_date) AS d FROM career_tournaments WHERE career_id = ? AND start_date > ? AND status = \'scheduled\'',
            [$careerId, $from]
        );

        return $row['d'] ?? null;
    }

    /** @return array<string, mixed> */
    private function settings(int $careerId): array
    {
        $row = $this->db->fetch('SELECT settings FROM career_settings WHERE career_id = ?', [$careerId]);

        return json_decode((string) ($row['settings'] ?? '{}'), true) ?: [];
    }
}
