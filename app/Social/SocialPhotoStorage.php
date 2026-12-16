<?php

declare(strict_types=1);

namespace App\Social;

use InvalidArgumentException;
use RuntimeException;

/**
 * Fotky příspěvků v storage/social. Každá se znovu uloží jako čistý JPEG
 * (bez EXIF a polohy) a zmenší na nejvýše 1600 px po delší straně.
 */
final class SocialPhotoStorage
{
    public const DIR = 'storage/social';
    public const MAX_BYTES = 12 * 1024 * 1024;
    public const MAX_SIDE = 1600;

    /** @return array{path: string, width: int, height: int} */
    public function store(int $userId, string $uuid, string $tmpFile): array
    {
        $size = (int) @filesize($tmpFile);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Fotka může mít nejvýše 12 MB.');
        }
        // Skutečný typ souboru a rozměry se ověří před dekódováním (ne podle přípony / Content-Type).
        \App\Safety\Media\ImageInspector::assertSafeUpload($tmpFile, self::MAX_BYTES);
        $image = @imagecreatefromstring((string) file_get_contents($tmpFile));
        if ($image === false) {
            throw new InvalidArgumentException('Soubor není platná fotka.');
        }
        $image = $this->upright($image, $tmpFile);
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1.0, self::MAX_SIDE / max($width, $height));
        if ($scale < 1.0) {
            $scaled = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);
            if ($scaled !== false) {
                $image = $scaled;
            }
        }

        $relative = self::DIR . '/' . $userId . '/' . $uuid . '.jpg';
        $target = $this->absolute($relative);
        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Nelze vytvořit složku pro fotky.');
        }
        if (!imagejpeg($image, $target, 84)) {
            throw new RuntimeException('Fotku se nepodařilo uložit.');
        }

        return ['path' => $relative, 'width' => imagesx($image), 'height' => imagesy($image)];
    }

    /**
     * Selfie k lajku: čtverec 480 px ze středu fotky. Jméno nese náhodnou část,
     * takže nová reakce má novou adresu a aplikace nevezme starou z mezipaměti.
     */
    public function storeReaction(int $userId, string $postUuid, string $tmpFile): string
    {
        $size = (int) @filesize($tmpFile);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Fotka může mít nejvýše 12 MB.');
        }
        // Skutečný typ souboru a rozměry se ověří před dekódováním (ne podle přípony / Content-Type).
        \App\Safety\Media\ImageInspector::assertSafeUpload($tmpFile, self::MAX_BYTES);
        $image = @imagecreatefromstring((string) file_get_contents($tmpFile));
        if ($image === false) {
            throw new InvalidArgumentException('Soubor není platná fotka.');
        }
        $image = $this->upright($image, $tmpFile);
        $side = min(imagesx($image), imagesy($image));
        $square = imagecreatetruecolor(480, 480);
        imagecopyresampled($square, $image, 0, 0, intdiv(imagesx($image) - $side, 2), intdiv(imagesy($image) - $side, 2), 480, 480, $side, $side);

        $relative = self::DIR . '/reactions/' . $postUuid . '/' . $userId . '-' . bin2hex(random_bytes(4)) . '.jpg';
        $target = $this->absolute($relative);
        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Nelze vytvořit složku pro reakce.');
        }
        if (!imagejpeg($square, $target, 82)) {
            throw new RuntimeException('Fotku se nepodařilo uložit.');
        }

        return $relative;
    }

    /**
     * Fotka skupiny: čtverec 512 px ze středu, čistý JPEG. Náhodné jméno = nová adresa
     * po každé změně, takže aplikace nevezme starou fotku z mezipaměti.
     */
    public function storeGroupAvatar(int $conversationId, string $tmpFile): string
    {
        $size = (int) @filesize($tmpFile);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Fotka může mít nejvýše 12 MB.');
        }
        \App\Safety\Media\ImageInspector::assertSafeUpload($tmpFile, self::MAX_BYTES);
        $image = @imagecreatefromstring((string) file_get_contents($tmpFile));
        if ($image === false) {
            throw new InvalidArgumentException('Soubor není platná fotka.');
        }
        $image = $this->upright($image, $tmpFile);
        $side = min(imagesx($image), imagesy($image));
        $target = min(512, $side);
        $square = imagecreatetruecolor($target, $target);
        imagecopyresampled($square, $image, 0, 0, intdiv(imagesx($image) - $side, 2), intdiv(imagesy($image) - $side, 2), $target, $target, $side, $side);

        $relative = self::DIR . '/groups/' . $conversationId . '/' . bin2hex(random_bytes(8)) . '.jpg';
        $file = $this->absolute($relative);
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Nelze vytvořit složku pro fotky skupin.');
        }
        if (!imagejpeg($square, $file, 85)) {
            throw new RuntimeException('Fotku se nepodařilo uložit.');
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
            $dir = dirname($this->absolute($relative));
            if (str_contains($relative, '/reactions/')) {
                @rmdir($dir);
            }
        }
    }

    /** Otočí fotku podle EXIF, protože po uložení bez EXIF by ležela bokem. */
    private function upright(\GdImage $image, string $file): \GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($file);
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);

        return $rotated === false ? $image : $rotated;
    }
}
