<?php

declare(strict_types=1);

namespace App\Fantasy\Club;

use App\Core\Database;
use App\Fantasy\Support\FantasyException;
use App\Safety\Media\ImageInspector;
use App\Safety\ModerationState;

/**
 * Vlastní logo klubu: obrázek místo emblému.
 *
 *  - Nahraný soubor se ověří (skutečný typ, rozměry) a znovu zakóduje na čtverec 512 px (čistý JPEG bez metadat).
 *  - Ostatní ho uvidí až po kontrole obsahu (LogoModeration); do té doby mají emblém, majitel vidí „čeká na schválení“.
 *  - Soubory leží mimo veřejnou složku, vydává je API; klub se soukromím „Nikdo“ logo ostatním neukazuje.
 *  - Emblém zůstává: je to záloha, když logo není nebo ho kontrola zamítne.
 */
final class ClubLogos
{
    public const DIR = 'storage/fantasy/logos';
    public const MAX_BYTES = 8 * 1024 * 1024;
    private const SIZE = 512;

    public function __construct(private readonly Database $db, private readonly ?LogoModeration $moderation = null)
    {
    }

    /**
     * Majitel nahraje logo. Vrátí stav: schválené hned, nebo čekající na kontrolu.
     *
     * @return array{logo: ?string, logo_pending: bool, state: string, moderation: array<string, mixed>|null}
     */
    public function upload(int $userId, string $tmpFile): array
    {
        $club = $this->ownClub($userId);
        $moderation = $this->moderation ?? throw new \LogicException('Chybí kontrola obsahu.');
        $moderation->assertCanPublish($userId);
        $path = $this->store((int) $club['id'], $tmpFile);
        $old = $club['logo_pending_path'] ?? null;
        $this->db->update('fantasy_clubs', ['logo_pending_path' => $path], 'id = :wid', ['wid' => (int) $club['id']]);
        // Předchozí čekající logo už nikdo neuvidí
        if (is_string($old) && $old !== '' && $old !== $path) {
            $this->delete($old);
        }
        try {
            $result = $moderation->submit((int) $club['id'], $userId, $path);
        } catch (\Throwable $e) {
            $this->db->query('UPDATE fantasy_clubs SET logo_pending_path = NULL WHERE id = ? AND logo_pending_path = ?', [(int) $club['id'], $path]);
            $this->delete($path);
            throw $e;
        }
        if ($result['state'] === ModerationState::REJECTED) {
            throw new FantasyException('LOGO_REJECTED', 'Logo neodpovídá pravidlům komunity Dartiqo.', 422, ['moderation' => $result['moderation']]);
        }
        $fresh = $this->ownClub($userId);

        return ['logo' => self::url($fresh, true), 'logo_pending' => self::pending($fresh), 'state' => $result['state'], 'moderation' => $result['moderation']];
    }

    /** Majitel odebere logo (i čekající); klub se vrátí k emblému. */
    public function remove(int $userId): void
    {
        $club = $this->ownClub($userId);
        $this->db->update('fantasy_clubs', ['logo_path' => null, 'logo_pending_path' => null], 'id = :wid', ['wid' => (int) $club['id']]);
        $this->delete($club['logo_path'] ?? null);
        $this->delete($club['logo_pending_path'] ?? null);
    }

    /**
     * Rozhodnutí kontroly (volá adaptér Safety Shieldu). Idempotentní; ke starší verzi, kterou už nahradila
     * novější, se nic nepromítne.
     */
    public function apply(int $clubId, string $state, ?string $pendingPath): void
    {
        $club = $this->db->fetch('SELECT id, logo_path, logo_pending_path FROM fantasy_clubs WHERE id = ?', [$clubId]);
        if ($club === null) {
            $this->delete($pendingPath);

            return;
        }
        if ($pendingPath === null) {
            // Report na zveřejněné logo
            if (in_array($state, [ModerationState::REMOVED, ModerationState::REJECTED], true) && $club['logo_path'] !== null) {
                $this->db->update('fantasy_clubs', ['logo_path' => null], 'id = :wid', ['wid' => $clubId]);
                $this->delete($club['logo_path']);
            }

            return;
        }
        $current = $club['logo_pending_path'] === $pendingPath;
        if ($state === ModerationState::APPROVED) {
            if (!$current) {
                return;
            }
            $this->db->update('fantasy_clubs', ['logo_path' => $pendingPath, 'logo_pending_path' => null], 'id = :wid', ['wid' => $clubId]);
            if ($club['logo_path'] !== null && $club['logo_path'] !== $pendingPath) {
                $this->delete($club['logo_path']);
            }
        } elseif (in_array($state, [ModerationState::REJECTED, ModerationState::REMOVED], true)) {
            if ($current) {
                $this->db->update('fantasy_clubs', ['logo_pending_path' => null], 'id = :wid', ['wid' => $clubId]);
            }
            if ($club['logo_path'] === $pendingPath) {
                $this->db->update('fantasy_clubs', ['logo_path' => null], 'id = :wid', ['wid' => $clubId]);
            }
            $this->delete($pendingPath);
        }
    }

