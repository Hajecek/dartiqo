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
     * (`hidden_at`, kvůli jeho dalším zařízením). Pořadí podle (`changed_at` = pozdější z obou, id).
     * S `$afterId` jde o pokračování: jen řádky za pozicí (`$since`, `$afterId`).
     *
     * Dva dotazy po indexech, sloučené tady: (a) zprávy konverzace podle (conversation_id, updated_at),
     * (b) moje skrytí podle (user_id, created_at). Když se některý dotaz uřízne limitem, vrací se jen řádky
     * do jeho poslední pozice (cokoli nenačteného má pozici až za ní) a `more` = true, aby další kolo
     * pokračovalo pozicí, ne časem serveru.
     *
     * @return array{rows: list<array<string, mixed>>, more: bool}
     */
    public function changedIn(int $conversationId, int $viewer, int $clearedId, string $since, ?int $afterId, int $limit): array
    {
        for ($fetch = $limit; ; $fetch *= 2) {
            $byUpdate = $this->db->fetchAll(
                // Hint: bez něj optimalizátor u malých tabulek bere (conversation_id, id) kvůli `m.id > ?` a řadí.
                'SELECT m.*, h.created_at AS hidden_at FROM social_messages m FORCE INDEX (social_messages_updated_index)
                 LEFT JOIN social_message_hidden h ON h.user_id = ? AND h.message_id = m.id
                 WHERE m.conversation_id = ? AND ' . self::after('m.updated_at', $afterId) . ' AND m.id > ?
                 ORDER BY m.updated_at ASC, m.id ASC LIMIT ' . $fetch,
                array_merge([$viewer, $conversationId], self::afterParams($since, $afterId), [$clearedId])
            );
            $byHide = $this->db->fetchAll(
                // Pořadí spojení pevně od mých skrytí (user_id, created_at), zprávy pak po primárním klíči.
                'SELECT STRAIGHT_JOIN m.*, h.created_at AS hidden_at FROM social_message_hidden h FORCE INDEX (social_message_hidden_user_time_index)
                 JOIN social_messages m ON m.id = h.message_id
                 WHERE h.user_id = ? AND ' . self::after('h.created_at', $afterId, 'h.message_id') . ' AND m.conversation_id = ? AND m.id > ?
                 ORDER BY h.created_at ASC, h.message_id ASC LIMIT ' . $fetch,
                array_merge([$viewer], self::afterParams($since, $afterId), [$conversationId, $clearedId])
            );
            // Kam až je každý uříznutý dotaz úplný (pozice posledního řádku); neuříznutý je úplný celý.
            $cutoffs = [];
            if (count($byUpdate) === $fetch) {
                $cutoffs[] = self::position(self::ms3($byUpdate[$fetch - 1]['updated_at']), (int) $byUpdate[$fetch - 1]['id']);
            }
            if (count($byHide) === $fetch) {
                $cutoffs[] = self::position(self::ms3($byHide[$fetch - 1]['hidden_at']), (int) $byHide[$fetch - 1]['id']);
            }
            $cutoff = $cutoffs === [] ? null : min($cutoffs);
            $rows = [];
            foreach (array_merge($byUpdate, $byHide) as $row) {
                $row['changed_at'] = max(self::ms3($row['updated_at'] ?? null), self::ms3($row['hidden_at'] ?? null));
                $row['_pos'] = self::position($row['changed_at'], (int) $row['id']);
                if ($cutoff === null || $row['_pos'] <= $cutoff) {
                    $rows[(int) $row['id']] = $row;
                }
            }
            // Uříznuto a do hranice nic (řádky upravené a pak skryté): načíst víc, ať se značka posune.
            if ($rows === [] && $cutoff !== null && $fetch < 64 * $limit) {
                continue;
            }
            usort($rows, static fn (array $x, array $y): int => strcmp($x['_pos'], $y['_pos']));
            $more = $cutoff !== null || count($rows) > $limit;
            $rows = array_map(static function (array $r): array {
                unset($r['_pos']);

                return $r;
            }, array_slice($rows, 0, $limit));

            return ['rows' => $rows, 'more' => $more];
        }
    }

    /** Podmínka „za pozicí“ pro sloupec času (a id); bez id stačí čas >= od. */
    private static function after(string $column, ?int $afterId, string $idColumn = 'm.id'): string
    {
        return $afterId === null ? "{$column} >= ?" : "({$column} > ? OR ({$column} = ? AND {$idColumn} > ?))";
    }

    /** @return list<mixed> */
    private static function afterParams(string $since, ?int $afterId): array
    {
        return $afterId === null ? [$since] : [$since, $since, $afterId];
    }

    /** DATETIME(3) jako text s ms (porovnatelný), null = nejstarší. */
    private static function ms3(mixed $value): string
    {
        return $value === null ? '1000-01-01 00:00:00.000' : substr((string) $value . '.000', 0, 23);
    }

    /** Pozice (čas, id) jako porovnatelný text. */
    private static function position(string $time, int $id): string
    {
        return $time . '#' . str_pad((string) $id, 20, '0', STR_PAD_LEFT);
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

    /** Hlášení aplikace: je v popředí (každou minutu), nebo právě odešla do pozadí. */
    public function saveActivity(int $userId, bool $foreground, string $now): void
    {
        $this->db->query(
            'INSERT INTO social_activity (user_id, foreground, seen_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE foreground = VALUES(foreground), seen_at = VALUES(seen_at)',
            [$userId, $foreground ? 1 : 0, $now]
        );
    }

    /**
     * @param list<int> $userIds
     * @return array<int, array{foreground: bool, seen_at: string}>
     */
    public function activity(array $userIds): array
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($userIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAll(
            'SELECT user_id, foreground, seen_at FROM social_activity WHERE user_id IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')',
            $userIds
        ) as $row) {
            $out[(int) $row['user_id']] = ['foreground' => (int) $row['foreground'] === 1, 'seen_at' => (string) $row['seen_at']];
        }

        return $out;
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

    /** @param array<string, mixed>|null $attachment údaje přílohy (u textu null) */
    public function insertMessage(int $conversationId, int $authorId, string $clientId, string $body, string $createdAt, ?int $replyToId = null, string $kind = 'text', ?array $attachment = null): int
    {
        return $this->db->insert('social_messages', [
            'uuid' => self::uuid(),
            'conversation_id' => $conversationId,
            'author_id' => $authorId,
            'client_id' => $clientId,
            'kind' => $kind,
            'body' => $body,
            'attachment' => $attachment === null ? null : json_encode($attachment, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'reply_to_id' => $replyToId,
            'created_at' => $createdAt,
        ]);
    }

    /** Posune ukazatel přečtení dopředu (nikdy zpět). */
    /**
     * Hráč má chat otevřený (`chat_seen_at`), případně v něm píše nebo přestal (`typing`: true/false, null = beze změny).
     */
    public function touchPresence(int $conversationId, int $userId, string $now, ?bool $typing = null): void
    {
        $sql = 'UPDATE social_conversation_members SET chat_seen_at = ?';
        $params = [$now];
        if ($typing !== null) {
            $sql .= ', typing_at = ?';
            $params[] = $typing ? $now : null;
        }
        $this->db->query($sql . ' WHERE conversation_id = ? AND user_id = ?', [...$params, $conversationId, $userId]);
    }

    /** Hráč chat zavřel: už v něm není a nepíše. */
    public function leavePresence(int $conversationId, int $userId): void
    {
        $this->db->query(
            'UPDATE social_conversation_members SET chat_seen_at = NULL, typing_at = NULL WHERE conversation_id = ? AND user_id = ?',
            [$conversationId, $userId]
        );
    }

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
    public function listFor(int $viewer, string $box, ?int $before, array $blocked, int $limit, bool $groups = false): array
    {
        $where = $box === 'requests' ? 'c.state = \'request\' AND c.requested_by <> ?' : '(c.state = \'active\' OR c.requested_by = ?)';
        $params = [$viewer, $viewer];
        $sql = 'SELECT c.* FROM social_conversations c
                JOIN social_conversation_members m ON m.conversation_id = c.id AND m.user_id = ?
                WHERE c.last_message_id IS NOT NULL AND m.hidden = 0 AND m.left_at IS NULL AND ' . $where . self::groupFilter($groups);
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
    public function counts(int $viewer, array $blocked, bool $groups = false): array
    {
        $params = [$viewer, $viewer];
        $unread = 'SELECT COUNT(*) FROM social_conversation_members m
                   JOIN social_conversations c ON c.id = m.conversation_id
                   JOIN social_messages lm ON lm.id = c.last_message_id
                   WHERE m.user_id = ? AND m.hidden = 0 AND m.left_at IS NULL AND c.state = \'active\' AND lm.author_id <> ? AND lm.deleted_at IS NULL
                     AND c.last_message_id > COALESCE(m.last_read_message_id, 0)' . self::groupFilter($groups) . self::notBlocked($viewer, $blocked, $params);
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

    /**
     * Fotky a videa konverzace od nejnovějších (bez smazaných, i jen pro hráče, a bez vymazané historie).
     *
     * @return list<array<string, mixed>>
     */
    public function mediaIn(int $conversationId, int $viewer, int $clearedId, ?int $before, int $limit, ?string $kind = null): array
    {
        $params = [$viewer, $conversationId, $clearedId];
        $kinds = $kind === null ? "'photo', 'video'" : ($kind === 'video' ? "'video'" : "'photo'");
        $sql = self::selectFor() . " WHERE m.conversation_id = ? AND m.id > ? AND m.kind IN ({$kinds})
                AND m.deleted_at IS NULL AND h.created_at IS NULL";
        if ($before !== null) {
            $sql .= ' AND m.id < ?';
            $params[] = $before;
        }

        return $this->db->fetchAll($sql . ' ORDER BY m.id DESC LIMIT ' . $limit, $params);
    }

    /**
     * Kolik fotek a videí v konverzaci `$viewer` vidí (stejná pravidla jako `mediaIn`).
     *
     * @return array{photo: int, video: int}
     */
    public function mediaCounts(int $conversationId, int $viewer, int $clearedId): array
    {
        $rows = $this->db->fetchAll("SELECT m.kind, COUNT(*) AS n FROM social_messages m
                LEFT JOIN social_message_hidden h ON h.message_id = m.id AND h.user_id = ?
                WHERE m.conversation_id = ? AND m.id > ? AND m.kind IN ('photo', 'video')
                AND m.deleted_at IS NULL AND h.created_at IS NULL GROUP BY m.kind", [$viewer, $conversationId, $clearedId]);
        $counts = ['photo' => 0, 'video' => 0];
        foreach ($rows as $row) {
            $counts[(string) $row['kind']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * Zprávy, jejichž text nebo popisek obsahuje `$query` (bez ohledu na velikost písmen a diakritiku,
     * podle řazení sloupce), od nejnovějších. Smazané a vymazaná historie se nehledají.
     *
     * @return list<array<string, mixed>>
     */
    public function searchIn(int $conversationId, int $viewer, int $clearedId, string $query, ?int $before, int $limit): array
    {
        $like = '%' . addcslashes($query, '%_\\') . '%';
        $params = [$viewer, $conversationId, $clearedId, $like];
        $sql = self::selectFor() . " WHERE m.conversation_id = ? AND m.id > ? AND m.body LIKE ?
                AND m.deleted_at IS NULL AND h.created_at IS NULL";
        if ($before !== null) {
            $sql .= ' AND m.id < ?';
            $params[] = $before;
        }

        return $this->db->fetchAll($sql . ' ORDER BY m.id DESC LIMIT ' . $limit, $params);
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

        // Skupiny blokace neskrývají (druhý hráč dvojice tam není); členy vybírá správce skupiny.
        return ' AND (c.type = \'group\' OR IF(c.user_low = ?, c.user_high, c.user_low) NOT IN (' . implode(', ', array_fill(0, count($blocked), '?')) . '))';
    }

    /** Starší aplikace skupiny neznají: bez `$groups` je seznam a počítadla vynechají. */
    private static function groupFilter(bool $groups): string
    {
        return $groups ? '' : ' AND c.type = \'pair\'';
    }

    /**
     * Založí skupinu se zakladatelem (owner) a členy. Idempotentní podle (`$createdBy`, `$clientKey`):
     * opakování vrátí id dříve založené skupiny a `false` jako druhou hodnotu.
     *
     * @param list<int> $members ostatní členové (bez zakladatele)
     * @return array{0: int, 1: bool} id konverzace, nově založená?
     */
    public function createGroup(int $createdBy, string $clientKey, string $title, array $members, string $now): array
    {
        $existing = $this->db->query('SELECT id FROM social_conversations WHERE created_by = ? AND client_key = ?', [$createdBy, $clientKey])->fetchColumn();
        if ($existing !== false) {
            return [(int) $existing, false];
        }
        $this->db->query(
            'INSERT IGNORE INTO social_conversations (uuid, type, title, state, requested_by, created_by, client_key, requested_at, accepted_at, created_at)
             VALUES (?, \'group\', ?, \'active\', ?, ?, ?, ?, ?, ?)',
            [self::uuid(), $title, $createdBy, $createdBy, $clientKey, $now, $now, $now]
        );
        $id = (int) $this->db->query('SELECT id FROM social_conversations WHERE created_by = ? AND client_key = ?', [$createdBy, $clientKey])->fetchColumn();
        $this->db->query(
            'INSERT IGNORE INTO social_conversation_members (conversation_id, user_id, role, joined_at) VALUES (?, ?, \'owner\', ?)',
            [$id, $createdBy, $now]
        );
        foreach ($members as $userId) {
            $this->addGroupMember($id, (int) $userId, null, $now);
        }

        return [$id, true];
    }

    /**
     * Přidá člena skupiny, nebo vrátí toho, kdo odešel (historie před návratem zůstane skrytá).
     * Vrací false, když už člen je.
     */
    public function addGroupMember(int $conversationId, int $userId, ?int $lastMessageId, string $now): bool
    {
        $member = $this->member($conversationId, $userId);
        if ($member !== null && $member['left_at'] === null) {
            return false;
        }
        if ($member === null) {
            $this->db->query(
                'INSERT INTO social_conversation_members (conversation_id, user_id, role, joined_at, cleared_message_id) VALUES (?, ?, \'member\', ?, ?)',
                [$conversationId, $userId, $now, $lastMessageId]
            );
        } else {
            $this->updateMember($conversationId, $userId, [
                'role' => 'member', 'joined_at' => $now, 'left_at' => null, 'hidden' => 0,
                'cleared_message_id' => $lastMessageId, 'cleared_at' => $lastMessageId === null ? null : $now,
            ]);
        }

        return true;
    }

    /**
     * Současní členové skupiny (bez těch, kdo odešli) v pořadí příchodu.
     *
     * @return list<array<string, mixed>>
     */
    public function groupMembers(int $conversationId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM social_conversation_members WHERE conversation_id = ? AND left_at IS NULL
             ORDER BY FIELD(role, \'owner\', \'admin\', \'member\'), joined_at ASC, user_id ASC',
            [$conversationId]
        );
    }

    /** Zruší skrytí konverzace všem současným členům (nová zpráva ji vrátí do seznamu). */
    public function unhideAll(int $conversationId): void
    {
        $this->db->query('UPDATE social_conversation_members SET hidden = 0 WHERE conversation_id = ? AND left_at IS NULL', [$conversationId]);
    }

    /**
     * Typy konverzací podle id (pair | group).
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function conversationTypes(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAll('SELECT id, type FROM social_conversations WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $row) {
            $out[(int) $row['id']] = (string) $row['type'];
        }

        return $out;
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
