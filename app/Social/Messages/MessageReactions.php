<?php

declare(strict_types=1);

namespace App\Social\Messages;

use App\Core\Database;

/**
 * Reakce na zprávy (jedna na hráče a zprávu) a efekty zpráv.
 *
 * Reakce: klasická emoji a šipkařské (180, Bullseye, Game Shot, 9 Darter, Maximum, Nice Checkout, Champion, Unlucky).
 * Efekt: volí odesílatel (jen pro radost, `verified: false`), nebo ho určí server z ověřených dat
 * (výsledek zápasu s 180 / devítkou, výsledek duelu) – takový je `verified: true` a aplikace ho odliší.
 */
final class MessageReactions
{
    public const EMOJI = ['❤️', '😂', '👍', '🔥', '😮', '😢'];
    public const DART = ['180', 'bullseye', 'game_shot', 'nine_darter', 'maximum', 'nice_checkout', 'champion', 'unlucky'];
    /** Efekty, které smí zvolit odesílatel. */
    public const EFFECTS = ['180', 'bullseye', 'game_shot', 'nine_darter', 'personal_record'];

    private const LABELS = [
        '180' => '180', 'bullseye' => 'Bullseye', 'game_shot' => 'Game Shot', 'nine_darter' => '9 Darter',
        'maximum' => 'Maximum', 'nice_checkout' => 'Nice Checkout', 'champion' => 'Champion', 'unlucky' => 'Unlucky',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    public static function valid(string $reaction): bool
    {
        return in_array($reaction, self::EMOJI, true) || in_array($reaction, self::DART, true);
    }

    /** Text reakce pro push („🎯 180“, „❤️“). */
    public static function label(string $reaction): string
    {
        return isset(self::LABELS[$reaction]) ? '🎯 ' . self::LABELS[$reaction] : $reaction;
    }

    /** Nastaví (nebo s null smaže) reakci hráče. Vrací, jestli se něco změnilo. */
    public function set(int $messageId, int $userId, ?string $reaction): bool
    {
        if ($reaction === null) {
            return $this->db->query('DELETE FROM social_message_reactions WHERE message_id = ? AND user_id = ?', [$messageId, $userId])->rowCount() > 0;
        }
        $current = $this->db->fetch('SELECT reaction FROM social_message_reactions WHERE message_id = ? AND user_id = ?', [$messageId, $userId]);
        if ($current !== null && $current['reaction'] === $reaction) {
            return false;
        }
        $this->db->query(
            'INSERT INTO social_message_reactions (message_id, user_id, reaction, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP(3))
             ON DUPLICATE KEY UPDATE reaction = VALUES(reaction), created_at = VALUES(created_at)',
            [$messageId, $userId, $reaction]
        );

        return true;
    }

    /**
     * Reakce zpráv stránky: [message_id => [{key, count, mine}]], nejčastější první.
     *
     * @param list<int> $messageIds
     * @return array<int, list<array{key: string, count: int, mine: bool}>>
     */
    public function forMessages(array $messageIds, int $viewer): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $messageIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $grouped = [];
        foreach ($this->db->fetchAll(
            'SELECT message_id, user_id, reaction, created_at FROM social_message_reactions WHERE message_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY created_at',
            $ids
        ) as $row) {
            $id = (int) $row['message_id'];
            $key = (string) $row['reaction'];
            $grouped[$id][$key] ??= ['key' => $key, 'count' => 0, 'mine' => false];
            $grouped[$id][$key]['count']++;
            $grouped[$id][$key]['mine'] = $grouped[$id][$key]['mine'] || (int) $row['user_id'] === $viewer;
        }
        $out = [];
        foreach ($grouped as $id => $list) {
            $list = array_values($list);
            usort($list, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
            $out[$id] = $list;
        }

        return $out;
    }

    /**
     * Efekt zprávy pro klienta: ověřený (server z dat karty) má přednost před zvoleným odesílatelem.
     *
     * @param array<string, mixed> $row řádek social_messages
     * @param array<string, mixed>|null $card prezentovaná příloha Smart Card (je-li)
     * @return array{key: string, verified: bool}|null
     */
    public static function effect(array $row, ?array $card): ?array
    {
        $kind = (string) ($row['kind'] ?? 'text');
        if ($kind === 'match_result' && is_array($card['battle']['result'] ?? null)) {
            $result = $card['battle']['result'];
            if (($result['forfeit'] ?? false) === true) {
                return null;
            }
            $lines = array_filter([$result['challenger'] ?? null, $result['opponent'] ?? null], 'is_array');
            foreach ($lines as $line) {
                if ((int) ($line['bestLegDarts'] ?? 0) === 9) {
                    return ['key' => 'nine_darter', 'verified' => true];
                }
            }
            foreach ($lines as $line) {
                if ((int) ($line['scores180'] ?? 0) > 0) {
                    return ['key' => '180', 'verified' => true];
                }
            }

            return ['key' => 'game_shot', 'verified' => true];
        }
        if ($kind === 'duel_result' && is_array($card['duel'] ?? null)) {
            return ($card['duel']['winner'] ?? null) !== null ? ['key' => 'game_shot', 'verified' => true] : null;
        }
        $chosen = $row['effect'] ?? null;
        if (is_string($chosen) && in_array($chosen, self::EFFECTS, true)) {
            return ['key' => $chosen, 'verified' => false];
        }
        if ($kind === 'achievement') {
            $attachment = json_decode((string) ($row['attachment'] ?? 'null'), true);
            if (($attachment['achievement']['source'] ?? null) === 'record') {
                return ['key' => 'personal_record', 'verified' => false];
            }
        }

        return null;
    }
}
