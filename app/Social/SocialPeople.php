<?php

declare(strict_types=1);

namespace App\Social;

use App\Core\Database;
use App\Repositories\UserRepository;

/**
 * Co Social potřebuje z hlavní DB dartiqo: hráče, kamarády, soukromé profily a Moments.
 * Jen čte, do hlavní DB nic nezapisuje.
 */
final class SocialPeople
{
    /** @var array<int, list<int>> */
    private array $friendCache = [];

    /** @var array<int, list<int>> */
    private array $hiddenCache = [];

    public function __construct(private readonly Database $main)
    {
    }

    /** @return list<int> */
    public function friendIds(int $userId): array
    {
        return $this->friendCache[$userId] ??= array_map('intval', array_column($this->main->fetchAll(
            'SELECT IF(user_low = ?, user_high, user_low) AS id FROM friendships
             WHERE status = \'accepted\' AND (user_low = ? OR user_high = ?)',
            [$userId, $userId, $userId]
        ), 'id'));
    }

    /**
     * Autoři, jejichž příspěvky divák nevidí: zablokovaní a soukromé profily,
     * které nejsou jeho kamarádi.
     *
     * @return list<int>
     */
    public function hiddenAuthors(int $viewerId): array
    {
        return $this->hiddenCache[$viewerId] ??= array_values(array_unique([...$this->loadHiddenAuthors($viewerId), ...$this->blocks()->hiddenFor($viewerId)]));
    }

    /** Blokování (Safety Shield) oběma směry: hráči se navzájem nevidí. */
    public function blockedEitherWay(int $a, int $b): bool
    {
        return $this->blocks()->isBlockedEitherWay($a, $b);
    }

    /** Zablokoval `$blocker` hráče `$blocked` (jen tento směr)? */
    public function hasBlocked(int $blocker, int $blocked): bool
    {
        return in_array($blocked, $this->blocks()->blockedBy($blocker), true);
    }

    /** Hráči v blokaci s divákem (oba směry), bez ohledu na soukromí profilů. @return list<int> */
    public function blockedIds(int $viewerId): array
    {
        return $this->blocks()->hiddenFor($viewerId);
    }

    private ?\App\Safety\Community\BlockService $blocks = null;

    private function blocks(): \App\Safety\Community\BlockService
    {
        return $this->blocks ??= new \App\Safety\Community\BlockService(social_db(), $this->main);
    }

    /** @return list<int> */
    private function loadHiddenAuthors(int $viewerId): array
    {
        $friends = array_flip($this->friendIds($viewerId));
        $hidden = [];
        foreach ($this->main->fetchAll('SELECT id, status, visibility FROM users WHERE status <> \'active\' OR visibility = \'private\'') as $row) {
            $id = (int) $row['id'];
            if ($id === $viewerId) {
                continue;
            }
            if ($row['status'] !== 'active' || !isset($friends[$id])) {
                $hidden[] = $id;
            }
        }

        return $hidden;
    }

    public function canSee(int $viewerId, int $authorId): bool
    {
        return $viewerId === $authorId || !in_array($authorId, $this->hiddenAuthors($viewerId), true);
    }

    /** @return array<string, mixed>|null */
    public function userById(int $id): ?array
    {
        return $this->main->fetch(
            'SELECT id, public_id, username, first_name, last_name, avatar_path, profile_revision, visibility, status
             FROM users WHERE id = :id',
            ['id' => $id]
        );
    }

    /** @return array<string, mixed>|null */
    public function userByPublicId(string $publicId): ?array
    {
        return $this->main->fetch(
            'SELECT id, public_id, username, first_name, last_name, avatar_path, profile_revision, visibility, status
             FROM users WHERE public_id = :p',
            ['p' => $publicId]
        );
    }

    /**
     * Hráči jako v adresáři aplikace (publicId, jméno, fotka), podle id.
     *
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function users(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $rows = $this->main->fetchAll(
            'SELECT id, public_id, username, first_name, last_name, avatar_path, profile_revision
             FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            $ids
        );
        $out = [];
        foreach ($rows as $row) {
            $user = UserRepository::toDirectory($row);
            unset($user['id']);
            $out[(int) $row['id']] = $user;
        }

        return $out;
    }

    /**
     * Kdy byli hráči naposledy v aplikaci: nejnovější použití jejich přihlašovacího tokenu (UTC).
     * Token se zapisuje nejvýš jednou za 5 min, takže čas je přesný jen na minuty.
     *
     * @param list<int> $ids
     * @return array<int, string> id => DATETIME (UTC); kdo token nikdy nepoužil, chybí
     */
    public function lastActive(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->main->fetchAll(
            'SELECT user_id, MAX(last_used_at) AS at FROM api_tokens
             WHERE last_used_at IS NOT NULL AND user_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
             GROUP BY user_id',
            $ids
        ) as $row) {
            $out[(int) $row['user_id']] = (string) $row['at'];
        }

