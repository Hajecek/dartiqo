<?php

declare(strict_types=1);

namespace App\Safety\Adapters;

use App\Core\Database;
use App\Safety\ContentSnapshot;
use App\Safety\ModerationState;

/**
 * Uživatelské jméno a jméno/příjmení (veřejné v Social).
 * mode pending: nová jména se zapíšou až po schválení (běžná změna profilu).
 * mode applied: jména už platí (registrace při výpadku AI); když je kontrola zamítne,
 *               nahradí se neutrálním jménem, pokud je hráč mezitím nezměnil.
 */
final class ProfileNameAdapter implements ContentAdapter
{
    public function __construct(private readonly Database $main)
    {
    }

    public function type(): string
    {
        return 'profile_name';
    }

    public function snapshot(string $id, ?array $pendingPayload): ?ContentSnapshot
    {
        $user = $this->main->fetch('SELECT username, first_name, last_name FROM users WHERE id = ?', [(int) $id]);
        if ($user === null) {
            return null;
        }
        $username = (string) ($pendingPayload['username'] ?? $user['username']);
        $first = (string) ($pendingPayload['first'] ?? $user['first_name']);
        $last = (string) ($pendingPayload['last'] ?? $user['last_name']);

        return new ContentSnapshot('profile_name', $id, (int) $id, [
            // Podtržítka a číslice ve jméně oddělují slova („fuck_you“, „k0k0t“) — normalizer je rozdělí.
            ['field' => 'username', 'text' => str_replace('_', ' ', $username)],
            ['field' => 'name', 'text' => trim($first . ' ' . $last)],
        ]);
    }

    public function apply(string $id, string $state, ?array $pendingPayload): void
    {
        if ($pendingPayload === null) {
            return;
        }
        $mode = (string) ($pendingPayload['mode'] ?? 'pending');
        $user = $this->main->fetch('SELECT username, first_name, last_name FROM users WHERE id = ?', [(int) $id]);
        if ($user === null) {
            return;
        }
        if ($mode === 'pending' && $state === ModerationState::APPROVED) {
            $username = (string) ($pendingPayload['username'] ?? $user['username']);
            $taken = $this->main->fetch('SELECT 1 FROM users WHERE username = ? AND id <> ?', [$username, (int) $id]);
            if ($taken !== null) {
                return;
            }
            $this->main->query(
                'UPDATE users SET username = ?, first_name = ?, last_name = ?, profile_revision = profile_revision + 1, updated_at = UTC_TIMESTAMP() WHERE id = ?',
                [$username, (string) ($pendingPayload['first'] ?? $user['first_name']), (string) ($pendingPayload['last'] ?? $user['last_name']), (int) $id]
            );

            return;
        }
        if ($mode === 'applied' && in_array($state, [ModerationState::REJECTED, ModerationState::REMOVED], true)
            && strcasecmp((string) $user['username'], (string) ($pendingPayload['username'] ?? '')) === 0) {
            $this->main->query(
                'UPDATE users SET username = ?, first_name = ?, last_name = ?, profile_revision = profile_revision + 1, updated_at = UTC_TIMESTAMP() WHERE id = ?',
                ['player_' . bin2hex(random_bytes(4)), 'Dartiqo', 'Player', (int) $id]
            );
        }
    }

    public function describe(string $id, ?array $pendingPayload): array
    {
        $snapshot = $this->snapshot($id, $pendingPayload);

        return [
            'title' => 'Username / name',
            'text' => $snapshot === null ? '' : '@' . (string) ($pendingPayload['username'] ?? '') . "\n" . $snapshot->texts[1]['text'],
            'media' => [],
            'link' => null,
        ];
    }

    public function authorOf(string $id): ?int
    {
        return (int) $id;
    }

    public function quarantine(string $id, ?array $pendingPayload): void
    {
    }
}
