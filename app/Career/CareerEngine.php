<?php

declare(strict_types=1);

namespace App\Career;

use App\Career\Engine\CalendarEngine;
use App\Career\Engine\CareerQueries;
use App\Career\Engine\CareerWorld;
use App\Career\Engine\FinanceEngine;
use App\Career\Engine\CareerStateReader;
use App\Career\Engine\DartiqoStatsReader;
use App\Career\Engine\PlayerProfileFactory;
use App\Career\Engine\SaveGameEngine;
use App\Career\Engine\SeasonEngine;
use App\Career\Engine\WorldSeeder;
use App\Career\Support\CareerAccess;
use App\Career\Support\CareerException;
use App\Career\Support\CareerInput;
use App\Career\Support\DeterministicRandom;
use App\Core\Database;
use PDOException;

/**
 * Hlavní orchestrace kariérního režimu. Kontrolery (web i API) volají jen tuto třídu.
 * `$userId` vždy pochází z ověřené session/tokenu, nikdy z těla požadavku.
 */
final class CareerEngine
{
    public const DEFAULT_SETTINGS = ['stop_on' => ['registration' => true]];
    /** Ochrana proti zahlcení – jedna osoba nepotřebuje stovky uložených her. */
    public const MAX_CAREERS_PER_USER = 20;

    private readonly CareerAccess $access;
    private readonly CareerStateReader $reader;
    private readonly SaveGameEngine $saves;
    private readonly SeasonEngine $seasons;
    private readonly CalendarEngine $calendar;
    private readonly PlayerProfileFactory $profiles;
    public readonly CareerWorld $world;
    public readonly CareerQueries $queries;

    public function __construct(private readonly Database $careerDb, private readonly ?Database $mainDb = null)
    {
        $this->access = new CareerAccess($careerDb);
        $this->reader = new CareerStateReader($careerDb);
        $this->saves = new SaveGameEngine($careerDb, $this->access, $this->reader);
        $this->seasons = new SeasonEngine($careerDb);
        $this->profiles = new PlayerProfileFactory();
        $this->world = new CareerWorld($careerDb, $this->profiles);
        $this->calendar = new CalendarEngine($careerDb, $this->seasons, $this->world);
        $this->queries = new CareerQueries($careerDb, $this->access, $this->world);
    }

    public static function make(): self
    {
        return new self(career_db(), db());
    }

