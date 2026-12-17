<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Core\Database;
use App\Fantasy\FantasySettings;

/**
 * Smí se herní kolo otevřít? Jen když:
 *  - všechny turnaje kola mají potvrzený (VERIFIED) termín,
 *  - startovní listina každého turnaje je ověřená (potvrzení hráči VERIFIED z oficiální finální listiny),
 *  - z potvrzených hráčů s cenou jde sestavit platný tým (squad_size hráčů, aspoň jeden v každé kategorii,
 *    nejlevnější takový tým se vejde do počátečního kapitálu sezóny).
 * Nic se tu nedomýšlí: chybějící údaj = kolo není připravené a důvod se vypíše.
 */
final class GameweekReadiness
{
    public function __construct(private readonly Database $db, private readonly FantasySettings $settings)
    {
    }

    /** @return array{ready: bool, reasons: list<string>, tournaments: list<array{id: int, name: string, dates: string, confirmed: int, verified: int, withdrawn: int}>, eligible_players: int, cheapest_team: int|null, budget: int|null} */
    public function check(int $gameweekId): array
    {
        $gw = $this->db->fetch('SELECT g.*, s.starting_budget FROM fantasy_gameweeks g JOIN fantasy_seasons s ON s.id = g.season_id WHERE g.id = ?', [$gameweekId]);
        if ($gw === null) {
            return ['ready' => false, 'reasons' => ['Herní kolo neexistuje.'], 'tournaments' => [], 'eligible_players' => 0, 'cheapest_team' => null, 'budget' => null];
        }
        $reasons = [];
        $tournaments = [];
        $rows = $this->db->fetchAll('SELECT t.* FROM fantasy_gameweek_tournaments gt JOIN pro_tournaments t ON t.id = gt.tournament_id WHERE gt.gameweek_id = ? ORDER BY t.start_date', [$gameweekId]);
        if ($rows === []) {
            $reasons[] = 'Kolo nemá žádný turnaj.';
        }
        $ids = [];
        foreach ($rows as $t) {
            $ids[] = (int) $t['id'];
            $e = $this->db->fetch(
                "SELECT SUM(status = 'CONFIRMED') confirmed, SUM(status = 'CONFIRMED' AND verification_status = 'VERIFIED') verified, SUM(status = 'WITHDRAWN') withdrawn
                 FROM pro_tournament_entries WHERE tournament_id = ?",
                [$t['id']]
            );
            $confirmed = (int) ($e['confirmed'] ?? 0);
            $verified = (int) ($e['verified'] ?? 0);
            $tournaments[] = ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'dates' => ($t['start_date'] ?? 'TBC') . ' – ' . ($t['end_date'] ?? 'TBC'),
                'confirmed' => $confirmed, 'verified' => $verified, 'withdrawn' => (int) ($e['withdrawn'] ?? 0)];
            if ($t['status'] === 'CANCELLED' || $t['status'] === 'POSTPONED') {
                $reasons[] = $t['name'] . ': turnaj je ' . ($t['status'] === 'CANCELLED' ? 'zrušený' : 'odložený') . '.';
            }
            if ($t['start_date'] === null || $t['verification_status'] !== 'VERIFIED') {
                $reasons[] = $t['name'] . ': termín není ověřený.';
            }
            if ($confirmed === 0) {
                $reasons[] = $t['name'] . ': startovní listina není zveřejněná.';
            } elseif ($verified < $confirmed) {
                $reasons[] = $t['name'] . ': startovní listina není ověřená (' . $verified . ' z ' . $confirmed . ' potvrzených hráčů ověřeno).';
            }
        }
        // Hráči, kteří v kole skutečně hrají (ověřená potvrzená účast) a mají cenu v sezóně
        $players = $ids === [] ? [] : $this->db->fetchAll(
            'SELECT DISTINCT p.player_id, p.price, p.category_code FROM fantasy_player_prices p
             JOIN pro_tournament_entries e ON e.player_id = p.player_id AND e.tournament_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ")
             WHERE p.season_id = ? AND e.status = 'CONFIRMED' AND e.verification_status = 'VERIFIED'",
            [...$ids, (int) $gw['season_id']]
        );
        $cheapest = $this->cheapestTeam($players);
        $budget = (int) $gw['starting_budget'];
        if ($players !== [] && $cheapest === null) {
            $reasons[] = 'Z ověřených hráčů nejde sestavit tým (' . $this->settings->int('squad_size') . ' hráčů, aspoň jeden z každé kategorie).';
        } elseif ($players === [] && $rows !== []) {
            $reasons[] = 'Žádný ověřený hráč kola nemá cenu v sezóně.';
        } elseif ($cheapest !== null && $cheapest > $budget) {
            $reasons[] = 'Nejlevnější platný tým (' . $cheapest . ' £) přesahuje počáteční kapitál (' . $budget . ' £).';
        }

        return ['ready' => $reasons === [], 'reasons' => array_values(array_unique($reasons)), 'tournaments' => $tournaments, 'eligible_players' => count($players), 'cheapest_team' => $cheapest, 'budget' => $budget];
    }

    /**
     * Nejlevnější tým: nejlevnější hráč z každé kategorie, zbytek doplněný nejlevnějšími ostatními.
     *
     * @param list<array{player_id: mixed, price: mixed, category_code: mixed}> $players
     */
    private function cheapestTeam(array $players): ?int
    {
        $size = $this->settings->int('squad_size');
        $categories = array_column($this->db->fetchAll('SELECT code FROM fantasy_player_categories ORDER BY sort_order'), 'code');
        usort($players, static fn (array $a, array $b): int => (int) $a['price'] <=> (int) $b['price']);
        $team = [];
        foreach ($categories as $c) {
            foreach ($players as $p) {
                if ($p['category_code'] === $c) {
                    $team[(int) $p['player_id']] = (int) $p['price'];
                    break;
                }
            }
            if (!array_filter($players, static fn (array $p): bool => $p['category_code'] === $c)) {
                return null;
            }
        }
        if (count($team) > $size) {
            return null;
        }
        foreach ($players as $p) {
            if (count($team) >= $size) {
                break;
            }
            $team[(int) $p['player_id']] ??= (int) $p['price'];
        }

        return count($team) === $size ? array_sum($team) : null;
    }
}
