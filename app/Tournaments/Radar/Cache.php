<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

use App\Core\Database;

/** Cache výsledků (vyhledávací dotazy, stránky, extrakce) podle hashe vstupu. */
final class Cache
{
    public function __construct(private readonly Database $db)
    {
    }

    public function get(string $key): ?string
    {
        $row = $this->db->fetch('SELECT value FROM tournament_cache WHERE cache_key = ? AND expires_at > ?', [hash('sha256', $key), gmdate('Y-m-d H:i:s')]);

        return $row === null ? null : (string) $row['value'];
    }

    public function put(string $key, string $kind, string $value, int $hours): void
    {
        $this->db->query(
            'REPLACE INTO tournament_cache (cache_key, kind, value, expires_at) VALUES (?, ?, ?, ?)',
            [hash('sha256', $key), $kind, $value, gmdate('Y-m-d H:i:s', time() + $hours * 3600)]
        );
    }

    public function prune(): int
    {
        return $this->db->query('DELETE FROM tournament_cache WHERE expires_at <= ?', [gmdate('Y-m-d H:i:s')])->rowCount();
    }
}
