<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\DeterministicRandom;

/**
 * Formáty turnajů mimo čistý pavouk: skupinová fáze (Grand Slam) a liga večerů s play-off (Premier League).
 * Čisté funkce bez databáze; TournamentEngine z nich staví kola a zápasy.
 */
final class TournamentStages
{
    public const GROUP_SIZE = 4;
    /** Liga 2026: osm hráčů, všichni hrají každý večer. */
    public const LEAGUE_SIZE = 8;
    public const LEAGUE_PLAYOFF = 4;

    /**
     * Výplaty hráčům vyřazeným ve skupině, podle konečného místa ve skupině.
     * Katalog je pojmenovává group_second / group_third, ale ze skupiny postupují dva nejlepší
     * (ti už mají výplatu za osmifinále), takže doslovné „druhé místo“ by nikdy nenastalo.
     * Vyšší z obou částek proto dostane 3. místo, nižší 4. místo.
     */
    public const GROUP_PLACE_KEYS = [3 => 'group_second', 4 => 'group_third'];

    /** Výplaty za konečné místo v ligové tabulce pro hráče, kteří nepostoupili do play-off. */
    public const LEAGUE_PLACE_KEYS = [5 => 'fifth', 6 => 'sixth', 7 => 'seventh', 8 => 'eighth', 9 => 'ninth', 10 => 'tenth'];

    /**
     * Rozpis ligy deseti hráčů (od 2027) na večery 1–15, indexy podle nasazení (0 = nejvýš nasazený):
     * [dva vynechávající, čtyři čtvrtfinále v pořadí pavouku]. Každý hráč vynechá tři večery (nejméně čtyři večery od sebe),
     * každá dvojice se ve čtvrtfinále potká jednou nebo dvakrát a opakovaný zápas nejdřív za čtyři večery.
     */
    public const TEN_PLAYER_NIGHTS = [
        [[1, 2], [[0, 8], [3, 6], [4, 9], [5, 7]]],
        [[3, 8], [[0, 4], [1, 5], [2, 9], [6, 7]]],
        [[0, 6], [[1, 3], [2, 4], [5, 9], [7, 8]]],
        [[4, 7], [[0, 2], [1, 8], [3, 5], [6, 9]]],
        [[5, 9], [[0, 1], [2, 6], [3, 7], [4, 8]]],
        [[1, 3], [[0, 6], [2, 7], [4, 5], [8, 9]]],
        [[0, 2], [[1, 6], [3, 4], [5, 8], [7, 9]]],
        [[6, 8], [[0, 5], [1, 9], [2, 3], [4, 7]]],
        [[7, 9], [[0, 3], [1, 4], [2, 5], [6, 8]]],
        [[4, 5], [[0, 9], [1, 7], [2, 6], [3, 8]]],
        [[0, 3], [[1, 5], [2, 8], [4, 6], [7, 9]]],
        [[1, 8], [[0, 7], [2, 4], [3, 9], [5, 6]]],
        [[2, 6], [[0, 1], [3, 4], [5, 9], [7, 8]]],
        [[4, 9], [[0, 6], [1, 2], [3, 7], [5, 8]]],
        [[5, 7], [[0, 2], [1, 3], [4, 8], [6, 9]]],
    ];

    /** Rozpis skupiny (indexy členů seřazených podle nasazení): každý s každým ve třech kolech. */
    public const GROUP_MATCHDAYS = [
        [[0, 3], [1, 2]],
        [[0, 2], [3, 1]],
        [[0, 1], [2, 3]],
    ];

    /** @param array<string, mixed> $prize */
    public static function structureFor(array $prize): string
    {
        if (isset($prize['night_winner_bonus']) || isset($prize['fifth'])) {
            return 'league';
        }
        foreach (array_keys($prize) as $key) {
            if (str_starts_with((string) $key, 'group_')) {
                return 'groups';
            }
        }

        return 'knockout';
    }

