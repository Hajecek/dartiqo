<?php

declare(strict_types=1);

namespace App\Social;

use App\Core\Database;

/** Tabulky DB Dartiqo Social: příspěvky, lajky, komentáře a nahlášení. */
final class SocialRepository
{
    /** Po tolika nahlášeních od různých hráčů se příspěvek nebo komentář skryje. */
    public const HIDE_AFTER_REPORTS = 3;

    private ?SocialChallenges $challenges = null;
    private ?SocialOpponents $opponents = null;

    public function __construct(private readonly Database $db)
    {
    }

    /** Výzvy: tabulky social_challenges*. */
    public function challenges(): SocialChallenges
    {
        return $this->challenges ??= new SocialChallenges($this->db);
    }

    /** Hledám soupeře: tabulka social_opponent_responses a stav v payloadu. */
    public function opponents(): SocialOpponents
    {
        return $this->opponents ??= new SocialOpponents($this->db);
    }

    /**
     * Uloží příspěvek; $after (pomocné tabulky druhu) běží ve stejné transakci.
     *
     * @param array<string, mixed> $data
     * @param (callable(int): void)|null $after
     */
    public function createPost(array $data, ?callable $after = null): int
    {
        if ($after === null) {
            return $this->db->insert('social_posts', $data);
        }

        return (int) $this->db->transaction(function () use ($data, $after): int {
            $postId = $this->db->insert('social_posts', $data);
            $after($postId);

            return $postId;
        });
    }

    /**
     * Uloží úpravu příspěvku; nový text přepočítá zmínky a hashtagy, vše v jedné transakci.
     *
     * @param array<string, mixed> $fields sloupce k přepsání
     * @param ?array{mentions: list<int>, tags: list<string>} $links nové zmínky a tagy (jen při změně textu)
     * @param bool $lockedByVotes u ankety: uvnitř transakce se pod zámkem řádku ankety znovu ověří, že ještě nikdo nehlasoval
     * @param bool $lockedByChallenge u výzvy: totéž pro účastníky (zámek řádku výzvy)
     * @param bool $lockedByOpponent u hledání soupeře: pod zámkem řádku příspěvku se znovu ověří, že se ještě nikdo nenabídl
     */
    public function updatePost(int $postId, array $fields, ?array $links, bool $markEdited, bool $lockedByVotes = false, bool $lockedByChallenge = false, bool $lockedByOpponent = false): void
    {
        $this->db->transaction(function () use ($postId, $fields, $links, $markEdited, $lockedByVotes, $lockedByChallenge, $lockedByOpponent): void {
            if ($lockedByOpponent && $this->opponents()->respondedLocked($postId) > 0) {
                throw new \InvalidArgumentException('Tohle už po zveřejnění upravit nejde.');
            }
            if ($lockedByChallenge && $this->challenges()->participantsLocked($postId) > 0) {
                throw new \InvalidArgumentException('Tohle už po zveřejnění upravit nejde.');
            }
            if ($lockedByVotes) {
                // Stejný zámek bere vote(), takže hlas a úprava textu se řadí za sebou.
                $poll = $this->db->fetch('SELECT voter_count FROM social_polls WHERE post_id = ? FOR UPDATE', [$postId]);
                if ($poll !== null && (int) $poll['voter_count'] > 0) {
                    throw new \InvalidArgumentException('Tohle už po zveřejnění upravit nejde.');
                }
            }
            $set = array_map(static fn (string $c): string => "{$c} = ?", array_keys($fields));
            if ($markEdited) {
                $set[] = 'edited_at = UTC_TIMESTAMP()';
            }
            if ($set !== []) {
                $this->db->query('UPDATE social_posts SET ' . implode(', ', $set) . ' WHERE id = ?', [...array_values($fields), $postId]);
            }
            if ($links !== null) {
                $this->db->query('DELETE FROM social_post_mentions WHERE post_id = ?', [$postId]);
                $this->db->query('DELETE FROM social_post_tags WHERE post_id = ?', [$postId]);
                $this->insertMentionsAndTags($postId, $links['mentions'], $links['tags']);
            }
        });
    }

    /**
     * Zmínky a hashtagy příspěvku (volá se uvnitř transakce příspěvku).
     *
     * @param list<int> $userIds
     * @param list<string> $tags
     */
    public function insertMentionsAndTags(int $postId, array $userIds, array $tags): void
    {
        // INSERT IGNORE: kolace je bez ohledu na diakritiku, takže #šipky a #sipky je jeden tag (platí první zápis).
        foreach (array_unique($userIds) as $userId) {
            $this->db->query('INSERT IGNORE INTO social_post_mentions (post_id, user_id) VALUES (?, ?)', [$postId, $userId]);
        }
        foreach (array_unique($tags) as $tag) {
            $this->db->query('INSERT IGNORE INTO social_post_tags (post_id, tag) VALUES (?, ?)', [$postId, $tag]);
        }
    }

