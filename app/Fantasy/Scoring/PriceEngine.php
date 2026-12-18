<?php

declare(strict_types=1);

namespace App\Fantasy\Scoring;

use App\Core\Database;
use App\Fantasy\Automation\JobQueue;
use App\Fantasy\FantasySettings;
use App\Fantasy\Support\Money;
use App\Fantasy\Support\Text;
use App\Fantasy\Tactical\Positions;
use App\Fantasy\Tactical\Stats;

/**
 * Dynamic Player Price Engine v2 (deterministický; GPT ceny neurčuje).
 *
 * price_index = forma·0,40 + fantasy·0,25 + poptávka·0,20 + žebříček·0,10 + aktivita·0,05, každý faktor −100…+100.
 * Každý faktor je středově vyvážený (průměrný hráč kategorie = 0): forma vůči průměru kategorie z ověřených zápasů,
 * fantasy výkon vůči průměru kategorie v kole, vlastnictví vůči průměrnému vlastnictví kategorie, účast = 0.
 * Ceny se tak neposouvají jedním směrem bez výkonu (v1: inflace +30 % za sezónu v simulaci fáze 8).
 * Chybějící údaje = neutrální 0 (nikdy nulový výkon). Malý vzorek = 0. Odlehlé hodnoty ořízne clamp.
 * Změna: |index| < 10 → 0; < 25 → £0,25M; < 50 → £0,5M; < 75 → £0,75M; jinak £1M; mez £3–40M, krok £0,25M.
 *
 * v3 (kola TACTICAL_FIVE): forma·0,30 + výkon na pozici·0,30 + poptávka·0,20 + žebříček·0,10 + stálost a aktivita·0,10.
 * Bez kategorií: forma a výkon se měří proti hráčům za podobnou cenu (PositionPricing), poptávka proti průměrnému vlastnictví.
 *
 * Ceny se mění jen mezi koly (po vyhodnocení); otevřené kolo nakupuje za svůj neměnný snapshot.
 */
final class PriceEngine
{
    /** v2: středově vyvážená fantasy výkonnost a aktivita (fáze 8 – simulace ukázala inflaci +30 % za sezónu). */
    public const VERSION = 'v2';
    public const WEIGHTS = ['form' => 0.40, 'fantasy' => 0.25, 'demand' => 0.20, 'ranking' => 0.10, 'activity' => 0.05];
    public const TACTICAL_VERSION = 'v3';
    public const TACTICAL_WEIGHTS = ['form' => 0.30, 'fantasy' => 0.30, 'demand' => 0.20, 'ranking' => 0.10, 'activity' => 0.10];
    /** Výchozí očekávání formy podle kategorie, jen když kategorie nemá dost hráčů s ověřenými zápasy. */
    private const EXPECTED = [
        'SUPERSTAR' => ['win' => 0.68, 'avg' => 98.0], 'ELITE' => ['win' => 0.60, 'avg' => 95.0], 'CHALLENGER' => ['win' => 0.52, 'avg' => 93.0],
        'CONTENDER' => ['win' => 0.46, 'avg' => 91.0], 'UNDERDOG' => ['win' => 0.40, 'avg' => 89.0],
    ];

    public function __construct(private readonly Database $db, private readonly FantasySettings $settings, private readonly JobQueue $queue)
    {
    }

    /** Změna ceny podle indexu (tabulka zadání). */
    public static function step(float $index): int
    {
        $a = abs($index);
        $change = match (true) {
            $a < 10 => 0, $a < 25 => 250_000, $a < 50 => 500_000, $a < 75 => 750_000, default => 1_000_000,
        };

        return $index < 0 ? -$change : $change;
    }

    private static function clamp(float $v): float
    {
        return max(-100.0, min(100.0, $v));
    }

