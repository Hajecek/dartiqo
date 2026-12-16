<?php

declare(strict_types=1);

namespace App\Tournaments\Community;

use App\Core\Database;
use App\Tournaments\Ingest\Facts;
use App\Tournaments\Support\Text;
use InvalidArgumentException;

/** Tournament Radar: preference hráče (lokalita, vzdálenost, typ, dny, startovné, kategorie, země, upozornění). */
final class Preferences
{
    private const FLAGS = ['enabled', 'notify_new', 'notify_changes', 'notify_reminders', 'notify_deadlines', 'notify_friends'];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed> */
    public function get(int $userId): array
    {
        $row = $this->db->fetch('SELECT * FROM tournament_subscriptions WHERE user_id = ?', [$userId]);

        return self::present($row);
    }

    /**
     * @param array<string, mixed> $in
     * @return array<string, mixed>
     */
    public function save(int $userId, array $in): array
    {
        $data = ['user_id' => $userId];
        foreach (self::FLAGS as $flag) {
            $camel = lcfirst(str_replace('_', '', ucwords($flag, '_')));
            $data[$flag] = in_array($in[$camel] ?? $in[$flag] ?? true, [true, 1, '1', 'true'], true) ? 1 : 0;
        }
        $lat = $in['homeLat'] ?? null;
        $lng = $in['homeLng'] ?? null;
        if ($lat !== null && $lat !== '' && (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180)) {
            throw new InvalidArgumentException('Neplatná poloha.');
        }
        $data['home_lat'] = is_numeric($lat) ? round((float) $lat, 4) : null; // ~10 m stačí, přesnější polohu neukládáme
        $data['home_lng'] = is_numeric($lng) ? round((float) $lng, 4) : null;
        $data['home_label'] = Text::clean($in['homeLabel'] ?? null, 96);
        $dist = $in['maxDistanceKm'] ?? null;
        $data['max_distance_km'] = is_numeric($dist) && (int) $dist > 0 && (int) $dist <= 2000 ? (int) $dist : null;
        $type = strtoupper((string) ($in['dartType'] ?? 'ALL'));
        $data['dart_type'] = in_array($type, ['STEEL', 'SOFT', 'ALL'], true) ? $type : 'ALL';
        $days = $in['weekdays'] ?? 0;
        $data['weekdays'] = is_numeric($days) && (int) $days >= 0 && (int) $days <= 127 ? (int) $days : 0;
        $fee = $in['maxEntryFee'] ?? null;
        $data['max_entry_fee'] = is_numeric($fee) && (float) $fee >= 0 ? (float) $fee : null;
        $cats = array_values(array_filter((array) ($in['categories'] ?? []), static fn ($c): bool => is_string($c) && isset(Facts::CATEGORIES[$c])));
        $data['categories'] = json_encode($cats);
        $countries = array_values(array_filter((array) ($in['countries'] ?? []), static fn ($c): bool => is_string($c) && preg_match('/^[A-Z]{2}$/', $c) === 1));
        $data['countries'] = json_encode(array_slice($countries, 0, 20));
        $tz = (string) ($in['timezone'] ?? 'Europe/Prague');
        $data['timezone'] = in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : 'Europe/Prague';
        foreach (['quietFrom' => 'quiet_from', 'quietTo' => 'quiet_to'] as $k => $col) {
            $v = $in[$k] ?? null;
            $data[$col] = is_numeric($v) && (int) $v >= 0 && (int) $v <= 23 ? (int) $v : ($col === 'quiet_from' ? 22 : 8);
        }
        $cols = array_keys($data);
        $this->db->query(
            'INSERT INTO tournament_subscriptions (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ') ON DUPLICATE KEY UPDATE '
            . implode(', ', array_map(static fn (string $c): string => $c . ' = VALUES(' . $c . ')', array_slice($cols, 1))),
            array_values($data)
        );

        return $this->get($userId);
    }

    /** @param array<string, mixed>|null $row @return array<string, mixed> */
    public static function present(?array $row): array
    {
        return [
            'enabled' => $row === null ? false : (bool) $row['enabled'],
            'homeLabel' => $row['home_label'] ?? null,
            'homeLat' => isset($row['home_lat']) ? (float) $row['home_lat'] : null,
            'homeLng' => isset($row['home_lng']) ? (float) $row['home_lng'] : null,
            'maxDistanceKm' => isset($row['max_distance_km']) ? (int) $row['max_distance_km'] : null,
            'dartType' => (string) ($row['dart_type'] ?? 'ALL'),
            'weekdays' => (int) ($row['weekdays'] ?? 0),
            'maxEntryFee' => isset($row['max_entry_fee']) ? (float) $row['max_entry_fee'] : null,
            'categories' => json_decode((string) ($row['categories'] ?? '[]'), true) ?: [],
            'countries' => json_decode((string) ($row['countries'] ?? '[]'), true) ?: [],
            'notifyNew' => (bool) ($row['notify_new'] ?? true),
            'notifyChanges' => (bool) ($row['notify_changes'] ?? true),
            'notifyReminders' => (bool) ($row['notify_reminders'] ?? true),
            'notifyDeadlines' => (bool) ($row['notify_deadlines'] ?? true),
            'notifyFriends' => (bool) ($row['notify_friends'] ?? true),
            'timezone' => (string) ($row['timezone'] ?? 'Europe/Prague'),
            'quietFrom' => (int) ($row['quiet_from'] ?? 22),
            'quietTo' => (int) ($row['quiet_to'] ?? 8),
        ];
    }
}
