<?php

declare(strict_types=1);

namespace App\Fantasy\Scoring;

use App\Core\Database;
use App\Fantasy\Tactical\Positions;
use App\Fantasy\Tactical\Stats;

/**
 * Faktory cen pro Tactical Five (PriceEngine v3). Hráč má jednu cenu bez ohledu na pozici; do ní vstupuje jeho nejlepší
 * výkon na pozici VŮČI OSTATNÍM na téže pozici a za podobnou cenu. Dvojnásobné body Captaina proto cenu nezvyšují.
 */
final class PositionPricing
{
    private const GAMEWEEKS = 5;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Výkon na pozicích a stálost z posledních 5 odehraných kol (aspoň 2, stálost 3), −100…+100, průměr všech hráčů = 0.
     *
     * @return array{position: array<int, float>, consistency: array<int, float>, best: array<int, string>}
     */
    public function performance(int $seasonId, int $sequence): array
    {
        $rows = $this->db->fetchAll(
            "SELECT pp.gameweek_id, pp.player_id, pp.position_id, pp.points, gp.price FROM fantasy_player_gameweek_position_points pp
             JOIN fantasy_gameweeks g ON g.id = pp.gameweek_id AND g.season_id = ? AND g.competition = 'MAIN' AND g.sequence BETWEEN ? AND ?
             JOIN fantasy_gameweek_players gp ON gp.gameweek_id = pp.gameweek_id AND gp.player_id = pp.player_id
             JOIN fantasy_player_gameweek_points pg ON pg.gameweek_id = pp.gameweek_id AND pg.player_id = pp.player_id AND pg.data_status = 'VERIFIED' AND pg.matches_played > 0
             ORDER BY g.sequence DESC", [$seasonId, $sequence - 2 * self::GAMEWEEKS, $sequence]
        );
        $groups = [];
        foreach ($rows as $r) {
            $groups[$r['gameweek_id'] . ':' . $r['position_id']][] = $r;
        }
        // Odchylka od obvyklých bodů hráčů za stejnou cenu na téže pozici v témž kole (z-skóre)
        $z = [];
        foreach ($groups as $group) {
            if (count($group) < 8) {
                continue;
            }
            $line = Stats::line(array_map(static fn (array $r): array => [(int) $r['price'] / 1e6, (float) $r['points']], $group));
            foreach ($group as $r) {
                $z[(int) $r['player_id']][(int) $r['position_id']][] = ((float) $r['points'] - $line['a'] - $line['b'] * (int) $r['price'] / 1e6) / max(1.0, $line['sd']);
            }
        }
        $score = $spread = $best = [];
        foreach ($z as $p => $positions) {
            foreach ($positions as $id => $values) {
                $v = array_slice($values, 0, self::GAMEWEEKS);
                if (count($v) < 2) {
                    continue;
                }
                $m = Stats::mean($v);
                if (!isset($score[$p]) || $m > $score[$p]) {
                    $score[$p] = $m;
                    $best[$p] = (string) Positions::code($id);
                }
                if ($id === Positions::IDS['CAPTAIN'] && count($v) >= 3) {
                    $spread[$p] = Stats::sd($v);
                }
            }
        }
        // Nejlepší z pěti pozic je z definice nad průměrem – vycentrovat, jinak by ceny rostly všem
        $mean = Stats::mean(array_values($score));

        return [
            'position' => array_map(static fn (float $v): float => max(-100.0, min(100.0, ($v - $mean) * 50)), $score),
            'consistency' => array_map(static fn (float $pct): float => (0.5 - $pct) * 100, Stats::percentiles($spread)),
            'best' => $best,
        ];
    }
}
