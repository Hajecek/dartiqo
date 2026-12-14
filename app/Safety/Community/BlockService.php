<?php

declare(strict_types=1);

namespace App\Safety\Community;

use App\Core\Database;
use InvalidArgumentException;

/**
 * Blokování hráčů a skrytí jednotlivého obsahu.
 * Blokování platí oběma směry: hráči neuvidí příspěvky, Stories ani profil toho druhého,
 * nemůžou komentovat jeho obsah a vzájemné sledování se zruší. Blokovaný se o blokování nedozví.
 */
final class BlockService
{
    /** @var array<int, list<int>> */
    private static array $cache = [];

    public function __construct(private readonly Database $social, private readonly Database $main)
    {
    }

    public function block(int $blockerId, string $publicId): void
    {
        $target = $this->target($blockerId, $publicId);
        $this->social->query('INSERT IGNORE INTO user_blocks (blocker_id, blocked_id) VALUES (?, ?)', [$blockerId, $target]);
        $this->social->query('DELETE FROM social_follows WHERE (follower_id = ? AND followee_id = ?) OR (follower_id = ? AND followee_id = ?)', [$blockerId, $target, $target, $blockerId]);
        self::$cache = [];
    }

    public function unblock(int $blockerId, string $publicId): void
    {
        $target = $this->target($blockerId, $publicId);
        $this->social->query('DELETE FROM user_blocks WHERE blocker_id = ? AND blocked_id = ?', [$blockerId, $target]);
        self::$cache = [];
    }

    /** Koho jsem zablokoval (pro seznam v nastavení). @return list<int> */
    public function blockedBy(int $userId): array
    {
        return array_map('intval', array_column($this->social->fetchAll('SELECT blocked_id FROM user_blocks WHERE blocker_id = ? ORDER BY created_at DESC', [$userId]), 'blocked_id'));
    }

    /** Hráči, které nemám vidět: koho jsem zablokoval i kdo zablokoval mě. @return list<int> */
    public function hiddenFor(int $userId): array
    {
        return self::$cache[$userId] ??= array_values(array_unique(array_map('intval', array_column($this->social->fetchAll(
            'SELECT blocked_id AS id FROM user_blocks WHERE blocker_id = ? UNION SELECT blocker_id AS id FROM user_blocks WHERE blocked_id = ?',
            [$userId, $userId]
        ), 'id'))));
    }

    public function isBlockedEitherWay(int $a, int $b): bool
    {
        return in_array($b, $this->hiddenFor($a), true);
    }

    public function hide(int $userId, string $type, string $id): void
    {
        if (!in_array($type, ['post', 'story', 'comment'], true)) {
            throw new InvalidArgumentException('Tohle skrýt nejde.');
        }
        $this->social->query('INSERT IGNORE INTO user_hidden_content (user_id, content_type, content_id) VALUES (?, ?, ?)', [$userId, $type, mb_substr($id, 0, 64)]);
    }

    public function unhide(int $userId, string $type, string $id): void
    {
        $this->social->query('DELETE FROM user_hidden_content WHERE user_id = ? AND content_type = ? AND content_id = ?', [$userId, $type, $id]);
    }

    /** @return list<string> */
    public function hiddenContent(int $userId, string $type): array
    {
        return array_map('strval', array_column($this->social->fetchAll('SELECT content_id FROM user_hidden_content WHERE user_id = ? AND content_type = ?', [$userId, $type]), 'content_id'));
    }

    public static function forget(): void
    {
        self::$cache = [];
    }

    private function target(int $blockerId, string $publicId): int
    {
        $row = $this->main->fetch('SELECT id FROM users WHERE public_id = ?', [$publicId]);
        if ($row === null) {
            throw new InvalidArgumentException('Hráč neexistuje.');
        }
        if ((int) $row['id'] === $blockerId) {
            throw new InvalidArgumentException('Sám sebe zablokovat nejde.');
        }

        return (int) $row['id'];
    }
}
