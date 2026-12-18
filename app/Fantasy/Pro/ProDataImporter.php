<?php

declare(strict_types=1);

namespace App\Fantasy\Pro;

use App\Core\Database;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;

/**
 * Import ověřitelných datových souborů do pro_* tabulek:
 *  - dartiqo.pdc/1 (hráči, Tour Card, PDC Order of Merit) – stejné soubory, ze kterých vychází kariéra,
 *  - katalog turnajů schema_version 1.2.
 * Import je idempotentní (upsert podle slug / external_code / unikátního klíče žebříčku) a nic nevymýšlí:
 * chybějící datum zůstane NULL, neověřené záznamy dostanou PROVISIONAL / PENDING.
 */
final class ProDataImporter
{
    /** Kategorie katalogu → kategorie turnaje Fantasy. */
    private const CATEGORY_MAP = [
        'premier_ranked' => 'MAJOR',
        'premier_invitational' => 'MAJOR',
        'pro_tour' => null, // podle série (Players Championship / European Tour)
        'world_series_global' => 'WORLD_SERIES',
        'secondary_tour' => null, // Development / Challenge
        'women_tour' => 'WOMEN',
        'youth' => 'DEVELOPMENT',
        'qualification' => 'QUALIFIER',
        'affiliate' => 'OTHER',
    ];

    /** Turnaje se speciálním formátem, které nejsou součástí hlavní soutěže (vlastní režimy). */
    private const SPECIAL_IDS = [
        'premier_league_darts' => 'PREMIER_LEAGUE',
        'world_cup_of_darts' => 'WORLD_CUP',
        'world_series_of_darts_finals' => 'WORLD_SERIES',
    ];

    public function __construct(private readonly Database $db, private readonly PlayerMatcher $matcher)
    {
    }

    /**
     * Hráči a Tour Card z dartiqo.pdc/1.
     *
     * @param array<string, mixed> $doc
     * @return array{import_id: int, created: int, updated: int, seen: int}
     */
    public function importPlayers(array $doc, string $sourceCode, string $fileHash): array
    {
        $this->assertPdcSchema($doc);
        $sourceId = $this->sourceId($sourceCode);
        $importId = $this->startImport($sourceId, 'players', $fileHash, (string) ($doc['notes'] ?? ''));
        $countries = $this->countryMap($doc);
        $tourCards = [];
        foreach ($doc['tour_card_holders'] ?? [] as $holder) {
            $tourCards[(string) $holder['player']] = true;
        }
        $created = $updated = $seen = 0;
        foreach ($doc['players'] ?? [] as $p) {
            $seen++;
            $slug = (string) ($p['slug'] ?? '');
            if ($slug === '' || trim((string) ($p['last_name'] ?? '')) === '') {
                continue;
            }
            [$id, $isNew] = $this->upsertPlayer($p, $countries, $sourceId, $importId, isset($tourCards[$slug]) ? 1 : null);
            $isNew ? $created++ : $updated++;
        }
        $this->finishImport($importId, $seen, $created, $updated, 0);

        return ['import_id' => $importId, 'created' => $created, 'updated' => $updated, 'seen' => $seen];
    }

