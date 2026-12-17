<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\FantasySettings;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;

/**
 * Centrální sběr profesionálních dat. Jeden výsledek se získá jednou pro všechny manažery
 * (nikdy GPT požadavek na manažera). Poskytovatel dodá surová data, DataValidator je zkontroluje,
 * teprve potom se zapíšou do pro_* tabulek – vždy nejvýš jako PROVISIONAL.
 *
 * VERIFIED vzniká jen shodou alespoň auto_verify_min_sources nezávislých sběrů (různé importy se stejným
 * otiskem výsledku) a zároveň buď citací oficiálního hostu (official_hosts), nebo tím, že stejný výsledek
 * uvádí aspoň corroborating_min_domains různých nezávislých webů. Rozdílné výsledky = CONFLICT + ruční kontrola;
 * nic se tiše nepřepíše. Fantasy odměny se počítají jen z VERIFIED.
 */
final class FantasyDataCollector
{
    public function __construct(
        private readonly Database $db,
        private readonly DataValidator $validator,
        private readonly FantasySettings $settings,
    ) {
    }

    /**
     * @param list<string> $rounds jen tato kola (prázdné = všechna); zápasy jiných kol se odmítnou
     * @return array{import_id: int, created: int, confirmed: int, verified: int, conflicts: int, review: int, rejected: int, batch_reasons: list<string>, rejections: list<array{reasons: list<string>, players: string}>}
     */
    public function collectMatchResults(int $tournamentId, DataProvider $provider, ?int $jobId = null, bool $priority = false, array $rounds = []): array
    {
        $tournament = $this->tournament($tournamentId);
        if ($tournament['status'] === 'CANCELLED') {
            throw FantasyException::conflict('TOURNAMENT_CANCELLED', 'Turnaj je zrušený; výsledky se nesbírají.');
        }
        $sourceId = $this->sourceId($provider->sourceCode());
        $importId = $this->db->insert('pro_data_imports', ['source_id' => $sourceId, 'kind' => 'results', 'provider' => $provider->sourceCode(), 'status' => 'RUNNING', 'notes' => 'Výsledky: ' . $tournament['name']]);
        try {
            $result = $provider->matchResults($tournament, $jobId, $priority, $rounds);
        } catch (\Throwable $e) {
            $this->finish($importId, 'FAILED', 0, 0, 0, 0, null, $e->getMessage());
            throw $e;
        }
        $this->keepRaw($importId, $result);
        $report = $this->validator->matchResults($tournament, $result);
        $summary = ['import_id' => $importId, 'created' => 0, 'confirmed' => 0, 'verified' => 0, 'conflicts' => 0, 'review' => 0, 'rejected' => 0, 'batch_reasons' => $report['batch_reasons'], 'rejections' => []];
        if (!$report['batch_ok']) {
            $this->review('IMPORT', $importId, 'BATCH_REJECTED', 'Celá dávka odmítnuta: ' . implode(', ', $report['batch_reasons']), $result['data'], $sourceId, $importId);
            $this->finish($importId, 'FAILED', count($result['data']['matches'] ?? []), 0, 0, count($result['data']['matches'] ?? []), hash('sha256', Text::json($result['data'])), implode(', ', $report['batch_reasons']));

            return $summary;
        }
        foreach ($report['matches'] as $item) {
            if ($rounds !== [] && !in_array((string) ($item['raw']['round'] ?? ''), $rounds, true)) {
                $item['status'] = DataValidator::REJECTED;
                $item['reasons'][] = 'ROUND_NOT_REQUESTED';
            }
            if ($item['status'] === DataValidator::REJECTED) {
                $summary['rejected']++;
                $summary['rejections'][] = ['reasons' => $item['reasons'], 'players' => (string) (($item['raw']['player_a']['name'] ?? '?') . ' – ' . ($item['raw']['player_b']['name'] ?? 'bye'))];
                continue;
            }
            if ($item['status'] === DataValidator::MANUAL_REVIEW) {
                $summary['review']++;
                $this->review('MATCH', null, $item['reasons'][0] ?? 'MANUAL_REVIEW', 'Zápas nelze automaticky přiřadit: ' . implode(', ', $item['reasons']), $item['raw'] + ['_sources' => $item['sources']], $sourceId, $importId);
                continue;
            }
            $outcome = $this->persistMatch($item['match'], $item['sources'], $item['has_official'], $sourceId, $importId);
            $summary[$outcome]++;
            if ($outcome === 'confirmed' && $this->db->fetch('SELECT verification_status v FROM pro_matches WHERE match_key = ?', [$item['match']['match_key']])['v'] === 'VERIFIED') {
                $summary['verified']++;
            }
        }
        $this->finish($importId, $summary['rejected'] + $summary['review'] > 0 ? 'PARTIAL' : 'COMPLETED', count($report['matches']), $summary['created'], $summary['confirmed'], $summary['rejected'], hash('sha256', Text::json($result['data'])), null);

        return $summary;
    }

