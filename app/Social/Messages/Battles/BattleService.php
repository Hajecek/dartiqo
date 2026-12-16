<?php

declare(strict_types=1);

namespace App\Social\Messages\Battles;

use App\Core\Database;
use App\Repositories\OnlineMatchRepository;
use App\Services\OnlineMatchException;
use App\Services\OnlineX01;
use App\Social\Messages\MessageRepository;
use App\Social\SocialNotFound;
use App\Social\SocialPeople;
use Closure;
use InvalidArgumentException;

/**
 * Dart Battle: výzva k online X01 zápasu poslaná zprávou.
 *
 * pending → accepted / scheduled → in_progress → completed, odbočky declined, cancelled, expired.
 * Zápas hraje server (OnlineMatchRepository), výsledek se čte z jeho logu – klient výsledek neposílá.
 * Změna stavu „ťukne“ do zprávy s kartou (updated_at), takže ji oba klienti dostanou přes `changed_since`.
 */
final class BattleService
{
    /** Nepřijatá výzva platí den. */
    public const PENDING_TTL = 86400;
    /** Přijatou výzvu je třeba odehrát do dne. */
    public const ACCEPTED_TTL = 86400;
    /** Naplánovaný zápas jde spustit nejpozději 2 h po začátku. */
    public const SCHEDULE_GRACE = 7200;
    /** Plánovat jde 5 min až 14 dní dopředu. */
    public const SCHEDULE_MIN = 300;
    public const SCHEDULE_MAX = 14 * 86400;
    /** Připomínka naplánovaného zápasu (s před začátkem). */
    public const REMIND_BEFORE = 900;

    /** @var Closure(int, int, string, string): void push: od, komu, uuid konverzace, text */
    private Closure $push;
    /** @var Closure(int, string, string, array<string, mixed>): int systémová zpráva: konverzace, client_id, kind, příloha → id */
    private ?Closure $postSystem;
    /** @var Closure(): OnlineMatchRepository */
    private Closure $online;

    public function __construct(
        private readonly BattleRepository $repo,
        private readonly MessageRepository $messages,
        private readonly SocialPeople $people,
        private readonly Database $main,
        ?Closure $push = null,
        ?Closure $postSystem = null,
        ?Closure $online = null,
    ) {
        $this->push = $push ?? static function (int $from, int $to, string $conversation, string $text): void {
            \App\Social\SocialPush::make()->battle($from, $to, $conversation, $text);
        };
        $this->postSystem = $postSystem;
        $this->online = $online ?? fn (): OnlineMatchRepository => new OnlineMatchRepository($this->main);
    }

    public function setPostSystem(Closure $postSystem): void
    {
        $this->postSystem = $postSystem;
    }

    /**
     * Ověří výzvu od klienta (bez zápisu).
     *
     * @param array<string, mixed> $input rules (objekt nebo JSON), scheduled_at (ISO 8601, volitelné), rematch_of (uuid)
     * @return array{rules: array<string, mixed>, scheduledAt: ?int, rematchOf: ?int}
     */
    public function prepare(int $from, int $to, array $input): array
    {
        if ($from === $to) {
            throw new InvalidArgumentException('Sám sebe vyzvat nejde.');
        }
        if (!$this->friends($from, $to)) {
            throw new InvalidArgumentException('Vyzvat na zápas jde jen kamaráda.');
        }
        $rules = self::rules($input['rules'] ?? $input);
        $scheduledAt = null;
        $raw = $input['scheduled_at'] ?? null;
        if (is_string($raw) && trim($raw) !== '') {
            $at = strtotime(trim($raw));
            if ($at === false) {
                throw new InvalidArgumentException('Neplatný termín zápasu.');
            }
            if ($at < time() + self::SCHEDULE_MIN || $at > time() + self::SCHEDULE_MAX) {
                throw new InvalidArgumentException('Termín zápasu musí být od 5 minut do 14 dní dopředu.');
            }
            $scheduledAt = $at;
        }
        $rematchOf = null;
        if (is_string($input['rematch_of'] ?? null) && $input['rematch_of'] !== '') {
            $previous = $this->repo->byUuid((string) $input['rematch_of']);
            if ($previous === null || BattleRepository::openKey((int) $previous['challenger_id'], (int) $previous['opponent_id']) !== BattleRepository::openKey($from, $to)) {
                throw new InvalidArgumentException('Odveta patří ke zápasu stejné dvojice.');
            }
            $rematchOf = (int) $previous['id'];
        }

        return ['rules' => $rules, 'scheduledAt' => $scheduledAt, 'rematchOf' => $rematchOf];
    }

