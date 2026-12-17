<?php

declare(strict_types=1);

namespace App\Fantasy\Club;

use App\Safety\Exceptions\SafetyException;
use App\Safety\SafetyShield;
use App\Fantasy\Support\FantasyException;

/** Logo klubu přes Safety Shield Dartiqo (obsah typu fantasy_logo, viz ClubLogoAdapter). */
final class ShieldLogoModeration implements LogoModeration
{
    public function assertCanPublish(int $userId): void
    {
        try {
            SafetyShield::instance()->assertCanPublish($userId, 'profile');
        } catch (SafetyException $e) {
            throw new FantasyException('PUBLISH_BLOCKED', $e->getMessage(), $e->status());
        }
    }

    public function submit(int $clubId, int $userId, string $pendingPath): array
    {
        $shield = SafetyShield::instance();
        $job = $shield->submit(ClubLogoAdapter::TYPE, (string) $clubId, $userId, 'edit', ['path' => $pendingPath]);

        return ['state' => (string) $job['state'], 'moderation' => $shield->present($job)];
    }
}
