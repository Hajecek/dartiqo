<?php

declare(strict_types=1);

namespace App\Fantasy\Tactical;

/**
 * Player Skills 0–99 a OVR – deterministicky z ověřených zápasů. Skills nikdy nepřidávají body.
 *
 * Každý ukazatel = 70 % posledních 20 zápasů (novější váží víc) + 30 % dlouhodobě (až 60 zápasů). Ukazatele se převedou na
 * percentil vůči ostatním hráčům, složí podle vah a výsledek je opět pořadí mezi hráči (0–99). Pod 8 zápasů s potřebnou
 * statistikou nebo pod 8 srovnatelných hráčů je dovednost null („LIMITED DATA“) – nic se nedomýšlí.
 */
final class SkillEngine
{
    public const VERSION = 'v1';
    public const MIN_MATCHES = 8;
    public const MIN_PLAYERS = 8;
    public const OVR = ['leadership' => 0.25, 'power' => 0.15, 'finishing' => 0.15, 'accuracy' => 0.20, 'winning' => 0.25];
    public const WEIGHTS = [
        'leadership' => ['base_points' => 0.40, 'consistency' => 0.20, 'progress' => 0.20, 'recent' => 0.10, 'stability' => 0.10],
        'power' => ['per_leg' => 0.50, 'per_match' => 0.30, 'trend' => 0.20],
        'finishing' => ['per_leg' => 0.55, 'per_match' => 0.15, 'big_fish' => 0.10, 'consistency' => 0.20],
        'accuracy' => ['average' => 0.50, 'over_95' => 0.15, 'over_100' => 0.15, 'over_105' => 0.05, 'consistency' => 0.15],
        'winning' => ['wins' => 0.30, 'legs' => 0.20, 'progress' => 0.15, 'opponents' => 0.15, 'titles' => 0.05, 'form' => 0.15],
    ];

    /**
     * @param array<int, int> $rankings player_id => pozice v žebříčku (síla soupeře)
     * @return array<int, array{skills: array<string, int|null>, ovr: int|null, sample: int, inputs: array<string, array<string, float>|null>}>
     */
    public static function compute(MatchHistory $history, array $rankings): array
    {
        $raw = [];
        foreach ($history->players as $p => $rows) {
            $raw[$p] = [
                'leadership' => self::leadership($rows), 'power' => self::power($rows), 'finishing' => self::finishing($rows),
                'accuracy' => self::accuracy($rows), 'winning' => self::winning($rows, $rankings),
            ];
        }
        $skills = [];
        foreach (self::WEIGHTS as $skill => $weights) {
            $pool = array_filter(array_map(static fn (array $r): ?array => $r[$skill], $raw), static fn (?array $v): bool => $v !== null);
            if (count($pool) < self::MIN_PLAYERS) {
                continue;
            }
            $score = array_fill_keys(array_keys($pool), 0.0);
            foreach ($weights as $metric => $w) {
                foreach (Stats::percentiles(array_map(static fn (array $m): float => round($m[$metric], 6), $pool)) as $p => $pct) {
                    $score[$p] += $w * $pct;
                }
            }
            foreach (Stats::percentiles(array_map(static fn (float $v): float => round($v, 6), $score)) as $p => $pct) {
                $skills[$p][$skill] = (int) round(99 * $pct);
            }
        }
        $out = [];
        foreach ($history->players as $p => $rows) {
            $s = [];
            $ovr = 0.0;
            foreach (self::OVR as $skill => $w) {
                $s[$skill] = $skills[$p][$skill] ?? null;
                $ovr = $ovr === null || $s[$skill] === null ? null : $ovr + $w * $s[$skill];
            }
            $out[$p] = ['skills' => $s, 'ovr' => $ovr === null ? null : (int) round($ovr), 'sample' => min(20, count($rows)),
                'inputs' => array_map(static fn (?array $m): ?array => $m === null ? null : array_map(static fn (float $v): float => round($v, 3), $m), $raw[$p])];
        }

        return $out;
    }

    /** 70 % posledních 20, 30 % dlouhodobě. @param list<float> $v */
    private static function blend(array $v): float
    {
        return 0.7 * Stats::recencyMean(array_slice($v, 0, 20)) + 0.3 * Stats::mean($v);
    }

