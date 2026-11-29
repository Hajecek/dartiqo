<?php

declare(strict_types=1);

namespace App\Career;

use App\Career\Engine\CalendarEngine;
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

    public function __construct(private readonly Database $careerDb, private readonly ?Database $mainDb = null)
    {
        $this->access = new CareerAccess($careerDb);
        $this->reader = new CareerStateReader($careerDb);
        $this->saves = new SaveGameEngine($careerDb, $this->access, $this->reader);
        $this->seasons = new SeasonEngine($careerDb);
        $this->calendar = new CalendarEngine($careerDb, $this->seasons);
        $this->profiles = new PlayerProfileFactory();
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

                $world = (new WorldSeeder($this->careerDb, $this->profiles))->seedPlayers($careerId, $season, $seed);
                $row = $this->careerDb->fetch('SELECT * FROM career_saves WHERE id = ?', [$careerId]);
                $player = $this->careerDb->fetch('SELECT * FROM career_players WHERE id = ?', [$playerId]);
                $opened = $this->seasons->openSeason($row, $season, $player, $startDate);
                $latestBatch = $this->careerDb->fetch('SELECT MAX(id) AS id FROM pdc_import_batches WHERE status = \'completed\'');
                $this->careerDb->update('career_saves', ['reference_snapshot' => json_encode([
                    'latest_import_batch_id' => isset($latestBatch['id']) ? (int) $latestBatch['id'] : null,
                    'player_batches' => $world['batches'],
                    'reference_players' => $world['players'],
                    'reference_players_with_stats' => $world['with_stats'],
                    'calendar' => $opened,
                ])], 'id = :career_id', ['career_id' => $careerId]);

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
