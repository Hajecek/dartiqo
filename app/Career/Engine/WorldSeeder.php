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
    public function seedPlayers(int $careerId, int $season, int $seed): array
    {
        $players = $this->db->fetchAll(
            'SELECT p.id, p.first_name, p.last_name, p.nickname, p.country_code, p.birth_date, p.hand, p.import_batch_id,
                    (SELECT MAX(h.season_to) FROM pdc_tour_card_holders h WHERE h.player_id = p.id AND h.season_from <= :s1 AND h.season_to >= :s2) AS card_until,
                    s.season AS stats_season, s.average, s.first9_average, s.checkout_pct, s.per_leg_180, s.verification_status AS stats_status
             FROM pdc_players p
             LEFT JOIN pdc_player_statistics s ON s.id = (
                 SELECT s2.id FROM pdc_player_statistics s2
                 WHERE s2.player_id = p.id AND s2.average IS NOT NULL
                 ORDER BY (s2.season <= :s3) DESC, s2.season DESC LIMIT 1
             )
             ORDER BY p.id',
            ['s1' => $season, 's2' => $season, 's3' => $season]
        );
        $batches = [];
        $withStats = 0;
        foreach (array_chunk($players, self::CHUNK) as $chunk) {
            $rows = [];
            foreach ($chunk as $p) {
                $rows[] = [$careerId, (int) $p['id'], 0, 'pdc_reference', $p['first_name'], $p['last_name'], $p['nickname'], $p['country_code'], $p['birth_date'], $p['hand'], $p['card_until'] !== null ? (int) $p['card_until'] : null];
                if ($p['import_batch_id'] !== null) {
                    $batches[(int) $p['import_batch_id']] = true;
                }
            }
            $this->insertMany('career_players', ['career_id', 'pdc_player_id', 'is_user', 'origin', 'first_name', 'last_name', 'nickname', 'country_code', 'birth_date', 'hand', 'tour_card_until'], $rows);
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
                } else {
                    // Bez statistik se nic nevymýšlí jako skutečné: atributy jsou simulační a takto označené.
                    $attrs = $this->profiles->derive(85.0, 90.0, 35.0, 0.18, $rng, 'generated_no_stats', ['reason' => 'pdc_player_without_statistics']);
                }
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