    /**
     * Soubor schváleného loga pro diváka, nebo null (bez loga / skryté soukromím).
     */
    public function fileFor(int $clubId, int $viewerUserId): ?string
    {
        $club = $this->db->fetch("SELECT user_id, logo_path, profile_visibility FROM fantasy_clubs WHERE id = ? AND status = 'ACTIVE'", [$clubId]);
        if ($club === null || !is_string($club['logo_path']) || $club['logo_path'] === '') {
            return null;
        }
        if ((int) $club['user_id'] !== $viewerUserId && $club['profile_visibility'] === 'NOBODY') {
            return null;
        }
        $file = $this->absolute($club['logo_path']);

        return is_file($file) ? $file : null;
    }

    /**
     * Adresa schváleného loga pro payload klubu, nebo null. `$owner` = vidí ho majitel (soukromí neplatí).
     * Adresa se mění s každým novým logem, takže aplikace nevezme staré z mezipaměti.
     *
     * @param array<string, mixed> $club řádek fantasy_clubs (stačí id, logo_path, profile_visibility)
     */
    public static function url(array $club, bool $owner = false): ?string
    {
        $path = $club['logo_path'] ?? null;
        if (!is_string($path) || $path === '' || !isset($club['id'])) {
            return null;
        }
        if (!$owner && ($club['profile_visibility'] ?? 'FRIENDS') === 'NOBODY') {
            return null;
        }

        return '/api/v1/fantasy/clubs/' . (int) $club['id'] . '/logo?v=' . substr(sha1($path), 0, 10);
    }

    /** @param array<string, mixed> $club */
    public static function pending(array $club): bool
    {
        return is_string($club['logo_pending_path'] ?? null) && $club['logo_pending_path'] !== '';
    }

    public function absolute(string $relative): string
    {
        return dirname(__DIR__, 3) . '/' . $relative;
    }

    /** @return array<string, mixed> */
    private function ownClub(int $userId): array
    {
        return $this->db->fetch("SELECT * FROM fantasy_clubs WHERE user_id = ? AND status = 'ACTIVE'", [$userId])
            ?? throw FantasyException::notFound('Fantasy klub nemáš.');
    }

    private function store(int $clubId, string $tmpFile): string
    {
        try {
            ImageInspector::assertSafeUpload($tmpFile, self::MAX_BYTES);
        } catch (\InvalidArgumentException $e) {
            throw FantasyException::invalid('INVALID_LOGO', $e->getMessage());
        }
        $image = @imagecreatefromstring((string) file_get_contents($tmpFile));
        if ($image === false) {
            throw FantasyException::invalid('INVALID_LOGO', 'Soubor není platný obrázek.');
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $side = min($w, $h);
        $target = min(self::SIZE, $side);
        $square = imagecreatetruecolor($target, $target);
        imagefill($square, 0, 0, imagecolorallocate($square, 11, 11, 15));
        imagecopyresampled($square, $image, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $target, $target, $side, $side);

        $relative = self::DIR . '/' . $clubId . '/' . bin2hex(random_bytes(12)) . '.jpg';
        $file = $this->absolute($relative);
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Nelze vytvořit složku pro loga klubů.');
        }
        if (!imagejpeg($square, $file, 88)) {
            throw new \RuntimeException('Logo se nepodařilo uložit.');
        }

        return $relative;
    }

    private function delete(?string $relative): void
    {
        if (!is_string($relative) || $relative === '' || !str_starts_with($relative, self::DIR . '/') || str_contains($relative, '..')) {
            return;
        }
        $file = $this->absolute($relative);
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
