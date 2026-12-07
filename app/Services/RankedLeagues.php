<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Ligy rankedu. Hráč v lize sbírá body 0–100. Na stovce postoupí, pod nulou sestoupí.
 * Čistá logika bez databáze, ať jde pravidla otestovat samostatně.
 *
 * Pořadí lig (tier): 0 Bronz, 1 Stříbro, 2 Zlato, 3 Platina, 4 Diamant, 5 Mistr, 6 Legenda.
 * Legenda nemá strop: body rostou dál a určují pořadí nejlepších.
 */
final class RankedLeagues
{
    /** Aktuální sezóna. Nová sezóna začne s čistou tabulkou, starší pořadí zůstane v historii. */
    public const SEASON = 1;
    public const SEASON_NAME = 'Sezóna 1';

    /** Body potřebné k postupu do vyšší ligy. */
    public const PROMOTE_AT = 100;
    /** S kolika body začíná hráč po sestupu, ať nespadne hned znovu. */
    public const RELEGATED_POINTS = 70;
    /** Kolik zápasů po postupu nejde sestoupit. */
    public const SHIELD_MATCHES = 3;
    /** Soupeře hledáme nejdřív v okolí tolika lig. */
    public const MATCH_RANGE = 1;

    public const LEAGUES = [
        ['key' => 'bronze', 'name' => 'Bronz'],
        ['key' => 'silver', 'name' => 'Stříbro'],
        ['key' => 'gold', 'name' => 'Zlato'],
        ['key' => 'platinum', 'name' => 'Platina'],
        ['key' => 'diamond', 'name' => 'Diamant'],
        ['key' => 'master', 'name' => 'Mistr'],
        ['key' => 'legend', 'name' => 'Legenda'],
    ];

    public static function top(): int
    {
        return count(self::LEAGUES) - 1;
    }

    public static function clampTier(int $tier): int
    {
        return max(0, min(self::top(), $tier));
    }

    public static function key(int $tier): string
    {
        return self::LEAGUES[self::clampTier($tier)]['key'];
    }

    public static function name(int $tier): string
    {
        return self::LEAGUES[self::clampTier($tier)]['name'];
    }

    /** @return array{tier:int,points:int,peakTier:int,played:int,wins:int,losses:int,streak:int,shield:int} */
    public static function fresh(): array
    {
        return ['tier' => 0, 'points' => 0, 'peakTier' => 0, 'played' => 0, 'wins' => 0, 'losses' => 0, 'streak' => 0, 'shield' => 0];
    }

    /**
     * Body za výhru. Silnější soupeř dá víc, slabší míň. Série tří a víc výher přidá bonus.
     */
    public static function winPoints(int $tier, int $opponentTier, int $streak): int
    {
        $gap = self::clampTier($opponentTier) - self::clampTier($tier);
        $points = max(10, min(40, 25 + 5 * $gap));
        if ($streak >= 2) {
            $points += 5;
        }

        return $points;
    }

    /**
     * Body za prohru. Prohra se silnějším bolí míň. V Bronzu se ztrácí polovina, ať začátečníci nepadají na nulu.
     */
    public static function lossPoints(int $tier, int $opponentTier): int
    {
        $gap = self::clampTier($opponentTier) - self::clampTier($tier);
        $points = max(8, min(32, 20 - 4 * $gap));
        if (self::clampTier($tier) === 0) {
            $points = intdiv($points + 1, 2);
        }

        return $points;
    }

    /**
     * Započítá jeden zápas. Vrací nové pořadí a co se stalo.
     *
     * @param array{tier:int,points:int,peakTier:int,played:int,wins:int,losses:int,streak:int,shield:int} $standing
     * @return array{standing: array{tier:int,points:int,peakTier:int,played:int,wins:int,losses:int,streak:int,shield:int}, delta:int, event:?string}
     */
    public static function apply(array $standing, bool $won, int $opponentTier): array
    {
        $tier = self::clampTier((int) $standing['tier']);
        $points = max(0, (int) $standing['points']);
        $streak = (int) $standing['streak'];
        $shield = max(0, (int) $standing['shield']);
        $event = null;

        if ($won) {
            $delta = self::winPoints($tier, $opponentTier, max(0, $streak));
            $points += $delta;
            $streak = $streak > 0 ? $streak + 1 : 1;
            if ($tier < self::top() && $points >= self::PROMOTE_AT) {
                $tier++;
                $points -= self::PROMOTE_AT;
                $shield = self::SHIELD_MATCHES;
                $event = 'promoted';
            } elseif ($shield > 0) {
                $shield--;
            }
        } else {
            $delta = -self::lossPoints($tier, $opponentTier);
            $points += $delta;
            $streak = $streak < 0 ? $streak - 1 : -1;
            if ($points < 0) {
                if ($tier > 0 && $shield === 0) {
                    $tier--;
                    $points = self::RELEGATED_POINTS;
                    $event = 'relegated';
                } else {
                    $event = $tier > 0 ? 'shielded' : null;
                    $points = 0;
                }
            }
            if ($shield > 0) {
                $shield--;
            }
        }

        $next = [
            'tier' => $tier,
            'points' => $points,
            'peakTier' => max((int) $standing['peakTier'], $tier),
            'played' => (int) $standing['played'] + 1,
            'wins' => (int) $standing['wins'] + ($won ? 1 : 0),
            'losses' => (int) $standing['losses'] + ($won ? 0 : 1),
            'streak' => $streak,
            'shield' => $shield,
        ];

        return ['standing' => $next, 'delta' => $delta, 'event' => $event];
    }

    /** @return list<array<string, mixed>> */
    public static function catalog(): array
    {
        $list = [];
        foreach (self::LEAGUES as $tier => $league) {
            $list[] = [
                'tier' => $tier,
                'key' => $league['key'],
                'name' => $league['name'],
                'promoteAt' => $tier < self::top() ? self::PROMOTE_AT : null,
                'canRelegate' => $tier > 0,
            ];
        }

        return $list;
    }

    /**
     * Pořadí pro API.
     *
     * @param array<string, mixed> $standing
     * @return array<string, mixed>
     */
    public static function present(array $standing): array
    {
        $tier = self::clampTier((int) $standing['tier']);

        return [
            'tier' => $tier,
            'league' => self::key($tier),
            'leagueName' => self::name($tier),
            'points' => (int) $standing['points'],
            'promoteAt' => $tier < self::top() ? self::PROMOTE_AT : null,
            'peakTier' => self::clampTier((int) $standing['peakTier']),
            'played' => (int) $standing['played'],
            'wins' => (int) $standing['wins'],
            'losses' => (int) $standing['losses'],
            'streak' => (int) $standing['streak'],
            'shield' => (int) $standing['shield'],
        ];
    }
}