    /**
     * Startovní listina turnaje. Nikdy nevymýšlí účast: hráč, který ve zdroji chybí, se nemění.
     *
     * @return array{import_id: int, list_status: string|null, upserted: int, review: int, rejected: int, batch_reasons: list<string>}
     */
    public function collectEntryList(int $tournamentId, DataProvider $provider, ?int $jobId = null, bool $priority = false): array
    {
        $tournament = $this->tournament($tournamentId);
        $sourceId = $this->sourceId($provider->sourceCode());
        $importId = $this->db->insert('pro_data_imports', ['source_id' => $sourceId, 'kind' => 'entries', 'provider' => $provider->sourceCode(), 'status' => 'RUNNING', 'notes' => 'Startovní listina: ' . $tournament['name']]);
        try {
            $result = $provider->entryList($tournament, $jobId, $priority);
        } catch (\Throwable $e) {
            $this->finish($importId, 'FAILED', 0, 0, 0, 0, null, $e->getMessage());
            throw $e;
        }
        $this->keepRaw($importId, $result);
        $report = $this->validator->entryList($tournament, $result);
        $summary = ['import_id' => $importId, 'list_status' => $report['list_status'], 'upserted' => 0, 'review' => 0, 'rejected' => 0, 'batch_reasons' => $report['batch_reasons']];
        if (!$report['batch_ok']) {
            $this->review('IMPORT', $importId, 'BATCH_REJECTED', 'Startovní listina odmítnuta: ' . implode(', ', $report['batch_reasons']), $result['data'], $sourceId, $importId);
            $this->finish($importId, 'FAILED', count($result['data']['players'] ?? []), 0, 0, 0, null, implode(', ', $report['batch_reasons']));

            return $summary;
        }
        $this->db->transaction(function () use ($report, $tournament, $sourceId, $importId, &$summary): void {
            foreach ($report['players'] as $p) {
                if ($p['status'] === DataValidator::REJECTED) {
                    $summary['rejected']++;
                    continue;
                }
                if ($p['status'] === DataValidator::MANUAL_REVIEW) {
                    $summary['review']++;
                    $this->review('ENTRY', null, $p['reasons'][0] ?? 'MANUAL_REVIEW', 'Hráč ze startovní listiny nejde přiřadit.', $p['raw'] + ['_tournament_id' => (int) $tournament['id']], $sourceId, $importId);
                    continue;
                }
                $this->db->query(
                    'INSERT INTO pro_tournament_entries (tournament_id, player_id, status, seed, source_id, import_id, verification_status)
                     VALUES (?, ?, ?, ?, ?, ?, \'PROVISIONAL\')
                     ON DUPLICATE KEY UPDATE status = VALUES(status), seed = COALESCE(VALUES(seed), seed), source_id = VALUES(source_id), import_id = VALUES(import_id)',
                    [(int) $tournament['id'], $p['player_id'], $p['entry_status'] ?? 'UNCONFIRMED', $p['seed'], $sourceId, $importId]
                );
                $summary['upserted']++;
            }
        });
        $this->finish($importId, $summary['review'] + $summary['rejected'] > 0 ? 'PARTIAL' : 'COMPLETED', count($report['players']), $summary['upserted'], 0, $summary['rejected'], hash('sha256', Text::json($result['data'])), 'list_status ' . $report['list_status']);

        return $summary;
    }

    /**
     * @param array<string, mixed> $m
     * @param list<string> $sources
     * @return string created|confirmed|conflicts
     */
    private function persistMatch(array $m, array $sources, bool $official, int $sourceId, int $importId): string
    {
        return $this->db->transaction(function () use ($m, $sources, $official, $sourceId, $importId): string {
            $existing = $this->db->fetch('SELECT * FROM pro_matches WHERE match_key = ? FOR UPDATE', [$m['match_key']]);
            $payload = Text::json($m);
            if ($existing === null) {
                $id = $this->db->insert('pro_matches', [
                    'tournament_id' => $m['tournament_id'], 'match_key' => $m['match_key'], 'round_code' => $m['round_code'], 'round_order' => $m['round_order'],
                    'player_a_id' => $m['player_a_id'], 'player_b_id' => $m['player_b_id'], 'status' => $m['status'], 'result_type' => $m['result_type'],
                    'format' => $m['format'], 'best_of_legs' => $m['best_of_legs'], 'best_of_sets' => $m['best_of_sets'],
                    'legs_a' => $m['legs_a'], 'legs_b' => $m['legs_b'], 'sets_a' => $m['sets_a'], 'sets_b' => $m['sets_b'], 'winner' => $m['winner'],
                    'verification_status' => 'PROVISIONAL', 'revision' => 1, 'content_hash' => $m['content_hash'], 'source_id' => $sourceId, 'import_id' => $importId,
                    'finished_at' => $m['status'] === 'FINISHED' ? gmdate('Y-m-d H:i:s') : null,
                ]);
                $this->writeStats($id, $m, $sourceId);
                $this->observe($id, $importId, $m['content_hash'], $payload, $sources, $official);
                $this->revision($id, 1, 'CREATE', null, $m, $sourceId, $importId);
                $this->maybeVerify($id, $m['content_hash'], $sourceId, $importId);

                return 'created';
            }
            $id = (int) $existing['id'];
            $this->observe($id, $importId, $m['content_hash'], $payload, $sources, $official);
            if ($existing['content_hash'] === $m['content_hash']) {
                $this->maybeVerify($id, $m['content_hash'], $sourceId, $importId);

                return 'confirmed';
            }
            // Probíhající zápas se smí posunout (IN_PROGRESS → FINISHED); hotový výsledek se nikdy tiše nepřepíše
            if ($existing['status'] !== 'FINISHED' && $existing['verification_status'] !== 'VERIFIED') {
                $this->db->update('pro_matches', [
                    'status' => $m['status'], 'result_type' => $m['result_type'], 'legs_a' => $m['legs_a'], 'legs_b' => $m['legs_b'],
                    'sets_a' => $m['sets_a'], 'sets_b' => $m['sets_b'], 'winner' => $m['winner'], 'content_hash' => $m['content_hash'],
                    'revision' => (int) $existing['revision'] + 1, 'import_id' => $importId,
                    'finished_at' => $m['status'] === 'FINISHED' ? gmdate('Y-m-d H:i:s') : null,
                ], 'id = :wid', ['wid' => $id]);
                $this->writeStats($id, $m, $sourceId);
                $this->revision($id, (int) $existing['revision'] + 1, 'STATUS_CHANGE', ['status' => $existing['status'], 'hash' => $existing['content_hash']], $m, $sourceId, $importId);

                return 'confirmed';
            }
            $this->db->update('pro_matches', ['verification_status' => 'CONFLICT'], 'id = :wid', ['wid' => $id]);
            $this->review('MATCH', $id, 'RESULT_CONFLICT', 'Zdroje se neshodnou na výsledku zápasu.', ['stored_hash' => $existing['content_hash'], 'new' => $m, 'sources' => $sources], $sourceId, $importId);

            return 'conflicts';
        });
    }

    /** @param array<string, mixed> $m */
    private function writeStats(int $matchId, array $m, int $sourceId): void
    {
        foreach (['a', 'b'] as $side) {
            $pid = $m['player_' . $side . '_id'];
            $s = $m['stats_' . $side];
            if ($pid === null || $s === null) {
                continue;
            }
            $advanced = $s['average'] !== null && $s['maximums_180'] !== null && $s['checkouts_100_169'] !== null && $s['checkouts_170'] !== null;
            $coverage = $advanced ? 'ADVANCED' : ($s['legs_won'] !== null || $s['sets_won'] !== null ? 'BASIC' : 'NONE');
            $this->db->query(
                'INSERT INTO pro_match_statistics (match_id, player_id, legs_won, sets_won, average, maximums_180, checkouts_100_169, checkouts_170, highest_checkout, nine_darters, coverage, source_id, verification_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'PROVISIONAL\')
                 ON DUPLICATE KEY UPDATE legs_won = VALUES(legs_won), sets_won = VALUES(sets_won), average = VALUES(average), maximums_180 = VALUES(maximums_180),
                   checkouts_100_169 = VALUES(checkouts_100_169), checkouts_170 = VALUES(checkouts_170), highest_checkout = VALUES(highest_checkout),
                   nine_darters = VALUES(nine_darters), coverage = VALUES(coverage), source_id = VALUES(source_id)',
                [$matchId, $pid, $s['legs_won'], $s['sets_won'], $s['average'] === null ? null : number_format((float) $s['average'], 2, '.', ''), $s['maximums_180'],
                    $s['checkouts_100_169'], $s['checkouts_170'], $s['highest_checkout'], $s['nine_darters'], $coverage, $sourceId]
            );
        }
    }

    /** @param list<string> $sources */
    private function observe(int $matchId, int $importId, string $hash, string $payload, array $sources, bool $official): void
    {
        $this->db->query(
            'INSERT IGNORE INTO pro_match_observations (match_id, import_id, content_hash, payload_json, source_urls_json, has_official_source) VALUES (?, ?, ?, ?, ?, ?)',
            [$matchId, $importId, $hash, $payload, Text::json($sources), $official ? 1 : 0]
        );
    }

    /**
     * Znovu vyhodnotí oficiálnost uložených citací podle aktuálního official_hosts a srovná stav zápasů:
     * VERIFIED bez oprávnění se vrátí na PROVISIONAL, PROVISIONAL, který podmínky nově splňuje, se ověří.
     * Spouští se po změně official_hosts (scripts/fantasy-reverify.php). Idempotentní.
     *
     * @return array{observations_changed: int, downgraded: int, verified: int}
     */
    public function reassessOfficialSources(): array
    {
        return $this->db->transaction(function (): array {
            $out = ['observations_changed' => 0, 'downgraded' => 0, 'verified' => 0];
            foreach ($this->db->fetchAll('SELECT id, source_urls_json, has_official_source FROM pro_match_observations FOR UPDATE') as $o) {
                $official = 0;
                foreach ((array) json_decode((string) $o['source_urls_json'], true) as $u) {
                    if (is_string($u) && $this->validator->isOfficialUrl($u)) {
                        $official = 1;
                        break;
                    }
                }
                if ($official !== (int) $o['has_official_source']) {
                    $this->db->update('pro_match_observations', ['has_official_source' => $official], 'id = :wid', ['wid' => $o['id']]);
                    $out['observations_changed']++;
                }
            }
            $rows = $this->db->fetchAll(
                "SELECT m.id, m.verification_status, m.revision, m.content_hash, s.kind source_kind
                 FROM pro_matches m JOIN pro_data_sources s ON s.id = m.source_id
                 WHERE m.verification_status IN ('VERIFIED', 'PROVISIONAL') FOR UPDATE"
            );
            foreach ($rows as $m) {
                $basis = $this->verificationBasis((int) $m['id'], (string) $m['content_hash']);
                $qualifies = $m['source_kind'] !== 'FIXTURE' && $this->qualifies($basis);
                $to = null;
                if ($m['verification_status'] === 'VERIFIED' && !$qualifies) {
                    $to = 'PROVISIONAL';
                    $out['downgraded']++;
                } elseif ($m['verification_status'] === 'PROVISIONAL' && $qualifies) {
                    $to = 'VERIFIED';
                    $out['verified']++;
                }
                if ($to === null) {
                    continue;
                }
                $this->db->update('pro_matches', ['verification_status' => $to], 'id = :wid', ['wid' => $m['id']]);
                $this->db->query('UPDATE pro_match_statistics SET verification_status = ? WHERE match_id = ?', [$to, $m['id']]);
                $this->db->insert('pro_data_revisions', [
                    'entity_type' => 'MATCH', 'entity_id' => $m['id'], 'revision' => (int) $m['revision'],
                    'change_kind' => $to === 'VERIFIED' ? 'VERIFY' : 'STATUS_CHANGE',
                    'before_json' => Text::json(['verification_status' => $m['verification_status']]), 'after_json' => Text::json(['verification_status' => $to] + $basis),
                    'reason' => 'Přepočet zdrojů podle official_hosts a corroborating_domains', 'actor' => 'SYSTEM',
                ]);
            }

            return $out;
        });
    }

    /**
     * Na čem stojí ověření výsledku: shodné sběry (importy se stejným otiskem), oficiální citace
     * a různé nezávislé domény, které stejný výsledek uvádějí.
     *
     * @return array{observations: int, official: bool, domains: list<string>}
     */
    private function verificationBasis(int $matchId, string $hash): array
    {
        $obs = $this->db->fetchAll('SELECT import_id, has_official_source, source_urls_json FROM pro_match_observations WHERE match_id = ? AND content_hash = ?', [$matchId, $hash]);
        $imports = [];
        $official = false;
        $domains = [];
        foreach ($obs as $o) {
            $imports[(int) $o['import_id']] = true;
            $official = $official || (int) $o['has_official_source'] === 1;
            foreach ((array) json_decode((string) $o['source_urls_json'], true) as $u) {
                $d = is_string($u) ? $this->validator->corroboratingDomain($u) : null;
                if ($d !== null) {
                    $domains[$d] = true;
                }
            }
        }
        $domains = array_keys($domains);
        sort($domains);

        return ['observations' => count($imports), 'official' => $official, 'domains' => $domains];
    }

    /** @param array{observations: int, official: bool, domains: list<string>} $basis */
    private function qualifies(array $basis): bool
    {
        return $basis['observations'] >= $this->settings->int('auto_verify_min_sources')
            && ($basis['official'] || count($basis['domains']) >= $this->settings->int('corroborating_min_domains'));
    }

    private function maybeVerify(int $matchId, string $hash, int $sourceId, int $importId): void
    {
        $basis = $this->verificationBasis($matchId, $hash);
        $current = $this->db->fetch('SELECT verification_status, revision FROM pro_matches WHERE id = ?', [$matchId]);
        if ($current === null || $current['verification_status'] !== 'PROVISIONAL') {
            return;
        }
        // Testovací fixtures se nikdy nestanou ověřenými skutečnými výsledky
        $fixture = $this->db->fetch("SELECT 1 FROM pro_data_sources WHERE id = ? AND kind = 'FIXTURE'", [$sourceId]) !== null;
        if (!$fixture && $this->qualifies($basis)) {
            $this->db->update('pro_matches', ['verification_status' => 'VERIFIED'], 'id = :wid', ['wid' => $matchId]);
            $this->db->query("UPDATE pro_match_statistics SET verification_status = 'VERIFIED' WHERE match_id = ?", [$matchId]);
            $this->revision($matchId, (int) $current['revision'], 'VERIFY', null, $basis, $sourceId, $importId);
        }
    }

    private function revision(int $matchId, int $revision, string $kind, mixed $before, mixed $after, int $sourceId, int $importId): void
    {
        $this->db->insert('pro_data_revisions', [
            'entity_type' => 'MATCH', 'entity_id' => $matchId, 'revision' => $revision, 'change_kind' => $kind,
            'before_json' => $before === null ? null : Text::json($before), 'after_json' => $after === null ? null : Text::json($after),
            'source_id' => $sourceId, 'import_id' => $importId, 'actor' => 'PROVIDER',
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function review(string $entityType, ?int $entityId, string $code, string $reason, array $payload, int $sourceId, int $importId): void
    {
        $this->db->insert('fantasy_data_review_queue', [
            'entity_type' => $entityType, 'entity_id' => $entityId, 'reason_code' => mb_substr($code, 0, 48), 'reason' => mb_substr($reason, 0, 500),
            'payload_json' => Text::json($payload), 'source_id' => $sourceId, 'import_id' => $importId,
        ]);
    }

    /** @param array{data: array<string, mixed>, citations: list<string>, model?: string} $result */
    private function keepRaw(int $importId, array $result): void
    {
        $this->db->query(
            'UPDATE pro_data_imports SET model = ?, citations_json = ?, raw_payload = ? WHERE id = ?',
            [isset($result['model']) ? mb_substr((string) $result['model'], 0, 64) : null, Text::json($result['citations']), Text::json($result['data']), $importId]
        );
    }

    private function finish(int $importId, string $status, int $seen, int $created, int $updated, int $rejected, ?string $hash, ?string $error): void
    {
        $this->db->query(
            'UPDATE pro_data_imports SET status = ?, records_seen = ?, records_created = ?, records_updated = ?, records_rejected = ?, payload_hash = COALESCE(?, payload_hash), error = ?, finished_at = UTC_TIMESTAMP() WHERE id = ?',
            [$status, $seen, $created, $updated, $rejected, $hash, $error === null ? null : mb_substr($error, 0, 1000), $importId]
        );
    }

    /** @return array<string, mixed> */
    private function tournament(int $id): array
    {
        return $this->db->fetch('SELECT * FROM pro_tournaments WHERE id = ?', [$id]) ?? throw FantasyException::notFound('Turnaj neexistuje.');
    }

    private function sourceId(string $code): int
    {
        $row = $this->db->fetch('SELECT id, automation_allowed FROM pro_data_sources WHERE code = ? AND is_active = 1', [$code]);
        if ($row === null) {
            throw FantasyException::invalid('UNKNOWN_SOURCE', 'Neznámý nebo vypnutý datový zdroj ' . $code . '.');
        }
        if ((int) $row['automation_allowed'] !== 1) {
            throw FantasyException::invalid('SOURCE_NOT_APPROVED', 'Zdroj ' . $code . ' nemá schválené automatizované využití.');
        }

        return (int) $row['id'];
    }
}
