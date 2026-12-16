<?php

declare(strict_types=1);

namespace App\Tournaments;

use App\Core\Database;
use App\Tournaments\Geo\Distance;
use App\Tournaments\Ingest\Facts;
use App\Tournaments\Support\Text;

/**
 * Vyhledávání viditelných turnajů podle filtrů (text, typ, země, kraj, město, termín, vzdálenost,
 * výřez mapy, startovné, kategorie). Všechny hodnoty jdou do SQL jen jako parametry.
 */
final class TournamentQuery
{
    public const RADII = [10, 25, 50, 100, 250];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Ověří a znormalizuje filtry z požadavku.
     *
     * @param array<string, mixed> $in
     * @return array<string, mixed>
     */
    public static function filters(array $in, string $tz = 'Europe/Prague'): array
    {
        $f = [];
        $q = Text::clean($in['q'] ?? null, 80);
        $f['q'] = $q;
        $type = strtoupper((string) ($in['type'] ?? 'ALL'));
        $f['type'] = in_array($type, ['STEEL', 'SOFT'], true) ? $type : 'ALL';
        $cc = strtoupper((string) ($in['country'] ?? ''));
        $f['country'] = preg_match('/^[A-Z]{2}$/', $cc) === 1 ? $cc : null;
        $f['region'] = Text::clean($in['region'] ?? null, 96);
        $f['city'] = Text::clean($in['city'] ?? null, 96);
        $cat = (string) ($in['category'] ?? '');
        $f['category'] = isset(Facts::CATEGORIES[$cat]) ? $cat : null;
        $fee = $in['maxFee'] ?? $in['max_fee'] ?? null;
        $f['maxFee'] = is_numeric($fee) && (float) $fee >= 0 ? (float) $fee : null;
        $today = (new \DateTimeImmutable('today', new \DateTimeZone($tz)));
        $f['from'] = Facts::date($in['from'] ?? null) ?? $today->format('Y-m-d');
        $f['to'] = Facts::date($in['to'] ?? null);
        $preset = (string) ($in['when'] ?? '');
        if ($preset === 'weekend') {
            $dow = (int) $today->format('N');
            $sat = $dow >= 6 ? $today->modify($dow === 7 ? '-1 day' : 'today') : $today->modify('next saturday');
            $f['from'] = max($today->format('Y-m-d'), $sat->format('Y-m-d'));
            $f['to'] = $sat->modify('+1 day')->format('Y-m-d');
        } elseif ($preset === 'week') {
            $f['to'] = $today->modify('+7 days')->format('Y-m-d');
        } elseif ($preset === 'month') {
            $f['to'] = $today->modify('+31 days')->format('Y-m-d');
        }
        $lat = $in['lat'] ?? null;
        $lng = $in['lng'] ?? null;
        $f['lat'] = is_numeric($lat) && abs((float) $lat) <= 90 ? (float) $lat : null;
        $f['lng'] = is_numeric($lng) && abs((float) $lng) <= 180 ? (float) $lng : null;
        $radius = $in['radius'] ?? null;
        $f['radius'] = is_numeric($radius) && in_array((int) $radius, self::RADII, true) ? (int) $radius : null;
        $bbox = is_string($in['bbox'] ?? null) ? array_map('floatval', explode(',', $in['bbox'])) : [];
        $f['bbox'] = count($bbox) === 4 && $bbox[0] < $bbox[2] && $bbox[1] < $bbox[3] ? $bbox : null; // minLat,minLng,maxLat,maxLng
        $f['sort'] = in_array($in['sort'] ?? '', ['date', 'distance', 'new'], true) ? $in['sort'] : ($f['lat'] !== null && $f['radius'] !== null ? 'distance' : 'date');
        $f['includeCancelled'] = ($in['cancelled'] ?? '1') !== '0';
        $f['limit'] = max(1, min(200, (int) ($in['limit'] ?? 30)));
        $f['offset'] = max(0, min(5000, (int) ($in['offset'] ?? 0)));
        $f['newSince'] = ($in['when'] ?? '') === 'new' ? gmdate('Y-m-d H:i:s', time() - 7 * 86400) : null;

        return $f;
    }

