<?php

declare(strict_types=1);

namespace App\Fantasy\Club;

use App\Core\Database;
use App\Safety\Adapters\ContentAdapter;
use App\Safety\ContentSnapshot;
use App\Safety\ModerationState;
use App\Safety\Quarantine;

/**
 * Vlastní logo fantasy klubu v Safety Shieldu. Nahrané logo čeká mimo veřejnou adresu (logo_pending_path);
 * po schválení nahradí staré, při zamítnutí se smaže. Report už zveřejněného loga ho při odstranění sundá.
 * Databázi Fantasy otevírá až při použití (instalace bez Fantasy adaptér jen zaregistruje).
 */
final class ClubLogoAdapter implements ContentAdapter
{
    public const TYPE = 'fantasy_logo';

    public function __construct(private ?Database $db = null)
    {
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function snapshot(string $id, ?array $pendingPayload): ?ContentSnapshot
    {
        $club = $this->club($id);
        if ($club === null) {
            return null;
        }
        $path = is_string($pendingPayload['path'] ?? null) ? $pendingPayload['path'] : ($club['logo_path'] ?? null);
        if (!is_string($path) || $path === '') {
            return null;
        }

        return new ContentSnapshot(self::TYPE, $id, (int) $club['user_id'], [], [['field' => 'logo', 'path' => $this->logos()->absolute($path)]]);
    }

    public function apply(string $id, string $state, ?array $pendingPayload): void
    {
        $this->logos()->apply((int) $id, $state, is_string($pendingPayload['path'] ?? null) ? $pendingPayload['path'] : null);
    }

    public function describe(string $id, ?array $pendingPayload): array
    {
        $snapshot = $this->snapshot($id, $pendingPayload);
        $club = $this->club($id);

        return [
            'title' => 'Fantasy club logo' . ($club !== null ? ' – ' . $club['name'] : ''),
            'text' => '',
            'media' => $snapshot === null ? [] : [['kind' => 'image', 'path' => $snapshot->images[0]['path']]],
            'link' => null,
        ];
    }

    public function authorOf(string $id): ?int
    {
        $club = $this->club($id);

        return $club === null ? null : (int) $club['user_id'];
    }

    public function quarantine(string $id, ?array $pendingPayload): void
    {
        $pending = is_string($pendingPayload['path'] ?? null) ? $pendingPayload['path'] : null;
        $club = $this->club($id);
        $path = $pending ?? ($club['logo_path'] ?? null);
        if (is_string($path) && $path !== '') {
            Quarantine::lockAway($this->logos()->absolute($path));
        }
        $this->logos()->apply((int) $id, ModerationState::REMOVED, $pending);
    }

    /** @return array<string, mixed>|null */
    private function club(string $id): ?array
    {
        return $this->db()->fetch('SELECT id, user_id, name, logo_path, logo_pending_path FROM fantasy_clubs WHERE id = ?', [(int) $id]);
    }

    private function db(): Database
    {
        return $this->db ??= fantasy_db();
    }

    private function logos(): ClubLogos
    {
        return new ClubLogos($this->db());
    }
}
