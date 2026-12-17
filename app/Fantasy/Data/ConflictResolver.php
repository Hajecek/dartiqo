<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * FantasyDataConflictResolver: co udělat, když nový sběr uvádí jiný výsledek, než je uložený.
 * Čistá funkce bez DB, aby šla pravidla testovat a číst na jednom místě:
 *
 *  1. Rozpracovaný (nedokončený, neověřený) zápas se smí posunout dopředu.          → PROGRESS
 *  2. Nová verze splňuje podmínky ověření a uložená ne → oprava s novou revizí.      → CORRECT
 *     Ověřenou nebo spornou verzi nahradí jen nová verze ověřená s oporou oficiálního zdroje
 *     (oficiální oprava potvrzená dvěma sběry).
 *  3. Uložený VERIFIED a nesouhlasí jen sekundární zdroj → nic se nemění, jen kontrola. → KEEP
 *  4. Jinak rozpor (např. první oficiální nesouhlas): stav CONFLICT a Review Queue.    → CONFLICT
 */
final class ConflictResolver
{
    public const PROGRESS = 'PROGRESS';
    public const CORRECT = 'CORRECT';
    public const KEEP = 'KEEP';
    public const CONFLICT = 'CONFLICT';

    /**
     * @param array{status: string, verification_status: string} $existing
     * @param array{qualifies: bool, official: bool} $stored ověřovací základ uložené verze
     * @param array{qualifies: bool, official: bool} $incoming ověřovací základ nové verze (včetně tohoto pozorování)
     */
    public static function decide(array $existing, array $stored, array $incoming): string
    {
        $verified = $existing['verification_status'] === 'VERIFIED';
        if ($existing['status'] !== 'FINISHED' && !$verified) {
            return self::PROGRESS;
        }
        // Ověřená nová verze nahradí neověřenou; ověřenou (nebo spornou) jen s oporou oficiálního zdroje
        if ($incoming['qualifies'] && (!$stored['qualifies'] || $incoming['official'])) {
            return self::CORRECT;
        }
        if ($verified && !$incoming['official']) {
            return self::KEEP;
        }

        return self::CONFLICT;
    }
}
