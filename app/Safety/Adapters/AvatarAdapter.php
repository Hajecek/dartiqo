<?php

declare(strict_types=1);

namespace App\Safety\Adapters;

use App\Core\Database;
use App\Safety\ContentSnapshot;
use App\Safety\ModerationState;
use App\Safety\Quarantine;
use App\Services\AvatarStorage;

/**
 * Profilová fotka. Nahraná fotka čeká v neveřejné karanténě (storage/safety/pending/avatars);
 * po schválení se přesune do uploads/avatars a nahradí starou, při zamítnutí se smaže.
 */
final class AvatarAdapter implements ContentAdapter
{
    public function __construct(private readonly Database $main, private readonly AvatarStorage $avatars = new AvatarStorage())
    {
    }

    public function type(): string
    {
        return 'avatar';
    }

    public function snapshot(string $id, ?array $pendingPayload): ?ContentSnapshot
    {
        $path = is_string($pendingPayload['path'] ?? null) ? $pendingPayload['path'] : null;
        if ($path === null) {
            $user = $this->main->fetch('SELECT avatar_path FROM users WHERE id = ?', [(int) $id]);
            $path = $user['avatar_path'] ?? null;
        }
        if ($path === null) {
            return null;
        }

        return new ContentSnapshot('avatar', $id, (int) $id, [], [['field' => 'avatar', 'path' => $this->avatars->absolute((string) $path)]]);
    }

    public function apply(string $id, string $state, ?array $pendingPayload): void
    {
        $pending = is_string($pendingPayload['path'] ?? null) ? $pendingPayload['path'] : null;
        if ($pending === null) {
            // Kontrola už zveřejněné fotky (report): odstranění fotku sundá.
            if ($state === ModerationState::REMOVED) {
                $user = $this->main->fetch('SELECT avatar_path FROM users WHERE id = ?', [(int) $id]);
                $this->main->query('UPDATE users SET avatar_path = NULL, profile_revision = profile_revision + 1 WHERE id = ?', [(int) $id]);
                $this->avatars->delete($user['avatar_path'] ?? null);
            }

            return;
        }
        if ($state === ModerationState::APPROVED) {
            $public = $this->avatars->promote($pending);
            if ($public === null) {
                return;
            }
            $user = $this->main->fetch('SELECT avatar_path FROM users WHERE id = ?', [(int) $id]);
            $this->main->query('UPDATE users SET avatar_path = ?, profile_revision = profile_revision + 1, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$public, (int) $id]);
            $this->avatars->delete($user['avatar_path'] ?? null);
        } elseif (in_array($state, [ModerationState::REJECTED, ModerationState::REMOVED], true)) {
            $this->avatars->delete($pending);
        }
    }

    public function describe(string $id, ?array $pendingPayload): array
    {
        $snapshot = $this->snapshot($id, $pendingPayload);

        return [
            'title' => 'Profile picture',
            'text' => '',
            'media' => $snapshot === null ? [] : [['kind' => 'image', 'path' => $snapshot->images[0]['path']]],
            'link' => null,
        ];
    }

    public function authorOf(string $id): ?int
    {
        return (int) $id;
    }

    public function quarantine(string $id, ?array $pendingPayload): void
    {
        $pending = is_string($pendingPayload['path'] ?? null) ? $pendingPayload['path'] : null;
        if ($pending !== null) {
            Quarantine::lockAway($this->avatars->absolute($pending));

            return;
        }
        $user = $this->main->fetch('SELECT avatar_path FROM users WHERE id = ?', [(int) $id]);
        if (($user['avatar_path'] ?? null) !== null) {
            Quarantine::lockAway($this->avatars->absolute((string) $user['avatar_path']));
            $this->main->query('UPDATE users SET avatar_path = NULL, profile_revision = profile_revision + 1 WHERE id = ?', [(int) $id]);
        }
    }
}
