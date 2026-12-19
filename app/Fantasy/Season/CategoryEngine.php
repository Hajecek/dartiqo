<?php

declare(strict_types=1);

namespace App\Fantasy\Season;

use App\Core\Database;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;

/**
 * Výkonnostní kategorie z PDC Order of Merit a počáteční ceny.
 *
 * Kategorie nezávisí na ceně. Počáteční cena je deterministická: v rámci kategorie dostane nejlepší
 * pořadí horní mez cenového rozpětí, nejhorší dolní mez, mezi nimi lineárně, zaokrouhleno dolů na £0,25M.
 * Hráč bez pořadí v žebříčku je Underdog za minimální cenu kategorie.
 */
final class CategoryEngine
{
    public const RANKING_SYSTEM = 'pdc_order_of_merit';

    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array{code: string, name: string, rank_from: int, rank_to: int|null, price_min: int, price_max: int, score_multiplier: string}> */
    public function categories(): array
    {
        return array_map(static fn (array $r): array => [
            'code' => (string) $r['code'], 'name' => (string) $r['name'],
            'rank_from' => (int) $r['rank_from'], 'rank_to' => $r['rank_to'] === null ? null : (int) $r['rank_to'],
            'price_min' => (int) $r['price_min'], 'price_max' => (int) $r['price_max'], 'score_multiplier' => (string) $r['score_multiplier'],
        ], $this->db->fetchAll('SELECT * FROM fantasy_player_categories ORDER BY sort_order'));
    }

    public function categoryForRank(?int $rank): string
    {
        $categories = $this->categories();
        if ($rank !== null) {
            foreach ($categories as $c) {
                if ($rank >= $c['rank_from'] && ($c['rank_to'] === null || $rank <= $c['rank_to'])) {
                    return $c['code'];
                }
            }
        }

        return $categories[count($categories) - 1]['code'];
    }

    /** Poslední dostupné datum žebříčku k danému dni (nikdy budoucí). */
    public function latestRankingDate(string $onOrBefore): ?string
    {
        $row = $this->db->fetch(
            'SELECT MAX(as_of) d FROM pro_player_rankings WHERE ranking_system = ? AND as_of <= ? AND verification_status IN (\'VERIFIED\', \'PROVISIONAL\')',
            [self::RANKING_SYSTEM, $onOrBefore]
        );

        return $row['d'] ?? null;
    }

    /** Smaže kategorie a ceny sezóny před novým naceněním. Jen dokud v sezóně nikdo nehraje. */
    public function resetPrices(int $seasonId): void
    {
        $this->db->transaction(function () use ($seasonId): void {
            if ($this->db->fetch('SELECT 1 FROM fantasy_club_seasons WHERE season_id = ? LIMIT 1', [$seasonId]) !== null) {
                throw FantasyException::conflict('SEASON_IN_USE', 'Sezóna už má kluby, ceny nejde počítat znovu.');
            }
            foreach (['fantasy_player_category_history', 'fantasy_player_price_history', 'fantasy_player_prices'] as $table) {
                $this->db->query("DELETE FROM $table WHERE season_id = ?", [$seasonId]);
            }
        });
    }

    /** Kategorie a počáteční cena pro držitele Tour Card, kteří v sezóně ještě nejsou. Ostatním se nic nezmění. @return int počet doplněných */
    public function addMissing(int $seasonId, string $rankingAsOf, string $effectiveFrom): int
    {
        $cats = array_column($this->categories(), null, 'code');
        $n = 0;
        foreach ($this->db->fetchAll(
            "SELECT p.id, r.position FROM pro_players p LEFT JOIN pro_player_rankings r ON r.player_id = p.id AND r.ranking_system = ? AND r.as_of = ?
             WHERE p.status = 'ACTIVE' AND p.has_tour_card = 1 AND NOT EXISTS (SELECT 1 FROM fantasy_player_prices pp WHERE pp.season_id = ? AND pp.player_id = p.id)", [self::RANKING_SYSTEM, $rankingAsOf, $seasonId]
        ) as $p) {
            $code = $this->categoryForRank($p['position'] === null ? null : (int) $p['position']);
            $price = Money::clampPrice((int) $cats[$code]['price_min']);
            $this->db->transaction(function () use ($seasonId, $rankingAsOf, $effectiveFrom, $p, $code, $price): void {
                if ($this->db->fetch('SELECT 1 FROM fantasy_player_category_history WHERE season_id = ? AND player_id = ? AND effective_to IS NULL', [$seasonId, (int) $p['id']]) === null) {
                    $this->db->insert('fantasy_player_category_history', ['season_id' => $seasonId, 'player_id' => (int) $p['id'], 'category_code' => $code, 'effective_from' => $effectiveFrom,
                        'ranking_system' => self::RANKING_SYSTEM, 'ranking_as_of' => $rankingAsOf, 'ranking_position' => $p['position'], 'reason' => 'Nový držitel Tour Card']);
                }
                $this->db->insert('fantasy_player_prices', ['season_id' => $seasonId, 'player_id' => (int) $p['id'], 'price' => $price, 'category_code' => $code]);
                $this->db->insert('fantasy_player_price_history', ['season_id' => $seasonId, 'player_id' => (int) $p['id'], 'old_price' => null, 'new_price' => $price,
                    'change_amount' => 0, 'kind' => 'INITIAL', 'reason' => 'Nový držitel Tour Card']);
            });
            $n++;
        }

        return $n;
    }

