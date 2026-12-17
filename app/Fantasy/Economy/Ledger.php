<?php

declare(strict_types=1);

namespace App\Fantasy\Economy;

use App\Core\Database;
use App\Fantasy\Support\FantasyException;

/**
 * Append-only účetní kniha klubu (fantasy_wallet_transactions).
 *
 * - Volá se uvnitř transakce; řádek fantasy_club_seasons se zamyká FOR UPDATE (souběžné přestupy čekají).
 * - Zápis se stejným idempotency_key se neprovede podruhé – vrátí se původní záznam.
 * - Zůstatek nikdy neklesne pod nulu (kontrola tady + CHECK v DB).
 * - fantasy_club_seasons.cash je jen cache; autoritou je balance_after posledního zápisu.
 */
final class Ledger
{
    public const KINDS = ['STARTING_CAPITAL', 'PURCHASE', 'SALE', 'REWARD', 'REWARD_CORRECTION', 'ADMIN_ADJUSTMENT'];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return array{id: int, balance_after: int, duplicate: bool}
     */
    public function append(int $clubSeasonId, string $kind, int $amount, string $idempotencyKey, ?string $referenceType = null, ?int $referenceId = null, ?string $note = null, string $actor = 'SYSTEM', ?int $actorUserId = null): array
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException('Neznámý typ účetního zápisu ' . $kind);
        }
        if (!$this->db->pdo()->inTransaction()) {
            throw new \LogicException('Ledger::append musí běžet uvnitř transakce.');
        }
        $cs = $this->db->fetch('SELECT id, cash FROM fantasy_club_seasons WHERE id = ? FOR UPDATE', [$clubSeasonId]);
        if ($cs === null) {
            throw FantasyException::notFound('Sezónní klub neexistuje.');
        }
        $existing = $this->db->fetch('SELECT id, balance_after FROM fantasy_wallet_transactions WHERE club_season_id = ? AND idempotency_key = ?', [$clubSeasonId, $idempotencyKey]);
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'balance_after' => (int) $existing['balance_after'], 'duplicate' => true];
        }
        $balance = $this->balance($clubSeasonId);
        $after = $balance + $amount;
        if ($after < 0) {
            throw FantasyException::invalid('INSUFFICIENT_FUNDS', 'Nedostatek hotovosti.', ['cash' => $balance, 'required' => -$amount]);
        }
        $id = $this->db->insert('fantasy_wallet_transactions', [
            'club_season_id' => $clubSeasonId, 'kind' => $kind, 'amount' => $amount, 'balance_after' => $after,
            'reference_type' => $referenceType, 'reference_id' => $referenceId, 'idempotency_key' => mb_substr($idempotencyKey, 0, 96),
            'note' => $note === null ? null : mb_substr($note, 0, 255), 'actor' => $actor, 'actor_user_id' => $actorUserId,
        ]);
        $this->db->query('UPDATE fantasy_club_seasons SET cash = ? WHERE id = ?', [$after, $clubSeasonId]);

        return ['id' => $id, 'balance_after' => $after, 'duplicate' => false];
    }

    public function balance(int $clubSeasonId): int
    {
        $row = $this->db->fetch('SELECT balance_after FROM fantasy_wallet_transactions WHERE club_season_id = ? ORDER BY id DESC LIMIT 1', [$clubSeasonId]);

        return $row === null ? 0 : (int) $row['balance_after'];
    }

    /** Kontrola konzistence: součet pohybů = poslední zůstatek = cache v club_seasons. */
    public function verify(int $clubSeasonId): bool
    {
        $sum = (int) ($this->db->fetch('SELECT COALESCE(SUM(amount), 0) s FROM fantasy_wallet_transactions WHERE club_season_id = ?', [$clubSeasonId])['s'] ?? 0);
        $cache = (int) ($this->db->fetch('SELECT cash FROM fantasy_club_seasons WHERE id = ?', [$clubSeasonId])['cash'] ?? -1);

        return $sum === $this->balance($clubSeasonId) && $sum === $cache;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function history(int $clubSeasonId, int $limit = 50, ?int $beforeId = null): array
    {
        $params = [$clubSeasonId];
        $where = 'club_season_id = ?';
        if ($beforeId !== null) {
            $where .= ' AND id < ?';
            $params[] = $beforeId;
        }
        $params[] = max(1, min(200, $limit));

        return $this->db->fetchAll('SELECT id, kind, amount, balance_after, reference_type, reference_id, note, created_at FROM fantasy_wallet_transactions WHERE ' . $where . ' ORDER BY id DESC LIMIT ?', $params);
    }
}
