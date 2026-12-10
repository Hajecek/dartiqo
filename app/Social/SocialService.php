<?php

declare(strict_types=1);

namespace App\Social;

use App\Repositories\MomentRepository;
use InvalidArgumentException;

/**
 * Dartiqo Social: feed, příspěvky, lajky, komentáře a nahlášení.
 * Výjimky InvalidArgumentException nesou hlášku pro hráče; SocialNotFound znamená 404.
 */
final class SocialService
{
    public const PAGE = 20;
    /** Nejvýše tolik příspěvků za hodinu od jednoho hráče. */
    public const POSTS_PER_HOUR = 30;

    public function __construct(
        private readonly SocialRepository $repo,
        private readonly SocialPeople $people,
        private readonly SocialPhotoStorage $photos,
    ) {
    }

    /**
     * @param 'all'|'friends' $scope
     * @return array{posts: list<array<string, mixed>>, nextCursor: ?int}
     */
    public function feed(int $viewerId, string $scope, ?int $before): array
    {
        $only = $scope === 'friends' ? [...$this->people->friendIds($viewerId), $viewerId] : null;

        return $this->page($viewerId, $this->repo->feed($viewerId, $only, $this->people->hiddenAuthors($viewerId), $before, self::PAGE));
    }

    /** @return array{posts: list<array<string, mixed>>, nextCursor: ?int, author: array<string, mixed>} */
    public function authorFeed(int $viewerId, string $publicId, ?int $before): array
    {
        $author = $this->people->userByPublicId($publicId);
        if ($author === null || $author['status'] !== 'active') {
            throw new SocialNotFound('Hráč neexistuje.');
        }
        $authorId = (int) $author['id'];
        $rows = $this->people->canSee($viewerId, $authorId)
            ? $this->repo->feed($viewerId, [$authorId], [], $before, self::PAGE)
            : [];

        return $this->page($viewerId, $rows) + [
            'author' => $this->people->users([$authorId])[$authorId] ?? [],
            'private' => !$this->people->canSee($viewerId, $authorId),
        ];
    }

    /**
     * Nový příspěvek. Stejné uuid podruhé vrátí už uložený příspěvek.
     *
     * @param array<string, mixed> $input
     * @param ?string $photoTmp nahraná fotka (u druhu photo povinná)
     * @return array<string, mixed>
     */
    public function create(int $authorId, string $uuid, array $input, ?string $photoTmp): array
    {
        $existing = $this->repo->post($uuid);
        if ($existing !== null) {
            if ((int) $existing['author_id'] !== $authorId) {
                throw new InvalidArgumentException('Tohle id příspěvku už je obsazené.');
            }

            return $this->single($authorId, $existing);
        }
        $data = SocialPayload::post($input);
        if ($this->repo->postsByAuthorSince($authorId, gmdate('Y-m-d H:i:s', time() - 3600)) >= self::POSTS_PER_HOUR) {
            throw new InvalidArgumentException('Za poslední hodinu jsi přidal hodně příspěvků. Zkus to za chvíli.');
        }

        $row = [
            'uuid' => $uuid,
            'author_id' => $authorId,
            'kind' => $data['kind'],
            'body' => $data['body'],
        ];
        if ($data['kind'] === 'moment') {
            $moment = $this->people->moment($authorId, (string) $data['moment_id']);
            if ($moment === null) {
                throw new InvalidArgumentException('Moment na serveru není. Nech ho nejdřív uložit.');
            }
            $row['moment_client_id'] = $moment['client_id'];
            $row['moment_snapshot'] = json_encode(MomentRepository::present($moment), JSON_UNESCAPED_UNICODE);
        }
        if ($data['kind'] === 'match') {
            $row['match_snapshot'] = json_encode($data['match'], JSON_UNESCAPED_UNICODE);
        }
        if ($data['kind'] === 'photo') {
            if ($photoTmp === null) {
                throw new InvalidArgumentException('Chybí fotka.');
            }
            $photo = $this->photos->store($authorId, $uuid, $photoTmp);
            $row['photo_path'] = $photo['path'];
            $row['photo_width'] = $photo['width'];
            $row['photo_height'] = $photo['height'];
        }

        try {
            $this->repo->createPost($row);
        } catch (\Throwable $e) {
            $this->photos->delete($row['photo_path'] ?? null);
            throw $e;
        }

        return $this->single($authorId, (array) $this->repo->post($uuid));
    }

