<?php

declare(strict_types=1);

namespace App\Fantasy\Progression;

use App\Core\Database;
use App\Fantasy\Club\ManagerXp;

/**
 * Srovnání XP s požadovaným stavem (oprava výsledku): pro jeden důvod (klíč) drží klub přesně $desired XP.
 * Rozdíl se zapíše jako nový zápis s pořadovým klíčem „<klíč>#n“ – historie zůstává, nic se nepřipíše dvakrát.
 */
final class XpLedger
{
    public static function reconcile(Database $db, ManagerXp $xp, int $clubId, string $key, int $desired, string $reason, ?string $refType = null, ?int $refId = null): int
    {
        $prefix = $key . '#';
        $row = $db->fetch(
            'SELECT COALESCE(SUM(amount), 0) s, COUNT(*) n FROM fantasy_xp_transactions WHERE club_id = ? AND LEFT(idempotency_key, ?) = ?',
            [$clubId, mb_strlen($prefix), $prefix]
        );
        $delta = $desired - (int) $row['s'];
        if ($delta === 0) {
            return 0;
        }

        return $xp->grant($clubId, $delta, $delta > 0 ? $reason : $reason . '_REVOKED', $prefix . ((int) $row['n'] + 1), $refType, $refId) ? 1 : 0;
    }
}