    /**
     * Přiřadí kategorie všem aktivním hráčům podle žebříčku k datu $rankingAsOf a založí počáteční ceny (jen chybějící).
     * Opakované spuštění se stejným datem nic nezmění (idempotentní).
     *
     * @return array{categorized: int, priced: int, changed: int, ranking_as_of: string}
     */
    public function categorizeSeason(int $seasonId, string $rankingAsOf, string $effectiveFrom, ?int $gameweekId = null, string $reason = 'Počáteční kategorie'): array
    {
        $ranks = [];
        foreach ($this->db->fetchAll(
            'SELECT player_id, position FROM pro_player_rankings WHERE ranking_system = ? AND as_of = ?',
            [self::RANKING_SYSTEM, $rankingAsOf]
        ) as $r) {
            $ranks[(int) $r['player_id']] = (int) $r['position'];
        }
        if ($ranks === []) {
            throw FantasyException::invalid('NO_RANKING', 'Pro datum ' . $rankingAsOf . ' není importovaný žádný PDC Order of Merit.');
        }
        $players = $this->db->fetchAll("SELECT id FROM pro_players WHERE status = 'ACTIVE' AND (has_tour_card = 1 OR id IN (SELECT player_id FROM pro_player_rankings WHERE ranking_system = ? AND as_of = ?))", [self::RANKING_SYSTEM, $rankingAsOf]);
        $byCategory = [];
        foreach ($players as $p) {
            $pid = (int) $p['id'];
            $rank = $ranks[$pid] ?? null;
            $byCategory[$this->categoryForRank($rank)][] = ['player_id' => $pid, 'rank' => $rank];
        }
        $cats = [];
        foreach ($this->categories() as $c) {
            $cats[$c['code']] = $c;
        }

        $initial = $this->initialPrices($seasonId, $byCategory, $cats);

        return $this->db->transaction(function () use ($seasonId, $rankingAsOf, $effectiveFrom, $gameweekId, $reason, $byCategory, $cats, $initial): array {
            $categorized = $priced = $changed = 0;
            foreach ($byCategory as $code => $list) {
                usort($list, static fn (array $a, array $b): int => ($a['rank'] ?? PHP_INT_MAX) <=> ($b['rank'] ?? PHP_INT_MAX));
                foreach ($list as $item) {
                    $current = $this->db->fetch(
                        'SELECT id, category_code, effective_from FROM fantasy_player_category_history WHERE season_id = ? AND player_id = ? AND effective_to IS NULL FOR UPDATE',
                        [$seasonId, $item['player_id']]
                    );
                    if ($current === null || $current['category_code'] !== $code) {
                        if ($current !== null) {
                            if ((string) $current['effective_from'] === $effectiveFrom) {
                                throw FantasyException::conflict('CATEGORY_SAME_DAY', 'Kategorie hráče se tento den už měnila.');
                            }
                            $this->db->query('UPDATE fantasy_player_category_history SET effective_to = ? WHERE id = ?', [$effectiveFrom, (int) $current['id']]);
                            $changed++;
                        }
                        $this->db->insert('fantasy_player_category_history', [
                            'season_id' => $seasonId, 'player_id' => $item['player_id'], 'category_code' => $code,
                            'effective_from' => $effectiveFrom, 'effective_from_gameweek_id' => $gameweekId,
                            'ranking_system' => self::RANKING_SYSTEM, 'ranking_as_of' => $rankingAsOf, 'ranking_position' => $item['rank'],
                            'reason' => $reason,
                        ]);
                    }
                    $categorized++;
                    $exists = $this->db->fetch('SELECT price FROM fantasy_player_prices WHERE season_id = ? AND player_id = ?', [$seasonId, $item['player_id']]);
                    if ($exists === null) {
                        $price = $initial[$item['player_id']];
                        $this->db->insert('fantasy_player_prices', ['season_id' => $seasonId, 'player_id' => $item['player_id'], 'price' => $price, 'category_code' => $code]);
                        $this->db->insert('fantasy_player_price_history', [
                            'season_id' => $seasonId, 'player_id' => $item['player_id'], 'old_price' => null, 'new_price' => $price,
                            'change_amount' => 0, 'kind' => 'INITIAL', 'reason' => 'Počáteční cena z pořadí ' . ($item['rank'] ?? '–') . ' (' . $rankingAsOf . ')',
                        ]);
                        $priced++;
                    } else {
                        $this->db->query('UPDATE fantasy_player_prices SET category_code = ? WHERE season_id = ? AND player_id = ?', [$code, $seasonId, $item['player_id']]);
                    }
                }
            }

            return ['categorized' => $categorized, 'priced' => $priced, 'changed' => $changed, 'ranking_as_of' => $rankingAsOf];
        });
    }