    /** @return array<string, mixed> */
    public function show(int $viewerId, string $uuid): array
    {
        return $this->single($viewerId, $this->visiblePost($viewerId, $uuid));
    }

    public function delete(int $viewerId, string $uuid): void
    {
        $post = $this->repo->post($uuid);
        if ($post === null) {
            return;
        }
        if ((int) $post['author_id'] !== $viewerId) {
            throw new InvalidArgumentException('Smazat můžeš jen svůj příspěvek.');
        }
        $this->repo->deletePost((int) $post['id']);
        $this->photos->delete($post['photo_path']);
    }

    /** @return array{likes: int, liked: bool} */
    public function like(int $viewerId, string $uuid, bool $like): array
    {
        $post = $this->visiblePost($viewerId, $uuid);

        return ['likes' => $this->repo->setLike((int) $post['id'], $viewerId, $like), 'liked' => $like];
    }

    /** @return list<array<string, mixed>> */
    public function comments(int $viewerId, string $uuid): array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        $rows = $this->repo->comments((int) $post['id'], $viewerId);
        $authors = $this->people->users(array_map(static fn (array $r): int => (int) $r['author_id'], $rows));

        return array_map(fn (array $r): array => $this->presentComment($viewerId, $post, $r, $authors), $rows);
    }

    /** @return array<string, mixed> přidaný komentář */
    public function comment(int $viewerId, string $postUuid, string $commentUuid, mixed $body): array
    {
        $post = $this->visiblePost($viewerId, $postUuid);
        $text = SocialPayload::comment($body);
        $existing = $this->repo->comment($commentUuid);
        if ($existing !== null && (int) $existing['author_id'] !== $viewerId) {
            throw new InvalidArgumentException('Tohle id komentáře už je obsazené.');
        }
        if ($existing === null) {
            $this->repo->addComment((int) $post['id'], $commentUuid, $viewerId, $text);
        }
        $row = (array) $this->repo->comment($commentUuid);

        return $this->presentComment($viewerId, $post, $row, $this->people->users([$viewerId]));
    }

    /** Komentář smaže jeho autor nebo autor příspěvku. */
    public function deleteComment(int $viewerId, string $commentUuid): void
    {
        $comment = $this->repo->comment($commentUuid);
        if ($comment === null) {
            return;
        }
        $post = (array) $this->repo->postById((int) $comment['post_id']);
        if ((int) $comment['author_id'] !== $viewerId && (int) ($post['author_id'] ?? 0) !== $viewerId) {
            throw new InvalidArgumentException('Tenhle komentář smazat nemůžeš.');
        }
        $this->repo->deleteComment((int) $comment['id'], (int) $comment['post_id']);
    }

    /** @param array<string, mixed> $input */
    public function report(int $viewerId, string $postUuid, ?string $commentUuid, array $input): void
    {
        $data = SocialPayload::report($input);
        $post = $this->visiblePost($viewerId, $postUuid);
        $commentId = null;
        if ($commentUuid !== null) {
            $comment = $this->repo->comment($commentUuid);
            if ($comment === null || (int) $comment['post_id'] !== (int) $post['id']) {
                throw new SocialNotFound('Komentář neexistuje.');
            }
            if ((int) $comment['author_id'] === $viewerId) {
                throw new InvalidArgumentException('Vlastní komentář nahlásit nejde.');
            }
            $commentId = (int) $comment['id'];
        } elseif ((int) $post['author_id'] === $viewerId) {
            throw new InvalidArgumentException('Vlastní příspěvek nahlásit nejde.');
        }
        $this->repo->report((int) $post['id'], $commentId, $viewerId, $data['reason'], $data['note']);
    }

    /**
     * Soubor příspěvku pro diváka, který příspěvek vidí.
     *
     * @param 'photo'|'video'|'thumbnail' $what
     * @return array{0: string, 1: string}|null [absolutní cesta, MIME]
     */
    public function media(int $viewerId, string $uuid, string $what): ?array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        if ($what === 'photo') {
            return $post['photo_path'] === null ? null : [$this->photos->absolute((string) $post['photo_path']), 'image/jpeg'];
        }
        if ($post['moment_client_id'] === null) {
            return null;
        }
        $moment = $this->people->moment((int) $post['author_id'], (string) $post['moment_client_id']);
        $column = $what === 'video' ? 'video_path' : 'thumbnail_path';
        if ($moment === null || $moment[$column] === null) {
            return null;
        }

        return [(new \App\Services\MomentStorage())->absolute((string) $moment[$column]), $what === 'video' ? 'video/mp4' : 'image/jpeg'];
    }

    /** @return array<string, mixed> */
    private function visiblePost(int $viewerId, string $uuid): array
    {
        $post = $this->repo->post($uuid);
        $authorId = (int) ($post['author_id'] ?? 0);
        $visible = $post !== null
            && ($post['status'] === 'visible' || $authorId === $viewerId)
            && $this->people->canSee($viewerId, $authorId);
        if (!$visible) {
            throw new SocialNotFound('Příspěvek neexistuje nebo ho nevidíš.');
        }

        return $post;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function single(int $viewerId, array $row): array
    {
        $row['liked'] = $this->repo->liked((int) $row['id'], $viewerId);

        return $this->page($viewerId, [$row])['posts'][0];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{posts: list<array<string, mixed>>, nextCursor: ?int}
     */
    private function page(int $viewerId, array $rows): array
    {
        $authors = $this->people->users(array_map(static fn (array $r): int => (int) $r['author_id'], $rows));
        $pairs = [];
        foreach ($rows as $r) {
            if ($r['moment_client_id'] !== null) {
                $pairs[] = [(int) $r['author_id'], (string) $r['moment_client_id']];
            }
        }
        $media = $this->people->momentMedia($pairs);
        $posts = array_map(fn (array $r): array => $this->presentPost($viewerId, $r, $authors, $media), $rows);
        $last = end($rows);

        return [
            'posts' => $posts,
            'nextCursor' => count($rows) >= self::PAGE && $last !== false ? (int) $last['id'] : null,
        ];
    }

    /**
     * Příspěvek v podobě, jakou zná aplikace (SocialPost ve Swiftu).
     *
     * @param array<string, mixed> $r
     * @param array<int, array<string, mixed>> $authors
     * @param array<string, array{video: bool, thumbnail: bool}> $media
     * @return array<string, mixed>
     */
    private function presentPost(int $viewerId, array $r, array $authors, array $media): array
    {
        $authorId = (int) $r['author_id'];
        $moment = null;
        if ($r['moment_snapshot'] !== null) {
            $moment = json_decode((string) $r['moment_snapshot'], true) ?: [];
            $files = $media[$authorId . ':' . $r['moment_client_id']] ?? ['video' => false, 'thumbnail' => false];
            $moment['hasVideo'] = $files['video'];
            $moment['hasThumbnail'] = $files['thumbnail'];
        }

        return [
            'id' => $r['uuid'],
            'cursor' => (int) $r['id'],
            'kind' => $r['kind'],
            'body' => $r['body'],
            'createdAt' => self::iso((string) $r['created_at']),
            'author' => $authors[$authorId] ?? self::missingAuthor(),
            'mine' => $authorId === $viewerId,
            'hidden' => $r['status'] !== 'visible',
            'likes' => (int) $r['like_count'],
            'comments' => (int) $r['comment_count'],
            'liked' => (bool) ($r['liked'] ?? false),
            'moment' => $moment,
            'match' => $r['match_snapshot'] === null ? null : json_decode((string) $r['match_snapshot'], true),
            'photo' => $r['photo_path'] === null ? null : ['width' => (int) $r['photo_width'], 'height' => (int) $r['photo_height']],
        ];
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $r
     * @param array<int, array<string, mixed>> $authors
     * @return array<string, mixed>
     */
    private function presentComment(int $viewerId, array $post, array $r, array $authors): array
    {
        $authorId = (int) $r['author_id'];

        return [
            'id' => $r['uuid'],
            'body' => $r['body'],
            'createdAt' => self::iso((string) $r['created_at']),
            'author' => $authors[$authorId] ?? self::missingAuthor(),
            'mine' => $authorId === $viewerId,
            'canDelete' => $authorId === $viewerId || (int) $post['author_id'] === $viewerId,
            'hidden' => $r['status'] !== 'visible',
        ];
    }

    /** @return array<string, mixed> */
    private static function missingAuthor(): array
    {
        return ['publicId' => '', 'username' => 'smazaný hráč', 'first' => '', 'last' => '', 'photo' => null];
    }

    private static function iso(string $utc): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($utc . ' UTC'));
    }
}
