<?php

declare(strict_types=1);

namespace App\Social\Messages\Duels;

use App\Core\Database;
use App\Social\Messages\Battles\BattleRepository;
use App\Social\Messages\MessageRepository;
use App\Social\Messages\Streaks\PairStreaks;
use App\Social\SocialNotFound;
use App\Social\SocialPeople;
use Closure;
use InvalidArgumentException;

/**
 * Daily Duel: denní výzva dvojice poslaná zprávou. Oba hrají nezávisle (jeden pokus, 24 h).
 *
 * Klient posílá jen jednotlivé náhozy v pořadí; skóre, konec i vítěze počítá server (DuelChallenges).
 * Pokus musí jít rozumným tempem (žádné „nahrání“ celé výzvy během vteřiny) a nejde ho začít znovu.
 * open → completed (oba dohráli, nebo termín: kdo dohrál, vyhrává) / declined / cancelled / expired.
 */
final class DuelService
{
    public const TTL = 86400;
    /** Nejkratší možný čas na šipku (s): rychlejší náhozy server odmítne. */
    public const SECONDS_PER_DART = 1.0;

    /** @var Closure(int, int, string, string): void push: od, komu, uuid konverzace, text */
    private Closure $push;
    /** @var Closure(int, string, string, array<string, mixed>): int|null */
    private ?Closure $postSystem = null;
    /** @var Closure(): float */
    private Closure $clock;

    public function __construct(
        private readonly DuelRepository $repo,
        private readonly MessageRepository $messages,
        private readonly SocialPeople $people,
        private readonly Database $main,
        private readonly PairStreaks $streaks,
        ?Closure $push = null,
        ?Closure $clock = null,
    ) {
        $this->push = $push ?? static function (int $from, int $to, string $conversation, string $text): void {
            \App\Social\SocialPush::make()->duel($from, $to, $conversation, $text);
        };
        $this->clock = $clock ?? static fn (): float => microtime(true);
    }

    public function setPostSystem(Closure $postSystem): void
    {
        $this->postSystem = $postSystem;
    }

    /** Náhradní push a hodiny (testy). */
    public function setPush(Closure $push): void
    {
        $this->push = $push;
    }

    public function setClock(Closure $clock): void
    {
        $this->clock = $clock;
    }

    public function repo(): DuelRepository
    {
        return $this->repo;
    }

    /**
     * Ověří duel od klienta (bez zápisu).
     *
     * @param array<string, mixed> $input challenge (klíč; výchozí výzva dne), rematch_of (uuid)
     * @return array{challenge: string, rematchOf: ?int}
     */
    public function prepare(int $from, int $to, array $input): array
    {
        if ($from === $to) {
            throw new InvalidArgumentException('Sám sebe vyzvat nejde.');
        }
        if (!$this->friends($from, $to)) {
            throw new InvalidArgumentException('Daily Duel jde poslat jen kamarádovi.');
        }
        $challenge = $input['challenge'] ?? null;
        $challenge = is_string($challenge) && $challenge !== '' ? $challenge : DuelChallenges::ofDay((int) ($this->clock)());
        if (!DuelChallenges::exists($challenge)) {
            throw new InvalidArgumentException('Neznámá výzva.');
        }
        $rematchOf = null;
        if (is_string($input['rematch_of'] ?? null) && $input['rematch_of'] !== '') {
            $previous = $this->repo->byUuid((string) $input['rematch_of']);
            if ($previous === null || BattleRepository::openKey((int) $previous['challenger_id'], (int) $previous['opponent_id']) !== BattleRepository::openKey($from, $to)) {
                throw new InvalidArgumentException('Odveta patří k duelu stejné dvojice.');
            }
            $rematchOf = (int) $previous['id'];
        }

        return ['challenge' => $challenge, 'rematchOf' => $rematchOf];
    }

