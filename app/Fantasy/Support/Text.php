<?php

declare(strict_types=1);

namespace App\Fantasy\Support;

final class Text
{
    /** Písmena s diakritikou; iconv v XAMPPu z „á“ udělá „'a“ a jméno by se rozpadlo na víc slov. */
    private const LATIN = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a', 'ă' => 'a', 'ą' => 'a', 'ǎ' => 'a',
        'ç' => 'c', 'ć' => 'c', 'ĉ' => 'c', 'ċ' => 'c', 'č' => 'c',
        'ď' => 'd', 'đ' => 'd', 'ð' => 'd',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ĕ' => 'e', 'ė' => 'e', 'ę' => 'e', 'ě' => 'e',
        'ĝ' => 'g', 'ğ' => 'g', 'ġ' => 'g', 'ģ' => 'g', 'ǧ' => 'g',
        'ĥ' => 'h',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ĩ' => 'i', 'ī' => 'i', 'ĭ' => 'i', 'į' => 'i', 'ǐ' => 'i', 'ı' => 'i',
        'ĵ' => 'j',
        'ķ' => 'k', 'ǩ' => 'k',
        'ĺ' => 'l', 'ļ' => 'l', 'ľ' => 'l', 'ł' => 'l',
        'ñ' => 'n', 'ń' => 'n', 'ņ' => 'n', 'ň' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ō' => 'o', 'ŏ' => 'o', 'ő' => 'o', 'ơ' => 'o', 'ǒ' => 'o', 'ǫ' => 'o', 'ø' => 'o',
        'ŕ' => 'r', 'ŗ' => 'r', 'ř' => 'r',
        'ś' => 's', 'ŝ' => 's', 'ş' => 's', 'š' => 's', 'ș' => 's',
        'ţ' => 't', 'ť' => 't', 'ț' => 't',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ũ' => 'u', 'ū' => 'u', 'ŭ' => 'u', 'ů' => 'u', 'ű' => 'u', 'ų' => 'u', 'ư' => 'u', 'ǔ' => 'u',
        'ŵ' => 'w',
        'ý' => 'y', 'ÿ' => 'y', 'ŷ' => 'y',
        'ź' => 'z', 'ż' => 'z', 'ž' => 'z',
        'ß' => 'ss',
        'æ' => 'ae',
        'œ' => 'oe',
        'þ' => 'th',
    ];

    /** Malá písmena bez diakritiky a interpunkce, jedna mezera: „Gerwyn  Price“ → „gerwyn price“, „Dimitri Van den Bergh“ → „dimitri van den bergh“. */
    public static function normalizeName(string $name): string
    {
        $name = trim($name);
        if (class_exists(\Transliterator::class)) {
            $t = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
            $name = $t !== null ? (string) $t->transliterate($name) : mb_strtolower($name);
        } else {
            // Samostatná kombinující znaménka (rozložené Unicode) pryč, předkomponovaná písmena převést tabulkou
            $name = strtr((string) preg_replace('/\p{Mn}+/u', '', mb_strtolower($name)), self::LATIN);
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
