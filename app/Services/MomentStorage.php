<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Videa a náhledy Momentů. Leží v storage/moments, kam web nepustí,
 * takže je server vydává jen přihlášenému majiteli.
 */
final class MomentStorage
{
    public const DIR = 'storage/moments';
    public const MAX_VIDEO_BYTES = 30 * 1024 * 1024;
    public const MAX_THUMB_BYTES = 2 * 1024 * 1024;

    /** Uloží nahrané video (MP4/MOV) a vrátí relativní cestu. */
    public function storeVideo(int $userId, string $clientId, string $tmpFile): string
    {
        $size = (int) @filesize($tmpFile);
        if ($size <= 0 || $size > self::MAX_VIDEO_BYTES) {
            throw new \InvalidArgumentException('Video může mít nejvýše 30 MB.');
        }
        $head = (string) file_get_contents($tmpFile, false, null, 4, 4);
        if ($head !== 'ftyp') {
            throw new \InvalidArgumentException('Soubor není video MP4.');
        }

        return $this->move($userId, $clientId . '.mp4', $tmpFile);
    }

    /** Uloží náhled jako čistý JPEG a vrátí relativní cestu. */
    public function storeThumbnail(int $userId, string $clientId, string $tmpFile): string
    {
        $size = (int) @filesize($tmpFile);
        if ($size <= 0 || $size > self::MAX_THUMB_BYTES) {
            throw new \InvalidArgumentException('Náhled může mít nejvýše 2 MB.');
        }
        $image = @imagecreatefromstring((string) file_get_contents($tmpFile));
        if ($image === false) {
            throw new \InvalidArgumentException('Náhled není platný obrázek.');
        }
        $relative = $this->relative($userId, $clientId . '.jpg');
        $this->ensureDir(dirname($this->absolute($relative)));
        if (!imagejpeg($image, $this->absolute($relative), 82)) {
            throw new RuntimeException('Náhled se nepodařilo uložit.');
        }

        return $relative;
    }

    public function absolute(string $relative): string
    {
        return dirname(__DIR__, 2) . '/' . $relative;
    }

    public function delete(?string $relative): void
    {
        if ($relative !== null && $relative !== '' && str_starts_with($relative, self::DIR . '/')) {
            @unlink($this->absolute($relative));
        }
    }

    private function move(int $userId, string $name, string $tmpFile): string
    {
        $relative = $this->relative($userId, $name);
        $target = $this->absolute($relative);
        $this->ensureDir(dirname($target));
        $moved = is_uploaded_file($tmpFile) ? move_uploaded_file($tmpFile, $target) : copy($tmpFile, $target);
        if (!$moved) {
            throw new RuntimeException('Video se nepodařilo uložit.');
        }

        return $relative;
    }

    private function relative(int $userId, string $name): string
    {
        return self::DIR . '/' . $userId . '/' . $name;
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Nelze vytvořit složku pro Moments.');
        }
    }
}
