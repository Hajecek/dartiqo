<?php

declare(strict_types=1);

namespace App\Tournaments;

use App\Tournaments\Ingest\Facts;

/** JSON turnaje pro aplikaci (camelCase). Kontakty a zdroje jen ty, které pořadatel zveřejnil. */
final class TournamentPayload
{
    /**
     * @param array<string, mixed> $t
     * @param array{saved: bool, my: ?string, visibility: ?string, going: int, interested: int}|null $state
     * @return array<string, mixed>
     */
    public static function card(array $t, ?array $state = null): array
    {
        $host = $t['primary_source_url'] !== null ? (string) parse_url((string) $t['primary_source_url'], PHP_URL_HOST) : null;

        return [
            'id' => (string) $t['uuid'],
            'title' => (string) $t['title'],
            'dartType' => (string) $t['dart_type'],
            'category' => $t['category'],
            'categoryLabel' => $t['category'] !== null ? (Facts::CATEGORIES[$t['category']] ?? null) : null,
            'status' => (string) $t['status'],
            'startDate' => $t['start_date'],
            'endDate' => $t['end_date'],
            'startTime' => $t['start_time'] !== null ? substr((string) $t['start_time'], 0, 5) : null,
            'timeTbd' => $t['start_time'] === null,
            'timezone' => (string) $t['timezone'],
            'countryCode' => $t['country_code'],
            'region' => $t['region'],
            'city' => $t['city'],
            'venueName' => $t['venue_name'],
            'lat' => $t['lat'] !== null ? (float) $t['lat'] : null,
            'lng' => $t['lng'] !== null ? (float) $t['lng'] : null,
            'geoPrecision' => (string) $t['geo_precision'],
            'distanceKm' => isset($t['distance_km']) && $t['distance_km'] !== null ? round((float) $t['distance_km'], 1) : null,
            'entryFee' => $t['entry_fee'] !== null ? (float) $t['entry_fee'] : null,
            'currency' => $t['currency'],
            'availability' => (string) $t['availability'],
            'isNew' => $t['published_at'] !== null && strtotime((string) $t['published_at'] . ' UTC') > time() - 3 * 86400,
            'source' => $host === null ? null : ['host' => preg_replace('/^www\./', '', $host), 'url' => (string) $t['primary_source_url'], 'type' => (string) ($t['primary_source_type'] ?? 'website')],
            'lastVerifiedAt' => $t['last_checked_at'] !== null ? gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $t['last_checked_at'] . ' UTC')) : null,
            'saved' => (bool) ($state['saved'] ?? false),
            'myStatus' => $state['my'] ?? null,
            'goingCount' => (int) ($state['going'] ?? 0),
            'interestedCount' => (int) ($state['interested'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $t
     * @param array<string, mixed> $extra links, changes, friends, updates, organizer, claim …
     * @return array<string, mixed>
     */
    public static function detail(array $t, ?array $state, array $extra): array
    {
        $address = trim(implode(', ', array_filter([$t['venue_name'], $t['street'], trim(($t['postal_code'] ?? '') . ' ' . ($t['city'] ?? ''))])));
        $dest = $t['lat'] !== null ? $t['lat'] . ',' . $t['lng'] : $address;

        return self::card($t, $state) + [
            'description' => $t['description'],
            'gameFormat' => $t['game_format'],
            'rules' => $t['rules'],
            'registrationTime' => $t['registration_time'] !== null ? substr((string) $t['registration_time'], 0, 5) : null,
            'registrationDeadline' => $t['registration_deadline'] !== null ? gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $t['registration_deadline'] . ' UTC')) : null,
            'district' => $t['district'],
            'street' => $t['street'],
            'postalCode' => $t['postal_code'],
            'address' => $address !== '' ? $address : null,
            'maxPlayers' => $t['max_players'] !== null ? (int) $t['max_players'] : null,
            'prizeMoney' => $t['prize_money'],
            'registrationUrl' => $t['registration_url'],
            'websiteUrl' => $t['website_url'],
            'contact' => $t['contact_public'],
            'organizer' => $extra['organizer'] ?? ($t['organizer_name'] !== null ? ['name' => (string) $t['organizer_name'], 'verified' => false] : null),
            'statusReason' => in_array($t['status'], ['cancelled', 'postponed', 'updated'], true) ? $t['status_reason'] : null,
            'verification' => (string) $t['verification_status'],
            'directionsUrl' => $dest !== '' ? 'https://maps.apple.com/?daddr=' . rawurlencode($dest) : null,
            'posterUrl' => $t['poster_path'] !== null ? '/api/v1/tournaments/' . $t['uuid'] . '/poster' : null,
            'calendarUrl' => '/api/v1/tournaments/' . $t['uuid'] . '/calendar.ics',
            'shareUrl' => '/tournaments/' . $t['uuid'],
            'sources' => $extra['sources'] ?? [],
            'changes' => $extra['changes'] ?? [],
            'friends' => $extra['friends'] ?? [],
            'updates' => $extra['updates'] ?? [],
            'canEdit' => (bool) ($extra['canEdit'] ?? false),
            'claim' => $extra['claim'] ?? null,
            'commentCount' => (int) ($extra['commentCount'] ?? 0),
        ];
    }

    /** iCal jedné akce (Add to Calendar). @param array<string, mixed> $t */
    public static function ics(array $t, string $baseUrl): string
    {
        $esc = static fn (?string $s): string => str_replace(["\\", ';', ',', "\n"], ['\\\\', '\;', '\\,', '\\n'], (string) $s);
        $tz = (string) $t['timezone'];
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Dartiqo//Tournament Hub//CS', 'CALSCALE:GREGORIAN', 'BEGIN:VEVENT',
            'UID:' . $t['uuid'] . '@dartiqo', 'DTSTAMP:' . gmdate('Ymd\THis\Z')];
        if ($t['start_time'] !== null) {
            $start = new \DateTimeImmutable($t['start_date'] . ' ' . $t['start_time'], new \DateTimeZone($tz));
            $lines[] = 'DTSTART:' . $start->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
            $lines[] = 'DTEND:' . $start->modify('+6 hours')->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
        } else {
            $lines[] = 'DTSTART;VALUE=DATE:' . str_replace('-', '', (string) $t['start_date']);
            $lines[] = 'DTEND;VALUE=DATE:' . date('Ymd', strtotime(($t['end_date'] ?? $t['start_date']) . ' +1 day'));
        }
        $lines[] = 'SUMMARY:' . $esc(($t['status'] === 'cancelled' ? 'ZRUŠENO: ' : '') . $t['title']);
        $lines[] = 'LOCATION:' . $esc(implode(', ', array_filter([$t['venue_name'], $t['street'], $t['city']])));
        $lines[] = 'DESCRIPTION:' . $esc(($t['start_time'] === null ? "Čas bude upřesněn.\n" : '') . 'Ověř si informace u pořadatele: ' . ($t['primary_source_url'] ?? ''));
        $lines[] = 'URL:' . $baseUrl . '/tournaments/' . $t['uuid'];
        if ($t['lat'] !== null) {
            $lines[] = 'GEO:' . $t['lat'] . ';' . $t['lng'];
        }
        array_push($lines, 'END:VEVENT', 'END:VCALENDAR');

        return implode("\r\n", array_map(static fn (string $l): string => mb_strcut($l, 0, 900), $lines)) . "\r\n";
    }
}
