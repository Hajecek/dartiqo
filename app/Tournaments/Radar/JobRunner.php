<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

use App\Tournaments\TournamentHub;

/**
 * Běh CRON úloh a fronty. Ochrana proti paralelnímu spuštění: MariaDB GET_LOCK (uvolní se i při pádu
 * procesu) + idempotentní klíč plánovaného běhu (stejná úloha se v jednom okně spustí jen jednou).
 * Fronta: atomické převzetí položky se zámkem do `locked_until`, retry s exponenciálním backoffem,
 * přerušené položky (vypršelý zámek) se převezmou znovu.
 */
final class JobRunner
{
    /** @var array<string, array{label: string, schedule: ?string, paid: bool}> */
    public const JOBS = [
        'known_sources' => ['label' => 'Known Sources Scan', 'schedule' => 'schedule_known_sources', 'paid' => false],
        'ai_discovery' => ['label' => 'AI Tournament Discovery', 'schedule' => 'schedule_ai_discovery', 'paid' => true],
        'verification' => ['label' => 'Tournament Verification', 'schedule' => 'schedule_verification', 'paid' => false],
        'facebook_discovery' => ['label' => 'Facebook & Local Discovery', 'schedule' => 'schedule_facebook', 'paid' => true],
        'maintenance' => ['label' => 'Maintenance', 'schedule' => 'schedule_maintenance', 'paid' => false],
        'find_duplicates' => ['label' => 'Find Duplicates', 'schedule' => null, 'paid' => false],
        'process_queue' => ['label' => 'Process Queue', 'schedule' => null, 'paid' => false],
        'refresh_sources' => ['label' => 'Refresh Sources', 'schedule' => null, 'paid' => false],
    ];

    private string $worker;

    public function __construct(private readonly TournamentHub $hub)
    {
        $this->worker = substr(gethostname() ?: 'host', 0, 40) . ':' . getmypid();
    }

    /**
     * Spustí úlohu. Když už běží (zámek), zapíše se jako `skipped`.
     *
     * @return array{run_id: int|null, status: string, result: array<string, mixed>}
     */
    public function run(string $job, string $trigger = 'manual', ?int $actorId = null, ?string $idempotencyKey = null): array
    {
        if (!isset(self::JOBS[$job])) {
            throw new \InvalidArgumentException('Neznámá úloha.');
        }
        $db = $this->hub->db;
        if ($idempotencyKey !== null && $db->fetch('SELECT id FROM tournament_discovery_jobs WHERE idempotency_key = ?', [hash('sha256', $idempotencyKey)]) !== null) {
            return ['run_id' => null, 'status' => 'duplicate', 'result' => ['note' => 'Úloha v tomto okně už proběhla.']];
        }
        $lock = $this->lockName($job);
        $got = (int) ($db->fetch('SELECT GET_LOCK(?, 0) AS l', [$lock])['l'] ?? 0);
        $runId = $db->insert('tournament_discovery_jobs', [
            'job' => $job, 'kind' => 'run', 'status' => $got === 1 ? 'running' : 'skipped', 'trigger_type' => $trigger, 'triggered_by' => $actorId,
            'idempotency_key' => $got === 1 && $idempotencyKey !== null ? hash('sha256', $idempotencyKey) : null,
            'locked_by' => $this->worker, 'started_at' => gmdate('Y-m-d H:i:s'),
        ]);
        if ($got !== 1) {
            $result = ['note' => 'Stejná úloha právě běží v jiném procesu.'];
            $db->update('tournament_discovery_jobs', ['result' => json_encode($result, JSON_UNESCAPED_UNICODE), 'finished_at' => gmdate('Y-m-d H:i:s')], 'id = :where_id', ['where_id' => $runId]);

            return ['run_id' => $runId, 'status' => 'skipped', 'result' => $result];
        }
        @set_time_limit($this->hub->settings->int('job_time_budget_seconds') + 120);
        $deadline = microtime(true) + $this->hub->settings->int('job_time_budget_seconds');
        $status = 'done';
        $error = null;
        try {
            if ($trigger === 'cron' && $this->hub->settings->bool('radar_paused') && $job !== 'maintenance') {
                $result = ['note' => 'Radar je pozastavený.'];
                $status = 'skipped';
            } else {
                $result = $this->hub->jobs()->handle($job, $runId, $deadline);
            }
        } catch (\Throwable $e) {
            $status = 'failed';
            $error = mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 1000);
            $result = ['error' => $error];
            error_log('tournament job ' . $job . ': ' . $error);
        } finally {
            $db->update('tournament_discovery_jobs', [
                'status' => $status, 'result' => json_encode($result ?? [], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
                'last_error' => $error, 'finished_at' => gmdate('Y-m-d H:i:s'),
            ], 'id = :where_id', ['where_id' => $runId]);
            $db->fetch('SELECT RELEASE_LOCK(?) AS r', [$lock]);
        }
        if ($actorId !== null) {
            $this->hub->audit->record($actorId, 'job_run', 'job', $job, 'Ruční spuštění (' . $status . ')');
        }

        return ['run_id' => $runId, 'status' => $status, 'result' => $result];
    }