    /**
     * Založí výzvu (před vložením zprávy). Opakování se stejným client_id vrátí tutéž výzvu.
     *
     * @param array{rules: array<string, mixed>, scheduledAt: ?int, rematchOf: ?int} $data
     */
    public function create(array $data, int $from, int $to, int $conversationId, string $clientId): int
    {
        $key = $from . ':' . $clientId;
        $existing = $this->repo->byClientKey($key);
        if ($existing !== null) {
            return (int) $existing['id'];
        }
        $this->expireOverdueFor($from, $to);
        $now = time();
        $expires = $data['scheduledAt'] === null ? $now + self::PENDING_TTL : min($data['scheduledAt'], $now + self::PENDING_TTL);
        try {
            return $this->repo->insert([
                'conversation_id' => $conversationId,
                'challenger_id' => $from,
                'opponent_id' => $to,
                'client_key' => $key,
                'rules' => json_encode($data['rules'], JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'open_key' => BattleRepository::openKey($from, $to),
                'scheduled_at' => $data['scheduledAt'] === null ? null : gmdate('Y-m-d H:i:s', $data['scheduledAt']),
                'expires_at' => gmdate('Y-m-d H:i:s', $expires),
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
            throw new InvalidArgumentException('S tímto hráčem už máš otevřenou výzvu. Nejdřív ji dohrajte nebo zrušte.');
        }
    }

    public function attach(int $battleId, int $messageId): void
    {
        $this->repo->update($battleId, ['message_id' => $messageId]);
    }

    /** Zpráva se neuložila: výzvu bez karty smazat (jen tu ještě nepřipojenou). */
    public function discard(int $battleId): void
    {
        $battle = $this->repo->byId($battleId);
        if ($battle !== null && $battle['message_id'] === null) {
            $this->repo->delete($battleId);
        }
    }

    /** @return array<string, mixed> */
    public function accept(int $viewer, string $uuid): array
    {
        $battle = $this->member($viewer, $uuid);
        if ((int) $battle['opponent_id'] !== $viewer) {
            throw new InvalidArgumentException('Výzvu přijímá vyzvaný hráč.');
        }
        $this->assertNotBlocked($battle);
        $this->assertOpen($battle, ['pending'], 'Výzva už nečeká na přijetí.');
        $now = time();
        $scheduled = $battle['scheduled_at'] !== null && strtotime((string) $battle['scheduled_at'] . ' UTC') > $now;
        $expires = $scheduled ? strtotime((string) $battle['scheduled_at'] . ' UTC') + self::SCHEDULE_GRACE : $now + self::ACCEPTED_TTL;
        if (!$this->repo->transition((int) $battle['id'], ['pending'], ['status' => $scheduled ? 'scheduled' : 'accepted', 'expires_at' => gmdate('Y-m-d H:i:s', $expires)])) {
            throw new InvalidArgumentException('Výzva už nečeká na přijetí.');
        }

        return $this->changed($battle, $viewer, (int) $battle['challenger_id'], $scheduled ? 'přijal výzvu na naplánovaný zápas.' : 'přijal výzvu. Můžete hrát!');
    }

    /** @return array<string, mixed> */
    public function decline(int $viewer, string $uuid): array
    {
        $battle = $this->member($viewer, $uuid);
        if ((int) $battle['opponent_id'] !== $viewer) {
            throw new InvalidArgumentException('Odmítnout může jen vyzvaný hráč.');
        }
        $this->assertOpen($battle, ['pending'], 'Výzva už nečeká na přijetí.');
        if (!$this->repo->transition((int) $battle['id'], ['pending'], ['status' => 'declined', 'open_key' => null])) {
            throw new InvalidArgumentException('Výzva už nečeká na přijetí.');
        }

        return $this->changed($battle, $viewer, (int) $battle['challenger_id'], 'odmítl výzvu.');
    }

    /** Vyzyvatel zruší čekající výzvu; přijatou nebo naplánovanou může zrušit kdokoli z dvojice. @return array<string, mixed> */
    public function cancel(int $viewer, string $uuid): array
    {
        $battle = $this->member($viewer, $uuid);
        $from = (int) $battle['challenger_id'] === $viewer ? ['pending', 'accepted', 'scheduled'] : ['accepted', 'scheduled'];
        $this->assertOpen($battle, $from, 'Výzvu už zrušit nejde.');
        if (!$this->repo->transition((int) $battle['id'], $from, ['status' => 'cancelled', 'open_key' => null])) {
            throw new InvalidArgumentException('Výzvu už zrušit nejde.');
        }
        $other = (int) $battle['challenger_id'] === $viewer ? (int) $battle['opponent_id'] : (int) $battle['challenger_id'];

        return $this->changed($battle, $viewer, $other, 'zrušil výzvu.');
    }

    /**
     * Spustí zápas: hráč založí soukromou online lobby s pravidly výzvy a pozve soupeře.
     * Souběh obou hráčů vyhraje jeden (podmíněný přechod), druhý pak vstoupí přes join().
     *
     * @return array{battle: array<string, mixed>, match: array<string, mixed>}
     */
    public function start(int $viewer, string $uuid): array
    {
        $battle = $this->refresh($this->member($viewer, $uuid));
        $this->assertNotBlocked($battle);
        if ($battle['status'] === 'in_progress' && $battle['match_public_id'] !== null) {
            return ['battle' => $battle, 'match' => (int) $battle['host_id'] === $viewer ? $this->showMatch($viewer, $battle) : $this->joinMatch($viewer, $battle)];
        }
        $this->assertOpen($battle, ['accepted', 'scheduled'], 'Zápas teď spustit nejde.');
        if (!BattleView::startable($battle, time())) {
            throw new InvalidArgumentException('Naplánovaný zápas jde spustit nejdřív 15 minut před začátkem.');
        }
        $previous = (string) $battle['status'];
        // Nárok na start: jen jeden požadavek přepne stav. Lobby se zakládá v hlavní DB mimo transakci Social.
        if (!$this->repo->transition((int) $battle['id'], [$previous], ['status' => 'in_progress', 'host_id' => $viewer, 'match_public_id' => null, 'invite_id' => null])) {
            throw new InvalidArgumentException('Zápas už spouští soupeř. Za chvíli se připoj.');
        }
        $other = (int) $battle['challenger_id'] === $viewer ? (int) $battle['opponent_id'] : (int) $battle['challenger_id'];
        try {
            $user = $this->main->fetch('SELECT * FROM users WHERE id = ?', [$viewer]) ?? throw new SocialNotFound('Hráč neexistuje.');
            $online = ($this->online)();
            $lobby = OnlineX01::lobby(BattleView::rules($battle) + ['kind' => 'classic', 'visibility' => 'private']);
            $match = $online->create($user, $lobby);
            $publicId = (string) $match['id'];
            // Push o pozvánce pošle online část („tě zve do online lobby“), karta v chatu se změní sama.
            $online->invite($user, $publicId, $other, true);
            $invite = $this->main->fetch(
                'SELECT i.id FROM online_invites i JOIN matches m ON m.id = i.match_id WHERE m.public_id = ? AND i.invitee_id = ?',
                [$publicId, $other]
            );
            $this->repo->update((int) $battle['id'], [
                'match_public_id' => $publicId,
                'invite_id' => $invite === null ? null : (int) $invite['id'],
                // Lobby čeká 15 min; pak refresh() vrátí výzvu do „přijato“.
                'expires_at' => gmdate('Y-m-d H:i:s', max(time() + 900, strtotime((string) $battle['expires_at'] . ' UTC'))),
            ]);
        } catch (\Throwable $e) {
            $this->repo->update((int) $battle['id'], ['status' => $previous, 'host_id' => null, 'match_public_id' => null, 'invite_id' => null]);
            if ($e instanceof OnlineMatchException) {
                throw new InvalidArgumentException($e->getMessage());
            }
            throw $e;
        }
        $this->touchCard($battle);

        return ['battle' => $this->repo->byId((int) $battle['id']) ?? $battle, 'match' => $match];
    }

    /** Druhý hráč vstoupí do lobby výzvy. @return array{battle: array<string, mixed>, match: array<string, mixed>} */
    public function join(int $viewer, string $uuid): array
    {
        $battle = $this->refresh($this->member($viewer, $uuid));
        if ($battle['status'] !== 'in_progress' || $battle['match_public_id'] === null) {
            throw new InvalidArgumentException('Zápas ještě nikdo nespustil.');
        }

        return ['battle' => $battle, 'match' => (int) $battle['host_id'] === $viewer ? $this->showMatch($viewer, $battle) : $this->joinMatch($viewer, $battle)];
    }

    /**
     * Dohraný online zápas (volá se po commitu pro každého hráče). Výsledek spočítá z logů serveru,
     * výzvu dokončí jen jednou (podmíněný přechod) a pošle systémovou zprávu s výsledkem.
     */
    public function recordMatch(string $matchPublicId): void
    {
        $battle = $this->repo->byMatch($matchPublicId);
        if ($battle === null || $battle['status'] !== 'in_progress') {
            return;
        }
        $result = $this->readResult($battle);
        if ($result === null) {
            return;
        }
        $winnerId = (int) $result['winnerId'];
        if (!$this->repo->transition((int) $battle['id'], ['in_progress'], [
            'status' => 'completed',
            'open_key' => null,
            'winner_id' => $winnerId,
            'result' => json_encode($result, JSON_THROW_ON_ERROR),
        ])) {
            return;
        }
        $this->touchCard($battle);
        if ($this->postSystem !== null) {
            $messageId = ($this->postSystem)((int) $battle['conversation_id'], 'battle-result:' . $battle['uuid'], 'match_result', ['battle' => (int) $battle['id']]);
            $this->repo->update((int) $battle['id'], ['result_message_id' => $messageId]);
        }
        $conversation = $this->messages->conversationById((int) $battle['conversation_id']);
        $uuid = (string) ($conversation['uuid'] ?? '');
        $loserId = $winnerId === (int) $battle['challenger_id'] ? (int) $battle['opponent_id'] : (int) $battle['challenger_id'];
        $score = $this->scoreLine($result, $winnerId, $loserId);
        ($this->push)($loserId, $winnerId, $uuid, 'Vyhrál jsi Dart Battle ' . $score . '. Odveta?');
        ($this->push)($winnerId, $loserId, $uuid, 'Dart Battle skončila ' . $score . '. Dáš odvetu?');
    }

    /**
     * Úklid (cron): otevřené výzvy po termínu → expired, připomínky naplánovaných zápasů.
     *
     * @return array{expired: int, reminded: int}
     */
    public function sweep(?int $now = null): array
    {
        $now ??= time();
        $expired = 0;
        foreach ($this->repo->overdue(gmdate('Y-m-d H:i:s', $now)) as $battle) {
            if ($this->repo->transition((int) $battle['id'], ['pending', 'accepted', 'scheduled'], ['status' => 'expired', 'open_key' => null])) {
                $this->touchCard($battle);
                $expired++;
            }
        }
        $reminded = 0;
        foreach ($this->repo->dueReminders(gmdate('Y-m-d H:i:s', $now + self::REMIND_BEFORE)) as $battle) {
            if (!$this->repo->transition((int) $battle['id'], ['scheduled'], ['reminded_at' => gmdate('Y-m-d H:i:s', $now)])) {
                continue;
            }
            $conversation = $this->messages->conversationById((int) $battle['conversation_id']);
            $text = 'Naplánovaná Dart Battle začíná v ' . gmdate('H:i', strtotime((string) $battle['scheduled_at'] . ' UTC')) . ' UTC.';
            ($this->push)((int) $battle['challenger_id'], (int) $battle['opponent_id'], (string) ($conversation['uuid'] ?? ''), $text);
            ($this->push)((int) $battle['opponent_id'], (int) $battle['challenger_id'], (string) ($conversation['uuid'] ?? ''), $text);
            $reminded++;
        }
        foreach ($this->repo->inProgress() as $battle) {
            $this->refresh($battle);
        }

        return ['expired' => $expired, 'reminded' => $reminded];
    }

    /**
     * Běžící výzva, jejíž lobby zaniklo bez zápasu, se vrátí do „přijato“ (jde spustit znovu).
     * Dohraný zápas, který z nějakého důvodu nezapsal výsledek, se dopíše.
     *
     * @param array<string, mixed> $battle
     * @return array<string, mixed>
     */
    public function refresh(array $battle): array
    {
        if ($battle['status'] !== 'in_progress' || $battle['match_public_id'] === null) {
            return $battle;
        }
        $match = $this->main->fetch(
            "SELECT status, expires_at FROM matches WHERE public_id = ? AND kind = 'online'",
            [(string) $battle['match_public_id']]
        );
        $dead = $match === null || $match['status'] === 'abandoned' || $match['status'] === 'deleted'
            || ($match['status'] === 'lobby' && $match['expires_at'] !== null && strtotime((string) $match['expires_at'] . ' UTC') <= time());
        if ($match !== null && $match['status'] === 'finished') {
            $this->recordMatch((string) $battle['match_public_id']);

            return $this->repo->byId((int) $battle['id']) ?? $battle;
        }
        if ($dead && $this->readResult($battle) === null) {
            if ($this->repo->transition((int) $battle['id'], ['in_progress'], [
                'status' => 'accepted', 'host_id' => null, 'match_public_id' => null, 'invite_id' => null,
                'expires_at' => gmdate('Y-m-d H:i:s', max(time() + 3600, strtotime((string) $battle['expires_at'] . ' UTC'))),
            ])) {
                $this->touchCard($battle);
            }

            return $this->repo->byId((int) $battle['id']) ?? $battle;
        }
        if ($dead) {
            $this->recordMatch((string) $battle['match_public_id']);

            return $this->repo->byId((int) $battle['id']) ?? $battle;
        }

        return $battle;
    }

    /** Výzva, které se hráč účastní (jinak „nenalezeno“). @return array<string, mixed> */
    public function member(int $viewer, string $uuid): array
    {
        $battle = $this->repo->byUuid(trim($uuid));
        if ($battle === null || ((int) $battle['challenger_id'] !== $viewer && (int) $battle['opponent_id'] !== $viewer)) {
            throw new SocialNotFound('Výzva neexistuje.');
        }

        return $battle;
    }

    /**
     * Pravidla výzvy přes stejnou validaci jako online lobby (klasický zápas, bez double in).
     *
     * @return array{startingScore:int,outRule:string,legsToWin:int,setsToWin:int,format:string}
     */
    public static function rules(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            throw new InvalidArgumentException('Chybí pravidla zápasu.');
        }
        $input = [];
        foreach (['startingScore', 'legsToWin', 'setsToWin'] as $key) {
            if (isset($raw[$key])) {
                $value = $raw[$key];
                $input[$key] = is_string($value) && ctype_digit($value) ? (int) $value : $value;
            }
        }
        foreach (['outRule', 'format'] as $key) {
            if (isset($raw[$key])) {
                $input[$key] = $raw[$key];
            }
        }
        $rules = OnlineX01::lobby($input + ['kind' => 'classic', 'visibility' => 'private'])['rules'];
        unset($rules['doubleIn']);

        return $rules;
    }

    /** @param array<string, mixed> $battle @return array<string, mixed>|null */
    private function readResult(array $battle): ?array
    {
        $a = (int) $battle['challenger_id'];
        $b = (int) $battle['opponent_id'];
        $rows = $this->main->fetchAll(
            "SELECT user_id, status, result, finished_at, log FROM matches
             WHERE client_id = ? AND kind = 'online' AND user_id IN (?, ?) AND status IN ('finished', 'abandoned')",
            [(string) $battle['match_public_id'], $a, $b]
        );
        $winnerId = 0;
        $players = [];
        $forfeit = false;
        $finishedAt = null;
        foreach ($rows as $row) {
            $userId = (int) $row['user_id'];
            if ($row['result'] === 'won') {
                $winnerId = $userId;
            }
            $log = json_decode((string) $row['log'], true);
            $log = is_array($log) ? $log : [];
            $forfeit = $forfeit || ($log['forfeit'] ?? false) === true;
            $finishedAt ??= $row['finished_at'] === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) strtotime((string) $row['finished_at'] . ' UTC'));
            foreach (is_array($log['players'] ?? null) ? $log['players'] : [] as $player) {
                if (is_array($player) && ($player['kind'] ?? '') === 'owner') {
                    $players[(string) $userId] = self::playerLine($player);
                }
            }
        }
        if ($winnerId === 0) {
            return null;
        }

        return ['winnerId' => $winnerId, 'forfeit' => $forfeit, 'finishedAt' => $finishedAt, 'players' => $players];
    }

