<?php

declare(strict_types=1);

namespace App\Fantasy\Simulation;

use App\Fantasy\Community\Community;

/** Komunita pro simulaci: žádní přátelé, žádné push notifikace (hlavní DB Dartiqo se nepoužije). */
final class SimulationCommunity implements Community
{
    public function friendIds(int $userId): array
    {
        return [];
    }

    public function blockedEitherWay(int $a, int $b): bool
    {
        return false;
    }

    public function users(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[(int) $id] = ['publicId' => 'sim' . $id, 'username' => 'sim' . $id, 'first' => 'Sim', 'last' => (string) $id, 'photo' => null];
        }

        return $out;
    }

    public function userIdByPublicId(string $publicId): ?int
    {
        return preg_match('/^sim(\d+)$/', $publicId, $m) ? (int) $m[1] : null;
    }

    public function push(int $userId, string $title, string $body, array $data): void
    {
    }
}
