<?php

declare(strict_types=1);

namespace App\Social;

use App\Core\Database;
use App\Services\PushService;
use App\Social\Messages\MessageRepository;
use App\Social\Messages\MessageService;

/**
 * Push k upozorněním Social: lajk, komentář, odpověď, sdílení, sledování, zmínka a lajk komentáře.
 * Komentáře a zmínky jdou až po schválení Safety Shieldem, ostatní hned.
 * Odesílá se až po odeslání odpovědi aplikaci, takže lajk kvůli FCM nečeká.
 */
final class SocialPush
{
    /** Stejný lajk, sledování nebo sdílení znovu nejdřív po tolika sekundách (lajk/odlajk dokola). */
    private const REPEAT_AFTER = 6 * 3600;

    /** Nejvýš jeden push na konverzaci za tolik sekund. */
    private const MESSAGE_REPEAT_AFTER = 10;

    /** Délka náhledu zprávy v pushi. */
    private const MESSAGE_PREVIEW = 100;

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

    /**
     * Push o nové zprávě. `$conversation` je odpověď `MessageService::send` (z pohledu pisatele), `$request` říká,
     * že jde o žádost o zprávu: tělo je pak jen „Chce ti poslat zprávu.“ (text cizího člověka se na zamčené obrazovce neukáže).
     * Ztlumená konverzace příjemce push nepošle, nejvýš jeden push na konverzaci za 10 s.
     *
     * @param array<string, mixed> $conversation
     */
    public function message(int $from, int $to, array $conversation, ?string $body, bool $request): void
    {
        try {
            $uuid = (string) ($conversation['id'] ?? '');
            $repo = new MessageRepository($this->social);
            $row = $uuid === '' ? null : $repo->conversationByUuid($uuid);
            $member = $row === null ? null : $repo->member((int) $row['id'], $to);
            if ($member === null || (int) ($member['muted'] ?? 0) === 1) {
                return;
            }
            if ($request) {
                $text = 'Chce ti poslat zprávu.';
            } else {
                $clean = trim((string) preg_replace('/\s+/u', ' ', (string) $body));
                $text = mb_strlen($clean) > self::MESSAGE_PREVIEW ? rtrim(mb_substr($clean, 0, self::MESSAGE_PREVIEW - 1)) . '…' : $clean;
            }
            // Skrytí kvůli soukromému profilu pisatele se tu nepoužije: příjemce je v konverzaci a pravidla zpráv
            // už rozhodla, že psát smí. Blokace oběma směry push potlačí dál.
            $this->notify($to, $from, $request ? 'message_request' : 'message', 'msg:' . $uuid, $text, null, self::MESSAGE_REPEAT_AFTER, $uuid, false);
        } catch (\Throwable $e) {
            error_log('Dartiqo social push: ' . $e->getMessage());
        }
    }

    /**
     * Push o Dart Battle (přijetí, odmítnutí, zrušení, výsledek, připomínka). Otevře konverzaci
     * (typ začíná `social.message`, takže ho aplikace směruje do chatu). Ztlumená konverzace push nepošle.
     */
    public function battle(int $from, int $to, string $conversationUuid, string $text): void
    {
        try {
            $repo = new MessageRepository($this->social);
            $row = $conversationUuid === '' ? null : $repo->conversationByUuid($conversationUuid);
            $member = $row === null ? null : $repo->member((int) $row['id'], $to);
            if ($member === null || (int) ($member['muted'] ?? 0) === 1) {
                return;
            }
            $actor = $this->people->users([$from])[$from] ?? null;
            $name = trim((string) ($actor['first'] ?? '') . ' ' . (string) ($actor['last'] ?? ''));
            $body = str_starts_with($text, 'Vyhrál') || str_starts_with($text, 'Dart Battle') || str_starts_with($text, 'Naplánovaná')
                ? $text : ($name !== '' ? $name : 'Soupeř') . ' ' . $text;
            $this->notify($to, $from, 'message_battle', 'battle:' . $conversationUuid . ':' . md5($text), $body, null, 60, $conversationUuid, false);
        } catch (\Throwable $e) {
            error_log('Dartiqo social push: ' . $e->getMessage());
        }
    }

