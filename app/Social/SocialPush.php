<?php

declare(strict_types=1);

namespace App\Social;

use App\Core\Database;
use App\Services\PushService;

/**
 * Push k upozorněním Social: lajk, komentář, odpověď, sdílení, sledování, zmínka a lajk komentáře.
 * Komentáře a zmínky jdou až po schválení Safety Shieldem, ostatní hned.
 * Odesílá se až po odeslání odpovědi aplikaci, takže lajk kvůli FCM nečeká.
 */
final class SocialPush
{
    /** Stejný lajk, sledování nebo sdílení znovu nejdřív po tolika sekundách (lajk/odlajk dokola). */
    private const REPEAT_AFTER = 6 * 3600;

    /** @var list<array{0: int, 1: string, 2: string, 3: string, 4: array<string, string>}> */
    private static array $queue = [];

    private static bool $flushing = false;

    public function __construct(private readonly Database $social, private readonly SocialPeople $people)
    {
    }

    public static function make(): self
    {
        return new self(social_db(), new SocialPeople(db()));
    }

    /** @param array<string, mixed> $post */
    public function liked(int $actorId, array $post, ?string $emoji, bool $photo): void
    {
        $text = $photo ? 'reaguje selfie na tvůj příspěvek' : 'reaguje ' . ($emoji ?? '❤️') . ' na tvůj příspěvek';
        $this->notify((int) $post['author_id'], $actorId, 'like', 'like:' . $actorId . ':' . $post['uuid'], $text, (string) $post['uuid']);
    }

    /** @param array<string, mixed> $post */
    public function reposted(int $actorId, array $post): void
    {
        $this->notify((int) $post['author_id'], $actorId, 'repost', 'repost:' . $actorId . ':' . $post['uuid'], 'sdílí tvůj příspěvek', (string) $post['uuid']);
    }

    public function followed(int $actorId, int $userId): void
    {
        $this->notify($userId, $actorId, 'follow', 'follow:' . $actorId, 'tě teď sleduje', null);
    }

    /** @param array<string, mixed> $comment @param array<string, mixed> $post */
    public function commentLiked(int $actorId, array $comment, array $post): void
    {
        $text = 'lajkuje tvůj komentář ' . self::quote((string) $comment['body']);
        $this->notify((int) $comment['author_id'], $actorId, 'comment_like', 'comment_like:' . $actorId . ':' . $comment['uuid'], $text, (string) $post['uuid']);
    }

    /** Komentář právě prošel kontrolou: autor příspěvku, nebo u odpovědi autor komentáře. */
    public function commentPublished(string $commentUuid): void
    {
        $row = $this->social->fetch(
            'SELECT c.uuid, c.author_id, c.body, c.parent_id, p.uuid AS post_uuid, p.author_id AS post_author, parent.author_id AS parent_author
               FROM social_comments c
               JOIN social_posts p ON p.id = c.post_id
               LEFT JOIN social_comments parent ON parent.id = c.parent_id
              WHERE c.uuid = ? AND c.status = \'visible\' AND p.status = \'visible\'',
            [$commentUuid]
        );
        if ($row === null) {
            return;
        }
        $actorId = (int) $row['author_id'];
        $reply = $row['parent_id'] !== null;
        $to = $reply ? (int) $row['parent_author'] : (int) $row['post_author'];
        $text = ($reply ? 'odpovídá: ' : 'komentuje: ') . self::quote((string) $row['body']);
        $this->notify($to, $actorId, $reply ? 'reply' : 'comment', 'comment:' . $row['uuid'], $text, (string) $row['post_uuid'], 30 * 86400);
    }

    /** Příspěvek právě prošel kontrolou: zmínění hráči, kteří ho smí vidět. */
    public function postPublished(string $postUuid): void
    {
        $post = $this->social->fetch('SELECT id, uuid, author_id, body, audience FROM social_posts WHERE uuid = ? AND status = \'visible\'', [$postUuid]);
        if ($post === null || $post['audience'] === 'me') {
            return;
        }
        $authorId = (int) $post['author_id'];
        $mentioned = array_map('intval', array_column($this->social->fetchAll('SELECT user_id FROM social_post_mentions WHERE post_id = ?', [(int) $post['id']]), 'user_id'));
        $friends = $post['audience'] === 'friends' ? array_flip($this->people->friendIds($authorId)) : null;
        $body = trim((string) $post['body']);
        $text = 'tě zmiňuje' . ($body === '' ? ' v příspěvku' : ': ' . self::quote($body));
        foreach ($mentioned as $userId) {
            if ($friends !== null && !isset($friends[$userId])) {
                continue;
            }
            $this->notify($userId, $authorId, 'mention', 'mention:' . $post['uuid'], $text, (string) $post['uuid'], 30 * 86400);
        }
    }

    private function notify(int $to, int $actorId, string $type, string $key, string $text, ?string $postUuid, int $repeatAfter = self::REPEAT_AFTER): void
    {
        try {
            if ($to < 1 || $to === $actorId) {
                return;
            }
            // Blokovaní a skrytí hráči push neposílají (stejně jako v seznamu upozornění).
            if ($this->people->blockedEitherWay($to, $actorId) || in_array($actorId, $this->people->hiddenAuthors($to), true)) {
                return;
            }
            $key = mb_substr($key, 0, 120);
            $recent = $this->social->fetch(
                'SELECT 1 AS x FROM social_push_log WHERE user_id = ? AND dedupe_key = ? AND sent_at > ?',
                [$to, $key, gmdate('Y-m-d H:i:s', time() - $repeatAfter)]
            );
            if ($recent !== null) {
                return;
            }
            $actor = $this->people->users([$actorId])[$actorId] ?? null;
            if ($actor === null) {
                return;
            }
            $this->social->query(
                'INSERT INTO social_push_log (user_id, dedupe_key, sent_at) VALUES (?, ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE sent_at = UTC_TIMESTAMP()',
                [$to, $key]
            );
            $name = trim((string) ($actor['first'] ?? '') . ' ' . (string) ($actor['last'] ?? ''));
            $name = $name !== '' ? $name : (string) ($actor['username'] ?? 'Někdo');
            // Číslo na ikoně = nepřečtená upozornění, včetně tohohle.
            $badge = (new SocialNotifications($this->social, $this->people))->list($to)['unread'];
            $data = ['badge' => (string) $badge] + ($postUuid === null ? [] : ['postId' => $postUuid]);
            self::enqueue($to, $name, $text, 'social.' . $type, $data);
        } catch (\Throwable $e) {
            error_log('Dartiqo social push: ' . $e->getMessage());
        }
    }

    /** @param array<string, string> $data */
    private static function enqueue(int $to, string $title, string $body, string $type, array $data): void
    {
        if (self::$queue === []) {
            register_shutdown_function([self::class, 'flush']);
        }
        self::$queue[] = [$to, $title, $body, $type, $data];
    }

    /** Po odeslání odpovědi: aplikace nečeká na FCM. */
    public static function flush(): void
    {
        if (self::$flushing || self::$queue === []) {
            return;
        }
        self::$flushing = true;
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        $push = new PushService(db());
        foreach (self::$queue as [$to, $title, $body, $type, $data]) {
            $push->send($to, $title, $body, $type, $data);
        }
        self::$queue = [];
        self::$flushing = false;
    }

    private static function quote(string $text): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $text));

        return '„' . (mb_strlen($clean) > 80 ? rtrim(mb_substr($clean, 0, 79)) . '…' : $clean) . '“';
    }
}
