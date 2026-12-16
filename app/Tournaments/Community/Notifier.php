<?php

declare(strict_types=1);

namespace App\Tournaments\Community;

use App\Core\Database;
use App\Services\PushService;
use App\Tournaments\Geo\Distance;
use App\Tournaments\TournamentRepository;

/**
 * Tournament Radar upozornění. Nejdřív se zapíšou do tournament_notifications (unikátní klíč na hráče
 * brání duplicitám), odeslání respektuje nastavení hráče a noční klid v jeho časovém pásmu.
 */
final class Notifier
{
    private const WEEKDAYS = [1 => 'v pondělí', 2 => 'v úterý', 3 => 've středu', 4 => 've čtvrtek', 5 => 'v pátek', 6 => 'v sobotu', 7 => 'v neděli'];

    /** @var (callable(int, string, string, string, array<string, string>): void)|null */
    private $sender = null;

    public function __construct(private readonly Database $db, private readonly Database $main)
    {
    }

    /** Testy: náhradní odesílání push. */
    public function setSender(callable $fn): void
    {
        $this->sender = $fn;
    }

    /** Nový publikovaný turnaj: hráči, jejichž Radar mu odpovídá. */
    public function published(int $tournamentId): int
    {
        $t = $this->db->fetch('SELECT * FROM tournaments WHERE id = ?', [$tournamentId]);
        if ($t === null || !in_array($t['status'], ['published', 'updated'], true) || (int) $t['is_test'] === 1) {
            return 0;
        }
        $count = 0;
        foreach ($this->db->fetchAll('SELECT * FROM tournament_subscriptions WHERE enabled = 1 AND notify_new = 1') as $sub) {
            $match = self::matches($t, $sub);
            if ($match === null) {
                continue;
            }
            $type = $t['dart_type'] === 'UNKNOWN' ? '' : $t['dart_type'] . ' ';
            $where = $match['km'] !== null ? round($match['km']) . ' km od tebe' : 'v ' . ($t['city'] ?? 'tvém okolí');
            $body = '🎯 Nový ' . $type . 'turnaj byl nalezen ' . $where . '. ' . self::when($t);
            $count += $this->queue((int) $sub['user_id'], $tournamentId, 'new', 'new|' . $tournamentId, (string) $t['title'], $body, $sub) ? 1 : 0;
        }

        return $count;
    }

    /**
     * Změna času, místa, odklad nebo zrušení: hráči, kteří turnaj uložili nebo na něj jdou.
     *
     * @param list<string> $fields
     */
    public function changed(int $tournamentId, array $fields): int
    {
        $t = $this->db->fetch('SELECT * FROM tournaments WHERE id = ?', [$tournamentId]);
        if ($t === null || $fields === []) {
            return 0;
        }
        if (in_array('cancelled', $fields, true)) {
            $type = 'cancelled';
            $body = '❌ Turnaj byl zrušen. Ověř si informace u pořadatele.';
        } elseif (in_array('postponed', $fields, true)) {
            $type = 'postponed';
            $body = '⏳ Turnaj byl odložen. Nový termín zatím není znám.';
        } elseif (array_intersect($fields, ['venue_name', 'street', 'city']) !== []) {
            $type = 'place';
            $body = '📍 Změna místa: ' . trim(($t['venue_name'] ?? '') . ', ' . ($t['city'] ?? ''), ', ') . '.';
        } else {
            $type = 'time';
            $body = '🕒 Změna termínu: ' . self::when($t);
        }
        $key = $type . '|' . $tournamentId . '|' . ($t['start_date'] ?? '') . '|' . ($t['start_time'] ?? '') . '|' . ($t['venue_normalized'] ?? '');
        $count = 0;
        foreach ($this->audience($tournamentId) as $userId) {
            $sub = $this->subscription($userId);
            if ($sub !== null && (int) $sub['notify_changes'] === 0) {
                continue;
            }
            $count += $this->queue($userId, $tournamentId, $type, $key, (string) $t['title'], $body, $sub) ? 1 : 0;
        }

        return $count;
    }

