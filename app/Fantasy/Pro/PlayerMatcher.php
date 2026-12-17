<?php

declare(strict_types=1);

namespace App\Fantasy\Pro;

use App\Core\Database;
use App\Fantasy\Support\Text;

/**
 * Mapuje jméno ze zdroje na interní pro_players.id přes normalizované aliasy.
 * Nikdy nehádá: víc kandidátů = AMBIGUOUS, žádný = UNKNOWN (oboje jde do ruční kontroly).
 */
final class PlayerMatcher
{
    public const MATCHED = 'MATCHED';
    public const UNKNOWN = 'UNKNOWN';
    public const AMBIGUOUS = 'AMBIGUOUS';

    /** @var array<string, list<int>>|null */
    private ?array $index = null;

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array{status: string, player_id: int|null, candidates: list<int>} */
    public function match(string $name, ?string $country = null): array
    {
        $key = Text::normalizeName($name);
        if ($key === '') {
            return ['status' => self::UNKNOWN, 'player_id' => null, 'candidates' => []];
        }
        $this->index ??= $this->load();
        $ids = $this->index[$key] ?? [];
        if (count($ids) > 1 && $country !== null && $country !== '') {
            $rows = $this->db->fetchAll(
                'SELECT id FROM pro_players WHERE country_code = ? AND id IN (' . implode(',', array_map('intval', $ids)) . ')',
                [strtoupper($country)]
            );
            $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        }
        if (count($ids) === 1) {
            return ['status' => self::MATCHED, 'player_id' => $ids[0], 'candidates' => $ids];
        }

        return ['status' => $ids === [] ? self::UNKNOWN : self::AMBIGUOUS, 'player_id' => null, 'candidates' => $ids];
    }

    public function addAlias(int $playerId, string $alias, ?int $sourceId = null): void
    {
        $norm = Text::normalizeName($alias);
        if ($norm === '') {
            return;
        }
        $this->db->query(
            'INSERT IGNORE INTO pro_player_aliases (player_id, alias, alias_normalized, source_id) VALUES (?, ?, ?, ?)',
            [$playerId, mb_substr($alias, 0, 160), mb_substr($norm, 0, 160), $sourceId]
        );
        $this->index = null;
    }

    /** @return array<string, list<int>> */
    private function load(): array
    {
        $index = [];
        foreach ($this->db->fetchAll('SELECT player_id, alias_normalized FROM pro_player_aliases') as $row) {
            $index[(string) $row['alias_normalized']][] = (int) $row['player_id'];
        }
        foreach ($index as $k => $ids) {
            $index[$k] = array_values(array_unique($ids));
        }

        return $index;
    }
}
