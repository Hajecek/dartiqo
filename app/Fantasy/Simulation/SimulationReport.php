<?php

declare(strict_types=1);

namespace App\Fantasy\Simulation;

use App\Core\Database;

/**
 * Vyhodnocení simulace: metriky ze zadání (rozpočty, inflace, zisky, výhoda nejlepších a nováčků, strategie,
 * povinné přestupy, dostupnost sestav, rotace, kategorie, role, karty, Major, statistiky), kontroly vyváženosti
 * s počátečními prahy a doporučení úprav s vysvětlením dopadu. Prahy jsou výchozí návrh, ne nevratné konstanty.
 */
final class SimulationReport
{
    /** Počáteční prahy kontrol (lze upravit po další simulaci). */
    public const THRESHOLDS = [
        'dominant_strategy_gap_pct' => 10.0,   // nejlepší strategie vs. druhá
        'capital_p90_to_median' => 1.20,       // rozevření kapitálu na konci sezóny
        'underdog_to_superstar_slot' => 1.00,  // průměrné body slotu Underdog / slotu Superstar
        'mandatory_per_club_round' => 1.0,     // povinných výměn na klub a kolo
        'chip_extra_pct' => 25.0,              // průměrný přínos karty v % bodů kola
        'major_share_ratio' => 2.0,            // podíl bodů z Majorů / podíl Major kol
        'price_inflation_pct' => 10.0,         // průměrná změna cen za sezónu
        'newcomer_capital_low' => 0.90,        // kapitál nováčka / medián existujících
        'newcomer_capital_high' => 1.10,
        'invalid_lineups_pct' => 2.0,          // neplatné sestavy aktivních manažerů
    ];

    // ───────────────────────── Sběr metrik (hned po běhu, nad simulační DB) ─────────────────────────