    /** @return array{players: int, changed: int, skipped: bool, alert: string|null} */
    public function update(int $gameweekId): array
    {
        $gw = $this->db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ?', [$gameweekId]);
        $seasonId = (int) $gw['season_id'];
        // Jednou za kolo bez ohledu na verzi algoritmu (nová verze nesmí kolo přepočítat podruhé)
        if ($this->db->fetch('SELECT 1 FROM fantasy_price_calculations WHERE after_gameweek_id = ? LIMIT 1', [$gameweekId]) !== null) {
            return ['players' => 0, 'changed' => 0, 'skipped' => true, 'alert' => null];
        }
        $end = (string) ($gw['ends_at'] ?? date('Y-m-d H:i:s'));
        $managers = (int) ($this->db->fetch("SELECT COUNT(*) c FROM fantasy_gameweek_lineups WHERE gameweek_id = ? AND is_valid = 1 AND status <> 'VOID'", [$gameweekId])['c'] ?? 0);
        $minDemand = $this->settings->int('min_managers_for_demand');
        $changed = 0;
        $tactical = $gw['lineup_template'] === Positions::MODE;
        $weights = $tactical ? self::TACTICAL_WEIGHTS : self::WEIGHTS;
        $players = $this->db->fetchAll('SELECT player_id, price, category_code FROM fantasy_player_prices WHERE season_id = ?', [$seasonId]);
        $this->db->transaction(function () use ($players, $gw, $gameweekId, $seasonId, $end, $managers, $minDemand, $tactical, $weights, &$changed): void {
            $catStats = $this->categoryValueStats($gameweekId);
            // Forma: nejdřív surová úspěšnost a průměr všech hráčů, pak očekávání = průměr kategorie z týchž dat
            $raw = [];
            foreach ($players as $pp) {
                $raw[(int) $pp['player_id']] = $this->recentForm((int) $pp['player_id'], $end);
            }
            $expected = $this->expectedByCategory($players, $raw);
            $byPrice = $tactical ? self::expectedByPrice($players, $raw) : null;
            $perf = $tactical ? (new PositionPricing($this->db))->performance($seasonId, (int) $gw['sequence']) : null;
            $avgShare = $tactical ? 5 / max(1, (int) $this->db->fetch("SELECT COUNT(*) c FROM fantasy_gameweek_players WHERE gameweek_id = ? AND entry_status = 'CONFIRMED'", [$gameweekId])['c']) : null;
            $owners = $this->categoryOwnership($gameweekId);
            foreach ($players as $pp) {
                $pid = (int) $pp['player_id'];
                $cat = (string) $pp['category_code'];
                $f = $tactical ? [
                    'form' => $byPrice === null ? 0.0 : $this->form($raw[$pid], $byPrice((int) $pp['price'])),
                    'fantasy' => $perf['position'][$pid] ?? 0.0,
                    'demand' => $managers < $minDemand ? 0.0 : $this->demand($pid, $gameweekId, $managers, $avgShare),
                    'ranking' => $this->ranking($pid, $end),
                    'activity' => self::clamp(($perf['consistency'][$pid] ?? 0.0) + $this->activity($pid, $gameweekId, $seasonId, (int) $gw['sequence'])),
                ] : [
                    'form' => $this->form($raw[$pid], $expected[$cat] ?? self::EXPECTED[$cat] ?? self::EXPECTED['UNDERDOG']),
                    'fantasy' => $this->fantasy($pid, $cat, (int) $pp['price'], $seasonId, $catStats),
                    'demand' => $managers < $minDemand ? 0.0 : $this->demand($pid, $gameweekId, $managers, $owners[$cat] ?? 0.2),
                    'ranking' => $this->ranking($pid, $end),
                    'activity' => $this->activity($pid, $gameweekId, $seasonId, (int) $gw['sequence']),
                ];
                $index = round(array_sum(array_map(static fn (string $k): float => $f[$k] * $weights[$k], array_keys($weights))), 2);
                $old = (int) $pp['price'];
                $new = Money::clampPrice($old + self::step($index));
                $reason = $new === $old ? 'Beze změny' : sprintf($tactical ? 'Index %+.1f (forma %+.0f, pozice ' . strtolower($perf['best'][$pid] ?? '–') . ' %+.0f, poptávka %+.0f, žebříček %+.0f, stálost %+.0f)' : 'Index %+.1f (forma %+.0f, fantasy %+.0f, poptávka %+.0f, žebříček %+.0f, aktivita %+.0f)', $index, $f['form'], $f['fantasy'], $f['demand'], $f['ranking'], $f['activity']);
                $calcId = $this->db->insert('fantasy_price_calculations', [
                    'season_id' => $seasonId, 'player_id' => $pid, 'after_gameweek_id' => $gameweekId, 'algorithm_version' => $tactical ? self::TACTICAL_VERSION : self::VERSION,
                    'form_score' => round($f['form'], 2), 'fantasy_score' => round($f['fantasy'], 2), 'demand_score' => round($f['demand'], 2),
                    'ranking_score' => round($f['ranking'], 2), 'activity_score' => round($f['activity'], 2), 'price_index' => $index,
                    'old_price' => $old, 'new_price' => $new, 'inputs_json' => Text::json(['managers' => $managers, 'weights' => $weights] + ($tactical ? ['best_position' => $perf['best'][$pid] ?? null] : [])), 'reason' => mb_substr($reason, 0, 255),
                    'status' => $new === $old ? 'SKIPPED' : 'APPLIED',
                ]);
                if ($new !== $old) {
                    $changed++;
                    $this->db->query('UPDATE fantasy_player_prices SET price = ?, updated_after_gameweek_id = ? WHERE season_id = ? AND player_id = ?', [$new, $gameweekId, $seasonId, $pid]);
                    $this->db->insert('fantasy_player_price_history', ['season_id' => $seasonId, 'player_id' => $pid, 'gameweek_id' => $gameweekId, 'old_price' => $old, 'new_price' => $new,
                        'change_amount' => $new - $old, 'kind' => 'ENGINE', 'calculation_id' => $calcId, 'reason' => mb_substr($reason, 0, 255)]);
                }
            }
        });

        return ['players' => count($players), 'changed' => $changed, 'skipped' => false, 'alert' => $this->equilibrium($seasonId, $tactical)];
    }

