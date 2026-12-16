<?php

declare(strict_types=1);

namespace App\Social\Messages\Battles;

use App\Core\Database;

/** Tabulka social_battles (DB Social). */
final class BattleRepository
{
    public const OPEN = ['pending', 'accepted', 'scheduled', 'in_progress'];

    public function __construct(private readonly Database $db)
    {
    }

    public function transaction(callable $callback): mixed
    {
        return $this->db->transaction(fn () => $callback());
    }

    /** @return array<string, mixed>|null */
    public function byId(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM social_battles WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function lock(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM social_battles WHERE id = ? FOR UPDATE', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function byUuid(string $uuid): ?array
    {
        return $this->db->fetch('SELECT * FROM social_battles WHERE uuid = ?', [$uuid]);
    }

    /** @return array<string, mixed>|null */
    public function byClientKey(string $key): ?array
    {
        return $this->db->fetch('SELECT * FROM social_battles WHERE client_key = ?', [$key]);
    }

    /** @return array<string, mixed>|null */
    public function byMatch(string $publicId): ?array
    {
        return $this->db->fetch('SELECT * FROM social_battles WHERE match_public_id = ?', [$publicId]);
    }

    /** @return array<string, mixed>|null otevřená výzva dvojice */
    public function openFor(int $a, int $b): ?array
    {
        return $this->db->fetch('SELECT * FROM social_battles WHERE open_key = ?', [self::openKey($a, $b)]);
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
        foreach ($this->db->fetchAll('SELECT * FROM social_battles WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $row) {
            $out[(int) $row['id']] = $row;
        }

        return $out;
    }

    /**
     * Výzvy konverzace v daných stavech, nejnovější první.
     *
     * @param list<string> $statuses
     * @return list<array<string, mixed>>
     */
    public function inConversation(int $conversationId, array $statuses, int $limit): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM social_battles WHERE conversation_id = ? AND status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')
             ORDER BY id DESC LIMIT ' . max(1, $limit),
            [$conversationId, ...$statuses]
        );
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        return $this->db->insert('social_battles', $data + ['uuid' => self::uuid(), 'updated_at' => self::now3()]);
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->db->update('social_battles', $data + ['updated_at' => self::now3()], 'id = :bid', ['bid' => $id]);
    }

    /**
     * Přechod stavu jen z daných stavů (souběh: vyhraje jeden požadavek). Vrací, jestli se změnil řádek.
     *
     * @param list<string> $from
     * @param array<string, mixed> $data
     */
    public function transition(int $id, array $from, array $data): bool
    {
        $data += ['updated_at' => self::now3()];
        $set = [];
        $params = [];
        foreach ($data as $column => $value) {
            $set[] = '`' . $column . '` = ?';
            $params[] = $value;
        }
        $stmt = $this->db->query(
            'UPDATE social_battles SET ' . implode(', ', $set) . ' WHERE id = ? AND status IN (' . implode(',', array_fill(0, count($from), '?')) . ')',
            [...$params, $id, ...$from]
        );

        return $stmt->rowCount() > 0;
    }

    public function delete(int $id): void
    {
        $this->db->query('DELETE FROM social_battles WHERE id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> otevřené výzvy po termínu */
    public function overdue(string $now, int $limit = 200): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM social_battles WHERE status IN ('pending', 'accepted', 'scheduled') AND expires_at <= ? ORDER BY expires_at LIMIT " . $limit,
            [$now]
        );
    }

    /** @return list<array<string, mixed>> naplánované zápasy, které začínají do `$until` a ještě nedostaly připomínku */
    public function dueReminders(string $until, int $limit = 200): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM social_battles WHERE status = 'scheduled' AND reminded_at IS NULL AND scheduled_at <= ? ORDER BY scheduled_at LIMIT " . $limit,
            [$until]
        );
    }

    /** @return list<array<string, mixed>> běžící výzvy (kontrola zaniklých lobby) */
    public function inProgress(int $limit = 200): array
    {
        return $this->db->fetchAll("SELECT * FROM social_battles WHERE status = 'in_progress' ORDER BY updated_at LIMIT " . $limit);
    }

    public static function openKey(int $a, int $b): string
    {
        return min($a, $b) . ':' . max($a, $b);
    }

    public static function now3(): string
    {
        $t = microtime(true);

        return gmdate('Y-m-d H:i:s', (int) $t) . sprintf('.%03d', (int) (($t - floor($t)) * 1000));
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