    /**
     * Zmíněni hráči (user_id) podle příspěvků.
     *
     * @param list<int> $postIds
     * @return array<int, list<int>>
     */
    public function mentions(array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAll(
            'SELECT post_id, user_id FROM social_post_mentions WHERE post_id IN (' . implode(',', array_fill(0, count($postIds), '?')) . ') ORDER BY post_id, user_id',
            $postIds
        ) as $row) {
            $out[(int) $row['post_id']][] = (int) $row['user_id'];
        }

        return $out;
    }

    /**
     * Uloží hlasování příspěvku (anketa, This or That, kvíz). Média příspěvku už musí být uložená:
     * media_position možnosti se překládá na id řádku social_post_media téhož příspěvku.
     *
     * @param array{mode: string, options: list<array{label: string, media_position: ?int}>, hours: ?int, multiple: bool, anonymous: bool, changeable: bool, correct: ?int, explanation: ?string} $poll
     */
    public function insertPoll(int $postId, array $poll): void
    {
        $mediaIds = [];
        foreach ($this->db->fetchAll('SELECT id, position FROM social_post_media WHERE post_id = ?', [$postId]) as $m) {
            $mediaIds[(int) $m['position']] = (int) $m['id'];
        }
        $this->db->insert('social_polls', [
            'post_id' => $postId,
            'mode' => $poll['mode'],
            'multiple' => (int) $poll['multiple'],
            'anonymous' => (int) $poll['anonymous'],
            'changeable' => (int) $poll['changeable'],
            'closes_at' => $poll['hours'] === null ? null : gmdate('Y-m-d H:i:s', time() + $poll['hours'] * 3600),
            'explanation' => $poll['explanation'],
        ]);
        $correctId = null;
        foreach ($poll['options'] as $position => $option) {
            $mediaPosition = $option['media_position'];
            if ($mediaPosition !== null && !isset($mediaIds[$mediaPosition])) {
                throw new \InvalidArgumentException('Fotka odpovědi chybí.');
            }
            $id = $this->db->insert('social_poll_options', [
                'post_id' => $postId,
                'position' => $position,
                'label' => $option['label'],
                'media_id' => $mediaPosition === null ? null : $mediaIds[$mediaPosition],
            ]);
            if ($poll['correct'] === $position) {
                $correctId = $id;
            }
        }
        if ($correctId !== null) {
            $this->db->query('UPDATE social_polls SET correct_option_id = ? WHERE post_id = ?', [$correctId, $postId]);
        }
    }

    /** @param list<array<string, mixed>> $items řádky social_post_media bez post_id */
    public function insertMedia(int $postId, array $items): void
    {
        foreach ($items as $item) {
            $this->db->insert('social_post_media', ['post_id' => $postId] + $item);
        }
    }

    /**
     * Média příspěvků seřazená podle pozice.
     *
     * @param list<int> $postIds
     * @return array<int, list<array<string, mixed>>>
     */
    public function media(array $postIds): array
    {
        if ($postIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($postIds), '?'));
        $out = [];
        foreach ($this->db->fetchAll("SELECT * FROM social_post_media WHERE post_id IN ({$in}) ORDER BY post_id, position", $postIds) as $row) {
            $out[(int) $row['post_id']][] = $row;
        }

        return $out;
    }

    /**
     * Ankety k příspěvkům i s mými hlasy.
     *
     * @param list<int> $postIds
     * @return array<int, array{poll: array<string, mixed>, options: list<array<string, mixed>>, mine: list<int>}>
     */
    public function polls(array $postIds, int $viewerId): array
    {
        if ($postIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($postIds), '?'));
        $out = [];
        foreach ($this->db->fetchAll("SELECT * FROM social_polls WHERE post_id IN ({$in})", $postIds) as $row) {
            $out[(int) $row['post_id']] = ['poll' => $row, 'options' => [], 'mine' => []];
        }
        if ($out === []) {
            return [];
        }
        foreach ($this->db->fetchAll("SELECT * FROM social_poll_options WHERE post_id IN ({$in}) ORDER BY post_id, position", $postIds) as $row) {
            $out[(int) $row['post_id']]['options'][] = $row;
        }
        foreach ($this->db->fetchAll("SELECT post_id, option_id FROM social_poll_votes WHERE user_id = ? AND post_id IN ({$in})", [$viewerId, ...$postIds]) as $row) {
            $out[(int) $row['post_id']]['mine'][] = (int) $row['option_id'];
        }

        return $out;
    }

    /**
     * Nahradí moje hlasy v anketě. Prázdný seznam hlas stáhne.
     * Zamyká řádek ankety, ať se počty při souběžném hlasování nerozjedou.
     *
     * @param list<int> $optionIds
     */
    public function vote(int $postId, int $userId, array $optionIds): void
    {
        $this->db->transaction(function () use ($postId, $userId, $optionIds): void {
            $this->db->fetch('SELECT post_id FROM social_polls WHERE post_id = ? FOR UPDATE', [$postId]);
            $before = array_map('intval', array_column(
                $this->db->fetchAll('SELECT option_id FROM social_poll_votes WHERE post_id = ? AND user_id = ?', [$postId, $userId]),
                'option_id'
            ));
            $removed = array_values(array_diff($before, $optionIds));
            $added = array_values(array_diff($optionIds, $before));
            foreach ($removed as $optionId) {
                $this->db->query('DELETE FROM social_poll_votes WHERE option_id = ? AND user_id = ?', [$optionId, $userId]);
                $this->db->query('UPDATE social_poll_options SET vote_count = GREATEST(vote_count, 1) - 1 WHERE id = ?', [$optionId]);
            }
            foreach ($added as $optionId) {
                $this->db->query('INSERT INTO social_poll_votes (option_id, post_id, user_id) VALUES (?, ?, ?)', [$optionId, $postId, $userId]);
                $this->db->query('UPDATE social_poll_options SET vote_count = vote_count + 1 WHERE id = ?', [$optionId]);
            }
            $delta = ($optionIds !== [] ? 1 : 0) - ($before !== [] ? 1 : 0);
            if ($delta !== 0) {
                $this->db->query(
                    $delta > 0
                        ? 'UPDATE social_polls SET voter_count = voter_count + 1 WHERE post_id = ?'
                        : 'UPDATE social_polls SET voter_count = GREATEST(voter_count, 1) - 1 WHERE post_id = ?',
                    [$postId]
                );
            }
        });
    }

    /** @return list<array{option_id: int, user_id: int}> od nejnovějšího hlasu */
    public function pollVoters(int $postId, int $limit = 500): array
    {
        return array_map(static fn (array $r): array => ['option_id' => (int) $r['option_id'], 'user_id' => (int) $r['user_id']], $this->db->fetchAll(
            'SELECT option_id, user_id FROM social_poll_votes WHERE post_id = ? ORDER BY created_at DESC LIMIT ' . $limit,
            [$postId]
        ));
    }

    /** @return array<string, mixed>|null */
    public function post(string $uuid): ?array
    {
        return $this->db->fetch('SELECT * FROM social_posts WHERE uuid = :uuid', ['uuid' => $uuid]);
    }

    /** @return array<string, mixed>|null */
    // MARK: Sledování a profil

    public function setFollow(int $followerId, int $followeeId, bool $on): void
    {
        $on
            ? $this->db->query('INSERT IGNORE INTO social_follows (follower_id, followee_id) VALUES (?, ?)', [$followerId, $followeeId])
            : $this->db->query('DELETE FROM social_follows WHERE follower_id = ? AND followee_id = ?', [$followerId, $followeeId]);
    }

    public function follows(int $followerId, int $followeeId): bool
    {
        return $this->db->fetch('SELECT 1 AS x FROM social_follows WHERE follower_id = ? AND followee_id = ?', [$followerId, $followeeId]) !== null;
    }

    /** @return list<int> koho hráč sleduje */
    public function followingIds(int $userId): array
    {
        return array_map('intval', array_column($this->db->fetchAll('SELECT followee_id FROM social_follows WHERE follower_id = ?', [$userId]), 'followee_id'));
    }

    /** @return array{followers: int, following: int} */
    public function followCounts(int $userId): array
    {
        $row = $this->db->fetch(
            'SELECT (SELECT COUNT(*) FROM social_follows WHERE followee_id = :a) AS followers,
                    (SELECT COUNT(*) FROM social_follows WHERE follower_id = :b) AS following',
            ['a' => $userId, 'b' => $userId]
        );

        return ['followers' => (int) ($row['followers'] ?? 0), 'following' => (int) ($row['following'] ?? 0)];
    }

    /**
     * Sledující (followers) nebo sledovaní (following), od nejnovějšího.
     *
     * @return list<int>
     */
    public function followList(int $userId, bool $followers, int $limit = 200): array
    {
        $sql = $followers
            ? 'SELECT follower_id AS id FROM social_follows WHERE followee_id = ? ORDER BY created_at DESC LIMIT ' . $limit
            : 'SELECT followee_id AS id FROM social_follows WHERE follower_id = ? ORDER BY created_at DESC LIMIT ' . $limit;

        return array_map('intval', array_column($this->db->fetchAll($sql, [$userId]), 'id'));
    }

    /**
     * Kolik příspěvků autora divák vidí a kolik lajků autor za ně dostal.
     *
     * @param list<int> $friends kamarádi diváka
     * @return array{posts: int, likes: int}
     */
    public function authorTotals(int $authorId, int $viewerId, array $friends): array
    {
        $isFriend = in_array($authorId, $friends, true);
        $audience = $authorId === $viewerId ? '1 = 1' : ($isFriend ? "p.audience IN ('everyone', 'friends')" : "p.audience = 'everyone'");
        $status = $authorId === $viewerId ? '1 = 1' : "p.status = 'visible'";
        $row = $this->db->fetch(
            "SELECT COUNT(*) AS posts, COALESCE(SUM(p.like_count), 0) AS likes FROM social_posts p
             WHERE p.author_id = ? AND {$status} AND {$audience}",
            [$authorId]
        );

        return ['posts' => (int) ($row['posts'] ?? 0), 'likes' => (int) ($row['likes'] ?? 0)];
    }

    public function bio(int $userId): string
    {
        return (string) ($this->db->fetch('SELECT bio FROM social_profiles WHERE user_id = ?', [$userId])['bio'] ?? '');
    }

    public function saveBio(int $userId, string $bio): void
    {
        $this->db->query(
            'INSERT INTO social_profiles (user_id, bio) VALUES (?, ?) ON DUPLICATE KEY UPDATE bio = VALUES(bio)',
            [$userId, $bio]
        );
    }

    /**
     * Komentáře hráče (záložka Odpovědi), od nejnovějšího.
     *
     * @return list<array<string, mixed>>
     */
    public function commentsByAuthor(int $authorId, int $viewerId, ?int $before, int $limit): array
    {
        $where = ['c.author_id = ?', '(c.status = \'visible\' OR c.author_id = ?)'];
        $params = [$viewerId, $authorId, $viewerId];
        if ($before !== null) {
            $where[] = 'c.id < ?';
            $params[] = $before;
        }

        return $this->db->fetchAll(
            'SELECT ' . self::COMMENT_COLUMNS . ', p.uuid AS post_uuid FROM social_comments c
             JOIN social_posts p ON p.id = c.post_id
             LEFT JOIN social_comments parent ON parent.id = c.parent_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY c.id DESC
             LIMIT ' . max(1, min(50, $limit)),
            $params
        );
    }

    public function setPrivacy(int $postId, string $audience, string $comments): void
    {
        $this->db->query('UPDATE social_posts SET audience = ?, comment_policy = ? WHERE id = ?', [$audience, $comments, $postId]);
    }

    /** @return array{audience: string, comments: string, reposts: bool, activity: bool} */
    public function settings(int $userId): array
    {
        $row = $this->db->fetch('SELECT * FROM social_settings WHERE user_id = :u', ['u' => $userId]);

        return [
            'audience' => (string) ($row['default_audience'] ?? 'everyone'),
            'comments' => (string) ($row['default_comments'] ?? 'everyone'),
            'reposts' => (bool) ($row['allow_reposts'] ?? true),
            'activity' => (bool) ($row['show_activity'] ?? true),
        ];
    }

    /** @param list<int> $userIds @return array<int, bool> kdo zakázal sdílení svých příspěvků */
    public function repostsBlocked(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT user_id FROM social_settings WHERE allow_reposts = 0 AND user_id IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')',
            array_values($userIds)
        );

        return array_fill_keys(array_map(static fn (array $r): int => (int) $r['user_id'], $rows), true);
    }

    /** @param array{audience: string, comments: string, reposts: bool, activity: bool} $settings */
    public function saveSettings(int $userId, array $settings): void
    {
        $this->db->query(
            'INSERT INTO social_settings (user_id, default_audience, default_comments, allow_reposts, show_activity) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE default_audience = VALUES(default_audience), default_comments = VALUES(default_comments),
                allow_reposts = VALUES(allow_reposts), show_activity = VALUES(show_activity)',
            [$userId, $settings['audience'], $settings['comments'], (int) $settings['reposts'], (int) $settings['activity']]
        );
    }

    public function postById(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM social_posts WHERE id = :id', ['id' => $id]);
    }

    /** Bajty médií (soubory + náhledy) příspěvků hráče od $since; starší řádky bez velikosti se počítají jako 0. */
    public function mediaBytesByAuthorSince(int $authorId, string $since): int
    {
        return (int) $this->db->fetch(
            'SELECT COALESCE(SUM(m.size_bytes), 0) AS n FROM social_post_media m JOIN social_posts p ON p.id = m.post_id
             WHERE p.author_id = :a AND p.created_at >= :since',
            ['a' => $authorId, 'since' => $since]
        )['n'];
    }

    public function postsByAuthorSince(int $authorId, string $since): int
    {
        return (int) $this->db->fetch(
            'SELECT COUNT(*) AS n FROM social_posts WHERE author_id = :a AND created_at >= :since',
            ['a' => $authorId, 'since' => $since]
        )['n'];
    }

    /**
     * Stránka feedu od nejnovějšího. Skryté příspěvky vidí jen jejich autor.
     *
     * @param list<int>|null $onlyAuthors jen tihle autoři (null = všichni)
     * @param list<int> $exceptAuthors tyhle autory vynechat
     * @param ?string $tag jen příspěvky s tímto hashtagem (malými písmeny, bez #)
     * @param ?int $after jen novější než tenhle kurzor (živá aktualizace)
     * @param list<string>|null $uuids jen tyhle příspěvky (obnova načtených)
     * @return list<array<string, mixed>>
     */
    public function feed(int $viewerId, ?array $onlyAuthors, array $exceptAuthors, ?int $before, int $limit, bool $withReposts = false, bool $bookmarksOnly = false, ?int $after = null, ?array $uuids = null, array $friends = [], ?int $repostedBy = null, ?string $tag = null): array
    {
        $where = ['(p.status = \'visible\' OR p.author_id = ?)'];
        // První tři ? patří do LEFT JOINů, další do WHERE.
        $params = [$viewerId, $viewerId, $viewerId, $viewerId];
        // „Skrýt příspěvek“ (Safety Shield): skryté jen pro toho, kdo je skryl.
        $where[] = 'p.uuid NOT IN (SELECT h.content_id FROM user_hidden_content h WHERE h.user_id = ? AND h.content_type = \'post\')';
        $params[] = $viewerId;
        // Publikum: vlastní vždy, „kamarádi“ jen kamarádům autora, „jen já“ nikomu dalšímu.
        $where[] = $friends === []
            ? '(p.author_id = ? OR p.audience = \'everyone\')'
            : '(p.author_id = ? OR p.audience = \'everyone\' OR (p.audience = \'friends\' AND p.author_id IN (' . implode(',', array_fill(0, count($friends), '?')) . ')))';
        $params[] = $viewerId;
        array_push($params, ...$friends);
        if ($bookmarksOnly) {
            $where[] = 'b.user_id IS NOT NULL';
        }
        if ($onlyAuthors !== null) {
            if ($onlyAuthors === []) {
                return [];
            }
            $in = implode(',', array_fill(0, count($onlyAuthors), '?'));
            // Na profilu jsou i příspěvky, které hráč sdílel.
            $where[] = $withReposts
                ? '(p.author_id IN (' . $in . ') OR p.id IN (SELECT post_id FROM social_reposts WHERE user_id IN (' . $in . ')))'
                : 'p.author_id IN (' . $in . ')';
            array_push($params, ...$onlyAuthors);
            if ($withReposts) {
                array_push($params, ...$onlyAuthors);
            }
        }
        if ($repostedBy !== null) {
            // Záložka Reposty na profilu: co hráč sdílel.
            $where[] = 'p.id IN (SELECT post_id FROM social_reposts WHERE user_id = ?)';
            $params[] = $repostedBy;
        }
        if ($tag !== null) {
            $where[] = 'p.id IN (SELECT post_id FROM social_post_tags WHERE tag = ?)';
            $params[] = $tag;
        }
        if ($exceptAuthors !== []) {
            $where[] = 'p.author_id NOT IN (' . implode(',', array_fill(0, count($exceptAuthors), '?')) . ')';
            array_push($params, ...$exceptAuthors);
        }
        if ($before !== null) {
            $where[] = 'p.id < ?';
            $params[] = $before;
        }
        if ($after !== null) {
            $where[] = 'p.id > ?';
            $params[] = $after;
        }
        if ($uuids !== null) {
            if ($uuids === []) {
                return [];
            }
            $where[] = 'p.uuid IN (' . implode(',', array_fill(0, count($uuids), '?')) . ')';
            array_push($params, ...$uuids);
        }

        return $this->db->fetchAll(
            'SELECT p.*, (l.user_id IS NOT NULL) AS liked, (l.photo_path IS NOT NULL) AS my_reaction, l.emoji AS my_emoji,
                    (r.user_id IS NOT NULL) AS reposted, (b.user_id IS NOT NULL) AS bookmarked
             FROM social_posts p
             LEFT JOIN social_likes l ON l.post_id = p.id AND l.user_id = ?
             LEFT JOIN social_reposts r ON r.post_id = p.id AND r.user_id = ?
             LEFT JOIN social_bookmarks b ON b.post_id = p.id AND b.user_id = ?
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY p.id DESC
             LIMIT ' . max(1, min(50, $limit)),
            $params
        );
    }

    public function deletePost(int $postId): void
    {
        $this->db->query('DELETE FROM social_posts WHERE id = :id', ['id' => $postId]);
    }

    /**
     * Lajk (případně s fotkou) nebo jeho zrušení.
     * Vrátí nový počet lajků a cestu k fotce, kterou nová reakce nahradila nebo zrušení odstranilo.
     *
     * @return array{likes: int, replaced: ?string}
     */
    public function setLike(int $postId, int $userId, bool $like, ?string $photoPath = null, ?string $emoji = null): array
    {
        return $this->db->transaction(function () use ($postId, $userId, $like, $photoPath, $emoji): array {
            $old = $this->db->fetch('SELECT photo_path FROM social_likes WHERE post_id = ? AND user_id = ? FOR UPDATE', [$postId, $userId]);
            $replaced = null;
            if ($like) {
                if ($old === null) {
                    $this->db->query('INSERT INTO social_likes (post_id, user_id, photo_path, emoji) VALUES (?, ?, ?, ?)', [$postId, $userId, $photoPath, $emoji ?? '❤️']);
                    $this->db->query('UPDATE social_posts SET like_count = like_count + 1 WHERE id = ?', [$postId]);
                } elseif ($emoji !== null && $photoPath === null) {
                    // Jiné emoji z nabídky. Selfie zůstává.
                    $this->db->query('UPDATE social_likes SET emoji = ? WHERE post_id = ? AND user_id = ?', [$emoji, $postId, $userId]);
                } elseif ($photoPath !== null) {
                    // Nová fotka nahradí starou. Klasický lajk fotku nemaže.
                    $this->db->query('UPDATE social_likes SET photo_path = ? WHERE post_id = ? AND user_id = ?', [$photoPath, $postId, $userId]);
                    $replaced = $old['photo_path'];
                }
            } elseif ($old !== null) {
                $this->db->query('DELETE FROM social_likes WHERE post_id = ? AND user_id = ?', [$postId, $userId]);
                $this->db->query('UPDATE social_posts SET like_count = GREATEST(like_count, 1) - 1 WHERE id = ?', [$postId]);
                $replaced = $old['photo_path'];
            }

            return [
                'likes' => (int) $this->db->fetch('SELECT like_count FROM social_posts WHERE id = ?', [$postId])['like_count'],
                'replaced' => $replaced,
            ];
        });
    }

    /** @return array<string, mixed>|null */
    public function like(int $postId, int $userId): ?array
    {
        return $this->db->fetch('SELECT * FROM social_likes WHERE post_id = ? AND user_id = ?', [$postId, $userId]);
    }

    /**
     * Lajky příspěvku od nejnovějšího; s fotkou první.
     *
     * @return list<array<string, mixed>>
     */
    public function likes(int $postId, int $limit = 500): array
    {
        return $this->db->fetchAll(
            'SELECT user_id, photo_path, emoji, updated_at FROM social_likes WHERE post_id = ?
             ORDER BY (photo_path IS NULL), updated_at DESC LIMIT ' . max(1, min(500, $limit)),
            [$postId]
        );
    }

    /**
     * Posledních pár foto-reakcí pro každý příspěvek stránky.
     *
     * @param list<int> $postIds
     * @return array<int, list<array{user_id: int, photo_path: string}>>
     */
    public function photoReactions(array $postIds, int $perPost = 5): array
    {
        if ($postIds === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT post_id, user_id, photo_path FROM social_likes
             WHERE photo_path IS NOT NULL AND post_id IN (' . implode(',', array_fill(0, count($postIds), '?')) . ')
             ORDER BY updated_at DESC',
            $postIds
        );
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['post_id'];
            if (count($out[$id] ?? []) < $perPost) {
                $out[$id][] = ['user_id' => (int) $row['user_id'], 'photo_path' => (string) $row['photo_path']];
            }
        }

        return $out;
    }

    /** @return list<string> cesty k fotkám reakcí příspěvku (před smazáním příspěvku) */
    public function reactionPhotos(int $postId): array
    {
        return array_column($this->db->fetchAll('SELECT photo_path FROM social_likes WHERE post_id = ? AND photo_path IS NOT NULL', [$postId]), 'photo_path');
    }

    /**
     * Nejčastější emoji pro každý příspěvek stránky.
     *
     * @param list<int> $postIds
     * @return array<int, list<string>>
     */
    public function topEmojis(array $postIds, int $perPost = 3): array
    {
        if ($postIds === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT post_id, emoji, COUNT(*) AS n, MAX(updated_at) AS last FROM social_likes
             WHERE post_id IN (' . implode(',', array_fill(0, count($postIds), '?')) . ')
             GROUP BY post_id, emoji ORDER BY n DESC, last DESC',
            $postIds
        );
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row['post_id'];
            if (count($out[$id] ?? []) < $perPost) {
                $out[$id][] = (string) $row['emoji'];
            }
        }

        return $out;
    }

    /** Repost nebo jeho zrušení. Vrátí nový počet repostů. */
    public function setRepost(int $postId, int $userId, bool $on): int
    {
        return (int) $this->db->transaction(function () use ($postId, $userId, $on): int {
            $changed = $on
                ? $this->db->query('INSERT IGNORE INTO social_reposts (post_id, user_id) VALUES (?, ?)', [$postId, $userId])->rowCount()
                : $this->db->query('DELETE FROM social_reposts WHERE post_id = ? AND user_id = ?', [$postId, $userId])->rowCount();
            if ($changed > 0) {
                $this->db->query(
                    $on
                        ? 'UPDATE social_posts SET repost_count = repost_count + 1 WHERE id = ?'
                        : 'UPDATE social_posts SET repost_count = GREATEST(repost_count, 1) - 1 WHERE id = ?',
                    [$postId]
                );
            }

            return (int) $this->db->fetch('SELECT repost_count FROM social_posts WHERE id = ?', [$postId])['repost_count'];
        });
    }

    public function setBookmark(int $postId, int $userId, bool $on): void
    {
        $on
            ? $this->db->query('INSERT IGNORE INTO social_bookmarks (post_id, user_id) VALUES (?, ?)', [$postId, $userId])
            : $this->db->query('DELETE FROM social_bookmarks WHERE post_id = ? AND user_id = ?', [$postId, $userId]);
    }

    /** @return array{reposted: bool, bookmarked: bool} */
    public function flags(int $postId, int $userId): array
    {
        return [
            'reposted' => $this->db->fetch('SELECT 1 AS x FROM social_reposts WHERE post_id = ? AND user_id = ?', [$postId, $userId]) !== null,
            'bookmarked' => $this->db->fetch('SELECT 1 AS x FROM social_bookmarks WHERE post_id = ? AND user_id = ?', [$postId, $userId]) !== null,
        ];
    }

    /**
     * Sloupce komentáře pro výpis: uuid hlavního komentáře vlákna a jestli ho divák lajknul.
     * Dotaz musí mít aliasy c (komentář) a parent (LEFT JOIN rodiče) a první parametr id diváka.
     */
    private const COMMENT_COLUMNS = 'c.*, parent.uuid AS parent_uuid,
        EXISTS(SELECT 1 FROM social_comment_likes l WHERE l.comment_id = c.id AND l.user_id = ?) AS liked';

    /**
     * Komentáře i odpovědi, od nejstaršího. Odpověď pod skrytým komentářem uvidí jen autor toho komentáře.
     *
     * @return list<array<string, mixed>>
     */
    public function comments(int $postId, int $viewerId): array
    {
        return $this->db->fetchAll(
            'SELECT ' . self::COMMENT_COLUMNS . ' FROM social_comments c
             LEFT JOIN social_comments parent ON parent.id = c.parent_id
             WHERE c.post_id = ? AND (c.status = \'visible\' OR c.author_id = ?)
               AND (parent.id IS NULL OR parent.status = \'visible\' OR parent.author_id = ?)
             ORDER BY c.id ASC
             LIMIT 1000',
            [$viewerId, $postId, $viewerId, $viewerId]
        );
    }

    /** @return array<string, mixed>|null */
    public function comment(string $uuid, int $viewerId = 0): ?array
    {
        return $this->db->fetch(
            'SELECT ' . self::COMMENT_COLUMNS . ' FROM social_comments c
             LEFT JOIN social_comments parent ON parent.id = c.parent_id
             WHERE c.uuid = ?',
            [$viewerId, $uuid]
        );
    }

    /** Přidá komentář, s $parentId jako odpověď. Stejné uuid podruhé nic nepřidá. */
    public function addComment(int $postId, string $uuid, int $authorId, string $body, ?int $parentId = null, string $status = 'visible'): void
    {
        $this->db->transaction(function () use ($postId, $uuid, $authorId, $body, $parentId, $status): void {
            // Komentář čekající na Safety Shield má status hidden a stav PENDING.
            $added = $this->db->query(
                'INSERT IGNORE INTO social_comments (uuid, post_id, parent_id, author_id, body, status, moderation_state) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$uuid, $postId, $parentId, $authorId, $body, $status, $status === 'visible' ? 'APPROVED' : 'PENDING']
            )->rowCount();
            if ($added > 0) {
                $this->db->query('UPDATE social_posts SET comment_count = comment_count + 1 WHERE id = ?', [$postId]);
            }
        });
    }

    /** Nový text komentáře (úprava autorem). Stav moderace nastaví Safety Shield. */
    public function updateCommentBody(int $commentId, string $body): void
    {
        $this->db->query('UPDATE social_comments SET body = ? WHERE id = ?', [$body, $commentId]);
    }

    /** Smaže komentář i s odpověďmi pod ním a sníží počet komentářů u příspěvku. */
    public function deleteComment(int $commentId, int $postId): void
    {
        $this->db->transaction(function () use ($commentId, $postId): void {
            $replies = (int) $this->db->fetch('SELECT COUNT(*) AS n FROM social_comments WHERE parent_id = ?', [$commentId])['n'];
            $removed = $this->db->query('DELETE FROM social_comments WHERE id = ?', [$commentId])->rowCount();
            if ($removed > 0) {
                $this->db->query(
                    'UPDATE social_posts SET comment_count = GREATEST(comment_count, ?) - ? WHERE id = ?',
                    [$replies + 1, $replies + 1, $postId]
                );
            }
        });
    }

    /** Lajk komentáře (nebo jeho zrušení). Vrátí nový počet lajků. */
    public function likeComment(int $commentId, int $userId, bool $like): int
    {
        return (int) $this->db->transaction(function () use ($commentId, $userId, $like): int {
            $changed = $like
                ? $this->db->query('INSERT IGNORE INTO social_comment_likes (comment_id, user_id) VALUES (?, ?)', [$commentId, $userId])->rowCount()
                : $this->db->query('DELETE FROM social_comment_likes WHERE comment_id = ? AND user_id = ?', [$commentId, $userId])->rowCount();
            if ($changed > 0) {
                $this->db->query(
                    $like
                        ? 'UPDATE social_comments SET like_count = like_count + 1 WHERE id = ?'
                        : 'UPDATE social_comments SET like_count = GREATEST(like_count, 1) - 1 WHERE id = ?',
                    [$commentId]
                );
            }

            return (int) $this->db->fetch('SELECT like_count FROM social_comments WHERE id = ?', [$commentId])['like_count'];
        });
    }

    /**
     * Uloží nahlášení (jedno od hráče) a po třech obsah skryje.
     * Vrátí true, když se obsah právě skryl.
     */
    public function report(int $postId, ?int $commentId, int $reporterId, string $reason, string $note): bool
    {
        return (bool) $this->db->transaction(function () use ($postId, $commentId, $reporterId, $reason, $note): bool {
            $this->db->query(
                'INSERT IGNORE INTO social_reports (post_id, comment_id, target_comment, reporter_id, reason, note) VALUES (?, ?, ?, ?, ?, ?)',
                [$postId, $commentId, $commentId ?? 0, $reporterId, $reason, $note]
            );
            $count = (int) $this->db->fetch(
                'SELECT COUNT(*) AS n FROM social_reports WHERE post_id = ? AND target_comment = ?',
                [$postId, $commentId ?? 0]
            )['n'];
            if ($count < self::HIDE_AFTER_REPORTS) {
                return false;
            }
            $hidden = $commentId === null
                ? $this->db->query('UPDATE social_posts SET status = \'hidden\' WHERE id = ? AND status = \'visible\'', [$postId])->rowCount()
                : $this->db->query('UPDATE social_comments SET status = \'hidden\' WHERE id = ? AND status = \'visible\'', [$commentId])->rowCount();

            return $hidden > 0;
        });
    }
}
