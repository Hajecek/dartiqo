<?php

declare(strict_types=1);

namespace App\Social\Messages\Duels;

use App\Core\Database;
use App\Social\Messages\Battles\BattleRepository;

/** Tabulky social_duels a social_duel_attempts (DB Social). */
final class DuelRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function byId(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM social_duels WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function byUuid(string $uuid): ?array
    {
        return $this->db->fetch('SELECT * FROM social_duels WHERE uuid = ?', [$uuid]);
    }

    /** @return array<string, mixed>|null */
    public function byClientKey(string $key): ?array
    {
        return $this->db->fetch('SELECT * FROM social_duels WHERE client_key = ?', [$key]);
    }

    /** @return array<string, mixed>|null otevřený duel dvojice */
    public function openFor(int $a, int $b): ?array
    {
        return $this->db->fetch('SELECT * FROM social_duels WHERE open_key = ?', [BattleRepository::openKey($a, $b)]);
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function byIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAll('SELECT * FROM social_duels WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $row) {
            $out[(int) $row['id']] = $row;
        }

        return $out;
    }

    /**
     * Pokusy duelů: [duel_id => [user_id => řádek]].
     *
     * @param list<int> $duelIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function attemptsFor(array $duelIds): array
    {
        $duelIds = array_values(array_unique(array_filter(array_map('intval', $duelIds), static fn (int $id): bool => $id > 0)));
        if ($duelIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAll('SELECT * FROM social_duel_attempts WHERE duel_id IN (' . implode(',', array_fill(0, count($duelIds), '?')) . ')', $duelIds) as $row) {
            $out[(int) $row['duel_id']][(int) $row['user_id']] = $row;
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public function attempt(int $duelId, int $userId, bool $lock = false): ?array
    {
        return $this->db->fetch(
            'SELECT * FROM social_duel_attempts WHERE duel_id = ? AND user_id = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$duelId, $userId]
        );
    }

    /** Založí pokus; souběžný druhý požadavek narazí na unikátní klíč a pokus jen přečte. */
    public function startAttempt(int $duelId, int $userId): void
    {
        $this->db->query(
            "INSERT IGNORE INTO social_duel_attempts (duel_id, user_id, status, visits, started_at) VALUES (?, ?, 'playing', '[]', ?)",
            [$duelId, $userId, BattleRepository::now3()]
        );
    }

    /** @param array<string, mixed> $data */
    public function updateAttempt(int $id, array $data): void
    {
        $this->db->update('social_duel_attempts', $data, 'id = :aid', ['aid' => $id]);
    }

    /**
     * @param list<string> $statuses
     * @return list<array<string, mixed>>
     */
    public function inConversation(int $conversationId, array $statuses, int $limit): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM social_duels WHERE conversation_id = ? AND status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')
             ORDER BY id DESC LIMIT ' . max(1, $limit),
            [$conversationId, ...$statuses]
        );
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        return $this->db->insert('social_duels', $data + ['uuid' => self::uuid(), 'updated_at' => BattleRepository::now3()]);
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->db->update('social_duels', $data + ['updated_at' => BattleRepository::now3()], 'id = :did', ['did' => $id]);
    }

    /**
     * Přechod stavu jen z daných stavů (souběh: vyhraje jeden požadavek).
     *
     * @param list<string> $from
     * @param array<string, mixed> $data
     */
    public function transition(int $id, array $from, array $data): bool
    {
        $data += ['updated_at' => BattleRepository::now3()];
        $set = [];
        $params = [];
        foreach ($data as $column => $value) {
            $set[] = '`' . $column . '` = ?';
            $params[] = $value;
        }
        $stmt = $this->db->query(
            'UPDATE social_duels SET ' . implode(', ', $set) . ' WHERE id = ? AND status IN (' . implode(',', array_fill(0, count($from), '?')) . ')',
            [...$params, $id, ...$from]
        );

        return $stmt->rowCount() > 0;
    }

    public function delete(int $id): void
    {
        $this->db->query('DELETE FROM social_duels WHERE id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> otevřené duely po termínu */
    public function overdue(string $now, int $limit = 200): array
    {
        return $this->db->fetchAll("SELECT * FROM social_duels WHERE status = 'open' AND expires_at <= ? ORDER BY expires_at LIMIT " . $limit, [$now]);
    }

    public function transaction(callable $callback): mixed
    {
        return $this->db->transaction(fn () => $callback());
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
