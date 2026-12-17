<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;

/**
 * Jednotný datový kontrakt zápasu (pro bodovací engine, administraci a exporty), nezávislý na poskytovateli.
 * Chybějící statistika je null, nikdy 0; seznam missing_fields říká, co zdroj neuvedl.
 */
final class MatchContract
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function match(int $matchId): ?array
    {
        $m = $this->db->fetch(
            'SELECT m.*, t.name tournament_name, t.external_code tournament_code, t.season, t.category, s.code source_code
             FROM pro_matches m JOIN pro_tournaments t ON t.id = m.tournament_id LEFT JOIN pro_data_sources s ON s.id = m.source_id WHERE m.id = ?',
            [$matchId]
        );
        if ($m === null) {
            return null;
        }
        $stats = [];
        foreach ($this->db->fetchAll('SELECT ms.*, p.display_name, p.country_code FROM pro_match_statistics ms JOIN pro_players p ON p.id = ms.player_id WHERE ms.match_id = ?', [$matchId]) as $s) {
            $stats[(int) $s['player_id']] = $s;
        }
        $citations = $this->db->fetchAll("SELECT url, domain, source_tier, is_official, retrieved_at FROM pro_source_citations WHERE entity_type = 'MATCH' AND entity_id = ? ORDER BY is_official DESC, id", [$matchId]);
        $player = function (?int $id) use ($stats): ?array {
            if ($id === null) {
                return null;
            }
            $s = $stats[$id] ?? null;
            $name = $s['display_name'] ?? $this->db->fetch('SELECT display_name FROM pro_players WHERE id = ?', [$id])['display_name'] ?? null;
            $n = static fn ($v): ?int => $v === null ? null : (int) $v;
            $f = static fn ($v): ?float => $v === null ? null : (float) $v;

            return [
                'player_id' => $id, 'name' => $name, 'country' => $s['country_code'] ?? null,
                'legs_won' => $n($s['legs_won'] ?? null), 'sets_won' => $n($s['sets_won'] ?? null),
                'average' => $f($s['average'] ?? null), 'first_nine_average' => $f($s['first9_average'] ?? null),
                'maximums_180' => $n($s['maximums_180'] ?? null), 'scores_140_plus' => $n($s['scores_140_plus'] ?? null), 'scores_100_plus' => $n($s['scores_100_plus'] ?? null),
                'checkouts_100_169' => $n($s['checkouts_100_169'] ?? null), 'checkouts_170' => $n($s['checkouts_170'] ?? null),
                'highest_checkout' => $n($s['highest_checkout'] ?? null), 'checkout_percentage' => $f($s['checkout_pct'] ?? null), 'nine_darters' => $n($s['nine_darters'] ?? null),
                'coverage' => $s['coverage'] ?? 'NONE',
                'missing_fields' => isset($s['missing_fields']) && $s['missing_fields'] !== '' ? explode(',', (string) $s['missing_fields']) : [],
            ];
        };

        return [
            'schema_version' => Schemas::VERSION,
            'match_id' => (int) $m['id'], 'external_id' => $m['external_ref'],
            'tournament' => ['id' => (int) $m['tournament_id'], 'code' => $m['tournament_code'], 'name' => $m['tournament_name'], 'season' => (int) $m['season'], 'category' => $m['category']],
            'round' => $m['round_code'], 'format' => $m['format'], 'best_of_legs' => $m['best_of_legs'] === null ? null : (int) $m['best_of_legs'], 'best_of_sets' => $m['best_of_sets'] === null ? null : (int) $m['best_of_sets'],
            'status' => $m['status'], 'result_type' => $m['result_type'], 'winner' => $m['winner'],
            'scheduled_at' => $m['scheduled_at'], 'finished_at' => $m['finished_at'],
            'player_a' => $player($m['player_a_id'] === null ? null : (int) $m['player_a_id']),
            'player_b' => $player($m['player_b_id'] === null ? null : (int) $m['player_b_id']),
            'verification' => [
                'status' => $m['verification_status'], 'method' => $m['verification_method'], 'verified_at' => $m['verified_at'],
                'revision' => (int) $m['revision'], 'content_hash' => $m['content_hash'], 'collected_by' => $m['source_code'],
            ],
            'sources' => array_map(static fn (array $c): array => ['url' => $c['url'], 'domain' => $c['domain'], 'tier' => $c['source_tier'], 'official' => (bool) $c['is_official'], 'retrieved_at' => $c['retrieved_at']], $citations),
        ];
    }
}
