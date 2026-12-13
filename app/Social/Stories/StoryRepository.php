<?php

declare(strict_types=1);

namespace App\Social\Stories;

use App\Core\Database;

/** Tabulky DB Dartiqo Social pro Stories: social_stories, social_story_views, social_maintenance. */
final class StoryRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $row */
    public function create(array $row): int
    {
        return $this->db->insert('social_stories', $row);
    }

    /** Včetně prošlých (idempotence opakovaného odeslání). */
    public function byUuid(string $uuid): ?array
    {
        return $this->db->fetch('SELECT * FROM social_stories WHERE uuid = ?', [$uuid]);
    }

    public function activeByUuid(string $uuid, string $now): ?array
    {
        return $this->db->fetch('SELECT * FROM social_stories WHERE uuid = ? AND expires_at > ?', [$uuid, $now]);
    }

    /**
     * @param list<int> $authorIds
     * @return list<array<string, mixed>>
     */
    public function activeByAuthors(array $authorIds, string $now): array
    {
        if ($authorIds === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($authorIds), '?'));

        return $this->db->fetchAll(
            "SELECT * FROM social_stories WHERE author_id IN ({$marks}) AND expires_at > ? ORDER BY created_at ASC, id ASC",
            [...array_map('intval', array_values($authorIds)), $now]
        );
    }

    public function activeCount(int $authorId, string $now): int
    {
        return (int) $this->db->query(
            'SELECT COUNT(*) FROM social_stories WHERE author_id = ? AND expires_at > ?',
            [$authorId, $now]
        )->fetchColumn();
    }

    /** Součet bytů existujících Stories vytvořených od $since. */
    public function bytesSince(int $authorId, string $since): int
    {
        return (int) $this->db->query(
            'SELECT COALESCE(SUM(bytes), 0) FROM social_stories WHERE author_id = ? AND created_at >= ?',
            [$authorId, $since]
        )->fetchColumn();
    }

    /** True, když vzniklo první zobrazení tímto divákem. */
    public function markViewed(int $storyId, int $viewerId): bool
    {
        $created = $this->db->query(
            'INSERT IGNORE INTO social_story_views (story_id, viewer_id, viewed_at) VALUES (?, ?, ?)',
            [$storyId, $viewerId, gmdate('Y-m-d H:i:s')]
        )->rowCount() === 1;
        if ($created) {
            $this->bumpViewCount($storyId);
        }

        return $created;
    }

    /** Upsert zobrazení s reakcí; nový řádek taky zvýší view_count. */
    public function react(int $storyId, int $viewerId, ?string $emoji): void
    {
        $this->markViewed($storyId, $viewerId);
        $this->db->query(
            'UPDATE social_story_views SET reaction = ? WHERE story_id = ? AND viewer_id = ?',
            [$emoji, $storyId, $viewerId]
        );
    }

    /**
     * @param list<int> $storyIds
     * @return array<int, array{reaction: ?string}>
     */
    public function viewsOf(int $viewerId, array $storyIds): array
    {
        if ($storyIds === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($storyIds), '?'));
        $out = [];
        foreach ($this->db->fetchAll(
            "SELECT story_id, reaction FROM social_story_views WHERE viewer_id = ? AND story_id IN ({$marks})",
            [$viewerId, ...array_map('intval', array_values($storyIds))]
        ) as $row) {
            $out[(int) $row['story_id']] = ['reaction' => $row['reaction'] === null ? null : (string) $row['reaction']];
        }

        return $out;
    }

    /** @return list<array{user_id: int, viewed_at: string, reaction: ?string}> */
    public function viewers(int $storyId, int $limit = 500): array
    {
        $rows = $this->db->fetchAll(
            'SELECT viewer_id, viewed_at, reaction FROM social_story_views WHERE story_id = ? ORDER BY viewed_at DESC, viewer_id DESC LIMIT ' . max(1, $limit),
            [$storyId]
        );

        return array_map(static fn (array $r): array => [
            'user_id' => (int) $r['viewer_id'],
            'viewed_at' => (string) $r['viewed_at'],
            'reaction' => $r['reaction'] === null ? null : (string) $r['reaction'],
        ], $rows);
    }

    /** Smaže Story; zobrazení zmizí kaskádou. */
    public function delete(int $storyId): void
    {
        $this->db->query('DELETE FROM social_stories WHERE id = ?', [$storyId]);
    }

    /** @return list<array<string, mixed>> */
    public function expired(string $now, int $limit, int $afterId = 0): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM social_stories WHERE expires_at <= ? AND id > ? ORDER BY id ASC LIMIT ' . max(1, $limit),
            [$now, $afterId]
        );
    }

    /** Atomicky si vezme úklid, pokud poslední běh byl před víc než $everySeconds. */
    public function claimCleanup(string $now, int $everySeconds): bool
    {
        $threshold = gmdate('Y-m-d H:i:s', strtotime($now . ' UTC') - $everySeconds);

        return $this->db->query(
            "UPDATE social_maintenance SET ran_at = ? WHERE name = 'stories_cleanup' AND ran_at <= ?",
            [$now, $threshold]
        )->rowCount() === 1;
    }

    private function bumpViewCount(int $storyId): void
    {
        $this->db->query('UPDATE social_stories SET view_count = view_count + 1 WHERE id = ?', [$storyId]);
    }
}