    /** Přítel se chystá na turnaj (jen při viditelnosti „friends“). */
    public function friendGoing(int $userId, int $tournamentId): int
    {
        $t = $this->db->fetch('SELECT * FROM tournaments WHERE id = ?', [$tournamentId]);
        $me = $this->main->fetch('SELECT first_name, username FROM users WHERE id = ?', [$userId]);
        if ($t === null || $me === null || !in_array($t['status'], TournamentRepository::VISIBLE, true)) {
            return 0;
        }
        $friends = array_map('intval', array_column($this->main->fetchAll(
            "SELECT IF(user_low = ?, user_high, user_low) AS id FROM friendships WHERE status = 'accepted' AND (user_low = ? OR user_high = ?)",
            [$userId, $userId, $userId]
        ), 'id'));
        $name = trim((string) ($me['first_name'] ?: $me['username']));
        $count = 0;
        foreach ($friends as $friend) {
            $sub = $this->subscription($friend);
            if ($sub !== null && (int) $sub['notify_friends'] === 0) {
                continue;
            }
            $count += $this->queue($friend, $tournamentId, 'friend', 'friend|' . $tournamentId . '|' . $userId, (string) $t['title'], '👥 ' . $name . ' se chystá na turnaj. ' . self::when($t), $sub) ? 1 : 0;
        }

        return $count;
    }

    /** Připomínky: turnaj zítra a uzávěrka registrace do 48 h. */
    public function reminders(): int
    {
        $count = 0;
        $tomorrow = gmdate('Y-m-d', time() + 86400);
        foreach ($this->db->fetchAll("SELECT * FROM tournaments WHERE status IN ('published','updated') AND start_date = ?", [$tomorrow]) as $t) {
            foreach ($this->audience((int) $t['id']) as $userId) {
                $sub = $this->subscription($userId);
                if ($sub !== null && (int) $sub['notify_reminders'] === 0) {
                    continue;
                }
                $count += $this->queue($userId, (int) $t['id'], 'reminder', 'reminder|' . $t['id'] . '|' . $t['start_date'], (string) $t['title'], '⏰ Turnaj je zítra. ' . self::when($t), $sub) ? 1 : 0;
            }
        }
        $soon = gmdate('Y-m-d H:i:s', time() + 48 * 3600);
        foreach ($this->db->fetchAll("SELECT * FROM tournaments WHERE status IN ('published','updated') AND registration_deadline BETWEEN ? AND ?", [gmdate('Y-m-d H:i:s'), $soon]) as $t) {
            foreach ($this->audience((int) $t['id']) as $userId) {
                $sub = $this->subscription($userId);
                if ($sub !== null && (int) $sub['notify_deadlines'] === 0) {
                    continue;
                }
                $count += $this->queue($userId, (int) $t['id'], 'deadline', 'deadline|' . $t['id'] . '|' . $t['registration_deadline'], (string) $t['title'], '📝 Uzávěrka registrace je ' . date('j. n. H:i', strtotime((string) $t['registration_deadline'] . ' UTC')) . '. Přihlas se u pořadatele.', $sub) ? 1 : 0;
            }
        }

        return $count;
    }

    /** Odešle frontu, které už skončil noční klid. */
    public function flush(int $limit = 200): int
    {
        $rows = $this->db->fetchAll("SELECT n.*, t.uuid FROM tournament_notifications n JOIN tournaments t ON t.id = n.tournament_id WHERE n.status = 'queued' AND n.send_after <= ? ORDER BY n.id LIMIT " . max(1, $limit), [gmdate('Y-m-d H:i:s')]);
        $sent = 0;
        foreach ($rows as $row) {
            // Atomické převzetí: dva souběžné flushe nepošlou stejné upozornění dvakrát.
            if ($this->db->query("UPDATE tournament_notifications SET status = 'sent', sent_at = ? WHERE id = ? AND status = 'queued'", [gmdate('Y-m-d H:i:s'), (int) $row['id']])->rowCount() !== 1) {
                continue;
            }
            $data = ['tournamentId' => (string) $row['uuid'], 'kind' => (string) $row['type']];
            if ($this->sender !== null) {
                ($this->sender)((int) $row['user_id'], (string) $row['title'], (string) $row['body'], 'tournament.' . $row['type'], $data);
            } else {
                (new PushService($this->main))->send((int) $row['user_id'], (string) $row['title'], (string) $row['body'], 'tournament.' . $row['type'], $data);
            }
            $sent++;
        }

        return $sent;
    }