    /**
     * Založí duel (před vložením zprávy). Opakování se stejným client_id vrátí tentýž duel.
     *
     * @param array{challenge: string, rematchOf: ?int} $data
     */
    public function create(array $data, int $from, int $to, int $conversationId, string $clientId): int
    {
        $key = $from . ':' . $clientId;
        $existing = $this->repo->byClientKey($key);
        if ($existing !== null) {
            return (int) $existing['id'];
        }
        $this->settleOverdueFor($from, $to);
        $now = (int) ($this->clock)();
        try {
            return $this->repo->insert([
                'conversation_id' => $conversationId,
                'challenger_id' => $from,
                'opponent_id' => $to,
                'client_key' => $key,
                'challenge' => $data['challenge'],
                'seed' => random_int(1, 2_000_000_000),
                'status' => 'open',
                'open_key' => BattleRepository::openKey($from, $to),
                'expires_at' => gmdate('Y-m-d H:i:s', $now + self::TTL),
                'rematch_of' => $data['rematchOf'],
            ]);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            $again = $this->repo->byClientKey($key);
            if ($again !== null) {
                return (int) $again['id'];
            }
            throw new InvalidArgumentException('S tímto hráčem už máte rozehraný Daily Duel. Nejdřív ho dohrajte.');
        }
    }

    public function attach(int $duelId, int $messageId): void
    {
        $this->repo->update($duelId, ['message_id' => $messageId]);
    }

    public function discard(int $duelId): void
    {
        $duel = $this->repo->byId($duelId);
        if ($duel !== null && $duel['message_id'] === null) {
            $this->repo->delete($duelId);
        }
    }

    /**
     * Začne (nebo vrátí rozehraný) pokus hráče. Jeden pokus na hráče, po termínu ani po konci duelu nejde.
     *
     * @return array<string, mixed> duel
     */
    public function play(int $viewer, string $uuid): array
    {
        $duel = $this->settle($this->member($viewer, $uuid));
        $this->assertNotBlocked($duel);
        $attempt = $this->repo->attempt((int) $duel['id'], $viewer);
        if ($attempt !== null) {
            return $duel;
        }
        $this->assertPlayable($duel);
        $this->repo->startAttempt((int) $duel['id'], $viewer);
        $this->touchCard($duel);
        $other = $this->other($duel, $viewer);
        ($this->push)($viewer, $other, $this->conversationUuid($duel), 'právě hraje Daily Duel ' . DuelChallenges::info((string) $duel['challenge'])['title'] . '.');

        return $this->repo->byId((int) $duel['id']) ?? $duel;
    }

