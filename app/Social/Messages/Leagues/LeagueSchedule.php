<?php

declare(strict_types=1);

namespace App\Social\Messages\Leagues;

/** Rozpis ligy každý s každým (kruhová metoda). Lichý počet hráčů: v každém kole jeden stojí. */
final class LeagueSchedule
{
    /**
     * @param list<int> $players
     * @param int $rounds 1 = jednou, 2 = dvakrát (druhá polovina s prohozeným domácím)
     * @param int $seed pořadí hráčů se zamíchá deterministicky podle semínka (id ligy)
     * @return list<array{round: int, home: int, away: int}>
     */
    public static function roundRobin(array $players, int $rounds, int $seed): array
    {
        $players = array_values(array_unique(array_map('intval', $players)));
        if (count($players) < 2) {
            return [];
        }
        mt_srand($seed);
        for ($i = count($players) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$players[$i], $players[$j]] = [$players[$j], $players[$i]];
        }
        mt_srand();
        if (count($players) % 2 === 1) {
            $players[] = 0;
        }
        $n = count($players);
        $out = [];
        $ring = $players;
        for ($round = 1; $round < $n; $round++) {
            for ($i = 0; $i < intdiv($n, 2); $i++) {
                $a = $ring[$i];
                $b = $ring[$n - 1 - $i];
                if ($a === 0 || $b === 0) {
                    continue;
                }
                // Střídání domácích: v lichých kolech má první z dvojice výhodu, v sudých druhý.
                [$home, $away] = ($round + $i) % 2 === 0 ? [$a, $b] : [$b, $a];
                $out[] = ['round' => $round, 'home' => $home, 'away' => $away];
            }
            // Rotace: první hráč stojí, ostatní se posunou o jedno místo.
            $last = array_pop($ring);
            array_splice($ring, 1, 0, [$last]);
        }
        if ($rounds === 2) {
            $half = $n - 1;
            foreach ($out as $fixture) {
                $out[] = ['round' => $fixture['round'] + $half, 'home' => $fixture['away'], 'away' => $fixture['home']];
            }
        }

        return $out;
    }
}
