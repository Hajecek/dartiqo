<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\DeterministicRandom;
use App\Core\Database;

/**
 * Při založení kariéry zkopíruje referenční hráče PDC do herního světa (career_players + atributy).
 * Kopie je od té chvíle nezávislá: nový import ji nezmění (ADR-6).
 */
final class WorldSeeder
{
    private const CHUNK = 200;

    public function __construct(private readonly Database $db, private readonly PlayerProfileFactory $profiles)
    {
    }

    /** @return array{players:int,with_stats:int,batches:list<int>} */
    public function seedPlayers(int $careerId, int $season, int $seed, float $scale = 1.0): array
    {
        $players = $this->db->fetchAll(
            'SELECT p.id, p.first_name, p.last_name, p.nickname, p.country_code, p.birth_date, p.hand, p.import_batch_id,
                    (SELECT MAX(h.season_to) FROM pdc_tour_card_holders h WHERE h.player_id = p.id AND h.season_from <= :s1 AND h.season_to >= :s2) AS card_until,
                    (SELECT h.route FROM pdc_tour_card_holders h WHERE h.player_id = p.id AND h.season_from <= :s4 AND h.season_to >= :s5 ORDER BY h.season_to DESC LIMIT 1) AS card_route,
                    (SELECT r.position FROM pdc_ranking_history r WHERE r.player_id = p.id AND r.ranking_system = \'pdc_order_of_merit\' AND r.as_of <= :s6 ORDER BY r.as_of DESC LIMIT 1) AS oom_position,
                    s.season AS stats_season, s.average, s.first9_average, s.checkout_pct, s.per_leg_180, s.verification_status AS stats_status
             FROM pdc_players p
             LEFT JOIN pdc_player_statistics s ON s.id = (
                 SELECT s2.id FROM pdc_player_statistics s2
                 WHERE s2.player_id = p.id AND s2.average IS NOT NULL
                 ORDER BY (s2.season <= :s3) DESC, s2.season DESC LIMIT 1
             )
             ORDER BY p.id',
            ['s1' => $season, 's2' => $season, 's3' => $season, 's4' => $season, 's5' => $season, 's6' => sprintf('%04d-12-31', $season)]
        );
        $batches = [];
        $withStats = 0;
        foreach (array_chunk($players, self::CHUNK) as $chunk) {
            $rows = [];
            foreach ($chunk as $p) {
                $rows[] = [$careerId, (int) $p['id'], 0, 'pdc_reference', $p['first_name'], $p['last_name'], $p['nickname'], $p['country_code'], $p['birth_date'], $p['hand'], $p['card_until'] !== null ? (int) $p['card_until'] : null, $p['card_route']];
                if ($p['import_batch_id'] !== null) {
                    $batches[(int) $p['import_batch_id']] = true;
                }
            }
            $this->insertMany('career_players', ['career_id', 'pdc_player_id', 'is_user', 'origin', 'first_name', 'last_name', 'nickname', 'country_code', 'birth_date', 'hand', 'tour_card_until', 'tour_card_route'], $rows);
        }
        if ($players === []) {
            return ['players' => 0, 'with_stats' => 0, 'batches' => []];
        }

        $ids = [];
        foreach ($this->db->fetchAll('SELECT id, pdc_player_id FROM career_players WHERE career_id = ? AND pdc_player_id IS NOT NULL', [$careerId]) as $row) {
            $ids[(int) $row['pdc_player_id']] = (int) $row['id'];
        }
        foreach (array_chunk($players, self::CHUNK) as $chunk) {
            $rows = [];
            foreach ($chunk as $p) {
                $rng = DeterministicRandom::for($seed, 'pdc-player', (string) $p['id']);
                if ($p['average'] !== null) {
                    $withStats++;
                    $avg = (float) $p['average'];
                    $attrs = $this->profiles->derive(
                        $avg,
                        $p['first9_average'] !== null ? (float) $p['first9_average'] : $avg * 1.06,
                        $p['checkout_pct'] !== null ? (float) $p['checkout_pct'] : 35.0,
                        $p['per_leg_180'] !== null ? (float) $p['per_leg_180'] : 0.2,
                        $rng,
                        'pdc_stats',
                        ['stats_season' => (int) $p['stats_season'], 'verification' => $p['stats_status'], 'missing' => array_keys(array_filter(['first9_average' => $p['first9_average'], 'checkout_pct' => $p['checkout_pct'], 'per_leg_180' => $p['per_leg_180']], static fn ($v): bool => $v === null))]
                    );
                } elseif ($p['oom_position'] !== null) {
                    // Bez statistik: síla odhadnutá z pozice ve skutečném Order of Merit (simulační odhad, označený)
                    $rank = max(1, (int) $p['oom_position']);
                    // Za 128. místem (bez Tour Card, bývalí profesionálové) klesá odhad strměji
                    $base = $rank <= 128 ? 99.5 - 1.9 * log($rank) : 99.5 - 1.9 * log(128) - 5.0 * log($rank / 128);
                    $avg = round($base + $rng->gaussian(0, 0.8), 2);
                    $co = round(42.0 - 0.9 * log($rank) + $rng->gaussian(0, 1.2), 2);
                    $attrs = $this->profiles->derive($avg, $avg * 1.06, $co, max(0.08, 0.4 - 0.045 * log($rank)), $rng, 'pdc_ranking_estimate', ['oom_position' => $rank, 'note' => 'Průměr a checkout odhadnuté z pozice v PDC Order of Merit, skutečné statistiky nejsou k dispozici.']);
                } elseif ($p['card_until'] !== null) {
                    // Držitel Tour Card mimo žebříček: úroveň spodní části okruhu (simulační odhad)
                    $avg = round(88.0 + $rng->gaussian(0, 1.5), 2);
                    $attrs = $this->profiles->derive($avg, $avg * 1.06, 36.0 + $rng->gaussian(0, 1.5), 0.17, $rng, 'pdc_tour_card_estimate', ['note' => 'Bez statistik i bez pozice v žebříčku; odhad podle úrovně držitelů Tour Card.']);
                } else {
                    // Bez statistik se nic nevymýšlí jako skutečné: atributy jsou simulační a takto označené.
                    $attrs = $this->profiles->derive(85.0, 90.0, 35.0, 0.18, $rng, 'generated_no_stats', ['reason' => 'pdc_player_without_statistics']);
                }
                $attrs = $this->profiles->scale($attrs, $scale);
                $rows[] = [$ids[(int) $p['id']], $careerId, $attrs['three_dart_average'], $attrs['first9_average'], $attrs['checkout_pct'], $attrs['per_leg_180'], $attrs['scoring'], $attrs['finishing'], $attrs['consistency'], $attrs['pressure'], $attrs['mental'], $attrs['deciding_leg'], $attrs['source'], json_encode($attrs['source_snapshot'], JSON_UNESCAPED_UNICODE)];
            }
            $this->insertMany('career_player_attributes', ['career_player_id', 'career_id', 'three_dart_average', 'first9_average', 'checkout_pct', 'per_leg_180', 'scoring', 'finishing', 'consistency', 'pressure', 'mental', 'deciding_leg', 'source', 'source_snapshot'], $rows);
        }

        return ['players' => count($players), 'with_stats' => $withStats, 'batches' => array_keys($batches)];
    }

    /**
     * @param list<string> $columns
     * @param list<list<mixed>> $rows
     */
    private function insertMany(string $table, array $columns, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $placeholders = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $sql = sprintf('INSERT INTO %s (%s) VALUES %s', $table, implode(', ', $columns), implode(', ', array_fill(0, count($rows), $placeholders)));
        $this->db->query($sql, array_merge(...$rows));
    }
}