    /**
     * Přidá nához do pokusu. `index` je pořadí náhozu (0…); opakované odeslání stejného náhozu je bez účinku,
     * jiný nához na obsazené pozici je konflikt. Stav i konec spočítá server.
     *
     * @param mixed $visit nához [{s, m}, …]
     * @return array<string, mixed> duel
     */
    public function addVisit(int $viewer, string $uuid, int $index, mixed $visit): array
    {
        $duel = $this->settle($this->member($viewer, $uuid));
        $this->assertNotBlocked($duel);
        $darts = DuelChallenges::visit($visit);
        $finished = $this->repo->transaction(function () use ($duel, $viewer, $index, $darts): bool {
            $attempt = $this->repo->attempt((int) $duel['id'], $viewer, true) ?? throw new InvalidArgumentException('Nejdřív začni hrát.');
            $visits = json_decode((string) $attempt['visits'], true);
            $visits = is_array($visits) ? $visits : [];
            if ($index < count($visits)) {
                if ($visits[$index] === $darts) {
                    return false;
                }
                throw new InvalidArgumentException('Tenhle nához už je zapsaný jinak. Obnov výzvu.');
            }
            if ($index !== count($visits)) {
                throw new InvalidArgumentException('Chybí předchozí nához. Obnov výzvu.');
            }
            if ($attempt['status'] === 'finished') {
                throw new InvalidArgumentException('Výzvu už máš dohranou.');
            }
            $this->assertPlayable($duel);
            $now = ($this->clock)();
            $since = strtotime((string) ($attempt['last_visit_at'] ?? $attempt['started_at']) . ' UTC') + self::fraction((string) ($attempt['last_visit_at'] ?? $attempt['started_at']));
            if ($now - $since < count($darts) * self::SECONDS_PER_DART) {
                throw new InvalidArgumentException('Tak rychle se házet nedá. Zapiš nához, až dohodíš.');
            }
            $visits[] = $darts;
            $state = DuelChallenges::state((string) $duel['challenge'], (int) $duel['seed'], $visits);
            $stamp = gmdate('Y-m-d H:i:s', (int) $now) . sprintf('.%03d', (int) (($now - floor($now)) * 1000));
            $this->repo->updateAttempt((int) $attempt['id'], [
                'visits' => json_encode($visits, JSON_THROW_ON_ERROR),
                'state' => json_encode($state, JSON_THROW_ON_ERROR),
                'last_visit_at' => $stamp,
                'status' => $state['finished'] ? 'finished' : 'playing',
                'finished_at' => $state['finished'] ? $stamp : null,
            ]);

            return $state['finished'];
        });
        if ($finished) {
            $this->touchCard($duel);
            $attempts = $this->repo->attemptsFor([(int) $duel['id']])[(int) $duel['id']] ?? [];
            $other = $this->other($duel, $viewer);
            if (($attempts[$other]['status'] ?? null) === 'finished') {
                $this->complete($duel, false);
            } else {
                ($this->push)($viewer, $other, $this->conversationUuid($duel), 'dohrál Daily Duel ' . DuelChallenges::info((string) $duel['challenge'])['title'] . '. Teď ty!');
            }
        }

        return $this->repo->byId((int) $duel['id']) ?? $duel;
    }

    /** Vyzvaný duel odmítne, dokud ho nezačal hrát. @return array<string, mixed> */
    public function decline(int $viewer, string $uuid): array
    {
        $duel = $this->settle($this->member($viewer, $uuid));
        if ((int) $duel['opponent_id'] !== $viewer) {
            throw new InvalidArgumentException('Odmítnout může jen vyzvaný hráč.');
        }
        if ($this->repo->attempt((int) $duel['id'], $viewer) !== null) {
            throw new InvalidArgumentException('Rozehraný duel už odmítnout nejde.');
        }
        if (!$this->repo->transition((int) $duel['id'], ['open'], ['status' => 'declined', 'open_key' => null])) {
            throw new InvalidArgumentException('Duel už neběží.');
        }
        $this->touchCard($duel);
        ($this->push)($viewer, (int) $duel['challenger_id'], $this->conversationUuid($duel), 'odmítl Daily Duel.');

        return $this->repo->byId((int) $duel['id']) ?? $duel;
    }

    /** Vyzyvatel duel zruší, dokud ho soupeř nezačal hrát. @return array<string, mixed> */
    public function cancel(int $viewer, string $uuid): array
    {
        $duel = $this->settle($this->member($viewer, $uuid));
        if ((int) $duel['challenger_id'] !== $viewer) {
            throw new InvalidArgumentException('Zrušit může jen ten, kdo duel poslal.');
        }
        if ($this->repo->attempt((int) $duel['id'], (int) $duel['opponent_id']) !== null) {
            throw new InvalidArgumentException('Soupeř už hraje, duel zrušit nejde.');
        }
        if (!$this->repo->transition((int) $duel['id'], ['open'], ['status' => 'cancelled', 'open_key' => null])) {
            throw new InvalidArgumentException('Duel už neběží.');
        }
        $this->touchCard($duel);

        return $this->repo->byId((int) $duel['id']) ?? $duel;
    }

