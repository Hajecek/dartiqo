<?php

declare(strict_types=1);

namespace App\Fantasy\Scoring;

use App\Core\Database;
use App\Fantasy\Automation\JobQueue;
use App\Fantasy\Economy\Ledger;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;

/**
 * Rozpočtové odměny podle umístění v kole (nekumulativní pásma, strop odměn za sezónu).
 *
 * - Jen po finálním vyhodnocení a jen platné sestavy; pod minimálním počtem manažerů se nic nepřiděluje.
 * - Pásmo: klub je v TOP p %, když jeho pořadí ≤ ceil(N × p / 100) (sdílené pořadí = stejné pásmo).
 * - Opakované spuštění nic nezdvojí (UNIQUE odměny za kolo + idempotentní ledger);
 *   oprava bodů po vyhodnocení změní pásmo protizápisem REWARD_CORRECTION, nikdy úpravou starého zápisu.
 */
final class RewardEngine
{
    public function __construct(private readonly Database $db, private readonly Ledger $ledger, private readonly JobQueue $queue)
    {
    }

    /** @return array{participants: int, granted: int, corrected: int, skipped_reason: string|null} */
    public function grant(int $gameweekId): array
    {
        $gw = $this->db->fetch('SELECT g.*, s.rules_json, s.max_reward_total FROM fantasy_gameweeks g JOIN fantasy_seasons s ON s.id = g.season_id WHERE g.id = ?', [$gameweekId]);
        $rules = (array) json_decode((string) $gw['rules_json'], true);
        $bands = (array) ($rules['reward_bands'] ?? []);
        usort($bands, static fn (array $a, array $b): int => $a['top_pct'] <=> $b['top_pct']);
        $rows = $this->db->fetchAll(
            "SELECT p.club_season_id, p.gameweek_rank FROM fantasy_club_gameweek_points p JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id
             WHERE p.gameweek_id = ? AND l.is_valid = 1 AND p.status = 'FINAL' AND p.gameweek_rank IS NOT NULL", [$gameweekId]
        );
        $n = count($rows);
        if ($gw['competition'] !== 'MAIN') {
            return ['participants' => $n, 'granted' => 0, 'corrected' => 0, 'skipped_reason' => 'Odměny jen v hlavní soutěži.'];
        }
        if ($n < (int) ($rules['min_managers_for_rewards'] ?? 1)) {
            return ['participants' => $n, 'granted' => 0, 'corrected' => 0, 'skipped_reason' => 'Málo platných sestav (' . $n . ' < ' . (int) $rules['min_managers_for_rewards'] . ').'];
        }
        $granted = $corrected = 0;
        foreach ($rows as $r) {
            $band = null;
            $amount = 0;
            foreach ($bands as $b) {
                if ((int) $r['gameweek_rank'] <= (int) ceil($n * (int) $b['top_pct'] / 100)) {
                    $band = 'TOP' . (int) $b['top_pct'];
                    $amount = (int) $b['amount'];
                    break;
                }
            }
            $result = $this->db->transaction(fn (): string => $this->apply((int) $r['club_season_id'], $gameweekId, $band ?? 'NONE', $amount, (int) $r['gameweek_rank'], $n, (int) $gw['max_reward_total']));
            $granted += $result === 'granted' ? 1 : 0;
            $corrected += $result === 'corrected' ? 1 : 0;
        }

        return ['participants' => $n, 'granted' => $granted, 'corrected' => $corrected, 'skipped_reason' => null];
    }

    private function apply(int $csId, int $gwId, string $band, int $amount, int $rank, int $n, int $cap): string
    {
        $cs = $this->db->fetch('SELECT id, rewards_total FROM fantasy_club_seasons WHERE id = ? FOR UPDATE', [$csId]);
        $existing = $this->db->fetch('SELECT * FROM fantasy_budget_rewards WHERE club_season_id = ? AND gameweek_id = ?', [$csId, $gwId]);
        $already = $existing === null ? 0 : (int) $existing['granted_amount'];
        $others = (int) $cs['rewards_total'] - $already;
        $grant = max(0, min($amount, $cap - $others));
        if ($existing !== null && $already === $grant && $existing['band'] === $band) {
            return 'unchanged';
        }
        $diff = $grant - $already;
        $txId = null;
        if ($diff !== 0) {
            $kind = $existing === null ? 'REWARD' : 'REWARD_CORRECTION';
            $version = $existing === null ? 0 : (int) ($this->db->fetch("SELECT COUNT(*) c FROM fantasy_wallet_transactions WHERE club_season_id = ? AND reference_type = 'reward' AND reference_id = ?", [$csId, $gwId])['c'] ?? 0);
            try {
                $tx = $this->ledger->append($csId, $kind, $diff, 'reward:gw:' . $gwId . ':v' . $version, 'reward', $gwId, 'Odměna za kolo: ' . $band . ' (' . $rank . '. z ' . $n . ') ' . Money::format($diff));
                $txId = $tx['id'];
            } catch (FantasyException $e) {
                // Oprava dolů, ale hotovost už je utracená: strhne se, co jde, a admin dostane upozornění
                $cash = $this->ledger->balance($csId);
                $tx = $this->ledger->append($csId, $kind, -$cash, 'reward:gw:' . $gwId . ':v' . $version, 'reward', $gwId, 'Oprava odměny (částečná, chybí ' . Money::format(-$diff - $cash) . ')');
                $txId = $tx['id'];
                $grant = $already - $cash;
                $this->queue->alert('WARN', 'REWARD_CORRECTION_PARTIAL', 'Klub ' . $csId . ': oprava odměny za kolo ' . $gwId . ' jen částečná (málo hotovosti).', 'rewardfix:' . $csId . ':' . $gwId);
            }
            $this->db->query('UPDATE fantasy_club_seasons SET rewards_total = rewards_total + ? WHERE id = ?', [$grant - $already, $csId]);
        }
        $row = ['band' => $band, 'gameweek_rank' => $rank, 'participants' => $n, 'amount' => $amount, 'granted_amount' => $grant, 'wallet_transaction_id' => $txId ?? ($existing['wallet_transaction_id'] ?? null), 'status' => $existing === null ? 'GRANTED' : 'CORRECTED'];
        if ($existing === null) {
            if ($grant === 0 && $band === 'NONE') {
                return 'unchanged';
            }
            $this->db->insert('fantasy_budget_rewards', ['club_season_id' => $csId, 'gameweek_id' => $gwId] + $row);

            return 'granted';
        }
        $this->db->update('fantasy_budget_rewards', $row, 'id = :wid', ['wid' => (int) $existing['id']]);

        return 'corrected';
    }
}
