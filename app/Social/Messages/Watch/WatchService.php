<?php

declare(strict_types=1);

namespace App\Social\Messages\Watch;

use App\Core\Database;
use App\Social\Messages\MessageRepository;
use App\Social\SocialNotFound;
use App\Social\SocialPeople;
use InvalidArgumentException;

/**
 * Watch Together: zápas sdílený do konverzace jako karta `watch_match` a tip na vítěze.
 *
 * Stav zápasu čte server od poskytovatele (nikdy od klienta); tipy počítá server, jeden tip na člena,
 * měnit ho jde do konce zápasu. Po dohrání se tipy uzavřou a ukáže se, kdo trefil vítěze.
 */
final class WatchService
{
    /** Jak často má klient obnovovat živý zápas (s). */
    public const REFRESH_SECONDS = 5;

    public function __construct(
        private readonly Database $social,
        private readonly MessageRepository $messages,
        private readonly WatchProviders $providers,
        private readonly SocialPeople $people,
    ) {
    }

    /**
     * Zdroje a zápasy, které teď můžu sdílet.
     *
     * @return list<array<string, mixed>>
     */
    public function sources(int $viewer): array
    {
        return array_map(static fn (WatchProvider $p): array => [
            'source' => $p->source(),
            'label' => $p->label(),
            'available' => $p->available(),
            'matches' => $p->available() ? $p->shareable($viewer) : [],
            'message' => $p->available() ? null : 'Živá data profesionálních zápasů zatím nejsou napojená.',
        ], $this->providers->all());
    }

    /**
     * Ověří sdílení (karta validate): zdroj napojený, zápas existuje, sdílející v něm smí být, ještě neskončil.
     *
     * @param array<string, mixed> $input source, ref
     * @return array{source: string, ref: string, match: array<string, mixed>}
     */
    public function prepare(int $from, array $input): array
    {
        $source = is_string($input['source'] ?? null) ? trim($input['source']) : 'dartiqo';
        $ref = is_string($input['ref'] ?? null) ? trim($input['ref']) : '';
        $provider = $this->providers->get($source);
        if ($provider === null) {
            throw new InvalidArgumentException('Neznámý zdroj zápasu.');
        }
        if (!$provider->available()) {
            throw new InvalidArgumentException('Živá data profesionálních zápasů zatím nejsou napojená.');
        }
        $match = $ref === '' ? null : $provider->match($ref, $from);
        if ($match === null) {
            throw new InvalidArgumentException('Zápas nejde sdílet (neexistuje, nebo v něm nehraješ).');
        }
        if (!in_array($match['status'], ['scheduled', 'live'], true)) {
            throw new InvalidArgumentException('Sdílet jde jen zápas, který ještě neskončil.');
        }

        return ['source' => $source, 'ref' => $ref, 'match' => $match];
    }

