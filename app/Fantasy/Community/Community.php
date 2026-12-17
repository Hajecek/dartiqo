<?php

declare(strict_types=1);

namespace App\Fantasy\Community;

/**
 * Most z fantasy modulu do existující komunity Dartiqo (hlavní DB): přátelé, blokace, adresář hráčů a push.
 * Fantasy si nezakládá vlastní přátele, chat ani notifikační kanál. V testech se podvrhne (hlavní DB se nepoužije).
 */
interface Community
{
    /** Potvrzení přátelé uživatele. @return list<int> */
    public function friendIds(int $userId): array;

    /** Blokace v Safety Shield v kterémkoli směru. */
    public function blockedEitherWay(int $a, int $b): bool;

    /**
     * Hráči jako v adresáři aplikace (publicId, username, first, last, photo).
     *
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function users(array $ids): array;

    /** Push na zařízení uživatele přes existující PushService (FCM). @param array<string, string> $data */
    /** Interní id uživatele podle veřejného id (publicId) z aplikace; neznámý = null. */
    public function userIdByPublicId(string $publicId): ?int;

    public function push(int $userId, string $title, string $body, array $data): void;
}
