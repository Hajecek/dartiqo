<?php

declare(strict_types=1);

namespace App\Fantasy\Tactical;

use App\Core\Database;
use App\Fantasy\Pro\PlayerPhoto;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;

/**
 * Tactical Intelligence: Position Optimizer, analýza sestavy a Smart Transfer. Vše deterministicky z očekávaných bodů
 * a jen jako návrh – nic nekupuje, neprodává ani nepřesouvá bez potvrzení manažera.
 */
final class TacticalAdvisor
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Nejlepší rozmístění současných hráčů (všech 120 možností).
     *
     * @param array<string, mixed> $view TeamService::view()
     * @return array<string, mixed>
     */
    public function optimize(array $view): array
    {
        $this->requireTactical($view);
        $current = array_filter(array_column($view['players'], 'position', 'player_id'));
        if (count($current) < 2) {
            throw FantasyException::conflict('INCOMPLETE_SQUAD', 'Optimizer potřebuje aspoň dva hráče v sestavě.');
        }
        $matrix = LineupOptimizer::matrix($this->db, (int) $view['gameweek']['id'], array_keys($current));
        $best = LineupOptimizer::assign($matrix);
        $now = LineupOptimizer::total($matrix, $current);
        $then = LineupOptimizer::total($matrix, $best);
        if ($matrix['source'] === 'PRICE' || $then - $now < 0.05) {
            // Bez dat nebo bez přínosu nic nedoporučovat
            $best = $current;
            $then = $now;
        }
        $names = array_column($view['players'], 'name', 'player_id');
        $changes = [];
        foreach ($best as $p => $to) {
            if (($current[$p] ?? null) !== $to) {
                $gain = $matrix['values'][$p][$to] - $matrix['values'][$p][$current[$p]];
                $changes[] = ['player_id' => $p, 'name' => $names[$p], 'from' => $current[$p], 'to' => $to, 'difference' => round($gain, 1), 'reason' => $this->reason($view, $p, $to)];
            }
        }
        $unit = $matrix['source'] === 'EXPECTED';

        return ['basis' => $matrix['source'], 'available' => $matrix['source'] !== 'PRICE', 'current' => $this->byPosition($current), 'recommended' => $this->byPosition($best), 'changes' => $changes,
            'current_expected' => $unit ? round($now, 1) : null, 'recommended_expected' => $unit ? round($then, 1) : null, 'difference' => $unit ? round($then - $now, 1) : null];
    }

    /** @param array<string, mixed> $view */
    private function reason(array $view, int $player, string $position): string
    {
        $t = array_column($view['players'], 'tactical', 'player_id')[$player] ?? null;
        $skill = $t['skills'][Positions::SKILLS[$position]] ?? null;
        $label = ['CAPTAIN' => 'Leadership', 'POWER' => 'Power', 'FINISHER' => 'Finishing', 'SNIPER' => 'Accuracy', 'WARRIOR' => 'Winning'][$position];
        $fit = $t['positions'][$position]['fit'] ?? null;

        return $skill !== null ? "$label $skill" . ($fit !== null ? ", vhodnost $fit" : '') : ($fit !== null ? "Vhodnost $fit" : 'Vyšší očekávané body');
    }

    /** @param array<int, string> $map @return array<string, int> */
    private function byPosition(array $map): array
    {
        $flip = array_flip($map);

        return array_filter(array_replace(array_fill_keys(Positions::codes(), null), $flip), static fn (?int $p): bool => $p !== null);
    }

    /**
     * Rozbor sestavy: síla pozic, nevyužití hráči, nedostupní hráči a přestupy, které se vyplatí.
     *
     * @param array<string, mixed> $view
     * @param array<string, mixed> $clubSeason
     * @return array<string, mixed>
     */
    public function analysis(array $view, array $clubSeason): array
    {
        $this->requireTactical($view);
        $positions = $warnings = [];
        foreach ($view['players'] as $p) {
            $c = $p['tactical']['positions'][$p['position']] ?? null;
            $fit = $c['fit'] ?? null;
            $positions[] = ['position' => $p['position'], 'player_id' => $p['player_id'], 'name' => $p['name'], 'fit' => $fit, 'expected_points' => $c['expected_points'] ?? null,
                'rating' => $fit === null ? 'UNKNOWN' : ($fit >= 75 ? 'STRONG' : ($fit >= 45 ? 'SOLID' : 'WEAK')), 'best_position' => $p['tactical']['best_position'] ?? null];
            if ($p['mandatory_transfer'] !== null || in_array($p['entry_status'], ['WITHDRAWN', 'NOT_QUALIFIED', 'NOT_PARTICIPATING'], true)) {
                $warnings[] = ['code' => 'UNAVAILABLE', 'player_id' => $p['player_id'], 'message' => $p['name'] . ' v tomto kole nehraje. Náhrada je zdarma.'];
            } elseif ($p['entry_status'] === 'UNCONFIRMED') {
                $warnings[] = ['code' => 'UNCONFIRMED', 'player_id' => $p['player_id'], 'message' => $p['name'] . ' zatím nemá potvrzenou účast.'];
            }
        }
        $optimizer = count($view['players']) >= 2 ? $this->optimize($view) : null;

        return ['positions' => $positions, 'warnings' => $warnings, 'optimizer' => $optimizer, 'smart_transfers' => $this->smartTransfers($view, $clubSeason)];
    }

    /**
     * Smart Transfer: výměny jednoho hráče, které zvednou očekávané body i po započtení penalizace. Respektuje hotovost,
     * prodejní cenu (50 % zisku), volné přestupy a potvrzenou účast. Nejvýš tři návrhy, pro každého prodaného hráče jeden.
     *
     * @param array<string, mixed> $view
     * @param array<string, mixed> $clubSeason
     * @return list<array<string, mixed>>
     */
    public function smartTransfers(array $view, array $clubSeason): array
    {
        $squad = array_filter($view['players'], static fn (array $p): bool => $p['position'] !== null);
        if (!$view['editable'] || $squad === [] || $view['transfers'] === null || ($view['chip']['code'] ?? null) === 'MONEY_BOOST') {
            return [];
        }
        $cards = (new TacticalMarket($this->db))->cards((int) $clubSeason['season_id'], (int) $view['gameweek']['id']);
        $cash = (int) $view['finance']['cash']['amount'];
        $owned = array_column($view['players'], 'player_id');
        $free = $view['transfers']['initial_phase'] || $view['transfers']['free_left'] > 0 || ($view['chip']['code'] ?? null) === 'WILDCARD';
        $names = [];
        foreach ($this->db->fetchAll("SELECT gp.player_id, p.display_name, p.country_code, " . PlayerPhoto::columns('p') . " FROM fantasy_gameweek_players gp JOIN pro_players p ON p.id = gp.player_id WHERE gp.gameweek_id = ? AND gp.entry_status = 'CONFIRMED'", [(int) $view['gameweek']['id']]) as $r) {
            $names[(int) $r['player_id']] = $r;
        }
        $out = [];
        foreach ($squad as $s) {
            $pos = $s['position'];
            $mandatory = $s['mandatory_transfer'] !== null;
            $budget = $cash + (int) $s['selling_price']['amount'];
            $penalty = $free || $mandatory ? 0.0 : (float) $view['transfers']['penalty_per_transfer'];
            $now = $mandatory ? 0.0 : ($cards[$s['player_id']]['positions'][$pos]['expected_points'] ?? null);
            if ($now === null) {
                continue;
            }
            $best = null;
            foreach ($cards as $id => $c) {
                $e = $c['positions'][$pos];
                if (!isset($names[$id]) || in_array($id, $owned, true) || !$e['reliable'] || $c['price_raw'] > $budget) {
                    continue;
                }
                $gain = $e['expected_points'] - $now - $penalty;
                if ($gain >= 2.0 && ($best === null || $gain > $best['gain'])) {
                    $best = ['gain' => $gain, 'id' => $id, 'expected' => $e['expected_points'], 'price' => $c['price_raw']];
                }
            }
            if ($best !== null) {
                $out[] = ['position' => $pos, 'out' => ['player_id' => $s['player_id'], 'name' => $s['name'], 'expected_points' => $now, 'selling_price' => $s['selling_price']],
                    'in' => ['player_id' => $best['id'], 'name' => (string) $names[$best['id']]['display_name'], 'expected_points' => $best['expected'], 'price' => Money::payload($best['price']),
                        'country' => $names[$best['id']]['country_code'], 'photo' => PlayerPhoto::payload($names[$best['id']]), 'tactical' => TacticalMarket::public($cards[$best['id']])],
                    'gain' => round($best['gain'], 1), 'penalty' => $penalty, 'mandatory' => $mandatory, 'cash_after' => Money::payload($budget - $best['price'])];
            }
        }
        usort($out, static fn (array $a, array $b): int => [$b['mandatory'], $b['gain']] <=> [$a['mandatory'], $a['gain']]);

        return array_slice($out, 0, 3);
    }

    /** @param array<string, mixed> $view */
    private function requireTactical(array $view): void
    {
        if ($view['gameweek'] === null) {
            throw FantasyException::conflict('NO_OPEN_GAMEWEEK', 'Žádné kolo není otevřené.');
        }
        if ($view['mode'] !== Positions::MODE) {
            throw FantasyException::conflict('NOT_TACTICAL_FIVE', 'Kolo nehraje režim Tactical Five.');
        }
    }
}
