<?php

declare(strict_types=1);

namespace App\Social;

use App\Core\Database;

/**
 * Upozornění hráče: kdo mu dal lajk, okomentoval, odpověděl, sdílel, začal sledovat nebo ho zmínil.
 * Nic se neukládá navíc, seznam se skládá z existujících tabulek; uložený je jen čas posledního prohlédnutí.
 */
final class SocialNotifications
{
    /** Kolik nejnovějších položek seznam ukáže. */
    public const LIMIT = 60;

    public function __construct(private readonly Database $db, private readonly SocialPeople $people)
    {
    }

    /** @return array{notifications: list<array<string, mixed>>, unread: int} */
    public function list(int $userId): array
    {
        $rows = $this->rows($userId);
        $hidden = array_flip($this->people->hiddenAuthors($userId));
        $rows = array_values(array_filter($rows, static fn (array $r): bool => !isset($hidden[(int) $r['actor_id']])));
        $actors = $this->people->users(array_map(static fn (array $r): int => (int) $r['actor_id'], $rows));
        $seen = $this->seenAt($userId);

        $out = [];
        $unread = 0;
        foreach ($rows as $r) {
            $actorId = (int) $r['actor_id'];
            if (!isset($actors[$actorId])) {
                continue;
            }
            $isUnread = $seen === null || strtotime((string) $r['at']) > strtotime($seen);
            $unread += $isUnread ? 1 : 0;
            $out[] = [
                'id' => $r['type'] . ':' . $actorId . ':' . ($r['post_uuid'] ?? '') . ':' . ($r['comment_uuid'] ?? ''),
                'type' => (string) $r['type'],
                'actor' => $actors[$actorId],
                'postId' => $r['post_uuid'],
                'postKind' => $r['post_kind'],
                'postPreview' => self::preview($r['post_body']),
                'commentId' => $r['comment_uuid'],
                'commentPreview' => self::preview($r['comment_body']),
                'emoji' => $r['emoji'],
                'hasPhoto' => (bool) $r['has_photo'],
                'unread' => $isUnread,
                'at' => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($r['at'] . ' UTC')),
            ];
        }

        return ['notifications' => $out, 'unread' => $unread];
    }

    /** Hráč si seznam prohlédl: všechno do teď je přečtené. */
    public function markSeen(int $userId): void
    {
        $this->db->query(
            'INSERT INTO social_notification_state (user_id, seen_at) VALUES (?, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE seen_at = CURRENT_TIMESTAMP',
            [$userId]
        );
    }

    private function seenAt(int $userId): ?string
    {
        $row = $this->db->fetch('SELECT seen_at FROM social_notification_state WHERE user_id = ?', [$userId]);

        return $row === null ? null : (string) $row['seen_at'];
    }

    /** @return list<array<string, mixed>> */
    private function rows(int $userId): array
    {
        $limit = self::LIMIT;
        // Každá větev si vezme svých nejnovějších LIMIT položek, pak se to seřadí dohromady.
        $sql = <<<SQL
            (SELECT 'like' AS type, l.user_id AS actor_id, p.uuid AS post_uuid, p.kind AS post_kind, p.body AS post_body,
                    NULL AS comment_uuid, NULL AS comment_body, l.emoji AS emoji, l.photo_path IS NOT NULL AS has_photo, l.updated_at AS at
               FROM social_likes l JOIN social_posts p ON p.id = l.post_id
              WHERE p.author_id = :u1 AND l.user_id <> :u2
              ORDER BY l.updated_at DESC LIMIT $limit)
            UNION ALL
            (SELECT 'comment', c.author_id, p.uuid, p.kind, p.body, c.uuid, c.body, NULL, 0, c.created_at
               FROM social_comments c JOIN social_posts p ON p.id = c.post_id
              WHERE p.author_id = :u3 AND c.parent_id IS NULL AND c.author_id <> :u4 AND c.status = 'visible'
              ORDER BY c.created_at DESC LIMIT $limit)
            UNION ALL
            (SELECT 'reply', c.author_id, p.uuid, p.kind, p.body, c.uuid, c.body, NULL, 0, c.created_at
               FROM social_comments c
               JOIN social_comments parent ON parent.id = c.parent_id
               JOIN social_posts p ON p.id = c.post_id
              WHERE parent.author_id = :u5 AND c.author_id <> :u6 AND c.status = 'visible' AND p.status = 'visible'
              ORDER BY c.created_at DESC LIMIT $limit)
            UNION ALL
            (SELECT 'repost', r.user_id, p.uuid, p.kind, p.body, NULL, NULL, NULL, 0, r.created_at
               FROM social_reposts r JOIN social_posts p ON p.id = r.post_id
              WHERE p.author_id = :u7 AND r.user_id <> :u8
              ORDER BY r.created_at DESC LIMIT $limit)
            UNION ALL
            (SELECT 'follow', f.follower_id, NULL, NULL, NULL, NULL, NULL, NULL, 0, f.created_at
               FROM social_follows f
              WHERE f.followee_id = :u9 AND f.follower_id <> :u10
              ORDER BY f.created_at DESC LIMIT $limit)
            UNION ALL
            (SELECT 'mention', p.author_id, p.uuid, p.kind, p.body, NULL, NULL, NULL, 0, p.created_at
               FROM social_post_mentions m JOIN social_posts p ON p.id = m.post_id
              WHERE m.user_id = :u11 AND p.author_id <> :u12 AND p.status = 'visible' AND p.audience <> 'me'
              ORDER BY p.created_at DESC LIMIT $limit)
            UNION ALL
            (SELECT 'comment_like', cl.user_id, p.uuid, p.kind, p.body, c.uuid, c.body, NULL, 0, cl.created_at
               FROM social_comment_likes cl
               JOIN social_comments c ON c.id = cl.comment_id
               JOIN social_posts p ON p.id = c.post_id
              WHERE c.author_id = :u13 AND cl.user_id <> :u14 AND c.status = 'visible' AND p.status = 'visible'
              ORDER BY cl.created_at DESC LIMIT $limit)
            ORDER BY at DESC
            LIMIT $limit
            SQL;
        $params = [];
        for ($i = 1; $i <= 14; $i++) {
            $params['u' . $i] = $userId;
        }

        return $this->db->fetchAll($sql, $params);
    }

    private static function preview(mixed $text): ?string
    {
        if (!is_string($text)) {
            return null;
        }
        $clean = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($clean === '') {
            return null;
        }

        return mb_strlen($clean) > 90 ? rtrim(mb_substr($clean, 0, 89)) . '…' : $clean;
    }
}
