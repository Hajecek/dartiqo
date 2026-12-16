<?php

declare(strict_types=1);

namespace App\Tournaments\Support;

/** Normalizace textu, URL a podobnost pro deduplikaci. */
final class Text
{
    /** Slova, která v názvu turnaje nic nerozlišují. */
    private const NOISE = ['turnaj', 'turnaje', 'turnaji', 'sipkovy', 'sipky', 'sipek', 'sipkach', 'sipkarsky', 'sipkari', 'sipkarsky',
        'darts', 'dart', 'tournament', 'v', 've', 'na', 'the', 'a', 'o', 'pro', 'open', 'cup', 'pohar', 'steel', 'soft', 'elektronicke', 'klasicke',
        'rocnik', 'rocnik.', 'mezinarodni', 'turnaju', 'sipkarsky'];

    public static function ascii(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $map = ['á' => 'a', 'ä' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'ë' => 'e', 'í' => 'i', 'ĺ' => 'l', 'ľ' => 'l', 'ň' => 'n',
            'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'ř' => 'r', 'ŕ' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ü' => 'u', 'ý' => 'y',
            'ž' => 'z', 'ß' => 'ss', 'ł' => 'l', 'ś' => 's', 'ż' => 'z', 'ź' => 'z', 'ą' => 'a', 'ę' => 'e', 'ć' => 'c', 'ń' => 'n'];

        return strtr($text, $map);
    }

    /** Klíč pro porovnání: bez diakritiky, interpunkce a vícenásobných mezer. */
    public static function key(?string $text): string
    {
        if ($text === null) {
            return '';
        }
        $s = preg_replace('/[^a-z0-9]+/', ' ', self::ascii($text)) ?? '';

        return mb_substr(trim(preg_replace('/\s+/', ' ', $s) ?? ''), 0, 190);
    }

    /** Klíč názvu bez obecných slov (turnaj, šipky, open …) a čísel ročníku. */
    public static function titleKey(string $title): string
    {
        $words = array_filter(explode(' ', self::key($title)), static fn (string $w): bool => $w !== '' && !in_array($w, self::NOISE, true) && preg_match('/^\d{1,2}$/', $w) !== 1 && preg_match('/^(19|20)\d\d$/', $w) !== 1);

        return implode(' ', $words);
    }

    /** Podobnost dvou textů 0–1 (Jaccard nad slovy + similar_text nad celkem). */
    public static function similarity(string $a, string $b): float
    {
        $a = self::titleKey($a);
        $b = self::titleKey($b);
        if ($a === '' || $b === '') {
            return 0.0;
        }
        if ($a === $b) {
            return 1.0;
        }
        $wa = array_unique(explode(' ', $a));
        $wb = array_unique(explode(' ', $b));
        $inter = count(array_intersect($wa, $wb));
        $union = count(array_unique(array_merge($wa, $wb)));
        $jaccard = $union === 0 ? 0.0 : $inter / $union;
        similar_text($a, $b, $percent);

        return round(max($jaccard, $percent / 100 * 0.9), 3);
    }

    /** Normalizovaná URL: https, malá doména bez www, bez sledovacích parametrů a koncového lomítka. */
    public static function normalizeUrl(string $url): string
    {
        $parts = parse_url(trim($url));
        if ($parts === false || !isset($parts['host'])) {
            return mb_strtolower(trim($url));
        }
        $host = preg_replace('/^(www|m|mbasic|web)\./', '', mb_strtolower($parts['host'])) ?? '';
        $path = rtrim($parts['path'] ?? '', '/');
        $query = '';
        if (isset($parts['query'])) {
            parse_str($parts['query'], $q);
            foreach (array_keys($q) as $k) {
                if (preg_match('/^(utm_|fbclid|gclid|ref|refsrc|__)/i', (string) $k) === 1) {
                    unset($q[$k]);
                }
            }
            ksort($q);
            $query = $q === [] ? '' : '?' . http_build_query($q);
        }

        return $host . $path . $query;
    }

    public static function urlHash(string $url): string
    {
        return hash('sha256', self::normalizeUrl($url));
    }

    /** Facebook event id z URL (facebook.com/events/123…), jinak null. */
    public static function facebookEventId(string $url): ?string
    {
        return preg_match('#facebook\.com/events/(?:[^/]+/)?(\d{6,25})#i', $url, $m) === 1 ? $m[1] : null;
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /** Text bez HTML, řídicích znaků a s omezenou délkou. */
    public static function clean(mixed $value, int $max): ?string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return null;
        }
        $s = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
        $s = trim(preg_replace('/[ \t]+/u', ' ', $s) ?? '');

        return $s === '' ? null : mb_substr($s, 0, $max);
    }
}
