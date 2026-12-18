<?php

declare(strict_types=1);

namespace App\Fantasy\Tactical;

use App\Core\Database;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\Text;

/**
 * Přepočet skills, Position Fit, očekávaných bodů a Value Score. Spouští se po vyhodnocení kola, při otevření kola a
 * ručně z administrace. Výstupy jsou doporučení: do bodů ani do pravidel nevstupují.
 *
 * Position Fit (0–100) je relativní vhodnost vůči ostatním hráčům na téže pozici, ne pravděpodobnost výhry.
 * Složky: dovednost pozice 30 %, body na pozici 25 %, specializace 25 %, forma 10 %, stálost 5 %, typ turnaje 5 %;
 * malý vzorek táhne výsledek k 50. Captain se srovnává jen s Captainy, dvojnásobné body ho nezvýhodní.
 */
final class PlayerIntelligence
{
    public const FIT_WEIGHTS = ['skill' => 0.30, 'points' => 0.25, 'specialization' => 0.25, 'form' => 0.10, 'consistency' => 0.05, 'tournament' => 0.05];
    /** Méně než 3 zápasy s daty = žádná vhodnost ani očekávané body. */
    private const MIN_SAMPLE = 3;
    private const RELIABLE_SAMPLE = 8;

    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $rules snímek pravidel (matice position_scoring) @return array{players: int, rated: int} */
    public function update(int $seasonId, ?int $gwId, array $rules): array
    {
        $history = $this->history($rules);
        $skills = SkillEngine::compute($history, $this->rankings());
        $this->storeSkills($skills);
        $profile = $this->profile($history);
        $this->storeFit($seasonId, $this->fit($history, $skills, $profile, $gwId));
        if ($gwId !== null) {
            $this->storeExpected($gwId, $profile, (float) ($rules['tournament_multiplier'] ?? 1.0));
        }

        return ['players' => count($skills), 'rated' => count(array_filter($skills, static fn (array $s): bool => $s['ovr'] !== null))];
    }