    /**
     * @param array<string, mixed> $f z filters()
     * @param list<int>|null $onlyIds omezení na konkrétní turnaje (uložené, moje)
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function search(array $f, ?array $onlyIds = null, bool $includePast = false): array
    {
        $where = ["t.status IN ('published','updated','postponed'" . ($f['includeCancelled'] ? ",'cancelled'" : '') . ($includePast ? ",'archived'" : '') . ')', 't.is_test = 0'];
        $params = [];
        if (!$includePast) {
            $where[] = '(t.start_date IS NULL OR COALESCE(t.end_date, t.start_date) >= ?)';
            $params[] = $f['from'];
        }
        if ($f['to'] !== null) {
            $where[] = 't.start_date <= ?';
            $params[] = $f['to'];
        }
        if ($f['type'] !== 'ALL') {
            $where[] = "t.dart_type IN (?, 'BOTH')";
            $params[] = $f['type'];
        }
        foreach (['country' => 't.country_code = ?', 'category' => 't.category = ?'] as $k => $sql) {
            if ($f[$k] !== null) {
                $where[] = $sql;
                $params[] = $f[$k];
            }
        }
        if ($f['region'] !== null) {
            $where[] = 't.region LIKE ?';
            $params[] = '%' . addcslashes($f['region'], '%_\\') . '%';
        }
        if ($f['city'] !== null) {
            $where[] = 't.city_normalized = ?';
            $params[] = Text::key($f['city']);
        }
        if ($f['maxFee'] !== null) {
            $where[] = '(t.entry_fee IS NULL OR t.entry_fee <= ?)';
            $params[] = $f['maxFee'];
        }
        if ($f['newSince'] !== null) {
            $where[] = 't.published_at >= ?';
            $params[] = $f['newSince'];
        }
        if ($f['q'] !== null) {
            $like = '%' . addcslashes(Text::key($f['q']), '%_\\') . '%';
            $where[] = '(t.title_normalized LIKE ? OR t.city_normalized LIKE ? OR t.venue_normalized LIKE ? OR t.organizer_name LIKE ?)';
            array_push($params, $like, $like, $like, '%' . addcslashes($f['q'], '%_\\') . '%');
        }
        if ($f['bbox'] !== null) {
            $where[] = 't.lat BETWEEN ? AND ? AND t.lng BETWEEN ? AND ?';
            array_push($params, $f['bbox'][0], $f['bbox'][2], $f['bbox'][1], $f['bbox'][3]);
        }
        $distanceSql = 'NULL';
        if ($f['lat'] !== null && $f['lng'] !== null) {
            $distanceSql = '(6371 * 2 * ASIN(SQRT(POWER(SIN(RADIANS(t.lat - ?) / 2), 2) + COS(RADIANS(?)) * COS(RADIANS(t.lat)) * POWER(SIN(RADIANS(t.lng - ?) / 2), 2))))';
            if ($f['radius'] !== null) {
                [$a, $b, $c, $d] = Distance::box($f['lat'], $f['lng'], (float) $f['radius']);
                $where[] = 't.lat BETWEEN ? AND ? AND t.lng BETWEEN ? AND ?';
                array_push($params, $a, $b, $c, $d);
            }
        }
        if ($onlyIds !== null) {
            if ($onlyIds === []) {
                return ['items' => [], 'total' => 0];
            }
            $where[] = 't.id IN (' . implode(',', array_map('intval', $onlyIds)) . ')';
        }
        $sqlWhere = implode(' AND ', $where);
        $distParams = $f['lat'] !== null && $f['lng'] !== null ? [$f['lat'], $f['lat'], $f['lng']] : [];
        $having = $f['radius'] !== null && $distParams !== [] ? 'HAVING distance_km <= ' . (int) $f['radius'] : '';
        $order = match ($f['sort']) {
            'distance' => $distParams !== [] ? 'distance_km IS NULL, distance_km ASC, t.start_date ASC' : 't.start_date ASC',
            'new' => 't.published_at DESC',
            default => 't.start_date IS NULL, t.start_date ASC, t.start_time IS NULL, t.start_time ASC, t.id ASC',
        };
        $sql = "SELECT t.*, {$distanceSql} AS distance_km FROM tournaments t WHERE {$sqlWhere} {$having} ORDER BY {$order}";
        $all = $this->db->fetchAll($sql . ' LIMIT ' . ($f['limit'] + 1) . ' OFFSET ' . $f['offset'], [...$distParams, ...$params]);
        $total = (int) ($this->db->fetch("SELECT COUNT(*) c FROM (SELECT t.id, {$distanceSql} AS distance_km FROM tournaments t WHERE {$sqlWhere} {$having}) x", [...$distParams, ...$params])['c'] ?? 0);

        return ['items' => array_slice($all, 0, $f['limit']), 'total' => $total];
    }
}
