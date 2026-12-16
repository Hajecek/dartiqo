<?php

declare(strict_types=1);

namespace App\Social\Messages\Leagues;

/**
 * Ligová tabulka a statistiky hráčů spočítané jen z dohraných zápasů (výsledky zapsal server z logu zápasu).
 * Pořadí: body, rozdíl legů, vyhrané legy, výhry, vzájemný zápas se neřeší (stejné hodnoty = stejné místo podle id).
 */
final class LeagueTable
{
    /**
     * @param array<string, mixed> $league
     * @param list<array<string, mixed>> $matches
     * @param list<int> $players přihlášení hráči (v tabulce i bez odehraného zápasu)
     * @return list<array<string, mixed>>
     */
    public static function compute(array $league, array $matches, array $players): array
    {
        $win = (int) $league['points_win'];
        $loss = (int) $league['points_loss'];
        $rows = [];
        $add = static function (int $id) use (&$rows): void {
            $rows[$id] ??= [
                'userId' => $id, 'played' => 0, 'won' => 0, 'lost' => 0, 'legsFor' => 0, 'legsAgainst' => 0, 'points' => 0,
                'form' => [], 'averageSum' => 0.0, 'averageCount' => 0, 'scores180' => 0, 'bestCheckout' => null, 'bestLegDarts' => null,
            ];
        };
        foreach ($players as $id) {
            $add((int) $id);
        }
        usort($matches, static fn (array $a, array $b): int => strcmp((string) $a['completed_at'], (string) $b['completed_at']));
        foreach ($matches as $match) {
            if ($match['status'] !== 'completed' || $match['winner_id'] === null) {
                continue;
            }
            $result = json_decode((string) $match['result'], true);
            $result = is_array($result) ? $result : [];
            $home = (int) $match['home_id'];
            $away = (int) $match['away_id'];
            $winner = (int) $match['winner_id'];
            foreach ([[$home, $away], [$away, $home]] as [$me, $them]) {
                $add($me);
                $mine = is_array($result['players'][(string) $me] ?? null) ? $result['players'][(string) $me] : [];
                $theirs = is_array($result['players'][(string) $them] ?? null) ? $result['players'][(string) $them] : [];
                $row = &$rows[$me];
                $row['played']++;
                $won = $winner === $me;
                $row[$won ? 'won' : 'lost']++;
                $row['points'] += $won ? $win : $loss;
                $row['legsFor'] += (int) ($mine['legs'] ?? 0);
                $row['legsAgainst'] += (int) ($theirs['legs'] ?? 0);
                $row['form'][] = $won ? 'W' : 'L';
                if (isset($mine['average']) && $mine['average'] !== null) {
                    $row['averageSum'] += (float) $mine['average'];
                    $row['averageCount']++;
                }
                $row['scores180'] += (int) ($mine['scores180'] ?? 0);
                if (($mine['bestCheckout'] ?? null) !== null) {
                    $row['bestCheckout'] = max((int) $row['bestCheckout'], (int) $mine['bestCheckout']);
                }
                if (($mine['bestLegDarts'] ?? null) !== null) {
                    $row['bestLegDarts'] = $row['bestLegDarts'] === null ? (int) $mine['bestLegDarts'] : min((int) $row['bestLegDarts'], (int) $mine['bestLegDarts']);
                }
                unset($row);
            }
        }
        $out = [];
        foreach ($rows as $row) {
            $row['legDiff'] = $row['legsFor'] - $row['legsAgainst'];
            $row['average'] = $row['averageCount'] > 0 ? round($row['averageSum'] / $row['averageCount'], 2) : null;
            $row['form'] = array_slice($row['form'], -5);
            unset($row['averageSum'], $row['averageCount']);
            $out[] = $row;
        }
        usort($out, static fn (array $a, array $b): int => [$b['points'], $b['legDiff'], $b['legsFor'], $b['won'], -$a['userId']]
            <=> [$a['points'], $a['legDiff'], $a['legsFor'], $a['won'], -$b['userId']]);
        foreach ($out as $i => &$row) {
            $row['position'] = $i + 1;
        }
        unset($row);

        return $out;
    }

    /**
     * Nejlepší hráči ligy ve statistikách (průměr, 180, checkout, nejkratší leg). Bez odehraného zápasu nic.
     *
     * @param list<array<string, mixed>> $table řádky tabulky s `player`
     * @return list<array{key: string, title: string, player: mixed, value: string}>
     */
    public static function leaders(array $table): array
    {
        $out = [];
        $pick = static function (string $key, string $title, callable $value, callable $format, bool $low = false) use ($table, &$out): void {
            $best = null;
            foreach ($table as $row) {
                $v = $value($row);
                if ($v === null || $v === 0 || $v === 0.0) {
                    continue;
                }
                if ($best === null || ($low ? $v < $best[1] : $v > $best[1])) {
                    $best = [$row, $v];
                }
            }
            if ($best !== null) {
                $out[] = ['key' => $key, 'title' => $title, 'player' => $best[0]['player'] ?? null, 'value' => $format($best[1])];
            }
        };
        $pick('average', 'Nejlepší průměr', static fn (array $r): ?float => $r['average'], static fn (float $v): string => number_format($v, 2, ',', ''));
        $pick('scores180', 'Nejvíc 180', static fn (array $r): int => (int) $r['scores180'], static fn (int $v): string => (string) $v);
        $pick('bestCheckout', 'Nejvyšší checkout', static fn (array $r): ?int => $r['bestCheckout'], static fn (int $v): string => (string) $v);
        $pick('bestLegDarts', 'Nejkratší leg', static fn (array $r): ?int => $r['bestLegDarts'], static fn (int $v): string => $v . ' šipek', true);

        return $out;
    }
}