    /** @param list<array<string, mixed>> $rows @return array<string, float>|null */
    private static function leadership(array $rows): ?array
    {
        $base = MatchHistory::column($rows, 'base');
        if (count($base) < self::MIN_MATCHES) {
            return null;
        }

        return ['base_points' => self::blend($base), 'consistency' => -Stats::sd(array_slice($base, 0, 20)), 'progress' => self::blend(MatchHistory::progress($rows)),
            'recent' => Stats::mean(array_slice($base, 0, 10)), 'stability' => Stats::mean($base)];
    }

    /** @param list<array<string, mixed>> $rows @return array<string, float>|null */
    private static function power(array $rows): ?array
    {
        $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['180'] !== null && ($r['legs'] ?? 0) > 0));
        if (count($rows) < self::MIN_MATCHES) {
            return null;
        }
        $perLeg = array_map(static fn (array $r): float => $r['180'] / $r['legs'], $rows);

        return ['per_leg' => self::blend($perLeg), 'per_match' => self::blend(MatchHistory::column($rows, '180')), 'trend' => Stats::mean(array_slice($perLeg, 0, 6)) - Stats::mean($perLeg)];
    }

    /** @param list<array<string, mixed>> $rows @return array<string, float>|null */
    private static function finishing(array $rows): ?array
    {
        $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['ton'] !== null && $r['170'] !== null && $r['legs_won'] !== null));
        if (count($rows) < self::MIN_MATCHES) {
            return null;
        }
        $high = array_map(static fn (array $r): float => $r['ton'] + $r['170'], $rows);
        // Podíl na vyhraný leg z celku vzorku (zápas bez vyhraného legu nic neříká)
        $rate = static function (array $part): float {
            $legs = array_sum(array_column($part, 'legs_won'));

            return $legs > 0 ? (array_sum(array_column($part, 'ton')) + array_sum(array_column($part, '170'))) / $legs : 0.0;
        };

        return ['per_leg' => 0.7 * $rate(array_slice($rows, 0, 20)) + 0.3 * $rate($rows), 'per_match' => self::blend($high), 'big_fish' => Stats::mean(MatchHistory::column($rows, '170')),
            'consistency' => self::blend(array_map(static fn (float $h): float => $h > 0 ? 1.0 : 0.0, $high))];
    }

    /** @param list<array<string, mixed>> $rows @return array<string, float>|null */
    private static function accuracy(array $rows): ?array
    {
        $avg = MatchHistory::column($rows, 'average');
        if (count($avg) < self::MIN_MATCHES) {
            return null;
        }
        $over = static fn (float $min): float => self::blend(array_map(static fn (float $a): float => $a >= $min ? 1.0 : 0.0, $avg));

        return ['average' => self::blend($avg), 'over_95' => $over(95), 'over_100' => $over(100), 'over_105' => $over(105), 'consistency' => -Stats::sd(array_slice($avg, 0, 20))];
    }

    /** @param list<array<string, mixed>> $rows @param array<int, int> $rankings @return array<string, float>|null */
    private static function winning(array $rows, array $rankings): ?array
    {
        if (count($rows) < self::MIN_MATCHES) {
            return null;
        }
        $won = array_map(static fn (array $r): float => $r['won'] ? 1.0 : 0.0, $rows);
        $legs = array_values(array_filter($rows, static fn (array $r): bool => ($r['legs'] ?? 0) > 0));
        $quality = $weight = 0.0;
        foreach (array_slice($rows, 0, 30) as $r) {
            // Výhra nad výše postaveným soupeřem váží víc; neznámé pořadí = 100.
            $w = 1 / sqrt(max(1, $rankings[$r['opponent']] ?? 100));
            $weight += $w;
            $quality += $r['won'] ? $w : 0.0;
        }

        return ['wins' => self::blend($won), 'legs' => $legs === [] ? 0.5 : self::blend(array_map(static fn (array $r): float => $r['legs_won'] / $r['legs'], $legs)), 'progress' => self::blend(MatchHistory::progress($rows)),
            'opponents' => $quality / $weight, 'titles' => (float) count(array_filter($rows, static fn (array $r): bool => $r['final'] && $r['won'])), 'form' => Stats::mean(array_slice($won, 0, 10))];
    }
}