    /**
     * Žebříček z dartiqo.pdc/1 (rankings[]). Hráči, kteří ještě nejsou v pro_players, se založí z doc.players.
     *
     * @param array<string, mixed> $doc
     * @return array{import_id: int, created: int, updated: int, rejected: int}
     */
    public function importRankings(array $doc, string $sourceCode, string $fileHash): array
    {
        $this->assertPdcSchema($doc);
        $sourceId = $this->sourceId($sourceCode);
        $importId = $this->startImport($sourceId, 'rankings', $fileHash, (string) ($doc['notes'] ?? ''));
        $countries = $this->countryMap($doc);
        $known = [];
        foreach ($doc['players'] ?? [] as $p) {
            $known[(string) $p['slug']] = $p;
        }
        $created = $updated = $rejected = 0;
        foreach ($doc['rankings'] ?? [] as $r) {
            $slug = (string) ($r['player'] ?? '');
            $playerId = $this->playerIdBySlug($slug);
            if ($playerId === null && isset($known[$slug])) {
                [$playerId] = $this->upsertPlayer($known[$slug], $countries, $sourceId, $importId, null);
            }
            $position = (int) ($r['position'] ?? 0);
            $asOf = (string) ($r['as_of'] ?? '');
            if ($playerId === null || $position < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf)) {
                $rejected++;
                continue;
            }
            $stmt = $this->db->query(
                'INSERT INTO pro_player_rankings (player_id, ranking_system, as_of, position, amount_gbp, points, source_id, import_id, verification_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE position = VALUES(position), amount_gbp = VALUES(amount_gbp), points = VALUES(points), source_id = VALUES(source_id), import_id = VALUES(import_id)',
                [$playerId, (string) ($r['ranking_system'] ?? 'pdc_order_of_merit'), $asOf, $position,
                    isset($r['amount']) ? (int) $r['amount'] : null, isset($r['points']) ? (int) $r['points'] : null, $sourceId, $importId, $this->verification($doc)]
            );
            // MariaDB: 1 = insert, 2 = update, 0 = beze změny
            $stmt->rowCount() === 1 ? $created++ : $updated++;
        }
        $this->finishImport($importId, count($doc['rankings'] ?? []), $created, $updated, $rejected);