    /** @return list<array<string, mixed>> */
    public function list(int $userId): array
    {
        $rows = $this->careerDb->fetchAll(
            'SELECT s.*, p.first_name, p.last_name, p.nickname, p.country_code, p.avatar, p.tour_card_until,
                    (SELECT COUNT(*) FROM career_tournament_entries e WHERE e.career_id = s.id AND e.status = \'registered\') AS registrations
             FROM career_saves s
             LEFT JOIN career_players p ON p.career_id = s.id AND p.is_user = 1
             WHERE s.user_id = ? AND s.status = \'active\'
             ORDER BY COALESCE(s.last_played_at, s.created_at) DESC, s.id DESC',
            [$userId]
        );

        return array_map(static fn (array $r): array => CareerStateReader::summary($r) + [
            'player' => [
                'first_name' => $r['first_name'],
                'last_name' => $r['last_name'],
                'nickname' => $r['nickname'],
                'country' => $r['country_code'],
                'avatar' => $r['avatar'],
                'tour_card' => $r['tour_card_until'] !== null && (int) $r['tour_card_until'] >= (int) $r['current_season'],
            ],
            'registrations' => (int) $r['registrations'],
        ], $rows);
    }

    /** @return array<string, mixed> řádek career_saves po ověření vlastnictví */
    public function careerRow(int $userId, string $publicId): array
    {
        return $this->access->own($userId, $publicId);
    }

    /** @return array<string, mixed> */
    public function state(int $userId, string $publicId): array
    {
        return $this->reader->state($this->access->own($userId, $publicId));
    }

    /** @return list<array<string, mixed>> kalendář aktuální sezóny */
    public function calendar(int $userId, string $publicId): array
    {
        return $this->reader->calendar($this->access->own($userId, $publicId));
    }

    /**
     * Průvodce založením kariéry. Opakovaný požadavek se stejným idempotency_key vrátí tutéž kariéru.
     *
     * @param array<string, mixed> $raw
     * @return array{id:string,created:bool,state:array<string, mixed>}
     */
    public function create(int $userId, array $raw): array
    {
        if ($userId < 1) {
            throw CareerException::notFound();
        }
        $input = CareerInput::creation($raw);
        if ($input['creation_key'] !== null && ($existing = $this->byCreationKey($userId, $input['creation_key'])) !== null) {
            return ['id' => $existing['public_id'], 'created' => false, 'state' => $this->reader->state($existing)];
        }
        $count = (int) ($this->careerDb->fetch('SELECT COUNT(*) AS n FROM career_saves WHERE user_id = ? AND status = \'active\'', [$userId])['n'] ?? 0);
        if ($count >= self::MAX_CAREERS_PER_USER) {
            throw new CareerException('Můžeš mít nejvýše ' . self::MAX_CAREERS_PER_USER . ' kariér. Nějakou smaž.', 422, 'limit');
        }

        // Snapshot skutečných statistik se čte z hlavní DB ještě před transakcí kariérní DB.
        $stats = null;
        if ($input['ability_mode'] === 'dartiqo_stats') {
            $stats = $this->mainDb !== null ? (new DartiqoStatsReader($this->mainDb))->snapshot($userId) : null;
        }
        $seed = DeterministicRandom::newSeed();
        $season = (int) $input['start_season'];
        $startDate = sprintf('%04d-01-01', $season);

        try {
            $career = $this->careerDb->transaction(function () use ($userId, $input, $stats, $seed, $season, $startDate): array {
                $publicId = bin2hex(random_bytes(12));
                $careerId = $this->careerDb->insert('career_saves', [
                    'public_id' => $publicId,
                    'creation_key' => $input['creation_key'],
                    'user_id' => $userId,
                    'name' => $input['name'],
                    'difficulty' => $input['difficulty'],
                    'career_type' => $input['career_type'],
                    'start_level' => $input['start_level'],
                    'ability_mode' => $input['ability_mode'],
                    'start_season' => $season,
                    'current_season' => $season,
                    'current_game_date' => $startDate,
                    'last_simulated_game_date' => $startDate,
                    'game_status' => 'idle',
                    'simulation_seed' => $seed,
                    'state_version' => 1,
                    'last_played_at' => gmdate('Y-m-d H:i:s'),
                ]);
                $this->careerDb->insert('career_settings', ['career_id' => $careerId, 'settings' => json_encode(self::DEFAULT_SETTINGS)]);

                $attrs = $this->profiles->forUser($input, $stats, $seed);
                // Síla soupeřů podle úrovně uživatele a obtížnosti; legenda = skutečné hodnoty PDC
                $scale = $this->profiles->strengthScale((float) $attrs['three_dart_average'], $input['difficulty']);
                // Bez skutečných statistik je úroveň odhad: doladí se podle prvních dohraných zápasů
                $calibration = $attrs['source'] !== 'dartiqo_stats' && $input['difficulty'] !== 'legend' ? 'pending' : null;
                $this->careerDb->update('career_saves', ['strength_scale' => $scale, 'calibration' => $calibration], 'id = :career_id', ['career_id' => $careerId]);
                $tourCardUntil = $input['start_level'] === 'tour_card' ? $season + 1 : null;
                $playerId = $this->careerDb->insert('career_players', [
                    'career_id' => $careerId,
                    'is_user' => 1,
                    'origin' => 'user',
                    'first_name' => $input['first_name'],
                    'last_name' => $input['last_name'],
                    'nickname' => $input['nickname'],
                    'country_code' => $input['country'],
                    'birth_date' => $input['birth_date'],
                    'hand' => $input['hand'],
                    'avatar' => $input['avatar'],
                    'tour_card_until' => $tourCardUntil,
                    'tour_card_route' => $tourCardUntil !== null ? 'Start kariéry' : null,
                ]);
                $this->careerDb->insert('career_player_attributes', [
                    'career_player_id' => $playerId,
                    'career_id' => $careerId,
                    'three_dart_average' => $attrs['three_dart_average'],
                    'first9_average' => $attrs['first9_average'],
                    'checkout_pct' => $attrs['checkout_pct'],
                    'per_leg_180' => $attrs['per_leg_180'],
                    'scoring' => $attrs['scoring'],
                    'finishing' => $attrs['finishing'],
                    'consistency' => $attrs['consistency'],
                    'pressure' => $attrs['pressure'],
                    'mental' => $attrs['mental'],
                    'deciding_leg' => $attrs['deciding_leg'],
                    'source' => $attrs['source'],
                    'source_snapshot' => json_encode($attrs['source_snapshot'], JSON_UNESCAPED_UNICODE),
                ]);

                $world = (new WorldSeeder($this->careerDb, $this->profiles))->seedPlayers($careerId, $season, $seed, $scale);
                // Amatérská a regionální scéna + mladí talenti (fiktivní, označení jako vygenerovaní)
                $generated = $this->world->generator->generate($careerId, $seed, 420, 'amateur', $season, 'start', $scale)
                    + $this->world->generator->generate($careerId, $seed, 30, 'talent', $season, 'start', $scale);
                $rankedFromReference = $this->world->rankings->seedFromReference($careerId, $season);
                $balance = (float) ($this->world->rules->get('starting_balance', $season, [])[$input['start_level']] ?? 0);
                $row = $this->careerDb->fetch('SELECT * FROM career_saves WHERE id = ?', [$careerId]);
                $player = $this->careerDb->fetch('SELECT * FROM career_players WHERE id = ?', [$playerId]);
                $opened = $this->seasons->openSeason($row, $season, $player, $startDate);
                $latestBatch = $this->careerDb->fetch('SELECT MAX(id) AS id FROM pdc_import_batches WHERE status = \'completed\'');
                $this->careerDb->update('career_saves', ['reference_snapshot' => json_encode([
                    'latest_import_batch_id' => isset($latestBatch['id']) ? (int) $latestBatch['id'] : null,
                    'player_batches' => $world['batches'],
                    'reference_players' => $world['players'],
                    'reference_players_with_stats' => $world['with_stats'],
                    'generated_players' => $generated,
                    'reference_ranking_players' => $rankedFromReference,
                    'calendar' => $opened,
                ])], 'id = :career_id', ['career_id' => $careerId]);
                if ($balance > 0) {
                    $this->world->finance->book($careerId, $startDate, 'starting_balance', $balance, 'Počáteční zůstatek kariéry', 'start-balance', true);
                }
                if ($tourCardUntil !== null) {
                    $this->world->finance->membership($this->careerDb->fetch('SELECT * FROM career_saves WHERE id = ?', [$careerId]), $season, $startDate);
                }
                $this->world->chronicle->news($careerId, $startDate, 'career', 'Začíná kariéra ' . trim($input['first_name'] . ' ' . $input['last_name']),
                    'Sezóna ' . $season . ', start: ' . $input['start_level'] . '.', 'career-start', 2, true);

                $row = $this->careerDb->fetch('SELECT * FROM career_saves WHERE id = ?', [$careerId]);
                $this->saves->checkpoint($row, 'created');

                return $row;
            });
        } catch (PDOException $e) {
            // Souběžný požadavek se stejným klíčem: vrátí kariéru, kterou založil ten první.
            if ($e->getCode() === '23000' && $input['creation_key'] !== null && ($existing = $this->byCreationKey($userId, $input['creation_key'])) !== null) {
                return ['id' => $existing['public_id'], 'created' => false, 'state' => $this->reader->state($existing)];
            }
            throw $e;
        }

        return ['id' => $career['public_id'], 'created' => true, 'state' => $this->reader->state($career)];
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public function advance(int $userId, string $publicId, array $raw, ?string $idempotencyKey): array
    {
        $request = CareerInput::advance($raw);
        $expected = CareerInput::expectedVersion($raw['expected_version'] ?? null);

        return $this->saves->mutate($userId, $publicId, 'advance', $idempotencyKey, $expected, $request,
            fn (array $career): array => $this->calendar->advance($career, $request));
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public function decide(int $userId, string $publicId, int $eventId, array $raw, ?string $idempotencyKey): array
    {
        $choice = CareerInput::choice($raw['choice'] ?? null);
        $expected = CareerInput::expectedVersion($raw['expected_version'] ?? null);

        return $this->saves->mutate($userId, $publicId, 'decide', $idempotencyKey, $expected, ['event' => $eventId, 'choice' => $choice],
            fn (array $career): array => $this->calendar->decide($career, $eventId, $choice));
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public function rename(int $userId, string $publicId, array $raw, ?string $idempotencyKey): array
    {
        $name = CareerInput::name($raw['name'] ?? null);
        $expected = CareerInput::expectedVersion($raw['expected_version'] ?? null);

        return $this->saves->mutate($userId, $publicId, 'rename', $idempotencyKey, $expected, ['name' => $name],
            static fn (array $career): array => ['changes' => ['name' => $name], 'result' => ['name' => $name], 'reason' => 'rename']);
    }

    // ───────────── zápas v aplikaci ─────────────

    /** @return array<string, mixed> */
    public function match(int $userId, string $publicId, int $matchId): array
    {
        $career = $this->access->own($userId, $publicId);

        return ['match' => $this->world->matches->view($career, $matchId), 'career' => CareerStateReader::summary($career)];
    }

    /**
     * Náhled statistik z Dartiqo pro průvodce založením kariéry: jen vlastní data přihlášeného uživatele, nic neukládá.
     *
     * @return array{matches:int,average:?float,checkout_pct:?float,usable:bool,needed:int}
     */
    public function abilityPreview(int $userId): array
    {
        if ($userId < 1) {
            throw CareerException::notFound();
        }
        $stats = $this->mainDb !== null ? (new DartiqoStatsReader($this->mainDb))->snapshot($userId) : null;
        $matches = (int) ($stats['matches'] ?? 0);
        $average = isset($stats['average']) ? round((float) $stats['average'], 1) : null;
        $checkout = ($stats['attempts'] ?? 0) > 0 && isset($stats['checkoutRate']) ? round((float) $stats['checkoutRate'], 1) : null;

        return [
            'matches' => $matches,
            'average' => $average,
            'checkout_pct' => $checkout,
            'usable' => $matches >= PlayerProfileFactory::MIN_MATCHES && $average !== null,
            'needed' => PlayerProfileFactory::MIN_MATCHES,
        ];
    }

    /**
     * Předpověď zápasu uživatele (jen čte, nic neukládá). Vlastnictví kariéry ověří access->own.
     *
     * @return array<string, mixed>
     */
    public function forecast(int $userId, string $publicId, int $matchId): array
    {
        $career = $this->access->own($userId, $publicId);

        return ['forecast' => $this->world->tournaments->forecastUserMatch($career, $matchId)];
    }

    /**
     * Šipka uživatele (autosave po každé šipce). Idempotentní přes dartId.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public function dart(int $userId, string $publicId, int $matchId, array $raw): array
    {
        $response = $this->saves->mutate($userId, $publicId, 'dart', null, null, $raw, function (array $career) use ($matchId, $raw): array {
            if ($career['game_status'] !== 'in_match' || (int) $career['active_match_id'] !== $matchId) {
                throw new CareerException('Tenhle zápas teď neběží.', 409, 'not_in_match');
            }
            $r = $this->world->matches->dart($career, $matchId, $raw);
            $changes = $r['finished'] ? ['game_status' => 'idle', 'active_match_id' => null, 'active_event_id' => null, 'active_tournament_id' => null] : [];

            return ['changes' => $changes, 'result' => $r, 'reason' => $r['finished'] ? 'match_finished' : 'dart', 'checkpoint' => $r['finished']];
        });
        $career = $this->access->own($userId, $publicId);
        $response['match'] = $this->world->matches->view($career, $matchId);

        return $response;
    }

    /**
     * Živá simulace zápasu (viz MatchEngine::autoplay). Vrací stav zápasu se všemi šipkami.
     *
     * @param array<string, mixed> $raw {interactive, skip}
     * @return array<string, mixed>
     */
    public function autoplay(int $userId, string $publicId, int $matchId, array $raw): array
    {
        $input = ['interactive' => (bool) ($raw['interactive'] ?? false), 'skip' => (bool) ($raw['skip'] ?? false)];
        $response = $this->saves->mutate($userId, $publicId, 'autoplay', null, null, ['match' => $matchId, 'n' => microtime(true)] + $input, function (array $career) use ($matchId, $input): array {
            if ($career['game_status'] !== 'in_match' || (int) $career['active_match_id'] !== $matchId) {
                throw new CareerException('Tenhle zápas teď neběží.', 409, 'not_in_match');
            }
            $r = $this->world->matches->autoplay($career, $matchId, $input);
            $changes = $r['finished'] ? ['game_status' => 'idle', 'active_match_id' => null, 'active_event_id' => null, 'active_tournament_id' => null] : [];

            return ['changes' => $changes, 'result' => $r, 'reason' => $r['finished'] ? 'match_finished' : 'autoplay', 'checkpoint' => $r['finished']];
        });
        $response['match'] = $this->world->matches->view($this->access->own($userId, $publicId), $matchId);

        return $response;
    }

    /** @return array<string, mixed> */
    public function undoDart(int $userId, string $publicId, int $matchId): array
    {
        $response = $this->saves->mutate($userId, $publicId, 'undo', null, null, ['match' => $matchId, 'n' => microtime(true)], function (array $career) use ($matchId): array {
            if ($career['game_status'] !== 'in_match' || (int) $career['active_match_id'] !== $matchId) {
                throw new CareerException('Tenhle zápas teď neběží.', 409, 'not_in_match');
            }
            $this->world->matches->undo($career, $matchId);

            return ['result' => ['undone' => true], 'reason' => 'undo', 'checkpoint' => false];
        });
        $response['match'] = $this->world->matches->view($this->access->own($userId, $publicId), $matchId);

        return $response;
    }

    // ───────────── trénink, vybavení, sponzoři ─────────────

    /**
     * TrainingEngine: jeden trénink za herní den. Zlepšení se zmenšuje s úrovní, přidává únavu, něco stojí.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public function train(int $userId, string $publicId, array $raw, ?string $idempotencyKey): array
    {
        $focus = is_string($raw['focus'] ?? null) && in_array($raw['focus'], ['scoring', 'finishing', 'consistency', 'mental', 'rest'], true) ? $raw['focus'] : null;
        $intensity = is_string($raw['intensity'] ?? null) && isset(FinanceEngine::TRAINING[$raw['intensity']]) ? $raw['intensity'] : 'normal';
        if ($focus === null) {
            throw CareerException::validation(['focus' => 'Vyber zaměření tréninku.']);
        }

        return $this->saves->mutate($userId, $publicId, 'train', $idempotencyKey, null, ['focus' => $focus, 'intensity' => $intensity], function (array $career) use ($focus, $intensity): array {
            if ($career['game_status'] !== 'idle') {
                throw new CareerException('Trénovat jde, jen když nic nečeká na rozhodnutí.', 409, 'decision_pending');
            }
            $careerId = (int) $career['id'];
            $date = (string) $career['current_game_date'];
            if ($this->careerDb->fetch('SELECT 1 FROM career_training WHERE career_id = ? AND game_date = ?', [$careerId, $date]) !== null) {
                throw new CareerException('Dnes už jsi trénoval. Posuň čas o den.', 409, 'already_trained');
            }
            $plan = FinanceEngine::TRAINING[$intensity];
            $user = $this->careerDb->fetch('SELECT p.id, a.* FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id WHERE p.career_id = ? AND p.is_user = 1', [$careerId]);
            if ($plan['cost'] > 0 && $career['career_type'] === 'realistic' && $this->world->finance->balance($careerId) < $plan['cost']) {
                throw new CareerException('Na trénink s koučem nemáš dost peněz.', 409, 'insufficient_funds');
            }
            $effect = [];
            $fatigue = (int) $user['fatigue'];
            if ($focus === 'rest') {
                $fatigue = max(0, $fatigue - 12);
                $effect['fatigue'] = -12;
            } else {
                // Klesající výnos: čím lepší atribut, tím menší zisk
                $gain = $plan['gain'] * (1 - min(0.9, (float) $user['three_dart_average'] / 120)) * 2;
                $updates = match ($focus) {
                    'scoring' => ['three_dart_average' => round((float) $user['three_dart_average'] + $gain, 2), 'first9_average' => round((float) $user['first9_average'] + $gain * 1.1, 2), 'scoring' => min(99, (int) $user['scoring'] + ($gain > 0.25 ? 1 : 0))],
                    'finishing' => ['checkout_pct' => round(min(60, (float) $user['checkout_pct'] + $gain * 0.8), 2), 'finishing' => min(99, (int) $user['finishing'] + ($gain > 0.2 ? 1 : 0))],
                    'consistency' => ['consistency' => min(99, (int) $user['consistency'] + 1)],
                    'mental' => ['pressure' => min(99, (int) $user['pressure'] + 1), 'mental' => min(99, (int) $user['mental'] + 1), 'deciding_leg' => min(99, (int) $user['deciding_leg'] + ($intensity === 'hard' ? 1 : 0))],
                };
                $this->careerDb->update('career_player_attributes', $updates, 'career_player_id = :pid', ['pid' => (int) $user['id']]);
                $effect = $updates;
                $fatigue = min(60, $fatigue + $plan['fatigue']);
                $effect['fatigue'] = $plan['fatigue'];
            }
            $this->careerDb->query('UPDATE career_player_attributes SET fatigue = ? WHERE career_player_id = ?', [$fatigue, (int) $user['id']]);
            if ($plan['cost'] > 0 && $focus !== 'rest') {
                $this->world->finance->book($careerId, $date, 'training', -$plan['cost'], 'Trénink s koučem (' . $focus . ')', 'training:' . $date, true);
            }
            $this->careerDb->insert('career_training', ['career_id' => $careerId, 'game_date' => $date, 'focus' => $focus, 'intensity' => $intensity, 'cost' => $focus === 'rest' ? 0 : $plan['cost'], 'effect' => json_encode($effect)]);

            return ['result' => ['focus' => $focus, 'intensity' => $intensity, 'effect' => $effect], 'reason' => 'training'];
        });
    }

    /** @return array<string, mixed> */
    public function buyEquipment(int $userId, string $publicId, array $raw, ?string $idempotencyKey): array
    {
        $item = is_string($raw['item'] ?? null) && isset(FinanceEngine::EQUIPMENT[$raw['item']]) ? $raw['item'] : null;
        if ($item === null) {
            throw CareerException::validation(['item' => 'Neznámé vybavení.']);
        }

        return $this->saves->mutate($userId, $publicId, 'equipment', $idempotencyKey, null, ['item' => $item], function (array $career) use ($item): array {
            $careerId = (int) $career['id'];
            $spec = FinanceEngine::EQUIPMENT[$item];
            if ($this->careerDb->fetch('SELECT 1 FROM career_financial_transactions WHERE career_id = ? AND tx_key = ?', [$careerId, 'equipment:' . $item]) !== null) {
                throw new CareerException('Tohle vybavení už máš.', 409, 'already_owned');
            }
            if ($career['career_type'] === 'realistic' && $this->world->finance->balance($careerId) < $spec['cost']) {
                throw new CareerException('Na ' . $spec['name'] . ' nemáš dost peněz.', 409, 'insufficient_funds');
            }
            $user = $this->careerDb->fetch('SELECT p.id, a.* FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id WHERE p.career_id = ? AND p.is_user = 1', [$careerId]);
            $updates = [];
            foreach (['consistency', 'scoring', 'finishing', 'mental'] as $attr) {
                if (isset($spec[$attr])) {
                    $updates[$attr] = min(99, (int) $user[$attr] + $spec[$attr]);
                }
            }
            $this->careerDb->update('career_player_attributes', $updates, 'career_player_id = :pid', ['pid' => (int) $user['id']]);
            $this->world->finance->book($careerId, (string) $career['current_game_date'], 'equipment', -$spec['cost'], $spec['name'], 'equipment:' . $item, true);

            return ['result' => ['item' => $item, 'effect' => $updates], 'reason' => 'equipment'];
        });
    }

    /** @return array<string, mixed> */
    public function sponsor(int $userId, string $publicId, int $sponsorId, array $raw, ?string $idempotencyKey): array
    {
        $accept = ($raw['choice'] ?? '') === 'accept';

        return $this->saves->mutate($userId, $publicId, 'sponsor', $idempotencyKey, null, ['sponsor' => $sponsorId, 'accept' => $accept], function (array $career) use ($sponsorId, $accept): array {
            $this->world->finance->decideSponsor((int) $career['id'], $sponsorId, $accept, (string) $career['current_game_date']);

            return ['result' => ['sponsor' => $sponsorId, 'accepted' => $accept], 'reason' => 'sponsor'];
        });
    }

    /** Měkké smazání: kariéra zmizí uživateli, data zůstanou pro diagnostiku a obnovu adminem. */
    public function delete(int $userId, string $publicId, ?string $idempotencyKey): array
    {
        return $this->saves->mutate($userId, $publicId, 'delete', $idempotencyKey, null, [],
            static fn (array $career): array => ['changes' => ['status' => 'deleted', 'deleted_at' => gmdate('Y-m-d H:i:s')], 'result' => ['deleted' => true], 'reason' => 'delete']);
    }

    /** @return array<string, mixed>|null */
    private function byCreationKey(int $userId, string $key): ?array
    {
        return $this->careerDb->fetch('SELECT * FROM career_saves WHERE user_id = ? AND creation_key = ? AND status = \'active\'', [$userId, $key]);
    }
}
