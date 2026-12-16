<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

use App\Core\Database;
use App\Tournaments\TournamentSettings;

/**
 * Plán vyhledávání: dotazy podle země, kraje, města, typu šipek a jazyka v tournament_search_queries.
 * Rotace bere nejdéle nespuštěné (pak podle priority), takže se postupně pokryjí všechny regiony.
 * Časové vymezení (měsíc, rok, víkend) se k dotazu doplní až při spuštění podle aktuálního data.
 */
final class QueryPlanner
{
    public function __construct(private readonly Database $db, private readonly TournamentSettings $settings)
    {
    }

    /** Vygeneruje (idempotentně) plán pro zapnuté země. Vrací počet nových dotazů. */
    public function plan(): int
    {
        $added = 0;
        foreach ($this->settings->list('countries') as $code) {
            $country = Regions::country($code);
            if ($country === null) {
                continue;
            }
            $lang = $country['language'];
            $terms = Regions::TERMS[$lang] ?? Regions::TERMS['en'];
            $filter = $this->settings->list('regions_filter');
            $i = 0;
            foreach ($country['regions'] as $region => $cities) {
                if ($filter !== [] && !in_array($region, $filter, true)) {
                    continue;
                }
                // Web: kraj × několik výrazů (rotují se po krajích, aby se nevolalo stále totéž).
                foreach ([0, 2, 3] as $offset) {
                    [$term, $type] = $terms[($i + $offset) % count($terms)];
                    $added += $this->add($term . ' ' . $region, 'web', $code, $region, null, $type, $lang, 60);
                }
                // Steel zvlášť v každém kraji (web i veřejné události na Facebooku).
                foreach ($terms as [$term, $type]) {
                    if ($type === 'STEEL') {
                        $added += $this->add($term . ' ' . $region, 'web', $code, $region, null, 'STEEL', $lang, 65);
                        $added += $this->add('site:facebook.com/events ' . $term . ' ' . $region, 'facebook', $code, $region, null, 'STEEL', $lang, 60);
                        break;
                    }
                }
                foreach ($cities as $j => $city) {
                    [$term, $type] = $terms[($i + $j) % count($terms)];
                    $added += $this->add($term . ' ' . $city, 'web', $code, $region, $city, $type, $lang, $j === 0 ? 55 : 45);
                    // Facebook: události a příspěvky v daném městě.
                    $added += $this->add('site:facebook.com/events ' . $terms[0][0] . ' ' . $city, 'facebook', $code, $region, $city, null, $lang, $j === 0 ? 60 : 50);
                    $added += $this->add('site:facebook.com ' . $term . ' ' . $city, 'facebook', $code, $region, $city, $type, $lang, 40);
                }
                $i++;
            }
            // Celostátní varianty včetně anglických.
            foreach ($terms as [$term, $type]) {
                $added += $this->add($term . ' ' . $country['name'], 'web', $code, null, null, $type, $lang, 70);
                $added += $this->add('site:facebook.com/events ' . $term . ' ' . $country['name'], 'facebook', $code, null, null, $type, $lang, 55);
            }
            foreach (Regions::TERMS['en'] as [$term, $type]) {
                $added += $this->add($term . ' ' . ($code === 'CZ' ? 'Czech Republic' : ($code === 'SK' ? 'Slovakia' : $code)), 'web', $code, null, null, $type, 'en', 50);
            }
        }

        return $added;
    }

    public function add(string $query, string $channel, ?string $country, ?string $region, ?string $city, ?string $type, ?string $lang, int $priority, string $origin = 'plan'): int
    {
        $query = trim(preg_replace('/\s+/u', ' ', $query) ?? '');
        if ($query === '' || mb_strlen($query) > 255) {
            return 0;
        }

        return $this->db->query(
            'INSERT IGNORE INTO tournament_search_queries (query, query_hash, channel, country_code, region, city, dart_type, language, origin, priority) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$query, hash('sha256', mb_strtolower($query)), $channel, $country, $region, $city, $type, $lang, $origin, max(0, min(100, $priority))]
        )->rowCount();
    }

    /**
     * Další dotazy k provedení: nikdy nespuštěné první, pak nejdéle nespuštěné; vlastní dotazy admina mají přednost.
     *
     * @return list<array<string, mixed>>
     */
    public function next(string $channel, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }
        $countries = $this->settings->list('countries');
        $focus = $this->settings->string('focus_dart_type');
        $focus = in_array($focus, ['STEEL', 'SOFT'], true) ? $focus : '';
        $in = $countries === [] ? "''" : implode(',', array_fill(0, count($countries), '?'));

        return $this->db->fetchAll(
            "SELECT * FROM tournament_search_queries WHERE active = 1 AND channel = ? AND (country_code IS NULL OR country_code IN ({$in}))
             ORDER BY (origin = 'custom') DESC, last_run_at IS NOT NULL, (dart_type <=> ?) DESC, last_run_at ASC, priority DESC, id ASC LIMIT " . (int) $limit,
            [$channel, ...$countries, $focus === '' ? '-' : $focus]
        );
    }

    /** Text dotazu s časovým vymezením podle data běhu (měsíc a rok; každé třetí spuštění „víkend“). */
    public static function withDate(array $q, int $now): string
    {
        $lang = (string) ($q['language'] ?? 'cs');
        $runs = (int) ($q['runs'] ?? 0);
        $month = (int) date('n', $now);
        $year = (int) date('Y', $now);
        if ($runs % 3 === 2) {
            $suffix = match ($lang) { 'sk' => 'tento víkend', 'en' => 'this weekend', default => 'tento víkend' };
        } elseif ($runs % 3 === 1) {
            $next = $month === 12 ? 1 : $month + 1;
            $suffix = Regions::month($next, $lang) . ' ' . ($month === 12 ? $year + 1 : $year);
        } else {
            $suffix = Regions::month($month, $lang) . ' ' . $year;
        }

        return $q['query'] . ' ' . $suffix;
    }

    /** @param array<string, mixed> $q */
    public function done(array $q, int $results, int $new): void
    {
        $this->db->query(
            'UPDATE tournament_search_queries SET runs = runs + 1, results_total = results_total + ?, new_total = new_total + ?, last_run_at = ? WHERE id = ?',
            [$results, $new, gmdate('Y-m-d H:i:s'), (int) $q['id']]
        );
    }
}