    /**
     * Duel po termínu uzavře: kdo dohrál, vyhrává (soupeř nestihl); nedohrál nikdo = propadl.
     *
     * @param array<string, mixed> $duel
     * @return array<string, mixed>
     */
    public function settle(array $duel): array
    {
        if ($duel['status'] !== 'open' || strtotime((string) $duel['expires_at'] . ' UTC') > (int) ($this->clock)()) {
            return $duel;
        }
        $attempts = $this->repo->attemptsFor([(int) $duel['id']])[(int) $duel['id']] ?? [];
        $done = array_filter($attempts, static fn (array $a): bool => $a['status'] === 'finished');
        if ($done === []) {
            if ($this->repo->transition((int) $duel['id'], ['open'], ['status' => 'expired', 'open_key' => null])) {
                $this->touchCard($duel);
            }
        } else {
            $this->complete($duel, true);
        }

        return $this->repo->byId((int) $duel['id']) ?? $duel;
    }

    /** Úklid (cron): duely po termínu. @return array{settled: int} */
    public function sweep(): array
    {
        $n = 0;
        foreach ($this->repo->overdue(gmdate('Y-m-d H:i:s', (int) ($this->clock)())) as $duel) {
            $this->settle($duel);
            $n++;
        }

        return ['settled' => $n];
    }

    /** Duel, kterého se hráč účastní. @return array<string, mixed> */
    public function member(int $viewer, string $uuid): array
    {
        $duel = $this->repo->byUuid(trim($uuid));
        if ($duel === null || ((int) $duel['challenger_id'] !== $viewer && (int) $duel['opponent_id'] !== $viewer)) {
            throw new SocialNotFound('Duel neexistuje.');
        }

        return $duel;
    }

    /** @param array<string, mixed> $duel */
    public function other(array $duel, int $viewer): int
    {
        return (int) $duel['challenger_id'] === $viewer ? (int) $duel['opponent_id'] : (int) $duel['challenger_id'];
    }

    /**
     * Výsledek z pokusů: vítěz, remíza, kontumace (soupeř nedohrál včas).
     *
     * @param array<string, mixed> $duel
     * @param array<int, array<string, mixed>> $attempts [user_id => pokus]
     * @return array<string, mixed>
     */
    public static function result(array $duel, array $attempts): array
    {
        $a = (int) $duel['challenger_id'];
        $b = (int) $duel['opponent_id'];
        $players = [];
        foreach ([$a, $b] as $id) {
            $attempt = $attempts[$id] ?? null;
            $state = $attempt !== null ? json_decode((string) ($attempt['state'] ?? 'null'), true) : null;
            $players[(string) $id] = is_array($state) && $attempt['status'] === 'finished' ? $state : null;
        }
        $sa = $players[(string) $a];
        $sb = $players[(string) $b];
        $winner = null;
        $draw = false;
        $walkover = false;
        if ($sa !== null && $sb !== null) {
            $cmp = DuelChallenges::compare($sa, $sb);
            $winner = $cmp > 0 ? $a : ($cmp < 0 ? $b : null);
            $draw = $cmp === 0;
        } elseif ($sa !== null || $sb !== null) {
            $winner = $sa !== null ? $a : $b;
            $walkover = true;
        }

        return ['winnerId' => $winner, 'draw' => $draw, 'walkover' => $walkover, 'players' => $players];
    }

