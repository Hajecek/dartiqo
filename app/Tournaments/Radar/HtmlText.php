<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

/**
 * Z HTML: strukturované události (JSON-LD schema.org Event), odkazy na RSS/iCal a čitelný text
 * s odkazy pro extrakci. Žádný kód stránky se nespouští.
 */
final class HtmlText
{
    /** @return list<array<string, mixed>> schema.org Event objekty */
    public static function jsonLdEvents(string $html): array
    {
        $events = [];
        if (preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m) < 1) {
            return [];
        }
        foreach ($m[1] as $block) {
            $data = json_decode(trim(html_entity_decode($block)), true);
            if (!is_array($data)) {
                continue;
            }
            $stack = isset($data['@graph']) && is_array($data['@graph']) ? $data['@graph'] : (array_is_list($data) ? $data : [$data]);
            foreach ($stack as $item) {
                $type = $item['@type'] ?? null;
                $types = is_array($type) ? $type : [$type];
                if (is_array($item) && array_intersect($types, ['Event', 'SportsEvent']) !== []) {
                    $events[] = $item;
                }
            }
        }

        return $events;
    }

    /**
     * Schema.org Event → fakta (bez AI). Typ šipek jen z textu události.
     *
     * @param array<string, mixed> $e
     * @return array<string, mixed>
     */
    public static function eventFacts(array $e, string $pageUrl): array
    {
        $start = is_string($e['startDate'] ?? null) ? $e['startDate'] : null;
        $end = is_string($e['endDate'] ?? null) ? $e['endDate'] : null;
        $loc = is_array($e['location'] ?? null) ? (array_is_list($e['location']) ? ($e['location'][0] ?? []) : $e['location']) : [];
        $addr = is_array($loc['address'] ?? null) ? $loc['address'] : [];
        $geo = is_array($loc['geo'] ?? null) ? $loc['geo'] : [];
        $offers = is_array($e['offers'] ?? null) ? (array_is_list($e['offers']) ? ($e['offers'][0] ?? []) : $e['offers']) : [];
        $org = is_array($e['organizer'] ?? null) ? (array_is_list($e['organizer']) ? ($e['organizer'][0] ?? []) : $e['organizer']) : [];
        $text = (string) ($e['name'] ?? '') . ' ' . (string) ($e['description'] ?? '');
        $status = (string) ($e['eventStatus'] ?? '');

        return [
            'title' => $e['name'] ?? null,
            'description' => is_string($e['description'] ?? null) ? mb_substr(strip_tags($e['description']), 0, 300) : null,
            'dart_type' => self::dartType($text),
            'start_date' => $start !== null ? substr($start, 0, 10) : null,
            'end_date' => $end !== null ? substr($end, 0, 10) : null,
            'start_time' => $start !== null && preg_match('/T(\d{2}:\d{2})/', $start, $t) === 1 && $t[1] !== '00:00' ? $t[1] : null,
            'country_code' => is_string($addr['addressCountry'] ?? null) ? $addr['addressCountry'] : null,
            'region' => $addr['addressRegion'] ?? null,
            'city' => $addr['addressLocality'] ?? null,
            'venue_name' => $loc['name'] ?? null,
            'street' => $addr['streetAddress'] ?? null,
            'postal_code' => $addr['postalCode'] ?? null,
            'lat' => $geo['latitude'] ?? null,
            'lng' => $geo['longitude'] ?? null,
            'organizer_name' => $org['name'] ?? null,
            'website_url' => $org['url'] ?? null,
            'registration_url' => $offers['url'] ?? null,
            'entry_fee' => $offers['price'] ?? null,
            'currency' => $offers['priceCurrency'] ?? null,
            'availability' => 'unknown',
            'event_status' => str_contains($status, 'Cancelled') ? 'cancelled' : (str_contains($status, 'Postponed') || str_contains($status, 'Rescheduled') ? 'postponed' : 'scheduled'),
            'source_url' => is_string($e['url'] ?? null) && str_starts_with($e['url'], 'http') ? $e['url'] : $pageUrl,
            'confidence' => null,
        ];
    }

    public static function dartType(string $text): string
    {
        $t = mb_strtolower($text);
        $steel = preg_match('/\bsteel|ocelov|klasick[éeá] šip/u', $t) === 1;
        $soft = preg_match('/\bsoft|elektronick|e-dart|automat/u', $t) === 1;

        return $steel && $soft ? 'BOTH' : ($steel ? 'STEEL' : ($soft ? 'SOFT' : 'UNKNOWN'));
    }

    /** Je text o šipkách? (filtr obecných kalendářů a RSS) */
    public static function isDarts(string $text): bool
    {
        return preg_match('/šip(k|e)|šíp(k|o)|\bdart|sipk|sipek|sipka/iu', $text) === 1;
    }

    /** @return list<array{url: string, kind: string}> RSS/Atom/iCal odkazy ze stránky */
    public static function feeds(string $html, string $base): array
    {
        $out = [];
        if (preg_match_all('#<link[^>]+>#i', $html, $m) > 0) {
            foreach ($m[0] as $tag) {
                if (preg_match('#type=["\'](application/(rss|atom)\+xml|text/calendar)["\']#i', $tag, $t) === 1 && preg_match('#href=["\']([^"\']+)#i', $tag, $h) === 1) {
                    $out[] = ['url' => \App\Tournaments\Support\SafeHttp::resolveRelative($base, html_entity_decode($h[1])), 'kind' => str_contains($t[1], 'calendar') ? 'calendar' : 'rss'];
                }
            }
        }
        if (preg_match_all('#href=["\']([^"\']+\.ics(\?[^"\']*)?)["\']#i', $html, $m2) > 0) {
            foreach ($m2[1] as $href) {
                $out[] = ['url' => \App\Tournaments\Support\SafeHttp::resolveRelative($base, html_entity_decode($href)), 'kind' => 'calendar'];
            }
        }

        return array_values(array_unique($out, SORT_REGULAR));
    }

    /** Čitelný text stránky s absolutními odkazy, max. $max znaků. */
    public static function text(string $html, string $base, int $max = 24000): string
    {
        $html = preg_replace('#<(script|style|noscript|svg|iframe|template|head)\b.*?</\1>#is', ' ', $html) ?? '';
        $html = preg_replace('#<(nav|footer)\b.*?</\1>#is', ' ', $html) ?? $html;
        $html = preg_replace_callback('#<a\b[^>]*href=["\']([^"\'\#][^"\']*)["\'][^>]*>(.*?)</a>#is', static function (array $m) use ($base): string {
            $label = trim(strip_tags($m[2]));
            $url = \App\Tournaments\Support\SafeHttp::resolveRelative($base, html_entity_decode($m[1]));

            return $label === '' ? ' ' : ' ' . $label . ' [' . $url . '] ';
        }, $html) ?? $html;
        $html = preg_replace('#<(br|/p|/div|/li|/tr|/h\d)[^>]*>#i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text) ?? $text;
        $text = preg_replace("/\n\s*\n+/", "\n", $text) ?? $text;

        return mb_substr(trim($text), 0, $max);
    }
}
