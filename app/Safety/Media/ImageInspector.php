<?php

declare(strict_types=1);

namespace App\Safety\Media;

use InvalidArgumentException;

/**
 * Bezpečné čtení obrázků: skutečný typ podle obsahu (ne podle přípony nebo hlavičky klienta),
 * velikost souboru, rozměry před dekódováním (ochrana proti „dekompresní bombě“) a příprava
 * zmenšené kopie pro moderaci (JPEG bez metadat jako data URL).
 */
final class ImageInspector
{
    public const MAX_BYTES = 12 * 1024 * 1024;
    public const MAX_PIXELS = 40_000_000;
    public const MAX_SIDE = 12_000;
    public const ALLOWED = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'image/heif'];
    private const MODERATION_SIDE = 1024;

    /**
     * Ověří nahraný obrázek ještě před dekódováním. Vrátí skutečný MIME.
     *
     * @throws InvalidArgumentException s hláškou pro hráče
     */
    public static function assertSafeUpload(string $file, int $maxBytes = self::MAX_BYTES): string
    {
        $size = (int) @filesize($file);
        if ($size <= 0 || $size > $maxBytes) {
            throw new InvalidArgumentException('Fotka může mít nejvýše ' . (int) round($maxBytes / 1048576) . ' MB.');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        if (!in_array($mime, self::ALLOWED, true)) {
            throw new InvalidArgumentException('Soubor není podporovaná fotka.');
        }
        $info = @getimagesize($file);
        if ($info === false) {
            throw new InvalidArgumentException('Soubor není platná fotka.');
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) {
            throw new InvalidArgumentException('Fotka má příliš velké rozměry.');
        }

        return $mime;
    }

    /** Stejná kontrola pro obrázek v paměti (data URL profilové fotky). */
    public static function assertSafeBinary(string $binary, int $maxBytes = self::MAX_BYTES): void
    {
        if ($binary === '' || strlen($binary) > $maxBytes) {
            throw new InvalidArgumentException('Fotka může mít nejvýše ' . (int) round($maxBytes / 1048576) . ' MB.');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($binary);
        if (!in_array($mime, self::ALLOWED, true)) {
            throw new InvalidArgumentException('Soubor není podporovaná fotka.');
        }
        $info = @getimagesizefromstring($binary);
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new InvalidArgumentException('Soubor není platná fotka.');
        }
    }

    /**
     * Zmenšená kopie pro moderační API jako data URL (JPEG, bez EXIF), nebo null u nečitelného souboru.
     */
    public static function dataUrl(string $file): ?string
    {
        $jpeg = self::moderationJpeg($file);

        return $jpeg === null ? null : 'data:image/jpeg;base64,' . base64_encode($jpeg);
    }

    /** Zmenšený JPEG (nejvýš 1024 px), uložený do $target; pro OCR a pro API. */
    public static function moderationJpeg(string $file, ?string $target = null): ?string
    {
        if (!is_file($file)) {
            return null;
        }
        $info = @getimagesize($file);
        if ($info === false || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }
        $image = @imagecreatefromstring((string) file_get_contents($file));
        if ($image === false) {
            return null;
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1.0, self::MODERATION_SIDE / max($width, $height));
        if ($scale < 1.0) {
            $scaled = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);
            if ($scaled !== false) {
                $image = $scaled;
            }
        }
        ob_start();
        imagejpeg($image, null, 82);
        $jpeg = (string) ob_get_clean();
        if ($target !== null) {
            file_put_contents($target, $jpeg);
        }

        return $jpeg === '' ? null : $jpeg;
    }
}