        return ['import_id' => $importId, 'created' => $created, 'updated' => $updated, 'rejected' => $rejected];
    }

    /**
     * Katalog turnajů (schema_version 1.2). Datum se převezme jen s date_status verified_calendar.
     *
     * @param array<string, mixed> $doc
     * @return array{import_id: int, created: int, updated: int, skipped: int}
     */
    public function importTournamentCatalog(array $doc, string $sourceCode, string $fileHash): array
    {
        if (($doc['schema_version'] ?? null) !== '1.2' || !is_array($doc['tournaments'] ?? null)) {
            throw FantasyException::invalid('UNSUPPORTED_SCHEMA', 'Očekáván katalog turnajů schema_version 1.2.');
        }
        $season = (int) ($doc['season'] ?? 0);
        $sourceId = $this->sourceId($sourceCode);
        $importId = $this->startImport($sourceId, 'calendar', $fileHash, 'Katalog turnajů ' . $season);
        $created = $updated = $skipped = 0;
        foreach ($doc['tournaments'] as $t) {
            $category = $this->tournamentCategory($t);
            if ($category === null) {
                $skipped++;
                continue;
            }
            $verifiedDates = ($t['date_status'] ?? '') === 'verified_calendar';
            $code = ((int) ($t['season'] ?? $season)) . ':' . (string) $t['id'];
            $row = [
                'external_code' => mb_substr($code, 0, 120),
                'season' => (int) ($t['season'] ?? $season),
                'name' => mb_substr((string) $t['name'], 0, 160),
                'series' => $this->series($t),
                'sequence' => isset($t['sequence']) && $t['sequence'] !== null ? (int) $t['sequence'] : $this->sequenceFromName((string) $t['name']),
                'category' => $category,
                'is_ranking' => !empty($t['counts_toward_pdc_order_of_merit']) ? 1 : 0,
                'start_date' => $verifiedDates ? ($t['start_date'] ?? null) : null,
                'end_date' => $verifiedDates ? ($t['end_date'] ?? null) : null,
                'date_status' => mb_substr((string) ($t['date_status'] ?? 'unknown'), 0, 32),
                'prize_fund_gbp' => isset($t['prize_fund_gbp']) && $t['prize_fund_gbp'] !== null ? (int) $t['prize_fund_gbp'] : null,
                'source_id' => $sourceId,
                'import_id' => $importId,
                'verification_status' => $verifiedDates ? 'PROVISIONAL' : 'PENDING',
            ];
            $existing = $this->db->fetch('SELECT id FROM pro_tournaments WHERE external_code = ?', [$row['external_code']]);
            if ($existing === null) {
                $id = $this->db->insert('pro_tournaments', $row);
                $this->revision('TOURNAMENT', $id, 1, 'CREATE', null, $row, $sourceId, $importId);
                $created++;
            } else {
                $id = (int) $existing['id'];
                $before = $this->db->fetch('SELECT * FROM pro_tournaments WHERE id = ?', [$id]);
                unset($row['external_code']);
                $changed = $this->diff($before ?? [], $row, ['import_id', 'source_id']);
                if ($changed !== []) {
                    $this->db->query('UPDATE pro_tournaments SET revision = revision + 1 WHERE id = ?', [$id]);
                    $this->db->update('pro_tournaments', $row, 'id = :wid', ['wid' => $id]);
                    $this->revision('TOURNAMENT', $id, (int) ($before['revision'] ?? 1) + 1, 'CORRECTION', $changed, null, $sourceId, $importId);
                }
                $updated++;
            }
        }
        $this->finishImport($importId, count($doc['tournaments']), $created, $updated, $skipped);

        return ['import_id' => $importId, 'created' => $created, 'updated' => $updated, 'skipped' => $skipped];
    }

    public function sourceId(string $code): int
    {
        $row = $this->db->fetch('SELECT id FROM pro_data_sources WHERE code = ? AND is_active = 1', [$code]);
        if ($row === null) {
            throw FantasyException::invalid('UNKNOWN_SOURCE', 'Neznámý nebo vypnutý datový zdroj ' . $code . '.');
        }

        return (int) $row['id'];
    }

    /** @param array<string, mixed> $doc */
    private function assertPdcSchema(array $doc): void
    {
        if (($doc['schema'] ?? null) !== 'dartiqo.pdc/1') {
            throw FantasyException::invalid('UNSUPPORTED_SCHEMA', 'Očekáván soubor dartiqo.pdc/1.');
        }
    }

    /** @param array<string, mixed> $doc */
    private function verification(array $doc): string
    {
        return match ($doc['verification']['status'] ?? 'unverified') {
            'verified' => 'VERIFIED',
            default => 'PROVISIONAL',
        };
    }

    /**
     * @param array<string, mixed> $p
     * @param array<string, string> $countries
     * @return array{0: int, 1: bool}
     */
    private function upsertPlayer(array $p, array $countries, int $sourceId, int $importId, ?int $tourCard): array
    {
        $slug = mb_substr((string) $p['slug'], 0, 96);
        $first = trim((string) ($p['first_name'] ?? ''));
        $last = trim((string) ($p['last_name'] ?? ''));
        $display = trim($first . ' ' . $last);
        $country = isset($p['country']) && preg_match('/^[A-Z]{3}$/', (string) $p['country']) ? (string) $p['country'] : null;
        $existing = $this->db->fetch('SELECT id, has_tour_card, country_code FROM pro_players WHERE slug = ?', [$slug]);
        if ($existing === null) {
            $id = $this->db->insert('pro_players', [
                'slug' => $slug, 'first_name' => mb_substr($first, 0, 80), 'last_name' => mb_substr($last, 0, 80),
                'display_name' => mb_substr($display, 0, 160), 'country_code' => $country,
                'has_tour_card' => $tourCard, 'source_id' => $sourceId, 'import_id' => $importId, 'verification_status' => 'PROVISIONAL',
            ]);
            $this->revision('PLAYER', $id, 1, 'CREATE', null, ['slug' => $slug, 'name' => $display, 'country' => $country], $sourceId, $importId);
            $isNew = true;
        } else {
            $id = (int) $existing['id'];
            $patch = [];
            if ($tourCard !== null && (int) ($existing['has_tour_card'] ?? 0) !== $tourCard) {
                $patch['has_tour_card'] = $tourCard;
            }
            if ($country !== null && $existing['country_code'] === null) {
                $patch['country_code'] = $country;
            }
            if ($patch !== []) {
                $this->db->update('pro_players', $patch, 'id = :wid', ['wid' => $id]);
            }
            $isNew = false;
        }
        $this->matcher->addAlias($id, $display, $sourceId);
        if (($p['nickname'] ?? null) !== null) {
            $this->matcher->addAlias($id, (string) $p['nickname'], $sourceId);
        }

        return [$id, $isNew];
    }

    private function playerIdBySlug(string $slug): ?int
    {
        $row = $this->db->fetch('SELECT id FROM pro_players WHERE slug = ?', [$slug]);

        return $row === null ? null : (int) $row['id'];
    }

    /** @param array<string, mixed> $t */
    private function tournamentCategory(array $t): ?string
    {
        $id = (string) ($t['id'] ?? '');
        if (isset(self::SPECIAL_IDS[$id])) {
            return self::SPECIAL_IDS[$id];
        }
        $cat = (string) ($t['category'] ?? '');
        $name = (string) ($t['name'] ?? '');
        $series = (string) ($t['series'] ?? '');
        if ($cat === 'pro_tour') {
            if (str_starts_with($name, 'Players Championship') || str_starts_with($series, 'Players Championship')) {
                return 'PLAYERS_CHAMPIONSHIP';
            }

            return str_starts_with($series, 'European Tour') ? 'EUROPEAN_TOUR' : 'OTHER';
        }
        if ($cat === 'secondary_tour') {
            return str_contains(strtolower($name . ' ' . $series), 'challenge') ? 'CHALLENGE' : 'DEVELOPMENT';
        }
        if (!array_key_exists($cat, self::CATEGORY_MAP)) {
            return null;
        }

        return self::CATEGORY_MAP[$cat];
    }

    /** @param array<string, mixed> $t */
    private function series(array $t): ?string
    {
        $s = trim((string) ($t['series'] ?? ''));
        if ($s === '') {
            return null;
        }
        // „European Tour 7“ → série „European Tour“, pořadí jde do sequence
        return mb_substr((string) preg_replace('/\s+\d+$/', '', $s), 0, 64);
    }

    private function sequenceFromName(string $name): ?int
    {
        return preg_match('/\s(\d{1,3})$/', $name, $m) === 1 ? (int) $m[1] : null;
    }

    /** @param array<string, mixed> $doc @return array<string, string> */
    private function countryMap(array $doc): array
    {
        $out = [];
        foreach ($doc['countries'] ?? [] as $c) {
            $out[(string) $c['code']] = (string) $c['name'];
        }

        return $out;
    }

    private function startImport(int $sourceId, string $kind, string $hash, string $notes): int
    {
        return $this->db->insert('pro_data_imports', [
            'source_id' => $sourceId, 'kind' => $kind, 'provider' => 'file', 'status' => 'RUNNING',
            'payload_hash' => $hash, 'notes' => mb_substr($notes, 0, 500),
        ]);
    }

    private function finishImport(int $id, int $seen, int $created, int $updated, int $rejected): void
    {
        $this->db->query(
            "UPDATE pro_data_imports SET status = ?, records_seen = ?, records_created = ?, records_updated = ?, records_rejected = ?, finished_at = UTC_TIMESTAMP() WHERE id = ?",
            [$rejected > 0 ? 'PARTIAL' : 'COMPLETED', $seen, $created, $updated, $rejected, $id]
        );
    }

    private function revision(string $type, int $id, int $revision, string $kind, mixed $before, mixed $after, ?int $sourceId, ?int $importId): void
    {
        $this->db->insert('pro_data_revisions', [
            'entity_type' => $type, 'entity_id' => $id, 'revision' => $revision, 'change_kind' => $kind,
            'before_json' => $before === null ? null : Text::json($before), 'after_json' => $after === null ? null : Text::json($after),
            'source_id' => $sourceId, 'import_id' => $importId, 'actor' => 'PROVIDER',
        ]);
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param list<string> $ignore
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function diff(array $before, array $after, array $ignore): array
    {
        $out = [];
        foreach ($after as $k => $v) {
            if (in_array($k, $ignore, true)) {
                continue;
            }
            $old = $before[$k] ?? null;
            if ((string) ($old ?? "\0") !== (string) ($v ?? "\0")) {
                $out[$k] = [$old, $v];
            }
        }

        return $out;
    }
}
