<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;

/**
 * Společná evidence každého sběru: záznam importu (raw_response_reference), surová odpověď, citace s doménou,
 * zdrojem a úrovní, fronta ruční kontroly a stav zdroje v registru.
 */
final class ImportJournal
{
    public function __construct(
        private readonly Database $db,
        private readonly SourceRegistry $registry,
        private readonly DataValidator $validator,
    ) {
    }

    /** @return array{import_id: int, source_id: int} */
    public function start(DataProvider $provider, string $kind, string $notes): array
    {
        $sourceId = $this->sourceId($provider->sourceCode());
        $importId = $this->db->insert('pro_data_imports', [
            'source_id' => $sourceId, 'kind' => mb_substr($kind, 0, 40), 'provider' => mb_substr($provider->sourceCode(), 0, 32), 'status' => 'RUNNING',
            'notes' => mb_substr($notes . ' [' . $provider->describe() . ']', 0, 500),
        ]);

        return ['import_id' => $importId, 'source_id' => $sourceId];
    }

    /** @param array{data: array<string, mixed>, citations: list<string>, model?: string|null} $result */
    public function keepRaw(int $importId, array $result): void
    {
        $this->db->query(
            'UPDATE pro_data_imports SET model = ?, citations_json = ?, raw_payload = ? WHERE id = ?',
            [isset($result['model']) ? mb_substr((string) $result['model'], 0, 64) : null, Text::json($result['citations']), Text::json($result['data']), $importId]
        );
    }

    public function finish(int $importId, string $status, int $seen, int $created, int $updated, int $rejected, ?string $hash, ?string $error): void
    {
        $this->db->query(
            'UPDATE pro_data_imports SET status = ?, records_seen = ?, records_created = ?, records_updated = ?, records_rejected = ?, payload_hash = COALESCE(?, payload_hash), error = ?, finished_at = UTC_TIMESTAMP() WHERE id = ?',
            [$status, $seen, $created, $updated, $rejected, $hash, $error === null ? null : mb_substr($error, 0, 1000), $importId]
        );
    }

    /** @param array<string, mixed> $payload */
    public function review(string $entityType, ?int $entityId, string $code, string $reason, array $payload, int $sourceId, ?int $importId): void
    {
        // Stejný problém se stejnými daty se do fronty nezakládá znovu
        $dupe = $this->db->fetch(
            "SELECT id FROM fantasy_data_review_queue WHERE status = 'PENDING' AND entity_type = ? AND entity_id <=> ? AND reason_code = ? AND payload_json = ?",
            [$entityType, $entityId, mb_substr($code, 0, 48), Text::json($payload)]
        );
        if ($dupe !== null) {
            return;
        }
        $this->db->insert('fantasy_data_review_queue', [
            'entity_type' => $entityType, 'entity_id' => $entityId, 'reason_code' => mb_substr($code, 0, 48), 'reason' => mb_substr($reason, 0, 500),
            'payload_json' => Text::json($payload), 'source_id' => $sourceId, 'import_id' => $importId,
        ]);
    }

    /**
     * Uloží citace k entitě: URL, doména, zdroj z registru, úroveň, oficiálnost, čas získání.
     *
     * @param list<string> $urls už ověřené validátorem (citované a z povoleného zdroje)
     */
    public function cite(string $entityType, int $entityId, ?int $importId, array $urls): void
    {
        foreach ($urls as $u) {
            $src = $this->registry->forUrl($u);
            $this->db->query(
                'INSERT IGNORE INTO pro_source_citations (entity_type, entity_id, import_id, url, url_hash, domain, source_id, source_tier, is_official) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$entityType, $entityId, $importId, mb_substr($u, 0, 1000), hash('sha256', $u), mb_substr(strtolower((string) parse_url($u, PHP_URL_HOST)), 0, 190),
                    $src['id'] ?? null, $src['tier'] ?? null, $this->validator->isOfficialUrl($u) ? 1 : 0]
            );
        }
    }

    public function sourceId(string $code): int
    {
        $row = $this->db->fetch('SELECT id, automation_allowed FROM pro_data_sources WHERE code = ? AND is_active = 1', [$code]);
        if ($row === null) {
            throw FantasyException::invalid('UNKNOWN_SOURCE', 'Neznámý nebo vypnutý datový zdroj ' . $code . '.');
        }
        if ((int) $row['automation_allowed'] !== 1) {
            throw FantasyException::invalid('SOURCE_NOT_APPROVED', 'Zdroj ' . $code . ' nemá schválené automatizované využití.');
        }

        return (int) $row['id'];
    }
}