    /** @param array{source: string, ref: string, match: array<string, mixed>} $data @return array<string, mixed> příloha zprávy */
    public function create(array $data, int $from, int $conversationId): array
    {
        $match = $data['match'];
        $id = $this->social->insert('social_watch_shares', [
            'uuid' => self::uuid(),
            'conversation_id' => $conversationId,
            'shared_by' => $from,
            'source' => $data['source'],
            'ref' => $data['ref'],
            'title' => mb_substr((string) $match['title'], 0, 160),
            'home_name' => mb_substr((string) ($match['home']['name'] ?? ''), 0, 80),
            'away_name' => mb_substr((string) ($match['away']['name'] ?? ''), 0, 80),
            'status' => (string) $match['status'],
            'starts_at' => $match['startsAt'] === null ? null : gmdate('Y-m-d H:i:s', (int) strtotime((string) $match['startsAt'])),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);

        return ['watch' => $id, 'home' => (string) ($match['home']['name'] ?? ''), 'away' => (string) ($match['away']['name'] ?? ''), 'title' => (string) $match['title']];
    }

    public function discard(int $id): void
    {
        $this->social->query('DELETE FROM social_watch_shares WHERE id = ? AND message_id IS NULL', [$id]);
    }

    public function attach(int $id, int $messageId): void
    {
        $this->social->query('UPDATE social_watch_shares SET message_id = ? WHERE id = ?', [$messageId, $id]);
    }

    /** @return array<string, mixed>|null */
    public function byId(int $id): ?array
    {
        return $this->social->fetch('SELECT * FROM social_watch_shares WHERE id = ?', [$id]);
    }

    /** Živý stav sdíleného zápasu pro člena konverzace (obnova karty). @return array<string, mixed> */
    public function show(int $viewer, string $uuid): array
    {
        return $this->view($viewer, $this->visible($viewer, $uuid));
    }

    /** Tip na vítěze (`home` / `away`); změnit ho jde do konce zápasu. @return array<string, mixed> */
    public function vote(int $viewer, string $uuid, string $pick): array
    {
        if (!in_array($pick, ['home', 'away'], true)) {
            throw new InvalidArgumentException('Tipni domácího nebo hosta.');
        }
        $share = $this->refresh($this->visible($viewer, $uuid));
        if (!in_array($share['status'], ['scheduled', 'live'], true)) {
            throw new InvalidArgumentException('Tipovat jde jen do konce zápasu.');
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->social->query(
            'INSERT INTO social_watch_votes (share_id, user_id, pick, created_at, updated_at) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE pick = VALUES(pick), updated_at = VALUES(updated_at)',
            [(int) $share['id'], $viewer, $pick, $now, $now]
        );
        $this->touch($share);

        return $this->view($viewer, $share);
    }

    /** Dohraný zápas Dartiqo: sdílené karty se uzavřou (volá se po commitu výsledku). */
    public function recordMatch(string $publicId): void
    {
        foreach ($this->social->fetchAll("SELECT * FROM social_watch_shares WHERE source = 'dartiqo' AND ref = ? AND status IN ('scheduled', 'live')", [$publicId]) as $share) {
            $this->refresh($share);
        }
    }

    /**
     * Karta z pohledu člena: zápas od poskytovatele, tipy, můj tip, kdo trefil.
     *
     * @param array<string, mixed> $share
     * @return array<string, mixed>
     */
    public function view(int $viewer, array $share, ?array $match = null): array
    {
        $match ??= $this->providerMatch($share);
        $share = $this->refresh($share, $match);
        $votes = $this->social->fetchAll('SELECT user_id, pick FROM social_watch_votes WHERE share_id = ? ORDER BY updated_at', [(int) $share['id']]);
        $users = $this->people->users(array_values(array_unique([(int) $share['shared_by'], ...array_map(static fn (array $v): int => (int) $v['user_id'], $votes)])));
        $tally = ['home' => 0, 'away' => 0];
        $mine = null;
        $voters = [];
        foreach ($votes as $vote) {
            $tally[$vote['pick']]++;
            if ((int) $vote['user_id'] === $viewer) {
                $mine = (string) $vote['pick'];
            }
            if (isset($users[(int) $vote['user_id']]) && count($voters) < 32) {
                $voters[] = ['player' => $users[(int) $vote['user_id']], 'pick' => (string) $vote['pick']];
            }
        }
        $status = (string) $share['status'];
        $winner = $share['winner'] === null ? null : (string) $share['winner'];
        $open = in_array($status, ['scheduled', 'live'], true);

        return [
            'watchId' => (string) $share['uuid'],
            'source' => (string) $share['source'],
            'sharedBy' => $users[(int) $share['shared_by']] ?? null,
            'title' => (string) $share['title'],
            'homeName' => (string) $share['home_name'],
            'awayName' => (string) $share['away_name'],
            'status' => $status,
            'winner' => $winner,
            'match' => $match,
            'votes' => $tally + ['total' => $tally['home'] + $tally['away']],
            'myVote' => $mine,
            'myVoteCorrect' => $winner !== null && $mine !== null ? $mine === $winner : null,
            'voters' => $voters,
            'canVote' => $open,
            'refreshSeconds' => $open && ($match['realtime'] ?? false) === true ? self::REFRESH_SECONDS : null,
        ];
    }

    /** @param array<string, mixed> $share @return array<string, mixed>|null */
    private function providerMatch(array $share): ?array
    {
        $provider = $this->providers->get((string) $share['source']);
        if ($provider === null || !$provider->available()) {
            return null;
        }

        return $provider->match((string) $share['ref'], (int) $share['shared_by']);
    }

    /**
     * Srovná uložený stav se zdrojem; změna (konec, nedostupnost) posune verzi karty.
     *
     * @param array<string, mixed> $share
     * @param array<string, mixed>|null $match
     * @return array<string, mixed>
     */
    private function refresh(array $share, ?array $match = null): array
    {
        if (!in_array($share['status'], ['scheduled', 'live'], true)) {
            return $share;
        }
        $match ??= $this->providerMatch($share);
        $status = $match === null ? 'unavailable' : (string) $match['status'];
        if ($status === $share['status']) {
            return $share;
        }
        $data = ['status' => $status];
        if ($status === 'finished') {
            $data['winner'] = in_array($match['winner'] ?? null, ['home', 'away'], true) ? $match['winner'] : null;
            $data['finished_at'] = gmdate('Y-m-d H:i:s');
        }
        $sets = implode(', ', array_map(static fn (string $c): string => $c . ' = ?', array_keys($data)));
        $changed = $this->social->query(
            "UPDATE social_watch_shares SET {$sets} WHERE id = ? AND status IN ('scheduled', 'live')",
            [...array_values($data), (int) $share['id']]
        )->rowCount() === 1;
        $fresh = $this->byId((int) $share['id']) ?? $share;
        if ($changed) {
            $this->touch($fresh);
        }

        return $fresh;
    }

    /** @return array<string, mixed> */
    private function visible(int $viewer, string $uuid): array
    {
        $share = $this->social->fetch('SELECT * FROM social_watch_shares WHERE uuid = ?', [trim($uuid)]);
        if ($share === null || $share['message_id'] === null) {
            throw new SocialNotFound('Sdílený zápas neexistuje.');
        }
        $member = $this->messages->member((int) $share['conversation_id'], $viewer);
        if ($member === null || ($member['left_at'] ?? null) !== null) {
            throw new SocialNotFound('Sdílený zápas neexistuje.');
        }
        $conversation = $this->messages->conversationById((int) $share['conversation_id']);
        if (($conversation['type'] ?? 'pair') === 'pair') {
            $other = (int) $conversation['user_low'] === $viewer ? (int) $conversation['user_high'] : (int) $conversation['user_low'];
            if ($this->people->blockedEitherWay($viewer, $other)) {
                throw new SocialNotFound('Sdílený zápas neexistuje.');
            }
        }

        return $share;
    }

    /** @param array<string, mixed> $share */
    private function touch(array $share): void
    {
        $this->social->query('UPDATE social_watch_shares SET updated_at = ? WHERE id = ?', [MessageRepository::now3(), (int) $share['id']]);
        if ($share['message_id'] !== null) {
            $this->messages->touchMessage((int) $share['message_id']);
        }
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
