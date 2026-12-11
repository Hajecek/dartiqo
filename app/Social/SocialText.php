<?php

declare(strict_types=1);

namespace App\Social;

/** Zmínky (@handle) a hashtagy (#tag) v textu příspěvku. */
final class SocialText
{
    /** @return list<string> handly bez @, malými písmeny, bez duplicit */
    public static function mentions(string $body): array
    {
        preg_match_all('/(?<![\p{L}\p{N}_.])@([a-z0-9_.]{3,30})/iu', $body, $m);

        return array_values(array_unique(array_map('strtolower', $m[1])));
    }

    /** @return list<string> tagy bez #, malými písmeny, bez duplicit */
    public static function tags(string $body): array
    {
        preg_match_all('/(?<![\p{L}\p{N}_])#([\p{L}\p{N}_]{1,40})/u', $body, $m);

        return array_values(array_unique(array_map('mb_strtolower', $m[1])));
    }
}