    /**
     * Milník společné série (Dart Streak). Ztlumená konverzace i vypnutá upozornění na sérii push potlačí.
     * Odesílatel v hlavičce je druhý hráč dvojice (s ním je série).
     */
    public function streak(int $to, int $conversationId, string $conversationUuid, string $text): void
    {
        try {
            $repo = new MessageRepository($this->social);
            $member = $repo->member($conversationId, $to);
            if ($member === null || (int) ($member['muted'] ?? 0) === 1 || (int) ($member['streak_notifications'] ?? 1) === 0) {
                return;
            }
            $conversation = $repo->conversationById($conversationId);
            $other = (int) ($conversation['user_low'] ?? 0) === $to ? (int) ($conversation['user_high'] ?? 0) : (int) ($conversation['user_low'] ?? 0);
            $this->notify($to, $other, 'message_streak', 'streak:' . $conversationUuid . ':' . md5($text), $text, null, 3600, $conversationUuid, false);
        } catch (\Throwable $e) {
            error_log('Dartiqo social push: ' . $e->getMessage());
        }
    }

    /** Daily Duel: nový duel, dohraný pokus soupeře, výsledek. Ztlumená konverzace push potlačí. */
    public function duel(int $from, int $to, string $conversationUuid, string $text): void
    {
        try {
            $repo = new MessageRepository($this->social);
            $row = $conversationUuid === '' ? null : $repo->conversationByUuid($conversationUuid);
            $member = $row === null ? null : $repo->member((int) $row['id'], $to);
            if ($member === null || (int) ($member['muted'] ?? 0) === 1) {
                return;
            }
            $this->notify($to, $from, 'message_duel', 'duel:' . $conversationUuid . ':' . md5($text), $text, null, 60, $conversationUuid, false);
        } catch (\Throwable $e) {
            error_log('Dartiqo social push: ' . $e->getMessage());
        }
    }

    /**
     * Nová zpráva ve skupině: push všem současným členům kromě autora (ztlumení, blokace i odchod ho potlačí).
     * Titulek je název skupiny, text „Jméno: zpráva“.
     *
     * @param array<string, mixed> $conversation řádek social_conversations
     */
    public function groupMessage(int $from, array $conversation, ?string $body): void
    {
        try {
            $repo = new MessageRepository($this->social);
            $uuid = (string) $conversation['uuid'];
            $actor = $this->people->users([$from])[$from] ?? [];
            $name = trim((string) ($actor['first'] ?? '') . ' ' . (string) ($actor['last'] ?? ''));
            $clean = trim((string) preg_replace('/\s+/u', ' ', (string) $body));
            $clean = mb_strlen($clean) > self::MESSAGE_PREVIEW ? rtrim(mb_substr($clean, 0, self::MESSAGE_PREVIEW - 1)) . '…' : $clean;
            $text = ($name !== '' ? $name : 'Někdo') . ': ' . $clean;
            foreach ($repo->groupMembers((int) $conversation['id']) as $member) {
                $to = (int) $member['user_id'];
                if ($to === $from || (int) ($member['muted'] ?? 0) === 1) {
                    continue;
                }
                $this->notify($to, $from, 'message', 'msg:' . $uuid, $text, null, self::MESSAGE_REPEAT_AFTER, $uuid, false, (string) $conversation['title']);
            }
        } catch (\Throwable $e) {
            error_log('Dartiqo social push: ' . $e->getMessage());
        }
    }

    /** Událost skupiny (přidání do skupiny). Titulek je název skupiny; ztlumená skupina push potlačí. */
    public function group(int $from, int $to, string $conversationUuid, string $text): void
    {
        $this->conversationEvent('message_group', $from, $to, $conversationUuid, $text, 'group');
    }

    /** Group League: pozvánka, začátek ligy, ligový zápas, výsledek, vyhodnocení. Ztlumená skupina push potlačí. */
    public function league(int $from, int $to, string $conversationUuid, string $text): void
    {
        $this->conversationEvent('message_league', $from, $to, $conversationUuid, $text, 'league');
    }

