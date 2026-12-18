<?php

declare(strict_types=1);

namespace App\Fantasy\Simulation;

use App\Core\Database;
use App\Fantasy\Tactical\Positions;

/**
 * Vyvážení Tactical Five ze simulované sezóny: podíl pozic, strategie, podobnost sestav, dopad ceny, síla karet a kontroly
 * se zadanými mezemi. Síla karet se počítá na všech uzamčených sestavách („kdyby kartu zapnuli“), takže vypnuté karty
 * jde posoudit před spuštěním.
 */
final class TacticalReport
{
    /** Meze kontrol: kód => [min, max, popis]. */
    public const LIMITS = [
        'captain_share' => [0.0, 38.0, 'Podíl Captaina na bodech týmu (%)'],
        'specialist_spread' => [0.0, 2.0, 'Specializace vhodných hráčů: nejsilnější / nejslabší pozice'],
        'best_five_cost' => [1.2, 3.0, 'Cena pěti nejdražších hráčů / počáteční kapitál'],
        'skill_effect' => [20.0, 300.0, 'O kolik % víc bodů má promyšlený tým než náhodný'],
        'top_owned' => [0.0, 70.0, 'Nejčastější hráč v sestavách (%)'],
        'overlap' => [0.0, 3.0, 'Průměrně společných hráčů ve dvou sestavách (z 5)'],
        'cheap_picks' => [8.0, 70.0, 'Podíl hráčů do £10M v sestavách (%)'],
        'strategy_gap' => [0.0, 25.0, 'Náskok nejlepší strategie na druhou (%)'],
        'price_drift' => [-8.0, 8.0, 'Změna průměrné ceny hráče za sezónu (%)'],
        'newcomer' => [80.0, 125.0, 'Body nováčka z poloviny sezóny vůči stejné strategii od začátku, v týchž kolech (%)'],
        'invalid' => [0.0, 1.0, 'Neplatné sestavy aktivních manažerů (%)'],
    ];

