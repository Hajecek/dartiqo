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
use App\Social\SocialService;
use App\Social\Types\CreateContext;
use App\Safety\ModerationState;
use App\Safety\SafetyShield;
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
        // Safety Shield: zákaz publikování (strike, suspendace) se vynucuje na serveru.
        SafetyShield::instance()->assertCanPublish($authorId, 'story');

        // Vstupy, které nepotřebují soubory.
        $kind = $input['background'] ?? null;
        if (!is_string($kind) || !in_array($kind, ['photo', 'video', 'gradient'], true)) {
            throw new InvalidArgumentException('Neplatná Story.');
        }
        $gradient = null;
        if ($kind === 'gradient') {
            $gradient = $input['gradient'] ?? null;
            if (!is_string($gradient) || !StoryLayers::isBackground($gradient) || $mediaTmp !== null || $posterTmp !== null) {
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
            // Story je do schválení vidět jen autorovi.
            'moderation_state' => ModerationState::PENDING,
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
        SafetyShield::instance()->submit('story', $uuid, $authorId, 'create');
        $this->cleaner?->maybeRun();

        return $this->presentOne($authorId, (array) $this->stories->byUuid($uuid));
    }

    /**
     * Řada Stories nahoře ve feedu: já + kamarádi + sledovaní, bez skrytých autorů.
     *
     * @return array{authors: list<array{author: array<string, mixed>, stories: list<array<string, mixed>>, allSeen: bool, latestAt: string}>}
     */
    public function tray(int $viewerId): array
    {
        $this->cleaner?->maybeRun();
        $hidden = array_flip($this->people->hiddenAuthors($viewerId));
        $friends = $this->people->friendIds($viewerId);
        $friendSet = array_flip($friends);
        $candidates = [$viewerId => true];
        foreach ([...$friends, ...$this->repo->followingIds($viewerId)] as $id) {
            if (!isset($hidden[$id])) {
                $candidates[$id] = true;
            }
        }

        $rows = [];
        $hiddenStories = array_flip($this->blocks()->hiddenContent($viewerId, 'story'));
        foreach ($this->stories->activeByAuthors(array_keys($candidates), gmdate('Y-m-d H:i:s')) as $row) {
            $authorId = (int) $row['author_id'];
            if ($authorId !== $viewerId && (!self::approved($row) || isset($hiddenStories[(string) $row['uuid']]))) {
                continue; // neschválenou nebo skrytou Story vidí jen autor
            }
            if ($authorId === $viewerId || $row['audience'] === 'everyone' || isset($friendSet[$authorId])) {
                $rows[] = $row;
            }
        }
        if ($rows === []) {
            return ['authors' => []];
        }

        $authorIds = [];
        $mentionIds = [];
        $storyIds = [];
        foreach ($rows as $row) {
            $authorIds[(int) $row['author_id']] = true;
            $storyIds[] = (int) $row['id'];
            foreach (self::mentionIds($row) as $id) {
                $mentionIds[$id] = true;
            }
        }
        $people = $this->people->users([...array_keys($authorIds), ...array_keys($mentionIds)]);
        // Zmínka o neaktivním hráči se neukazuje (vrstva vypadne).
        $active = array_flip($this->people->activeAmong(array_keys($mentionIds)));
        foreach (array_keys($mentionIds) as $id) {
            if (!isset($active[$id]) && !isset($authorIds[$id])) {
                unset($people[$id]);
            }
        }
        $views = $this->stories->viewsOf($viewerId, $storyIds);

        $byAuthor = [];
        foreach ($rows as $row) {
            $authorId = (int) $row['author_id'];
            if (!isset($people[$authorId])) {
                continue; // autor už nejde načíst: celou položku vynecháme, ať tray nemá prázdného autora
            }
            $story = $this->present($viewerId, $row, $people, $views);
            if (!isset($byAuthor[$authorId])) {
                $byAuthor[$authorId] = ['author' => $people[$authorId], 'stories' => [], 'allSeen' => true, 'latestAt' => $story['createdAt'], 'mine' => $authorId === $viewerId];
            }
            $byAuthor[$authorId]['stories'][] = $story;
            $byAuthor[$authorId]['allSeen'] = $byAuthor[$authorId]['allSeen'] && $story['seen'];
            $byAuthor[$authorId]['latestAt'] = max($byAuthor[$authorId]['latestAt'], $story['createdAt']);
        }

        $authors = array_values($byAuthor);
        usort($authors, static fn (array $a, array $b): int => [(int) $b['mine'], (int) $a['allSeen'], $b['latestAt']] <=> [(int) $a['mine'], (int) $b['allSeen'], $a['latestAt']]);
        foreach ($authors as &$entry) {
            unset($entry['mine']);
        }
        unset($entry);

        return ['authors' => $authors];
    }

    /** Zobrazení Story; autorovo vlastní se nezapisuje. */
    public function view(int $viewerId, string $uuid): void
    {
        $row = $this->visible($viewerId, $uuid);
        if ((int) $row['author_id'] !== $viewerId) {
            $this->stories->markViewed((int) $row['id'], $viewerId);
        }
    }

    /** Reakce na Story (emoji ze sady) nebo její zrušení (null / prázdný řetězec). */
    public function react(int $viewerId, string $uuid, mixed $emoji): void
    {
        if ($emoji === '') {
            $emoji = null;
        }
        if ($emoji !== null && (!is_string($emoji) || !in_array($emoji, SocialService::EMOJIS, true))) {
            throw new InvalidArgumentException('Tuhle reakci použít nejde.');
        }
        $row = $this->visible($viewerId, $uuid);
        if ((int) $row['author_id'] === $viewerId) {
            throw new InvalidArgumentException('Na svoji Story reagovat nejde.');
        }
        $this->stories->react((int) $row['id'], $viewerId, $emoji);
    }

    /**
     * Kdo Story viděl a jak reagoval; jen autor.
     *
     * @return list<array{author: array<string, mixed>, viewedAt: string, reaction: ?string}>
     */
    public function viewers(int $viewerId, string $uuid): array
    {
        $row = $this->visible($viewerId, $uuid);
        if ((int) $row['author_id'] !== $viewerId) {
            throw new SocialNotFound('Story neexistuje.');
        }
        $views = $this->stories->viewers((int) $row['id']);
        $users = $this->people->users(array_column($views, 'user_id'));
        $out = [];
        foreach ($views as $v) {
            if (isset($users[$v['user_id']])) {
                $out[] = ['author' => $users[$v['user_id']], 'viewedAt' => self::iso($v['viewed_at']), 'reaction' => $v['reaction']];
            }
        }

        return $out;
    }

    /** Smazání Story autorem včetně souborů. */
    public function delete(int $viewerId, string $uuid): void
    {
        $row = SocialPayload::isUuid($uuid) ? $this->stories->activeByUuid($uuid, gmdate('Y-m-d H:i:s')) : null;
        if ($row === null || (int) $row['author_id'] !== $viewerId) {
            throw new SocialNotFound('Story neexistuje.');
        }
        $this->stories->delete((int) $row['id']);
        $this->media->delete($row['media_path'] === null ? null : (string) $row['media_path']);
        $this->media->delete($row['poster_path'] === null ? null : (string) $row['poster_path']);
    }

    /** @return array{0: string, 1: string}|null absolutní cesta a MIME; null u gradientu nebo bez posteru */
    public function mediaFile(int $viewerId, string $uuid, bool $poster): ?array
    {
        $row = $this->visible($viewerId, $uuid);
        $path = $row[$poster ? 'poster_path' : 'media_path'] ?? null;
        if ($path === null) {
            return null;
        }
        $absolute = $this->media->absolute((string) $path);
        if (!is_file($absolute)) {
            return null;
        }
        $mime = !$poster && $row['background_kind'] === 'video' ? $this->media->videoMime($absolute) : 'image/jpeg';

        return [$absolute, $mime];
    }

    /**
     * Aktivní Story, kterou divák smí vidět (autor není skrytý, sedí okruh); jinak SocialNotFound.
     *
     * @return array<string, mixed>
     */
    private function visible(int $viewerId, string $uuid): array
    {
        $row = SocialPayload::isUuid($uuid) ? $this->stories->activeByUuid($uuid, gmdate('Y-m-d H:i:s')) : null;
        if ($row !== null) {
            $authorId = (int) $row['author_id'];
            if ($authorId === $viewerId
                || (self::approved($row)
                    && !in_array((string) $row['uuid'], $this->blocks()->hiddenContent($viewerId, 'story'), true)
                    && !in_array($authorId, $this->people->hiddenAuthors($viewerId), true)
                    && ($row['audience'] === 'everyone' || in_array($authorId, $this->people->friendIds($viewerId), true)))) {
                return $row;
            }
        }

        throw new SocialNotFound('Story neexistuje.');
    }

    /**
     * @param array<string, mixed> $row
     * @return list<int>
     */
    private static function mentionIds(array $row): array
    {
        $ids = [];
        foreach (self::decodeLayers($row) as $layer) {
            if (($layer['type'] ?? null) === 'mention' && isset($layer['data']['userId'])) {
                $ids[] = (int) $layer['data']['userId'];
            }
        }

        return $ids;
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
        if (($existing['moderation_state'] ?? ModerationState::APPROVED) === ModerationState::PENDING && SafetyShield::instance()->latest('story', (string) $existing['uuid']) === null) {
            SafetyShield::instance()->submit('story', (string) $existing['uuid'], $authorId, 'create');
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

        $ids = array_values(array_unique($ids));
        $users = $this->people->users($ids);
        // Stejně jako v tray: zmínka o neaktivním hráči vypadne.
        $active = array_flip($this->people->activeAmong($ids));
        foreach ($ids as $id) {
            if ($id !== (int) $row['author_id'] && !isset($active[$id])) {
                unset($users[$id]);
            }
        }

        return $this->present($viewerId, $row, $users, $this->stories->viewsOf($viewerId, [(int) $row['id']]));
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
        $base = '/api/v1/social/stories/' . $row['uuid'];
        $out = [
            'id' => (string) $row['uuid'],
            'author' => $authorsById[(int) $row['author_id']] ?? new \stdClass(),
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
                'mediaUrl' => $row['media_path'] === null ? null : $base . '/media',
                'posterUrl' => $row['poster_path'] === null ? null : $base . '/media?poster=1',
            ],
            'layers' => StoryLayers::present(self::decodeLayers($row), $authorsById),
            'seen' => $mine || isset($views[$id]),
            'myReaction' => $views[$id]['reaction'] ?? null,
        ];
        if ($mine) {
            $out['viewCount'] = (int) $row['view_count'];
            $out['moderation'] = self::approved($row) ? null : SafetyShield::instance()->presentFor('story', (string) $row['uuid']);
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

    /** @param array<string, mixed> $row */
    private static function approved(array $row): bool
    {
        return ($row['moderation_state'] ?? ModerationState::APPROVED) === ModerationState::APPROVED;
    }

    private ?\App\Safety\Community\BlockService $blocks = null;

    private function blocks(): \App\Safety\Community\BlockService
    {
        return $this->blocks ??= new \App\Safety\Community\BlockService(social_db(), db());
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