    /**
     * Rozdělení do skupin po čtyřech: z každého koše (podle nasazení) jeden hráč do každé skupiny.
     * Nejvýš nasazení jsou ve skupinách A, B, … v pořadí, ostatní koše se losují.
     *
     * @param list<int> $field seřazené podle nasazení, počet dělitelný 4
     * @return list<list<int>> skupiny, členové seřazení podle koše
     */
    public static function groups(array $field, DeterministicRandom $rng): array
    {
        $count = intdiv(count($field), self::GROUP_SIZE);
        $groups = array_fill(0, $count, []);
        for ($pot = 0; $pot < self::GROUP_SIZE; $pot++) {
            $members = array_slice($field, $pot * $count, $count);
            if ($pot > 0) {
                for ($i = count($members) - 1; $i > 0; $i--) {
                    $j = $rng->int(0, $i);
                    [$members[$i], $members[$j]] = [$members[$j], $members[$i]];
                }
            }
            foreach ($members as $g => $pid) {
                $groups[$g][] = $pid;
            }
        }

        return $groups;
    }

    /**
     * Osmifinále ze skupin: vítěz skupiny proti druhému ze sousední skupiny,
     * vítězové sousedních skupin jsou v opačných polovinách pavouka.
     *
     * @param list<array{0:int,1:int}> $qualified [vítěz, druhý] po skupinách
     * @return list<array{0:int,1:int}>
     */
    public static function knockoutFromGroups(array $qualified): array
    {
        $pairs = [];
        $n = count($qualified);
        for ($g = 0; $g < $n; $g += 2) {
            $pairs[] = [$qualified[$g][0], $qualified[$g + 1][1]];
        }
        for ($g = 0; $g < $n; $g += 2) {
            $pairs[] = [$qualified[$g + 1][0], $qualified[$g][1]];
        }

        return $pairs;
    }

    /**
     * Čtvrtfinále ligového večera jako ve skutečné PL: v každé polovině ligy se každá dvojice potká jednou
     * (kruhový rozpis, hráč 1 pevně, ostatní rotují), poslední večer každé poloviny se páruje podle tabulky.
     *
     * @param list<int> $seeds osm hráčů podle nasazení
     * @param list<int> $standings osm hráčů podle aktuální tabulky (pro večery podle tabulky)
     * @return list<array{0:int,1:int}>
     */
    public static function nightPairs(array $seeds, int $night, int $nights = 16, array $standings = []): array
    {
        if (self::isStandingsNight($night, $nights) && count($standings) === count($seeds)) {
            return self::standingsPairs($standings);
        }
        $half = intdiv($nights, 2);
        $round = $half > 0 && $night > $half ? $night - $half - 1 : $night - 1;

        return self::roundRobinPairs($seeds, $round);
    }

    /**
     * Čtvrtfinále večera ligy deseti hráčů podle pevného rozpisu (večery 1–15; dál se páruje podle tabulky).
     *
     * @param list<int> $seeds deset hráčů podle nasazení
     * @return list<array{0:int,1:int}>
     */
    public static function tenPlayerNightPairs(array $seeds, int $night): array
    {
        [, $pairs] = self::TEN_PLAYER_NIGHTS[($night - 1) % count(self::TEN_PLAYER_NIGHTS)];

        return array_map(static fn (array $p): array => [$seeds[$p[0]], $seeds[$p[1]]], $pairs);
    }

    /**
     * Tabulka po vyřazení: vyřazení hráči jsou vždy pod těmi, kdo hrají dál (i když je později předběhnou v rozdílu legů).
     *
     * @param list<array<string, mixed>> $table
     * @param list<int> $eliminated
     * @return list<array<string, mixed>> řádky s klíčem eliminated
     */
    public static function withEliminated(array $table, array $eliminated): array
    {
        $in = [];
        $out = [];
        foreach ($table as $row) {
            $row['eliminated'] = in_array($row['player_id'], $eliminated, true);
            if ($row['eliminated']) {
                $out[] = $row;
            } else {
                $in[] = $row;
            }
        }

        return array_merge($in, $out);
    }

    /** Večer, kdy se páruje podle tabulky: polovina a konec ligy (ve skutečné PL večery 8 a 16). */
    public static function isStandingsNight(int $night, int $nights): bool
    {
        return $night > 1 && ($night === $nights || $night === intdiv($nights, 2));
    }

    /**
     * Pavouk večera podle tabulky: 1.–8., 4.–5., 2.–7., 3.–6., takže první a druhý se potkají až ve finále večera.
     *
     * @param list<int> $standings
     * @return list<array{0:int,1:int}>
     */
    public static function standingsPairs(array $standings): array
    {
        $n = count($standings);
        $order = [];
        foreach (self::bracketOrder(intdiv($n, 2)) as $i) {
            $order[] = [$standings[$i], $standings[$n - 1 - $i]];
        }

        return $order;
    }

