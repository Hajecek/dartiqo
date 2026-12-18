<?php

declare(strict_types=1);

namespace App\Fantasy\Team;

use App\Core\Database;
use App\Fantasy\Support\Clock;

/**
 * Player Rotation Engine: hráče smí klub aktivně nasadit nejvýš max_uses× v klouzavém okně window kol.
 *
 * - Při přípravě kola N se počítají nasazení v kolech N−window+1 … N−1 (RESERVED i CONSUMED, ne RELEASED/EXEMPT).
 * - Omezení visí na (sezóna, klub, hráč), nikdy na vlastnictví: prodej a nový nákup historii nesmaže.
 * - Uzávěrka nasazení rezervuje; vyhodnocení ho potvrdí (hráč nastoupil) nebo uvolní (nenastoupil).
 * - Free Pass a nezbytné uvolnění rotace se zapisují jako EXEMPT s důvodem (nic se neresetuje).
 */
final class RotationEngine
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array{enabled?: bool, max_uses: int, window: int} $rule
     * @return array{used: int, max: int, remaining: int, blocked: bool, available_from_sequence: int|null, history: list<array{sequence: int, status: string}>}
     */
    public function status(int $seasonId, int $clubId, int $playerId, int $sequence, array $rule): array
    {
        $from = $sequence - $rule['window'] + 1;
        $history = array_map(static fn (array $r): array => ['sequence' => (int) $r['gameweek_sequence'], 'status' => (string) $r['status']], $this->db->fetchAll(
            'SELECT gameweek_sequence, status FROM fantasy_player_usage WHERE season_id = ? AND club_id = ? AND player_id = ? AND gameweek_sequence >= ? AND gameweek_sequence < ? ORDER BY gameweek_sequence',
            [$seasonId, $clubId, $playerId, $from, $sequence]
        ));
        $counted = array_values(array_filter($history, static fn (array $h): bool => in_array($h['status'], ['RESERVED', 'CONSUMED'], true)));
        $used = count($counted);
        // Rotaci lze vypnout v pravidlech (Tactical Five); nasazení se dál evidují, jen neblokují
        $blocked = ($rule['enabled'] ?? true) && $used >= $rule['max_uses'];
        $availableFrom = null;
        if ($blocked) {
            // Hráč se uvolní, až z okna vypadne tolik nejstarších nasazení, aby zbylo max_uses − 1
            $oldest = $counted[$used - $rule['max_uses']]['sequence'];
            $availableFrom = $oldest + $rule['window'];
        }

        return ['used' => $used, 'max' => $rule['max_uses'], 'remaining' => max(0, $rule['max_uses'] - $used), 'blocked' => $blocked,
            'available_from_sequence' => $availableFrom, 'history' => $history];
    }

    /**
     * Stav pro víc hráčů najednou (trh, sestava).
     *
     * @param list<int> $playerIds
     * @param array{enabled?: bool, max_uses: int, window: int} $rule
     * @return array<int, array<string, mixed>>
     */
    public function statuses(int $seasonId, int $clubId, array $playerIds, int $sequence, array $rule): array
    {
        $out = [];
        foreach (array_unique($playerIds) as $p) {
            $out[$p] = $this->status($seasonId, $clubId, $p, $sequence, $rule);
        }

        return $out;
    }

    /** Uzávěrka: nasazení hráče v kole. EXEMPT = Free Pass / nezbytné uvolnění (zapíše se důvod, nepočítá se). */
    public function reserve(int $seasonId, int $clubId, int $playerId, int $gameweekId, int $sequence, ?string $exemptReason = null, ?string $chip = null): void
    {
        $this->db->query(
            'INSERT INTO fantasy_player_usage (season_id, club_id, player_id, gameweek_id, gameweek_sequence, status, via_chip, exemption_reason)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = IF(status IN (\'CONSUMED\', \'RELEASED\'), status, VALUES(status)), via_chip = VALUES(via_chip), exemption_reason = VALUES(exemption_reason)',
            [$seasonId, $clubId, $playerId, $gameweekId, $sequence, $exemptReason === null ? 'RESERVED' : 'EXEMPT', $chip, $exemptReason]
        );
    }

    /** Vyhodnocení: nastoupil → CONSUMED, nenastoupil → RELEASED. EXEMPT zůstává (výjimka je už zaznamenaná). */
    public function settle(int $gameweekId, int $clubId, int $playerId, bool $played): void
    {
        $this->db->query(
            "UPDATE fantasy_player_usage SET status = ?, updated_at = ? WHERE gameweek_id = ? AND club_id = ? AND player_id = ? AND status IN ('RESERVED', 'CONSUMED', 'RELEASED')",
            [$played ? 'CONSUMED' : 'RELEASED', Clock::nowSql(), $gameweekId, $clubId, $playerId]
        );
    }
}