    /**
     * Odpovídá turnaj Radaru hráče? Vrací vzdálenost (km, nebo null bez polohy), nebo null = neodpovídá.
     *
     * @param array<string, mixed> $t
     * @param array<string, mixed> $sub
     * @return array{km: float|null}|null
     */
    public static function matches(array $t, array $sub): ?array
    {
        if ($sub['dart_type'] !== 'ALL' && $t['dart_type'] !== $sub['dart_type'] && $t['dart_type'] !== 'BOTH') {
            return null;
        }
        $countries = json_decode((string) ($sub['countries'] ?? '[]'), true) ?: [];
        if ($countries !== [] && !in_array($t['country_code'], $countries, true)) {
            return null;
        }
        $cats = json_decode((string) ($sub['categories'] ?? '[]'), true) ?: [];
        if ($cats !== [] && !in_array($t['category'], $cats, true)) {
            return null;
        }
        if ($sub['max_entry_fee'] !== null && $t['entry_fee'] !== null && (float) $t['entry_fee'] > (float) $sub['max_entry_fee']) {
            return null;
        }
        $mask = (int) $sub['weekdays'];
        if ($mask !== 0 && $t['start_date'] !== null && ($mask & (1 << ((int) date('N', strtotime((string) $t['start_date'])) - 1))) === 0) {
            return null;
        }
        if ($t['availability'] === 'qualified') {
            return null;
        }
        $km = null;
        if ($sub['home_lat'] !== null && $t['lat'] !== null) {
            $km = Distance::km((float) $sub['home_lat'], (float) $sub['home_lng'], (float) $t['lat'], (float) $t['lng']);
        }
        if ($sub['max_distance_km'] !== null) {
            if ($km === null || $km > (float) $sub['max_distance_km']) {
                return null;
            }
        } elseif ($sub['home_lat'] === null && $countries === []) {
            return null;
        }

        return ['km' => $km];
    }

    /** @param array<string, mixed> $t */
    public static function when(array $t): string
    {
        if ($t['start_date'] === null) {
            return 'Termín bude upřesněn.';
        }
        $day = self::WEEKDAYS[(int) date('N', strtotime((string) $t['start_date']))];
        $date = date('j. n.', strtotime((string) $t['start_date']));
        $time = ' (čas bude upřesněn)';
        if ($t['start_time'] !== null) {
            $hour = (int) substr((string) $t['start_time'], 0, 2);
            // „ve“ před dvě, tři, čtyři, dvanáct, třináct, čtrnáct a dvacet…; jinak „v“.
            $time = (in_array($hour, [2, 3, 4, 12, 13, 14, 20, 21, 22, 23], true) ? ' ve ' : ' v ') . substr((string) $t['start_time'], 0, 5);
        }

        return 'Turnaj začíná ' . $day . ' ' . $date . $time . '.';
    }

    /** @return list<int> hráči, kteří turnaj uložili nebo se o něj zajímají */
    private function audience(int $tournamentId): array
    {
        return array_values(array_unique(array_map('intval', array_merge(
            array_column($this->db->fetchAll('SELECT user_id FROM tournament_favorites WHERE tournament_id = ?', [$tournamentId]), 'user_id'),
            array_column($this->db->fetchAll('SELECT user_id FROM tournament_attendees WHERE tournament_id = ?', [$tournamentId]), 'user_id'),
        ))));
    }

    /** @return array<string, mixed>|null */
    private function subscription(int $userId): ?array
    {
        return $this->db->fetch('SELECT * FROM tournament_subscriptions WHERE user_id = ?', [$userId]);
    }

    /** @param array<string, mixed>|null $sub */
    private function queue(int $userId, int $tournamentId, string $type, string $key, string $title, string $body, ?array $sub): bool
    {
        if ($sub !== null && (int) $sub['enabled'] === 0 && $type === 'new') {
            return false;
        }
        $sendAfter = self::sendAfter($sub, time());

        return $this->db->query(
            'INSERT IGNORE INTO tournament_notifications (user_id, tournament_id, type, dedupe_key, title, body, send_after) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$userId, $tournamentId, $type, hash('sha256', $key), mb_substr($title, 0, 190), mb_substr($body, 0, 500), $sendAfter]
        )->rowCount() === 1;
    }

    /** První okamžik mimo noční klid hráče (UTC). @param array<string, mixed>|null $sub */
    public static function sendAfter(?array $sub, int $now): string
    {
        $tzName = (string) ($sub['timezone'] ?? 'Europe/Prague');
        try {
            $tz = new \DateTimeZone($tzName);
        } catch (\Throwable) {
            $tz = new \DateTimeZone('Europe/Prague');
        }
        $from = (int) ($sub['quiet_from'] ?? 22);
        $to = (int) ($sub['quiet_to'] ?? 8);
        $local = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
        $hour = (int) $local->format('G');
        $quiet = $from > $to ? ($hour >= $from || $hour < $to) : ($hour >= $from && $hour < $to);
        if (!$quiet || $from === $to) {
            return gmdate('Y-m-d H:i:s', $now);
        }
        $wake = $local->setTime($to, 0);
        if ($wake <= $local) {
            $wake = $wake->modify('+1 day');
        }

        return $wake->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
