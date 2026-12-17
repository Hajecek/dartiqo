<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\Text;

/**
 * FantasyDataCache: odpověď poskytovatele na stejný dotaz (model, prompt, schéma, domény) se v okně TTL
 * nezaplatí znovu. Dvě úlohy, které by chtěly totéž, tak sdílí jeden výsledek (deduplikace požadavků).
 */
final class DataCache
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $request tělo požadavku */
    public static function key(array $request): string
    {
        return hash('sha256', Text::json($request));
    }

    /** @return array{data: array<string, mixed>, citations: list<string>, model: string|null}|null */
    public function get(string $key): ?array
    {
        $row = $this->db->fetch('SELECT response_json, citations_json, model FROM fantasy_data_cache WHERE cache_key = ? AND expires_at > ?', [$key, Clock::now()->format('Y-m-d H:i:s')]);
        if ($row === null) {
            return null;
        }
        $this->db->query('UPDATE fantasy_data_cache SET hits = hits + 1 WHERE cache_key = ?', [$key]);

        return ['data' => (array) json_decode((string) $row['response_json'], true), 'citations' => array_values((array) json_decode((string) $row['citations_json'], true)), 'model' => $row['model']];
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $citations
     */
    public function put(string $key, string $operation, ?string $model, array $data, array $citations, int $ttlSeconds): void
    {
        if ($ttlSeconds <= 0) {
            return;
        }
        $this->db->query(
            'INSERT INTO fantasy_data_cache (cache_key, operation, model, response_json, citations_json, expires_at) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE response_json = VALUES(response_json), citations_json = VALUES(citations_json), model = VALUES(model), expires_at = VALUES(expires_at), hits = 0',
            [$key, mb_substr($operation, 0, 48), $model, Text::json($data), Text::json($citations), Clock::now()->modify('+' . $ttlSeconds . ' seconds')->format('Y-m-d H:i:s')]
        );
    }

    public function purgeExpired(): int
    {
        return $this->db->query('DELETE FROM fantasy_data_cache WHERE expires_at <= ?', [Clock::now()->format('Y-m-d H:i:s')])->rowCount();
    }

    public function clear(): int
    {
        return $this->db->query('DELETE FROM fantasy_data_cache')->rowCount();
    }
}