    /** @param array<string, mixed> $run @return array<string, mixed> */
    public static function collect(Database $db, array $run): array
    {
        $sid = (int) $run['season_id'];
        $strategy = array_column(array_filter($run['managers'], static fn (array $m): bool => $m['club_season_id'] !== null), 'strategy', 'club_season_id');
        $valid = "l.is_valid = 1 AND l.status <> 'VOID'";
        $positions = [];
        foreach ($db->fetchAll(
            "SELECT lp.position_id, AVG(lp.points) points, AVG(lp.base_points) base, AVG(lp.specialization_points) spec, AVG(lp.price_at_lock) price, STDDEV(lp.points) sd, AVG(lp.position_fit_snapshot) fit
             FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE $valid GROUP BY lp.position_id ORDER BY lp.position_id"
        ) as $r) {
            $positions[(string) Positions::code($r['position_id'])] = array_map('floatval', array_diff_key($r, ['position_id' => 1]));
        }
        // Hodnota pozice u téhož hráče: průměr všech hráčů, kteří v kole hráli
        $pool = [];
        foreach ($db->fetchAll('SELECT position_id, AVG(points) p, AVG(points - base_points) s, MAX(points) m FROM fantasy_player_gameweek_position_points GROUP BY position_id ORDER BY position_id') as $r) {
            $pool[(string) Positions::code($r['position_id'])] = ['average' => (float) $r['p'], 'specialization' => (float) $r['s'], 'max' => (float) $r['m']];
        }
        $by = [];
        foreach ($db->fetchAll("SELECT p.club_season_id, AVG(p.total_points) a, SUM(p.total_points) t, COUNT(*) n, SUM(p.transfer_penalty) pen, SUM(p.paid_transfers) paid FROM fantasy_club_gameweek_points p JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id WHERE $valid GROUP BY p.club_season_id") as $r) {
            $by[$strategy[(int) $r['club_season_id']] ?? '?'][] = ['avg' => (float) $r['a'], 'pen' => (float) $r['pen'] / (int) $r['n'], 'paid' => (float) $r['paid'] / (int) $r['n']];
        }
        $strategies = array_map(static fn (array $rows): array => ['points' => array_sum(array_column($rows, 'avg')) / count($rows), 'penalty' => array_sum(array_column($rows, 'pen')) / count($rows),
            'paid' => array_sum(array_column($rows, 'paid')) / count($rows)], $by);
        $gap = array_column(array_intersect_key($strategies, array_flip(array_diff(ManagerStrategy::TACTICAL, [ManagerStrategy::LATE_ENTRY, ManagerStrategy::SKIPPER, ManagerStrategy::RANDOM]))), 'points');
        rsort($gap);
        // Podobnost sestav a koncentrace výběru po kolech
        $lineups = [];
        foreach ($db->fetchAll("SELECT l.gameweek_id, l.id, lp.player_id FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE $valid") as $r) {
            $lineups[(int) $r['gameweek_id']][(int) $r['id']][] = (int) $r['player_id'];
        }
        $overlap = $top = $same = [];
        foreach ($lineups as $teams) {
            $n = count($teams);
            $count = array_count_values(array_merge(...array_values($teams)));
            // Očekávaný počet společných hráčů dvou náhodných sestav = Σ c(c−1) / n(n−1)
            $overlap[] = $n < 2 ? 0.0 : array_sum(array_map(static fn (int $c): int => $c * ($c - 1), $count)) / ($n * ($n - 1));
            $top[] = 100 * max($count) / $n;
            $keys = array_count_values(array_map(static function (array $t): string {
                sort($t);

                return implode(',', $t);
            }, $teams));
            $same[] = 100 * max($keys) / $n;
        }
        $mean = static fn (array $v): float => $v === [] ? 0.0 : array_sum($v) / count($v);
        $cheap = $db->fetch("SELECT 100 * AVG(lp.price_at_lock <= 10000000) c, 100 * AVG(lp.price_at_lock >= 25000000) e FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE $valid");
        $tiers = [];
        foreach ($db->fetchAll(
            "SELECT CASE WHEN gp.price >= 25000000 THEN '£25M+' WHEN gp.price >= 15000000 THEN '£15–25M' WHEN gp.price >= 8000000 THEN '£8–15M' ELSE 'do £8M' END t, AVG(pg.normalized_points) p, AVG(pg.normalized_points / (gp.price / 1000000)) v, MAX(pg.normalized_points) m
             FROM fantasy_player_gameweek_points pg JOIN fantasy_gameweek_players gp ON gp.gameweek_id = pg.gameweek_id AND gp.player_id = pg.player_id WHERE pg.matches_played > 0 GROUP BY t ORDER BY MIN(gp.price) DESC"
        ) as $r) {
            $tiers[(string) $r['t']] = ['points' => (float) $r['p'], 'per_million' => (float) $r['v'], 'max' => (float) $r['m']];
        }
        $drift = $db->fetch("SELECT AVG(p.price) now, AVG(h.new_price) start FROM fantasy_player_prices p JOIN fantasy_player_price_history h ON h.season_id = p.season_id AND h.player_id = p.player_id AND h.kind = 'INITIAL' WHERE p.season_id = ?", [$sid]);
        $index = $db->fetch('SELECT AVG(price_index) i, AVG(form_score) f, AVG(fantasy_score) p, AVG(demand_score) d, AVG(activity_score) a FROM fantasy_price_calculations WHERE season_id = ?', [$sid]);
        $team = array_sum(array_column($positions, 'points'));
        // Přínos pozice u hráčů, kteří na ni patří (fit ≥ 80): tady se pozná, jestli má každá pozice smysl
        $spec = [];
        foreach ($db->fetchAll(
            'SELECT pp.position_id, AVG(pp.points - pp.base_points) s FROM fantasy_player_gameweek_position_points pp JOIN fantasy_player_position_fit f ON f.season_id = ? AND f.player_id = pp.player_id AND f.position_id = pp.position_id AND f.fit >= 80
             WHERE pp.position_id > 1 GROUP BY pp.position_id ORDER BY pp.position_id', [$sid]
        ) as $r) {
            $spec[(string) Positions::code($r['position_id'])] = (float) $r['s'];
        }
        $played = array_filter($run['gameweeks'], static fn (array $g): bool => $g['played']);
        $invalid = $db->fetch('SELECT 100 * AVG(is_valid = 0) i FROM fantasy_gameweek_lineups')['i'];
        $half = intdiv(count($run['gameweeks']), 2) + 1;
        $second = [];
        foreach ($db->fetchAll("SELECT p.club_season_id, AVG(p.total_points) a FROM fantasy_club_gameweek_points p JOIN fantasy_gameweeks g ON g.id = p.gameweek_id WHERE g.sequence >= ? GROUP BY p.club_season_id", [$half]) as $r) {
            $second[$strategy[(int) $r['club_season_id']] ?? '?'][] = (float) $r['a'];
        }
        $random = max(1.0, $strategies[ManagerStrategy::RANDOM]['points'] ?? 1.0);
        $top5 = (int) $db->fetch('SELECT SUM(price) s FROM (SELECT price FROM fantasy_player_prices WHERE season_id = ? ORDER BY price DESC LIMIT 5) x', [$sid])['s'];
        $start = (int) $db->fetch('SELECT starting_budget b FROM fantasy_seasons WHERE id = ?', [$sid])['b'];

        return [
            'label' => $run['dataset']['label'], 'rounds' => count($run['gameweeks']), 'played_rounds' => count($played), 'managers' => count($strategy),
            'positions' => $positions, 'pool' => $pool, 'strategies' => $strategies, 'tiers' => $tiers, 'chips' => self::chips($db), 'counters' => $run['counters'],
            'price_index' => array_map('floatval', $index), 'premium' => $spec, 'identical_lineups' => $mean($same), 'expensive_picks' => (float) $cheap['e'],
            'checks' => [
                'captain_share' => $team > 0 ? 100 * $positions['CAPTAIN']['points'] / $team : 0.0, 'specialist_spread' => $spec !== [] && min($spec) > 0 ? max($spec) / min($spec) : 99.0,
                'best_five_cost' => $top5 / $start, 'skill_effect' => 100 * (($strategies[ManagerStrategy::BEST_BUDGET]['points'] ?? $random) / $random - 1), 'top_owned' => $mean($top), 'overlap' => $mean($overlap), 'cheap_picks' => (float) $cheap['c'],
                'strategy_gap' => count($gap) > 1 ? 100 * ($gap[0] / $gap[1] - 1) : 0.0, 'price_drift' => 100 * ((float) $drift['now'] / (float) $drift['start'] - 1), 'newcomer' => 100 * $mean($second[ManagerStrategy::LATE_ENTRY] ?? []) / max(1.0, $mean($second[ManagerStrategy::BEST_BUDGET] ?? [])), 'invalid' => (float) $invalid,
            ],
        ];
    }

