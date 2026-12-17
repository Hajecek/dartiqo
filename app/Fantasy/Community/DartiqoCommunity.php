<?php

declare(strict_types=1);

namespace App\Fantasy\Community;

use App\Core\Database;
use App\Services\PushService;
use App\Social\SocialPeople;

/** Skutečná komunita Dartiqo: hlavní DB (friendships, Safety blokace, users) a PushService. */
final class DartiqoCommunity implements Community
{
    private readonly SocialPeople $people;
    private ?PushService $pushService = null;

    public function __construct(private readonly Database $main)
    {
        $this->people = new SocialPeople($main);
    }

    public function friendIds(int $userId): array
    {
        return $this->people->friendIds($userId);
    }

    public function blockedEitherWay(int $a, int $b): bool
    {
        return $this->people->blockedEitherWay($a, $b);
    }

    public function users(array $ids): array
    {
        return $this->people->users($ids);
    }

    public function userIdByPublicId(string $publicId): ?int
    {
        $u = $publicId === '' ? null : $this->people->userByPublicId($publicId);

        return $u === null ? null : (int) $u['id'];
    }

    public function push(int $userId, string $title, string $body, array $data): void
    {
        // Typ „fantasy“ = jedna kategorie push v aplikaci; konkrétní druh nese data.kind
        ($this->pushService ??= new PushService($this->main))->send($userId, $title, $body, 'fantasy', $data);
    }
}
