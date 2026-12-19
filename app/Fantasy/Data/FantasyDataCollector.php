<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\Automation\JobQueue;
use App\Fantasy\FantasySettings;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;

/**
 * Centrální sběr zápasů a startovních listin. Jeden výsledek se získá jednou pro všechny manažery
 * (nikdy GPT požadavek na manažera). Poskytovatel dodá surová data, DataValidator je zkontroluje,
 * teprve potom se zapíšou do pro_* tabulek – vždy nejvýš jako PROVISIONAL.
 *
 * VERIFIED vzniká jen shodou alespoň auto_verify_min_sources nezávislých sběrů (různé importy se stejným
 * otiskem výsledku) a zároveň buď citací oficiálního hostu (official_hosts), nebo tím, že stejný výsledek
 * uvádí aspoň corroborating_min_domains různých feed skupin z registru. Rozpory řeší ConflictResolver:
 * sekundární zdroj nikdy nepřepíše ověřený údaj, oprava oficiálního výsledku vytvoří revizi a přepočet bodů.
 * Statistiky uvádí každý web v jiném rozsahu, takže otisky dvou webů se téměř nikdy neshodnou. Proto stačí i shoda samotného
 * výsledku (vítěz a skóre) ze dvou různých feed skupin; statistiky pak platí ze zdroje, který je uložil.
 * Fantasy odměny se počítají jen z VERIFIED.
 */
final class FantasyDataCollector
{
    private readonly ImportJournal $journal;

    /** Zdroje s vlastní databází zápasů, které se čtou přímo */
    private const DART_SITES = ['dartsapi', 'dartscores', 'mastercaller'];

    public function __construct(
        private readonly Database $db,
        private readonly DataValidator $validator,
        private readonly FantasySettings $settings,
        ?ImportJournal $journal = null,
        private readonly ?JobQueue $queue = null,
    ) {
        $this->journal = $journal ?? new ImportJournal($db, $validator->registry(), $validator);
    }

    public function journal(): ImportJournal
    {
        return $this->journal;
    }

    /**
     * @param list<string> $rounds jen tato kola (prázdné = všechna); zápasy jiných kol se odmítnou
     * @return array{import_id: int, created: int, confirmed: int, verified: int, conflicts: int, corrected: int, kept: int, review: int, rejected: int, found: int, finished_ids: list<int>, batch_reasons: list<string>, rejections: list<array{reasons: list<string>, players: string}>}
     */
    public function collectMatchResults(int $tournamentId, DataProvider $provider, ?int $jobId = null, bool $priority = false, array $rounds = [], string $mode = DataProvider::MODE_RESULTS): array
    {
        $tournament = $this->tournament($tournamentId);
        if ($tournament['status'] === 'CANCELLED') {
            throw FantasyException::conflict('TOURNAMENT_CANCELLED', 'Turnaj je zrušený; výsledky se nesbírají.');
        }
        $kind = $mode === DataProvider::MODE_RESULTS ? 'results' : $mode;
        ['import_id' => $importId, 'source_id' => $sourceId] = $this->journal->start($provider, $kind, ucfirst($kind) . ': ' . $tournament['name'] . ($rounds !== [] ? ' (' . implode(',', $rounds) . ')' : ''));
        try {
            $result = $provider->matchResults($tournament, $jobId, $priority, $rounds, $mode);
        } catch (\Throwable $e) {
            $this->journal->finish($importId, 'FAILED', 0, 0, 0, 0, null, $e->getMessage());
            throw $e;
        }
        $this->journal->keepRaw($importId, $result);
        $report = $this->validator->matchResults($tournament, $result);
        $summary = ['import_id' => $importId, 'created' => 0, 'confirmed' => 0, 'verified' => 0, 'conflicts' => 0, 'corrected' => 0, 'kept' => 0, 'review' => 0, 'rejected' => 0,
            'found' => count($result['data']['matches'] ?? []), 'finished_ids' => [], 'batch_reasons' => $report['batch_reasons'], 'rejections' => []];
        if (!$report['batch_ok']) {
            $this->journal->review('IMPORT', $importId, 'BATCH_REJECTED', 'Celá dávka odmítnuta: ' . implode(', ', $report['batch_reasons']), $result['data'], $sourceId, $importId);
            $this->journal->finish($importId, 'FAILED', $summary['found'], 0, 0, $summary['found'], hash('sha256', Text::json($result['data'])), implode(', ', $report['batch_reasons']));

            return $summary;
        }
        foreach ($report['matches'] as $item) {
            // Známý zápas pod jiným názvem kola (LAST_64 × ROUND_2) vyžádaný byl
            if ($rounds !== [] && !in_array((string) ($item['raw']['round'] ?? ''), $rounds, true) && ($item['match'] === null || !in_array($this->alignRound($item['match'])['round_code'], $rounds, true))) {
                $item['status'] = DataValidator::REJECTED;
                $item['reasons'][] = 'ROUND_NOT_REQUESTED';
            }
            if ($mode === DataProvider::MODE_DRAW && $item['match'] !== null && $item['match']['status'] === 'FINISHED' && !$this->exists($item['match']['match_key'])) {
                // Losování nesmí založit výsledek; dokončený zápas přijde řádným sběrem výsledků
                $item['status'] = DataValidator::REJECTED;
                $item['reasons'][] = 'RESULT_IN_DRAW';
            }
            if ($item['status'] === DataValidator::REJECTED) {
                $summary['rejected']++;
                $summary['rejections'][] = ['reasons' => $item['reasons'], 'players' => (string) (($item['raw']['player_a']['name'] ?? '?') . ' – ' . ($item['raw']['player_b']['name'] ?? 'bye'))];
                continue;
            }
            if ($item['status'] === DataValidator::MANUAL_REVIEW) {
                $summary['review']++;
                $this->journal->review('MATCH', null, $item['reasons'][0] ?? 'MANUAL_REVIEW', 'Zápas nelze automaticky přiřadit: ' . implode(', ', $item['reasons']), $item['raw'] + ['_sources' => $item['sources'], '_tournament_id' => $tournamentId], $sourceId, $importId);
                continue;
            }
            [$outcome, $matchId, $becameFinished] = $this->persistMatch($this->alignRound($item['match']), $item['sources'], $item['has_official'], $sourceId, $importId);
            $summary[$outcome]++;
            if ($becameFinished) {
                $summary['finished_ids'][] = $matchId;
            }
            if (in_array($outcome, ['created', 'confirmed', 'corrected'], true) && $this->db->fetch('SELECT verification_status v FROM pro_matches WHERE id = ?', [$matchId])['v'] === 'VERIFIED') {
                $summary['verified']++;
            }
        }
        $stored = $summary['created'] + $summary['confirmed'] + $summary['corrected'];
        $this->db->query('UPDATE pro_tournaments SET last_synced_at = ?, data_stale = 0' . ($mode === DataProvider::MODE_DRAW && $stored > 0 ? ', draw_published = 1' : '') . ' WHERE id = ?', [Clock::now()->format('Y-m-d H:i:s'), $tournamentId]);
        $this->journal->finish($importId, $summary['rejected'] + $summary['review'] > 0 ? 'PARTIAL' : 'COMPLETED', count($report['matches']), $summary['created'], $summary['confirmed'] + $summary['corrected'], $summary['rejected'], hash('sha256', Text::json($result['data'])), null);
        if ($summary['finished_ids'] !== [] && $this->queue !== null && $this->db->fetch("SELECT 1 FROM fantasy_sync_schedule WHERE job_type = 'sync_match_statistics' AND enabled = 1") !== null) {
            // Nově dokončené zápasy bez podrobných statistik → sync_match_statistics (událost)
            $this->queue->enqueue('sync_match_statistics', 't:' . $tournamentId, ['tournament_id' => $tournamentId], 2);
        }

        return $summary;
    }