    /** Body navíc, které by karta přinesla každé uzamčené sestavě. @return array<string, array{mean: float, p90: float, max: float}> */
    private static function chips(Database $db): array
    {
        $gain = [];
        $effects = [];
        foreach ($db->fetchAll("SELECT code, effect_json FROM fantasy_chips WHERE game_mode <> 'CLASSIC'") as $c) {
            $effects[(string) $c['code']] = (array) json_decode((string) $c['effect_json'], true);
        }
        $teams = [];
        foreach ($db->fetchAll("SELECT l.id, lp.position_id, lp.breakdown_json FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE l.is_valid = 1 AND l.status = 'SCORED'") as $r) {
            $teams[(int) $r['id']][(string) Positions::code($r['position_id'])] = (array) json_decode((string) $r['breakdown_json'], true);
        }
        foreach ($teams as $team) {
            $sum = array_sum(array_map(static fn (array $b): float => ($b['position_points'] ?? 0) * ($b['tournament_multiplier'] ?? 1), $team));
            foreach ($effects as $code => $e) {
                $x = match ($e['type'] ?? '') {
                    'captain_factor' => ($team['CAPTAIN']['base'] ?? 0) * ($e['factor'] - 2) * ($team['CAPTAIN']['tournament_multiplier'] ?? 1),
                    'team_positive_factor' => max(0.0, $sum) * ($e['factor'] - 1),
                    'position_events' => array_sum(array_intersect_key($team[$e['position']]['events'] ?? [], array_flip($e['events']))) * $e['extra'] * ($team[$e['position']]['tournament_multiplier'] ?? 1),
                    default => null,
                };
                if ($x !== null) {
                    $gain[$code][] = (float) $x;
                }
            }
        }

        return array_map(static function (array $v): array {
            sort($v);

            return ['mean' => array_sum($v) / count($v), 'p90' => $v[(int) floor(0.9 * (count($v) - 1))], 'max' => max($v)];
        }, $gain);
    }