    /**
     * Surová forma: posledních 10 ověřených odehraných zápasů, novější váží víc. Méně než 3 zápasy = null (neutrální).
     *
     * @return array{win: float, avg: float|null}|null
     */
    private function recentForm(int $pid, string $end): ?array
    {
        $rows = $this->db->fetchAll(
            "SELECT m.winner, IF(m.player_a_id = ?, 'PLAYER_A', 'PLAYER_B') side, s.average FROM pro_matches m
             LEFT JOIN pro_match_statistics s ON s.match_id = m.id AND s.player_id = ?
             WHERE (m.player_a_id = ? OR m.player_b_id = ?) AND m.status = 'FINISHED' AND m.result_type = 'PLAYED' AND m.verification_status = 'VERIFIED'
               AND COALESCE(m.finished_at, m.updated_at) <= ? ORDER BY COALESCE(m.finished_at, m.scheduled_at, m.updated_at) DESC, m.id DESC LIMIT 10",
            [$pid, $pid, $pid, $pid, $end]
        );
        if (count($rows) < 3) {
            return null;
        }
        $w = $wins = 0.0;
        $avgW = $avgSum = 0.0;
        foreach ($rows as $i => $r) {
            $weight = 10 - $i;
            $w += $weight;
            $wins += $weight * ($r['winner'] === $r['side'] ? 1 : 0);
            if ($r['average'] !== null) {
                $avgW += $weight;
                $avgSum += $weight * (float) $r['average'];
            }
        }

        return ['win' => $wins / $w, 'avg' => $avgW >= $w * 0.5 ? $avgSum / $avgW : null];
    }

