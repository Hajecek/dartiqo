<?php

declare(strict_types=1);

namespace App\Safety\Adapters;

use App\Core\Database;
use App\Safety\ContentSnapshot;
use App\Safety\Quarantine;

/** Stories: pozadí (fotka, video i s náhledem) a texty ve vrstvách. Neschválenou Story vidí jen autor. */
final class StoryAdapter implements ContentAdapter
{
    private const TEXT_KEYS = ['text', 'name', 'tag', 'label', 'title', 'message'];

    public function __construct(private readonly Database $social)
    {
    }

    public function type(): string
    {
        return 'story';
    }

    public function snapshot(string $id, ?array $pendingPayload): ?ContentSnapshot
    {
        $row = $this->social->fetch('SELECT * FROM social_stories WHERE uuid = ?', [$id]);
        if ($row === null) {
            return null;
        }
        $texts = [];
        $layers = json_decode((string) $row['layers'], true);
        foreach (is_array($layers) ? $layers : [] as $i => $layer) {
            $data = is_array($layer['data'] ?? null) ? $layer['data'] : [];
            foreach (self::TEXT_KEYS as $key) {
                if (is_string($data[$key] ?? null) && trim($data[$key]) !== '') {
                    $texts[] = ['field' => 'layer_' . $i . '_' . $key, 'text' => $data[$key]];
                }
            }
        }
        $root = dirname(__DIR__, 3) . '/';
        $images = [];
        $videos = [];
        if ($row['background_kind'] === 'photo' && $row['media_path'] !== null) {
            $images[] = ['field' => 'background', 'path' => $root . $row['media_path']];
        }
        if ($row['background_kind'] === 'video' && $row['media_path'] !== null) {
            $videos[] = ['field' => 'background', 'path' => $root . $row['media_path']];
        }
        if ($row['poster_path'] !== null) {
            $images[] = ['field' => 'poster', 'path' => $root . $row['poster_path']];
        }

        return new ContentSnapshot('story', $id, (int) $row['author_id'], $texts, $images, $videos, ['audience' => (string) $row['audience']]);
    }

    public function apply(string $id, string $state, ?array $pendingPayload): void
    {
        $this->social->query('UPDATE social_stories SET moderation_state = ? WHERE uuid = ?', [$state, $id]);
    }

    public function describe(string $id, ?array $pendingPayload): array
    {
        $snapshot = $this->snapshot($id, null);

        return [
            'title' => 'Story',
            'text' => $snapshot === null ? '' : PostAdapter::preview($snapshot),
            'media' => $snapshot === null ? [] : [
                ...array_map(static fn (array $i): array => ['kind' => 'image', 'path' => $i['path']], $snapshot->images),
                ...array_map(static fn (array $v): array => ['kind' => 'video', 'path' => $v['path']], $snapshot->videos),
            ],
            'link' => null,
        ];
    }

    public function authorOf(string $id): ?int
    {
        $row = $this->social->fetch('SELECT author_id FROM social_stories WHERE uuid = ?', [$id]);

        return $row === null ? null : (int) $row['author_id'];
    }

    public function quarantine(string $id, ?array $pendingPayload): void
    {
        $row = $this->social->fetch('SELECT id, media_path, poster_path FROM social_stories WHERE uuid = ?', [$id]);
        if ($row === null) {
            return;
        }
        $root = dirname(__DIR__, 3) . '/';
        foreach (['media_path', 'poster_path'] as $col) {
            if ($row[$col] !== null) {
                Quarantine::lockAway($root . $row[$col]);
            }
        }
        $this->social->query('UPDATE social_stories SET media_path = NULL, poster_path = NULL WHERE id = ?', [(int) $row['id']]);
    }
}
