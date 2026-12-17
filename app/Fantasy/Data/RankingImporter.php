<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\Support\Text;

/**
 * Žebříčky PDC a seznam držitelů Tour Card. Každý sběr je snímek (pro_ranking_snapshots) s otiskem pořadí;
 * VERIFIED platí, když se shodné snímky ze stejného data potvrdí podle stejného pravidla jako výsledky.
 *
 * Hráč, kterého databáze nezná, se nikdy nezaloží automaticky ani nepřiřadí odhadem: jde do Review Queue
 * (UNKNOWN_PLAYER), kde ho administrátor založí nebo přiřadí. GPT interní ID hráčů neurčuje.
 */
final class RankingImporter
{
    public function __construct(
        private readonly Database $db,
        private readonly DataValidator $validator,
        private readonly ImportJournal $journal,
        private readonly FantasyDataCollector $collector,
    ) {
    }

    /**
     * @return array{import_id: int, as_of: string|null, stored: int, review: int, rejected: int, verified: bool, tour_cards_updated: int, batch_reasons: list<string>}
     */
    public function collect(string $system, DataProvider $provider, ?int $jobId = null, bool $priority = false): array
    {
        ['import_id' => $importId, 'source_id' => $sourceId] = $this->journal->start($provider, $system === 'tour_card_holders' ? 'tour_cards' : 'rankings', 'Žebříček ' . $system);
        try {
            $result = $provider->rankings($system, $jobId, $priority);
        } catch (\Throwable $e) {
            $this->journal->finish($importId, 'FAILED', 0, 0, 0, 0, null, $e->getMessage());
            throw $e;
        }
        $this->journal->keepRaw($importId, $result);
        $r = $this->validator->rankings($system, $result);
        $sum = ['import_id' => $importId, 'as_of' => $r['as_of'], 'stored' => 0, 'review' => 0, 'rejected' => 0, 'verified' => false, 'tour_cards_updated' => 0, 'batch_reasons' => $r['batch_reasons']];
        if (!$r['batch_ok']) {
            $this->journal->review('IMPORT', $importId, 'BATCH_REJECTED', 'Žebříček odmítnut: ' . implode(', ', $r['batch_reasons']), $result['data'], $sourceId, $importId);
            $this->journal->finish($importId, 'FAILED', count($result['data']['entries'] ?? []), 0, 0, 0, null, implode(', ', $r['batch_reasons']));

            return $sum;
        }
        $accepted = [];
        foreach ($r['entries'] as $e) {
            if ($e['status'] === DataValidator::REJECTED) {
                $sum['rejected']++;
            } elseif ($e['status'] === DataValidator::MANUAL_REVIEW) {
                $sum['review']++;
                $this->journal->review('PLAYER', null, $e['match'] === 'UNKNOWN' ? 'UNKNOWN_PLAYER' : 'AMBIGUOUS_PLAYER',
                    'Hráč z žebříčku ' . $system . ' (' . $e['name'] . ') není v databázi jednoznačně; založení nebo přiřazení rozhodne administrátor.',
                    ['name' => $e['name'], 'country' => $e['country'], 'ranking_system' => $system, 'position' => $e['position'], 'as_of' => $r['as_of']], $sourceId, $importId);
            } else {
                $accepted[] = $e;
            }
        }
        $pairs = array_map(static fn (array $e): array => [$e['player_id'], $system === 'tour_card_holders' ? 0 : $e['position']], $accepted);
        sort($pairs);
        $hash = hash('sha256', Text::json([$system, $r['as_of'], $pairs]));
        $groups = [];
        foreach ($r['sources'] as $u) {
            $g = $this->validator->corroboratingGroup($u);
            if ($g !== null) {
                $groups[$g] = true;
            }
        }
        $this->db->insert('pro_ranking_snapshots', [
            'ranking_system' => $system, 'as_of' => $r['as_of'], 'positions_hash' => $hash, 'entries' => count($accepted), 'import_id' => $importId,
            'feed_groups' => implode(',', array_keys($groups)), 'has_official_source' => $r['has_official'] ? 1 : 0,
        ]);
        $basis = $this->basis($system, (string) $r['as_of'], $hash);
        $fixture = $this->db->fetch("SELECT 1 FROM pro_data_sources WHERE id = ? AND kind = 'FIXTURE'", [$sourceId]) !== null;
        $verified = !$fixture && $this->collector->qualifies($basis);
        $sum['verified'] = $verified;
        $status = $verified ? 'VERIFIED' : 'PROVISIONAL';
        $this->db->transaction(function () use ($system, $r, $accepted, $sourceId, $importId, $status, &$sum): void {
            foreach ($accepted as $e) {
                if ($system === 'tour_card_holders') {
                    continue;
                }
                // Ověřený údaj nepřepíše neověřený sběr s jiným pořadím
                $this->db->query(
                    "INSERT INTO pro_player_rankings (player_id, ranking_system, as_of, position, amount_gbp, source_id, import_id, verification_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       position = IF(verification_status = 'VERIFIED' AND VALUES(verification_status) <> 'VERIFIED', position, VALUES(position)),
                       amount_gbp = IF(verification_status = 'VERIFIED' AND VALUES(verification_status) <> 'VERIFIED', amount_gbp, COALESCE(VALUES(amount_gbp), amount_gbp)),
                       import_id = VALUES(import_id),
                       verification_status = IF(verification_status = 'VERIFIED', 'VERIFIED', VALUES(verification_status))",
                    [$e['player_id'], $system, $r['as_of'], $e['position'], $e['amount'], $sourceId, $importId, $status]
                );
                $sum['stored']++;
            }
        });
        if ($system === 'tour_card_holders') {
            $sum['stored'] = count($accepted);
            // Tour Card se mění jen podle ověřeného a úplného seznamu
            if ($verified && $r['complete'] && $sum['review'] === 0 && count($accepted) >= 100) {
                $sum['tour_cards_updated'] = $this->applyTourCards(array_column($accepted, 'player_id'), $sourceId, $importId);
            }
        }
        $this->journal->finish($importId, $sum['review'] + $sum['rejected'] > 0 ? 'PARTIAL' : 'COMPLETED', count($r['entries']), $sum['stored'], 0, $sum['rejected'], $hash, ($r['complete'] ? 'úplný' : 'neúplný') . ' seznam k ' . $r['as_of']);

        return $sum;
    }

