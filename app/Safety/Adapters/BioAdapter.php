<?php

declare(strict_types=1);

namespace App\Safety\Adapters;

use App\Core\Database;
use App\Safety\ContentSnapshot;
use App\Safety\ModerationState;

/** Bio na profilu Social. Nové bio se uloží až po schválení; do té doby zůstává staré. */
final class BioAdapter implements ContentAdapter
{
    public function __construct(private readonly Database $social)
    {
    }

    public function type(): string
    {
        return 'bio';
    }

    public function snapshot(string $id, ?array $pendingPayload): ?ContentSnapshot
    {
        $text = is_string($pendingPayload['bio'] ?? null) ? $pendingPayload['bio'] : null;
        if ($text === null) {
            $row = $this->social->fetch('SELECT bio FROM social_profiles WHERE user_id = ?', [(int) $id]);
            $text = (string) ($row['bio'] ?? '');
        }

        return new ContentSnapshot('bio', $id, (int) $id, [['field' => 'bio', 'text' => $text]]);
    }

    public function apply(string $id, string $state, ?array $pendingPayload): void
    {
        if (!is_string($pendingPayload['bio'] ?? null)) {
            if ($state === ModerationState::REMOVED) {
                $this->social->query('UPDATE social_profiles SET bio = \'\' WHERE user_id = ?', [(int) $id]);
            }

            return;
        }
        if ($state === ModerationState::APPROVED) {
            $this->social->query(
                'INSERT INTO social_profiles (user_id, bio) VALUES (?, ?) ON DUPLICATE KEY UPDATE bio = VALUES(bio)',
                [(int) $id, $pendingPayload['bio']]
            );
        } elseif ($state === ModerationState::REMOVED) {
            $this->social->query('UPDATE social_profiles SET bio = \'\' WHERE user_id = ? AND bio = ?', [(int) $id, $pendingPayload['bio']]);
        }
    }

    public function describe(string $id, ?array $pendingPayload): array
    {
        return ['title' => 'Profile bio', 'text' => (string) ($this->snapshot($id, $pendingPayload)?->combinedText() ?? ''), 'media' => [], 'link' => null];
    }

    public function authorOf(string $id): ?int
    {
        return (int) $id;
    }

    public function quarantine(string $id, ?array $pendingPayload): void
    {
    }
}