    /**
     * Počáteční ceny: podle pořadí v kategorii. V Tactical Five se u hráčů s dostatkem ověřených dat smíchá 70 % ceny
     * podle žebříčku a 30 % ceny podle OVR (skills zahrnují formu i výkon na pozicích). Cenu podle OVR dostane hráč
     * z téže sady cen, takže součet cen – a tím i rozpočet – zůstává stejný.
     *
     * @param array<string, list<array{player_id: int, rank: int|null}>> $byCategory
     * @param array<string, array<string, mixed>> $cats
     * @return array<int, int>
     */
    private function initialPrices(int $seasonId, array $byCategory, array $cats): array
    {
        $prices = [];
        foreach ($byCategory as $code => $list) {
            usort($list, static fn (array $a, array $b): int => ($a['rank'] ?? PHP_INT_MAX) <=> ($b['rank'] ?? PHP_INT_MAX));
            $n = count(array_filter($list, static fn (array $x): bool => $x['rank'] !== null));
            foreach ($list as $i => $item) {
                $prices[$item['player_id']] = self::initialPrice($cats[$code]['price_min'], $cats[$code]['price_max'], $item['rank'] === null ? null : $i, $n);
            }
        }
        $mode = json_decode((string) ($this->db->fetch('SELECT rules_json FROM fantasy_seasons WHERE id = ?', [$seasonId])['rules_json'] ?? '{}'), true)['game_mode'] ?? null;
        $ovr = $mode !== \App\Fantasy\Tactical\Positions::MODE ? [] : array_map('intval', array_column($this->db->fetchAll('SELECT player_id, ovr FROM fantasy_player_skills WHERE ovr IS NOT NULL'), 'ovr', 'player_id'));
        $ovr = array_intersect_key($ovr, $prices);
        if (count($ovr) < 8) {
            return $prices;
        }
        $pool = array_values(array_intersect_key($prices, $ovr));
        rsort($pool);
        $order = array_keys($ovr);
        usort($order, static fn (int $a, int $b): int => [$ovr[$b], $prices[$b], $a] <=> [$ovr[$a], $prices[$a], $b]);
        foreach ($order as $i => $p) {
            $prices[$p] = Money::clampPrice((int) round(0.7 * $prices[$p] + 0.3 * $pool[$i]));
        }

        return $prices;
    }

    /** Lineární rozložení v rámci kategorie: index 0 (nejlepší) = max, poslední = min. Bez pořadí = min. */
    public static function initialPrice(int $min, int $max, ?int $index, int $count): int
    {
        if ($index === null || $count <= 1) {
            return Money::clampPrice($index === null ? $min : $max);
        }
        $price = $max - intdiv(($max - $min) * $index, $count - 1);

        return max($min, Money::clampPrice($price));
    }
}