    /** Jen očekávané body a Value Score (změna účasti v otevřeném kole). */
    public function refreshExpected(int $gwId): void
    {
        $rules = (array) json_decode((string) ($this->db->fetch('SELECT rules_json FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [$gwId])['rules_json'] ?? '{}'), true);
        if (Positions::active($rules)) {
            $this->storeExpected($gwId, $this->profile($this->history($rules)), (float) ($rules['tournament_multiplier'] ?? 1.0));
        }
    }

    /** @param array<string, mixed> $rules */
    private function history(array $rules): MatchHistory
    {
        return new MatchHistory($this->db, Clock::nowSql(), isset($rules['position_scoring']) ? new PositionScoring((array) $rules['position_scoring']) : PositionScoring::current($this->db));
    }

    /** @return array<int, int> */
    private function rankings(): array
    {
        return array_map('intval', array_column($this->db->fetchAll(
            "SELECT r.player_id, r.position FROM pro_player_rankings r JOIN (SELECT MAX(as_of) d FROM pro_player_rankings WHERE ranking_system = 'pdc_order_of_merit' AND as_of <= ? AND verification_status IN ('VERIFIED', 'PROVISIONAL')) x ON x.d = r.as_of
             WHERE r.ranking_system = 'pdc_order_of_merit'", [substr(Clock::nowSql(), 0, 10)]
        ), 'position', 'player_id'));
    }

    /**
     * Očekávaný výkon na jeden zápas (stažený k průměru všech hráčů podle velikosti vzorku) a počet zápasů v turnaji.
     *
     * @return array<int, array{n: int, per_match: array<string, float>, base: float, matches: float, recent: float, positive: float, by_category: array<string, list<float>>}>
     */
    private function profile(MatchHistory $history): array
    {
        $raw = $all = [];
        $allProgress = [];
        foreach ($history->players as $p => $rows) {
            $progress = MatchHistory::progress($rows);
            $allProgress[] = Stats::mean($progress);
            $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['positions'] !== null));
            if (count($rows) < self::MIN_SAMPLE) {
                continue;
            }
            foreach (Positions::codes() as $c) {
                $v = array_map(static fn (array $r): float => $r['positions'][$c], $rows);
                $raw[$p]['mean'][$c] = 0.7 * Stats::recencyMean(array_slice($v, 0, 20), 0.95) + 0.3 * Stats::mean($v);
                $all[$c][] = $raw[$p]['mean'][$c];
            }
            $base = MatchHistory::column($rows, 'base');
            $byCat = [];
            foreach ($rows as $r) {
                $byCat[$r['category']][] = (float) $r['base'];
            }
            $raw[$p] += ['n' => count($rows), 'base' => 0.7 * Stats::recencyMean(array_slice($base, 0, 20), 0.95) + 0.3 * Stats::mean($base), 'progress' => $progress, 'recent' => Stats::mean(array_slice($base, 0, 8)),
                'positive' => count(array_filter(array_slice($base, 0, 20), static fn (float $x): bool => $x > 5)) / min(20, count($base)), 'by_category' => $byCat];
        }
        $prior = array_map(Stats::mean(...), $all);
        $priorMatches = Stats::mean($allProgress);
        $out = [];
        foreach ($raw as $p => $r) {
            $per = [];
            foreach (Positions::codes() as $c) {
                $per[$c] = ($r['n'] * $r['mean'][$c] + 5 * $prior[$c]) / ($r['n'] + 5);
            }
            $t = count($r['progress']);
            $out[$p] = ['n' => $r['n'], 'per_match' => $per, 'base' => $r['base'], 'matches' => ($t * Stats::recencyMean($r['progress'], 0.95) + 3 * $priorMatches) / ($t + 3),
                'recent' => $r['recent'], 'positive' => $r['positive'], 'by_category' => $r['by_category']];
        }

        return $out;
    }

    /**
     * @param array<int, array<string, mixed>> $skills
     * @param array<int, array<string, mixed>> $profile
     * @return array<int, array<string, array{fit: int, components: array<string, int>}>>
     */
    private function fit(MatchHistory $history, array $skills, array $profile, ?int $gwId): array
    {
        if (count($profile) < SkillEngine::MIN_PLAYERS) {
            return [];
        }
        $pct = static fn (callable $f): array => Stats::percentiles(array_map(static fn (array $r): float => round($f($r), 6), $profile));
        $base = $pct(static fn (array $r): float => $r['base']);
        $form = $pct(static fn (array $r): float => $r['recent']);
        $steady = $pct(static fn (array $r): float => $r['positive']);
        $categories = $gwId === null ? [] : array_column($this->db->fetchAll('SELECT DISTINCT t.category FROM fantasy_gameweek_tournaments gt JOIN pro_tournaments t ON t.id = gt.tournament_id WHERE gt.gameweek_id = ?', [$gwId]), 'category');
        $type = $pct(static function (array $r) use ($categories): float {
            $v = array_merge([], ...array_values(array_intersect_key($r['by_category'], array_flip($categories))));

            // Výkon v tomto typu turnaje proti vlastnímu průměru, málo zápasů = neutrální
            return count($v) * (Stats::mean($v) - $r['base']) / (count($v) + 8);
        });
        $out = [];
        foreach (Positions::codes() as $c) {
            $points = $pct(static fn (array $r): float => $r['per_match'][$c]);
            $spec = $pct(static fn (array $r): float => $r['per_match'][$c] - $r['base']);
            foreach ($profile as $p => $r) {
                $skill = $skills[$p]['skills'][Positions::SKILLS[$c]] ?? null;
                $parts = ['skill' => $skill === null ? $points[$p] : $skill / 99, 'points' => $points[$p],
                    // Captain nemá specializaci na jednu statistiku: rozhoduje celkový základní výkon
                    'specialization' => $c === 'CAPTAIN' ? $base[$p] : $spec[$p], 'form' => $form[$p], 'consistency' => $steady[$p], 'tournament' => $type[$p]];
                $raw = 0.0;
                foreach (self::FIT_WEIGHTS as $k => $w) {
                    $raw += $w * $parts[$k];
                }
                $trust = min(1.0, $r['n'] / 15);
                $out[$p][$c] = ['fit' => (int) round(50 + ($raw * 100 - 50) * $trust), 'components' => array_map(static fn (float $v): int => (int) round($v * 100), $parts) + ['reliability' => (int) round($trust * 100)]];
            }
        }

        return $out;
    }

    /** @param array<int, array<string, mixed>> $skills */
    private function storeSkills(array $skills): void
    {
        $today = substr(Clock::nowSql(), 0, 10);
        $previous = array_column($this->db->fetchAll(
            'SELECT h.player_id, h.ovr FROM fantasy_player_skill_history h JOIN (SELECT player_id, MAX(as_of) d FROM fantasy_player_skill_history WHERE as_of < ? GROUP BY player_id) x ON x.player_id = h.player_id AND x.d = h.as_of', [$today]
        ), 'ovr', 'player_id');
        $rows = $history = [];
        foreach ($skills as $p => $s) {
            $five = array_values($s['skills']);
            $rows[] = [$p, ...$five, $s['ovr'], $previous[$p] ?? null, $s['sample'], $s['ovr'] === null ? 'LIMITED' : 'OK', Text::json($s['inputs']), SkillEngine::VERSION, Clock::nowSql()];
            $history[] = [$p, $today, ...$five, $s['ovr'], $s['sample']];
        }
        $this->upsert('fantasy_player_skills', ['player_id', 'leadership', 'power', 'finishing', 'accuracy', 'winning', 'ovr', 'ovr_previous', 'sample_matches', 'data_status', 'inputs_json', 'algorithm_version', 'computed_at'], $rows);
        $this->upsert('fantasy_player_skill_history', ['player_id', 'as_of', 'leadership', 'power', 'finishing', 'accuracy', 'winning', 'ovr', 'sample_matches'], $history);
    }

    /** @param array<int, array<string, array{fit: int, components: array<string, int>}>> $fit */
    private function storeFit(int $seasonId, array $fit): void
    {
        $now = Clock::nowSql();
        $rows = $history = [];
        foreach ($fit as $p => $positions) {
            $best = null;
            $top = -1;
            foreach ($positions as $c => $f) {
                if ($f['fit'] > $top) {
                    [$top, $best] = [$f['fit'], $c];
                }
            }
            foreach ($positions as $c => $f) {
                $rows[] = [$seasonId, $p, Positions::IDS[$c], $f['fit'], $c === $best ? 1 : 0, Text::json($f['components']), $now];
                $history[] = [$seasonId, $p, Positions::IDS[$c], substr($now, 0, 10), $f['fit']];
            }
        }
        $this->upsert('fantasy_player_position_fit', ['season_id', 'player_id', 'position_id', 'fit', 'is_best', 'components_json', 'computed_at'], $rows);
        $this->upsert('fantasy_player_position_fit_history', ['season_id', 'player_id', 'position_id', 'as_of', 'fit'], $history);
    }

    /**
     * Očekávané body kola = body na zápas × očekávaný počet zápasů × potvrzené turnaje × násobič kola.
     * Value Score = percentil toho, o kolik očekávání převyšuje obvyklou hodnotu hráčů za stejnou cenu na téže pozici.
     *
     * @param array<int, array<string, mixed>> $profile
     */
    private function storeExpected(int $gwId, array $profile, float $T): void
    {
        $now = Clock::nowSql();
        $players = $this->db->fetchAll('SELECT player_id, price, entry_status, events_entered FROM fantasy_gameweek_players WHERE gameweek_id = ?', [$gwId]);
        $expected = [];
        $rows = $values = [];
        foreach ($players as $gp) {
            $p = (int) $gp['player_id'];
            $r = $profile[$p] ?? null;
            $out = in_array($gp['entry_status'], ['WITHDRAWN', 'NOT_QUALIFIED', 'NOT_PARTICIPATING'], true);
            $matches = $out ? 0.0 : ($r === null ? null : $r['matches'] * max(1, (int) $gp['events_entered']));
            foreach (Positions::IDS as $c => $id) {
                $e = $out ? 0.0 : ($r === null ? null : round($r['per_match'][$c] * $matches * $T, 2));
                $expected[$c][$p] = $out ? null : $e;
                $rows[] = [$gwId, $p, $id, $e, $matches === null ? null : round($matches, 2), $r !== null && $r['n'] >= self::RELIABLE_SAMPLE && $gp['entry_status'] === 'CONFIRMED' ? 1 : 0, $r['n'] ?? 0, $now];
            }
        }
        $prices = array_column($players, 'price', 'player_id');
        foreach ($expected as $c => $byPlayer) {
            $known = array_filter($byPlayer, static fn (?float $v): bool => $v !== null);
            $score = [];
            if (count($known) >= SkillEngine::MIN_PLAYERS) {
                $line = Stats::line(array_map(static fn (int $p): array => [(int) $prices[$p] / 1e6, $known[$p]], array_keys($known)));
                $residual = [];
                foreach ($known as $p => $e) {
                    $residual[$p] = round($e - $line['a'] - $line['b'] * (int) $prices[$p] / 1e6, 6);
                }
                $score = Stats::percentiles($residual);
            }
            foreach ($byPlayer as $p => $_) {
                $values[] = [$gwId, $p, Positions::IDS[$c], isset($score[$p]) ? (int) round(99 * $score[$p]) : null, (int) $prices[$p], $now];
            }
        }
        $this->upsert('fantasy_player_expected_points', ['gameweek_id', 'player_id', 'position_id', 'expected_points', 'expected_matches', 'is_reliable', 'sample_matches', 'computed_at'], $rows);
        $this->upsert('fantasy_player_value_scores', ['gameweek_id', 'player_id', 'position_id', 'value_score', 'price', 'computed_at'], $values);
    }

    /** @param list<string> $columns @param list<list<mixed>> $rows */
    private function upsert(string $table, array $columns, array $rows): void
    {
        $set = implode(', ', array_map(static fn (string $c): string => "$c = VALUES($c)", $columns));
        foreach (array_chunk($rows, 200) as $chunk) {
            $this->db->query("INSERT INTO $table (" . implode(', ', $columns) . ') VALUES ' . implode(', ', array_fill(0, count($chunk), '(' . implode(', ', array_fill(0, count($columns), '?')) . ')'))
                . " ON DUPLICATE KEY UPDATE $set", array_merge(...$chunk));
        }
    }
}
