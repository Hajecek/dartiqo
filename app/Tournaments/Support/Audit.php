<?php

declare(strict_types=1);

namespace App\Tournaments\Support;

use App\Core\Database;

/** Audit administrátorských, organizátorských a systémových zásahů v Tournament Hub. */
final class Audit
{
    public function __construct(private readonly Database $db)
    {
    }

    public function record(?int $actorId, string $action, string $subjectType, string|int|null $subjectId, ?string $detail = null): void
    {
        $this->db->insert('tournament_audit_logs', [
            'actor_id' => $actorId,
            'action' => mb_substr($action, 0, 48),
            'subject_type' => mb_substr($subjectType, 0, 24),
            'subject_id' => mb_substr((string) ($subjectId ?? "-"), 0, 64),
            'detail' => $detail === null ? null : mb_substr($detail, 0, 1000),
        ]);
    }
}