    /**
     * Startovní listina turnaje. Nikdy nevymýšlí účast: hráč, který ve zdroji chybí, se nemění.
     * $withdrawalsOnly: zdroj hlásí jen změny (odhlášení, náhradníky) – ostatní hráči zůstávají, jak jsou.
     *
     * @return array{import_id: int, list_status: string|null, upserted: int, changed: int, review: int, rejected: int, batch_reasons: list<string>}
     */
    public function collectEntryList(int $tournamentId, DataProvider $provider, ?int $jobId = null, bool $priority = false, bool $withdrawalsOnly = false): array
    {
        $tournament = $this->tournament($tournamentId);
        ['import_id' => $importId, 'source_id' => $sourceId] = $this->journal->start($provider, $withdrawalsOnly ? 'withdrawals' : 'entries', ($withdrawalsOnly ? 'Odhlášení: ' : 'Startovní listina: ') . $tournament['name']);
        try {
            $result = $provider->entryList($tournament, $jobId, $priority, $withdrawalsOnly);
        } catch (\Throwable $e) {
            $this->journal->finish($importId, 'FAILED', 0, 0, 0, 0, null, $e->getMessage());
            throw $e;
        }
        $this->journal->keepRaw($importId, $result);
        $report = $this->validator->entryList($tournament, $result);
        $summary = ['import_id' => $importId, 'list_status' => $report['list_status'], 'upserted' => 0, 'changed' => 0, 'review' => 0, 'rejected' => 0, 'batch_reasons' => $report['batch_reasons']];
        if (!$report['batch_ok']) {
            $this->journal->review('IMPORT', $importId, 'BATCH_REJECTED', 'Startovní listina odmítnuta: ' . implode(', ', $report['batch_reasons']), $result['data'], $sourceId, $importId);
            $this->journal->finish($importId, 'FAILED', count($result['data']['players'] ?? []), 0, 0, 0, null, implode(', ', $report['batch_reasons']));

            return $summary;
        }
        $official = false;
        foreach ($report['sources'] as $u) {
            $official = $official || $this->validator->isOfficialUrl($u);
        }
        $now = Clock::now()->format('Y-m-d H:i:s');
        $this->db->transaction(function () use ($report, $tournament, $sourceId, $importId, $official, $now, &$summary): void {
            foreach ($report['players'] as $p) {
                if ($p['status'] === DataValidator::REJECTED) {
                    $summary['rejected']++;
                    continue;
                }
                if ($p['status'] === DataValidator::MANUAL_REVIEW) {
                    $summary['review']++;
                    $this->journal->review('ENTRY', null, $p['reasons'][0] ?? 'MANUAL_REVIEW', 'Hráč ze startovní listiny nejde přiřadit.', $p['raw'] + ['_tournament_id' => (int) $tournament['id']], $sourceId, $importId);
                    continue;
                }
                $status = $p['entry_status'] ?? 'UNCONFIRMED';
                $before = $this->db->fetch('SELECT id, status, verification_status FROM pro_tournament_entries WHERE tournament_id = ? AND player_id = ? FOR UPDATE', [(int) $tournament['id'], $p['player_id']]);
                if ($status === 'UNCONFIRMED' && $before !== null && $before['status'] === 'CONFIRMED' && $before['verification_status'] === 'VERIFIED') {
                    $status = 'CONFIRMED'; // neúplná listina potvrzenou účast nezpochybňuje
                }
                // Potvrzená účast z oficiální uzavřené listiny = VERIFIED; jinak PROVISIONAL. Už ověřenou účast (i administrátorem) stejný údaj nezneplatní
                $verification = ($official && $report['list_status'] === 'FINAL') || ($before !== null && $before['verification_status'] === 'VERIFIED' && $before['status'] === $status) ? 'VERIFIED' : 'PROVISIONAL';
                $this->db->query(
                    'INSERT INTO pro_tournament_entries (tournament_id, player_id, status, seed, entry_route, source_id, import_id, verification_status, last_verified_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE status = VALUES(status), seed = COALESCE(VALUES(seed), seed), entry_route = COALESCE(VALUES(entry_route), entry_route),
                       source_id = VALUES(source_id), import_id = VALUES(import_id), verification_status = VALUES(verification_status), last_verified_at = VALUES(last_verified_at)',
                    [(int) $tournament['id'], $p['player_id'], $status, $p['seed'], $p['entry_route'] ?? null, $sourceId, $importId, $verification, $now]
                );
                $entryId = $before !== null ? (int) $before['id'] : (int) $this->db->fetch('SELECT id FROM pro_tournament_entries WHERE tournament_id = ? AND player_id = ?', [(int) $tournament['id'], $p['player_id']])['id'];
                $this->journal->cite('ENTRY', $entryId, $importId, $report['sources']);
                if ($before !== null && $before['status'] !== $status) {
                    $summary['changed']++;
                    $this->db->insert('pro_data_revisions', [
                        'entity_type' => 'ENTRY', 'entity_id' => $entryId, 'revision' => 1, 'change_kind' => 'STATUS_CHANGE',
                        'before_json' => Text::json(['status' => $before['status']]), 'after_json' => Text::json(['status' => $status]),
                        'source_id' => $sourceId, 'import_id' => $importId, 'actor' => 'PROVIDER',
                    ]);
                }
                $summary['upserted']++;
            }
        });
        $this->db->query('UPDATE pro_tournaments SET last_synced_at = ?, data_stale = 0 WHERE id = ?', [$now, (int) $tournament['id']]);
        $this->journal->finish($importId, $summary['review'] + $summary['rejected'] > 0 ? 'PARTIAL' : 'COMPLETED', count($report['players']), $summary['upserted'], $summary['changed'], $summary['rejected'], hash('sha256', Text::json($result['data'])), 'list_status ' . $report['list_status']);

        return $summary;
    }

