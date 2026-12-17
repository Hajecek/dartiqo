<?php

declare(strict_types=1);

namespace App\Fantasy\Support;

final class Text
{
    /** Malá písmena bez diakritiky a interpunkce, jedna mezera: „Gerwyn  Price“ → „gerwyn price“, „Dimitri Van den Bergh“ → „dimitri van den bergh“. */
    public static function normalizeName(string $name): string
    {
        $name = trim($name);
        if (class_exists(\Transliterator::class)) {
            $t = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
            $name = $t !== null ? (string) $t->transliterate($name) : mb_strtolower($name);
        } else {
            $name = mb_strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name));
        }
        $name = (string) preg_replace('/[^a-z0-9]+/', ' ', $name);

        return trim((string) preg_replace('/\s+/', ' ', $name));
    }

    public static function slug(string $value): string
    {
        return str_replace(' ', '-', self::normalizeName($value));
    }

    public static function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