    /** @param array<string, mixed> $player hráč z logu zápasu @return array<string, mixed> */
    public static function playerLine(array $player): array
    {
        $stats = is_array($player['stats'] ?? null) ? $player['stats'] : [];

        return [
            'legs' => (int) ($player['legsWon'] ?? 0),
            'sets' => isset($player['setsWon']) ? (int) $player['setsWon'] : null,
            'average' => isset($stats['average']) ? (float) $stats['average'] : null,
            'first9Average' => isset($stats['first9Average']) ? (float) $stats['first9Average'] : null,
            'scores180' => (int) ($stats['scores180'] ?? 0),
            'bestCheckout' => isset($stats['bestCheckout']) ? (int) $stats['bestCheckout'] : null,
            'checkoutPercent' => isset($stats['checkoutPercent']) ? (float) $stats['checkoutPercent'] : null,
            'bestLegDarts' => isset($stats['bestLegDarts']) ? (int) $stats['bestLegDarts'] : null,
            'darts' => (int) ($stats['darts'] ?? 0),
        ];
    }

    /** @param array<string, mixed> $result */
    private function scoreLine(array $result, int $winnerId, int $loserId): string
    {
        $w = $result['players'][(string) $winnerId] ?? [];
        $l = $result['players'][(string) $loserId] ?? [];
        $useSets = ($w['sets'] ?? null) !== null;

        return $useSets ? (int) $w['sets'] . ':' . (int) ($l['sets'] ?? 0) : (int) ($w['legs'] ?? 0) . ':' . (int) ($l['legs'] ?? 0);
    }