        return $out;
    }

    /** @return array<string, mixed>|null řádek Momentu autora */
    public function moment(int $userId, string $clientId): ?array
    {
        return $this->main->fetch(
            'SELECT * FROM moments WHERE user_id = :u AND client_id = :c',
            ['u' => $userId, 'c' => $clientId]
        );
    }

    /**
     * Které sdílené Moments mají na serveru video a náhled (Moment mohl autor mezitím smazat).
     *
     * @param list<array{0: int, 1: string}> $pairs [user_id, client_id]
     * @return array<string, array{video: bool, thumbnail: bool}> klíč "user:client"
     */
    public function momentMedia(array $pairs): array
    {
        return array_map(static fn (array $row): array => [
            'video' => $row['video_path'] !== null,
            'thumbnail' => $row['thumbnail_path'] !== null,
        ], $this->moments($pairs));
    }

    /**
     * Celé řádky Momentů (média standardního příspěvku). Smazaný Moment chybí.
     *
     * @param list<array{0: int, 1: string}> $pairs [user_id, client_id]
     * @return array<string, array<string, mixed>> klíč "user:client"
     */
    public function moments(array $pairs): array
    {
        if ($pairs === []) {
            return [];
        }
        $where = [];
        $params = [];
        foreach ($pairs as [$userId, $clientId]) {
            $where[] = '(user_id = ? AND client_id = ?)';
            $params[] = $userId;
            $params[] = $clientId;
        }
        $out = [];
        foreach ($this->main->fetchAll('SELECT * FROM moments WHERE ' . implode(' OR ', $where), $params) as $row) {
            $out[$row['user_id'] . ':' . $row['client_id']] = $row;
        }

        return $out;
    }

    /**
     * Aktivní hráči podle handlů (username, bez ohledu na velikost písmen).
     *
     * @param list<string> $handles
     * @return array<string, int> handle malými písmeny => id
     */
    public function byHandles(array $handles): array
    {
        $handles = array_values(array_unique(array_map('strtolower', $handles)));
        if ($handles === []) {
            return [];
        }
        $out = [];
        foreach ($this->main->fetchAll(
            'SELECT id, username FROM users WHERE status = \'active\' AND username IN (' . implode(',', array_fill(0, count($handles), '?')) . ')',
            $handles
        ) as $row) {
            $out[strtolower((string) $row['username'])] = (int) $row['id'];
        }

        return $out;
    }

    /**
     * Která z id jsou aktivní hráči.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public function activeAmong(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return array_map('intval', array_column($this->main->fetchAll(
            'SELECT id FROM users WHERE status = \'active\' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            array_values($ids)
        ), 'id'));
    }

    /**
     * Aktivní hráči, jejichž username (handle pro zmínky) začíná hledaným textem.
     *
     * @param list<int> $following koho sleduje divák
     * @param list<int> $followers kdo sleduje diváka
     * @return list<array<string, mixed>> řádky users
     */
    public function search(int $viewerId, string $q, array $following, array $followers, int $limit = 20): array
    {
        $like = addcslashes($q, '\\%_') . '%';
        $in = static fn (array $ids): string => $ids === [] ? '(NULL)' : '(' . implode(',', array_fill(0, count($ids), '?')) . ')';

        // Pořadí: sleduju, sleduje mě, ostatní; uvnitř skupiny podle username.
        return $this->main->fetchAll(
            'SELECT id, public_id, username, first_name, last_name, avatar_path, profile_revision
             FROM users
             WHERE status = \'active\' AND id <> ? AND username LIKE ?
             ORDER BY CASE WHEN id IN ' . $in($following) . ' THEN 0 WHEN id IN ' . $in($followers) . ' THEN 1 ELSE 2 END, username
             LIMIT ' . max(1, min(50, $limit)),
            [$viewerId, $like, ...$following, ...$followers]
        );
    }
}