    /**
     * Očekávání kategorie = průměr surové formy jejích hráčů (aspoň 5 hráčů s daty, jinak výchozí tabulka).
     * Pevná tabulka v1 se nemusela shodovat se skutečností a celé kategorie pak systematicky zdražovaly.
     *
     * @param list<array<string, mixed>> $players
     * @param array<int, array{win: float, avg: float|null}|null> $raw
     * @return array<string, array{win: float, avg: float}>
     */
    private function expectedByCategory(array $players, array $raw): array
    {
        $by = [];
        foreach ($players as $pp) {
            $r = $raw[(int) $pp['player_id']] ?? null;
            if ($r !== null) {
                $by[(string) $pp['category_code']][] = $r;
            }
        }
        $out = [];
        foreach ($by as $cat => $rows) {
            if (count($rows) < 5) {
                continue;
            }
            $avgs = array_values(array_filter(array_column($rows, 'avg'), static fn ($a): bool => $a !== null));
            $out[$cat] = [
                'win' => array_sum(array_column($rows, 'win')) / count($rows),
                'avg' => count($avgs) >= 5 ? array_sum($avgs) / count($avgs) : (self::EXPECTED[$cat] ?? self::EXPECTED['UNDERDOG'])['avg'],
            ];
        }

        return $out;
    }

    /**
     * Obvyklá úspěšnost a průměr hráčů podle ceny (přímka přes všechny hráče s daty, aspoň 8).
     *
     * @param list<array<string, mixed>> $players
     * @param array<int, array{win: float, avg: float|null}|null> $raw
     * @return (callable(int): array{win: float, avg: float})|null
     */
    private static function expectedByPrice(array $players, array $raw): ?callable
    {
        $win = $avg = [];
        foreach ($players as $pp) {
            $r = $raw[(int) $pp['player_id']] ?? null;
            if ($r !== null) {
                $win[] = [(int) $pp['price'] / 1e6, $r['win']];
                if ($r['avg'] !== null) {
                    $avg[] = [(int) $pp['price'] / 1e6, $r['avg']];
                }
            }
        }
        if (count($win) < 8) {
            return null;
        }
        $w = Stats::line($win);
        $a = count($avg) < 8 ? ['a' => 92.0, 'b' => 0.0] : Stats::line($avg);

        return static fn (int $price): array => ['win' => $w['a'] + $w['b'] * $price / 1e6, 'avg' => $a['a'] + $a['b'] * $price / 1e6];
    }

    /**
     * Forma vůči očekávání kategorie: výhry a průměr. Bez dat = 0.
     *
     * @param array{win: float, avg: float|null}|null $raw
     * @param array{win: float, avg: float} $exp
     */
    private function form(?array $raw, array $exp): float
    {
        if ($raw === null) {
            return 0.0;
        }
        $winScore = self::clamp(($raw['win'] - $exp['win']) * 200);
        if ($raw['avg'] === null) {
            return $winScore;
        }

        return self::clamp(($winScore + self::clamp(($raw['avg'] - $exp['avg']) * 10)) / 2);
    }

    /**
     * Fantasy výkonnost: body za £1M z posledních 5 kol (bez kapitánů a bonusů) vůči PRŮMĚRU kategorie v kole,
     * ve směrodatných odchylkách (z·50, symetricky ±100). Min. 2 kola.
     * v1 srovnávala s mediánem a měla dolní mez −50 (nula bodů) proti horní +100 → ceny systematicky rostly.
     *
     * @param array<string, array{mean: float, sd: float}> $stats
     */
    private function fantasy(int $pid, string $cat, int $price, int $seasonId, array $stats): float
    {
        $rows = $this->db->fetchAll(
            "SELECT pg.normalized_points FROM fantasy_player_gameweek_points pg JOIN fantasy_gameweeks g ON g.id = pg.gameweek_id
             WHERE pg.player_id = ? AND g.season_id = ? AND g.competition = 'MAIN' AND pg.data_status = 'VERIFIED' AND pg.matches_played > 0 ORDER BY g.sequence DESC LIMIT 5", [$pid, $seasonId]
        );
        if (count($rows) < 2 || !isset($stats[$cat])) {
            return 0.0;
        }
        $ppm = array_sum(array_map(static fn (array $r): float => (float) $r['normalized_points'], $rows)) / count($rows) / max(1.0, $price / Money::MILLION);
        ['mean' => $mean, 'sd' => $sd] = $stats[$cat];

        return self::clamp(($ppm - $mean) / max($sd, 0.1) * 50);
    }