    /** @param array<string, mixed> $run výstup SeasonSimulator::run @return array<string, mixed> */
    public static function collect(Database $db, array $run): array
    {
        $sid = (int) $run['season_id'];
        $strategyOf = [];
        foreach ($run['managers'] as $m) {
            if ($m['club_season_id'] !== null) {
                $strategyOf[(int) $m['club_season_id']] = $m['strategy'];
            }
        }
        $gws = $run['gameweeks'];
        $last = end($run['snapshots']) ?: [];
        $first = $run['snapshots'][0] ?? [];
        $season = $db->fetch('SELECT * FROM fantasy_seasons WHERE id = ?', [$sid]);
        $start = (int) $season['starting_budget'];

        // Body klubů za sezónu
        $points = [];
        foreach ($db->fetchAll("SELECT p.club_season_id, SUM(p.total_points) t, COUNT(*) n FROM fantasy_club_gameweek_points p JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id
            WHERE p.status = 'FINAL' GROUP BY p.club_season_id") as $r) {
            $points[(int) $r['club_season_id']] = ['total' => (float) $r['t'], 'rounds' => (int) $r['n']];
        }
        $profit = array_map('intval', array_column($db->fetchAll('SELECT club_season_id, SUM(COALESCE(realized_profit, 0)) s FROM fantasy_transfers GROUP BY club_season_id'), 's', 'club_season_id'));
        $kinds = [];
        foreach ($db->fetchAll('SELECT club_season_id, kind, COUNT(*) c FROM fantasy_transfers GROUP BY club_season_id, kind') as $r) {
            $kinds[(int) $r['club_season_id']][(string) $r['kind']] = (int) $r['c'];
        }
        $rewards = array_map('intval', array_column($db->fetchAll("SELECT club_season_id, SUM(amount) s FROM fantasy_wallet_transactions WHERE kind IN ('REWARD', 'REWARD_CORRECTION') GROUP BY club_season_id"), 's', 'club_season_id'));

        // Strategie
        $strategies = [];
        $all = [];
        foreach ($strategyOf as $cs => $kind) {
            $p = $points[$cs] ?? ['total' => 0.0, 'rounds' => 0];
            $all[$cs] = $p['total'];
            $strategies[$kind]['clubs'][] = [
                'points' => $p['total'], 'per_round' => $p['rounds'] > 0 ? $p['total'] / $p['rounds'] : 0.0, 'rounds' => $p['rounds'],
                'available' => $last[$cs]['available'] ?? 0, 'profit' => $profit[$cs] ?? 0, 'rewards' => $rewards[$cs] ?? 0,
                'paid' => $kinds[$cs]['PAID'] ?? 0, 'mandatory' => $kinds[$cs]['MANDATORY'] ?? 0, 'free' => $kinds[$cs]['FREE'] ?? 0,
            ];
        }
        arsort($all);
        $topN = max(1, (int) ceil(count($all) * 0.1));
        $topSet = array_slice(array_keys($all), 0, $topN);
        $byStrategy = [];
        foreach ($strategies as $kind => $s) {
            $c = $s['clubs'];
            $byStrategy[$kind] = [
                'label' => ManagerStrategy::LABELS[$kind], 'managers' => count($c),
                'points' => self::mean(array_column($c, 'points')), 'points_per_round' => self::mean(array_column($c, 'per_round')),
                'available' => self::mean(array_column($c, 'available')), 'profit' => self::mean(array_column($c, 'profit')), 'rewards' => self::mean(array_column($c, 'rewards')),
                'paid_transfers' => self::mean(array_column($c, 'paid')), 'mandatory_transfers' => self::mean(array_column($c, 'mandatory')), 'free_transfers' => self::mean(array_column($c, 'free')),
                'in_top10' => count(array_filter(array_keys($strategyOf), static fn (int $cs): bool => $strategyOf[$cs] === $kind && in_array($cs, $topSet, true))),
            ];
        }

        // Rozpočty a kapitál
        $finals = array_values(array_map(static fn (array $s): int => $s['available'], $last));
        sort($finals);
        $existing = array_filter($last, static fn (int $cs): bool => ($strategyOf[$cs] ?? '') !== ManagerStrategy::LATE_ENTRY, ARRAY_FILTER_USE_KEY);
        $exVals = array_values(array_map(static fn (array $s): int => $s['available'], $existing));
        sort($exVals);
        $capital = [
            'start' => $start, 'min' => $finals[0] ?? 0, 'p10' => self::pct($finals, 10), 'median' => self::pct($finals, 50), 'p90' => self::pct($finals, 90), 'max' => end($finals) ?: 0,
            'p90_to_median' => self::pct($exVals, 50) > 0 ? round(self::pct($exVals, 90) / self::pct($exVals, 50), 3) : null,
            'max_growth_pct' => $start > 0 ? round(((end($finals) ?: 0) / $start - 1) * 100, 1) : null,
            'gini' => self::gini($exVals),
            'by_round' => array_map(static function (array $snap) use ($strategyOf): array {
                $v = array_values(array_map(static fn (array $s): int => $s['available'], array_filter($snap, static fn (int $cs): bool => ($strategyOf[$cs] ?? '') !== ManagerStrategy::LATE_ENTRY, ARRAY_FILTER_USE_KEY)));
                sort($v);

                return ['median' => self::pct($v, 50), 'p90' => self::pct($v, 90), 'max' => end($v) ?: 0];
            }, $run['snapshots']),
            'avg_squad_market' => self::mean(array_map(static fn (array $snap): float => self::mean(array_column($snap, 'market')), $run['snapshots'])),
        ];

        // Ceny
        $initial = [];
        foreach ($db->fetchAll("SELECT h.player_id, h.new_price, pp.category_code FROM fantasy_player_price_history h JOIN fantasy_player_prices pp ON pp.player_id = h.player_id AND pp.season_id = h.season_id WHERE h.kind = 'INITIAL' AND h.season_id = ?", [$sid]) as $r) {
            $initial[(string) $r['category_code']][] = (int) $r['new_price'];
        }
        $now = [];
        foreach ($db->fetchAll('SELECT category_code, price FROM fantasy_player_prices WHERE season_id = ?', [$sid]) as $r) {
            $now[(string) $r['category_code']][] = (int) $r['price'];
        }
        $priceCats = [];
        $mostExpensive = $cheapest = 0;
        foreach ($initial as $c => $list) {
            $priceCats[$c] = ['start_avg' => self::mean($list), 'end_avg' => self::mean($now[$c] ?? []), 'start_max' => max($list), 'start_min' => min($list)];
            $mostExpensive += max($list);
            $cheapest += min($list);
        }
        $startCap = array_sum(array_map('array_sum', $initial));
        $endCap = array_sum(array_map('array_sum', $now));
        $changes = $db->fetch("SELECT COUNT(*) n, SUM(change_amount > 0) up, SUM(change_amount < 0) down FROM fantasy_player_price_history WHERE kind = 'ENGINE' AND season_id = ?", [$sid]);
        $prices = ['inflation_pct' => $startCap > 0 ? round(($endCap / $startCap - 1) * 100, 2) : null, 'categories' => $priceCats,
            'most_expensive_team' => $mostExpensive, 'cheapest_team' => $cheapest, 'changes' => (int) $changes['n'], 'up' => (int) $changes['up'], 'down' => (int) $changes['down']];

        // Nováčci
        $late = array_keys(array_filter($strategyOf, static fn (string $k): bool => $k === ManagerStrategy::LATE_ENTRY));
        $newcomer = null;
        if ($late !== []) {
            $joinRound = (int) ($run['managers'][array_search(ManagerStrategy::LATE_ENTRY, array_column($run['managers'], 'strategy'), true)]['joined_at'] ?? 1);
            $capitalIn = self::mean(array_map(static fn (int $cs): int => (int) ($db->fetch("SELECT amount FROM fantasy_wallet_transactions WHERE club_season_id = ? AND kind = 'STARTING_CAPITAL'", [$cs])['amount'] ?? 0), $late));
            $before = $run['snapshots'][$joinRound - 2] ?? [];
            $exBefore = array_values(array_map(static fn (array $s): int => $s['available'], array_filter($before, static fn (int $cs): bool => ($strategyOf[$cs] ?? '') !== ManagerStrategy::LATE_ENTRY, ARRAY_FILTER_USE_KEY)));
            sort($exBefore);
            $after = array_slice($run['snapshots'], $joinRound - 1);
            $perRound = static function (array $ids) use ($after): float {
                $v = [];
                foreach ($after as $snap) {
                    foreach ($ids as $cs) {
                        if (($snap[$cs]['points'] ?? null) !== null) {
                            $v[] = $snap[$cs]['points'];
                        }
                    }
                }

                return self::mean($v);
            };
            $others = array_values(array_diff(array_keys($strategyOf), $late, array_keys(array_filter($strategyOf, static fn (string $k): bool => in_array($k, [ManagerStrategy::SKIPPER, ManagerStrategy::RANDOM], true)))));
            $newcomer = ['join_round' => $joinRound, 'capital' => $capitalIn, 'existing_median' => self::pct($exBefore, 50),
                'capital_ratio' => self::pct($exBefore, 50) > 0 ? round($capitalIn / self::pct($exBefore, 50), 3) : null,
                'points_per_round' => round($perRound($late), 2), 'others_points_per_round' => round($perRound($others), 2)];
        }

        // Povinné přestupy, dostupnost sestav, rotace
        $clubRounds = (int) ($db->fetch("SELECT COUNT(*) c FROM fantasy_gameweek_lineups WHERE status <> 'VOID'")['c'] ?? 0);
        $rights = array_map('intval', array_column($db->fetchAll('SELECT reason, COUNT(*) c FROM fantasy_mandatory_transfer_rights GROUP BY reason'), 'c', 'reason'));
        $rightStatus = array_map('intval', array_column($db->fetchAll('SELECT status, COUNT(*) c FROM fantasy_mandatory_transfer_rights GROUP BY status'), 'c', 'status'));
        $invalid = $db->fetch("SELECT COUNT(*) n, SUM(l.is_valid = 0) bad FROM fantasy_gameweek_lineups l WHERE l.status <> 'VOID'");
        $skipIds = array_keys(array_filter($strategyOf, static fn (string $k): bool => $k === ManagerStrategy::SKIPPER));
        $activeInvalid = $db->fetch('SELECT COUNT(*) n, SUM(is_valid = 0) bad FROM fantasy_gameweek_lineups WHERE status <> \'VOID\'' . ($skipIds === [] ? '' : ' AND club_season_id NOT IN (' . implode(',', $skipIds) . ')'));
        $reasons = [];
        foreach ($db->fetchAll("SELECT invalid_reason, COUNT(*) c FROM fantasy_gameweek_lineups WHERE is_valid = 0 GROUP BY invalid_reason ORDER BY c DESC LIMIT 5") as $r) {
            $reasons[(string) $r['invalid_reason']] = (int) $r['c'];
        }
        $distinct = $db->fetch('SELECT AVG(n) a FROM (SELECT club_id, COUNT(DISTINCT player_id) n FROM fantasy_player_usage GROUP BY club_id) x');
        $availability = [
            'lineups' => (int) $invalid['n'], 'invalid' => (int) $invalid['bad'],
            'invalid_pct_active' => (int) $activeInvalid['n'] > 0 ? round((int) $activeInvalid['bad'] / (int) $activeInvalid['n'] * 100, 2) : 0.0,
            'invalid_reasons' => $reasons,
            'rounds_unaffordable' => count(array_filter($gws, static fn (array $g): bool => $g['cheapest_team'] !== null && $g['cheapest_team'] > min((int) $g['budget'], (int) $g['newcomer_capital']))),
            'rounds_not_ready' => count(array_filter($gws, static fn (array $g): bool => !$g['ready'])),
            'not_ready_reasons' => array_values(array_unique(array_merge([], ...array_map(static fn (array $g): array => $g['not_ready_reasons'] ?? [], $gws)))),
            'failed_decisions' => array_sum(array_column($gws, 'failed')),
        ];
        $rotation = [
            'mandatory_rights' => $rights, 'mandatory_status' => $rightStatus,
            'mandatory_per_club_round' => $clubRounds > 0 ? round(array_sum($rights) / $clubRounds, 3) : 0.0,
            'rotation_share_pct' => array_sum($rights) > 0 ? round(($rights['ROTATION_LOCKED'] ?? 0) / array_sum($rights) * 100, 1) : 0.0,
            'distinct_players_per_club' => round((float) ($distinct['a'] ?? 0), 1),
        ];

        // Kategorie (body slotu v sestavách po násobiči, hrubé body hráče, body za £1M)
        $cats = [];
        foreach ($db->fetchAll("SELECT lp.category_code c, AVG(lp.points) slot, AVG(lp.purchase_price) price, COUNT(*) n FROM fantasy_gameweek_lineup_players lp
            JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE l.status = 'SCORED' GROUP BY lp.category_code") as $r) {
            $cats[(string) $r['c']] = ['slot_points' => round((float) $r['slot'], 2), 'avg_price' => (int) round((float) $r['price']), 'picks' => (int) $r['n']];
        }
        foreach ($db->fetchAll("SELECT gp.category_code c, AVG(pg.normalized_points) raw, AVG(gp.price) price, COUNT(*) n, pc.score_multiplier m
            FROM fantasy_player_gameweek_points pg JOIN fantasy_gameweek_players gp ON gp.gameweek_id = pg.gameweek_id AND gp.player_id = pg.player_id
            JOIN fantasy_player_categories pc ON pc.code = gp.category_code WHERE pg.matches_played > 0 GROUP BY gp.category_code, pc.score_multiplier") as $r) {
            $c = (string) $r['c'];
            $cats[$c] = ($cats[$c] ?? []) + ['raw_points' => round((float) $r['raw'], 2), 'multiplier' => (float) $r['m'],
                'fantasy_points' => round((float) $r['raw'] * (float) $r['m'], 2), 'per_million' => round((float) $r['raw'] * (float) $r['m'] / max(0.001, (float) $r['price'] / 1e6), 3),
                'player_rounds' => (int) $r['n']];
        }

        // Role, karty, Major
        $roleBonus = [];
        $totalPlayerPoints = 0.0;
        foreach ($db->fetchAll("SELECT lp.role_code, lp.points, lp.breakdown_json FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE l.status = 'SCORED'") as $r) {
            $totalPlayerPoints += (float) $r['points'];
            if ($r['role_code'] !== null) {
                $b = (array) json_decode((string) $r['breakdown_json'], true);
                $roleBonus[(string) $r['role_code']][] = (float) ($b['role_bonus'] ?? 0) * (float) ($b['category_multiplier'] ?? 1) * (float) ($b['captain_factor'] ?? 1) * (float) ($b['tournament_multiplier'] ?? 1);
            }
        }
        $roles = [];
        foreach ($roleBonus as $code => $list) {
            $roles[$code] = ['uses' => count($list), 'avg_bonus' => round(self::mean($list), 2), 'share_pct' => $totalPlayerPoints > 0 ? round(array_sum($list) / $totalPlayerPoints * 100, 2) : 0.0];
        }
        $avgRound = (float) ($db->fetch("SELECT AVG(total_points) a FROM fantasy_club_gameweek_points WHERE status = 'FINAL'")['a'] ?? 0);
        $chips = [];
        foreach ($db->fetchAll("SELECT l.chip_code, COUNT(*) n, AVG(p.total_points - p.base_points_without_chips) extra FROM fantasy_club_gameweek_points p
            JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id WHERE l.chip_code IS NOT NULL AND p.status = 'FINAL' GROUP BY l.chip_code") as $r) {
            $chips[(string) $r['chip_code']] = ['uses' => (int) $r['n'], 'avg_extra' => round((float) $r['extra'], 2), 'extra_pct' => $avgRound > 0 ? round((float) $r['extra'] / $avgRound * 100, 1) : 0.0];
        }
        $majorIds = array_column(array_filter($gws, static fn (array $g): bool => $g['major'] && ($g['played'] ?? true)), 'id');
        $major = null;
        if ($majorIds !== []) {
            $mp = (float) ($db->fetch('SELECT SUM(total_points) s FROM fantasy_club_gameweek_points WHERE status = \'FINAL\' AND gameweek_id IN (' . implode(',', $majorIds) . ')')['s'] ?? 0);
            $tp = (float) ($db->fetch("SELECT SUM(total_points) s FROM fantasy_club_gameweek_points WHERE status = 'FINAL'")['s'] ?? 0);
            $share = $tp > 0 ? $mp / $tp : 0.0;
            $roundShare = count($majorIds) / max(1, count(array_filter($gws, static fn (array $g): bool => $g['played'] ?? true)));
            $major = ['rounds' => count($majorIds), 'points_share_pct' => round($share * 100, 1), 'round_share_pct' => round($roundShare * 100, 1), 'ratio' => $roundShare > 0 ? round($share / $roundShare, 2) : null];
        }
        $disabled = 0;
        foreach ($db->fetchAll('SELECT gameweek_id, MAX(breakdown_json) b FROM fantasy_player_gameweek_points GROUP BY gameweek_id') as $r) {
            $disabled += ((array) json_decode((string) $r['b'], true))['disabled'] ?? [] ? 1 : 0;
        }

        return [
            'dataset' => $run['dataset'], 'config' => $run['config'], 'seconds' => $run['seconds'], 'rounds' => count($gws),
            'price_factors' => $db->fetch('SELECT AVG(form_score) form, AVG(fantasy_score) fantasy, AVG(demand_score) demand, AVG(ranking_score) ranking, AVG(activity_score) activity, AVG(price_index) idx FROM fantasy_price_calculations') ?? [],
            'managers' => count($strategyOf), 'strategies' => $byStrategy, 'capital' => $capital, 'prices' => $prices, 'newcomer' => $newcomer,
            'availability' => $availability, 'rotation' => $rotation, 'categories' => $cats, 'roles' => $roles, 'chips' => $chips, 'major' => $major,
            'stats' => ['rounds_with_disabled_events' => $disabled], 'counters' => $run['counters'],
            'rewards_skipped' => count(array_filter($gws, static fn (array $g): bool => ($g['rewards']['skipped_reason'] ?? null) !== null)),
        ];
    }

    // ───────────────────────── Kontroly a doporučení ─────────────────────────

    /** @param array<string, mixed> $m @return list<array{code: string, level: string, title: string, detail: string, proposal: string|null}> */
    public static function checks(array $m): array
    {
        $t = self::THRESHOLDS;
        $out = [];
        $add = static function (string $code, string $level, string $title, string $detail, ?string $proposal = null) use (&$out): void {
            $out[] = ['code' => $code, 'level' => $level, 'title' => $title, 'detail' => $detail, 'proposal' => $proposal];
        };
        $cov = $m['dataset']['coverage'];
        if ($m['dataset']['synthetic']) {
            $add('SYNTHETIC_DATA', 'INFO', 'Syntetická data', 'Běh použil smyšlený model výsledků. Ověřuje mechaniku a ekonomiku pravidel; konkrétní čísla nejsou sportovní realita a před veřejnou sezónou je musí potvrdit simulace na ověřených historických datech.');
        } elseif (!$cov['sufficient']) {
            $add('INSUFFICIENT_DATA', 'BLOCKER', 'Málo ověřených historických dat', sprintf('Ověřených kol: %d, zápasů: %d, se statistikami %.1f %%. ', $cov['rounds'], $cov['matches'], $cov['stats_complete_pct']) . implode(' ', $cov['notes']),
                'Doplnit ověřené výsledky minulé sezóny přes datový engine (Administrace › Fantasy › Data) a simulaci zopakovat. Do té doby z výsledků nevyvozovat úpravy pravidel.');
        }

        // Dominantní strategie
        // Pozdní vstup hraje jiná kola (porovnává ho kontrola nováčků), do souboje strategií nepatří
        $s = array_diff_key($m['strategies'], [ManagerStrategy::LATE_ENTRY => 1]);
        uasort($s, static fn (array $a, array $b): int => $b['points_per_round'] <=> $a['points_per_round']);
        $ranked = array_values($s);
        $keys = array_keys($s);
        if (count($ranked) >= 2 && $ranked[1]['points_per_round'] > 0) {
            $gap = ($ranked[0]['points_per_round'] / $ranked[1]['points_per_round'] - 1) * 100;
            $detail = sprintf('Nejlepší „%s“ %.1f b./kolo, druhá „%s“ %.1f b./kolo (rozdíl %.1f %%).', $ranked[0]['label'], $ranked[0]['points_per_round'], $ranked[1]['label'], $ranked[1]['points_per_round'], $gap);
            if ($gap > $t['dominant_strategy_gap_pct']) {
                $proposal = match ($keys[0]) {
                    ManagerStrategy::FAVOURITES => 'Zpřísnit rozpočet (nižší počáteční kapitál nebo dražší Superstar/Elite), aby nešlo mít všechny favority najednou. Dopad: výběr vyžaduje kompromis, roste význam levnějších kategorií.',
                    ManagerStrategy::AGGRESSIVE => 'Zvýšit penalizaci placeného přestupu (např. 4 → 6 b.) nebo snížit podíl zhodnocení při prodeji. Dopad: časté obchodování se přestane vyplácet, odměna za plánování.',
                    ManagerStrategy::VALUE => 'Snížit násobiče levných kategorií (Contender/Underdog). Dopad: levní hráči přestanou dávat nepoměrně víc bodů za £.',
                    ManagerStrategy::FORM => 'Forma je silný signál – zvážit rychlejší reakci cen (vyšší váha formy v Price Indexu). Dopad: hráči ve formě rychleji zdraží a výhoda se rozloží.',
                    default => 'Projít parametry, které tuto strategii zvýhodňují, a simulaci zopakovat s variantou (--variant).',
                };
                $add('DOMINANT_STRATEGY', 'WARN', 'Dlouhodobě dominantní strategie', $detail, $proposal);
            } else {
                $add('DOMINANT_STRATEGY', 'OK', 'Žádná strategie nedominuje', $detail);
            }
        }

        // Kapitál
        $c = $m['capital'];
        $detail = sprintf('Konec sezóny: medián £%.1fM, 90. percentil £%.1fM (poměr %.2f), maximum £%.1fM (+%.1f %% vůči startu), Gini %.3f.',
            $c['median'] / 1e6, $c['p90'] / 1e6, $c['p90_to_median'] ?? 0, $c['max'] / 1e6, $c['max_growth_pct'] ?? 0, $c['gini']);
        if (($c['p90_to_median'] ?? 0) > $t['capital_p90_to_median']) {
            $add('CAPITAL_GROWTH', 'WARN', 'Kapitál úspěšných manažerů roste příliš', $detail,
                'Snížit strop sezónních odměn nebo odměny pro TOP 1–5 %, případně podíl zhodnocení při prodeji. Dopad: menší rozevírání rozpočtů, nováčci a průměrní manažeři zůstanou konkurenceschopní.');
        } else {
            $add('CAPITAL_GROWTH', 'OK', 'Růst kapitálu je pod kontrolou', $detail);
        }

        // Rozpočet
        $p = $m['prices'];
        if ($p['most_expensive_team'] <= $c['start']) {
            $add('BUDGET_NOT_BINDING', 'WARN', 'Rozpočet neomezuje výběr',
                sprintf('Nejdražší možný tým (nejdražší hráč z každé kategorie) stojí £%.1fM, počáteční kapitál je £%.1fM – manažer nemusí volit mezi favority.', $p['most_expensive_team'] / 1e6, $c['start'] / 1e6),
                sprintf('Snížit počáteční kapitál zhruba na £%.0fM (mezi nejlevnějším £%.0fM a nejdražším £%.0fM týmem), nebo zvýšit cenové pásmo Superstar/Elite. Dopad: rozhodování o rozložení rozpočtu, víc různých sestav.',
                    floor(($p['cheapest_team'] + 0.75 * ($p['most_expensive_team'] - $p['cheapest_team'])) / 1e6), $p['cheapest_team'] / 1e6, $p['most_expensive_team'] / 1e6));
        }

        // Kategorie / outsideři
        $cats = $m['categories'];
        if (isset($cats['UNDERDOG']['slot_points'], $cats['SUPERSTAR']['slot_points']) && $cats['SUPERSTAR']['slot_points'] > 0) {
            $ratio = $cats['UNDERDOG']['slot_points'] / $cats['SUPERSTAR']['slot_points'];
            $detail = sprintf('Průměr slotu: Superstar %.1f b. (×%.2f), Underdog %.1f b. (×%.2f); poměr %.2f.', $cats['SUPERSTAR']['slot_points'], $cats['SUPERSTAR']['multiplier'] ?? 1,
                $cats['UNDERDOG']['slot_points'], $cats['UNDERDOG']['multiplier'] ?? 1, $ratio);
            if ($ratio > $t['underdog_to_superstar_slot']) {
                $add('OUTSIDER_BIAS', 'WARN', 'Násobiče příliš zvýhodňují outsidery', $detail,
                    'Snížit násobič Underdog (např. 1,75 → 1,5) a Contender (1,5 → 1,35). Dopad: slot favorita bude v průměru cennější než slot outsidera, výběr outsidera zůstane sázkou na překvapení.');
            } else {
                $add('OUTSIDER_BIAS', 'OK', 'Násobiče kategorií nezvýhodňují outsidery', $detail);
            }
        }

        // Inflace cen: jednostranný drift zvyšuje kapitál všech bez rozhodování (prodej se ziskem)
        $infl = (float) ($m['prices']['inflation_pct'] ?? 0);
        if ($infl > $t['price_inflation_pct']) {
            $pf = array_map('floatval', $m['price_factors'] ?? []);
            $add('PRICE_INFLATION', 'WARN', 'Ceny jednostranně rostou', sprintf('Inflace %.1f %% za sezónu. Průměr faktorů indexu: forma %+.1f, fantasy %+.1f, poptávka %+.1f, žebříček %+.1f, aktivita %+.1f (index %+.1f).',
                $infl, $pf['form'] ?? 0, $pf['fantasy'] ?? 0, $pf['demand'] ?? 0, $pf['ranking'] ?? 0, $pf['activity'] ?? 0, $pf['idx'] ?? 0),
                'Faktor s průměrem daleko od nuly posouvá ceny jedním směrem bez výkonu – vycentrovat ho na průměr kategorie (PriceEngine v2 to dělá pro formu, fantasy výkon, vlastnictví i aktivitu). Pokud jsou faktory vycentrované a roste jen Underdog, jde o spodní mez ceny £3M (zlevnit pod ni nejde): zvážit zúžení pásma nebo pomalejší růst u minima. Dopad: ceny drží pásma kategorií, kapitál roste jen z dobrých rozhodnutí a odměn.');
        }

        // Kola, která nejde otevřít (strukturální problém kalendáře vůči pravidlu „jeden hráč z každé kategorie“)
        if (($m['availability']['rounds_not_ready'] ?? 0) > 0) {
            $add('ROUNDS_NOT_PLAYABLE', 'WARN', 'Některá kola nejde otevřít', sprintf('%d kol se neodehrálo: %s', $m['availability']['rounds_not_ready'], implode(' ', array_unique($m['availability']['not_ready_reasons'] ?? []))),
                'Turnaje jen pro TOP 32/64 (Matchplay, Grand Prix, Grand Slam…) nemají hráče kategorií Contender/Underdog. Řešení: spojit takový turnaj do jednoho kola s Players Championship / European Tour, nebo pro taková kola zavést šablonu sestavy bez nižších kategorií (lineup_template). Dopad: Majory zůstanou hratelné a Major násobič se uplatní.');
        }

        // Dostupnost sestav
        $a = $m['availability'];
        $detail = sprintf('Neplatné sestavy aktivních manažerů %.2f %%, kol s nedostupným nejlevnějším týmem %d, neotevřitelných kol %d, neúspěšných rozhodnutí %d.',
            $a['invalid_pct_active'], $a['rounds_unaffordable'], $a['rounds_not_ready'], $a['failed_decisions']);
        if ($a['rounds_unaffordable'] > 0 || $a['invalid_pct_active'] > $t['invalid_lineups_pct']) {
            $add('LINEUP_AVAILABILITY', 'WARN', 'Platná sestava není vždy dostupná', $detail . ' Důvody: ' . self::kv($a['invalid_reasons']),
                'Ověřit minimální ceny kategorií a kapitál nováčka; při nedostatku hráčů v kategorii zvážit nezbytné uvolnění rotace dřív.');
        } else {
            $add('LINEUP_AVAILABILITY', 'OK', 'Platná sestava je dostupná', $detail);
        }

        // Rotace a povinné přestupy
        $r = $m['rotation'];
        $detail = sprintf('Povinných výměn na klub a kolo %.2f (z toho rotace %.1f %%), průměrně %.1f různých nasazených hráčů na klub. Důvody: %s.',
            $r['mandatory_per_club_round'], $r['rotation_share_pct'], $r['distinct_players_per_club'], self::kv($r['mandatory_rights']));
        if ($r['mandatory_per_club_round'] > $t['mandatory_per_club_round']) {
            $add('ROTATION_PRESSURE', 'WARN', 'Rotace vynucuje příliš mnoho výměn', $detail,
                'Prodloužit limit nasazení (3 → 4 v okně 10 kol) nebo zkrátit okno. Dopad: méně povinného přeskládání, víc prostoru pro vlastní rozhodnutí.');
        } else {
            $add('ROTATION_PRESSURE', 'OK', 'Rotace je přiměřená', $detail);
        }

        // Nováčci
        if ($m['newcomer'] !== null) {
            $n = $m['newcomer'];
            $detail = sprintf('Vstup v kole %d s £%.1fM, medián existujících £%.1fM (poměr %.2f); body/kolo nováčka %.1f vs. ostatní %.1f.',
                $n['join_round'], $n['capital'] / 1e6, $n['existing_median'] / 1e6, $n['capital_ratio'] ?? 0, $n['points_per_round'], $n['others_points_per_round']);
            if ($n['others_points_per_round'] > 0 && $n['points_per_round'] / $n['others_points_per_round'] > 1.10) {
                $add('NEWCOMER_POINTS', 'WARN', 'Nováček boduje víc než existující kluby', $detail,
                    'Nový klub nemá historii rotace, takže smí hned nasadit favority, kteří jsou ostatním blokovaní. Zvážit započítání nasazení až od vstupu do okna (např. nováček má v prvních kolech stejný limit jako ostatní – max. 3 nasazení na hráče v okně počítaném i zpětně), nebo nižší kapitál nováčka. Dopad: pozdní vstup nebude výhodnější než hraní od začátku.');
            }
            if (($n['capital_ratio'] ?? 1) < $t['newcomer_capital_low']) {
                $add('NEWCOMER', 'WARN', 'Nováček začíná v nevýhodě', $detail, 'Zvýšit maximum kapitálu nováčka (newcomer_budget_max). Dopad: pozdní vstup zůstane atraktivní.');
            } elseif (($n['capital_ratio'] ?? 1) > $t['newcomer_capital_high']) {
                $add('NEWCOMER', 'WARN', 'Nováček má výhodu proti existujícím', $detail, 'Snížit maximum kapitálu nováčka. Dopad: nevyplatí se zakládat klub později kvůli vyššímu rozpočtu.');
            } else {
                $add('NEWCOMER', 'OK', 'Kapitál nováčka je férový', $detail);
            }
        }

        // Karty a Major
        foreach ($m['chips'] as $code => $ch) {
            if ($ch['extra_pct'] > $t['chip_extra_pct']) {
                $add('CHIP_' . $code, 'WARN', 'Karta ' . $code . ' má velký dopad', sprintf('Průměrný přínos %.1f b. (%.1f %% bodů kola), použití %d×.', $ch['avg_extra'], $ch['extra_pct'], $ch['uses']),
                    'Snížit násobič karty nebo počet kusů za sezónu. Dopad: karty rozhodují méně, víc rozhoduje sestava.');
            }
        }
        if ($m['major'] !== null && ($m['major']['ratio'] ?? 0) > $t['major_share_ratio']) {
            $add('MAJOR_WEIGHT', 'WARN', 'Major kola mají příliš velkou váhu', sprintf('%.1f %% bodů z %.1f %% kol (poměr %.2f).', $m['major']['points_share_pct'], $m['major']['round_share_pct'], $m['major']['ratio']),
                'Snížit major_multiplier (např. 1,5 → 1,25). Dopad: sezóna se nerozhoduje jen v několika kolech.');
        }
        if ($m['rewards_skipped'] > 0) {
            $add('REWARDS_SKIPPED', 'INFO', 'Odměny se v některých kolech neudělily', $m['rewards_skipped'] . ' kol pod minimem platných sestav pro odměny.');
        }

        return $out;
    }

    // ───────────────────────── Výstup ─────────────────────────

    /**
     * Markdown report. $variant = metriky varianty se stejnými semínky (porovnání).
     *
     * @param array<string, mixed> $m
     * @param array<string, mixed>|null $variant
     */
    public static function markdown(array $m, ?array $variant = null): string
    {
        $f = static fn (float|int|null $v, int $d = 1): string => $v === null ? '–' : number_format((float) $v, $d, ',', ' ');
        $M = static fn (float|int|null $v): string => $v === null ? '–' : '£' . number_format($v / 1e6, 2, ',', ' ') . 'M';
        $L = [];
        $L[] = '# DARTIQO FANTASY – historická simulace a balancování';
        $L[] = '';
        $L[] = '- **Zdroj dat:** ' . $m['dataset']['label'];
        $L[] = sprintf('- **Rozsah:** %d kol, %d manažerů, semínka: %s, doba běhu %s s', $m['rounds'], $m['managers'], implode(', ', (array) ($m['config']['seeds'] ?? [$m['config']['seed'] ?? 1])), $f($m['seconds'], 0));
        $cov = $m['dataset']['coverage'];
        $L[] = sprintf('- **Pokrytí dat:** %d kol, %d zápasů, statistiky u %s %% odehraných zápasů%s', $cov['rounds'], $cov['matches'], $f($cov['stats_complete_pct']), $cov['sufficient'] ? '' : ' – **nedostatečné pro závěry**');
        foreach ($cov['notes'] as $n) {
            $L[] = '  - ' . $n;
        }
        $L[] = '';
        $L[] = '## Kontroly vyváženosti';
        $L[] = '';
        foreach (self::checks($m) as $c) {
            $icon = ['OK' => '✅', 'WARN' => '⚠️', 'BLOCKER' => '⛔', 'INFO' => 'ℹ️'][$c['level']];
            $L[] = sprintf('- %s **%s** – %s', $icon, $c['title'], $c['detail']);
            if ($c['proposal'] !== null) {
                $L[] = '  - *Návrh:* ' . $c['proposal'];
            }
        }
        $L[] = '';
        $L[] = '## Úspěšnost strategií';
        $L[] = '';
        $L[] = '| Strategie | Manažerů | Body | Body/kolo | Kapitál na konci | Realizovaný zisk | Odměny | Placené / povinné přestupy | V TOP 10 % |';
        $L[] = '|---|---:|---:|---:|---:|---:|---:|---:|---:|';
        $s = $m['strategies'];
        uasort($s, static fn (array $a, array $b): int => $b['points_per_round'] <=> $a['points_per_round']);
        foreach ($s as $row) {
            $L[] = sprintf('| %s | %d | %s | %s | %s | %s | %s | %s / %s | %s |', $row['label'], $row['managers'], $f($row['points'], 0), $f($row['points_per_round']), $M($row['available']), $M($row['profit']), $M($row['rewards']),
                $f($row['paid_transfers']), $f($row['mandatory_transfers']), $f($row['in_top10'], 0));
        }
        $c = $m['capital'];
        $L[] = '';
        $L[] = '## Ekonomika';
        $L[] = '';
        $L[] = sprintf('- Rozložení kapitálu na konci: min %s · 10. perc. %s · medián %s · 90. perc. %s · max %s (start %s), Gini %s', $M($c['min']), $M($c['p10']), $M($c['median']), $M($c['p90']), $M($c['max']), $M($c['start']), $f($c['gini'], 3));
        $L[] = sprintf('- Průměrná tržní hodnota sestavy: %s', $M($c['avg_squad_market']));
        $p = $m['prices'];
        $L[] = sprintf('- Inflace cen za sezónu: %s %% (%d změn: %d nahoru, %d dolů); nejlevnější tým %s, nejdražší %s', $f($p['inflation_pct'], 2), $p['changes'], $p['up'], $p['down'], $M($p['cheapest_team']), $M($p['most_expensive_team']));
        foreach ($p['categories'] as $code => $pc) {
            $L[] = sprintf('  - %s: průměr %s → %s (pásmo %s–%s)', $code, $M($pc['start_avg']), $M($pc['end_avg']), $M($pc['start_min']), $M($pc['start_max']));
        }
        $mid = $c['by_round'][intdiv(count($c['by_round']), 2)] ?? null;
        $end = end($c['by_round']) ?: null;
        if ($mid !== null && $end !== null) {
            $L[] = sprintf('- Vývoj kapitálu (medián / 90. perc. / max): polovina sezóny %s / %s / %s, konec %s / %s / %s', $M($mid['median']), $M($mid['p90']), $M($mid['max']), $M($end['median']), $M($end['p90']), $M($end['max']));
        }
        if ($m['newcomer'] !== null) {
            $n = $m['newcomer'];
            $L[] = sprintf('- Nováček (vstup v kole %d): kapitál %s vs. medián existujících %s; body/kolo %s vs. %s', $n['join_round'], $M($n['capital']), $M($n['existing_median']), $f($n['points_per_round']), $f($n['others_points_per_round']));
        }
        $L[] = '';
        $L[] = '## Kategorie';
        $L[] = '';
        $L[] = '| Kategorie | Násobič | Body hráče (hrubé) | Fantasy body | Body za £1M | Průměr slotu v sestavě | Výběrů |';
        $L[] = '|---|---:|---:|---:|---:|---:|---:|';
        foreach (['SUPERSTAR', 'ELITE', 'CHALLENGER', 'CONTENDER', 'UNDERDOG'] as $code) {
            $x = $m['categories'][$code] ?? null;
            if ($x !== null) {
                $L[] = sprintf('| %s | %s | %s | %s | %s | %s | %s |', $code, $f($x['multiplier'] ?? null, 2), $f($x['raw_points'] ?? null), $f($x['fantasy_points'] ?? null), $f($x['per_million'] ?? null, 2), $f($x['slot_points'] ?? null), $f($x['picks'] ?? null, 0));
            }
        }
        $r = $m['rotation'];
        $a = $m['availability'];
        $L[] = '';
        $L[] = '## Rotace, povinné přestupy a dostupnost sestav';
        $L[] = '';
        $L[] = sprintf('- Povinné výměny: %s na klub a kolo; důvody %s; stav %s', $f($r['mandatory_per_club_round'], 2), self::kv($r['mandatory_rights']), self::kv($r['mandatory_status']));
        $L[] = sprintf('- Podíl rotace na povinných výměnách: %s %%; různých nasazených hráčů na klub: %s', $f($r['rotation_share_pct']), $f($r['distinct_players_per_club']));
        $L[] = sprintf('- Sestavy: %d, neplatné %d (aktivní manažeři %s %%); důvody: %s', $a['lineups'], $a['invalid'], $f($a['invalid_pct_active'], 2), self::kv($a['invalid_reasons']));
        $L[] = sprintf('- Kola s nedostupným nejlevnějším týmem: %d; neúspěšná rozhodnutí manažerů: %d', $a['rounds_unaffordable'], $a['failed_decisions']);
        $L[] = '';
        $L[] = '## Role, karty, Major, statistiky';
        $L[] = '';
        foreach ($m['roles'] as $code => $x) {
            $L[] = sprintf('- Role %s: %d×, průměrný bonus %s b., %s %% všech bodů hráčů', $code, $x['uses'], $f($x['avg_bonus'], 2), $f($x['share_pct'], 2));
        }
        foreach ($m['chips'] as $code => $x) {
            $L[] = sprintf('- Karta %s: %d×, průměrný přínos %s b. (%s %% bodů kola)', $code, $x['uses'], $f($x['avg_extra'], 2), $f($x['extra_pct']));
        }
        $L[] = '- Nesimulované karty: ' . implode(', ', ManagerStrategy::UNSIMULATED_CHIPS) . ' (vyžadují ruční volbu dočasných hráčů / cíle).';
        if ($m['major'] !== null) {
            $L[] = sprintf('- Major: %d kol (%s %% kol) přineslo %s %% bodů (poměr %s)', $m['major']['rounds'], $f($m['major']['round_share_pct']), $f($m['major']['points_share_pct']), $f($m['major']['ratio'], 2));
        }
        $L[] = sprintf('- Kola s vypnutými událostmi kvůli chybějícím statistikám: %d', $m['stats']['rounds_with_disabled_events']);
        if ($m['counters'] !== []) {
            $L[] = '- Počítadla běhu: ' . self::kv(array_map(static fn ($v): int => (int) round((float) $v), $m['counters']));
        }
        if ($variant !== null) {
            $L[] = '';
            $L[] = '## Porovnání s variantou';
            $L[] = '';
            $L[] = '- **Varianta:** `' . json_encode($variant['config']['variant'] ?? [], JSON_UNESCAPED_UNICODE) . '`';
            $L[] = '';
            $L[] = '| Ukazatel | Základ | Varianta |';
            $L[] = '|---|---:|---:|';
            foreach ($m['strategies'] as $k => $row) {
                $L[] = sprintf('| Body/kolo – %s | %s | %s |', $row['label'], $f($row['points_per_round']), $f($variant['strategies'][$k]['points_per_round'] ?? null));
            }
            foreach (['SUPERSTAR', 'UNDERDOG'] as $code) {
                $L[] = sprintf('| Průměr slotu %s | %s | %s |', $code, $f($m['categories'][$code]['slot_points'] ?? null), $f($variant['categories'][$code]['slot_points'] ?? null));
            }
            $L[] = sprintf('| Kapitál 90. perc. / medián | %s | %s |', $f($m['capital']['p90_to_median'], 3), $f($variant['capital']['p90_to_median'], 3));
            $L[] = sprintf('| Povinné výměny na klub a kolo | %s | %s |', $f($m['rotation']['mandatory_per_club_round'], 2), $f($variant['rotation']['mandatory_per_club_round'], 2));
            $L[] = sprintf('| Inflace cen %% | %s | %s |', $f($m['prices']['inflation_pct'], 2), $f($variant['prices']['inflation_pct'], 2));
            $warn = static fn (array $x): string => implode(', ', array_column(array_filter(self::checks($x), static fn (array $c): bool => in_array($c['level'], ['WARN', 'BLOCKER'], true)), 'code')) ?: '–';
            $L[] = sprintf('| Varování | %s | %s |', $warn($m), $warn($variant));
        }
        $L[] = '';
        $L[] = '_Prahy kontrol jsou počáteční návrh (SimulationReport::THRESHOLDS); váhy, násobiče, odměny a limity nejsou nevratné konstanty. Virtuální rozpočet nejde vyplatit ani koupit._';

        return implode("\n", $L) . "\n";
    }

    // ───────────────────────── Pomocné ─────────────────────────

    /**
     * Průměr metrik z více běhů (různá semínka): čísla se zprůměrují, ostatní se vezme z prvního běhu.
     *
     * @param list<array<string, mixed>> $runs
     * @return array<string, mixed>
     */
    public static function average(array $runs): array
    {
        if (count($runs) === 1) {
            return $runs[0];
        }
        $merge = static function (array $values) use (&$merge): mixed {
            $first = $values[0];
            if (is_array($first)) {
                $out = [];
                foreach ($first as $k => $_) {
                    $col = array_values(array_filter(array_map(static fn ($v) => is_array($v) && array_key_exists($k, $v) ? $v[$k] : null, $values), static fn ($v): bool => $v !== null));
                    $out[$k] = $col === [] ? null : $merge($col);
                }

                return $out;
            }
            if ((is_int($first) || is_float($first)) && !is_bool($first)) {
                $nums = array_filter($values, static fn ($v): bool => is_int($v) || is_float($v));

                return round(array_sum($nums) / count($nums), 4);
            }

            return $first;
        };
        $out = $merge($runs);
        $out['config']['seeds'] = array_map(static fn (array $r): int => (int) $r['config']['seed'], $runs);

        return $out;
    }

    /** @param list<int|float> $v */
    private static function mean(array $v): float
    {
        return $v === [] ? 0.0 : array_sum($v) / count($v);
    }

    /** @param list<int|float> $sorted vzestupně seřazené */
    private static function pct(array $sorted, int $p): float
    {
        if ($sorted === []) {
            return 0.0;
        }
        $i = ($p / 100) * (count($sorted) - 1);
        $lo = (int) floor($i);
        $hi = (int) ceil($i);

        return $sorted[$lo] + ($sorted[$hi] - $sorted[$lo]) * ($i - $lo);
    }

    /** @param list<int|float> $v */
    private static function gini(array $v): float
    {
        $n = count($v);
        if ($n === 0 || array_sum($v) <= 0) {
            return 0.0;
        }
        sort($v);
        $cum = 0.0;
        foreach ($v as $i => $x) {
            $cum += ($i + 1) * $x;
        }

        return round((2 * $cum) / ($n * array_sum($v)) - ($n + 1) / $n, 4);
    }

    /** @param array<string, int|float> $a */
    private static function kv(array $a): string
    {
        if ($a === []) {
            return '–';
        }

        return implode(', ', array_map(static fn (string $k, $v): string => $k . ' ' . $v, array_keys($a), $a));
    }
}
