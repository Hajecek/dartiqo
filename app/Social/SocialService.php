<?php

declare(strict_types=1);

namespace App\Social;

use App\Repositories\MomentRepository;
use App\Repositories\UserRepository;
use App\Safety\Community\ReportService;
use App\Safety\ModerationState;
use App\Safety\SafetyShield;
use App\Social\Types\CreateContext;
use App\Social\Types\VotingType;
use App\Social\Types\PresentContext;
use App\Social\Types\SocialPostTypes;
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

    /** Emoji, které jde dát místo lajku. ❤️ je klasický lajk. */
    public const EMOJIS = ['❤️', '🎯', '🔥', '💪', '🏆', '😮'];

    private readonly SocialMediaStorage $media;

    /** @var list<string>|null */
    private ?array $clientKinds = null;

    public function __construct(
        private readonly SocialRepository $repo,
        private readonly SocialPeople $people,
        private readonly SocialPhotoStorage $photos,
        ?SocialMediaStorage $media = null,
        private readonly ?SocialCareerAchievements $career = null,
        private readonly ?SocialMatchReader $matches = null,
    ) {
        $this->media = $media ?? new SocialMediaStorage($photos);
    }

    /**
     * @param 'all'|'friends' $scope
     * @return array{posts: list<array<string, mixed>>, nextCursor: ?int}
     */
    public function feed(int $viewerId, string $scope, ?int $before): array
    {
        $only = $scope === 'friends' ? $this->circle($viewerId) : null;

        return $this->page($viewerId, $this->repo->feed($viewerId, $only, $this->people->hiddenAuthors($viewerId), $before, self::PAGE, friends: $this->people->friendIds($viewerId)));
    }

    /**
     * Příspěvky s hashtagem; stejný tvar a viditelnost jako feed.
     *
     * @return array{posts: list<array<string, mixed>>, nextCursor: ?int}
     */
    public function tagFeed(int $viewerId, string $tag, ?int $before): array
    {
        $tag = mb_strtolower(ltrim(trim($tag), '#'));
        if ($tag === '' || mb_strlen($tag) > 40) {
            return ['posts' => [], 'nextCursor' => null];
        }

        return $this->page($viewerId, $this->repo->feed($viewerId, null, $this->people->hiddenAuthors($viewerId), $before, self::PAGE, friends: $this->people->friendIds($viewerId), tag: $tag));
    }

    public const SEARCH_MAX = 20;

    /**
     * Hledání hráčů (zmínky): nejdřív koho sleduju, pak kdo sleduje mě, pak ostatní.
     * Prázdný dotaz vrátí sledované.
     *
     * @return list<array<string, mixed>> hráči jako autoři ve feedu
     */
    public function searchUsers(int $viewerId, string $q): array
    {
        $q = ltrim(trim($q), '@');
        $following = $this->repo->followingIds($viewerId);
        if ($q === '') {
            $active = array_flip($this->people->activeAmong($following));
            $ids = array_slice(array_values(array_filter($following, static fn (int $id): bool => isset($active[$id]))), 0, self::SEARCH_MAX);
            $users = $this->people->users($ids);

            return array_values(array_filter(array_map(static fn (int $id): ?array => $users[$id] ?? null, $ids)));
        }
        if (mb_strlen($q) > 30) {
            return [];
        }
        $rows = $this->people->search($viewerId, $q, $following, $this->repo->followList($viewerId, true), self::SEARCH_MAX);
        $out = [];
        foreach ($rows as $row) {
            $user = UserRepository::toDirectory($row);
            unset($user['id']);
            $out[] = $user;
        }

        return $out;
    }

    /** Kolik načtených příspěvků jde obnovit jedním dotazem. */
    public const LIVE_MAX = 50;

    /** Nejvíc řádků žebříčku výzvy. */
    public const CHALLENGE_LEADERBOARD_LIMIT = 200;

    /**
     * Živá aktualizace feedu: čerstvý stav načtených příspěvků a nové příspěvky od kurzoru.
     * Příspěvek, který v `posts` chybí, už divák vidět nemá (smazaný, skrytý, soukromý autor).
     *
     * @param 'all'|'friends'|'author'|'reposts'|'bookmarks' $scope
     * @param list<string> $uuids
     * @return array{posts: list<array<string, mixed>>, fresh: list<array<string, mixed>>}
     */
    public function live(int $viewerId, string $scope, ?string $authorPublicId, ?int $after, array $uuids): array
    {
        $hidden = $this->people->hiddenAuthors($viewerId);
        $fresh = [];
        if ($after !== null && $scope !== 'bookmarks') {
            $only = null;
            $withReposts = false;
            $repostedBy = null;
            if ($scope === 'friends') {
                $only = $this->circle($viewerId);
            } elseif ($scope === 'author' || $scope === 'reposts') {
                $author = $authorPublicId === 'me' ? $this->people->userById($viewerId) : $this->people->userByPublicId((string) $authorPublicId);
                $authorId = (int) ($author['id'] ?? 0);
                $visible = $author !== null && $author['status'] === 'active' && $this->people->canSee($viewerId, $authorId);
                if ($scope === 'reposts') {
                    $repostedBy = $visible ? $authorId : -1;
                } else {
                    $only = $visible ? [$authorId] : [];
                }
            }
            $fresh = $this->page($viewerId, $this->repo->feed($viewerId, $only, $hidden, null, self::PAGE, $withReposts, after: $after, friends: $this->people->friendIds($viewerId), repostedBy: $repostedBy))['posts'];
        }
        $uuids = array_slice(array_values(array_unique(array_filter(
            array_map(static fn (mixed $u): string => strtolower(trim((string) $u)), $uuids),
            static fn (string $u): bool => SocialPayload::isUuid($u)
        ))), 0, self::LIVE_MAX);
        $rows = $uuids === [] ? [] : $this->repo->feed($viewerId, null, $hidden, null, self::LIVE_MAX, uuids: $uuids, friends: $this->people->friendIds($viewerId));

        return ['posts' => $this->page($viewerId, $rows)['posts'], 'fresh' => $fresh];
    }

    /**
     * Moje uložené příspěvky (záložky), od nejnovějšího příspěvku.
     *
     * @return array{posts: list<array<string, mixed>>, nextCursor: ?int}
     */
    public function bookmarks(int $viewerId, ?int $before): array
    {
        return $this->page($viewerId, $this->repo->feed($viewerId, null, $this->people->hiddenAuthors($viewerId), $before, self::PAGE, bookmarksOnly: true, friends: $this->people->friendIds($viewerId)));
    }

    /** @return array{reposts: int, reposted: bool} */
    public function repost(int $viewerId, string $uuid, bool $on): array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        if ($on && (int) $post['author_id'] === $viewerId) {
            throw new InvalidArgumentException('Vlastní příspěvek sdílet nejde.');
        }
        if ($on && !$this->canRepost($post, $this->repo->repostsBlocked([(int) $post['author_id']]))) {
            throw new InvalidArgumentException('Tenhle příspěvek autor sdílet nedovolil.');
        }

        $reposts = $this->repo->setRepost((int) $post['id'], $viewerId, $on);
        if ($on) {
            SocialPush::make()->reposted($viewerId, $post);
        }

        return ['reposts' => $reposts, 'reposted' => $on];
    }

    /** @return array{bookmarked: bool} */
    public function bookmark(int $viewerId, string $uuid, bool $on): array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        $this->repo->setBookmark((int) $post['id'], $viewerId, $on);

        return ['bookmarked' => $on];
    }

    /** @return array{posts: list<array<string, mixed>>, nextCursor: ?int, author: array<string, mixed>} */
    public function authorFeed(int $viewerId, string $publicId, ?int $before, string $tab = 'posts'): array
    {
        // „me“ = můj profil, i když aplikace svoje publicId ještě nezná.
        $author = $publicId === 'me' ? $this->people->userById($viewerId) : $this->people->userByPublicId($publicId);
        if ($author === null || $author['status'] !== 'active') {
            throw new SocialNotFound('Hráč neexistuje.');
        }
        $authorId = (int) $author['id'];
        $hidden = $this->people->hiddenAuthors($viewerId);
        $friends = $this->people->friendIds($viewerId);
        $rows = match (true) {
            !$this->people->canSee($viewerId, $authorId) => [],
            // Reposty: příspěvky, které hráč sdílel. Autory, které divák vidět nesmí, vynechá.
            $tab === 'reposts' => $this->repo->feed($viewerId, null, $hidden, $before, self::PAGE, friends: $friends, repostedBy: $authorId),
            default => $this->repo->feed($viewerId, [$authorId], $hidden, $before, self::PAGE, friends: $friends),
        };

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
     * @param list<string> $mediaTmp fotky a videa standardního příspěvku v pořadí mediaMeta (bez Momentů)
     * @param list<string> $posterTmp náhledy videí s poster: true, ve stejném pořadí
     * @return array<string, mixed>
     */
    public function create(int $authorId, string $uuid, array $input, ?string $photoTmp, array $mediaTmp = [], array $posterTmp = []): array
    {
        $existing = $this->repo->post($uuid);
        if ($existing !== null) {
            return $this->existing($authorId, $existing);
        }
        // Sankce a rate limit vynucuje server (Safety Shield), ne aplikace.
        $this->shield()->assertCanPublish($authorId, 'post');
        $data = SocialPayload::post($input);
        if ($this->repo->postsByAuthorSince($authorId, gmdate('Y-m-d H:i:s', time() - 3600)) >= self::POSTS_PER_HOUR) {
            throw new InvalidArgumentException('Za poslední hodinu jsi přidal hodně příspěvků. Zkus to za chvíli.');
        }
        // Objem médií: v jednom příspěvku nejvýš 35 MB, za 24 hodin nejvýš 300 MB uložených souborů.
        $incoming = 0;
        foreach ([...$mediaTmp, ...$posterTmp] as $tmp) {
            $incoming += max(0, (int) @filesize($tmp));
        }
        if ($incoming > SocialPayload::MAX_TOTAL_MEDIA_BYTES) {
            throw new InvalidArgumentException(SocialPayload::TOO_LARGE_MESSAGE);
        }
        if ($incoming > 0 && $this->repo->mediaBytesByAuthorSince($authorId, gmdate('Y-m-d H:i:s', time() - 86400)) + $incoming > SocialPayload::DAILY_MEDIA_BYTES) {
            throw new SocialQuotaExceeded(SocialPayload::DAILY_LIMIT_MESSAGE);
        }

        $row = [
            'uuid' => $uuid,
            'author_id' => $authorId,
            'kind' => $data['kind'],
            'body' => $data['body'],
            // Nový příspěvek je neveřejný, dokud ho neschválí Safety Shield (vidí ho jen autor).
            'status' => 'hidden',
            'moderation_state' => ModerationState::PENDING,
        ];
        $defaults = $this->repo->settings($authorId);
        $row['audience'] = $data['audience'] ?? $defaults['audience'];
        $row['comment_policy'] = $data['comments'] ?? $defaults['comments'];
        $location = $data['location'];
        $row += [
            'location_name' => $location['name'] ?? null,
            'location_lat' => $location['lat'] ?? null,
            'location_lng' => $location['lng'] ?? null,
        ];
        // Zmínit jde jen existující aktivní hráče a ne sebe.
        $mentioned = array_values(array_diff($this->people->byHandles(SocialText::mentions($data['body'])), [$authorId]));
        $tags = SocialText::tags($data['body']);
        $type = SocialPostTypes::get($data['kind']);
        $ctx = new CreateContext($this->repo, $this->people, $this->photos, $this->media, $authorId, $uuid, $photoTmp, $mediaTmp, $posterTmp, $this->career);

        // Soubory se ukládají před transakcí; při jakékoli chybě se smažou soubory tohoto pokusu.
        // Jména souborů nesou náhodnou část, takže souběžný pokus se stejným uuid cizí soubory nesmaže.
        try {
            $type->fill($row, $data, $ctx);
            $this->repo->createPost($row, function (int $postId) use ($type, $data, $ctx, $mentioned, $tags): void {
                $type->afterInsert($postId, $data, $ctx);
                $this->repo->insertMentionsAndTags($postId, $mentioned, $tags);
            });
        } catch (\Throwable $e) {
            $this->photos->delete($row['photo_path'] ?? null);
            foreach ($ctx->stored as $path) {
                $this->media->delete($path);
            }
            // Souběžný pokus se stejným uuid byl rychlejší: vrátí se jeho příspěvek.
            $existing = $e instanceof \PDOException && (string) $e->getCode() === '23000' ? $this->repo->post($uuid) : null;
            if ($existing !== null) {
                return $this->existing($authorId, $existing);
            }
            throw $e;
        }
        $this->shield()->submit('post', $uuid, $authorId, 'create');

        return $this->single($authorId, (array) $this->repo->post($uuid));
    }

    private function shield(): SafetyShield
    {
        return SafetyShield::instance();
    }

    /**
     * Příspěvek s tímto uuid už je uložený (opakovaný pokus): vrátí ho, pokud je autorův.
     *
     * @param array<string, mixed> $existing
     * @return array<string, mixed>
     */
    private function existing(int $authorId, array $existing): array
    {
        if ((int) $existing['author_id'] !== $authorId) {
            throw new InvalidArgumentException('Tohle id příspěvku už je obsazené.');
        }
        if (($existing['moderation_state'] ?? ModerationState::APPROVED) === ModerationState::PENDING && $this->shield()->latest('post', (string) $existing['uuid']) === null) {
            // Předchozí pokus uložil příspěvek, ale kontrolu nezaložil: založí se teď (idempotentně).
            $this->shield()->submit('post', (string) $existing['uuid'], $authorId, 'create');
            $existing = (array) $this->repo->post((string) $existing['uuid']);
        }

        return $this->single($authorId, $existing);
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
        $reactionPhotos = $this->repo->reactionPhotos((int) $post['id']);
        $media = $this->repo->media([(int) $post['id']])[(int) $post['id']] ?? [];
        $this->repo->deletePost((int) $post['id']);
        $this->photos->delete($post['photo_path']);
        foreach ($media as $item) {
            $this->media->delete($item['path']);
            $this->media->delete($item['thumb_path']);
        }
        foreach ($reactionPhotos as $path) {
            $this->photos->delete($path);
        }
    }

    /**
     * Lajk, nebo s fotkou foto-reakce (selfie). Nová fotka nahradí předchozí.
     *
     * @return array{likes: int, liked: bool, reacted: bool, emoji: ?string, emojis: list<string>}
     */
    public function like(int $viewerId, string $uuid, bool $like, ?string $photoTmp = null, ?string $emoji = null): array
    {
        if ($emoji !== null && !in_array($emoji, self::EMOJIS, true)) {
            throw new InvalidArgumentException('Tohle emoji v nabídce není.');
        }
        $post = $this->visiblePost($viewerId, $uuid);
        $postId = (int) $post['id'];
        $photo = $like && $photoTmp !== null ? $this->photos->storeReaction($viewerId, $uuid, $photoTmp) : null;
        try {
            $result = $this->repo->setLike($postId, $viewerId, $like, $photo, $emoji);
        } catch (\Throwable $e) {
            $this->photos->delete($photo);
            throw $e;
        }
        $this->photos->delete($result['replaced']);
        $row = $this->repo->like($postId, $viewerId);
        if ($like && $row !== null) {
            SocialPush::make()->liked($viewerId, $post, $row['emoji'] ?? null, ($row['photo_path'] ?? null) !== null);
        }

        return [
            'likes' => $result['likes'],
            'liked' => $row !== null,
            'reacted' => ($row['photo_path'] ?? null) !== null,
            'emoji' => $row['emoji'] ?? null,
            'emojis' => $this->repo->topEmojis([$postId])[$postId] ?? [],
        ];
    }

    /**
     * Kdo dal lajk; foto-reakce první.
     *
     * @return list<array<string, mixed>>
     */
    public function reactions(int $viewerId, string $uuid): array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        $rows = $this->repo->likes((int) $post['id']);
        $authors = $this->people->users(array_map(static fn (array $r): int => (int) $r['user_id'], $rows));
        $out = [];
        foreach ($rows as $r) {
            $userId = (int) $r['user_id'];
            if (!isset($authors[$userId])) {
                continue;
            }
            $out[] = [
                'author' => $authors[$userId],
                'hasPhoto' => $r['photo_path'] !== null,
                'emoji' => (string) $r['emoji'],
                'photoKey' => $r['photo_path'] === null ? null : basename((string) $r['photo_path'], '.jpg'),
                'mine' => $userId === $viewerId,
                'at' => self::iso((string) $r['updated_at']),
            ];
        }

        return $out;
    }

    /** Selfie hráče u příspěvku (absolutní cesta), nebo null. */
    public function reactionPhoto(int $viewerId, string $uuid, string $publicId): ?string
    {
        $post = $this->visiblePost($viewerId, $uuid);
        $user = $this->people->userByPublicId($publicId);
        if ($user === null) {
            return null;
        }
        $row = $this->repo->like((int) $post['id'], (int) $user['id']);

        return ($row['photo_path'] ?? null) === null ? null : $this->photos->absolute((string) $row['photo_path']);
    }

    /** @return list<array<string, mixed>> */
    public function comments(int $viewerId, string $uuid): array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        $hidden = array_flip($this->people->hiddenAuthors($viewerId));
        // Komentáře zablokovaných hráčů (a skrytých účtů) divák nevidí.
        $rows = array_values(array_filter($this->repo->comments((int) $post['id'], $viewerId), static fn (array $r): bool => !isset($hidden[(int) $r['author_id']])));
        $authors = $this->people->users(array_map(static fn (array $r): int => (int) $r['author_id'], $rows));

        return array_map(fn (array $r): array => $this->presentComment($viewerId, $post, $r, $authors), $rows);
    }

    /**
     * Přidá komentář, s $parentUuid jako odpověď. Odpověď na odpověď se zařadí
     * pod stejný hlavní komentář, vlákno má jen jednu úroveň.
     *
     * @return array<string, mixed> přidaný komentář
     */
    public function comment(int $viewerId, string $postUuid, string $commentUuid, mixed $body, ?string $parentUuid = null): array
    {
        $post = $this->visiblePost($viewerId, $postUuid);
        if ((int) $post['author_id'] !== $viewerId && $this->people->blockedEitherWay($viewerId, (int) $post['author_id'])) {
            throw new SocialNotFound('Příspěvek neexistuje nebo ho nevidíš.');
        }
        if (!$this->canComment($viewerId, $post)) {
            throw new InvalidArgumentException((string) $post['comment_policy'] === 'off' ? 'Komentáře jsou u příspěvku vypnuté.' : 'Komentovat můžou jen kamarádi autora.');
        }
        $text = SocialPayload::comment($body);
        $parentId = null;
        if ($parentUuid !== null) {
            $parent = $this->repo->comment($parentUuid, $viewerId);
            $visible = $parent !== null && (int) $parent['post_id'] === (int) $post['id']
                && ($parent['status'] === 'visible' || (int) $parent['author_id'] === $viewerId);
            if (!$visible) {
                throw new InvalidArgumentException('Komentář, na který odpovídáš, už neexistuje.');
            }
            $parentId = (int) ($parent['parent_id'] ?? $parent['id']);
        }
        $existing = $this->repo->comment($commentUuid);
        if ($existing !== null && (int) $existing['author_id'] !== $viewerId) {
            throw new InvalidArgumentException('Tohle id komentáře už je obsazené.');
        }
        if ($existing === null) {
            $this->shield()->assertCanPublish($viewerId, 'comment');
            // Komentář je do schválení vidět jen autorovi.
            $this->repo->addComment((int) $post['id'], $commentUuid, $viewerId, $text, $parentId, 'hidden');
            $this->shield()->submit('comment', $commentUuid, $viewerId, 'create');
        } elseif ($existing['moderation_state'] === ModerationState::PENDING && $this->shield()->latest('comment', $commentUuid) === null) {
            $this->shield()->submit('comment', $commentUuid, $viewerId, 'create');
        }
        $row = (array) $this->repo->comment($commentUuid, $viewerId);

        return $this->presentComment($viewerId, $post, $row, $this->people->users([$viewerId]));
    }

    /**
     * Lajk komentáře u příspěvku, který hráč vidí.
     *
     * @return array{likes: int, liked: bool}
     */
    public function likeComment(int $viewerId, string $commentUuid, bool $like): array
    {
        $comment = $this->repo->comment($commentUuid, $viewerId);
        $post = $comment === null ? null : $this->repo->postById((int) $comment['post_id']);
        if ($comment === null || $post === null) {
            throw new SocialNotFound('Komentář neexistuje.');
        }
        $this->visiblePost($viewerId, (string) $post['uuid']);
        if ($comment['status'] !== 'visible' && (int) $comment['author_id'] !== $viewerId) {
            throw new SocialNotFound('Komentář neexistuje.');
        }

        $likes = $this->repo->likeComment((int) $comment['id'], $viewerId, $like);
        if ($like) {
            SocialPush::make()->commentLiked($viewerId, $comment, $post);
        }

        return ['likes' => $likes, 'liked' => $like];
    }

    /**
     * Autor upraví svůj komentář: zamítnutý (opraví ho a pošle znovu ke kontrole) nebo zveřejněný.
     * Nový text jde přes Safety Shield a do schválení ho vidí jen autor. Komentář v posouzení,
     * v odvolání, odstraněný nebo s kritickým nálezem upravit nejde.
     *
     * @return array<string, mixed>
     */
    public function editComment(int $viewerId, string $commentUuid, mixed $body): array
    {
        $comment = $this->repo->comment($commentUuid, $viewerId);
        $post = $comment === null ? null : $this->repo->postById((int) $comment['post_id']);
        if ($comment === null || $post === null || (int) $comment['author_id'] !== $viewerId) {
            throw new SocialNotFound('Komentář neexistuje.');
        }
        $state = (string) ($comment['moderation_state'] ?? ModerationState::APPROVED);
        $latest = $this->shield()->latest('comment', $commentUuid);
        if (!in_array($state, [ModerationState::REJECTED, ModerationState::APPROVED], true) || (int) ($latest['critical'] ?? 0) === 1) {
            throw new InvalidArgumentException('Tenhle komentář teď upravit nejde.');
        }
        $text = SocialPayload::comment($body);
        if ($text !== (string) $comment['body']) {
            $this->shield()->assertCanPublish($viewerId, 'comment');
            $this->repo->updateCommentBody((int) $comment['id'], $text);
            $this->shield()->submit('comment', $commentUuid, $viewerId, 'edit');
        }
        $row = (array) $this->repo->comment($commentUuid, $viewerId);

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
        // Nahlášení jde do Safety Shieldu (vážené reporty, ruční kontrola); počet reportů sám nic neskrývá.
        (new ReportService($this->shield()))->report($viewerId, $commentId === null ? 'post' : 'comment', $commentId === null ? $postUuid : (string) $commentUuid, $data['reason'], $data['note']);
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
            if ($post['photo_path'] !== null) {
                return [$this->photos->absolute((string) $post['photo_path']), 'image/jpeg'];
            }
            // Starší aplikace čte první fotku nového příspěvku jako jeho jedinou fotku.
            foreach ($this->repo->media([(int) $post['id']])[(int) $post['id']] ?? [] as $item) {
                if ($item['type'] === 'photo' && $item['path'] !== null) {
                    return [$this->media->absolute((string) $item['path']), 'image/jpeg'];
                }
            }

            return null;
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

    /**
     * Fotka nebo video standardního příspěvku na dané pozici (s $thumb náhled).
     * Moment vydá video nebo náhled autorova Momentu (jako starý druh moment v media()).
     *
     * @return array{0: string, 1: string}|null [absolutní cesta, MIME]
     */
    public function mediaFile(int $viewerId, string $uuid, int $position, bool $thumb): ?array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        foreach ($this->repo->media([(int) $post['id']])[(int) $post['id']] ?? [] as $item) {
            if ((int) $item['position'] !== $position) {
                continue;
            }
            if ($item['type'] === 'moment') {
                $moment = $this->people->moment((int) $post['author_id'], (string) $item['moment_client_id']);
                $path = $moment[$thumb ? 'thumbnail_path' : 'video_path'] ?? null;

                return $path === null ? null : [(new \App\Services\MomentStorage())->absolute((string) $path), $thumb ? 'image/jpeg' : 'video/mp4'];
            }
            $path = $thumb ? $item['thumb_path'] : $item['path'];
            if ($path === null) {
                return null;
            }
            $file = $this->media->absolute((string) $path);

            return [$file, $item['type'] === 'video' && !$thumb ? $this->media->videoMime($file) : 'image/jpeg'];
        }

        return null;
    }

    /**
     * Hlas v anketě. U ankety s jednou odpovědí právě jedna, jinak aspoň jedna.
     * Prázdný seznam hlas stáhne (jen když jde hlas měnit).
     *
     * @param mixed $optionIds id odpovědí z karty
     * @return array{poll: array<string, mixed>}
     */
    public function vote(int $viewerId, string $uuid, mixed $optionIds): array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        $postId = (int) $post['id'];
        $data = $this->repo->polls([$postId], $viewerId)[$postId] ?? null;
        $type = SocialPostTypes::get((string) $post['kind']);
        if ($data === null || !$type instanceof VotingType) {
            throw new InvalidArgumentException('Tenhle příspěvek není anketa.');
        }
        // closes_at NULL = hlasování bez konce.
        if ($data['poll']['closes_at'] !== null && strtotime($data['poll']['closes_at'] . ' UTC') <= time()) {
            throw new InvalidArgumentException('Hlasování už skončilo.');
        }
        if (!is_array($optionIds)) {
            throw new InvalidArgumentException('Vyber odpověď.');
        }
        $valid = array_map(static fn (array $o): int => (int) $o['id'], $data['options']);
        $chosen = [];
        foreach ($optionIds as $id) {
            if (!is_numeric($id) || !in_array((int) $id, $valid, true)) {
                throw new InvalidArgumentException('Taková odpověď v anketě není.');
            }
            $chosen[(int) $id] = (int) $id;
        }
        $chosen = array_values($chosen);
        // Pravidla druhu (autor kvízu nehlasuje …) mají přednost před obecnými hláškami ankety.
        $type->beforeVote($data, $viewerId, (int) $post['author_id'], $chosen);
        $multiple = (bool) $data['poll']['multiple'];
        if (!$multiple && count($chosen) > 1) {
            throw new InvalidArgumentException('V téhle anketě jde vybrat jen jedna odpověď.');
        }
        $mine = $data['mine'];
        sort($mine);
        $sorted = $chosen;
        sort($sorted);
        if ($mine !== [] && $mine !== $sorted && !(bool) $data['poll']['changeable']) {
            throw new InvalidArgumentException('V téhle anketě hlas změnit nejde.');
        }
        if ($chosen === [] && $mine === []) {
            throw new InvalidArgumentException('Vyber odpověď.');
        }
        if ($mine !== $sorted) {
            $this->repo->vote($postId, $viewerId, $chosen);
        }
        $ctx = new PresentContext($viewerId, [], $this->repo->polls([$postId], $viewerId), $this->repo->media([$postId]));

        $poll = $type->presentPoll($ctx->polls[$postId], $ctx, $post);

        return ['poll' => $this->clientKnows((string) $post['kind']) ? $poll : self::legacyPoll($poll, (string) $post['created_at'])];
    }

    /**
     * Zapojení do výzvy (jen kdo příspěvek vidí, jen před koncem). Opakované volání nic nemění.
     *
     * @return array{post: array<string, mixed>}
     */
    public function joinChallenge(int $viewerId, string $uuid): array
    {
        $post = $this->challengePost($viewerId, $uuid);
        $this->repo->challenges()->join((int) $post['id'], $viewerId);

        return ['post' => $this->single($viewerId, (array) $this->repo->post($uuid))];
    }

    /**
     * Odchod z výzvy před jejím koncem: smaže zapojení i započítané zápasy.
     *
     * @return array{post: array<string, mixed>}
     */
    public function leaveChallenge(int $viewerId, string $uuid): array
    {
        $post = $this->challengePost($viewerId, $uuid);
        $this->repo->challenges()->leave((int) $post['id'], $viewerId);

        return ['post' => $this->single($viewerId, (array) $this->repo->post($uuid))];
    }

    /**
     * Žebříček výzvy (nejvýš 200 řádků) a můj řádek. Jen pro toho, kdo příspěvek vidí.
     * Hráče, které mám skryté, nevidím, ale jejich pořadí zůstane.
     *
     * @return array{entries: list<array{rank: ?int, author: array<string, mixed>, value: ?float, completedAt: ?string}>, me: ?array{rank: ?int, value: ?float, completedAt: ?string}}
     */
    public function challengeLeaderboard(int $viewerId, string $uuid): array
    {
        $postId = (int) $this->challengePost($viewerId, $uuid)['id'];
        $lines = $this->repo->challenges()->leaderboard($postId, self::CHALLENGE_LEADERBOARD_LIMIT);
        $people = $this->people->users(array_column($lines, 'user_id'));
        $hidden = array_flip($this->people->hiddenAuthors($viewerId));
        $iso = static fn (?string $utc): ?string => $utc === null ? null : gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($utc . ' UTC'));
        $entries = [];
        foreach ($lines as $line) {
            if (isset($people[$line['user_id']]) && !isset($hidden[$line['user_id']])) {
                $entries[] = ['rank' => $line['rank'], 'author' => $people[$line['user_id']], 'value' => $line['value'], 'completedAt' => $iso($line['completed_at'])];
            }
        }
        $me = $this->repo->challenges()->standing($postId, $viewerId);

        return [
            'entries' => $entries,
            'me' => $me === null ? null : ['rank' => $me['rank'], 'value' => $me['value'], 'completedAt' => $iso($me['completed_at'])],
        ];
    }

    /**
     * „Hledám soupeře“: hráč se nabídne (jen kdo příspěvek vidí, ne autor, jen při open). Opakované volání nic nemění.
     *
     * @return array{post: array<string, mixed>}
     */
    public function offerOpponent(int $viewerId, string $uuid): array
    {
        $post = $this->opponentPost($viewerId, $uuid);
        if ((int) $post['author_id'] === $viewerId) {
            throw new InvalidArgumentException('Na vlastní nabídku se nehlásíš.');
        }
        $this->repo->opponents()->offer((int) $post['id'], $viewerId);

        return ['post' => $this->single($viewerId, (array) $this->repo->post($uuid))];
    }

    /**
     * Hráč stáhne svou nabídku. Přijatý soupeř ji stáhnout nemůže.
     *
     * @return array{post: array<string, mixed>}
     */
    public function withdrawOpponent(int $viewerId, string $uuid): array
    {
        $post = $this->opponentPost($viewerId, $uuid);
        $this->repo->opponents()->withdraw((int) $post['id'], $viewerId);

        return ['post' => $this->single($viewerId, (array) $this->repo->post($uuid))];
    }

    /**
     * Autor přijme hráče, který se nabídl (podle publicId). Ostatní nabídky se zamítnou, soupeř dostane záložku.
     *
     * @return array{post: array<string, mixed>}
     */
    public function acceptOpponent(int $viewerId, string $uuid, string $publicId): array
    {
        $post = $this->opponentPost($viewerId, $uuid);
        if ((int) $post['author_id'] !== $viewerId) {
            throw new InvalidArgumentException('Soupeře vybírá autor.');
        }
        $player = $this->people->userByPublicId($publicId);
        if ($player === null) {
            throw new InvalidArgumentException('Tenhle hráč se nenabídl.');
        }
        $postId = (int) $post['id'];
        $playerId = (int) $player['id'];
        $this->repo->opponents()->accept($postId, $playerId, fn () => $this->repo->setBookmark($postId, $playerId, true));

        return ['post' => $this->single($viewerId, (array) $this->repo->post($uuid))];
    }

    /**
     * Autor hledání zavře (jen z open).
     *
     * @return array{post: array<string, mixed>}
     */
    public function closeOpponent(int $viewerId, string $uuid): array
    {
        $post = $this->opponentPost($viewerId, $uuid);
        if ((int) $post['author_id'] !== $viewerId) {
            throw new InvalidArgumentException('Tohle smí jen autor.');
        }
        $this->repo->opponents()->close((int) $post['id']);

        return ['post' => $this->single($viewerId, (array) $this->repo->post($uuid))];
    }

    /**
     * Autor domluvené online hry uloží kód lobby, kterou založil. Kód platí 15 minut.
     *
     * @return array{post: array<string, mixed>}
     */
    public function lobbyOpponent(int $viewerId, string $uuid, mixed $code): array
    {
        $post = $this->opponentPost($viewerId, $uuid);
        if ((int) $post['author_id'] !== $viewerId) {
            throw new InvalidArgumentException('Tohle smí jen autor.');
        }
        // Nejdřív stav hry, potom kód. Stav se pod zámkem ověří ještě jednou při uložení.
        $this->repo->opponents()->assertLobbyReady((int) $post['id']);
        $normalized = is_string($code) ? strtoupper(trim($code)) : '';
        if (preg_match('/^[A-Z0-9]{6}$/', $normalized) !== 1 || $this->matches === null || !$this->matches->lobbyOf($viewerId, $normalized)) {
            throw new InvalidArgumentException('Taková lobby není.');
        }
        $this->repo->opponents()->saveLobby((int) $post['id'], $normalized);

        return ['post' => $this->single($viewerId, (array) $this->repo->post($uuid))];
    }

    /** @return array<string, mixed> */
    private function opponentPost(int $viewerId, string $uuid): array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        if ($post['kind'] !== 'find_opponent') {
            throw new InvalidArgumentException('Tohle není hledání soupeře.');
        }
        if ($post['status'] !== 'visible') {
            throw new SocialNotFound('Příspěvek neexistuje nebo ho nevidíš.');
        }

        return $post;
    }

    /** @return array<string, mixed> */
    private function challengePost(int $viewerId, string $uuid): array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        if ($post['kind'] !== 'challenge') {
            throw new InvalidArgumentException('Tohle není výzva.');
        }

        return $post;
    }

    /**
     * Hlasování v podobě, kterou zná starší aplikace (This or That jako anketa): bez fotek možností
     * a s closesAt vždy jako text. Bez konce = vytvoření + 100 let, closed false.
     *
     * @param array<string, mixed> $poll
     * @return array<string, mixed>
     */
    private static function legacyPoll(array $poll, string $createdAt): array
    {
        $poll['options'] = array_map(static function (array $o): array {
            unset($o['photo']);

            return $o;
        }, $poll['options']);
        if ($poll['closesAt'] === null) {
            $poll['closesAt'] = (new \DateTimeImmutable($createdAt, new \DateTimeZone('UTC')))->modify('+100 years')->format('Y-m-d\TH:i:s\Z');
            $poll['closed'] = false;
        }

        return $poll;
    }

    /**
     * Kdo hlasoval pro kterou odpověď. U anonymní ankety to neví nikdo, ani autor.
     *
     * @return list<array{optionId: int, voters: list<array<string, mixed>>}>
     */
    public function pollVoters(int $viewerId, string $uuid): array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        $postId = (int) $post['id'];
        $data = $this->repo->polls([$postId], $viewerId)[$postId] ?? null;
        if ($data === null) {
            throw new InvalidArgumentException('Tenhle příspěvek není anketa.');
        }
        if ((bool) $data['poll']['anonymous']) {
            throw new InvalidArgumentException('Anketa je anonymní.');
        }
        $type = SocialPostTypes::get((string) $post['kind']);
        if ($type instanceof VotingType && !$type->canSeeVoters($data, $viewerId, (int) $post['author_id'])) {
            throw new InvalidArgumentException('Výsledky uvidíš po své odpovědi.');
        }
        $votes = $this->repo->pollVoters($postId);
        $hidden = array_flip($this->people->hiddenAuthors($viewerId));
        $people = $this->people->users(array_column($votes, 'user_id'));
        $out = [];
        foreach ($data['options'] as $option) {
            $out[(int) $option['id']] = ['optionId' => (int) $option['id'], 'voters' => []];
        }
        foreach ($votes as $vote) {
            if (isset($out[$vote['option_id']], $people[$vote['user_id']]) && !isset($hidden[$vote['user_id']])) {
                $out[$vote['option_id']]['voters'][] = $people[$vote['user_id']];
            }
        }

        return array_values($out);
    }

    /** Kamarádi, sledovaní a já: feed „Přátelé“. @return list<int> */
    private function circle(int $viewerId): array
    {
        return array_values(array_unique([...$this->people->friendIds($viewerId), ...$this->repo->followingIds($viewerId), $viewerId]));
    }

    /** @return array<string, mixed> hráč podle publicId, „me“ = já */
    private function activeUser(int $viewerId, string $publicId): array
    {
        $user = $publicId === 'me' ? $this->people->userById($viewerId) : $this->people->userByPublicId($publicId);
        if ($user === null || $user['status'] !== 'active') {
            throw new SocialNotFound('Hráč neexistuje.');
        }

        return $user;
    }

    /**
     * Hlavička profilu: hráč, bio, počty a vztah ke mně.
     *
     * @return array<string, mixed>
     */
    public function profile(int $viewerId, string $publicId): array
    {
        $user = $this->activeUser($viewerId, $publicId);
        $userId = (int) $user['id'];
        $mine = $userId === $viewerId;
        $friends = $this->people->friendIds($viewerId);
        $canSee = $this->people->canSee($viewerId, $userId);
        $totals = $canSee ? $this->repo->authorTotals($userId, $viewerId, $friends) : ['posts' => 0, 'likes' => 0];

        return [
            'author' => $this->people->users([$userId])[$userId] ?? self::missingAuthor(),
            'bio' => $this->repo->bio($userId),
            'mine' => $mine,
            'private' => !$canSee,
            'privateProfile' => ($user['visibility'] ?? 'public') === 'private',
            'friend' => !$mine && in_array($userId, $friends, true),
            'isFollowing' => !$mine && $this->repo->follows($viewerId, $userId),
            'followsMe' => !$mine && $this->repo->follows($userId, $viewerId),
            'posts' => $totals['posts'],
            'likes' => $totals['likes'],
        ] + $this->repo->followCounts($userId);
    }

    /** @return array{isFollowing: bool, followers: int} */
    public function follow(int $viewerId, string $publicId, bool $on): array
    {
        $user = $this->activeUser($viewerId, $publicId);
        $userId = (int) $user['id'];
        if ($userId === $viewerId) {
            throw new InvalidArgumentException('Sám sebe sledovat nejde.');
        }
        $this->repo->setFollow($viewerId, $userId, $on);
        if ($on) {
            SocialPush::make()->followed($viewerId, $userId);
        }

        return ['isFollowing' => $on, 'followers' => $this->repo->followCounts($userId)['followers']];
    }

    /**
     * Kdo hráče sleduje, nebo koho sleduje. U soukromého profilu jen pro kamarády.
     *
     * @return array{users: list<array<string, mixed>>, private: bool}
     */
    public function followList(int $viewerId, string $publicId, bool $followers): array
    {
        $user = $this->activeUser($viewerId, $publicId);
        $userId = (int) $user['id'];
        if (!$this->people->canSee($viewerId, $userId)) {
            return ['users' => [], 'private' => true];
        }
        $hidden = array_flip($this->people->hiddenAuthors($viewerId));
        $ids = array_values(array_filter($this->repo->followList($userId, $followers), static fn (int $id): bool => !isset($hidden[$id])));
        $people = $this->people->users($ids);
        $mineFollowing = array_flip($this->repo->followingIds($viewerId));
        $users = [];
        foreach ($ids as $id) {
            if (isset($people[$id])) {
                $users[] = ['author' => $people[$id], 'mine' => $id === $viewerId, 'following' => isset($mineFollowing[$id])];
            }
        }

        return ['users' => $users, 'private' => false];
    }

    /**
     * Záložka Odpovědi: komentáře hráče i s příspěvkem, ke kterému patří.
     * Komentáře u příspěvků, které divák nevidí, vynechá.
     *
     * @return array{replies: list<array<string, mixed>>, nextCursor: ?int, private: bool}
     */
    public function replies(int $viewerId, string $publicId, ?int $before): array
    {
        $user = $this->activeUser($viewerId, $publicId);
        $userId = (int) $user['id'];
        if (!$this->people->canSee($viewerId, $userId)) {
            return ['replies' => [], 'nextCursor' => null, 'private' => true];
        }
        $rows = $this->repo->commentsByAuthor($userId, $viewerId, $before, self::PAGE);
        $uuids = array_values(array_unique(array_map(static fn (array $r): string => (string) $r['post_uuid'], $rows)));
        $postRows = $uuids === [] ? [] : $this->repo->feed($viewerId, null, $this->people->hiddenAuthors($viewerId), null, self::LIVE_MAX, uuids: $uuids, friends: $this->people->friendIds($viewerId));
        $byUuid = [];
        foreach ($postRows as $row) {
            $byUuid[(string) $row['uuid']] = $row;
        }
        $presented = [];
        foreach ($this->page($viewerId, array_values($byUuid))['posts'] as $post) {
            $presented[$post['id']] = $post;
        }
        $authors = $this->people->users([$userId]);
        $replies = [];
        foreach ($rows as $r) {
            $uuid = (string) $r['post_uuid'];
            if (isset($presented[$uuid])) {
                $replies[] = [
                    'cursor' => (int) $r['id'],
                    'comment' => $this->presentComment($viewerId, $byUuid[$uuid], $r, $authors),
                    'post' => $presented[$uuid],
                ];
            }
        }
        $last = end($rows);

        return [
            'replies' => $replies,
            'nextCursor' => count($rows) >= self::PAGE && $last !== false ? (int) $last['id'] : null,
            'private' => false,
        ];
    }

    /** @return array{bio: string} */
    public function saveBio(int $viewerId, mixed $bio): array
    {
        $text = SocialPayload::bio($bio);
        $current = $this->repo->bio($viewerId);
        if ($text === $current) {
            return ['bio' => $text, 'moderation' => null];
        }
        if ($text === '') {
            // Smazat bio jde vždy a hned.
            $this->repo->saveBio($viewerId, '');

            return ['bio' => '', 'moderation' => null];
        }
        $this->shield()->assertCanPublish($viewerId, 'profile');
        $job = $this->shield()->submit('bio', (string) $viewerId, $viewerId, 'edit', ['bio' => $text]);
        $moderation = $this->shield()->present($job);
        if ($job['state'] === ModerationState::REJECTED) {
            throw new \App\Safety\Exceptions\ContentRejectedException((array) $moderation);
        }

        // Bio se uloží až po schválení; do té doby platí staré.
        return ['bio' => $this->repo->bio($viewerId), 'moderation' => $job['state'] === ModerationState::APPROVED ? null : $moderation];
    }

    /** @param array<string, mixed> $post */
    private function inAudience(int $viewerId, array $post): bool
    {
        $authorId = (int) $post['author_id'];

        return match ((string) ($post['audience'] ?? 'everyone')) {
            'everyone' => true,
            'friends' => $authorId === $viewerId || in_array($authorId, $this->people->friendIds($viewerId), true),
            default => $authorId === $viewerId,
        };
    }

    /** @param array<string, mixed> $post */
    private function canComment(int $viewerId, array $post): bool
    {
        $authorId = (int) $post['author_id'];

        return $authorId === $viewerId || match ((string) ($post['comment_policy'] ?? 'everyone')) {
            'everyone' => true,
            'friends' => in_array($authorId, $this->people->friendIds($viewerId), true),
            default => false,
        };
    }

    /**
     * Dál sdílet jde jen veřejný příspěvek autora, který sdílení nezakázal.
     *
     * @param array<string, mixed> $post
     * @param array<int, bool> $blocked
     */
    private function canRepost(array $post, array $blocked): bool
    {
        return (string) ($post['audience'] ?? 'everyone') === 'everyone' && !isset($blocked[(int) $post['author_id']]);
    }

    /**
     * Změna publika a komentářů u vlastního příspěvku.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function privacy(int $viewerId, string $uuid, array $input): array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        if ((int) $post['author_id'] !== $viewerId) {
            throw new InvalidArgumentException('Soukromí jde měnit jen u vlastního příspěvku.');
        }
        $audience = isset($input['audience']) ? SocialPayload::audience($input['audience']) : (string) $post['audience'];
        $comments = isset($input['comments']) ? SocialPayload::commentPolicy($input['comments']) : (string) $post['comment_policy'];
        $this->repo->setPrivacy((int) $post['id'], $audience, $comments);

        return $this->single($viewerId, (array) $this->repo->post($uuid));
    }

    /**
     * Úprava vlastního příspěvku: text, lokalita, publikum, komentáře (jen co druh teď dovolí).
     * Klíč location s null lokalitu smaže, chybějící klíč ji nechá.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function edit(int $viewerId, string $uuid, array $input): array
    {
        $post = $this->visiblePost($viewerId, $uuid);
        // Zamítnutý příspěvek jde upravit a poslat znovu ke kontrole (bez nového psaní).
        $editableState = $post['status'] === 'visible' || ($post['moderation_state'] ?? null) === ModerationState::REJECTED;
        if ((int) $post['author_id'] !== $viewerId || !$editableState) {
            throw new SocialNotFound('Příspěvek neexistuje nebo ho nevidíš.');
        }
        $id = (int) $post['id'];
        $voting = in_array($post['kind'], VotingType::KINDS, true);
        $polls = $voting ? $this->repo->polls([$id], $viewerId) : [];
        $type = SocialPostTypes::get((string) $post['kind']);
        $isChallenge = $post['kind'] === 'challenge';
        $challenges = $isChallenge ? $this->repo->challenges()->challenges([$id], $viewerId) : [];
        $isOpponent = $post['kind'] === 'find_opponent';
        $opponents = $isOpponent ? $this->repo->opponents()->opponents([$id], $viewerId) : [];
        $allowed = $type->editable($post, new PresentContext($viewerId, [], $polls, [], $challenges, [], $opponents));
        $fields = [];
        $links = null;
        $edited = false;
        $touched = static fn (string $key): bool => array_key_exists($key, $input);
        foreach (['body' => 'body', 'location' => 'location', 'audience' => 'audience', 'comments' => 'comments'] as $key => $field) {
            if ($touched($key) && !in_array($field, $allowed, true)) {
                throw new InvalidArgumentException('Tohle už po zveřejnění upravit nejde.');
            }
        }
        if ($touched('body')) {
            $body = SocialPayload::body($input['body']);
            if ($body === '' && (in_array($post['kind'], ['text', ...VotingType::KINDS], true) || ($post['kind'] === 'post' && ($this->repo->media([$id])[$id] ?? []) === []))) {
                throw new InvalidArgumentException('Napiš text příspěvku.');
            }
            $type->validateBody($body);
            if ($body !== (string) $post['body']) {
                $fields['body'] = $body;
                $links = [
                    'mentions' => array_values(array_diff($this->people->byHandles(SocialText::mentions($body)), [$viewerId])),
                    'tags' => SocialText::tags($body),
                ];
                $edited = true;
            }
        }
        if ($touched('location')) {
            $location = SocialPayload::location($input['location']);
            $new = [
                'location_name' => $location['name'] ?? null,
                'location_lat' => $location['lat'] ?? null,
                'location_lng' => $location['lng'] ?? null,
            ];
            $same = $new['location_name'] === ($post['location_name'] ?? null)
                && ($new['location_lat'] === null ? null : round((float) $new['location_lat'], 6)) === (($post['location_lat'] ?? null) === null ? null : round((float) $post['location_lat'], 6))
                && ($new['location_lng'] === null ? null : round((float) $new['location_lng'], 6)) === (($post['location_lng'] ?? null) === null ? null : round((float) $post['location_lng'], 6));
            if (!$same) {
                $fields += $new;
                $edited = true;
            }
        }
        if ($touched('audience') && $input['audience'] !== null) {
            $fields['audience'] = SocialPayload::audience($input['audience']);
        }
        if ($touched('comments') && $input['comments'] !== null) {
            $fields['comment_policy'] = SocialPayload::commentPolicy($input['comments']);
        }
        if ($edited) {
            $this->shield()->assertCanPublish($viewerId, 'post');
        }
        $this->repo->updatePost($id, $fields, $links, $edited, $voting && isset($fields['body']), $isChallenge && isset($fields['body']), $isOpponent && isset($fields['audience']));
        if ($edited) {
            // Úprava zveřejněného obsahu jde znovu přes Safety Shield; do schválení ho ostatní nevidí.
            $this->shield()->submit('post', $uuid, $viewerId, 'edit');
        }

        return $this->single($viewerId, (array) $this->repo->post($uuid));
    }

    /**
     * Moje nastavení soukromí; privateProfile je z hlavního účtu (mění se přes /me).
     *
     * @return array{audience: string, comments: string, reposts: bool, activity: bool, privateProfile: bool}
     */
    public function settings(int $userId): array
    {
        return $this->repo->settings($userId) + ['privateProfile' => ($this->people->userById($userId)['visibility'] ?? 'public') === 'private'];
    }

    /**
     * @param array<string, mixed> $input jen pole, která se mění
     * @return array{audience: string, comments: string, reposts: bool, activity: bool, privateProfile: bool}
     */
    public function saveSettings(int $userId, array $input): array
    {
        $settings = $this->repo->settings($userId);
        if (array_key_exists('audience', $input)) {
            $settings['audience'] = SocialPayload::audience($input['audience']);
        }
        if (array_key_exists('comments', $input)) {
            $settings['comments'] = SocialPayload::commentPolicy($input['comments']);
        }
        if (array_key_exists('reposts', $input)) {
            $settings['reposts'] = filter_var($input['reposts'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('activity', $input)) {
            $settings['activity'] = filter_var($input['activity'], FILTER_VALIDATE_BOOLEAN);
        }
        $this->repo->saveSettings($userId, $settings);

        return $this->settings($userId);
    }

    /** @return array<string, mixed> */
    private function visiblePost(int $viewerId, string $uuid): array
    {
        $post = $this->repo->post($uuid);
        $authorId = (int) ($post['author_id'] ?? 0);
        $visible = $post !== null
            && ($post['status'] === 'visible' || $authorId === $viewerId)
            && $this->people->canSee($viewerId, $authorId)
            && $this->inAudience($viewerId, $post);
        if (!$visible) {
            throw new SocialNotFound('Příspěvek neexistuje nebo ho nevidíš.');
        }

        return $post;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function single(int $viewerId, array $row): array
    {
        $like = $this->repo->like((int) $row['id'], $viewerId);
        $row['liked'] = $like !== null;
        $row['my_reaction'] = ($like['photo_path'] ?? null) !== null;
        $row['my_emoji'] = $like['emoji'] ?? null;
        $row = $this->repo->flags((int) $row['id'], $viewerId) + $row;

        return $this->page($viewerId, [$row])['posts'][0];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{posts: list<array<string, mixed>>, nextCursor: ?int}
     */
    private function page(int $viewerId, array $rows): array
    {
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $reactions = $this->repo->photoReactions($ids);
        $emojis = $this->repo->topEmojis($ids);
        $userIds = array_map(static fn (array $r): int => (int) $r['author_id'], $rows);
        foreach ($reactions as $list) {
            foreach ($list as $reaction) {
                $userIds[] = $reaction['user_id'];
            }
        }
        $authors = $this->people->users($userIds);
        $pairs = [];
        foreach ($rows as $r) {
            if ($r['moment_client_id'] !== null) {
                $pairs[] = [(int) $r['author_id'], (string) $r['moment_client_id']];
            }
        }
        $media = $this->people->momentMedia($pairs);
        $postMedia = $this->repo->media($ids);
        $momentPairs = [];
        foreach ($rows as $r) {
            foreach ($postMedia[(int) $r['id']] ?? [] as $item) {
                if ($item['moment_client_id'] !== null) {
                    $momentPairs[] = [(int) $r['author_id'], (string) $item['moment_client_id']];
                }
            }
        }
        $moments = $this->people->moments($momentPairs);
        $pollIds = array_map(static fn (array $r): int => (int) $r['id'], array_filter($rows, static fn (array $r): bool => in_array($r['kind'], VotingType::KINDS, true)));
        $polls = $this->repo->polls(array_values($pollIds), $viewerId);
        $challengeIds = array_map(static fn (array $r): int => (int) $r['id'], array_filter($rows, static fn (array $r): bool => $r['kind'] === 'challenge'));
        $challenges = $this->repo->challenges()->challenges(array_values($challengeIds), $viewerId);
        $topIds = [];
        $hiddenTop = array_flip($this->people->hiddenAuthors($viewerId));
        foreach ($challenges as $c) {
            foreach ($c['top'] as $line) {
                // Stejně jako žebříček: neaktivní a soukromé profily mimo přátele se nezobrazí (pořadí zůstává).
                if ($line['user_id'] === $viewerId || !isset($hiddenTop[$line['user_id']])) {
                    $topIds[] = $line['user_id'];
                }
            }
        }
        $opponentRows = array_values(array_filter($rows, static fn (array $r): bool => $r['kind'] === 'find_opponent'));
        $own = array_map(static fn (array $r): int => (int) $r['id'], array_filter($opponentRows, static fn (array $r): bool => (int) $r['author_id'] === $viewerId));
        $opponents = $this->repo->opponents()->opponents(array_map(static fn (array $r): int => (int) $r['id'], $opponentRows), $viewerId, array_values($own));
        foreach ($opponentRows as $r) {
            // Hráče k přihlášením vidí autor, soupeře autor a přijatý soupeř; ostatním se nenačítají.
            $payload = json_decode((string) $r['payload'], true)['opponent'] ?? [];
            $opponentId = (int) ($payload['opponentId'] ?? 0);
            if ((int) $r['author_id'] === $viewerId) {
                foreach ($opponents[(int) $r['id']]['applicants'] ?? [] as $a) {
                    $topIds[] = $a['user_id'];
                }
            }
            if ($opponentId > 0 && ((int) $r['author_id'] === $viewerId || $opponentId === $viewerId)) {
                $topIds[] = $opponentId;
            }
        }
        $topUsers = $topIds === [] ? [] : $this->people->users($topIds);
        $mentionIds = $this->repo->mentions($ids);
        $mentioned = $this->people->users(array_merge([], ...array_values($mentionIds)));
        $blocked = $this->repo->repostsBlocked(array_values(array_unique(array_map(static fn (array $r): int => (int) $r['author_id'], $rows))));
        $posts = array_map(function (array $r) use ($viewerId, $authors, $media, $polls, $challenges, $topUsers, $opponents, $reactions, $emojis, $postMedia, $moments, $mentionIds, $mentioned, $blocked): array {
            $items = $postMedia[(int) $r['id']] ?? [];
            [$shown, $photo] = $this->forClient($r, $items);
            $out = $this->presentPost($viewerId, $shown, $authors, $media, $polls, $postMedia, $reactions[(int) $r['id']] ?? [], $emojis[(int) $r['id']] ?? [], $challenges, $topUsers, $opponents);
            if ($photo !== null) {
                $out['photo'] = $photo;
            }
            if ($shown['kind'] === 'poll' && $r['kind'] !== 'poll' && $out['poll'] !== null) {
                $out['poll'] = self::legacyPoll($out['poll'], (string) $r['created_at']);
            }
            if ($shown['kind'] === $r['kind'] && $this->clientKnows((string) $r['kind'])) {
                $out += ['media' => self::presentMedia($r, $items, $moments)];
            }

            return $out + [
                'mentions' => self::presentMentions($mentionIds[(int) $r['id']] ?? [], $mentioned),
                'location' => ($r['location_name'] ?? null) === null ? null : [
                    'name' => (string) $r['location_name'],
                    'lat' => ($r['location_lat'] ?? null) === null ? null : (float) $r['location_lat'],
                    'lng' => ($r['location_lng'] ?? null) === null ? null : (float) $r['location_lng'],
                ],
                'editedAt' => ($r['edited_at'] ?? null) === null ? null : self::iso((string) $r['edited_at']),
                'audience' => (string) ($r['audience'] ?? 'everyone'),
                'commentPolicy' => (string) ($r['comment_policy'] ?? 'everyone'),
                'canComment' => $this->canComment($viewerId, $r),
                'canRepost' => (int) $r['author_id'] !== $viewerId && $this->canRepost($r, $blocked),
            ];
        }, $rows);
        $last = end($rows);

        return [
            'posts' => $posts,
            'nextCursor' => count($rows) >= self::PAGE && $last !== false ? (int) $last['id'] : null,
        ];
    }

    /** Druhy, které klient hlásí hlavičkou X-Social-Kinds. Null znamená jen staré druhy. */
    public function setClientKinds(?array $kinds): void
    {
        $this->clientKinds = $kinds === null || $kinds === [] ? null : array_values(array_unique(array_merge(SocialPostTypes::LEGACY, array_map(
            static fn (mixed $k): string => strtolower(trim((string) $k)),
            $kinds
        ))));
    }

    private function clientKnows(string $kind): bool
    {
        return in_array($kind, $this->clientKinds ?? SocialPostTypes::LEGACY, true);
    }

    /**
     * Řádek příspěvku v podobě, kterou klient zná. Neznámý druh nebo druh, který klient nehlásí,
     * se zúží na legacy (text, případně první fotka), jinak na zástupný text.
     *
     * @param array<string, mixed> $r
     * @param list<array<string, mixed>> $items řádky social_post_media
     * @return array{0: array<string, mixed>, 1: ?array{width: int, height: int}} řádek k vykreslení a pole photo
     */
    private function forClient(array $r, array $items): array
    {
        $kind = (string) $r['kind'];
        try {
            $type = SocialPostTypes::get($kind);
        } catch (InvalidArgumentException) {
            return [self::placeholder($r), null];
        }
        if ($this->clientKnows($kind)) {
            return [$r, null];
        }
        $legacy = $type->legacy($r, $items);
        if ($legacy !== 'text' || $kind !== 'post') {
            return [$legacy !== null && in_array($legacy, SocialPostTypes::LEGACY, true) && $legacy !== 'text' ? ['kind' => $legacy] + $r : self::placeholder($r), null];
        }
        if ($items === []) {
            return [['kind' => 'text'] + $r, null];
        }
        $first = null;
        foreach ($items as $item) {
            if ($item['type'] === 'photo') {
                $first = $item;
                break;
            }
        }
        if ($first === null) {
            return [self::placeholder($r), null];
        }
        $body = (string) $r['body'];
        if (count($items) > 1) {
            $body .= ($body === '' ? '' : "\n\n") . '+ další v novějším Dartiqo';
        }

        return [['kind' => 'photo', 'body' => $body] + $r, ['width' => (int) $first['width'], 'height' => (int) $first['height']]];
    }

    /** @param array<string, mixed> $r */
    private static function placeholder(array $r): array
    {
        $text = (string) ($r['body'] ?? '');

        return ['kind' => 'text', 'body' => 'Tenhle příspěvek potřebuje novější Dartiqo.' . ($text === '' ? '' : "\n\n" . $text)] + $r;
    }

    /**
     * Příspěvek v podobě, jakou zná aplikace (SocialPost ve Swiftu).
     *
     * @param array<string, mixed> $r
     * @param array<int, array<string, mixed>> $authors
     * @param array<string, array{video: bool, thumbnail: bool}> $media
     * @param array<int, list<array<string, mixed>>> $postMedia řádky social_post_media podle id příspěvku
     * @param list<array{user_id: int, photo_path: string}> $reactions
     * @return array<string, mixed>
     */
    private function presentPost(int $viewerId, array $r, array $authors, array $media, array $polls, array $postMedia, array $reactions = [], array $emojis = [], array $challenges = [], array $users = [], array $opponents = []): array
    {
        $authorId = (int) $r['author_id'];
        $ctx = new PresentContext($viewerId, $media, $polls, $postMedia, $challenges, $users, $opponents);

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
            'myReaction' => (bool) ($r['my_reaction'] ?? false),
            'myEmoji' => ($r['liked'] ?? false) ? ($r['my_emoji'] ?? '❤️') : null,
            'emojis' => $emojis,
            'reposts' => (int) ($r['repost_count'] ?? 0),
            'reposted' => (bool) ($r['reposted'] ?? false),
            'bookmarked' => (bool) ($r['bookmarked'] ?? false),
            // Posledních pár selfie reakcí. photoKey se mění s každou novou fotkou.
            'reactions' => array_values(array_filter(array_map(static fn (array $x): ?array => isset($authors[$x['user_id']])
                ? ['author' => $authors[$x['user_id']], 'photoKey' => basename($x['photo_path'], '.jpg')]
                : null, $reactions))),
            // Stav kontroly vidí jen autor; u schváleného obsahu null.
            'moderation' => $authorId === $viewerId && ($r['moderation_state'] ?? ModerationState::APPROVED) !== ModerationState::APPROVED
                ? $this->shield()->presentFor('post', (string) $r['uuid'])
                : null,
        ] + ($authorId === $viewerId ? ['editable' => $r['status'] === 'visible' || ($r['moderation_state'] ?? null) === ModerationState::REJECTED ? SocialPostTypes::get((string) $r['kind'])->editable($r, $ctx) : []] : [])
          + SocialPostTypes::get((string) $r['kind'])->present($r, $ctx) + [
            'moment' => null,
            'match' => null,
            'photo' => null,
            'poll' => null,
        ];
    }

    /**
     * @param list<int> $ids
     * @param array<int, array<string, mixed>> $users
     * @return list<array{handle: string, publicId: string}>
     */
    private static function presentMentions(array $ids, array $users): array
    {
        $out = [];
        foreach ($ids as $id) {
            if (isset($users[$id])) {
                $out[] = ['handle' => strtolower((string) $users[$id]['username']), 'publicId' => $users[$id]['publicId']];
            }
        }

        return $out;
    }

    /**
     * Pole media příspěvku. Starý příspěvek s fotkou má jednu položku s adresou dnešní /photo routy.
     *
     * @param array<string, mixed> $r
     * @param list<array<string, mixed>> $items řádky social_post_media
     * @param array<string, array<string, mixed>> $moments řádky Momentů (klíč autor:clientId)
     * @return list<array<string, mixed>>
     */
    private static function presentMedia(array $r, array $items, array $moments): array
    {
        $base = '/api/v1/social/posts/' . $r['uuid'];
        if ($items === [] && ($r['photo_path'] ?? null) !== null) {
            return [[
                'position' => 0, 'type' => 'photo', 'width' => (int) $r['photo_width'], 'height' => (int) $r['photo_height'],
                'durationMs' => null, 'url' => $base . '/photo', 'thumbUrl' => null, 'moment' => null,
            ]];
        }

        return array_map(static function (array $m) use ($r, $base, $moments): array {
            $url = $base . '/media/' . $m['position'];
            $moment = $m['moment_client_id'] === null ? null : ($moments[$r['author_id'] . ':' . $m['moment_client_id']] ?? null);

            return [
                'position' => (int) $m['position'],
                'type' => (string) $m['type'],
                'width' => $m['width'] === null ? null : (int) $m['width'],
                'height' => $m['height'] === null ? null : (int) $m['height'],
                'durationMs' => $m['duration_ms'] === null ? null : (int) $m['duration_ms'],
                // Moment se vydává ze souborů autorova Momentu přes tutéž adresu.
                'url' => $m['path'] !== null || ($moment['video_path'] ?? null) !== null ? $url : null,
                'thumbUrl' => $m['thumb_path'] !== null || ($moment['thumbnail_path'] ?? null) !== null ? $url . '?thumb=1' : null,
                'moment' => $moment === null ? null : MomentRepository::present($moment),
            ];
        }, $items);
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
            // Odpověď nese uuid hlavního komentáře vlákna.
            'parentId' => $r['parent_uuid'] ?? null,
            'likes' => (int) ($r['like_count'] ?? 0),
            'liked' => (bool) ($r['liked'] ?? false),
            'moderation' => $authorId === $viewerId && ($r['moderation_state'] ?? ModerationState::APPROVED) !== ModerationState::APPROVED
                ? $this->shield()->presentFor('comment', (string) $r['uuid'])
                : null,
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
