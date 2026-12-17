<?php

declare(strict_types=1);

namespace App\Fantasy\Automation;

use App\Core\Database;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\Text;

/**
 * Fronta synchronizačních úloh (fantasy_sync_jobs). Stejná úloha pro stejný rozsah se nezařadí dvakrát:
 * dokud čeká ve frontě, nové zařazení vrátí existující úlohu; u plánovaných úloh brání duplicitě i dedupe_key
 * s časovým oknem.
 */
final class JobQueue
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{id: int, created: bool}
     */
    public function enqueue(string $type, string $scope = '', array $payload = [], int $priority = 5, ?string $dedupeKey = null, ?\DateTimeImmutable $runAfter = null): array
    {
        $waiting = $this->db->fetch("SELECT id FROM fantasy_sync_jobs WHERE job_type = ? AND scope_key = ? AND status IN ('QUEUED', 'RUNNING') ORDER BY id LIMIT 1", [$type, $scope]);
        if ($waiting !== null) {
            return ['id' => (int) $waiting['id'], 'created' => false];
        }
        if ($dedupeKey !== null) {
            $hash = hash('sha256', $dedupeKey);
            $done = $this->db->fetch('SELECT id FROM fantasy_sync_jobs WHERE dedupe_key = ?', [$hash]);
            if ($done !== null) {
                return ['id' => (int) $done['id'], 'created' => false];
            }
        }
        $id = $this->db->insert('fantasy_sync_jobs', [
            'job_type' => mb_substr($type, 0, 48), 'scope_key' => mb_substr($scope, 0, 120), 'status' => 'QUEUED', 'priority' => max(1, min(9, $priority)),
            'run_after' => ($runAfter ?? Clock::now())->format('Y-m-d H:i:s'), 'payload_json' => $payload === [] ? null : Text::json($payload),
            'dedupe_key' => $dedupeKey === null ? null : hash('sha256', $dedupeKey),
        ]);

        return ['id' => $id, 'created' => true];
    }

    public function log(?int $jobId, string $level, string $message, array $context = []): void
    {
        $this->db->insert('fantasy_sync_logs', [
            'job_id' => $jobId, 'level' => $level, 'message' => mb_substr($message, 0, 500), 'context_json' => $context === [] ? null : Text::json($context),
        ]);
    }

    /** Upozornění pro administrátory (jednou za dedupe klíč). */
    public function alert(string $level, string $code, string $message, string $dedupe): void
    {
        $this->db->query(
            'INSERT IGNORE INTO fantasy_admin_alerts (level, code, message, dedupe_key) VALUES (?, ?, ?, ?)',
            [$level, mb_substr($code, 0, 48), mb_substr($message, 0, 500), mb_substr($dedupe, 0, 96)]
        );
    }
}
