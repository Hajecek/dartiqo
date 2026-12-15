<?php

declare(strict_types=1);

namespace App\Social\Messages;

use App\Core\Database;

/** Tabulky DB Dartiqo Social pro zprávy: social_conversations, social_conversation_members, social_messages (+ úpravy a skrytí). */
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
        // Záměrně bez FOR UPDATE: na chybějící klíč by zamykací čtení vzalo gap lock a souběžné odeslání
        // téhož autora by se zablokovalo. Uvnitř transakce je snímek založen až prvním obyčejným čtením,
        // tedy po zámku konverzace, takže vidí i zprávu právě potvrzenou souběžným požadavkem.
        return $this->db->fetch('SELECT * FROM social_messages WHERE author_id = ? AND client_id = ?', [$authorId, $clientId]);
    }

    /** @return array<string, mixed>|null */
    public function messageByUuid(string $uuid): ?array
    {
        return $this->db->fetch('SELECT * FROM social_messages WHERE uuid = ?', [$uuid]);
    }

    /**
     * Smazání autorem pro oba: text zůstane v DB (kvůli nahlášení), klientům se nevrací.
     * Stav moderace se nastaví na APPROVED, takže pozdější schválení
     * (MessageAdapter::apply vrací jen zprávy skryté moderací) zprávu nevrátí.
     */
    public function softDeleteMessage(int $id, string $now): void
    {
        $this->db->update('social_messages', ['deleted_at' => $now, 'moderation_state' => 'APPROVED'], 'id = :message_id', ['message_id' => $id]);
        $this->touchMessage($id);
    }

    /**
     * Zamkne zprávu do konce transakce a vrátí její nejnovější stav.
     *
     * @return array<string, mixed>|null
     */
    public function lockedMessage(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM social_messages WHERE id = ? FOR UPDATE', [$id]);
    }

    /** Úprava autorem: předchozí znění do historie, nové do zprávy. */
    public function editMessage(int $id, string $previousBody, string $body, string $now): void
    {
        $this->db->insert('social_message_edits', ['message_id' => $id, 'body' => $previousBody, 'edited_at' => $now]);
        $this->db->update('social_messages', ['body' => $body, 'edited_at' => $now], 'id = :message_id', ['message_id' => $id]);
        $this->touchMessage($id);
    }

    /**
     * Zpráva se změnila (úprava, smazání, moderace): posune `updated_at` jí i odpovědím, které ji citují
     * (nesou její náhled), aby je polling `changed_since` vrátil. Jediné místo, kde se `updated_at` píše,
     * a vždy hodinami PHP (now3), stejně jako značka `changedSince`.
     */
    public function touchMessage(int $id): void
    {
        $at = self::now3();
        $this->db->query('UPDATE social_messages SET updated_at = ? WHERE id = ? OR reply_to_id = ?', [$at, $id, $id]);
    }

    /** Skryje zprávu jen hráči `$userId` (opakování nic nezmění). */
    public function hideMessageFor(int $userId, int $messageId): void
    {
        // Čas s ms stejnými hodinami jako `updated_at`: podle něj se smazání pošle i na další zařízení (changed_since).
        $this->db->query('INSERT IGNORE INTO social_message_hidden (user_id, message_id, created_at) VALUES (?, ?, ?)', [$userId, $messageId, self::now3()]);
    }

    /**
     * Zprávy podle id (citace), klíčované id.
     *
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function messagesByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $rows = $this->db->fetchAll('SELECT * FROM social_messages WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['id']] = $row;
        }

        return $out;
    }

    /**
     * Zpráva pro hráče: s `hidden_at` (kdy si ji smazal jen pro sebe, jinak null).
     *
     * @return array<string, mixed>|null
     */
    public function messageFor(int $id, int $viewer): ?array
    {
        return $this->db->fetch(self::selectFor() . ' WHERE m.id = ?', [$viewer, $id]);
    }

    /**
     * Starší zprávy změněné od `$since` pro hráče: úprava, smazání, moderace (`updated_at`) i smazání jen pro něj
     * (`hidden_at`, kvůli jeho dalším zařízením). Pořadí podle (`changed_at` = pozdější z obou, id), nejvýš `$limit`.
     * S `$afterId` jde o pokračování plné stránky: jen řádky za (`$since`, `$afterId`).
     *
     * @return list<array<string, mixed>>
     */
    public function changedIn(int $conversationId, int $viewer, int $clearedId, string $since, ?int $afterId, int $limit): array
    {
        $changed = "GREATEST(COALESCE(m.updated_at, '1000-01-01'), COALESCE(h.created_at, '1000-01-01'))";
        $params = [$viewer, $conversationId, $clearedId];
        if ($afterId === null) {
            $cond = '(m.updated_at >= ? OR h.created_at >= ?)';
            array_push($params, $since, $since);
        } else {
            $cond = "({$changed} > ? OR ({$changed} = ? AND m.id > ?))";
            array_push($params, $since, $since, $afterId);
        }

        return $this->db->fetchAll(
            str_replace('SELECT m.*,', "SELECT m.*, {$changed} AS changed_at,", self::selectFor())
            . ' WHERE m.conversation_id = ? AND m.id > ? AND ' . $cond . ' ORDER BY changed_at ASC, m.id ASC LIMIT ' . $limit,
            $params
        );
    }

    /** Výběr zpráv pro hráče s `hidden_at` (první parametr: id hráče). */
    private static function selectFor(): string
    {
        return 'SELECT m.*, h.created_at AS hidden_at FROM social_messages m
                LEFT JOIN social_message_hidden h ON h.message_id = m.id AND h.user_id = ?';
    }

    /** Teď (UTC) s milisekundami pro `updated_at`. */
    public static function now3(): string
    {
        $t = microtime(true);

        return gmdate('Y-m-d H:i:s', (int) $t) . sprintf('.%03d', (int) (($t - floor($t)) * 1000));
    }

    /** Poslal `$authorId` v konverzaci aspoň jednu zprávu? */
    public function hasMessageFrom(int $conversationId, int $authorId): bool
    {
        return $this->db->fetch('SELECT 1 FROM social_messages WHERE conversation_id = ? AND author_id = ? LIMIT 1', [$conversationId, $authorId]) !== null;
    }

    /** @return array<string, mixed>|null */
    public function conversationByUuid(string $uuid): ?array
    {
        return $this->db->fetch('SELECT * FROM social_conversations WHERE uuid = ?', [$uuid]);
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
     * Volá se mimo transakci (řádek je idempotentní), aby zamykací čtení pak šlo na existující řádek.
     */
    public function ensureConversation(int $a, int $b, int $requestedBy): int
    {
        $low = min($a, $b);
        $high = max($a, $b);
        $now = gmdate('Y-m-d H:i:s');
        // Existující řádek se nevkládá znovu: INSERT IGNORE na duplicitu bere sdílený zámek a čekal by na odesílatele.
        $existing = $this->db->query('SELECT id FROM social_conversations WHERE user_low = ? AND user_high = ?', [$low, $high])->fetchColumn();
        if ($existing !== false) {
            return (int) $existing;
        }
        $this->db->query(
            'INSERT IGNORE INTO social_conversations (uuid, user_low, user_high, state, requested_by, requested_at, created_at)
             VALUES (?, ?, ?, \'request\', ?, ?, ?)',
            [self::uuid(), $low, $high, $requestedBy, $now, $now]
        );
        $id = (int) $this->db->query('SELECT id FROM social_conversations WHERE user_low = ? AND user_high = ?', [$low, $high])->fetchColumn();
        foreach ([$low, $high] as $userId) {
            $this->db->query('INSERT IGNORE INTO social_conversation_members (conversation_id, user_id) VALUES (?, ?)', [$id, $userId]);
        }

        return $id;
    }

    /**
     * Zamkne řádek konverzace do konce transakce a vrátí jeho nejnovější stav
     * (obyčejný SELECT by vrátil snímek REPEATABLE READ).
     *
     * @return array<string, mixed>|null
     */
    public function lockedConversation(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM social_conversations WHERE id = ? FOR UPDATE', [$id]);
    }

    /**
     * Kdo z hráčů vypnul „Ukazovat, kdy jsem aktivní“ (bez řádku nastavení = zapnuto).
     *
     * @param list<int> $userIds
     * @return array<int, true>
     */
    public function activityHidden(array $userIds): array
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($userIds === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT user_id FROM social_settings WHERE show_activity = 0 AND user_id IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')',
            $userIds
        );

        return array_fill_keys(array_map(static fn (array $r): int => (int) $r['user_id'], $rows), true);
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

    public function insertMessage(int $conversationId, int $authorId, string $clientId, string $body, string $createdAt, ?int $replyToId = null): int
    {
        return $this->db->insert('social_messages', [
            'uuid' => self::uuid(),
            'conversation_id' => $conversationId,
            'author_id' => $authorId,
            'client_id' => $clientId,
            'body' => $body,
            'reply_to_id' => $replyToId,
            'created_at' => $createdAt,
        ]);
    }

    /** Posune ukazatel přečtení dopředu (nikdy zpět). */
    public function markRead(int $conversationId, int $userId, int $messageId): void
    {
        $this->db->query(
            'UPDATE social_conversation_members SET last_read_message_id = GREATEST(COALESCE(last_read_message_id, 0), ?)
             WHERE conversation_id = ? AND user_id = ?',
            [$messageId, $conversationId, $userId]
        );
    }

    /**
     * Konverzace hráče pro seznam, nejnovější první. `inbox` = běžné a mnou odeslané žádosti, `requests` = příchozí žádosti.
     *
     * @param list<int> $blocked hráči v blokaci (oba směry)
     * @return list<array<string, mixed>>
     */
    public function listFor(int $viewer, string $box, ?int $before, array $blocked, int $limit): array
    {
        $where = $box === 'requests' ? 'c.state = \'request\' AND c.requested_by <> ?' : '(c.state = \'active\' OR c.requested_by = ?)';
        $params = [$viewer, $viewer];
        $sql = 'SELECT c.* FROM social_conversations c
                JOIN social_conversation_members m ON m.conversation_id = c.id AND m.user_id = ?
                WHERE c.last_message_id IS NOT NULL AND m.hidden = 0 AND ' . $where;
        if ($before !== null) {
            $sql .= ' AND c.last_message_id < ?';
            $params[] = $before;
        }
        $sql .= self::notBlocked($viewer, $blocked, $params) . ' ORDER BY c.last_message_id DESC LIMIT ' . $limit;

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Počet nepřečtených konverzací (jen aktivní, poslední zpráva od druhého) a příchozích žádostí.
     *
     * @param list<int> $blocked
     * @return array{unread: int, requests: int}
     */
    public function counts(int $viewer, array $blocked): array
    {
        $params = [$viewer, $viewer];
        $unread = 'SELECT COUNT(*) FROM social_conversation_members m
                   JOIN social_conversations c ON c.id = m.conversation_id
                   JOIN social_messages lm ON lm.id = c.last_message_id
                   WHERE m.user_id = ? AND m.hidden = 0 AND c.state = \'active\' AND lm.author_id <> ? AND lm.deleted_at IS NULL
                     AND c.last_message_id > COALESCE(m.last_read_message_id, 0)' . self::notBlocked($viewer, $blocked, $params);
        $unreadCount = (int) $this->db->query($unread, $params)->fetchColumn();

        $params = [$viewer, $viewer];
        $requests = 'SELECT COUNT(*) FROM social_conversation_members m
                     JOIN social_conversations c ON c.id = m.conversation_id
                     WHERE m.user_id = ? AND m.hidden = 0 AND c.state = \'request\' AND c.requested_by <> ?
                       AND c.last_message_id IS NOT NULL' . self::notBlocked($viewer, $blocked, $params);

        return ['unread' => $unreadCount, 'requests' => (int) $this->db->query($requests, $params)->fetchColumn()];
    }

    /**
     * Otevřené žádosti hráče (odeslané i příchozí), které příjemce nesmazal.
     *
     * @return list<array<string, mixed>>
     */
    public function openRequestsFor(int $viewer): array
    {
        return $this->db->fetchAll(
            'SELECT c.* FROM social_conversations c
             JOIN social_conversation_members r ON r.conversation_id = c.id AND r.user_id <> c.requested_by
             WHERE (c.user_low = ? OR c.user_high = ?) AND c.state = \'request\' AND c.last_message_id IS NOT NULL AND r.declined_at IS NULL',
            [$viewer, $viewer]
        );
    }

    /** Přijme žádost (jen pokud ještě čeká, takže souběh nic nepokazí). */
    public function activate(int $id, string $now): void
    {
        $this->db->update(
            'social_conversations',
            ['state' => 'active', 'accepted_at' => $now],
            'id = :conversation_id AND state = \'request\'',
            ['conversation_id' => $id]
        );
    }

    /**
     * Zprávy konverzace viditelné hráči (po jeho `cleared_message_id`; skryté jen pro něj s `hidden_at`). Vzestupně od `$after`, jinak nejnovější
     * (před `$before`) sestupně; $limit už počítá s jednou zprávou navíc kvůli `hasMore`.
     *
     * @return list<array<string, mixed>>
     */
    public function messagesIn(int $conversationId, int $viewer, int $clearedId, ?int $after, ?int $before, int $limit): array
    {
        $params = [$viewer, $conversationId, $clearedId];
        // Zprávy smazané jen pro hráče se vrací jako zástupná bublina (`hidden_at`), bez textu.
        $sql = self::selectFor() . ' WHERE m.conversation_id = ? AND m.id > ?';
        if ($after !== null) {
            $sql .= ' AND m.id > ? ORDER BY m.id ASC';
            $params[] = $after;
        } else {
            if ($before !== null) {
                $sql .= ' AND m.id < ?';
                $params[] = $before;
            }
            $sql .= ' ORDER BY m.id DESC';
        }

        return $this->db->fetchAll($sql . ' LIMIT ' . $limit, $params);
    }

    /** Sleduje $followerId hráče $followeeId (social_follows)? */
    public function follows(int $followerId, int $followeeId): bool
    {
        return $this->db->fetch(
            'SELECT 1 AS x FROM social_follows WHERE follower_id = ? AND followee_id = ?',
            [$followerId, $followeeId]
        ) !== null;
    }

    /**
     * Dodatek `AND druhý hráč NOT IN (...)` pro blokace; přidá parametry do $params.
     *
     * @param list<int> $blocked
     * @param list<mixed> $params
     */
    private static function notBlocked(int $viewer, array $blocked, array &$params): string
    {
        if ($blocked === []) {
            return '';
        }
        $params[] = $viewer;
        array_push($params, ...$blocked);

        return ' AND IF(c.user_low = ?, c.user_high, c.user_low) NOT IN (' . implode(', ', array_fill(0, count($blocked), '?')) . ')';
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