    /** @return array<string, array{mean: float, sd: float}> průměr a směrodatná odchylka bodů za £1M v kole podle kategorie */
    private function categoryValueStats(int $gameweekId): array
    {
        $by = [];
        foreach ($this->db->fetchAll(
            "SELECT gp.category_code, pg.normalized_points, gp.price FROM fantasy_player_gameweek_points pg
             JOIN fantasy_gameweek_players gp ON gp.gameweek_id = pg.gameweek_id AND gp.player_id = pg.player_id
             WHERE pg.gameweek_id = ? AND pg.matches_played > 0", [$gameweekId]
        ) as $r) {
            $by[(string) $r['category_code']][] = (float) $r['normalized_points'] / max(1.0, (int) $r['price'] / Money::MILLION);
        }
        $out = [];
        foreach ($by as $c => $v) {
            $n = count($v);
            $mean = array_sum($v) / $n;
            $out[$c] = ['mean' => $mean, 'sd' => sqrt(array_sum(array_map(static fn (float $x): float => ($x - $mean) ** 2, $v)) / $n)];
        }

        return $out;
    }

    /**
     * Poptávka: čisté potvrzené nákupy − prodeje v kole vůči počtu platných sestav (manipulace = jen potvrzené přestupy aktivních klubů)
     * a vlastnictví vůči PRŮMĚRNÉMU vlastnictví v kategorii (v1 měla pevný střed 20 %, takže většina hráčů zlevňovala).
     */
    private function demand(int $pid, int $gameweekId, int $managers, float $avgShare): float
    {
        $r = $this->db->fetch(
            "SELECT SUM(t.bought_player_id = ?) b, SUM(t.sold_player_id = ?) s FROM fantasy_transfers t JOIN fantasy_club_seasons cs ON cs.id = t.club_season_id
             WHERE t.gameweek_id = ? AND t.status = 'CONFIRMED' AND t.kind IN ('FREE', 'PAID', 'MANDATORY') AND cs.status = 'ACTIVE'", [$pid, $pid, $gameweekId]
        );
        $owned = (int) ($this->db->fetch("SELECT COUNT(*) c FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE l.gameweek_id = ? AND l.is_valid = 1 AND lp.player_id = ?", [$gameweekId, $pid])['c'] ?? 0);
        $net = (int) ($r['b'] ?? 0) - (int) ($r['s'] ?? 0);

        return self::clamp($net / $managers * 500 + ($owned / $managers - $avgShare) * 50);
    }

    /** @return array<string, float> průměrné vlastnictví hráče kategorie v platných sestavách kola */
    private function categoryOwnership(int $gameweekId): array
    {
        $out = [];
        $valid = (int) ($this->db->fetch('SELECT COUNT(*) c FROM fantasy_gameweek_lineups WHERE gameweek_id = ? AND is_valid = 1', [$gameweekId])['c'] ?? 0);
        if ($valid === 0) {
            return $out;
        }
        foreach ($this->db->fetchAll(
            "SELECT gp.category_code, COUNT(DISTINCT gp.player_id) players, COUNT(lp.id) picks FROM fantasy_gameweek_players gp
             LEFT JOIN fantasy_gameweek_lineup_players lp ON lp.player_id = gp.player_id AND lp.lineup_id IN (SELECT id FROM fantasy_gameweek_lineups WHERE gameweek_id = ? AND is_valid = 1)
             WHERE gp.gameweek_id = ? GROUP BY gp.category_code", [$gameweekId, $gameweekId]
        ) as $r) {
            $out[(string) $r['category_code']] = (int) $r['players'] > 0 ? (int) $r['picks'] / (int) $r['players'] / $valid : 0.0;
        }

        return $out;
    }