    /**
     * Dostupnost statistik v dokončených odehraných zápasech turnaje (pro report a pravidlo „neboduj, co není u všech“).
     *
     * @return array{matches: int, fields: array<string, float>}
     */
    public function statCoverage(int $tournamentId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT s.* FROM pro_match_statistics s JOIN pro_matches m ON m.id = s.match_id
             WHERE m.tournament_id = ? AND m.status = 'FINISHED' AND m.result_type = 'PLAYED' AND m.verification_status <> 'REJECTED'",
            [$tournamentId]
        );
        $cols = ['legs_won', 'sets_won', 'average', 'first9_average', 'maximums_180', 'scores_140_plus', 'scores_100_plus', 'checkouts_100_169', 'checkouts_170', 'highest_checkout', 'checkout_pct', 'nine_darters'];
        $fields = [];
        foreach ($cols as $c) {
            $have = count(array_filter($rows, static fn (array $r): bool => $r[$c] !== null));
            $fields[$c] = $rows === [] ? 0.0 : round($have / count($rows) * 100, 1);
        }

        return ['matches' => (int) (count($rows) / 2), 'fields' => $fields];
    }

    /**
     * @param array<string, mixed> $m
     * @param list<string> $sources
     * @return array{0: string, 1: int, 2: bool} výsledek (created|confirmed|conflicts|corrected|kept), ID zápasu, zda se zápas právě dokončil
     */
    private function persistMatch(array $m, array $sources, bool $official, int $sourceId, int $importId): array
    {
        return $this->db->transaction(function () use ($m, $sources, $official, $sourceId, $importId): array {
            $existing = $this->db->fetch('SELECT * FROM pro_matches WHERE match_key = ? FOR UPDATE', [$m['match_key']]);
            $payload = Text::json($m);
            $finishedAt = $m['status'] === 'FINISHED' ? Clock::now()->format('Y-m-d H:i:s') : null;
            if ($existing === null) {
                $id = $this->db->insert('pro_matches', [
                    'tournament_id' => $m['tournament_id'], 'match_key' => $m['match_key'], 'round_code' => $m['round_code'], 'round_order' => $m['round_order'],
                    'player_a_id' => $m['player_a_id'], 'player_b_id' => $m['player_b_id'], 'status' => $m['status'], 'result_type' => $m['result_type'],
                    'format' => $m['format'], 'best_of_legs' => $m['best_of_legs'], 'best_of_sets' => $m['best_of_sets'],
                    'legs_a' => $m['legs_a'], 'legs_b' => $m['legs_b'], 'sets_a' => $m['sets_a'], 'sets_b' => $m['sets_b'], 'winner' => $m['winner'],
                    'external_ref' => $m['external_id'] ?? null, 'scheduled_at' => $m['scheduled_at'] ?? null,
                    'verification_status' => 'PROVISIONAL', 'revision' => 1, 'content_hash' => $m['content_hash'], 'source_id' => $sourceId, 'import_id' => $importId,
                    'finished_at' => $m['finished_at'] ?? $finishedAt,
                ]);
                $this->writeStats($id, $m, $sourceId);
                $this->observe($id, $importId, $m['content_hash'], $payload, $sources, $official);
                $this->journal->cite('MATCH', $id, $importId, $sources);
                $this->revision($id, 1, 'CREATE', null, $m, $sourceId, $importId);
                $this->maybeVerify($id, $m['content_hash'], $sourceId, $importId);

                return ['created', $id, $m['status'] === 'FINISHED'];
            }
            $id = (int) $existing['id'];
            $this->observe($id, $importId, $m['content_hash'], $payload, $sources, $official);
            $this->journal->cite('MATCH', $id, $importId, $sources);
            if ($existing['content_hash'] === $m['content_hash']) {
                if ($this->yields($existing, $sourceId)) {
                    $this->db->update('pro_matches', ['source_id' => $sourceId], 'id = :wid', ['wid' => $id]);
                    $this->writeStats($id, $m, $sourceId);
                } else {
                    $this->sameResult($existing, $m, $sourceId); // doplní den zápasu
                }
                $this->maybeVerify($id, $m['content_hash'], $sourceId, $importId);

                return ['confirmed', $id, false];
            }
            $same = $this->sameResult($existing, $m, $sourceId);
            if ($same === 'confirm') {
                $this->maybeVerify($id, (string) $existing['content_hash'], $sourceId, $importId);

                return ['confirmed', $id, false];
            }
            $storedBasis = $this->verificationBasis($id, (string) $existing['content_hash']);
            $newBasis = $this->verificationBasis($id, $m['content_hash']);
            $decision = ConflictResolver::decide(
                ['status' => (string) $existing['status'], 'verification_status' => (string) $existing['verification_status']],
                ['qualifies' => $this->qualifies($storedBasis), 'official' => $storedBasis['official']],
                ['qualifies' => $this->qualifies($newBasis), 'official' => $newBasis['official'] || $official],
            );
            if ($same === 'enrich') {
                $decision = ConflictResolver::PROGRESS;
            }
            if ($decision === ConflictResolver::PROGRESS || $decision === ConflictResolver::CORRECT) {
                $kind = $decision === ConflictResolver::CORRECT ? 'CORRECTION' : 'STATUS_CHANGE';
                $this->db->update('pro_matches', [
                    'status' => $m['status'], 'result_type' => $m['result_type'], 'legs_a' => $m['legs_a'], 'legs_b' => $m['legs_b'],
                    'sets_a' => $m['sets_a'], 'sets_b' => $m['sets_b'], 'winner' => $m['winner'], 'content_hash' => $m['content_hash'],
                    'best_of_legs' => $m['best_of_legs'] ?? $existing['best_of_legs'], 'best_of_sets' => $m['best_of_sets'] ?? $existing['best_of_sets'],
                    'revision' => (int) $existing['revision'] + 1, 'import_id' => $importId, 'source_id' => $same === 'enrich' ? $sourceId : $existing['source_id'],
                    'verification_status' => $existing['verification_status'] === 'VERIFIED' || $existing['verification_status'] === 'CONFLICT' ? 'PROVISIONAL' : $existing['verification_status'],
                    'verification_method' => null, 'verified_at' => null,
                    'finished_at' => ($same === 'enrich' ? $m['finished_at'] ?? null : null) ?? $existing['finished_at'] ?? $finishedAt,
                ], 'id = :wid', ['wid' => $id]);
                $this->writeStats($id, $m, $sourceId);
                $this->revision($id, (int) $existing['revision'] + 1, $kind, ['status' => $existing['status'], 'hash' => $existing['content_hash'], 'legs' => [$existing['legs_a'], $existing['legs_b']], 'sets' => [$existing['sets_a'], $existing['sets_b']], 'winner' => $existing['winner']], $m, $sourceId, $importId);
                $this->maybeVerify($id, $m['content_hash'], $sourceId, $importId);
                if ($decision === ConflictResolver::CORRECT) {
                    $this->journal->review('MATCH', $id, 'RESULT_CORRECTED', 'Výsledek opraven podle ověřené novější verze (revize ' . ((int) $existing['revision'] + 1) . ').', ['before_hash' => $existing['content_hash'], 'after' => $m], $sourceId, $importId);
                    // Bezpečný přepočet fantasy bodů pro turnaj (idempotentní úloha)
                    $this->queue?->enqueue('calculate_fantasy_points', 't:' . $m['tournament_id'], ['tournament_id' => $m['tournament_id'], 'reason' => 'correction', 'match_id' => $id], 1);
                }

                return [$decision === ConflictResolver::CORRECT ? 'corrected' : 'confirmed', $id, $existing['status'] !== 'FINISHED' && $m['status'] === 'FINISHED'];
            }
            if ($decision === ConflictResolver::KEEP && $this->fillVerified($existing, $m, $sourceId)) {
                return ['confirmed', $id, false];
            }
            if ($decision === ConflictResolver::KEEP) {
                $this->journal->review('MATCH', $id, 'SECONDARY_DISAGREES', 'Sekundární zdroj uvádí jiný výsledek než ověřený záznam; ověřený údaj se nemění.', ['stored_hash' => $existing['content_hash'], 'new' => $m, 'sources' => $sources], $sourceId, $importId);

                return ['kept', $id, false];
            }
            $this->db->update('pro_matches', ['verification_status' => 'CONFLICT'], 'id = :wid', ['wid' => $id]);
            $this->journal->review('MATCH', $id, 'RESULT_CONFLICT', 'Zdroje se neshodnou na výsledku zápasu.', ['stored_hash' => $existing['content_hash'], 'new' => $m, 'sources' => $sources], $sourceId, $importId);

            return ['conflicts', $id, false];
        });
    }

    /**
     * Stejný výsledek, jen jiná sada statistik – to není rozpor. Darts API a dartsové weby doplní podrobnější statistiky k neověřenému zápasu,
     * Wikipedie (jen průměry) nikdy nepřepíše podrobnější záznam.
     *
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $m
     */
    private function sameResult(array $existing, array $m, int $sourceId): ?string
    {
        if ($this->echoes($existing, $m, $sourceId)) {
            return 'confirm';
        }
        $incomplete = false;
        foreach (['status', 'winner', 'legs_a', 'legs_b', 'sets_a', 'sets_b'] as $k) {
            if ((string) ($existing[$k] ?? '') === (string) ($m[$k] ?? '')) {
                continue;
            }
            // Uloženému záznamu skóre chybí a zbytek souhlasí: doplnit, ne rozpor
            if ($existing[$k] !== null && $this->yields($existing, $sourceId)) {
                return 'enrich';
            }
            if ($existing[$k] !== null) {
                return null;
            }
            $incomplete = true;
        }
        $code = $this->sourceCode($sourceId);
        if ($code === 'openai_web_search' && $this->yields($existing, $sourceId)) {
            return 'enrich';
        }
        if (!in_array($code, ['wikipedia', ...self::DART_SITES], true) || ($incomplete && $existing['verification_status'] !== 'PROVISIONAL')) {
            return null;
        }
        if ($incomplete) {
            return 'enrich';
        }
        if ($code === 'wikipedia') {
            $patch = [];
            if ($existing['verification_status'] === 'PROVISIONAL' && $this->sourceCode((int) $existing['source_id']) === 'openai_web_search') {
                // Údaj z vyhledávače potvrzený stránkou turnaje: statistiky zůstanou, zdrojem je stránka
                $patch['source_id'] = $sourceId;
            }
            // Bez dne zápasu ve zdroji se dřív uložil čas sběru; den z turnajové stránky je správně
            if (($m['finished_at'] ?? null) !== null && substr((string) $existing['finished_at'], 0, 10) !== substr((string) $m['finished_at'], 0, 10)) {
                $patch['finished_at'] = $m['finished_at'];
            }
            if ($patch !== []) {
                $this->db->update('pro_matches', $patch, 'id = :wid', ['wid' => (int) $existing['id']]);
            }

            return 'confirm';
        }

        if ($existing['verification_status'] !== 'PROVISIONAL') {
            return null;
        }
        if (($m['stats_a']['average'] ?? $m['stats_a']['maximums_180'] ?? $m['stats_b']['average'] ?? $m['stats_b']['maximums_180'] ?? null) !== null) {
            return 'enrich';
        }
        if ($this->sourceCode((int) $existing['source_id']) === 'wikipedia') {
            $this->db->update('pro_matches', ['source_id' => $sourceId, 'finished_at' => $m['finished_at'] ?? $existing['finished_at']], 'id = :wid', ['wid' => (int) $existing['id']]);
        }

        return 'confirm';
    }

    /**
     * Druhý zdroj uvádí tentýž výsledek, ale sám nic lepšího nemá: vyhledávač proti dartsovému webu, nebo zápas na sety bez počtu legů.
     * Výsledek potvrzuje, uložené údaje se nemění.
     *
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $m
     */
    private function echoes(array $existing, array $m, int $sourceId): bool
    {
        if ($existing['status'] !== 'FINISHED' || $m['status'] !== 'FINISHED' || $existing['verification_status'] === 'CONFLICT' || $existing['winner'] !== $m['winner']
            || $existing['result_type'] !== $m['result_type'] || $existing['format'] !== $m['format'] || $this->yields($existing, $sourceId)) {
            return false;
        }
        $missing = false;
        foreach (['legs', 'sets'] as $unit) {
            foreach (['a', 'b'] as $side) {
                [$old, $new] = [$existing[$unit . '_' . $side], $m[$unit . '_' . $side]];
                $minor = $m['format'] === 'SETS' && $unit === 'legs';
                if ($new === null && $old !== null && $minor) {
                    $missing = true;
                } elseif ((string) ($old ?? '') !== (string) ($new ?? '')) {
                    return false;
                }
            }
        }
        $code = $this->sourceCode($sourceId);

        return $code !== 'wikipedia' && ($missing || ($code === 'openai_web_search' && in_array($this->sourceCode((int) $existing['source_id']), self::DART_SITES, true)));
    }

    /**
     * Ověřený zápas se stejným výsledkem z dartsového webu: doplní jen statistiky, které chybí. Výsledek, uložené hodnoty
     * ani otisk ověření se nemění. Když se liší výsledek nebo známá hodnota, neudělá nic.
     *
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $m
     */
    private function fillVerified(array $existing, array $m, int $sourceId): bool
    {
        if (!in_array($this->sourceCode($sourceId), self::DART_SITES, true)) {
            return false;
        }
        foreach (['status', 'result_type', 'winner', 'legs_a', 'legs_b', 'sets_a', 'sets_b'] as $k) {
            if ($existing[$k] !== null && (string) $existing[$k] !== (string) ($m[$k] ?? '')) {
                return false;
            }
        }
        $columns = ['average' => 'average', 'maximums_180' => 'maximums_180', 'checkouts_100_169' => 'checkouts_100_169', 'checkouts_170' => 'checkouts_170',
            'highest_checkout' => 'highest_checkout', 'checkout_pct' => 'checkout_percentage', 'nine_darters' => 'nine_darters'];
        $patches = [];
        foreach (['a', 'b'] as $side) {
            $s = $m['stats_' . $side];
            $row = $this->db->fetch('SELECT * FROM pro_match_statistics WHERE match_id = ? AND player_id = ?', [(int) $existing['id'], $m['player_' . $side . '_id']]);
            if ($row === null || $s === null) {
                return false;
            }
            foreach ($columns as $column => $key) {
                if ($row[$column] === null) {
                    $s[$key] === null || $patches[(int) $row['id']][$column] = $s[$key];
                } elseif ($s[$key] !== null && abs((float) $row[$column] - (float) $s[$key]) > 0.011) {
                    return false;
                }
            }
        }
        foreach ($patches as $rowId => $patch) {
            $this->db->update('pro_match_statistics', $patch, 'id = :wid', ['wid' => $rowId]);
            $row = $this->db->fetch('SELECT average, maximums_180, checkouts_100_169, checkouts_170 FROM pro_match_statistics WHERE id = ?', [$rowId]);
            if (!in_array(null, (array) $row, true)) {
                $this->db->update('pro_match_statistics', ['coverage' => 'ADVANCED', 'missing_fields' => null], 'id = :wid', ['wid' => $rowId]);
            }
        }

        return true;
    }

    /**
     * Neověřený výsledek z Wikipedie ustoupí každému dartsovému zdroji, výsledek z vyhledávače jen zdroji čtenému přímo.
     *
     * @param array<string, mixed> $existing
     */
    private function yields(array $existing, int $sourceId): bool
    {
        $new = $this->sourceCode($sourceId);

        return $existing['verification_status'] !== 'VERIFIED' && match ($this->sourceCode((int) $existing['source_id'])) {
            'wikipedia' => $new === 'openai_web_search' || in_array($new, self::DART_SITES, true),
            'openai_web_search' => in_array($new, self::DART_SITES, true),
            default => false,
        };
    }

    private function sourceCode(int $sourceId): string
    {
        return (string) ($this->db->fetch('SELECT code FROM pro_data_sources WHERE id = ?', [$sourceId])['code'] ?? '');
    }

    /**
     * Zdroje pojmenují totéž kolo různě (ROUND_2 × LAST_64). Když v turnaji už je dohraný zápas stejné dvojice se stejným skóre,
     * je to tentýž zápas a převezme se jeho kolo, aby se nezaložil podruhé.
     *
     * @param array<string, mixed> $m
     * @return array<string, mixed>
     */
    private function alignRound(array $m): array
    {
        if ($m['status'] !== 'FINISHED' || $m['player_b_id'] === null || $this->exists($m['match_key'])) {
            return $m;
        }
        $rows = $this->db->fetchAll("SELECT round_code, round_order FROM pro_matches WHERE tournament_id = ? AND player_a_id = ? AND player_b_id = ? AND status = 'FINISHED' AND winner = ?
            AND legs_a <=> ? AND legs_b <=> ? AND sets_a <=> ? AND sets_b <=> ?", [$m['tournament_id'], $m['player_a_id'], $m['player_b_id'], $m['winner'], $m['legs_a'], $m['legs_b'], $m['sets_a'], $m['sets_b']]);
        if ($rows === []) {
            // Tatáž dvojice spolu v jeden den nehraje dvakrát: jiné skóre je rozpor nebo oprava téhož zápasu
            $rows = $this->db->fetchAll('SELECT round_code, round_order FROM pro_matches WHERE tournament_id = ? AND player_a_id = ? AND player_b_id = ? AND DATE(finished_at) = DATE(?)',
                [$m['tournament_id'], $m['player_a_id'], $m['player_b_id'], $m['finished_at'] ?? null]);
        }
        if (count($rows) !== 1) {
            return $m;
        }
        $m['round_code'] = (string) $rows[0]['round_code'];
        $m['round_order'] = (int) $rows[0]['round_order'];
        $m['match_key'] = DataValidator::matchKey((int) $m['tournament_id'], $m['round_code'], (int) $m['player_a_id'], (int) $m['player_b_id']);
        $m['content_hash'] = DataValidator::contentHash($m);

        return $m;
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
            $missing = $m['status'] === 'FINISHED' && $m['result_type'] === 'PLAYED'
                ? implode(',', array_keys(array_filter($s, static fn ($v, $k): bool => $v === null && !($k === 'sets_won' && $m['format'] === 'LEGS'), ARRAY_FILTER_USE_BOTH)))
                : null;
            $f = static fn ($v): ?string => $v === null ? null : number_format((float) $v, 2, '.', '');
            $this->db->query(
                'INSERT INTO pro_match_statistics (match_id, player_id, legs_won, sets_won, average, first9_average, maximums_180, scores_140_plus, scores_100_plus,
                    checkouts_100_169, checkouts_170, highest_checkout, checkout_pct, nine_darters, coverage, missing_fields, source_id, verification_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'PROVISIONAL\')
                 ON DUPLICATE KEY UPDATE legs_won = VALUES(legs_won), sets_won = VALUES(sets_won), average = VALUES(average), first9_average = VALUES(first9_average),
                   maximums_180 = VALUES(maximums_180), scores_140_plus = VALUES(scores_140_plus), scores_100_plus = VALUES(scores_100_plus),
                   checkouts_100_169 = VALUES(checkouts_100_169), checkouts_170 = VALUES(checkouts_170), highest_checkout = VALUES(highest_checkout),
                   checkout_pct = VALUES(checkout_pct), nine_darters = VALUES(nine_darters), coverage = VALUES(coverage), missing_fields = VALUES(missing_fields),
                   source_id = VALUES(source_id), verification_status = \'PROVISIONAL\'',
                [$matchId, $pid, $s['legs_won'], $s['sets_won'], $f($s['average']), $f($s['first_nine_average'] ?? null), $s['maximums_180'], $s['scores_140_plus'] ?? null,
                    $s['scores_100_plus'] ?? null, $s['checkouts_100_169'], $s['checkouts_170'], $s['highest_checkout'], $f($s['checkout_percentage'] ?? null), $s['nine_darters'],
                    $coverage, $missing === '' ? null : ($missing === null ? null : mb_substr($missing, 0, 400)), $sourceId]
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
     * Přepočet po změně pravidel ověřování (official_hosts, feed skupiny, verze otisku):
     * přepočítá otisky pozorování ze surových dat, oficiálnost citací a stav zápasů.
     * VERIFIED bez oprávnění se vrátí na PROVISIONAL, PROVISIONAL, který podmínky nově splňuje, se ověří.
     * Spouští se scripts/fantasy-reverify.php. Idempotentní.
     *
     * @return array{observations_changed: int, rehashed: int, downgraded: int, verified: int}
     */
    public function reassessOfficialSources(): array
    {
        return $this->db->transaction(function (): array {
            $out = ['observations_changed' => 0, 'rehashed' => 0, 'downgraded' => 0, 'verified' => 0];
            foreach ($this->db->fetchAll('SELECT id, match_id, content_hash, payload_json, source_urls_json, has_official_source FROM pro_match_observations FOR UPDATE') as $o) {
                $official = 0;
                foreach ((array) json_decode((string) $o['source_urls_json'], true) as $u) {
                    if (is_string($u) && $this->validator->isOfficialUrl($u)) {
                        $official = 1;
                        break;
                    }
                }
                $payload = (array) json_decode((string) $o['payload_json'], true);
                $hash = isset($payload['round_code']) ? DataValidator::contentHash($payload) : (string) $o['content_hash'];
                if ($official !== (int) $o['has_official_source'] || $hash !== $o['content_hash']) {
                    $this->db->update('pro_match_observations', ['has_official_source' => $official, 'content_hash' => $hash], 'id = :wid', ['wid' => $o['id']]);
                    $out['observations_changed']++;
                }
            }
            // Otisk uloženého zápasu = otisk jeho posledního pozorování se stejnými daty
            foreach ($this->db->fetchAll('SELECT id, content_hash FROM pro_matches FOR UPDATE') as $m) {
                $obs = $this->db->fetch('SELECT payload_json FROM pro_match_observations WHERE match_id = ? ORDER BY id DESC LIMIT 1', [$m['id']]);
                if ($obs === null) {
                    continue;
                }
                $row = $this->db->fetch('SELECT legs_a, legs_b, sets_a, sets_b, winner, status FROM pro_matches WHERE id = ?', [$m['id']]);
                foreach ($this->db->fetchAll('SELECT payload_json FROM pro_match_observations WHERE match_id = ? ORDER BY id DESC', [$m['id']]) as $o) {
                    $p = (array) json_decode((string) $o['payload_json'], true);
                    if (($p['legs_a'] ?? null) === ($row['legs_a'] === null ? null : (int) $row['legs_a']) && ($p['legs_b'] ?? null) === ($row['legs_b'] === null ? null : (int) $row['legs_b'])
                        && ($p['winner'] ?? null) === $row['winner'] && ($p['status'] ?? null) === $row['status']) {
                        $hash = DataValidator::contentHash($p);
                        if ($hash !== $m['content_hash']) {
                            $this->db->update('pro_matches', ['content_hash' => $hash], 'id = :wid', ['wid' => $m['id']]);
                            $out['rehashed']++;
                        }
                        break;
                    }
                }
            }
            $rows = $this->db->fetchAll(
                "SELECT m.id, m.verification_status, m.verification_method, m.revision, m.content_hash, s.kind source_kind
                 FROM pro_matches m JOIN pro_data_sources s ON s.id = m.source_id
                 WHERE m.verification_status IN ('VERIFIED', 'PROVISIONAL') FOR UPDATE"
            );
            foreach ($rows as $m) {
                if ($m['verification_method'] === 'ADMIN') {
                    continue;
                }
                $basis = $this->verificationBasis((int) $m['id'], (string) $m['content_hash']);
                if (!$this->qualifies($basis)) {
                    $basis = $this->resultBasis((int) $m['id'], (string) $m['content_hash']) ?? $basis;
                }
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
                    if ($m['verification_status'] === 'VERIFIED' && $m['verification_method'] === null) {
                        // Doplnění metody u zápasů ověřených před jejím zavedením
                        $this->db->update('pro_matches', ['verification_method' => $basis['official'] ? 'OFFICIAL_SOURCE' : 'CORROBORATED'], 'id = :wid', ['wid' => $m['id']]);
                    }
                    continue;
                }
                $this->setVerification((int) $m['id'], $to, $to === 'VERIFIED' ? ($basis['official'] ? 'OFFICIAL_SOURCE' : 'CORROBORATED') : null);
                $this->db->insert('pro_data_revisions', [
                    'entity_type' => 'MATCH', 'entity_id' => $m['id'], 'revision' => (int) $m['revision'],
                    'change_kind' => $to === 'VERIFIED' ? 'VERIFY' : 'STATUS_CHANGE',
                    'before_json' => Text::json(['verification_status' => $m['verification_status']]), 'after_json' => Text::json(['verification_status' => $to] + $basis),
                    'reason' => 'Přepočet zdrojů podle official_hosts a feed skupin', 'actor' => 'SYSTEM',
                ]);
            }

            return $out;
        });
    }

    /**
     * Na čem stojí ověření výsledku: shodné sběry (importy se stejným otiskem), oficiální citace
     * a různé nezávislé feed skupiny, které stejný výsledek uvádějí.
     *
     * @return array{observations: int, official: bool, domains: list<string>}
     */
    public function verificationBasis(int $matchId, string $hash): array
    {
        return $this->basis($matchId, static fn (array $o): bool => $o['content_hash'] === $hash);
    }

    /**
     * Ověření shodou výsledku: stejný vítěz a skóre ze dvou různých feed skupin, i když každá uvádí jiné statistiky.
     *
     * @return array{observations: int, official: bool, domains: list<string>}|null null = nezávislé zdroje se neshodly
     */
    private function resultBasis(int $matchId, string $hash): ?array
    {
        $row = $this->db->fetch('SELECT payload_json FROM pro_match_observations WHERE match_id = ? AND content_hash = ? LIMIT 1', [$matchId, $hash]);
        $key = $row === null ? null : self::resultKey((string) $row['payload_json']);
        if ($key === null) {
            return null;
        }
        $basis = $this->basis($matchId, static fn (array $o): bool => self::resultKey((string) $o['payload_json']) === $key);

        return count($basis['domains']) >= max(2, $this->settings->int('corroborating_min_domains')) && $basis['observations'] >= $this->settings->int('auto_verify_min_sources') ? $basis : null;
    }

    /** Výsledek bez statistik; null = zápas není dohraný nebo mu chybí skóre. */
    private static function resultKey(string $payload): ?string
    {
        $m = (array) json_decode($payload, true);
        $unit = ($m['format'] ?? '') === 'SETS' ? 'sets' : 'legs';
        $score = [$m[$unit . '_a'] ?? null, $m[$unit . '_b'] ?? null];
        if (($m['status'] ?? '') !== 'FINISHED' || !in_array($m['winner'] ?? null, ['PLAYER_A', 'PLAYER_B'], true) || in_array(null, $score, true)) {
            return null;
        }

        return implode('|', [$m['result_type'] ?? '', $unit, $m['player_a_id'], $m['player_b_id'], $m['winner'], ...$score]);
    }

    /**
     * @param callable(array<string, mixed>): bool $same
     * @return array{observations: int, official: bool, domains: list<string>}
     */
    private function basis(int $matchId, callable $same): array
    {
        $obs = array_filter($this->db->fetchAll('SELECT import_id, content_hash, payload_json, has_official_source, source_urls_json FROM pro_match_observations WHERE match_id = ?', [$matchId]), $same);
        $imports = [];
        $official = false;
        $groups = [];
        foreach ($obs as $o) {
            $imports[(int) $o['import_id']] = true;
            $official = $official || (int) $o['has_official_source'] === 1;
            foreach ((array) json_decode((string) $o['source_urls_json'], true) as $u) {
                $g = is_string($u) ? $this->validator->corroboratingGroup($u) : null;
                if ($g !== null) {
                    $groups[$g] = true;
                }
            }
        }
        $groups = array_keys($groups);
        sort($groups);

        return ['observations' => count($imports), 'official' => $official, 'domains' => $groups];
    }

    /** @param array{observations: int, official: bool, domains: list<string>} $basis */
    public function qualifies(array $basis): bool
    {
        return $basis['observations'] >= $this->settings->int('auto_verify_min_sources')
            && ($basis['official'] || count($basis['domains']) >= $this->settings->int('corroborating_min_domains'));
    }

    private function maybeVerify(int $matchId, string $hash, int $sourceId, int $importId): void
    {
        $basis = $this->verificationBasis($matchId, $hash);
        if (!$this->qualifies($basis)) {
            $basis = $this->resultBasis($matchId, $hash) ?? $basis;
        }
        $current = $this->db->fetch('SELECT verification_status, revision, content_hash FROM pro_matches WHERE id = ?', [$matchId]);
        if ($current === null || $current['verification_status'] !== 'PROVISIONAL' || $current['content_hash'] !== $hash) {
            return;
        }
        // Testovací fixtures se nikdy nestanou ověřenými skutečnými výsledky
        $fixture = $this->db->fetch("SELECT 1 FROM pro_data_sources WHERE id = ? AND kind = 'FIXTURE'", [$sourceId]) !== null;
        if (!$fixture && $this->qualifies($basis)) {
            $this->setVerification($matchId, 'VERIFIED', $basis['official'] ? 'OFFICIAL_SOURCE' : 'CORROBORATED');
            $this->revision($matchId, (int) $current['revision'], 'VERIFY', null, $basis, $sourceId, $importId);
            // Ověřená data → přepočet bodů (událost; engine bodů přijde v další fázi)
            $t = $this->db->fetch('SELECT tournament_id FROM pro_matches WHERE id = ?', [$matchId]);
            $this->queue?->enqueue('calculate_fantasy_points', 't:' . (int) $t['tournament_id'], ['tournament_id' => (int) $t['tournament_id'], 'reason' => 'verified'], 1);
        }
    }

    private function setVerification(int $matchId, string $status, ?string $method): void
    {
        $this->db->update('pro_matches', [
            'verification_status' => $status, 'verification_method' => $method, 'verified_at' => $status === 'VERIFIED' ? Clock::now()->format('Y-m-d H:i:s') : null,
        ], 'id = :wid', ['wid' => $matchId]);
        $this->db->query('UPDATE pro_match_statistics SET verification_status = ? WHERE match_id = ?', [$status, $matchId]);
    }

    private function revision(int $matchId, int $revision, string $kind, mixed $before, mixed $after, int $sourceId, int $importId): void
    {
        $this->db->insert('pro_data_revisions', [
            'entity_type' => 'MATCH', 'entity_id' => $matchId, 'revision' => $revision, 'change_kind' => $kind,
            'before_json' => $before === null ? null : Text::json($before), 'after_json' => $after === null ? null : Text::json($after),
            'source_id' => $sourceId, 'import_id' => $importId, 'actor' => 'PROVIDER',
        ]);
    }

    private function exists(string $matchKey): bool
    {
        return $this->db->fetch('SELECT 1 FROM pro_matches WHERE match_key = ?', [$matchKey]) !== null;
    }

    /** @return array<string, mixed> */
    private function tournament(int $id): array
    {
        return $this->db->fetch('SELECT * FROM pro_tournaments WHERE id = ?', [$id]) ?? throw FantasyException::notFound('Turnaj neexistuje.');
    }
}