    /** @param array<string, mixed> $battle @return array<string, mixed> */
    private function changed(array $battle, int $actor, int $to, string $text): array
    {
        $this->touchCard($battle);
        $conversation = $this->messages->conversationById((int) $battle['conversation_id']);
        ($this->push)($actor, $to, (string) ($conversation['uuid'] ?? ''), $text);

        return $this->repo->byId((int) $battle['id']) ?? $battle;
    }

    /** @param array<string, mixed> $battle */
    private function touchCard(array $battle): void
    {
        if ($battle['message_id'] !== null) {
            $this->messages->touchMessage((int) $battle['message_id']);
        }
        if (($battle['result_message_id'] ?? null) !== null) {
            $this->messages->touchMessage((int) $battle['result_message_id']);
        }
    }

    /** @param array<string, mixed> $battle @param list<string> $allowed */
    private function assertOpen(array $battle, array $allowed, string $message): void
    {
        if (!in_array(BattleView::status($battle), $allowed, true)) {
            throw new InvalidArgumentException($message);
        }
    }

    /** @param array<string, mixed> $battle */
    private function assertNotBlocked(array $battle): void
    {
        if ($this->people->blockedEitherWay((int) $battle['challenger_id'], (int) $battle['opponent_id'])) {
            throw new InvalidArgumentException('S tímto hráčem teď hrát nejde.');
        }
    }

