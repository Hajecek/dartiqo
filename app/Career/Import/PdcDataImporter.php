<?php

declare(strict_types=1);

namespace App\Career\Import;

use App\Core\Database;
use Throwable;

/**
 * Import referenčních dat PDC do tabulek pdc_*. Plní jen referenční data – career_* nikdy nečte ani nemění,
 * takže rozehrané kariéry zůstávají beze změny (ADR-6).
 *
 * - validace celého souboru před zápisem (chyba = nic se nezapíše, dávka `failed` s logem chyb)
 * - stejný obsah (SHA-256) se podruhé nezpracuje
 * - upsert podle přirozených klíčů (slug, kód) → opakovaný import netvoří duplicity
 * - každý řádek nese zdroj, dávku a stav ověření
 */
final class PdcDataImporter
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed> */
    public function importFile(string $path, bool $dryRun = false, ?int $userId = null, ?string $displayName = null): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return ['status' => 'failed', 'batch_id' => null, 'errors' => [['$', 'Soubor nejde přečíst.']], 'warnings' => [], 'counts' => []];
        }
        if (filesize($path) > 20 * 1024 * 1024) {
            return ['status' => 'failed', 'batch_id' => null, 'errors' => [['$', 'Soubor je větší než 20 MB.']], 'warnings' => [], 'counts' => []];
        }

        return $this->import((string) file_get_contents($path), $displayName ?? basename($path), $dryRun, $userId);
    }

    /** @return array<string, mixed> */
    public function import(string $json, string $fileName, bool $dryRun = false, ?int $userId = null): array
    {
        $fileName = mb_substr($fileName, 0, 255);
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            $data = null;
            $parseError = $e->getMessage();
        }
        $checksum = hash('sha256', $json);
        // Katalog turnajů (schema_version 1.x) se nejdřív převede na dartiqo.pdc/1.
        // Verze převodu je součástí kontrolního součtu: po změně adaptéru se stejný soubor načte znovu.
        if (!isset($parseError) && PdcCatalogAdapter::accepts($data)) {
            $data = PdcCatalogAdapter::convert($data, $fileName);
            $checksum = hash('sha256', $json . '|catalog-adapter:' . PdcCatalogAdapter::VERSION);
        }
        if (!$dryRun) {
            $done = $this->db->fetch('SELECT id FROM pdc_import_batches WHERE checksum = ? AND status = \'completed\' ORDER BY id DESC LIMIT 1', [$checksum]);
            if ($done !== null) {
                return ['status' => 'duplicate', 'batch_id' => (int) $done['id'], 'errors' => [], 'warnings' => [], 'counts' => []];
            }
        }
        $report = isset($parseError)
            ? ['errors' => [['$', 'Neplatný JSON: ' . $parseError]], 'warnings' => []]
            : (new PdcDatasetValidator())->validate($data);
        if ($report['errors'] === []) {
            $report['errors'] = $this->checkReferences($data);
        }

        $batchId = $this->db->insert('pdc_import_batches', [
            'file_name' => $fileName,
            'checksum' => $checksum,
            'schema_version' => is_array($data) && is_string($data['schema'] ?? null) ? mb_substr($data['schema'], 0, 30) : 'unknown',
            'season' => is_array($data) && is_int($data['season'] ?? null) ? $data['season'] : null,
            'status' => 'running',
            'imported_by_user_id' => $userId,
            'started_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $counts = [];
        $status = 'completed';
        if ($report['errors'] !== []) {
            $status = 'failed';
        } elseif ($dryRun) {
            $status = 'dry_run';
            foreach (PdcDatasetValidator::SECTIONS as $section) {
                if (isset($data[$section])) {
                    $counts[$section] = ['rows' => count($data[$section])];
                }
            }
        } else {
            try {
                $counts = $this->db->transaction(fn (): array => $this->write($data, $batchId));
            } catch (Throwable $e) {
                $status = 'failed';
                $report['errors'][] = ['$', 'Zápis selhal, nic se neuložilo: ' . $e->getMessage()];
            }
        }

        foreach (['error' => $report['errors'], 'warning' => $report['warnings']] as $severity => $items) {
            foreach (array_slice($items, 0, 500) as [$path, $message]) {
                $this->db->insert('pdc_import_errors', ['batch_id' => $batchId, 'severity' => $severity, 'path' => mb_substr($path, 0, 255), 'message' => mb_substr($message, 0, 1000)]);
            }
        }
        $sourceId = $status === 'completed' ? $this->sourceId((string) $data['source']['code']) : null;
        $this->db->update('pdc_import_batches', [
            'status' => $status,
            'source_id' => $sourceId,
            'counts' => json_encode($counts),
            'error_count' => count($report['errors']),
            'warning_count' => count($report['warnings']),
            'finished_at' => gmdate('Y-m-d H:i:s'),
        ], 'id = :batch', ['batch' => $batchId]);

        return ['status' => $status, 'batch_id' => $batchId, 'errors' => $report['errors'], 'warnings' => $report['warnings'], 'counts' => $counts];
    }

    /**
     * Odkazy (země, místa, turnaje, hráči) musí existovat v souboru, nebo už v DB.
     *
     * @param array<string, mixed> $data
     * @return list<array{0:string,1:string}>
     */
    private function checkReferences(array $data): array
    {
        $errors = [];
        $known = static fn (array $rows, string $key): array => array_fill_keys(array_map(static fn (array $r): string => (string) $r[$key], $rows), true);
        $countries = $known($data['countries'] ?? [], 'code');
        $venues = $known($data['venues'] ?? [], 'slug');
        $tournaments = $known($data['tournaments'] ?? [], 'slug');
        $players = $known($data['players'] ?? [], 'slug');
        $exists = function (string $table, string $column, string $value): bool {
            return $this->db->fetch("SELECT 1 FROM {$table} WHERE {$column} = ?", [$value]) !== null;
        };
        $check = function (string $section, string $field, array $local, string $table, string $column) use ($data, &$errors, $exists): void {
            foreach ($data[$section] ?? [] as $i => $row) {
                $value = $row[$field] ?? null;
                if ($value !== null && !isset($local[$value]) && !$exists($table, $column, (string) $value)) {
                    $errors[] = ['$.' . $section . '[' . $i . '].' . $field, "Odkaz '{$value}' neexistuje v souboru ani v DB."];
                }
            }
        };
        $check('venues', 'country', $countries, 'pdc_countries', 'code');
        $check('players', 'country', $countries, 'pdc_countries', 'code');
        $check('editions', 'tournament', $tournaments, 'pdc_tournaments', 'slug');
        $check('editions', 'venue', $venues, 'pdc_venues', 'slug');
        $check('player_statistics', 'player', $players, 'pdc_players', 'slug');
        $check('tour_card_holders', 'player', $players, 'pdc_players', 'slug');
        $check('rankings', 'player', $players, 'pdc_players', 'slug');

        return $errors;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, array{inserted:int,updated:int,unchanged:int}>
     */
    private function write(array $data, int $batchId): array
    {
        $source = $data['source'];
        $this->db->query(
            'INSERT INTO pdc_data_sources (code, name, url, notes) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE name = VALUES(name), url = VALUES(url), notes = VALUES(notes)',
            [$source['code'], $source['name'], $source['url'] ?? null, isset($source['retrieved_at']) ? 'retrieved_at: ' . $source['retrieved_at'] : null]
        );
        $sourceId = $this->sourceId((string) $source['code']);
        $default = $data['verification'] ?? ['status' => 'unverified'];
        $meta = static function (array $row) use ($default, $sourceId, $batchId): array {
            $v = $row['verification'] ?? $default;

            return [$sourceId, $batchId, $v['status'], $v['verified_at'] ?? null];
        };
        $metaCols = 'source_id, import_batch_id, verification_status, verified_at';
        $metaUpdate = 'source_id = VALUES(source_id), import_batch_id = VALUES(import_batch_id), verification_status = VALUES(verification_status), verified_at = VALUES(verified_at)';
        $counts = [];
        $tally = static function (string $section, int $affected) use (&$counts): void {
            $counts[$section] ??= ['inserted' => 0, 'updated' => 0, 'unchanged' => 0];
            $counts[$section][match ($affected) { 1 => 'inserted', 2 => 'updated', default => 'unchanged' }]++;
        };

        foreach ($data['countries'] ?? [] as $r) {
            $tally('countries', $this->db->query(
                "INSERT INTO pdc_countries (code, name, {$metaCols}) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), {$metaUpdate}",
                [$r['code'], $r['name'], ...$meta($r)]
            )->rowCount());
        }
        foreach ($data['venues'] ?? [] as $r) {
            $tally('venues', $this->db->query(
                "INSERT INTO pdc_venues (slug, name, city, country_code, {$metaCols}) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE name = VALUES(name), city = VALUES(city), country_code = VALUES(country_code), {$metaUpdate}",
                [$r['slug'], $r['name'], $r['city'] ?? null, $r['country'] ?? null, ...$meta($r)]
            )->rowCount());
        }
        foreach ($data['tournaments'] ?? [] as $r) {
            $tally('tournaments', $this->db->query(
                "INSERT INTO pdc_tournaments (slug, name, category, is_ranking, order_of_merit, {$metaCols}) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE name = VALUES(name), category = VALUES(category), is_ranking = VALUES(is_ranking), order_of_merit = VALUES(order_of_merit), {$metaUpdate}",
                [$r['slug'], $r['name'], $r['category'], !empty($r['is_ranking']) ? 1 : 0, isset($r['order_of_merit']) ? json_encode($r['order_of_merit']) : null, ...$meta($r)]
            )->rowCount());
        }
        foreach ($data['editions'] ?? [] as $r) {
            $tournamentId = (int) $this->db->fetch('SELECT id FROM pdc_tournaments WHERE slug = ?', [$r['tournament']])['id'];
            $venueId = isset($r['venue']) ? (int) $this->db->fetch('SELECT id FROM pdc_venues WHERE slug = ?', [$r['venue']])['id'] : null;
            $edition = $r['edition'] ?? 1;
            $tally('editions', $this->db->query(
                "INSERT INTO pdc_tournament_editions (tournament_id, season, edition_no, series, name, start_date, end_date, date_status, venue_id, field_size, entry_fee,
                    prize_fund, prize_money_status, ranking_system, currency, format, {$metaCols})
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE series = VALUES(series), name = VALUES(name), start_date = VALUES(start_date), end_date = VALUES(end_date),
                    date_status = VALUES(date_status), venue_id = VALUES(venue_id), field_size = VALUES(field_size), entry_fee = VALUES(entry_fee),
                    prize_fund = VALUES(prize_fund), prize_money_status = VALUES(prize_money_status), ranking_system = VALUES(ranking_system),
                    currency = VALUES(currency), format = VALUES(format), {$metaUpdate}",
                [$tournamentId, $r['season'], $edition, $r['series'] ?? null, $r['name'], $r['start_date'] ?? null, $r['end_date'] ?? null, $r['date_status'] ?? null,
                    $venueId, $r['field_size'] ?? null, $r['entry_fee'] ?? null, $r['prize_fund'] ?? null, $r['prize_money_status'] ?? null,
                    $r['ranking_system'] ?? null, $r['currency'] ?? 'GBP', isset($r['format']) ? json_encode($r['format']) : null, ...$meta($r)]
            )->rowCount());
            if (isset($r['rounds'])) {
                $editionId = (int) $this->db->fetch('SELECT id FROM pdc_tournament_editions WHERE tournament_id = ? AND season = ? AND edition_no = ?', [$tournamentId, $r['season'], $edition])['id'];
                // Kola jsou referenční data edice; kariéry mají vlastní kopie, takže nahrazení je bezpečné.
                $this->db->query('DELETE FROM pdc_tournament_rounds WHERE edition_id = ?', [$editionId]);
                foreach ($r['rounds'] as $round) {
                    $this->db->insert('pdc_tournament_rounds', [
                        'edition_id' => $editionId,
                        'round_order' => $round['order'],
                        'code' => $round['code'],
                        'name' => $round['name'],
                        'legs' => $round['legs'] ?? null,
                        'sets' => $round['sets'] ?? null,
                        'legs_per_set' => $round['legs_per_set'] ?? null,
                        'prize_amount' => $round['prize'] ?? null,
                    ]);
                    $tally('rounds', 1);
                }
            }
        }
        foreach ($data['players'] ?? [] as $r) {
            $tally('players', $this->db->query(
                "INSERT INTO pdc_players (slug, first_name, last_name, nickname, country_code, birth_date, hand, {$metaCols}) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE first_name = VALUES(first_name), last_name = VALUES(last_name), nickname = VALUES(nickname),
                    country_code = VALUES(country_code), birth_date = VALUES(birth_date), hand = VALUES(hand), {$metaUpdate}",
                [$r['slug'], $r['first_name'], $r['last_name'], $r['nickname'] ?? null, $r['country'] ?? null, $r['birth_date'] ?? null, $r['hand'] ?? null, ...$meta($r)]
            )->rowCount());
        }
        foreach ($data['player_statistics'] ?? [] as $r) {
            $playerId = (int) $this->db->fetch('SELECT id FROM pdc_players WHERE slug = ?', [$r['player']])['id'];
            $tally('player_statistics', $this->db->query(
                "INSERT INTO pdc_player_statistics (player_id, season, average, first9_average, checkout_pct, per_leg_180, legs_played, {$metaCols}) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE average = VALUES(average), first9_average = VALUES(first9_average), checkout_pct = VALUES(checkout_pct),
                    per_leg_180 = VALUES(per_leg_180), legs_played = VALUES(legs_played), {$metaUpdate}",
                [$playerId, $r['season'], $r['average'] ?? null, $r['first9_average'] ?? null, $r['checkout_pct'] ?? null, $r['per_leg_180'] ?? null, $r['legs_played'] ?? null, ...$meta($r)]
            )->rowCount());
        }
        foreach ($data['tour_card_holders'] ?? [] as $r) {
            $playerId = (int) $this->db->fetch('SELECT id FROM pdc_players WHERE slug = ?', [$r['player']])['id'];
            $tally('tour_card_holders', $this->db->query(
                "INSERT INTO pdc_tour_card_holders (player_id, season_from, season_to, route, {$metaCols}) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE season_to = VALUES(season_to), route = VALUES(route), {$metaUpdate}",
                [$playerId, $r['season_from'], $r['season_to'], $r['route'] ?? null, ...$meta($r)]
            )->rowCount());
        }

        foreach ($data['rankings'] ?? [] as $r) {
            $playerId = (int) $this->db->fetch('SELECT id FROM pdc_players WHERE slug = ?', [$r['player']])['id'];
            $tally('rankings', $this->db->query(
                "INSERT INTO pdc_ranking_history (ranking_system, as_of, position, player_id, amount, {$metaCols}) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE position = VALUES(position), amount = VALUES(amount), {$metaUpdate}",
                [$r['ranking_system'], $r['as_of'], $r['position'], $playerId, $r['amount'] ?? null, ...$meta($r)]
            )->rowCount());
        }

        return $counts;
    }

    private function sourceId(string $code): ?int
    {
        $row = $this->db->fetch('SELECT id FROM pdc_data_sources WHERE code = ?', [$code]);

        return $row !== null ? (int) $row['id'] : null;
    }

    /**
     * Úplnost referenčních dat po sezónách (pro Career Administration).
     *
     * @return list<array<string, mixed>>
     */
    public function completeness(): array
    {
        return $this->db->fetchAll(
            'SELECT e.season,
                    COUNT(*) AS editions,
                    SUM(e.verification_status = \'verified\') AS verified,
                    SUM(e.verification_status = \'incomplete\') AS incomplete,
                    SUM(NOT EXISTS (SELECT 1 FROM pdc_tournament_rounds r WHERE r.edition_id = e.id)) AS without_rounds,
                    SUM(NOT EXISTS (SELECT 1 FROM pdc_tournament_rounds r WHERE r.edition_id = e.id AND r.prize_amount IS NOT NULL)) AS without_prize,
                    SUM(e.venue_id IS NULL) AS without_venue,
                    SUM(e.start_date IS NULL) AS without_dates
             FROM pdc_tournament_editions e GROUP BY e.season ORDER BY e.season DESC'
        );
    }
}
