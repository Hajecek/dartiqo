<?php

declare(strict_types=1);

namespace App\Social;

use App\Core\Database;

/** Tabulky DB Dartiqo Social: příspěvky, lajky, komentáře a nahlášení. */
final class SocialRepository
{
    /** Po tolika nahlášeních od různých hráčů se příspěvek nebo komentář skryje. */
    public const HIDE_AFTER_REPORTS = 3;

    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $data */
    public function createPost(array $data): int
    {
        return $this->db->insert('social_posts', $data);
    }

    /** @return array<string, mixed>|null */
    public function post(string $uuid): ?array
    {
        return $this->db->fetch('SELECT * FROM social_posts WHERE uuid = :uuid', ['uuid' => $uuid]);
    }

    /** @return array<string, mixed>|null */
    public function postById(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM social_posts WHERE id = :id', ['id' => $id]);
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
     * @return list<array<string, mixed>>
     */
    public function feed(int $viewerId, ?array $onlyAuthors, array $exceptAuthors, ?int $before, int $limit, bool $withReposts = false, bool $bookmarksOnly = false): array
    {
        $where = ['(p.status = \'visible\' OR p.author_id = ?)'];
        // První tři ? patří do LEFT JOINů, další do WHERE.
        $params = [$viewerId, $viewerId, $viewerId, $viewerId];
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
        if ($exceptAuthors !== []) {
            $where[] = 'p.author_id NOT IN (' . implode(',', array_fill(0, count($exceptAuthors), '?')) . ')';
            array_push($params, ...$exceptAuthors);
        }
        if ($before !== null) {
            $where[] = 'p.id < ?';
            $params[] = $before;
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

    /** @return list<array<string, mixed>> od nejstaršího */
    public function comments(int $postId, int $viewerId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM social_comments
             WHERE post_id = ? AND (status = \'visible\' OR author_id = ?)
             ORDER BY id ASC
             LIMIT 500',
            [$postId, $viewerId]
        );
    }

    /** @return array<string, mixed>|null */
    public function comment(string $uuid): ?array
    {
        return $this->db->fetch('SELECT * FROM social_comments WHERE uuid = :uuid', ['uuid' => $uuid]);
    }

    /** Přidá komentář. Stejné uuid podruhé nic nepřidá. */
    public function addComment(int $postId, string $uuid, int $authorId, string $body): void
    {
        $this->db->transaction(function () use ($postId, $uuid, $authorId, $body): void {
            $added = $this->db->query(
                'INSERT IGNORE INTO social_comments (uuid, post_id, author_id, body) VALUES (?, ?, ?, ?)',
                [$uuid, $postId, $authorId, $body]
            )->rowCount();
            if ($added > 0) {
                $this->db->query('UPDATE social_posts SET comment_count = comment_count + 1 WHERE id = ?', [$postId]);
            }
        });
    }

    public function deleteComment(int $commentId, int $postId): void
    {
        $this->db->transaction(function () use ($commentId, $postId): void {
            $removed = $this->db->query('DELETE FROM social_comments WHERE id = ?', [$commentId])->rowCount();
            if ($removed > 0) {
                $this->db->query('UPDATE social_posts SET comment_count = GREATEST(comment_count, 1) - 1 WHERE id = ?', [$postId]);
            }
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
