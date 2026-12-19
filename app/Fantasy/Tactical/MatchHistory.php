<?php

declare(strict_types=1);

namespace App\Fantasy\Tactical;

use App\Core\Database;
use App\Fantasy\Scoring\ScoringEngine;

/**
 * Odehrané zápasy z důvěryhodných zdrojů (TRUSTED) – hráčů od nejnovějšího (nejvýš 60 na hráče) s body všech pozic podle zadané matice.
 * Bere jen zápasy dokončené do okamžiku $until – výpočet k datu tak nikdy nevidí budoucí výsledky.
 *
 * Chybějící statistika zůstává null. Když klíčová statistika chybí u víc než 20 % zápasů, počítá se celé srovnání
 * bez ní (událost vypnutá všem, pozice podle řádku FALLBACK) – hráč není horší jen proto, že údaj zdroj neuvedl.
 */
final class MatchHistory
{
    /**
     * Zápasy pro přehledy a doporučení (dovednosti, forma, poslední výsledky): ověřené, a k nim výsledky z databází zápasů,
     * i když je ještě nepotvrdil druhý zdroj. Body, ceny po kole ani odměny tuto podmínku nepoužívají – ty berou jen VERIFIED.
     */
    public const TRUSTED = "(m.verification_status = 'VERIFIED' OR (m.verification_status = 'PROVISIONAL' AND m.source_id IN (SELECT id FROM pro_data_sources WHERE code IN ('dartsapi', 'dartscores', 'mastercaller', 'wikipedia'))))";

    private const LIMIT = 60;
    private const MIN_COVERAGE = 0.8;

    /** @var array<int, list<array<string, mixed>>> player_id => zápasy */
    public readonly array $players;
    /** @var list<string> události vypnuté pro nedostatečné pokrytí */
    public readonly array $disabled;

    public function __construct(Database $db, string $until, PositionScoring $scoring)
    {
        $rows = $db->fetchAll(
            "SELECT * FROM (SELECT x.*, ROW_NUMBER() OVER (PARTITION BY x.player_id ORDER BY x.played_at DESC, x.id DESC) rn FROM (
                SELECT m.id, m.tournament_id, m.round_code, m.result_type, m.format, m.best_of_legs, m.best_of_sets, t.category, COALESCE(m.finished_at, m.scheduled_at, m.updated_at) played_at,
                    IF(side.s = 'A', m.player_a_id, m.player_b_id) player_id, IF(side.s = 'A', m.player_b_id, m.player_a_id) opponent_id, (m.winner = IF(side.s = 'A', 'PLAYER_A', 'PLAYER_B')) won,
                    IF(side.s = 'A', m.legs_a, m.legs_b) legs_for, IF(side.s = 'A', m.legs_b, m.legs_a) legs_against
                FROM pro_matches m JOIN pro_tournaments t ON t.id = m.tournament_id JOIN (SELECT 'A' s UNION ALL SELECT 'B') side
                WHERE m.status = 'FINISHED' AND m.result_type = 'PLAYED' AND " . self::TRUSTED . " AND m.player_b_id IS NOT NULL AND COALESCE(m.finished_at, m.scheduled_at, m.updated_at) <= ?
             ) x) y WHERE rn <= " . self::LIMIT . ' ORDER BY player_id, rn', [$until]
        );
        $stats = [];
        foreach ($db->fetchAll(
            "SELECT s.* FROM pro_match_statistics s JOIN pro_matches m ON m.id = s.match_id WHERE m.status = 'FINISHED' AND " . self::TRUSTED . " AND COALESCE(m.finished_at, m.scheduled_at, m.updated_at) <= ?", [$until]
        ) as $s) {
            $stats[(int) $s['match_id']][(int) $s['player_id']] = $s;
        }
        $n = count($rows);
        $have = array_fill_keys(array_unique(array_values(PositionScoring::EVENT_STAT)), 0);
        foreach ($rows as $r) {
            foreach ($have as $col => $_) {
                $have[$col] += ($stats[(int) $r['id']][(int) $r['player_id']][$col] ?? null) !== null ? 1 : 0;
            }
        }
        $disabled = [];
        foreach (PositionScoring::EVENT_STAT as $event => $col) {
            if ($n > 0 && $have[$col] < $n * self::MIN_COVERAGE) {
                $disabled[] = $event;
            }
        }
        $this->disabled = $disabled;
        $rules = $scoring->engineRules();
        $required = array_diff(array_unique(array_values(array_diff_key(PositionScoring::EVENT_STAT, array_flip($disabled)))), ['nine_darters']);
        $out = [];
        foreach ($rows as $r) {
            $p = (int) $r['player_id'];
            $s = $stats[(int) $r['id']][$p] ?? null;
            $o = $stats[(int) $r['id']][(int) $r['opponent_id']] ?? null;
            $legsWon = $s['legs_won'] ?? $r['legs_for'];
            $legsLost = $o['legs_won'] ?? $r['legs_against'];
            $complete = $s !== null && array_filter($required, static fn (string $c): bool => $s[$c] === null) === [];
            $factor = ScoringEngine::normalization($rules, $r);
            $events = $complete ? ScoringEngine::matchEvents($rules, $r, $s, (bool) $r['won'], $r['round_code'] === 'FINAL', $disabled) : [];
            $num = static fn (string $c): ?float => ($s[$c] ?? null) === null ? null : (float) $s[$c];
            $out[$p][] = [
                'tournament' => (int) $r['tournament_id'], 'category' => (string) $r['category'], 'opponent' => (int) $r['opponent_id'], 'won' => (bool) $r['won'], 'final' => $r['round_code'] === 'FINAL',
                'legs_won' => $legsWon === null ? null : (int) $legsWon, 'legs' => $legsWon === null || $legsLost === null ? null : (int) $legsWon + (int) $legsLost,
                'average' => $num('average'), '180' => $num('maximums_180'), 'ton' => $num('checkouts_100_169'), '170' => $num('checkouts_170'), 'checkout_pct' => $num('checkout_pct'),
                // null = zápas bez potřebných statistik, do bodového srovnání nevstupuje
                'base' => $complete ? $scoring->basePoints($events, $factor) : null,
                'positions' => $complete ? array_map('array_sum', $scoring->points($events, $factor, $disabled)) : null,
            ];
        }
        $this->players = $out;
    }

    /** Hodnoty klíče ze zápasů, kde údaj je. @param list<array<string, mixed>> $rows @return list<float> */
    public static function column(array $rows, string $key): array
    {
        return array_map('floatval', array_values(array_filter(array_column($rows, $key), static fn (mixed $v): bool => $v !== null)));
    }

    /** Počty zápasů v turnajích od nejnovějšího. @param list<array<string, mixed>> $rows @return list<float> */
    public static function progress(array $rows): array
    {
        $by = [];
        foreach ($rows as $r) {
            $by[$r['tournament']] = ($by[$r['tournament']] ?? 0) + 1;
        }

        return array_map('floatval', array_values($by));
    }
}
