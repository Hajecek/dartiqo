<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\CareerAccess;
use App\Career\Support\CareerException;
use App\Core\Database;

/**
 * Ukládání kariéry (ADR-5). Každá změna běží v jedné transakci kariérní DB:
 * zámek řádku → idempotence → kontrola verze → změna → state_version + 1 → checkpoint.
 * Tím je každá akce rovnou autosave a dvě zařízení nemohou stav poškodit ani zpracovat dvakrát.
 */
final class SaveGameEngine
{
    public function __construct(
        private readonly Database $db,
        private readonly CareerAccess $access,
        private readonly CareerStateReader $reader,
    ) {
    }

    /**
     * @param array<string, mixed> $request data požadavku (pro kontrolu opakovaného klíče)
     * @param callable(array<string, mixed>): array{changes?:array<string, mixed>, result?:array<string, mixed>, reason?:string} $apply
     * @return array<string, mixed>
     */
    public function mutate(int $userId, string $publicId, string $operation, ?string $idempotencyKey, ?int $expectedVersion, array $request, callable $apply): array
    {
        $requestHash = hash('sha256', $operation . '|' . json_encode($request));

        return $this->db->transaction(function () use ($userId, $publicId, $operation, $idempotencyKey, $expectedVersion, $requestHash, $apply): array {
            $career = $this->access->own($userId, $publicId, true);
            $careerId = (int) $career['id'];

            if ($idempotencyKey !== null) {
                $previous = $this->db->fetch(
                    'SELECT operation, request_hash, response FROM career_operations WHERE career_id = ? AND idempotency_key = ?',
                    [$careerId, $idempotencyKey]
                );
                if ($previous !== null) {
                    if ($previous['operation'] !== $operation || !hash_equals($previous['request_hash'], $requestHash)) {
                        throw new CareerException('Tento klíč požadavku už byl použit pro jinou akci.', 422, 'idempotency_mismatch');
                    }
                    $response = json_decode((string) $previous['response'], true) ?: [];
                    // Stav vracíme aktuální; výsledek akce je ten původní, nic se nezpracovalo znovu.
                    $response['replayed'] = true;
                    $response['state'] = $this->reader->state($career);

                    return $response;
                }
            }

            if ($expectedVersion !== null && $expectedVersion !== (int) $career['state_version']) {
                throw CareerException::versionConflict($this->reader->state($career));
            }

            $outcome = $apply($career);
            $changes = $outcome['changes'] ?? [];
            $changes['state_version'] = (int) $career['state_version'] + 1;
            $changes['last_played_at'] = gmdate('Y-m-d H:i:s');
            $this->db->update('career_saves', $changes, 'id = :career_id', ['career_id' => $careerId]);

            $fresh = $this->db->fetch('SELECT * FROM career_saves WHERE id = ?', [$careerId]) ?? $career;
            // Šipky se ukládají samy (career_match_darts); checkpoint jen u důležitých okamžiků
            if (($outcome['checkpoint'] ?? true) === true) {
                $this->checkpoint($fresh, $outcome['reason'] ?? $operation);
            }
            $response = [
                'ok' => true,
                'operation' => $operation,
                'result' => $outcome['result'] ?? [],
                'state_version' => (int) $fresh['state_version'],
            ];
            if ($idempotencyKey !== null) {
                $this->db->insert('career_operations', [
                    'career_id' => $careerId,
                    'idempotency_key' => $idempotencyKey,
                    'operation' => $operation,
                    'request_hash' => $requestHash,
                    'state_version_after' => (int) $fresh['state_version'],
                    'response' => json_encode($response, JSON_UNESCAPED_UNICODE),
                ]);
            }
            $response['replayed'] = false;
            $response['state'] = $fresh['status'] === 'active' ? $this->reader->state($fresh) : null;

            return $response;
        });
    }

    /** @param array<string, mixed> $career aktuální řádek career_saves */
    public function checkpoint(array $career, string $reason): void
    {
        $careerId = (int) $career['id'];
        $pending = $this->db->fetch(
            'SELECT COUNT(*) AS n, MIN(game_date) AS next_date FROM career_events WHERE career_id = ? AND status IN (\'pending\', \'awaiting_user\')',
            [$careerId]
        );
        $entries = $this->db->fetch('SELECT COUNT(*) AS n FROM career_tournament_entries WHERE career_id = ? AND status = \'registered\'', [$careerId]);
        $this->db->insert('career_save_checkpoints', [
            'career_id' => $careerId,
            'state_version' => (int) $career['state_version'],
            'game_date' => $career['current_game_date'],
            'reason' => mb_substr($reason, 0, 40),
            'snapshot' => json_encode([
                'status' => $career['status'],
                'current_season' => (int) $career['current_season'],
                'current_game_date' => $career['current_game_date'],
                'last_simulated_game_date' => $career['last_simulated_game_date'],
                'game_status' => $career['game_status'],
                'active_event_id' => $career['active_event_id'] !== null ? (int) $career['active_event_id'] : null,
                'active_tournament_id' => $career['active_tournament_id'] !== null ? (int) $career['active_tournament_id'] : null,
                'active_match_id' => $career['active_match_id'] !== null ? (int) $career['active_match_id'] : null,
                'open_events' => (int) ($pending['n'] ?? 0),
                'next_event_date' => $pending['next_date'] ?? null,
                'registrations' => (int) ($entries['n'] ?? 0),
            ]),
        ]);
    }
}