    /** Pořadí nasazených v pavouku, aby se vyšší nasazení potkali co nejpozději: 2 → [0,1], 4 → [0,3,1,2]. @return list<int> */
    private static function bracketOrder(int $count): array
    {
        $order = [0];
        while (count($order) < $count) {
            $size = count($order) * 2;
            $next = [];
            foreach ($order as $i) {
                $next[] = $i;
                $next[] = $size - 1 - $i;
            }
            $order = $next;
        }

        return $order;
    }

    /** @param list<int> $players @return list<array{0:int,1:int}> */
    private static function roundRobinPairs(array $players, int $round): array
    {
        $rest = array_slice($players, 1);
        $shift = $round % count($rest);
        $rotated = array_merge([$players[0]], array_slice($rest, $shift), array_slice($rest, 0, $shift));
        $n = count($rotated);
        $pairs = [];
        for ($i = 0; $i < intdiv($n, 2); $i++) {
            $pairs[] = [$rotated[$i], $rotated[$n - 1 - $i]];
        }

        return $pairs;
    }

    /** Nasazení ligy zpět ze čtvrtfinále prvního večera (rotace 0). @param list<array<string, mixed>> $firstNight */
    public static function leagueSeeds(array $firstNight): array
    {
        usort($firstNight, static fn (array $a, array $b): int => (int) $a['slot'] <=> (int) $b['slot']);
        $top = array_map(static fn (array $m): int => (int) $m['player1_id'], $firstNight);
        $bottom = array_reverse(array_map(static fn (array $m): int => (int) $m['player2_id'], $firstNight));

        return array_merge($top, $bottom);
    }

    /** Členové skupiny v pořadí koše ze zápasů 1. kola skupiny. @param list<array<string, mixed>> $firstRound */
    public static function groupMembers(array $firstRound): array
    {
        usort($firstRound, static fn (array $a, array $b): int => (int) $a['slot'] <=> (int) $b['slot']);
        // 1. kolo: [0 v 3], [1 v 2]
        return [(int) $firstRound[0]['player1_id'], (int) $firstRound[1]['player1_id'], (int) $firstRound[1]['player2_id'], (int) $firstRound[0]['player2_id']];
    }

    /**
     * Tabulka: body, rozdíl legů, vyhrané legy, pak nasazení.
     *
     * @param list<int> $members podle nasazení
     * @param array<int, int> $points body hráčů
     * @param list<array<string, mixed>> $matches odehrané zápasy (pro legy)
     * @return list<array{player_id:int, points:int, played:int, won:int, legs_for:int, legs_against:int}>
     */
    public static function table(array $members, array $points, array $matches): array
    {
        $rows = [];
        foreach ($members as $seed => $pid) {
            $rows[$pid] = ['player_id' => $pid, 'points' => $points[$pid] ?? 0, 'played' => 0, 'won' => 0, 'legs_for' => 0, 'legs_against' => 0, 'seed' => $seed];
        }
        foreach ($matches as $m) {
            if (!in_array($m['status'], ['completed', 'walkover'], true)) {
                continue;
            }
            foreach ([[(int) $m['player1_id'], 'p1_legs', 'p2_legs'], [(int) $m['player2_id'], 'p2_legs', 'p1_legs']] as [$pid, $for, $against]) {
                if (!isset($rows[$pid])) {
                    continue;
                }
                $rows[$pid]['played']++;
                $rows[$pid]['won'] += (int) $m['winner_id'] === $pid ? 1 : 0;
                $rows[$pid]['legs_for'] += (int) $m[$for];
                $rows[$pid]['legs_against'] += (int) $m[$against];
            }
        }
        $rows = array_values($rows);
        usort($rows, static fn (array $a, array $b): int => [$b['points'], $b['legs_for'] - $b['legs_against'], $b['legs_for'], $a['seed']]
            <=> [$a['points'], $a['legs_for'] - $a['legs_against'], $a['legs_for'], $b['seed']]);

        return array_map(static function (array $r): array {
            unset($r['seed']);

            return $r;
        }, $rows);
    }
}
