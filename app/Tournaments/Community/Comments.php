<?php

declare(strict_types=1);

namespace App\Tournaments\Community;

use App\Core\Database;
use App\Social\SocialPeople;
use App\Tournaments\Support\RateLimit;
use App\Tournaments\Support\Text;
use InvalidArgumentException;

/** Komentáře k turnaji a volitelný Tournament Chat. Text projde filtrem Safety Shieldu, je-li k dispozici. */
final class Comments
{
    public function __construct(private readonly Database $db, private readonly SocialPeople $people, private readonly RateLimit $rates)
    {
    }

    /** @return list<array<string, mixed>> */
    public function list(int $viewerId, int $tournamentId, string $channel, ?int $beforeId = null): array
    {
        $channel = $channel === 'chat' ? 'chat' : 'comment';
        $blocked = $this->people->blockedIds($viewerId);
        $rows = $this->db->fetchAll(
            'SELECT * FROM tournament_comments WHERE tournament_id = ? AND channel = ? AND deleted_at IS NULL' . ($beforeId ? ' AND id < ' . (int) $beforeId : '')
            . ($blocked !== [] ? ' AND user_id NOT IN (' . implode(',', array_map('intval', $blocked)) . ')' : '') . ' ORDER BY id DESC LIMIT 50',
            [$tournamentId, $channel]
        );
        $users = $this->people->users(array_map(static fn (array $r): int => (int) $r['user_id'], $rows));

        return array_values(array_map(static fn (array $r): array => [
            'id' => (string) $r['uuid'], 'cursor' => (int) $r['id'], 'body' => (string) $r['body'], 'author' => $users[(int) $r['user_id']] ?? null,
            'mine' => (int) $r['user_id'] === $viewerId, 'createdAt' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $r['created_at'] . ' UTC')),
        ], $rows));
    }

    public function add(int $userId, int $tournamentId, string $channel, string $body): string
    {
        $text = Text::clean($body, 1000);
        if ($text === null) {
            throw new InvalidArgumentException('Napiš komentář.');
        }
        $this->rates->hit('u' . $userId, 'comment', 10, 60);
        $this->rates->hit('u' . $userId, 'comment_h', 60, 3600);
        self::assertCanPublish($userId);
        self::moderate($text);
        $uuid = Text::uuid();
        $this->db->insert('tournament_comments', ['uuid' => $uuid, 'tournament_id' => $tournamentId, 'user_id' => $userId, 'body' => $text, 'channel' => $channel === 'chat' ? 'chat' : 'comment']);

        return $uuid;
    }

    public function delete(int $userId, string $uuid, bool $admin = false): void
    {
        $this->db->query('UPDATE tournament_comments SET deleted_at = ? WHERE uuid = ?' . ($admin ? '' : ' AND user_id = ' . $userId), [gmdate('Y-m-d H:i:s'), $uuid]);
    }

    /** Hráč se zákazem publikování (strike Safety Shieldu) nesmí psát ani navrhovat turnaje. */
    public static function assertCanPublish(int $userId): void
    {
        try {
            $shield = \App\Safety\SafetyShield::instance();
        } catch (\Throwable) {
            return;
        }
        $shield->strikes()->assertCanPublish($userId);
    }

    /** Slovníkový filtr Safety Shieldu (bez placeného volání). Text, který by Shield zamítl, odmítne. */
    public static function moderate(string $text): void
    {
        try {
            $hit = \App\Safety\SafetyShield::instance()->filter()->check($text);
        } catch (\Throwable) {
            return;
        }
        if (($hit['action'] ?? 'pass') === 'reject' || in_array($hit['severity'] ?? null, ['HIGH', 'CRITICAL'], true)) {
            throw new InvalidArgumentException('Text porušuje pravidla komunity.');
        }
    }
}