    /** Žebříček: změna pozice v ověřeném Order of Merit mezi dvěma posledními snímky (chybí = 0). */
    private function ranking(int $pid, string $end): float
    {
        $rows = $this->db->fetchAll(
            "SELECT position FROM pro_player_rankings WHERE player_id = ? AND ranking_system = 'pdc_order_of_merit' AND as_of <= ? AND verification_status IN ('VERIFIED', 'PROVISIONAL') ORDER BY as_of DESC LIMIT 2",
            [$pid, substr($end, 0, 10)]
        );
        if (count($rows) < 2) {
            return 0.0;
        }

        return self::clamp(((int) $rows[1]['position'] - (int) $rows[0]['position']) / max(1, (int) $rows[1]['position']) * 200);
    }

    /**
     * Aktivita: hrál = 0 (běžný stav, v1 dávala +20 každému a ceny tím táhla nahoru);
     * odhlásil se ze dvou kol po sobě = −50; jednorázová absence = 0.
     */
    private function activity(int $pid, int $gameweekId, int $seasonId, int $sequence): float
    {
        $now = $this->db->fetch('SELECT entry_status, events_entered FROM fantasy_gameweek_players WHERE gameweek_id = ? AND player_id = ?', [$gameweekId, $pid]);
        if ($now === null) {
            return 0.0;
        }
        if ((int) $now['events_entered'] > 0) {
            return 0.0;
        }
        $prev = $this->db->fetch(
            "SELECT gp.entry_status FROM fantasy_gameweek_players gp JOIN fantasy_gameweeks g ON g.id = gp.gameweek_id WHERE g.season_id = ? AND g.competition = 'MAIN' AND g.sequence < ? AND gp.player_id = ? ORDER BY g.sequence DESC LIMIT 1",
            [$seasonId, $sequence, $pid]
        );

        return $now['entry_status'] === 'WITHDRAWN' && ($prev['entry_status'] ?? null) === 'WITHDRAWN' ? -50.0 : 0.0;
    }

    /** Rovnováha: nejlevnější platný tým musí stát pod kapitálem nováčka; jinak upozornění adminovi. */
    private function equilibrium(int $seasonId, bool $tactical = false): ?string
    {
        $season = $this->db->fetch('SELECT newcomer_budget_min, starting_budget FROM fantasy_seasons WHERE id = ?', [$seasonId]);
        $cheapest = 0;
        foreach ($this->db->fetchAll('SELECT category_code, MIN(price) p FROM fantasy_player_prices WHERE season_id = ? GROUP BY category_code', [$seasonId]) as $r) {
            $cheapest += (int) $r['p'];
        }
        $max = 0;
        foreach ($this->db->fetchAll('SELECT category_code, MAX(price) p FROM fantasy_player_prices WHERE season_id = ? GROUP BY category_code', [$seasonId]) as $r) {
            $max += (int) $r['p'];
        }
        if ($tactical) {
            // Tactical Five: kterýchkoli pět hráčů
            $sum = fn (string $dir): int => (int) $this->db->fetch("SELECT COALESCE(SUM(price), 0) s FROM (SELECT price FROM fantasy_player_prices WHERE season_id = ? ORDER BY price $dir LIMIT 5) x", [$seasonId])['s'];
            [$cheapest, $max] = [$sum('ASC'), $sum('DESC')];
        }
        $msg = null;
        if ($cheapest > (int) $season['starting_budget']) {
            $msg = 'Nejlevnější platný tým (' . Money::format($cheapest) . ') je dražší než počáteční kapitál.';
        } elseif ($max <= (int) $season['starting_budget']) {
            $msg = 'Nejdražší tým (' . Money::format($max) . ') se vejde do počátečního kapitálu – rozpočet nic nerozhoduje (R1).';
        }
        if ($msg !== null) {
            $this->queue->alert('WARN', 'PRICE_EQUILIBRIUM', $msg . ' Zkontroluj ceny před otevřením dalšího kola.', 'equilibrium:' . $seasonId . ':' . date('Y-m-d'));
        }

        return $msg;
    }
}
