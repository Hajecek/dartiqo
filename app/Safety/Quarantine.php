<?php

declare(strict_types=1);

namespace App\Safety;

/**
 * Neveřejné úložiště médií Safety Shieldu (storage/safety, celé za „Require all denied“):
 *  - pending/: nahrané profilové fotky, které ještě nebyly schválené,
 *  - critical/: soubory u podezření na kritické porušení (mimo běžné cesty, práva 0600,
 *    nevydává je žádná routa, ani autorovi; přístup jen přes server podle eskalačního postupu).
 */
final class Quarantine
{
    public const ROOT = 'storage/safety';

    public static function root(): string
    {
        return dirname(__DIR__, 2) . '/' . self::ROOT;
    }

    public static function dir(string $sub): string
    {
        $dir = self::root() . '/' . $sub;
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new \RuntimeException('Nelze vytvořit složku karantény.');
        }

        return $dir;
    }

    public static function absolute(string $relative): string
    {
        return dirname(__DIR__, 2) . '/' . $relative;
    }

    public static function isQuarantined(string $relative): bool
    {
        return str_starts_with($relative, self::ROOT . '/');
    }

    /** Přesune soubor do critical/ a vrátí relativní cestu (nebo null, když soubor není). */
    public static function lockAway(string $absolute): ?string
    {
        if (!is_file($absolute)) {
            return null;
        }
        $name = hash('sha256', $absolute . microtime()) . '.bin';
        $target = self::dir('critical') . '/' . $name;
        if (!@rename($absolute, $target)) {
            if (!@copy($absolute, $target)) {
                return null;
            }
            @unlink($absolute);
        }
        @chmod($target, 0600);

        return self::ROOT . '/critical/' . $name;
    }

    public static function delete(?string $relative): void
    {
        if ($relative !== null && self::isQuarantined($relative) && !str_contains($relative, '..')) {
            @unlink(self::absolute($relative));
        }
    }
}
