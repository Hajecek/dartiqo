<?php

declare(strict_types=1);

namespace App\Safety\Adapters;

use App\Core\Database;
use App\Safety\ContentSnapshot;
use App\Safety\ModerationState;

/**
 * Nahlášený profil jako celek: jméno, bio a profilová fotka v jedné kontrole.
 * Odstranění sundá bio a fotku; jméno nahradí neutrálním (stejně jako zamítnutá registrace).
 */
final class ProfileAdapter implements ContentAdapter
{
    public function __construct(
        private readonly Database $main,
        private readonly ProfileNameAdapter $names,
        private readonly BioAdapter $bio,
        private readonly AvatarAdapter $avatar,
    ) {
    }

    public function type(): string
    {
        return 'profile';
    }

    public function snapshot(string $id, ?array $pendingPayload): ?ContentSnapshot
    {
        $names = $this->names->snapshot($id, null);
        if ($names === null) {
            return null;
        }
        $bio = $this->bio->snapshot($id, null);
        $avatar = $this->avatar->snapshot($id, null);

        return new ContentSnapshot('profile', $id, (int) $id, [...$names->texts, ...($bio?->texts ?? [])], $avatar?->images ?? []);
    }

    public function apply(string $id, string $state, ?array $pendingPayload): void
    {
        if ($state !== ModerationState::REMOVED) {
            return;
        }
        $this->bio->apply($id, ModerationState::REMOVED, null);
        $this->avatar->apply($id, ModerationState::REMOVED, null);
        $user = $this->main->fetch('SELECT username FROM users WHERE id = ?', [(int) $id]);
        if ($user !== null) {
            $this->names->apply($id, ModerationState::REMOVED, ['mode' => 'applied', 'username' => (string) $user['username']]);
        }
    }

    public function describe(string $id, ?array $pendingPayload): array
    {
        $snapshot = $this->snapshot($id, null);

        return [
            'title' => 'Profile',
            'text' => $snapshot === null ? '' : PostAdapter::preview($snapshot),
            'media' => $snapshot === null ? [] : array_map(static fn (array $i): array => ['kind' => 'image', 'path' => $i['path']], $snapshot->images),
            'link' => null,
        ];
    }

    public function authorOf(string $id): ?int
    {
        return $this->main->fetch('SELECT 1 FROM users WHERE id = ?', [(int) $id]) === null ? null : (int) $id;
    }

    public function quarantine(string $id, ?array $pendingPayload): void
    {
        $this->avatar->quarantine($id, null);
    }
}
