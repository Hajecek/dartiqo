<?php

declare(strict_types=1);

namespace App\Fantasy\Automation;

use App\Core\Database;
use App\Fantasy\Data\BudgetExceeded;
use App\Fantasy\Data\DataOrchestrator;
use App\Fantasy\Data\DataProvider;
use App\Fantasy\Data\ProviderUnavailable;
use App\Fantasy\FantasySettings;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\Text;

/**
 * Zpracování fronty fantasy_sync_jobs (CRON run). Úloha se zamkne podmíněným UPDATE (dva workery ji
 * nevezmou zároveň), uvízlé úlohy se po vypršení zámku vrátí do fronty.
 *
 *  - úspěch → SUCCEEDED
 *  - vyčerpaný rozpočet → SKIPPED, turnaj data_stale = 1, upozornění administrátorovi (nic se nezaplatí)
 *  - dočasná chyba → znovu za 5 · 2^pokus minut; po max_attempts → DEAD + upozornění
 *  - trvalá chyba (chybí licence, vypnutý zdroj) → DEAD
 *  - úlohy dalších fází (body, žebříčky, ceny) → SKIPPED „není implementováno“
 */
final class JobRunner
{
    private const LOCK_MINUTES = 15;

    private readonly string $worker;

    public function __construct(
        private readonly Database $db,
        private readonly JobQueue $queue,
        private readonly FantasySettings $settings,
        private readonly DataOrchestrator $orchestrator,
        /** @var array<string, callable(array<string, mixed>): array<string, mixed>> úlohy herní části (kola, body, ceny) */
        private readonly array $handlers = [],
    ) {
        $this->worker = substr(gethostname() ?: 'worker', 0, 40) . ':' . getmypid();
    }

    /** @return array{processed: int, succeeded: int, failed: int, skipped: int, dead: int, paused: bool} */
    public function run(int $limit = 5): array
    {
        $out = ['processed' => 0, 'succeeded' => 0, 'failed' => 0, 'skipped' => 0, 'dead' => 0, 'paused' => false];
        if ($this->settings->bool('automation_paused')) {
            $out['paused'] = true;

            return $out;
        }
        $this->releaseStale();
        for ($i = 0; $i < $limit; $i++) {
            $job = $this->claim();
            if ($job === null) {
                break;
            }
            $out['processed']++;
            $status = $this->execute($job);
            $out[match ($status) { 'SUCCEEDED' => 'succeeded', 'SKIPPED' => 'skipped', 'DEAD' => 'dead', default => 'failed' }]++;
        }

        return $out;
    }

    /** Spustí jednu konkrétní úlohu hned (tlačítko „Spustit“ v administraci). */
    public function runNow(int $jobId): string
    {
        $ok = $this->db->query(
            "UPDATE fantasy_sync_jobs SET status = 'RUNNING', locked_by = ?, locked_until = ?, attempts = attempts + 1 WHERE id = ? AND status IN ('QUEUED', 'FAILED', 'DEAD', 'SKIPPED')",
            [$this->worker, Clock::now()->modify('+' . self::LOCK_MINUTES . ' minutes')->format('Y-m-d H:i:s'), $jobId]
        )->rowCount();
        if ($ok !== 1) {
            return 'LOCKED';
        }
        return $this->execute($this->db->fetch('SELECT * FROM fantasy_sync_jobs WHERE id = ?', [$jobId]) ?? []);
    }

    /** @return array<string, mixed>|null */
    private function claim(): ?array
    {
        $now = Clock::now()->format('Y-m-d H:i:s');
        $candidates = $this->db->fetchAll("SELECT id FROM fantasy_sync_jobs WHERE status = 'QUEUED' AND run_after <= ? ORDER BY priority, run_after, id LIMIT 5", [$now]);
        foreach ($candidates as $c) {
            $won = $this->db->query(
                "UPDATE fantasy_sync_jobs SET status = 'RUNNING', locked_by = ?, locked_until = ?, attempts = attempts + 1 WHERE id = ? AND status = 'QUEUED'",
                [$this->worker, Clock::now()->modify('+' . self::LOCK_MINUTES . ' minutes')->format('Y-m-d H:i:s'), $c['id']]
            )->rowCount();
            if ($won === 1) {
                return $this->db->fetch('SELECT * FROM fantasy_sync_jobs WHERE id = ?', [$c['id']]);
            }
        }

        return null;
    }

    private function releaseStale(): void
    {
        $now = Clock::now()->format('Y-m-d H:i:s');
        $this->db->query("UPDATE fantasy_sync_jobs SET status = 'DEAD', last_error = 'Zámek vypršel po posledním pokusu.', finished_at = ? WHERE status = 'RUNNING' AND locked_until < ? AND attempts >= max_attempts", [$now, $now]);
        $this->db->query("UPDATE fantasy_sync_jobs SET status = 'QUEUED', locked_by = NULL, locked_until = NULL WHERE status = 'RUNNING' AND locked_until < ?", [$now]);
    }

