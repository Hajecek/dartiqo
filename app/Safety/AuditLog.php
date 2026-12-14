<?php

declare(strict_types=1);

namespace App\Safety;

use App\Core\Database;

/** Audit každé moderátorské a systémové akce: kdo, kdy, co, z jakého stavu na jaký a proč. */
final class AuditLog
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $meta */
    public function record(?int $actorId, string $action, string $subjectType, string $subjectId, ?string $old = null, ?string $new = null, ?string $reason = null, array $meta = []): void
    {
        $this->db->insert('moderation_audit_logs', [
            'actor_id' => $actorId,
            'action' => mb_substr($action, 0, 48),
            'subject_type' => mb_substr($subjectType, 0, 24),
            'subject_id' => mb_substr($subjectId, 0, 64),
            'old_value' => $old === null ? null : mb_substr($old, 0, 255),
            'new_value' => $new === null ? null : mb_substr($new, 0, 255),
            'reason' => $reason === null ? null : mb_substr($reason, 0, 500),
            'meta' => $meta === [] ? null : json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }
}