    private function friends(int $a, int $b): bool
    {
        return $this->main->fetch(
            "SELECT 1 AS x FROM friendships WHERE user_low = ? AND user_high = ? AND status = 'accepted' LIMIT 1",
            [min($a, $b), max($a, $b)]
        ) !== null;
    }

    /** Výzva po termínu nesmí blokovat novou (open_key). */
    private function expireOverdueFor(int $a, int $b): void
    {
        $open = $this->repo->openFor($a, $b);
        if ($open === null) {
            return;
        }
        $open = $this->refresh($open);
        if (BattleView::status($open) === 'expired'
            && $this->repo->transition((int) $open['id'], ['pending', 'accepted', 'scheduled'], ['status' => 'expired', 'open_key' => null])) {
            $this->touchCard($open);
        }
    }

    /** @param array<string, mixed> $battle @return array<string, mixed> */
    private function showMatch(int $viewer, array $battle): array
    {
        try {
            return ($this->online)()->show($viewer, (string) $battle['match_public_id']);
        } catch (OnlineMatchException $e) {
            throw new InvalidArgumentException($e->getMessage());
        }
    }

    /** @param array<string, mixed> $battle @return array<string, mixed> */
    private function joinMatch(int $viewer, array $battle): array
    {
        $member = $this->main->fetch(
            "SELECT 1 AS x FROM matches WHERE client_id = ? AND user_id = ? AND kind = 'online'",
            [(string) $battle['match_public_id'], $viewer]
        );
        $invite = (int) ($battle['invite_id'] ?? 0);
        $pending = $invite > 0 && $this->main->fetch("SELECT 1 AS x FROM online_invites WHERE id = ? AND status = 'pending'", [$invite]) !== null;
        if ($member !== null || !$pending) {
            // Už v lobby (nebo zápas běží): stačí ho ukázat.
            return $this->showMatch($viewer, $battle);
        }
        $user = $this->main->fetch('SELECT * FROM users WHERE id = ?', [$viewer]) ?? throw new SocialNotFound('Hráč neexistuje.');
        try {
            return ($this->online)()->acceptInvite($user, $invite);
        } catch (OnlineMatchException $e) {
            throw new InvalidArgumentException($e->getMessage());
        }
    }
}