    private function conversationEvent(string $type, int $from, int $to, string $conversationUuid, string $text, string $prefix): void
    {
        try {
            $repo = new MessageRepository($this->social);
            $row = $conversationUuid === '' ? null : $repo->conversationByUuid($conversationUuid);
            $member = $row === null ? null : $repo->member((int) $row['id'], $to);
            if ($member === null || $member['left_at'] !== null || (int) ($member['muted'] ?? 0) === 1) {
                return;
            }
            $actor = $this->people->users([$from])[$from] ?? null;
            $name = trim((string) ($actor['first'] ?? '') . ' ' . (string) ($actor['last'] ?? ''));
            $body = $from > 0 && !preg_match('/^\p{Lu}/u', $text) ? ($name !== '' ? $name : 'Někdo') . ' ' . $text : $text;
            $this->notify($to, $from, $type, $prefix . ':' . $conversationUuid . ':' . md5($text), $body, null, 60, $conversationUuid, false,
                ($row['type'] ?? 'pair') === 'group' ? (string) $row['title'] : null);
        } catch (\Throwable $e) {
            error_log('Dartiqo social push: ' . $e->getMessage());
        }
    }

    /** Reakce na moji zprávu. Ztlumená konverzace push potlačí; stejná reakce se neopakuje častěji než za 10 min. */
    public function reaction(int $from, int $to, string $conversationUuid, string $messageUuid, string $text): void
    {
        try {
            $repo = new MessageRepository($this->social);
            $row = $repo->conversationByUuid($conversationUuid);
            $member = $row === null ? null : $repo->member((int) $row['id'], $to);
            if ($member === null || (int) ($member['muted'] ?? 0) === 1) {
                return;
            }
            $this->notify($to, $from, 'message_reaction', 'reaction:' . $messageUuid . ':' . $from, $text, null, 600, $conversationUuid, false);
        } catch (\Throwable $e) {
            error_log('Dartiqo social push: ' . $e->getMessage());
        }
    }

    /**
     * Číslo na ikoně aplikace: nepřečtená upozornění + konverzace s nepřečtenými zprávami.
     * Žádosti o zprávu se nepočítají, ztlumené konverzace ano (ztlumení umlčí jen push).
     * Používá ho každý push Social i push jen s číslem, aby si čísla navzájem nepřepisovala.
     */
    public function badgeFor(int $to): int
    {
        $notifications = (new SocialNotifications($this->social, $this->people))->list($to)['unread'];
        $messages = (new MessageService(new MessageRepository($this->social), $this->people))->unread($to, false, true)['unread'];

        return (int) $notifications + (int) $messages;
    }

    /** Fronta pushů čekajících na odeslání (pro testy). @return list<array{0: int, 1: string, 2: string, 3: string, 4: array<string, string>}> */
    public static function pending(): array
    {
        return self::$queue;
    }

    /** Zahodí frontu bez odeslání (pro testy). */
    public static function clearPending(): void
    {
        self::$queue = [];
    }

    private function notify(int $to, int $actorId, string $type, string $key, string $text, ?string $postUuid, int $repeatAfter = self::REPEAT_AFTER, ?string $threadId = null, bool $skipHidden = true, ?string $title = null): void
    {
        try {
            if ($to < 1 || $to === $actorId) {
                return;
            }
            // Blokovaní a skrytí hráči push neposílají (stejně jako v seznamu upozornění).
            if ($this->people->blockedEitherWay($to, $actorId) || ($skipHidden && in_array($actorId, $this->people->hiddenAuthors($to), true))) {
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
            $badge = $this->badgeFor($to);
            $data = ['badge' => (string) $badge] + ($postUuid === null ? [] : ['postId' => $postUuid]);
            if ($threadId !== null) {
                // senderPublicId: aplikace podle něj potlačí push i v otevřeném chatu, který ještě nemá id konverzace.
                $data = ['conversationId' => $threadId, 'threadId' => $threadId, 'senderPublicId' => (string) ($actor['publicId'] ?? ''), 'badge' => (string) $badge];
            }
            self::enqueue($to, $title ?? $name, $text, 'social.' . $type, $data);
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
