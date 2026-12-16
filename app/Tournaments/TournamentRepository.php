<?php

declare(strict_types=1);

namespace App\Tournaments;

use App\Core\Database;
use App\Tournaments\Ingest\Facts;
use App\Tournaments\Support\Text;

/** Čtení a zápis turnajů, zdrojových odkazů, historie změn a organizátorů. */
final class TournamentRepository
{
    /** Stavy, které hráči vidí. */
    public const VISIBLE = ['published', 'updated', 'postponed', 'cancelled'];
    public const STATUSES = ['discovered', 'processing', 'pending_review', 'verified', 'published', 'updated', 'postponed', 'cancelled', 'rejected', 'archived'];

    public function __construct(private readonly Database $db)
    {
    }

    public function db(): Database
    {
        return $this->db;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM tournaments WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findByUuid(string $uuid): ?array
    {
        return preg_match('/^[0-9a-f\-]{36}$/', $uuid) === 1 ? $this->db->fetch('SELECT * FROM tournaments WHERE uuid = ?', [$uuid]) : null;
    }

    /** @return array<string, mixed>|null viditelný turnaj podle uuid */
    public function visible(string $uuid): ?array
    {
        $row = $this->findByUuid($uuid);

        return $row !== null && in_array($row['status'], self::VISIBLE, true) && (int) $row['is_test'] === 0 ? $row : null;
    }

    /**
     * Nový turnaj z faktů.
     *
     * @param array<string, mixed> $facts z Facts::normalize()
     * @param array<string, mixed> $meta status, import_method, source_trust, primary_source_url …
     */
    public function create(array $facts, array $meta): int
    {
        $row = ['uuid' => Text::uuid()];
        foreach (Facts::FIELDS as $field) {
            $row[$field] = $facts[$field] ?? null;
        }
        $row['dart_type'] ??= 'UNKNOWN';
        $row['availability'] ??= 'unknown';
        $row['timezone'] ??= 'Europe/Prague';
        $row['title_normalized'] = Text::key((string) $facts['title']);
        $row['city_normalized'] = $facts['city'] !== null ? Text::key((string) $facts['city']) : null;
        $row['venue_normalized'] = $facts['venue_name'] !== null ? Text::key((string) $facts['venue_name']) : null;
        $row['geo_precision'] = $facts['lat'] !== null ? (string) ($meta['geo_precision'] ?? 'venue') : 'none';
        $row['organizer_id'] = $facts['organizer_name'] !== null ? $this->organizer((string) $facts['organizer_name'], $facts['country_code'], $facts['website_url']) : null;
        $row['ai_confidence'] = $facts['confidence'] ?? null;
        foreach (['status', 'import_method', 'source_trust', 'primary_source_url', 'primary_source_type', 'created_by_user_id', 'is_test', 'verification_status', 'locked_fields', 'poster_path'] as $k) {
            if (array_key_exists($k, $meta)) {
                $row[$k] = $k === 'locked_fields' && is_array($meta[$k]) ? json_encode($meta[$k]) : $meta[$k];
            }
        }
        $row['last_checked_at'] = gmdate('Y-m-d H:i:s');
        $row['start_time'] = $row['start_time'] === null ? null : $row['start_time'] . ':00';
        $row['registration_time'] = $row['registration_time'] === null ? null : $row['registration_time'] . ':00';

        return $this->db->insert('tournaments', $row);
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        if ($data === []) {
            return;
        }
        if (array_key_exists('title', $data)) {
            $data['title_normalized'] = Text::key((string) $data['title']);
        }
        if (array_key_exists('city', $data)) {
            $data['city_normalized'] = $data['city'] === null ? null : Text::key((string) $data['city']);
        }
        if (array_key_exists('venue_name', $data)) {
            $data['venue_normalized'] = $data['venue_name'] === null ? null : Text::key((string) $data['venue_name']);
        }
        foreach (['start_time', 'registration_time'] as $t) {
            if (isset($data[$t]) && is_string($data[$t]) && strlen($data[$t]) === 5) {
                $data[$t] .= ':00';
            }
        }
        if (array_key_exists('locked_fields', $data) && is_array($data['locked_fields'])) {
            $data['locked_fields'] = json_encode(array_values(array_unique($data['locked_fields'])));
        }
        $this->db->update('tournaments', $data, 'id = :where_id', ['where_id' => $id]);
    }

    public function setStatus(int $id, string $status, ?string $reason = null): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Neznámý stav turnaje.');
        }
        $data = ['status' => $status, 'status_reason' => $reason === null ? null : mb_substr($reason, 0, 255)];
        if (in_array($status, ['published', 'updated'], true)) {
            $this->db->query('UPDATE tournaments SET published_at = COALESCE(published_at, ?) WHERE id = ?', [gmdate('Y-m-d H:i:s'), $id]);
        }
        $this->update($id, $data);
    }

    /** Porovnatelná hodnota pole turnaje (čas bez sekund, čísla jako float). */
    public static function value(array $row, string $field): mixed
    {
        $v = $row[$field] ?? null;
        if ($v === null) {
            return null;
        }
        if (in_array($field, ['start_time', 'registration_time'], true)) {
            return substr((string) $v, 0, 5);
        }
        if (in_array($field, ['lat', 'lng', 'entry_fee'], true)) {
            return round((float) $v, 6);
        }
        if ($field === 'max_players') {
            return (int) $v;
        }

        return (string) $v;
    }

    /** @return list<string> */
    public static function locked(array $row): array
    {
        $raw = $row['locked_fields'] ?? null;
        $list = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    public function recordChange(int $tournamentId, string $field, mixed $old, mixed $new, string $origin, ?string $sourceUrl, ?int $actorId, string $state = 'applied'): void
    {
        $this->db->insert('tournament_change_history', [
            'tournament_id' => $tournamentId,
            'field' => $field,
            'old_value' => $old === null ? null : mb_substr((string) $old, 0, 1000),
            'new_value' => $new === null ? null : mb_substr((string) $new, 0, 1000),
            'origin' => $origin,
            'source_url' => $sourceUrl === null ? null : mb_substr($sourceUrl, 0, 500),
            'actor_id' => $actorId,
            'state' => $state,
        ]);
    }

    /**
     * Připojí zdroj k turnaji (idempotentně podle URL). Vrátí true, když se fakta změnila.
     *
     * @param array<string, mixed> $facts
     */
    public function link(int $tournamentId, string $url, string $sourceType, string $provider, ?int $sourceId, ?string $externalId, array $facts, bool $primary = false): bool
    {
        $hash = Text::urlHash($url);
        $snapshot = array_intersect_key($facts, array_flip([...Facts::FIELDS, 'event_status']));
        $factsHash = hash('sha256', json_encode($snapshot));
        $existing = $this->db->fetch('SELECT id, facts_hash FROM tournament_source_links WHERE tournament_id = ? AND url_hash = ?', [$tournamentId, $hash]);
        $now = gmdate('Y-m-d H:i:s');
        if ($existing !== null) {
            $this->db->update('tournament_source_links', ['facts' => json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'facts_hash' => $factsHash, 'last_seen_at' => $now,
                'confidence' => $facts['confidence'] ?? null, 'external_id' => $externalId], 'id = :where_id', ['where_id' => (int) $existing['id']]);

            return $existing['facts_hash'] !== $factsHash;
        }
        $this->db->insert('tournament_source_links', [
            'tournament_id' => $tournamentId, 'source_id' => $sourceId, 'url' => mb_substr($url, 0, 500), 'url_normalized' => mb_substr(Text::normalizeUrl($url), 0, 500),
            'url_hash' => $hash, 'source_type' => $sourceType, 'provider' => $provider, 'external_id' => $externalId,
            'facts' => json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'facts_hash' => $factsHash, 'confidence' => $facts['confidence'] ?? null,
            'is_primary' => $primary ? 1 : 0, 'first_seen_at' => $now, 'last_seen_at' => $now,
        ]);

        return true;
    }

    /** @return array<string, mixed>|null odkaz se stejnou URL nebo externím id */
    public function linkFor(string $url, ?string $provider = null, ?string $externalId = null): ?array
    {
        if ($externalId !== null && $provider !== null) {
            $row = $this->db->fetch('SELECT * FROM tournament_source_links WHERE external_id = ? ORDER BY id LIMIT 1', [$externalId]);
            if ($row !== null) {
                return $row;
            }
        }

        return $this->db->fetch('SELECT * FROM tournament_source_links WHERE url_hash = ? ORDER BY id LIMIT 1', [Text::urlHash($url)]);
    }

    /**
     * Turnaje, které stejný provider už vede pod jiným externím ID.
     *
     * @param list<int> $ids
     * @return array<int, true>
     */
    public function withOtherExternalId(array $ids, string $provider, string $externalId): array
    {
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->db->fetchAll(
            "SELECT DISTINCT tournament_id FROM tournament_source_links WHERE tournament_id IN ({$in}) AND provider = ? AND external_id IS NOT NULL AND external_id <> ?",
            [...$ids, $provider, $externalId]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['tournament_id']] = true;
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function links(int $tournamentId): array
    {
        return $this->db->fetchAll('SELECT * FROM tournament_source_links WHERE tournament_id = ? ORDER BY is_primary DESC, first_seen_at', [$tournamentId]);
    }

    public function organizer(string $name, ?string $country, ?string $website): int
    {
        $key = Text::key($name);
        $row = $this->db->fetch('SELECT id FROM tournament_organizers WHERE name_normalized = ? AND country_code <=> ?', [$key, $country]);
        if ($row !== null) {
            if ($website !== null) {
                $this->db->query('UPDATE tournament_organizers SET website_url = COALESCE(website_url, ?) WHERE id = ?', [$website, (int) $row['id']]);
            }

            return (int) $row['id'];
        }

        return $this->db->insert('tournament_organizers', ['name' => mb_substr($name, 0, 190), 'name_normalized' => $key, 'country_code' => $country, 'website_url' => $website]);
    }

    /**
     * Kandidáti na duplicitu: stejná země a termín v okně ±1 den (vícedenní turnaje podle překryvu).
     *
     * @param array<string, mixed> $facts
     * @return list<array<string, mixed>>
     */
    public function dedupeCandidates(array $facts, ?int $exceptId = null): array
    {
        if ($facts['start_date'] === null) {
            return [];
        }
        $from = gmdate('Y-m-d', strtotime($facts['start_date'] . ' -1 day'));
        $to = gmdate('Y-m-d', strtotime(($facts['end_date'] ?? $facts['start_date']) . ' +1 day'));

        return $this->db->fetchAll(
            "SELECT * FROM tournaments
             WHERE status NOT IN ('rejected') AND id <> ?
               AND start_date <= ? AND COALESCE(end_date, start_date) >= ?
               AND (country_code <=> ? OR country_code IS NULL OR ? IS NULL)
             LIMIT 200",
            [$exceptId ?? 0, $to, $from, $facts['country_code'], $facts['country_code']]
        );
    }
}
