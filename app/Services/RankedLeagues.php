<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Ligy rankedu. Každá liga má tři úrovně: III, II a I. Začíná se v Bronzu III.
 * V úrovni hráč sbírá body 0–100. Na stovce postoupí o úroveň (z I do další ligy na III),
 * pod nulou sestoupí o úroveň (z III do předchozí ligy na I).
 * Čistá logika bez databáze, ať jde pravidla otestovat samostatně.
 *
 * Pořadí lig (tier): 0 Bronz, 1 Stříbro, 2 Zlato, 3 Platina, 4 Diamant, 5 Mistr, 6 Legenda.
 * Legenda nemá úrovně ani strop: body rostou dál a určují pořadí nejlepších.
 */
final class RankedLeagues
{
    /** Aktuální sezóna. Nová sezóna začne s čistou tabulkou, starší pořadí zůstane v historii. */
    public const SEASON = 1;
    public const SEASON_NAME = 'Sezóna 1';

    /** Body potřebné k postupu o úroveň výš. */
    public const PROMOTE_AT = 100;
    /** Úrovně v lize. Nejnižší je 3, nejvyšší 1. */
    public const DIVISIONS = 3;
    /** S kolika body začíná hráč po sestupu, ať nespadne hned znovu. */
    public const RELEGATED_POINTS = 70;
    /** Kolik zápasů po postupu do nové ligy nejde sestoupit. */
    public const SHIELD_MATCHES = 3;
    /**
     * Jak daleko (v ligách) smí být soupeř podle toho, jak dlouho se čeká.
     * Klíč jsou sekundy čekání, hodnota rozdíl lig. Poslední krok pustí kohokoli.
     */
    public const SEARCH_STEPS = [0 => 0, 20 => 1, 45 => 99];

    public const LEAGUES = [
        ['key' => 'bronze', 'name' => 'Bronz'],
        ['key' => 'silver', 'name' => 'Stříbro'],
        ['key' => 'gold', 'name' => 'Zlato'],
        ['key' => 'platinum', 'name' => 'Platina'],
        ['key' => 'diamond', 'name' => 'Diamant'],
        ['key' => 'master', 'name' => 'Mistr'],
        ['key' => 'legend', 'name' => 'Legenda'],
    ];

    /** Povolený rozdíl lig po daném čekání. */
    public static function searchRange(int $waitSeconds): int
    {
        $range = 0;
        foreach (self::SEARCH_STEPS as $after => $gap) {
            if ($waitSeconds >= $after) {
                $range = $gap;
            }
        }

        return $range;
    }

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

    public static function hasDivisions(int $tier): bool
    {
        return self::clampTier($tier) < self::top();
    }

    /** Úroveň v rozsahu 1–3. Legenda má vždy 1. */
    public static function clampDivision(int $tier, int $division): int
    {
        return self::hasDivisions($tier) ? max(1, min(self::DIVISIONS, $division)) : 1;
    }

    /** Pořadové číslo stupně: Bronz III = 0, Bronz I = 2, Stříbro III = 3 … Mistr I = 17, Legenda = 20. */
    public static function step(int $tier, int $division): int
    {
        $tier = self::clampTier($tier);

        return $tier * self::DIVISIONS + (self::DIVISIONS - self::clampDivision($tier, $division));
    }

    public static function roman(int $division): string
    {
        return [1 => 'I', 2 => 'II', 3 => 'III'][$division] ?? '';
    }

    /** Celý název stupně, třeba „Zlato II“. Legenda bez úrovně. */
    public static function title(int $tier, int $division): string
    {
        $tier = self::clampTier($tier);

        return self::hasDivisions($tier) ? self::name($tier) . ' ' . self::roman(self::clampDivision($tier, $division)) : self::name($tier);
    }