    /** @param array<string, mixed> $job */
    private function execute(array $job): string
    {
        $id = (int) $job['id'];
        $type = (string) $job['job_type'];
        $payload = (array) json_decode((string) ($job['payload_json'] ?? '{}'), true);
        $tournamentId = isset($payload['tournament_id']) ? (int) $payload['tournament_id'] : null;
        $started = microtime(true);
        try {
            $result = $this->handle($type, $payload, $id);
            if ($result === null) {
                return $this->finish($job, 'SKIPPED', ['reason' => 'Úloha patří do další fáze (bodování, žebříčky, ceny) a zatím není implementovaná.'], null);
            }
            $this->queue->log($id, 'INFO', $type . ' hotovo za ' . round(microtime(true) - $started, 1) . ' s', $result['total'] ?? $result);

            return $this->finish($job, 'SUCCEEDED', $result, null);
        } catch (BudgetExceeded $e) {
            if ($tournamentId !== null) {
                $this->db->query('UPDATE pro_tournaments SET data_stale = 1 WHERE id = ?', [$tournamentId]);
            }
            $this->queue->alert('WARN', 'BUDGET_EXCEEDED', $e->getMessage() . ' Úlohy čekají; data mohou být neaktuální.', 'budget:' . Clock::now()->format('Y-m-d'));
            $this->queue->log($id, 'WARN', 'Rozpočet: ' . $e->getMessage());

            return $this->finish($job, 'SKIPPED', ['reason' => $e->getMessage()], $e->getMessage());
        } catch (\Throwable $e) {
            $retry = !($e instanceof ProviderUnavailable) || $e->retryable;
            $attempts = (int) $job['attempts'];
            $this->queue->log($id, 'ERROR', $type . ': ' . $e->getMessage(), ['attempt' => $attempts, 'class' => $e::class]);
            if ($retry && $attempts < (int) $job['max_attempts']) {
                $delay = 5 * (2 ** max(0, $attempts - 1));
                $this->db->query(
                    "UPDATE fantasy_sync_jobs SET status = 'QUEUED', locked_by = NULL, locked_until = NULL, last_error = ?, run_after = ? WHERE id = ?",
                    [mb_substr($e->getMessage(), 0, 1000), Clock::now()->modify('+' . $delay . ' minutes')->format('Y-m-d H:i:s'), $id]
                );
                $this->touchSchedule($type, 'RETRY');

                return 'FAILED';
            }
            if ($tournamentId !== null) {
                $this->db->query('UPDATE pro_tournaments SET data_stale = 1 WHERE id = ?', [$tournamentId]);
            }
            $this->queue->alert('ERROR', 'JOB_DEAD', 'Úloha ' . $type . ' (' . $job['scope_key'] . ') selhala: ' . $e->getMessage(), 'dead:' . $id);

            return $this->finish($job, 'DEAD', null, $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $p
     * @return array<string, mixed>|null null = úloha není v této fázi implementovaná
     */
    private function handle(string $type, array $p, int $jobId): ?array
    {
        $t = isset($p['tournament_id']) ? (int) $p['tournament_id'] : 0;
        if (isset($this->handlers[$type])) {
            return ($this->handlers[$type])($p);
        }

        return match ($type) {
            'sync_season_calendar' => $this->orchestrator->seasonCalendar((int) $p['season'], $jobId),
            'sync_upcoming_tournaments' => $this->orchestrator->seasonCalendar((int) $p['season'], $jobId, false, (string) ($p['type'] ?? 'schedule_changes')),
            'sync_professional_players' => $this->orchestrator->rankings('tour_card_holders', $jobId),
            'sync_pdc_rankings' => $this->orchestrator->rankings((string) ($p['system'] ?? 'pdc_order_of_merit'), $jobId),
            'sync_entry_lists' => $this->orchestrator->entryList($t, $jobId, $this->active($t)),
            'sync_withdrawals' => $this->orchestrator->entryList($t, $jobId, $this->active($t), true),
            'sync_tournament_draws' => $this->orchestrator->results($t, $jobId, $this->active($t), [], DataProvider::MODE_DRAW),
            'sync_active_matches' => $this->orchestrator->results($t, $jobId, true),
            'sync_match_statistics' => $this->orchestrator->results($t, $jobId, false, [], DataProvider::MODE_STATS),
            // Nezávislé potvrzení: sekundární zdroje i po úspěšném primárním sběru
            'verify_pending_results' => $this->verify($t, $jobId),
            'verify_completed_tournament' => $this->completeTournament($t),
            default => null,
        };
    }

    /** Ověření výsledků druhým zdrojem: nejdřív Darts API (zdarma), placené hledání jen na to, co zbylo. Skončený turnaj pak hned uzavře. */
    private function verify(int $tournamentId, int $jobId): array
    {
        $pending = $this->pendingRounds($tournamentId);
        $runs = $pending === [] ? ['runs' => [], 'total' => []]
            : $this->orchestrator->results($tournamentId, $jobId, false, $pending, DataProvider::MODE_RESULTS, true, fn (): bool => $this->pendingRounds($tournamentId, true) === []);
        $ended = $this->db->fetch("SELECT 1 FROM pro_tournaments WHERE id = ? AND COALESCE(end_date, start_date) < ? AND status NOT IN ('COMPLETED', 'CANCELLED')", [$tournamentId, Clock::now()->format('Y-m-d')]) !== null;

        return $runs + ['completed' => $ended ? $this->completeTournament($tournamentId)['complete'] : null];
    }

    /** Po skončení turnaje: označit ho COMPLETED, až je vše VERIFIED. Nic nestahuje; chybějící výsledky a ověření dodají denní úlohy. */
    private function completeTournament(int $tournamentId): array
    {
        $left = $this->db->fetch(
            "SELECT COUNT(*) total, SUM(verification_status = 'VERIFIED') verified, SUM(status <> 'FINISHED' AND status <> 'CANCELLED') open
             FROM pro_matches WHERE tournament_id = ?",
            [$tournamentId]
        );
        $final = $this->db->fetch("SELECT 1 FROM pro_matches WHERE tournament_id = ? AND round_code = 'FINAL' AND status = 'FINISHED' AND verification_status = 'VERIFIED'", [$tournamentId]) !== null;
        $complete = $final && (int) $left['open'] === 0 && (int) $left['verified'] === (int) $left['total'];
        if ($complete) {
            $this->db->query("UPDATE pro_tournaments SET status = 'COMPLETED' WHERE id = ? AND status <> 'COMPLETED'", [$tournamentId]);
            $this->queue->enqueue('calculate_fantasy_points', 't:' . $tournamentId, ['tournament_id' => $tournamentId, 'reason' => 'tournament_completed'], 1);
        } else {
            $this->queue->alert('INFO', 'TOURNAMENT_INCOMPLETE', 'Turnaj ' . $tournamentId . ' po skončení není kompletně ověřený (' . (int) $left['verified'] . '/' . (int) $left['total'] . ' zápasů VERIFIED).', 'incomplete:' . $tournamentId . ':' . Clock::now()->format('Y-m-d'));
        }

        return ['complete' => $complete, 'matches' => (int) $left['total'], 'verified' => (int) $left['verified']];
    }

    /** @return list<string> kola s neověřenými dokončenými zápasy; $provisionalOnly vynechá rozpory, ty další zdroj nevyřeší */
    private function pendingRounds(int $tournamentId, bool $provisionalOnly = false): array
    {
        $in = $provisionalOnly ? "'PROVISIONAL'" : "'PROVISIONAL', 'CONFLICT'";

        return array_column($this->db->fetchAll("SELECT DISTINCT round_code FROM pro_matches WHERE tournament_id = ? AND verification_status IN ($in) AND status = 'FINISHED' ORDER BY round_code", [$tournamentId]), 'round_code');
    }

    private function active(int $tournamentId): bool
    {
        $today = Clock::now()->format('Y-m-d');

        return $this->db->fetch('SELECT 1 FROM pro_tournaments WHERE id = ? AND start_date <= ? AND COALESCE(end_date, start_date) >= ?', [$tournamentId, $today, $today]) !== null;
    }

    /** @param array<string, mixed> $job */
    private function finish(array $job, string $status, ?array $result, ?string $error): string
    {
        $this->db->query(
            'UPDATE fantasy_sync_jobs SET status = ?, result_json = ?, last_error = ?, locked_by = NULL, locked_until = NULL, finished_at = ? WHERE id = ?',
            [$status, $result === null ? null : Text::json($result), $error === null ? null : mb_substr($error, 0, 1000), Clock::now()->format('Y-m-d H:i:s'), $job['id']]
        );
        $this->touchSchedule((string) $job['job_type'], $status);

        return $status;
    }

    private function touchSchedule(string $type, string $status): void
    {
        $this->db->query('UPDATE fantasy_sync_schedule SET last_run_at = ?, last_status = ? WHERE job_type = ?', [Clock::now()->format('Y-m-d H:i:s'), mb_substr($status, 0, 16), $type]);
    }
}
