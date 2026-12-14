<?php

declare(strict_types=1);

namespace App\Services;

final class AvatarStorage
{
    private const DIR = 'uploads/avatars';
    private const SIZE = 256;
    private const MAX_BYTES = 2 * 1024 * 1024;
    public const PENDING_DIR = 'storage/safety/pending/avatars';

    /**
     * Uloží fotku z data URL (výstup canvasu) a vrátí relativní cestu.
     * Obrázek se vždy znovu zakóduje, takže se do úložiště nedostane nic jiného než čistý JPEG.
     */
    public function storeDataUrl(string $dataUrl, bool $pending = false): string
    {
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw new \InvalidArgumentException('Profilová fotka má neplatný formát.');
        }
        $binary = base64_decode($m[2], true);
        if ($binary === false || strlen($binary) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Profilová fotka může mít nejvýše 2 MB.');
        }
        // Skutečný typ a rozměry ještě před dekódováním (ochrana proti podvrženým a obřím souborům).
        \App\Safety\Media\ImageInspector::assertSafeBinary($binary, self::MAX_BYTES);
        $info = @getimagesizefromstring($binary);
        $source = $info !== false ? @imagecreatefromstring($binary) : false;
        if ($source === false) {
            throw new \InvalidArgumentException('Soubor není platný obrázek.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $target = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled(
            $target,
            $source,
            0,
            0,
            (int) (($width - $side) / 2),
            (int) (($height - $side) / 2),
            self::SIZE,
            self::SIZE,
            $side,
            $side
        );

        // Neschválená fotka jde do neveřejné karantény (storage/safety/pending), veřejná je až po kontrole.
        $folder = $pending ? self::PENDING_DIR : self::DIR;
        $dir = dirname(__DIR__, 2) . '/' . $folder;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Nelze vytvořit složku pro profilové fotky.');
        }
        $relative = $folder . '/' . bin2hex(random_bytes(16)) . '.jpg';
        if (!imagejpeg($target, dirname(__DIR__, 2) . '/' . $relative, 85)) {
            throw new \RuntimeException('Profilovou fotku se nepodařilo uložit.');
        }

        return $relative;
    }

    /** Schválenou fotku z karantény přesune mezi veřejné profilové fotky; vrátí novou cestu. */
    public function promote(string $pendingRelative): ?string
    {
        if (!str_starts_with($pendingRelative, self::PENDING_DIR . '/') || str_contains($pendingRelative, '..')) {
            return null;
        }
        $source = dirname(__DIR__, 2) . '/' . $pendingRelative;
        if (!is_file($source)) {
            return null;
        }
        $dir = dirname(__DIR__, 2) . '/' . self::DIR;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }
        $relative = self::DIR . '/' . bin2hex(random_bytes(16)) . '.jpg';
        if (!@rename($source, dirname(__DIR__, 2) . '/' . $relative)) {
            return null;
        }
        @chmod(dirname(__DIR__, 2) . '/' . $relative, 0644);

        return $relative;
    }

    public function absolute(string $relative): string
    {
        return dirname(__DIR__, 2) . '/' . $relative;
    }

    public function delete(?string $relative): void
    {
        if ($relative === null || (!str_starts_with($relative, self::DIR . '/') && !str_starts_with($relative, self::PENDING_DIR . '/')) || str_contains($relative, '..')) {
            return;
        }
        $file = dirname(__DIR__, 2) . '/' . $relative;
        if (is_file($file)) {
            unlink($file);
        }
    }
}
