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
    public function feed(int $viewerId, ?array $onlyAuthors, array $exceptAuthors, ?int $before, int $limit): array
    {
        $where = ['(p.status = \'visible\' OR p.author_id = ?)'];
        // První ? patří do LEFT JOIN, druhý do WHERE.
        $params = [$viewerId, $viewerId];
        if ($onlyAuthors !== null) {
            if ($onlyAuthors === []) {
                return [];
            }
            $where[] = 'p.author_id IN (' . implode(',', array_fill(0, count($onlyAuthors), '?')) . ')';
            array_push($params, ...$onlyAuthors);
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
            'SELECT p.*, (l.user_id IS NOT NULL) AS liked
             FROM social_posts p
             LEFT JOIN social_likes l ON l.post_id = p.id AND l.user_id = ?
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY p.id DESC
             LIMIT ' . max(1, min(50, $limit)),
            $params
        );
    }

    public function liked(int $postId, int $userId): bool
    {
        return $this->db->fetch(
            'SELECT 1 AS x FROM social_likes WHERE post_id = :p AND user_id = :u',
            ['p' => $postId, 'u' => $userId]
        ) !== null;
    }

    public function deletePost(int $postId): void
    {
        $this->db->query('DELETE FROM social_posts WHERE id = :id', ['id' => $postId]);
    }

    /** Lajk nebo jeho zrušení. Vrátí nový počet lajků. */
    public function setLike(int $postId, int $userId, bool $like): int
    {
        return (int) $this->db->transaction(function () use ($postId, $userId, $like): int {
            $changed = $like
                ? $this->db->query('INSERT IGNORE INTO social_likes (post_id, user_id) VALUES (?, ?)', [$postId, $userId])->rowCount()
                : $this->db->query('DELETE FROM social_likes WHERE post_id = ? AND user_id = ?', [$postId, $userId])->rowCount();
            if ($changed > 0) {
                $this->db->query(
                    $like
                        ? 'UPDATE social_posts SET like_count = like_count + 1 WHERE id = ?'
                        : 'UPDATE social_posts SET like_count = GREATEST(like_count, 1) - 1 WHERE id = ?',
                    [$postId]
                );
            }

            return (int) $this->db->fetch('SELECT like_count FROM social_posts WHERE id = ?', [$postId])['like_count'];
        });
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
