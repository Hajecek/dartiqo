<?php

declare(strict_types=1);

namespace App\Social\Messages;

use App\Core\Database;

/** Tabulky DB Dartiqo Social pro zprávy: social_conversations, social_conversation_members, social_messages. */
final class MessageRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param callable(): mixed $callback */
    public function transaction(callable $callback): mixed
    {
        return $this->db->transaction(static fn (): mixed => $callback());
    }

    /** @return array<string, mixed>|null */
    public function messageByClientId(int $authorId, string $clientId): ?array
    {
        return $this->db->fetch('SELECT * FROM social_messages WHERE author_id = ? AND client_id = ?', [$authorId, $clientId]);
    }

    /** @return array<string, mixed>|null */
    public function messageById(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM social_messages WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function conversationById(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM social_conversations WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function conversationByPair(int $a, int $b): ?array
    {
        return $this->db->fetch(
            'SELECT * FROM social_conversations WHERE user_low = ? AND user_high = ?',
            [min($a, $b), max($a, $b)]
        );
    }

    /**
     * Založí řádek konverzace a oba účastníky, pokud dvojice ještě nemá konverzaci.
     * Souběžné založení stejné dvojice skončí na unikátním klíči (INSERT IGNORE), takže vznikne jedna.
     */
    public function ensureConversation(int $a, int $b, int $requestedBy): void
    {
        $low = min($a, $b);
        $high = max($a, $b);
        $now = gmdate('Y-m-d H:i:s');
        $this->db->query(
            'INSERT IGNORE INTO social_conversations (uuid, user_low, user_high, state, requested_by, requested_at, created_at)
             VALUES (?, ?, ?, \'request\', ?, ?, ?)',
            [self::uuid(), $low, $high, $requestedBy, $now, $now]
        );
        $id = (int) $this->db->query('SELECT id FROM social_conversations WHERE user_low = ? AND user_high = ?', [$low, $high])->fetchColumn();
        foreach ([$low, $high] as $userId) {
            $this->db->query('INSERT IGNORE INTO social_conversation_members (conversation_id, user_id) VALUES (?, ?)', [$id, $userId]);
        }
    }

    /** Zamkne řádek konverzace do konce transakce (souběžné odeslání ze dvou stran). */
    public function lockConversation(int $id): void
    {
        $this->db->query('SELECT id FROM social_conversations WHERE id = ? FOR UPDATE', [$id])->fetchColumn();
    }

    /** @return array<string, mixed>|null */
    public function member(int $conversationId, int $userId): ?array
    {
        return $this->db->fetch(
            'SELECT * FROM social_conversation_members WHERE conversation_id = ? AND user_id = ?',
            [$conversationId, $userId]
        );
    }

    /** @param array<string, mixed> $data */
    public function updateConversation(int $id, array $data): void
    {
        $this->db->update('social_conversations', $data, 'id = :conversation_id', ['conversation_id' => $id]);
    }

    /** @param array<string, mixed> $data */
    public function updateMember(int $conversationId, int $userId, array $data): void
    {
        $this->db->update(
            'social_conversation_members',
            $data,
            'conversation_id = :conversation_id AND user_id = :member_id',
            ['conversation_id' => $conversationId, 'member_id' => $userId]
        );
    }

    public function insertMessage(int $conversationId, int $authorId, string $clientId, string $body, string $createdAt): int
    {
        return $this->db->insert('social_messages', [
            'uuid' => self::uuid(),
            'conversation_id' => $conversationId,
            'author_id' => $authorId,
            'client_id' => $clientId,
            'body' => $body,
            'created_at' => $createdAt,
        ]);
    }

    /** Sleduje $followerId hráče $followeeId (social_follows)? */
    public function follows(int $followerId, int $followeeId): bool
    {
        return $this->db->fetch(
            'SELECT 1 AS x FROM social_follows WHERE follower_id = ? AND followee_id = ?',
            [$followerId, $followeeId]
        ) !== null;
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