    /** Průměr číselných metrik víc běhů. @param list<array<string, mixed>> $runs @return array<string, mixed> */
    public static function average(array $runs): array
    {
        $walk = static function (array $values) use (&$walk): mixed {
            $first = $values[0];
            if (is_array($first)) {
                $out = [];
                foreach (array_keys(array_replace(...$values)) as $k) {
                    $out[$k] = $walk(array_values(array_map(static fn (array $v): mixed => $v[$k], array_filter($values, static fn (array $v): bool => array_key_exists($k, $v)))));
                }

                return $out;
            }

            return is_numeric($first) ? array_sum($values) / count($values) : $first;
        };

        return ['label' => count($runs) > 1 ? $runs[0]['label'] . ' a další semínka' : $runs[0]['label'], 'seeds' => count($runs)] + $walk($runs);
    }

    /** @param array<string, mixed> $m */
    public static function markdown(array $m): string
    {
        $n = static fn (float $v, int $d = 1): string => number_format($v, $d, ',', ' ');
        $o = "# Tactical Five – simulace sezóny\n\nData: {$m['label']}. Semínek: {$m['seeds']}, odehraných kol {$n($m['played_rounds'], 0)} z {$n($m['rounds'], 0)}, manažerů {$n($m['managers'], 0)}.\n\n## Kontroly\n\n| Kontrola | Hodnota | Meze | |\n|---|---:|---|---|\n";
        foreach (self::LIMITS as $k => [$lo, $hi, $text]) {
            $v = $m['checks'][$k];
            $o .= "| $text | {$n($v, 2)} | {$n($lo, 1)} – {$n($hi, 1)} | " . ($v >= $lo && $v <= $hi ? 'OK' : '**mimo**') . " |\n";
        }
        $o .= "\n## Pozice v sestavách\n\n| Pozice | Body/kolo | Základ | Specializace | Průměrná cena | Vhodnost | Tatáž pozice, všichni hráči | Specializace vhodných |\n|---|---:|---:|---:|---:|---:|---:|---:|\n";
        foreach ($m['positions'] as $c => $p) {
            $o .= "| $c | {$n($p['points'])} | {$n($p['base'])} | {$n($p['spec'])} | £{$n($p['price'] / 1e6)}M | {$n($p['fit'], 0)} | {$n($m['pool'][$c]['average'])} | " . (isset($m['premium'][$c]) ? $n($m['premium'][$c]) : '–') . " |\n";
        }
        $o .= "\n## Strategie\n\n| Strategie | Body/kolo | Placených přestupů/kolo | Penalizace/kolo |\n|---|---:|---:|---:|\n";
        $s = $m['strategies'];
        uasort($s, static fn (array $a, array $b): int => $b['points'] <=> $a['points']);
        foreach ($s as $k => $r) {
            $o .= '| ' . ManagerStrategy::TACTICAL_LABELS[$k] . " | {$n($r['points'])} | {$n($r['paid'], 2)} | {$n($r['penalty'])} |\n";
        }
        $o .= "\n## Hodnota hráčů podle ceny\n\n| Cena | Základní body/kolo | Body na £1M | Nejlepší kolo |\n|---|---:|---:|---:|\n";
        foreach ($m['tiers'] as $k => $t) {
            $o .= "| $k | {$n($t['points'])} | {$n($t['per_million'], 2)} | {$n($t['max'], 0)} |\n";
        }
        $o .= "\n## Síla karet (body navíc, kdyby kartu zapnuli všichni v každém kole)\n\n| Karta | Průměr | 90. percentil | Maximum |\n|---|---:|---:|---:|\n";
        foreach ($m['chips'] as $k => $c) {
            $o .= "| $k | {$n($c['mean'])} | {$n($c['p90'])} | {$n($c['max'], 0)} |\n";
        }

        return $o . "\nStejná sestava u nejvíce manažerů: {$n($m['identical_lineups'])} %. Cenový index: průměr {$n($m['price_index']['i'], 2)} (forma {$n($m['price_index']['f'])}, pozice {$n($m['price_index']['p'])}, poptávka {$n($m['price_index']['d'])}, stálost {$n($m['price_index']['a'])}).\n";
    }
}
