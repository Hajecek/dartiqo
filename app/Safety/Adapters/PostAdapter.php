<?php

declare(strict_types=1);

namespace App\Safety\Adapters;

use App\Core\Database;
use App\Safety\ContentSnapshot;
use App\Safety\ModerationState;
use App\Safety\Quarantine;
use App\Services\MomentStorage;
use App\Social\SocialPhotoStorage;

/**
 * Příspěvky Social (všechny druhy: text, foto, video, Moment, ankety, kvízy, výzvy, hledání soupeře).
 * Kontroluje se text, lokalita, možnosti ankety, vysvětlení kvízu, popis výzvy, fotky, videa a Moments.
 * Neschválený příspěvek má status hidden: vidí ho jen autor (feed, detail i soubory).
 */
final class PostAdapter implements ContentAdapter
{
    public function __construct(private readonly Database $social, private readonly Database $main)
    {
    }

    public function type(): string
    {
        return 'post';
    }

    public function snapshot(string $id, ?array $pendingPayload): ?ContentSnapshot
    {
        $post = $this->social->fetch('SELECT * FROM social_posts WHERE uuid = ?', [$id]);
        if ($post === null) {
            return null;
        }
        $postId = (int) $post['id'];
        $texts = [['field' => 'body', 'text' => (string) $post['body']]];
        if (($post['location_name'] ?? null) !== null) {
            $texts[] = ['field' => 'location', 'text' => (string) $post['location_name']];
        }
        foreach ($this->social->fetchAll('SELECT position, label FROM social_poll_options WHERE post_id = ? ORDER BY position', [$postId]) as $option) {
            $texts[] = ['field' => 'poll_option_' . $option['position'], 'text' => (string) $option['label']];
        }
        $poll = $this->social->fetch('SELECT explanation FROM social_polls WHERE post_id = ?', [$postId]);
        if (($poll['explanation'] ?? null) !== null) {
            $texts[] = ['field' => 'quiz_explanation', 'text' => (string) $poll['explanation']];
        }
        $challenge = $this->social->fetch('SELECT description FROM social_challenges WHERE post_id = ?', [$postId]);
        if (($challenge['description'] ?? null) !== null) {
            $texts[] = ['field' => 'challenge_description', 'text' => (string) $challenge['description']];
        }

        $root = dirname(__DIR__, 3) . '/';
        $images = [];
        $videos = [];
        if (($post['photo_path'] ?? null) !== null) {
            $images[] = ['field' => 'photo', 'path' => $root . $post['photo_path']];
        }
        foreach ($this->social->fetchAll('SELECT * FROM social_post_media WHERE post_id = ? ORDER BY position', [$postId]) as $m) {
            if ($m['type'] === 'photo' && $m['path'] !== null) {
                $images[] = ['field' => 'media_' . $m['position'], 'path' => $root . $m['path']];
            } elseif ($m['type'] === 'video' && $m['path'] !== null) {
                $videos[] = ['field' => 'media_' . $m['position'], 'path' => $root . $m['path']];
                if ($m['thumb_path'] !== null) {
                    $images[] = ['field' => 'poster_' . $m['position'], 'path' => $root . $m['thumb_path']];
                }
            } elseif ($m['type'] === 'moment' && $m['moment_client_id'] !== null) {
                $this->addMoment((int) $post['author_id'], (string) $m['moment_client_id'], 'moment_' . $m['position'], $images, $videos);
            }
        }
        if (($post['moment_client_id'] ?? null) !== null) {
            $this->addMoment((int) $post['author_id'], (string) $post['moment_client_id'], 'moment', $images, $videos);
        }

        return new ContentSnapshot('post', $id, (int) $post['author_id'], $texts, $images, $videos, [
            'kind' => (string) $post['kind'],
            'audience' => (string) ($post['audience'] ?? 'everyone'),
        ]);
    }

    public function apply(string $id, string $state, ?array $pendingPayload): void
    {
        $status = ModerationState::isPublic($state) ? 'visible' : 'hidden';
        $this->social->query('UPDATE social_posts SET moderation_state = ?, status = ? WHERE uuid = ?', [$state, $status, $id]);
        // Zveřejněný příspěvek: push zmíněným hráčům, jen jednou.
        if ($status === 'visible') {
            \App\Social\SocialPush::make()->postPublished($id);
        }
    }

    public function describe(string $id, ?array $pendingPayload): array
    {
        $snapshot = $this->snapshot($id, null);
        $post = $this->social->fetch('SELECT kind FROM social_posts WHERE uuid = ?', [$id]);

        return [
            'title' => 'Post · ' . (string) ($post['kind'] ?? 'smazaný'),
            'text' => $snapshot === null ? '' : self::preview($snapshot),
            'media' => $snapshot === null ? [] : [
                ...array_map(static fn (array $i): array => ['kind' => 'image', 'path' => $i['path']], $snapshot->images),
                ...array_map(static fn (array $v): array => ['kind' => 'video', 'path' => $v['path']], $snapshot->videos),
            ],
            'link' => null,
        ];
    }

    public function authorOf(string $id): ?int
    {
        $row = $this->social->fetch('SELECT author_id FROM social_posts WHERE uuid = ?', [$id]);

        return $row === null ? null : (int) $row['author_id'];
    }

    public function quarantine(string $id, ?array $pendingPayload): void
    {
        $post = $this->social->fetch('SELECT id, photo_path FROM social_posts WHERE uuid = ?', [$id]);
        if ($post === null) {
            return;
        }
        $root = dirname(__DIR__, 3) . '/';
        if ($post['photo_path'] !== null) {
            Quarantine::lockAway($root . $post['photo_path']);
            $this->social->query('UPDATE social_posts SET photo_path = NULL WHERE id = ?', [(int) $post['id']]);
        }
        foreach ($this->social->fetchAll('SELECT id, path, thumb_path FROM social_post_media WHERE post_id = ?', [(int) $post['id']]) as $m) {
            foreach (['path', 'thumb_path'] as $col) {
                if ($m[$col] !== null && str_starts_with((string) $m[$col], SocialPhotoStorage::DIR . '/')) {
                    Quarantine::lockAway($root . $m[$col]);
                }
            }
            $this->social->query('UPDATE social_post_media SET path = NULL, thumb_path = NULL WHERE id = ?', [(int) $m['id']]);
        }
    }

    public static function preview(ContentSnapshot $snapshot): string
    {
        return mb_substr(implode("\n", array_map(static fn (array $t): string => ($t['field'] === 'body' ? '' : '[' . $t['field'] . '] ') . $t['text'], array_filter($snapshot->texts, static fn (array $t): bool => $t['text'] !== ''))), 0, 2000);
    }

    /**
     * @param list<array{field: string, path: string}> $images
     * @param list<array{field: string, path: string}> $videos
     */
    private function addMoment(int $authorId, string $clientId, string $field, array &$images, array &$videos): void
    {
        $moment = $this->main->fetch('SELECT video_path, thumbnail_path FROM moments WHERE user_id = ? AND client_id = ?', [$authorId, $clientId]);
        if ($moment === null) {
            return;
        }
        $storage = new MomentStorage();
        if ($moment['video_path'] !== null) {
            $videos[] = ['field' => $field, 'path' => $storage->absolute((string) $moment['video_path'])];
        }
        if ($moment['thumbnail_path'] !== null) {
            $images[] = ['field' => $field . '_thumb', 'path' => $storage->absolute((string) $moment['thumbnail_path'])];
        }
    }
}
