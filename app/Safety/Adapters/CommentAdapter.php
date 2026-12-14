<?php

declare(strict_types=1);

namespace App\Safety\Adapters;

use App\Core\Database;
use App\Safety\ContentSnapshot;
use App\Safety\ModerationState;

/** Komentáře a odpovědi (jedna úroveň vlákna). Neschválený komentář vidí jen jeho autor. */
final class CommentAdapter implements ContentAdapter
{
    public function __construct(private readonly Database $social)
    {
    }

    public function type(): string
    {
        return 'comment';
    }

    public function snapshot(string $id, ?array $pendingPayload): ?ContentSnapshot
    {
        $row = $this->social->fetch('SELECT author_id, body, parent_id FROM social_comments WHERE uuid = ?', [$id]);
        if ($row === null) {
            return null;
        }

        return new ContentSnapshot('comment', $id, (int) $row['author_id'], [['field' => 'body', 'text' => (string) $row['body']]], [], [], [
            'reply' => $row['parent_id'] !== null,
        ]);
    }

    public function apply(string $id, string $state, ?array $pendingPayload): void
    {
        $status = ModerationState::isPublic($state) ? 'visible' : 'hidden';
        $this->social->query('UPDATE social_comments SET moderation_state = ?, status = ? WHERE uuid = ?', [$state, $status, $id]);
        // Zveřejněný komentář: push autorovi příspěvku (u odpovědi autorovi komentáře), jen jednou.
        if ($status === 'visible') {
            \App\Social\SocialPush::make()->commentPublished($id);
        }
    }

    public function describe(string $id, ?array $pendingPayload): array
    {
        $row = $this->social->fetch(
            'SELECT c.body, c.parent_id, p.uuid AS post_uuid FROM social_comments c JOIN social_posts p ON p.id = c.post_id WHERE c.uuid = ?',
            [$id]
        );

        return [
            'title' => $row !== null && $row['parent_id'] !== null ? 'Reply' : 'Comment',
            'text' => mb_substr((string) ($row['body'] ?? ''), 0, 2000),
            'media' => [],
            'link' => null,
        ];
    }

    public function authorOf(string $id): ?int
    {
        $row = $this->social->fetch('SELECT author_id FROM social_comments WHERE uuid = ?', [$id]);

        return $row === null ? null : (int) $row['author_id'];
    }

    public function quarantine(string $id, ?array $pendingPayload): void
    {
    }
}