    /** @return array{observations: int, official: bool, domains: list<string>} */
    private function basis(string $system, string $asOf, string $hash): array
    {
        $rows = $this->db->fetchAll('SELECT import_id, feed_groups, has_official_source FROM pro_ranking_snapshots WHERE ranking_system = ? AND as_of = ? AND positions_hash = ?', [$system, $asOf, $hash]);
        $groups = [];
        $official = false;
        $imports = [];
        foreach ($rows as $s) {
            $imports[(int) $s['import_id']] = true;
            $official = $official || (int) $s['has_official_source'] === 1;
            foreach (array_filter(explode(',', (string) $s['feed_groups'])) as $g) {
                $groups[$g] = true;
            }
        }
        $groups = array_keys($groups);
        sort($groups);

        return ['observations' => count($imports), 'official' => $official, 'domains' => $groups];
    }

    /** @param list<int> $holders */
    private function applyTourCards(array $holders, int $sourceId, int $importId): int
    {
        return $this->db->transaction(function () use ($holders, $sourceId, $importId): int {
            $changed = 0;
            $set = array_flip($holders);
            foreach ($this->db->fetchAll('SELECT id, has_tour_card FROM pro_players FOR UPDATE') as $p) {
                $want = isset($set[(int) $p['id']]) ? 1 : 0;
                if ((int) $p['has_tour_card'] === $want) {
                    continue;
                }
                $this->db->update('pro_players', ['has_tour_card' => $want], 'id = :wid', ['wid' => $p['id']]);
                $this->db->insert('pro_data_revisions', [
                    'entity_type' => 'PLAYER', 'entity_id' => $p['id'], 'revision' => 1, 'change_kind' => 'STATUS_CHANGE',
                    'before_json' => Text::json(['has_tour_card' => (int) $p['has_tour_card']]), 'after_json' => Text::json(['has_tour_card' => $want]),
                    'reason' => 'Ověřený seznam držitelů Tour Card', 'source_id' => $sourceId, 'import_id' => $importId, 'actor' => 'PROVIDER',
                ]);
                $changed++;
            }

            return $changed;
        });
    }
}