    /**
     * CRON tick (každých 5 minut): spustí úlohy, jejichž dnešní čas už nastal a v tomto okně ještě neběžely,
     * zpracuje dávku fronty a odešle upozornění.
     *
     * @return array<string, mixed>
     */
    public function tick(?int $now = null): array
    {
        $now ??= time();
        $out = ['recovered' => $this->recoverStale()];
        $tz = new \DateTimeZone($this->hub->settings->string('schedule_timezone'));
        $local = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
        foreach (self::JOBS as $job => $def) {
            if ($def['schedule'] === null) {
                continue;
            }
            [$h, $m] = array_map('intval', explode(':', $this->hub->settings->string($def['schedule'])));
            $slot = $local->setTime($h, $m);
            // Okno: od plánovaného času do 6 hodin poté (dohnání po výpadku serveru).
            if ($local < $slot || $local > $slot->modify('+6 hours')) {
                continue;
            }
            $out[$job] = $this->run($job, 'cron', null, 'cron|' . $job . '|' . $slot->format('Y-m-d H:i'))['status'];
        }
        $queue = (int) ($this->hub->db->fetch("SELECT COUNT(*) c FROM tournament_discovery_jobs WHERE kind = 'item' AND status IN ('queued','running')")['c'] ?? 0);
        if ($queue > 0) {
            $out['process_queue'] = $this->run('process_queue', 'cron')['status'];
        }
        $out['notifications'] = $this->hub->notifier->flush();

        return $out;
    }

    /** Další plánované spuštění každé úlohy (lokální čas). @return array<string, string> */
    public function nextRuns(?int $now = null): array
    {
        $tz = new \DateTimeZone($this->hub->settings->string('schedule_timezone'));
        $local = (new \DateTimeImmutable('@' . ($now ?? time())))->setTimezone($tz);
        $out = [];
        foreach (self::JOBS as $job => $def) {
            if ($def['schedule'] === null) {
                continue;
            }
            [$h, $m] = array_map('intval', explode(':', $this->hub->settings->string($def['schedule'])));
            $slot = $local->setTime($h, $m);
            if ($slot <= $local) {
                $slot = $slot->modify('+1 day');
            }
            $out[$job] = $slot->format('Y-m-d H:i');
        }

        return $out;
    }

    /** Položka do fronty (idempotentně podle klíče). */
    public function enqueue(string $job, array $payload, string $key, ?int $parentId = null): bool
    {
        return $this->hub->db->query(
            "INSERT IGNORE INTO tournament_discovery_jobs (job, kind, parent_id, status, trigger_type, idempotency_key, payload, next_attempt_at) VALUES (?, 'item', ?, 'queued', 'system', ?, ?, ?)",
            [$job, $parentId, hash('sha256', 'item|' . $job . '|' . $key), json_encode($payload, JSON_UNESCAPED_UNICODE), gmdate('Y-m-d H:i:s')]
        )->rowCount() === 1;
    }

