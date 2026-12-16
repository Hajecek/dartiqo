<?php

declare(strict_types=1);

namespace App\Social\Messages;

/**
 * Čísla jednoho hráče z uloženého logu zápasu (`matches.log`, který skládá server přes MatchStats).
 * Sčítatelné hodnoty (body, šipky, first 9), aby šly průměry počítat vážené přes víc zápasů.
 */
final class MatchLogStats
{
    /**
     * @param array<string, mixed> $log
     * @return array{points:int,darts:int,first9Points:int,first9Darts:int,scores180:int,bestCheckout:?int,checkouts:int,checkoutAttempts:int,bestLegDarts:?int,legsWon:int,setsWon:?int,result:string}|null
     */
    public static function owner(array $log): ?array
    {
        $players = is_array($log['players'] ?? null) ? $log['players'] : [];
        foreach ($players as $index => $player) {
            if (is_array($player) && ($player['kind'] ?? '') === 'owner') {
                return self::player($log, $player, (int) ($player['position'] ?? $index));
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $log
     * @param array<string, mixed> $player
     * @return array{points:int,darts:int,first9Points:int,first9Darts:int,scores180:int,bestCheckout:?int,checkouts:int,checkoutAttempts:int,bestLegDarts:?int,legsWon:int,setsWon:?int,result:string}
     */
    private static function player(array $log, array $player, int $position): array
    {
        $stats = is_array($player['stats'] ?? null) ? $player['stats'] : [];
        $first9Points = 0;
        $first9Darts = 0;
        $opening = [];
        foreach (is_array($log['visits'] ?? null) ? $log['visits'] : [] as $visit) {
            if (!is_array($visit) || (int) ($visit['player'] ?? -1) !== $position) {
                continue;
            }
            $key = (int) ($visit['set'] ?? 1) . ':' . (int) ($visit['leg'] ?? 1);
            $opening[$key] = ($opening[$key] ?? 0) + 1;
            if ($opening[$key] <= 3) {
                $first9Points += (int) ($visit['score'] ?? 0);
                $first9Darts += is_array($visit['darts'] ?? null) ? count($visit['darts']) : 0;
            }
        }

        return [
            'points' => (int) ($stats['points'] ?? 0),
            'darts' => (int) ($stats['darts'] ?? 0),
            'first9Points' => $first9Points,
            'first9Darts' => $first9Darts,
            'scores180' => (int) ($stats['scores180'] ?? 0),
            'bestCheckout' => isset($stats['bestCheckout']) ? (int) $stats['bestCheckout'] : null,
            'checkouts' => (int) ($stats['checkouts'] ?? 0),
            'checkoutAttempts' => (int) ($stats['checkoutAttempts'] ?? 0),
            'bestLegDarts' => isset($stats['bestLegDarts']) ? (int) $stats['bestLegDarts'] : null,
            'legsWon' => (int) ($player['legsWon'] ?? 0),
            'setsWon' => isset($player['setsWon']) ? (int) $player['setsWon'] : null,
            'result' => (string) ($player['result'] ?? 'none'),
        ];
    }

    /** Prázdný součet pro aggregate(). @return array<string, mixed> */
    public static function empty(): array
    {
        return ['matches' => 0, 'wins' => 0, 'points' => 0, 'darts' => 0, 'first9Points' => 0, 'first9Darts' => 0,
            'scores180' => 0, 'bestCheckout' => null, 'checkouts' => 0, 'checkoutAttempts' => 0, 'bestLegDarts' => null];
    }

    /** @param array<string, mixed> $sum @param array<string, mixed> $line z owner() */
    public static function add(array $sum, array $line, bool $won): array
    {
        $sum['matches']++;
        $sum['wins'] += $won ? 1 : 0;
        foreach (['points', 'darts', 'first9Points', 'first9Darts', 'scores180', 'checkouts', 'checkoutAttempts'] as $key) {
            $sum[$key] += (int) $line[$key];
        }
        if ($line['bestCheckout'] !== null) {
            $sum['bestCheckout'] = max((int) ($sum['bestCheckout'] ?? 0), (int) $line['bestCheckout']);
        }
        if ($line['bestLegDarts'] !== null) {
            $sum['bestLegDarts'] = $sum['bestLegDarts'] === null ? (int) $line['bestLegDarts'] : min((int) $sum['bestLegDarts'], (int) $line['bestLegDarts']);
        }

        return $sum;
    }

    /** Součet → čísla pro klienta. @param array<string, mixed> $sum @return array<string, mixed> */
    public static function finish(array $sum): array
    {
        return [
            'matches' => $sum['matches'],
            'wins' => $sum['wins'],
            'losses' => $sum['matches'] - $sum['wins'],
            'winRate' => $sum['matches'] > 0 ? round($sum['wins'] / $sum['matches'] * 100, 1) : null,
            'average' => $sum['darts'] > 0 ? round($sum['points'] / $sum['darts'] * 3, 2) : null,
            'first9Average' => $sum['first9Darts'] > 0 ? round($sum['first9Points'] / $sum['first9Darts'] * 3, 2) : null,
            'scores180' => $sum['scores180'],
            'bestCheckout' => $sum['bestCheckout'],
            'checkoutPercent' => $sum['checkoutAttempts'] > 0 ? round($sum['checkouts'] / $sum['checkoutAttempts'] * 100, 1) : null,
            'bestLegDarts' => $sum['bestLegDarts'],
        ];
    }

    /** @param array<string, mixed> $log */
    public static function title(array $log): string
    {
        $c = is_array($log['config'] ?? null) ? $log['config'] : [];
        if (($c['mode'] ?? 'x01') !== 'x01') {
            return (string) ($log['title'] ?? 'Zápas');
        }

        return Battles\BattleView::title([
            'startingScore' => (int) ($c['startingScore'] ?? 501),
            'outRule' => (string) ($c['outRule'] ?? 'double'),
            'legsToWin' => (int) ($c['legsToWin'] ?? 1),
            'setsToWin' => (int) ($c['setsToWin'] ?? 1),
            'format' => (string) ($c['format'] ?? 'firstTo'),
        ]);
    }
}
