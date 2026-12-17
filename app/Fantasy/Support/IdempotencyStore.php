<?php

declare(strict_types=1);

namespace App\Fantasy\Support;

use App\Core\Database;
use PDOException;

/**
 * Idempotency-Key pro kritické operace API. Stejný klíč + stejné tělo = uložená odpověď bez nového zpracování;
 * stejný klíč s jiným tělem = 409 IDEMPOTENCY_MISMATCH.
 */
final class IdempotencyStore
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $request
     * @param callable(): array{0: int, 1: array<string, mixed>} $action vrací [HTTP status, tělo]
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function run(int $userId, string $scope, string $key, array $request, callable $action): array
    {
        if (!preg_match('/^[A-Za-z0-9_\-:.]{8,64}$/', $key)) {
            throw FantasyException::invalid('INVALID_IDEMPOTENCY_KEY', 'Hlavička Idempotency-Key musí mít 8–64 znaků [A-Za-z0-9_-:.].');
        }
        $hash = hash('sha256', Text::json($request));
        $stored = $this->db->fetch('SELECT request_hash, response_status, response_json FROM fantasy_idempotency_keys WHERE user_id = ? AND scope = ? AND idem_key = ?', [$userId, $scope, $key]);
        if ($stored !== null) {
            if (!hash_equals((string) $stored['request_hash'], $hash)) {
                throw FantasyException::conflict('IDEMPOTENCY_MISMATCH', 'Idempotency-Key už byl použit pro jiný požadavek.');
            }

            return [(int) $stored['response_status'], (array) json_decode((string) $stored['response_json'], true) + ['idempotent_replay' => true]];
        }
        [$status, $body] = $action();
        try {
            $this->db->insert('fantasy_idempotency_keys', [
                'user_id' => $userId, 'scope' => $scope, 'idem_key' => $key, 'request_hash' => $hash,
                'response_status' => $status, 'response_json' => Text::json($body),
            ]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
        }

        return [$status, $body];
    }
}
