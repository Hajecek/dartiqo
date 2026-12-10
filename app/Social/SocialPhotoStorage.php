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