    /** @return array{tier:int,division:int,points:int,peakTier:int,peakDivision:int,played:int,wins:int,losses:int,streak:int,shield:int} */
    public static function fresh(): array
    {
        return [
            'tier' => 0, 'division' => self::DIVISIONS, 'points' => 0,
            'peakTier' => 0, 'peakDivision' => self::DIVISIONS,
            'played' => 0, 'wins' => 0, 'losses' => 0, 'streak' => 0, 'shield' => 0,
        ];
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
     * Započítá se výhra, když soupeř odešel? Jen když už skončil aspoň první leg.
     * Odchod hned po startu by jinak šel zneužít k nahrávání bodů z druhého účtu.
     *
     * @param array<string, mixed> $state stav online zápasu
     */
    public static function forfeitCounts(array $state): bool
    {
        return (int) ($state['leg'] ?? 1) > 1 || (int) ($state['set'] ?? 1) > 1;
    }

    /**
     * Nezapočítaná výhra: pořadí se nemění, v historii zůstane záznam s událostí `void`.
     *
     * @param array<string, int> $standing
     * @return array{standing: array<string, int>, delta:int, event:string}
     */
    public static function void(array $standing): array
    {
        return ['standing' => $standing, 'delta' => 0, 'event' => 'void'];
    }

    /**
     * Započítá jeden zápas. Vrací nové pořadí a co se stalo.
     * `promoted` a `relegated` platí pro úroveň i ligu, změnu ligy pozná klient z `tier`.
     *
     * @param array<string, int> $standing
     * @return array{standing: array{tier:int,division:int,points:int,peakTier:int,peakDivision:int,played:int,wins:int,losses:int,streak:int,shield:int}, delta:int, event:?string}
     */
    public static function apply(array $standing, bool $won, int $opponentTier): array
    {
        $tier = self::clampTier((int) $standing['tier']);
        $division = self::clampDivision($tier, (int) ($standing['division'] ?? self::DIVISIONS));
        $points = max(0, (int) $standing['points']);
        $streak = (int) $standing['streak'];
        $shield = max(0, (int) $standing['shield']);
        $event = null;

        if ($won) {
            $delta = self::winPoints($tier, $opponentTier, max(0, $streak));
            $points += $delta;
            $streak = $streak > 0 ? $streak + 1 : 1;
            if (self::hasDivisions($tier) && $points >= self::PROMOTE_AT) {
                $points -= self::PROMOTE_AT;
                $event = 'promoted';
                if ($division > 1) {
                    $division--;
                } else {
                    $tier++;
                    $division = self::hasDivisions($tier) ? self::DIVISIONS : 1;
                    $shield = self::SHIELD_MATCHES;
                }
            } elseif ($shield > 0) {
                $shield--;
            }
        } else {
            $delta = -self::lossPoints($tier, $opponentTier);
            $points += $delta;
            $streak = $streak < 0 ? $streak - 1 : -1;
            if ($points < 0) {
                $bottom = $tier === 0 && $division === self::DIVISIONS;
                if ($bottom) {
                    $points = 0;
                } elseif ($shield > 0) {
                    $event = 'shielded';
                    $points = 0;
                } else {
                    $event = 'relegated';
                    $points = self::RELEGATED_POINTS;
                    if (self::hasDivisions($tier) && $division < self::DIVISIONS) {
                        $division++;
                    } else {
                        $tier--;
                        $division = 1;
                    }
                }
            }
            if ($shield > 0) {
                $shield--;
            }
        }

        $peakTier = (int) ($standing['peakTier'] ?? 0);
        $peakDivision = (int) ($standing['peakDivision'] ?? self::DIVISIONS);
        if (self::step($tier, $division) > self::step($peakTier, $peakDivision)) {
            $peakTier = $tier;
            $peakDivision = $division;
        }

        $next = [
            'tier' => $tier,
            'division' => $division,
            'points' => $points,
            'peakTier' => $peakTier,
            'peakDivision' => self::clampDivision($peakTier, $peakDivision),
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
                'divisions' => self::hasDivisions($tier) ? self::DIVISIONS : 0,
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
        $division = self::clampDivision($tier, (int) ($standing['division'] ?? self::DIVISIONS));
        $peakTier = self::clampTier((int) $standing['peakTier']);

        return [
            'tier' => $tier,
            'division' => self::hasDivisions($tier) ? $division : null,
            'league' => self::key($tier),
            'leagueName' => self::name($tier),
            'title' => self::title($tier, $division),
            'points' => (int) $standing['points'],
            'promoteAt' => $tier < self::top() ? self::PROMOTE_AT : null,
            'peakTier' => $peakTier,
            'peakDivision' => self::hasDivisions($peakTier) ? self::clampDivision($peakTier, (int) ($standing['peakDivision'] ?? 3)) : null,
            'played' => (int) $standing['played'],
            'wins' => (int) $standing['wins'],
            'losses' => (int) $standing['losses'],
            'streak' => (int) $standing['streak'],
            'shield' => (int) $standing['shield'],
        ];
    }
}
