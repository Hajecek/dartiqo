<?php

declare(strict_types=1);

namespace App\Tournaments\Community;

use App\Tournaments\TournamentHub;
use App\Tournaments\TournamentRepository;
use InvalidArgumentException;

/**
 * Snímek turnaje pro sdílení (zpráva, skupina, feed, story). Údaje bere server z databáze,
 * od klienta jen id turnaje. Při zobrazení se stav (zrušeno, nový čas) doplní aktuálně.
 */
final class TournamentShare
{
    /** @var array<string, array<string, mixed>|null> */
    private static array $live = [];

    /** @return array<string, mixed> */
    public static function snapshot(mixed $id): array
    {
        if (!is_string($id) || preg_match('/^[0-9a-f\-]{36}$/', $id) !== 1) {
            throw new InvalidArgumentException('Neplatný turnaj.');
        }
        $t = TournamentHub::instance()->repo->visible($id);
        if ($t === null) {
            throw new InvalidArgumentException('Turnaj nenalezen.');
        }

        return self::fields($t);
    }

    /** @param array<string, mixed> $t @return array<string, mixed> */
    public static function fields(array $t): array
    {
        return [
            'id' => (string) $t['uuid'],
            'title' => (string) $t['title'],
            'dartType' => (string) $t['dart_type'],
            'startDate' => $t['start_date'],
            'endDate' => $t['end_date'],
            'startTime' => $t['start_time'] !== null ? substr((string) $t['start_time'], 0, 5) : null,
            'city' => $t['city'],
            'venueName' => $t['venue_name'],
            'countryCode' => $t['country_code'],
            'status' => (string) $t['status'],
        ];
    }

    /**
     * Aktuální podoba snímku (stav a termín z DB); smazaný/skrytý turnaj zůstane se stavem „unavailable“.
     *
     * @param array<string, mixed>|null $snapshot
     * @return array<string, mixed>|null
     */
    public static function live(?array $snapshot): ?array
    {
        $id = is_string($snapshot['id'] ?? null) ? $snapshot['id'] : null;
        if ($id === null) {
            return null;
        }
        if (!array_key_exists($id, self::$live)) {
            try {
                $t = TournamentHub::instance()->repo->findByUuid($id);
                self::$live[$id] = $t !== null && in_array($t['status'], [...TournamentRepository::VISIBLE, 'archived'], true) ? self::fields($t) : null;
            } catch (\Throwable) {
                self::$live[$id] = $snapshot;
            }
        }

        return self::$live[$id] ?? ['status' => 'unavailable'] + $snapshot;
    }

    /** @param array<string, mixed>|null $s */
    public static function text(?array $s): string
    {
        if ($s === null) {
            return '🎯 Turnaj';
        }
        $date = is_string($s['startDate'] ?? null) ? ' · ' . date('j. n.', strtotime($s['startDate'])) : '';

        return '🎯 ' . (string) ($s['title'] ?? 'Turnaj') . $date . (is_string($s['city'] ?? null) ? ' · ' . $s['city'] : '');
    }
}