    /**
     * Uzavře duel s výsledkem (jen jednou: podmíněný přechod), pošle výsledek do chatu a zapíše společnou aktivitu.
     *
     * @param array<string, mixed> $duel
     */
    private function complete(array $duel, bool $expired): void
    {
        $attempts = $this->repo->attemptsFor([(int) $duel['id']])[(int) $duel['id']] ?? [];
        $result = self::result($duel, $attempts);
        $winner = $result['winnerId'];
        if (!$this->repo->transition((int) $duel['id'], ['open'], [
            'status' => 'completed',
            'open_key' => null,
            'winner_id' => $winner,
            'result' => json_encode($result + ['expired' => $expired], JSON_THROW_ON_ERROR),
        ])) {
            return;
        }
        $this->touchCard($duel);
        $text = $this->resultText($duel, $result);
        if ($this->postSystem !== null) {
            $messageId = ($this->postSystem)((int) $duel['conversation_id'], 'duel-result:' . $duel['uuid'], 'duel_result', ['duel' => (int) $duel['id'], 'text' => $text]);
            $this->repo->update((int) $duel['id'], ['result_message_id' => $messageId]);
        }
        $uuid = $this->conversationUuid($duel);
        $a = (int) $duel['challenger_id'];
        $b = (int) $duel['opponent_id'];
        if ($result['draw']) {
            ($this->push)($a, $b, $uuid, 'Daily Duel skončil remízou. Odveta?');
            ($this->push)($b, $a, $uuid, 'Daily Duel skončil remízou. Odveta?');
        } elseif ($winner !== null) {
            $loser = $winner === $a ? $b : $a;
            ($this->push)($loser, $winner, $uuid, 'Vyhrál jsi Daily Duel! ' . $text);
            ($this->push)($winner, $loser, $uuid, 'Daily Duel prohrán. ' . $text . ' Dáš odvetu?');
        }
        // Do série se počítá jen duel, který dohráli oba.
        if (!$result['walkover']) {
            $this->streaks->record((int) $duel['conversation_id'], 'duel', (string) $duel['uuid'], (int) ($this->clock)());
        }
    }

    /** @param array<string, mixed> $duel @param array<string, mixed> $result */
    private function resultText(array $duel, array $result): string
    {
        $info = DuelChallenges::info((string) $duel['challenge']);
        $users = $this->people->users([(int) $duel['challenger_id'], (int) $duel['opponent_id']]);
        $line = [];
        foreach ([(int) $duel['challenger_id'], (int) $duel['opponent_id']] as $id) {
            $name = trim((string) ($users[$id]['first'] ?? '')) ?: (string) ($users[$id]['username'] ?? 'Hráč');
            $state = $result['players'][(string) $id] ?? null;
            $line[] = $name . ' ' . ($state === null ? 'nedohrál' : $state['display']);
        }

        return $info['title'] . ': ' . implode(' – ', $line);
    }

    /** @param array<string, mixed> $duel */
    private function assertPlayable(array $duel): void
    {
        if ($duel['status'] !== 'open') {
            throw new InvalidArgumentException('Duel už neběží.');
        }
        if (strtotime((string) $duel['expires_at'] . ' UTC') <= (int) ($this->clock)()) {
            throw new InvalidArgumentException('Čas na duel vypršel.');
        }
    }

    /** @param array<string, mixed> $duel */
    private function assertNotBlocked(array $duel): void
    {
        if ($this->people->blockedEitherWay((int) $duel['challenger_id'], (int) $duel['opponent_id'])) {
            throw new InvalidArgumentException('S tímto hráčem teď hrát nejde.');
        }
    }

    /** @param array<string, mixed> $duel */
    private function touchCard(array $duel): void
    {
        $fresh = $this->repo->byId((int) $duel['id']) ?? $duel;
        foreach (['message_id', 'result_message_id'] as $column) {
            if (($fresh[$column] ?? null) !== null) {
                $this->messages->touchMessage((int) $fresh[$column]);
            }
        }
    }

    /** @param array<string, mixed> $duel */
    private function conversationUuid(array $duel): string
    {
        return (string) ($this->messages->conversationById((int) $duel['conversation_id'])['uuid'] ?? '');
    }

    private function settleOverdueFor(int $a, int $b): void
    {
        $open = $this->repo->openFor($a, $b);
        if ($open !== null) {
            $this->settle($open);
        }
    }

    private function friends(int $a, int $b): bool
    {
        return $this->main->fetch(
            "SELECT 1 AS x FROM friendships WHERE user_low = ? AND user_high = ? AND status = 'accepted' LIMIT 1",
            [min($a, $b), max($a, $b)]
        ) !== null;
    }

    private static function fraction(string $datetime): float
    {
        return preg_match('/\.(\d{1,6})$/', $datetime, $m) === 1 ? (float) ('0.' . $m[1]) : 0.0;
    }
}
