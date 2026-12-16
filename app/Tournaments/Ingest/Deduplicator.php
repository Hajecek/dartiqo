<?php

declare(strict_types=1);

namespace App\Tournaments\Ingest;

use App\Tournaments\Geo\Distance;
use App\Tournaments\Support\Text;
use App\Tournaments\TournamentRepository;

/**
 * Skóre shody dvou turnajů 0–1 z externího ID, URL, názvu, termínu, města, místa, GPS, organizátora,
 * typu šipek a času začátku. Různý typ šipek nebo čas začátku ve stejném místě a dni = samostatné turnaje.
 */
final class Deduplicator
{
    /**
     * @param array<string, mixed> $facts nová fakta (Facts::normalize)
     * @param array<string, mixed> $row existující turnaj
     * @return array{score: float, reasons: list<string>}
     */
    public static function score(array $facts, array $row): array
    {
        $reasons = [];
        $score = 0.0;
        $start = $facts['start_date'];
        $rowStart = $row['start_date'];
        if ($start !== null && $rowStart !== null) {
            if ($start === $rowStart) {
                $score += 0.3;
                $reasons[] = 'stejné datum';
            } else {
                $aEnd = $facts['end_date'] ?? $start;
                $bEnd = $row['end_date'] ?? $rowStart;
                if ($start <= $bEnd && $rowStart <= $aEnd) {
                    $score += 0.22;
                    $reasons[] = 'překrývající se termín';
                } elseif (abs(strtotime($start) - strtotime($rowStart)) <= 86400) {
                    $score += 0.08;
                    $reasons[] = 'termín ±1 den';
                } else {
                    return ['score' => 0.0, 'reasons' => ['jiný termín']];
                }
            }
        }
        $cityA = Text::key($facts['city'] ?? null);
        $cityB = (string) ($row['city_normalized'] ?? '');
        if ($cityA !== '' && $cityB !== '') {
            if ($cityA === $cityB) {
                $score += 0.2;
                $reasons[] = 'stejné město';
            } else {
                $score -= 0.35;
                $reasons[] = 'jiné město';
            }
        }
        $venueA = Text::key($facts['venue_name'] ?? null);
        $venueB = (string) ($row['venue_normalized'] ?? '');
        if ($venueA !== '' && $venueB !== '') {
            if ($venueA === $venueB || Text::similarity($venueA, $venueB) >= 0.8 || str_contains($venueA, $venueB) || str_contains($venueB, $venueA)) {
                $score += 0.15;
                $reasons[] = 'stejné místo konání';
            } else {
                $score -= 0.1;
                $reasons[] = 'jiné místo konání';
            }
        }
        if (($facts['lat'] ?? null) !== null && ($row['lat'] ?? null) !== null && ($row['geo_precision'] ?? '') !== 'city') {
            $km = Distance::km((float) $facts['lat'], (float) $facts['lng'], (float) $row['lat'], (float) $row['lng']);
            if ($km < 0.3) {
                $score += 0.1;
                $reasons[] = 'GPS do 300 m';
            } elseif ($km > 30) {
                $score -= 0.2;
                $reasons[] = 'GPS dál než 30 km';
            }
        }
        $sim = Text::similarity((string) $facts['title'], (string) $row['title']);
        $score += 0.35 * $sim;
        // Stejný výrazný název ve stejném termínu: skoro jistě stejná akce (série jako „Regional (Brno)“ se liší místem v názvu).
        $keyA = Text::titleKey((string) $facts['title']);
        if ($keyA !== '' && $keyA === Text::titleKey((string) $row['title']) && mb_strlen($keyA) >= 8 && $start !== null && $start === $rowStart) {
            $score += 0.25;
            $reasons[] = 'shodný název';
        }
        $reasons[] = 'podobnost názvu ' . round($sim * 100) . ' %';
        if (($facts['organizer_name'] ?? null) !== null && ($row['organizer_name'] ?? null) !== null && Text::key($facts['organizer_name']) === Text::key($row['organizer_name'])) {
            $score += 0.1;
            $reasons[] = 'stejný organizátor';
        }
        $typeA = $facts['dart_type'] ?? 'UNKNOWN';
        $typeB = $row['dart_type'] ?? 'UNKNOWN';
        if ($typeA !== 'UNKNOWN' && $typeB !== 'UNKNOWN' && $typeA !== $typeB && $typeA !== 'BOTH' && $typeB !== 'BOTH') {
            $score -= 0.35;
            $reasons[] = 'jiný typ šipek';
        }
        $timeA = $facts['start_time'] ?? null;
        $timeB = TournamentRepository::value($row, 'start_time');
        if ($timeA !== null && $timeB !== null) {
            $diff = abs(strtotime('2000-01-01 ' . $timeA) - strtotime('2000-01-01 ' . $timeB));
            if ($diff >= 2 * 3600) {
                $score -= 0.3;
                $reasons[] = 'jiný čas začátku';
            } elseif ($diff === 0 && $start !== null && $start === $rowStart) {
                $score += 0.1;
                $reasons[] = 'stejný čas začátku';
            }
        }

        // Jiný typ šipek nebo čas začátku: nikdy automaticky nesloučit, nanejvýš nabídnout adminovi.
        if (in_array('jiný typ šipek', $reasons, true) || in_array('jiný čas začátku', $reasons, true)) {
            $score = min($score, 0.7);
        }

        return ['score' => round(max(0.0, min(1.0, $score)), 3), 'reasons' => $reasons];
    }

    /**
     * Nejlepší shoda mezi kandidáty.
     *
     * @param array<string, mixed> $facts
     * @param list<array<string, mixed>> $rows
     * @return array{row: array<string, mixed>|null, score: float, reasons: list<string>}
     */
    public static function best(array $facts, array $rows): array
    {
        $best = ['row' => null, 'score' => 0.0, 'reasons' => []];
        foreach ($rows as $row) {
            $r = self::score($facts, $row);
            if ($r['score'] > $best['score']) {
                $best = ['row' => $row, 'score' => $r['score'], 'reasons' => $r['reasons']];
            }
        }

        return $best;
    }
}
