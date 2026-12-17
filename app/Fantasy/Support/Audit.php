<?php

declare(strict_types=1);

namespace App\Fantasy\Support;

use App\Core\Database;

/** Append-only audit (fantasy_audit_logs; UPDATE/DELETE blokují triggery). */
final class Audit
{
    public function __construct(private readonly Database $db)
    {
    }

    public function record(string $actorType, ?int $actorUserId, string $action, string $entityType, ?int $entityId, mixed $before = null, mixed $after = null, ?string $reason = null): void
    {
        $this->db->insert('fantasy_audit_logs', [
            'actor_type' => $actorType,
            'actor_user_id' => $actorUserId,
            'action' => mb_substr($action, 0, 64),
            'entity_type' => mb_substr($entityType, 0, 40),
            'entity_id' => $entityId,
            'before_json' => $before === null ? null : Text::json($before),
            'after_json' => $after === null ? null : Text::json($after),
            'reason' => $reason === null ? null : mb_substr($reason, 0, 500),
            'ip' => isset($_SERVER['REMOTE_ADDR']) ? mb_substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null,
        ]);
    }
}
