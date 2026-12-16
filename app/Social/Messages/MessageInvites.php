<?php

declare(strict_types=1);

namespace App\Social\Messages;

use App\Core\Database;
use App\Repositories\OnlineMatchRepository;
use App\Services\OnlineMatchException;
use App\Social\SocialNotFound;
use InvalidArgumentException;

/**
 * Pozvánky do online zápasu poslané zprávou: zakládá je a čte stávající online pozvánky (`online_invites`
 * v hlavní DB). Zpráva nese jen id pozvánky, stav se čte živě.
 */
class MessageInvites
{
    public function __construct(private readonly Database $main)
    {
    }

    /**
     * Pozve kamaráda do mé online lobby a vrátí id pozvánky. Kamarádství a stav lobby hlídá OnlineMatchRepository.
     */
    public function invite(int $from, string $matchPublicId, int $friendId): int
    {
        $matchPublicId = strtolower(trim($matchPublicId));
        if (preg_match('/^[0-9a-f]{24}$/', $matchPublicId) !== 1) {
            throw new InvalidArgumentException('Neplatný zápas.');
        }
        $user = $this->main->fetch('SELECT * FROM users WHERE id = ?', [$from]) ?? throw new SocialNotFound('Hráč neexistuje.');
        try {
            (new OnlineMatchRepository($this->main))->invite($user, $matchPublicId, $friendId, false);
        } catch (OnlineMatchException $e) {
            throw $e->status === 404 ? new SocialNotFound($e->getMessage()) : new InvalidArgumentException($e->getMessage());
        }
        $row = $this->main->fetch(
            'SELECT i.id FROM online_invites i JOIN matches m ON m.id = i.match_id WHERE m.public_id = ? AND i.invitee_id = ?',
            [$matchPublicId, $friendId]
        ) ?? throw new InvalidArgumentException('Pozvánku se nepodařilo založit.');

        return (int) $row['id'];
    }

    /**
     * Stav pozvánek pro bubliny: `pending`, `accepted`, `declined`, nebo `expired` (lobby už nečeká).
     *
     * @param list<int> $ids
     * @return array<int, array<string, mixed>> id pozvánky => údaje pro klienta
     */
    public function states(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $rows = $this->main->fetchAll(
            'SELECT i.id, i.status, m.public_id, m.status AS match_status, m.code, m.rules, m.ranked
             FROM online_invites i JOIN matches m ON m.id = i.match_id
             WHERE i.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $rules = json_decode((string) $row['rules'], true);
            $rules = is_array($rules) ? $rules : [];
            $status = (string) $row['status'];
            if ($status === 'pending' && ($row['match_status'] !== 'lobby' || $row['code'] === null)) {
                $status = 'expired';
            }
            $out[(int) $row['id']] = [
                'inviteId' => (int) $row['id'],
                'matchId' => (string) $row['public_id'],
                'status' => $status,
                'kind' => (int) $row['ranked'] === 1 ? 'ranked' : 'classic',
                'startingScore' => (int) ($rules['startingScore'] ?? 501),
                'outRule' => (string) ($rules['outRule'] ?? 'double'),
                'legsToWin' => (int) ($rules['legsToWin'] ?? 1),
                'setsToWin' => (int) ($rules['setsToWin'] ?? 1),
                'format' => (string) ($rules['format'] ?? 'firstTo'),
            ];
        }

        return $out;
    }

    /**
     * Přijme pozvánku a vrátí online zápas (lobby), do kterého hráč právě vstoupil.
     *
     * @return array<string, mixed>
     */
    public function accept(int $userId, int $inviteId): array
    {
        $user = $this->main->fetch('SELECT * FROM users WHERE id = ?', [$userId]) ?? throw new SocialNotFound('Hráč neexistuje.');
        try {
            return (new OnlineMatchRepository($this->main))->acceptInvite($user, $inviteId);
        } catch (OnlineMatchException $e) {
            throw $e->status === 404 ? new SocialNotFound($e->getMessage()) : new InvalidArgumentException($e->getMessage());
        }
    }

    public function decline(int $userId, int $inviteId): void
    {
        (new OnlineMatchRepository($this->main))->declineInvite($userId, $inviteId);
    }
}
