<?php

declare(strict_types=1);

namespace App\Tournaments\Geo;

use App\Core\Database;
use App\Tournaments\Support\SafeHttp;

/**
 * Geocoding adres přes OpenStreetMap Nominatim (nebo vlastní instanci v TOURNAMENTS_GEOCODER_URL).
 * Výsledek se cachuje, dotazy jdou nejvýš 1× za sekundu (podmínky Nominatim). Přesnost se rozlišuje:
 * address = ulice a číslo, venue = nalezené místo, city = jen střed města. Bez výsledku nic (žádné odhady).
 */
final class Geocoder
{
    private static float $lastCall = 0.0;

    /** @var (callable(string): ?array{lat: float, lng: float, type: string})|null */
    private $lookup = null;

    public function __construct(private readonly Database $db)
    {
    }

    /** Testy: náhradní vyhledávání. */
    public function setLookup(callable $fn): void
    {
        $this->lookup = $fn;
    }

    /**
     * @param array<string, mixed> $t turnaj
     * @return array{lat: float, lng: float, precision: string}|null
     */
    public function locate(array $t): ?array
    {
        $country = strtolower((string) ($t['country_code'] ?? ''));
        $city = trim((string) ($t['city'] ?? ''));
        if ($city === '') {
            return null;
        }
        $attempts = [];
        if (($t['street'] ?? null) !== null) {
            $attempts[] = [trim($t['street'] . ', ' . ($t['postal_code'] ?? '') . ' ' . $city), 'address'];
        }
        if (($t['venue_name'] ?? null) !== null) {
            $attempts[] = [trim($t['venue_name'] . ', ' . $city), 'venue'];
        }
        $attempts[] = [$city . ($t['region'] ? ', ' . $t['region'] : ''), 'city'];
        foreach ($attempts as [$query, $precision]) {
            $hit = $this->query($query, $country);
            if ($hit === null) {
                continue;
            }
            // Místo, které Nominatim našel jen jako obec, není přesná poloha podniku.
            if ($precision !== 'city' && in_array($hit['type'], ['city', 'town', 'village', 'municipality', 'administrative', 'county', 'state'], true)) {
                continue;
            }

            return ['lat' => $hit['lat'], 'lng' => $hit['lng'], 'precision' => $precision];
        }

        return null;
    }

    /** @return array{lat: float, lng: float, type: string}|null */
    private function query(string $query, string $country): ?array
    {
        $key = hash('sha256', $country . '|' . mb_strtolower($query));
        $cached = $this->db->fetch('SELECT lat, lng, precision_level FROM tournament_geocode_cache WHERE query_hash = ?', [$key]);
        if ($cached !== null) {
            return $cached['lat'] === null ? null : ['lat' => (float) $cached['lat'], 'lng' => (float) $cached['lng'], 'type' => (string) $cached['precision_level'] === 'city' ? 'city' : 'place'];
        }
        $hit = $this->lookup !== null ? ($this->lookup)($query . ($country !== '' ? ' [' . $country . ']' : '')) : $this->nominatim($query, $country);
        $this->db->query(
            'INSERT IGNORE INTO tournament_geocode_cache (query_hash, query, lat, lng, precision_level) VALUES (?, ?, ?, ?, ?)',
            [$key, mb_substr($query, 0, 400), $hit['lat'] ?? null, $hit['lng'] ?? null, $hit === null ? 'none' : (in_array($hit['type'], ['city', 'town', 'village', 'municipality', 'administrative'], true) ? 'city' : 'venue')]
        );

        return $hit;
    }

    /** @return array{lat: float, lng: float, type: string}|null */
    private function nominatim(string $query, string $country): ?array
    {
        $wait = 1.05 - (microtime(true) - self::$lastCall);
        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }
        self::$lastCall = microtime(true);
        $base = rtrim((string) (getenv('TOURNAMENTS_GEOCODER_URL') ?: 'https://nominatim.openstreetmap.org'), '/');
        $url = $base . '/search?' . http_build_query(['q' => $query, 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => $country, 'accept-language' => 'cs']);
        $res = SafeHttp::get($url, ['timeout' => 10, 'max_bytes' => 200_000, 'accept' => 'application/json']);
        if ($res['status'] !== 200) {
            throw new \RuntimeException('Geocoder HTTP ' . $res['status']);
        }
        $json = json_decode($res['body'], true);
        $first = is_array($json) ? ($json[0] ?? null) : null;
        if (!is_array($first) || !is_numeric($first['lat'] ?? null) || !is_numeric($first['lon'] ?? null)) {
            return null;
        }

        return ['lat' => round((float) $first['lat'], 6), 'lng' => round((float) $first['lon'], 6), 'type' => (string) ($first['addresstype'] ?? $first['type'] ?? 'place')];
    }
}
