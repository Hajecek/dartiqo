<?php

declare(strict_types=1);

namespace App\Tournaments\Community;

use App\Core\Database;
use App\Social\SocialPeople;
use App\Tournaments\TournamentRepository;
use InvalidArgumentException;

/**
 * Uložené turnaje a interní účast (I'm Going / Interested). Účast v Dartiqo není registrace u pořadatele.
 * Přátelé vidí účast jen při viditelnosti „friends“ a bez blokace.
 */
final class Engagement
{
    public function __construct(private readonly Database $db, private readonly SocialPeople $people, private readonly ?Notifier $notifier = null)
    {
    }

    public function save(int $userId, int $tournamentId, bool $on): void
    {
        $on
            ? $this->db->query('INSERT IGNORE INTO tournament_favorites (user_id, tournament_id) VALUES (?, ?)', [$userId, $tournamentId])
            : $this->db->query('DELETE FROM tournament_favorites WHERE user_id = ? AND tournament_id = ?', [$userId, $tournamentId]);
    }

    /** @param 'going'|'interested'|'none' $status */
    public function attend(int $userId, int $tournamentId, string $status, string $visibility = 'friends'): void
    {
        if (!in_array($status, ['going', 'interested', 'none'], true) || !in_array($visibility, ['friends', 'private'], true)) {
            throw new InvalidArgumentException('Neplatná volba účasti.');
        }
        if ($status === 'none') {
            $this->db->query('DELETE FROM tournament_attendees WHERE user_id = ? AND tournament_id = ?', [$userId, $tournamentId]);

            return;
        }
        $prev = $this->db->fetch('SELECT status FROM tournament_attendees WHERE user_id = ? AND tournament_id = ?', [$userId, $tournamentId]);
        $this->db->query(
            'INSERT INTO tournament_attendees (user_id, tournament_id, status, visibility) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), visibility = VALUES(visibility)',
            [$userId, $tournamentId, $status, $visibility]
        );
        if ($status === 'going' && $visibility === 'friends' && ($prev['status'] ?? null) !== 'going') {
            $this->notifier?->friendGoing($userId, $tournamentId);
        }
    }

    /**
     * Stav hráče k turnajům (uloženo, účast) a počty zájemců – najednou pro seznam.
     *
     * @param list<int> $ids
     * @return array<int, array{saved: bool, my: ?string, visibility: ?string, going: int, interested: int}>
     */
    public function states(?int $userId, array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['saved' => false, 'my' => null, 'visibility' => null, 'going' => 0, 'interested' => 0];
        }
        if ($ids === []) {
            return $out;
        }
        $in = implode(',', array_map('intval', $ids));
        foreach ($this->db->fetchAll("SELECT tournament_id, status, COUNT(*) c FROM tournament_attendees WHERE tournament_id IN ({$in}) GROUP BY tournament_id, status") as $r) {
            $out[(int) $r['tournament_id']][$r['status']] = (int) $r['c'];
        }
        if ($userId !== null) {
            foreach ($this->db->fetchAll("SELECT tournament_id FROM tournament_favorites WHERE user_id = ? AND tournament_id IN ({$in})", [$userId]) as $r) {
                $out[(int) $r['tournament_id']]['saved'] = true;
            }
            foreach ($this->db->fetchAll("SELECT tournament_id, status, visibility FROM tournament_attendees WHERE user_id = ? AND tournament_id IN ({$in})", [$userId]) as $r) {
                $out[(int) $r['tournament_id']]['my'] = (string) $r['status'];
                $out[(int) $r['tournament_id']]['visibility'] = (string) $r['visibility'];
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> přátelé, kteří jdou nebo mají zájem (respektuje soukromí a blokace) */
    public function friends(int $viewerId, int $tournamentId): array
    {
        $friends = $this->people->friendIds($viewerId);
        if ($friends === []) {
            return [];
        }
        $blocked = $this->people->blockedIds($viewerId);
        $ids = array_values(array_diff($friends, $blocked));
        if ($ids === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            "SELECT user_id, status FROM tournament_attendees WHERE tournament_id = ? AND visibility = 'friends' AND user_id IN (" . implode(',', array_map('intval', $ids)) . ') ORDER BY status = \'going\' DESC, updated_at DESC LIMIT 50',
            [$tournamentId]
        );
        $users = $this->people->users(array_map(static fn (array $r): int => (int) $r['user_id'], $rows));
        $out = [];
        foreach ($rows as $r) {
            if (isset($users[(int) $r['user_id']])) {
                $out[] = ['user' => $users[(int) $r['user_id']], 'status' => (string) $r['status']];
            }
        }

        return $out;
    }

    /** @return list<int> */
    public function savedIds(int $userId): array
    {
        return array_map('intval', array_column($this->db->fetchAll('SELECT tournament_id FROM tournament_favorites WHERE user_id = ?', [$userId]), 'tournament_id'));
    }

    /** @return list<int> */
    public function attendingIds(int $userId): array
    {
        return array_map('intval', array_column($this->db->fetchAll('SELECT tournament_id FROM tournament_attendees WHERE user_id = ?', [$userId]), 'tournament_id'));
    }

    public static function assertVisible(?array $t): array
    {
        if ($t === null || !in_array($t['status'], TournamentRepository::VISIBLE, true) || (int) ($t['is_test'] ?? 0) === 1) {
            throw new \App\Social\SocialNotFound('Turnaj nenalezen.');
        }

        return $t;
    }
}
