<?php

declare(strict_types=1);

namespace App\Social\Stories;

use App\Social\SocialCareerAchievements;
use App\Social\SocialMediaStorage;
use App\Social\SocialNotFound;
use App\Social\SocialPayload;
use App\Social\SocialPeople;
use App\Social\SocialPhotoStorage;
use App\Social\SocialQuotaExceeded;
use App\Social\SocialRepository;
use App\Social\Types\CreateContext;
use InvalidArgumentException;

/** Stories: 24hodinové příběhy (pozadí fotka/video/přechod + vrstvy). */
final class StoryService
{
    public const LIFETIME = 86400;
    public const MAX_ACTIVE = 30;
    public const MAX_VIDEO_MS = 15000;

    private readonly SocialMediaStorage $media;

    public function __construct(
        private readonly StoryRepository $stories,
        private readonly SocialRepository $repo,
        private readonly SocialPeople $people,
        private readonly SocialPhotoStorage $photos,
        ?SocialMediaStorage $media = null,
        private readonly ?SocialCareerAchievements $career = null,
        private readonly ?StoryCleaner $cleaner = null,
    ) {
        $this->media = $media ?? new SocialMediaStorage($photos);
    }

    /**
     * Nová Story. Stejné uuid podruhé vrátí už uloženou Story.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(int $authorId, string $uuid, array $input, ?string $mediaTmp, ?string $posterTmp): array
    {
        if (!SocialPayload::isUuid($uuid)) {
            throw new InvalidArgumentException('Neplatné id Story.');
        }
        $existing = $this->stories->byUuid($uuid);
        if ($existing !== null) {
            return $this->existing($authorId, $existing);
        }

        // Vstupy, které nepotřebují soubory.
        $kind = $input['background'] ?? null;
        if (!is_string($kind) || !in_array($kind, ['photo', 'video', 'gradient'], true)) {
            throw new InvalidArgumentException('Neplatná Story.');
        }
        $gradient = null;
        if ($kind === 'gradient') {
            $gradient = $input['gradient'] ?? null;
            if (!is_string($gradient) || !in_array($gradient, StoryLayers::GRADIENTS, true) || $mediaTmp !== null || $posterTmp !== null) {
                throw new InvalidArgumentException('Neplatná Story.');
            }
        } elseif ($mediaTmp === null) {
            throw new InvalidArgumentException('Neplatná Story.');
        }
        $durationMs = null;
        $width = null;
        $height = null;
        if ($kind === 'video') {
            $durationMs = self::int($input['durationMs'] ?? null);
            if ($durationMs === null || $durationMs < 1 || $durationMs > self::MAX_VIDEO_MS) {
                throw new InvalidArgumentException('Video ve Story může mít nejvýš 15 sekund.');
            }
            $width = self::int($input['width'] ?? null);
            $height = self::int($input['height'] ?? null);
            if ($posterTmp === null || $width === null || $height === null || $width < 1 || $height < 1 || $width > 10000 || $height > 10000) {
                throw new InvalidArgumentException('Neplatná Story.');
            }
        }
        $audience = $input['audience'] ?? null;
        if ($audience === null || $audience === '') {
            $audience = $this->repo->settings($authorId)['audience'];
            $audience = $audience === 'me' ? 'friends' : $audience;
        }
        if (!is_string($audience) || !in_array($audience, ['everyone', 'friends'], true)) {
            throw new InvalidArgumentException('Neplatná viditelnost.');
        }

        $now = time();
        $nowSql = gmdate('Y-m-d H:i:s', $now);
        if ($this->stories->activeCount($authorId, $nowSql) >= self::MAX_ACTIVE) {
            throw new SocialQuotaExceeded('Najednou můžeš mít nejvýš ' . self::MAX_ACTIVE . ' Stories.');
        }
        $incoming = 0;
        foreach ([$mediaTmp, $posterTmp] as $tmp) {
            if ($tmp !== null) {
                $incoming += max(0, (int) @filesize($tmp));
            }
        }
        if ($incoming > SocialPayload::MAX_TOTAL_MEDIA_BYTES) {
            throw new InvalidArgumentException(SocialPayload::TOO_LARGE_MESSAGE);
        }
        if ($incoming > 0) {
            $since = gmdate('Y-m-d H:i:s', $now - 86400);
            if ($this->repo->mediaBytesByAuthorSince($authorId, $since) + $this->stories->bytesSince($authorId, $since) + $incoming > SocialPayload::DAILY_MEDIA_BYTES) {
                throw new SocialQuotaExceeded(SocialPayload::DAILY_LIMIT_MESSAGE);
            }
        }

        $ctx = new CreateContext($this->repo, $this->people, $this->photos, $this->media, $authorId, $uuid, null, [], [], $this->career);
        $row = [
            'uuid' => $uuid,
            'author_id' => $authorId,
            'background_kind' => $kind,
            'media_path' => null,
            'poster_path' => null,
            'width' => $width,
            'height' => $height,
            'duration_ms' => $durationMs,
            'gradient' => $gradient,
            'audience' => $audience,
            'bytes' => 0,
            'created_at' => $nowSql,
            'expires_at' => gmdate('Y-m-d H:i:s', $now + self::LIFETIME),
        ];

        // Soubory se ukládají před vložením; při jakékoli chybě se smažou soubory tohoto pokusu.
        try {
            if ($kind === 'photo') {
                $photo = $this->media->photo($authorId, $uuid, 0, (string) $mediaTmp);
                $ctx->stored[] = $photo['path'];
                $row['media_path'] = $photo['path'];
                $row['width'] = $photo['width'];
                $row['height'] = $photo['height'];
            } elseif ($kind === 'video') {
                $row['media_path'] = $this->media->video($authorId, $uuid, 0, (string) $mediaTmp);
                $ctx->stored[] = $row['media_path'];
                $row['poster_path'] = $this->media->poster($authorId, $uuid, 0, (string) $posterTmp);
                $ctx->stored[] = $row['poster_path'];
            }
            $bytes = 0;
            foreach ($ctx->stored as $path) {
                $bytes += max(0, (int) @filesize($this->media->absolute($path)));
            }
            $row['bytes'] = $bytes;
            $row['layers'] = json_encode(StoryLayers::validate($input['layers'] ?? '[]', $authorId, $this->people, $ctx), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $this->stories->create($row);
        } catch (\Throwable $e) {
            foreach ($ctx->stored as $path) {
                $this->media->delete($path);
            }
            // Souběžný pokus se stejným uuid byl rychlejší: vrátí se jeho Story.
            $existing = $e instanceof \PDOException && (string) $e->getCode() === '23000' ? $this->stories->byUuid($uuid) : null;
            if ($existing !== null) {
                return $this->existing($authorId, $existing);
            }
            throw $e;
        }
        $this->cleaner?->maybeRun();

        return $this->presentOne($authorId, (array) $this->stories->byUuid($uuid));
    }

    /**
     * Story s tímto uuid už je uložená (opakovaný pokus): vrátí ji, pokud je autorova a nevypršela.
     *
     * @param array<string, mixed> $existing
     * @return array<string, mixed>
     */
    private function existing(int $authorId, array $existing): array
    {
        if ((int) $existing['author_id'] !== $authorId) {
            throw new InvalidArgumentException('Tohle id Story už je obsazené.');
        }
        if ((string) $existing['expires_at'] <= gmdate('Y-m-d H:i:s')) {
            throw new SocialNotFound('Story už vypršela.');
        }

        return $this->presentOne($authorId, $existing);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function presentOne(int $viewerId, array $row): array
    {
        $ids = [(int) $row['author_id']];
        foreach (self::decodeLayers($row) as $layer) {
            if (($layer['type'] ?? null) === 'mention' && isset($layer['data']['userId'])) {
                $ids[] = (int) $layer['data']['userId'];
            }
        }

        return $this->present(
            $viewerId,
            $row,
            $this->people->users(array_values(array_unique($ids))),
            $this->stories->viewsOf($viewerId, [(int) $row['id']])
        );
    }

    /**
     * @param array<string, mixed> $row řádek social_stories
     * @param array<int, array<string, mixed>> $authorsById výstup SocialPeople::users
     * @param array<int, array{reaction: ?string}> $views výstup StoryRepository::viewsOf
     * @return array<string, mixed>
     */
    private function present(int $viewerId, array $row, array $authorsById, array $views): array
    {
        $id = (int) $row['id'];
        $mine = (int) $row['author_id'] === $viewerId;
        $out = [
            'id' => (string) $row['uuid'],
            'author' => $authorsById[(int) $row['author_id']] ?? [],
            'mine' => $mine,
            'createdAt' => self::iso((string) $row['created_at']),
            'expiresAt' => self::iso((string) $row['expires_at']),
            'audience' => (string) $row['audience'],
            'background' => [
                'kind' => (string) $row['background_kind'],
                'gradient' => $row['gradient'] === null ? null : (string) $row['gradient'],
                'width' => $row['width'] === null ? null : (int) $row['width'],
                'height' => $row['height'] === null ? null : (int) $row['height'],
                'durationMs' => $row['duration_ms'] === null ? null : (int) $row['duration_ms'],
                'hasPoster' => $row['poster_path'] !== null,
            ],
            'layers' => StoryLayers::present(self::decodeLayers($row), $authorsById),
            'seen' => $mine || isset($views[$id]),
            'myReaction' => $views[$id]['reaction'] ?? null,
        ];
        if ($mine) {
            $out['viewCount'] = (int) $row['view_count'];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return list<array<string, mixed>>
     */
    private static function decodeLayers(array $row): array
    {
        $layers = json_decode((string) ($row['layers'] ?? '[]'), true);

        return is_array($layers) ? array_values($layers) : [];
    }

    private static function int(mixed $v): ?int
    {
        if (is_int($v)) {
            return $v;
        }

        return is_string($v) && preg_match('/^\d{1,9}$/', $v) === 1 ? (int) $v : null;
    }

    private static function iso(string $utc): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($utc . ' UTC'));
    }
}