    /**
     * Převezme a zpracuje položky fronty do vyčerpání dávky nebo času.
     *
     * @param callable(array<string, mixed>): array<string, mixed> $handler
     * @return array{done: int, failed: int, retry: int}
     */
    public function processQueue(callable $handler, float $deadline, int $batch): array
    {
        $db = $this->hub->db;
        $stats = ['done' => 0, 'failed' => 0, 'retry' => 0];
        for ($i = 0; $i < $batch && microtime(true) < $deadline; $i++) {
            $now = gmdate('Y-m-d H:i:s');
            $item = $db->fetch(
                "SELECT * FROM tournament_discovery_jobs WHERE kind = 'item'
                   AND ((status = 'queued' AND (next_attempt_at IS NULL OR next_attempt_at <= ?)) OR (status = 'running' AND locked_until < ?))
                 ORDER BY next_attempt_at, id LIMIT 1",
                [$now, $now]
            );
            if ($item === null) {
                break;
            }
            $claimed = $db->query(
                "UPDATE tournament_discovery_jobs SET status = 'running', locked_by = ?, locked_until = ?, attempts = attempts + 1, started_at = ?
                 WHERE id = ? AND ((status = 'queued') OR (status = 'running' AND locked_until < ?))",
                [$this->worker, gmdate('Y-m-d H:i:s', time() + 600), $now, (int) $item['id'], $now]
            )->rowCount();
            if ($claimed !== 1) {
                continue;
            }
            $item['attempts'] = (int) $item['attempts'] + 1;
            try {
                $result = $handler($item);
                $db->update('tournament_discovery_jobs', ['status' => 'done', 'result' => json_encode($result, JSON_UNESCAPED_UNICODE), 'finished_at' => gmdate('Y-m-d H:i:s'), 'locked_until' => null, 'last_error' => null], 'id = :where_id', ['where_id' => (int) $item['id']]);
                $stats['done']++;
            } catch (BudgetExceeded $e) {
                // Rozpočet: položku vrátit na zítřek bez započtení pokusu a dávku ukončit.
                $db->update('tournament_discovery_jobs', ['status' => 'queued', 'attempts' => max(0, $item['attempts'] - 1), 'next_attempt_at' => gmdate('Y-m-d H:i:s', time() + 6 * 3600), 'last_error' => $e->getMessage(), 'locked_until' => null], 'id = :where_id', ['where_id' => (int) $item['id']]);
                $stats['retry']++;
                break;
            } catch (\Throwable $e) {
                $retryable = !($e instanceof ProviderUnavailable) || $e->retryable;
                $final = !$retryable || $item['attempts'] >= (int) $item['max_attempts'];
                $db->update('tournament_discovery_jobs', [
                    'status' => $final ? 'failed' : 'queued',
                    'next_attempt_at' => $final ? null : gmdate('Y-m-d H:i:s', time() + self::backoff($item['attempts'])),
                    'last_error' => mb_substr($e->getMessage(), 0, 1000), 'locked_until' => null, 'finished_at' => $final ? gmdate('Y-m-d H:i:s') : null,
                ], 'id = :where_id', ['where_id' => (int) $item['id']]);
                $stats[$final ? 'failed' : 'retry']++;
            }
        }

        return $stats;
    }

    /** Exponenciální backoff s jitterem: 2, 4, 8 … min, max. 6 h. */
    public static function backoff(int $attempt): int
    {
        return min(6 * 3600, (int) (120 * 2 ** max(0, $attempt - 1))) + random_int(0, 60);
    }

    /** Běhy po pádu procesu (zámek volný, stav running přes 2 h) označí jako přerušené. */
    private function recoverStale(): int
    {
        $db = $this->hub->db;
        $n = 0;
        foreach ($db->fetchAll("SELECT id, job FROM tournament_discovery_jobs WHERE kind = 'run' AND status = 'running' AND started_at < ?", [gmdate('Y-m-d H:i:s', time() - 7200)]) as $row) {
            if ((int) ($db->fetch('SELECT IS_FREE_LOCK(?) AS f', [$this->lockName((string) $row['job'])])['f'] ?? 0) === 1) {
                $n += $db->query("UPDATE tournament_discovery_jobs SET status = 'failed', last_error = 'Běh byl přerušen (proces skončil).', finished_at = ? WHERE id = ? AND status = 'running'", [gmdate('Y-m-d H:i:s'), (int) $row['id']])->rowCount();
            }
        }

        return $n;
    }

    private function lockName(string $job): string
    {
        $dbName = (string) ($this->hub->db->fetch('SELECT DATABASE() AS d')['d'] ?? 'tournaments');

        return substr('dq_' . $dbName . '_' . $job, 0, 64);
    }
}
