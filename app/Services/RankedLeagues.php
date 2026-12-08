<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Ligy rankedu. Každá liga má tři úrovně: III, II a I. Začíná se v Bronzu III.
 * V úrovni hráč sbírá body od nuly do hranice úrovně: Bronz III 100, Bronz II 150 a odstup roste s každou úrovní až na Mistr I 3 670.
 * Na hranici postoupí o úroveň (z I do další ligy na III), pod nulou sestoupí o úroveň (z III do předchozí ligy na I).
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

    /** Body potřebné k postupu z Bronzu III. */
    public const PROMOTE_AT = 100;
    /** O kolik bodů víc chce Bronz II než Bronz III, bez růstu odstupu. */
    public const PROMOTE_STEP = 40;
    /**
     * Růst odstupu: hranice je PROMOTE_AT + PROMOTE_STEP·s + PROMOTE_GROWTH·s², kde s je pořadí úrovně od Bronzu III.
     * Odstupy tak jdou +50, +70, +90 … a Mistr I chce 3 670. Legenda nemá strop.
     */
    public const PROMOTE_GROWTH = 10;
    /** Úrovně v lize. Nejnižší je 3, nejvyšší 1. */
    public const DIVISIONS = 3;
    /** Body po sestupu do Bronzu III. Jinde se začíná na RELEGATED_SHARE procentech hranice nové úrovně. */
    public const RELEGATED_POINTS = 70;
    /** Po sestupu se začíná na tolika procentech hranice nové úrovně, ať hráč nespadne hned znovu. */
    public const RELEGATED_SHARE = 70;
    /** Kolik zápasů po postupu do nové ligy nejde sestoupit. */
    public const SHIELD_MATCHES = 3;
    /** Každá 180 v zápase přidá body, nejvýš do stropu. */
    public const BONUS_180 = 2;
    public const BONUS_180_MAX = 6;
    /** Zavírání se hodnotí až od tolika pokusů na double, ať jeden šťastný pokus nerozhoduje. */
    public const CHECKOUT_MIN_ATTEMPTS = 4;
    /** Od tohoto procenta zavírání bonus. */
    public const CHECKOUT_GOOD = 40;
    public const CHECKOUT_GOOD_POINTS = 4;
    /** Pod tímto procentem zavírání postih. */
    public const CHECKOUT_POOR = 20;
    public const CHECKOUT_POOR_POINTS = 3;
    /** Prohra s bonusy vezme vždycky aspoň tolik bodů. */
    public const LOSS_MIN = 2;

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

    /** Body na postup z dané úrovně. Odstup mezi úrovněmi roste o 2·PROMOTE_GROWTH, Legenda nemá strop. */
    public static function promoteAt(int $tier, int $division): ?int
    {
        $tier = self::clampTier($tier);
        if (!self::hasDivisions($tier)) {
            return null;
        }

        $step = self::step($tier, self::clampDivision($tier, $division));

        return self::PROMOTE_AT + self::PROMOTE_STEP * $step + self::PROMOTE_GROWTH * $step * $step;
    }

    /** Hranice úrovní ligy v pořadí III, II, I. Legenda žádné nemá. */
    public static function leagueThresholds(int $tier): array
    {
        if (!self::hasDivisions($tier)) {
            return [];
        }
        $list = [];
        for ($division = self::DIVISIONS; $division >= 1; $division--) {
            $list[] = self::promoteAt($tier, $division);
        }

        return $list;
    }

    /** Body po sestupu do dané úrovně: RELEGATED_SHARE procent její hranice. */
    public static function relegatedPoints(int $tier, int $division): int
    {
        $limit = self::promoteAt($tier, $division) ?? self::promoteAt(self::top() - 1, 1);

        return intdiv($limit * self::RELEGATED_SHARE, 100);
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
     * Výkon hráče v zápase z jeho hodů: počet 180, zavřené legy a pokusy na double.
     * Pokus je šipka hozená ve chvíli, kdy šlo zavřít jedním doublem (stejně jako MatchStats).
     *
     * @param list<array<string, mixed>> $visits návštěvy online zápasu
     * @return array{scores180:int, checkouts:int, attempts:int}
     */
    public static function performance(array $visits, int $slot, string $outRule = 'double'): array
    {
        $result = ['scores180' => 0, 'checkouts' => 0, 'attempts' => 0];
        foreach ($visits as $visit) {
            if ((int) ($visit['player'] ?? -1) !== $slot) {
                continue;
            }
            $score = (int) ($visit['score'] ?? 0);
            $bust = (bool) ($visit['bust'] ?? false);
            if ($score === 180) {
                $result['scores180']++;
            }
            if ($visit['checkout'] ?? false) {
                $result['checkouts']++;
            }
            if ($outRule !== 'double' || !isset($visit['remaining'])) {
                continue;
            }
            $left = $bust ? (int) $visit['remaining'] : (int) $visit['remaining'] + $score;
            foreach ((array) ($visit['darts'] ?? []) as $dart) {
                if ($left === 50 || ($left >= 2 && $left <= 40 && $left % 2 === 0)) {
                    $result['attempts']++;
                }
                $left -= (int) ($dart['score'] ?? 0);
                if ($left <= 1) {
                    break;
                }
            }
        }

        return $result;
    }

    /**
     * Bonusy a postihy za výkon: 180 a procento zavírání.
     *
     * @param array{scores180:int, checkouts:int, attempts:int} $performance
     * @return list<array{kind:string, points:int, count?:int, percent?:float}>
     */
    public static function bonuses(array $performance): array
    {
        $list = [];
        $count180 = max(0, (int) ($performance['scores180'] ?? 0));
        if ($count180 > 0) {
            $list[] = ['kind' => '180', 'points' => min(self::BONUS_180_MAX, $count180 * self::BONUS_180), 'count' => $count180];
        }
        $attempts = max(0, (int) ($performance['attempts'] ?? 0));
        if ($attempts >= self::CHECKOUT_MIN_ATTEMPTS) {
            $percent = round(max(0, (int) ($performance['checkouts'] ?? 0)) / $attempts * 100, 1);
            if ($percent >= self::CHECKOUT_GOOD) {
                $list[] = ['kind' => 'checkout', 'points' => self::CHECKOUT_GOOD_POINTS, 'percent' => $percent];
            } elseif ($percent < self::CHECKOUT_POOR) {
                $list[] = ['kind' => 'checkout', 'points' => -self::CHECKOUT_POOR_POINTS, 'percent' => $percent];
            }
        }

        return $list;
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
     * @return array{standing: array<string, int>, delta:int, base:int, bonuses:list<array<string, mixed>>, event:string}
     */
    public static function void(array $standing): array
    {
        return ['standing' => $standing, 'delta' => 0, 'base' => 0, 'bonuses' => [], 'event' => 'void'];
    }

    /**
     * Započítá jeden zápas. Vrací nové pořadí a co se stalo.
     * `promoted` a `relegated` platí pro úroveň i ligu, změnu ligy pozná klient z `tier`.
     * Bonusy za výkon se přičtou k výsledku. Prohru jen zmírní, vždycky vezme aspoň LOSS_MIN bodů.
     *
     * @param array<string, int> $standing
     * @param list<array{kind:string, points:int}> $bonuses výstup bonuses()
     * @return array{standing: array{tier:int,division:int,points:int,peakTier:int,peakDivision:int,played:int,wins:int,losses:int,streak:int,shield:int}, delta:int, base:int, bonuses:list<array<string, mixed>>, event:?string}
     */
    public static function apply(array $standing, bool $won, int $opponentTier, array $bonuses = []): array
    {
        $extra = array_sum(array_map(static fn (array $b): int => (int) $b['points'], $bonuses));
        $tier = self::clampTier((int) $standing['tier']);
        $division = self::clampDivision($tier, (int) ($standing['division'] ?? self::DIVISIONS));
        $points = max(0, (int) $standing['points']);
        $streak = (int) $standing['streak'];
        $shield = max(0, (int) $standing['shield']);
        $event = null;

        if ($won) {
            $base = self::winPoints($tier, $opponentTier, max(0, $streak));
            $delta = $base + $extra;
            $points += $delta;
            $streak = $streak > 0 ? $streak + 1 : 1;
            $limit = self::promoteAt($tier, $division);
            if (self::hasDivisions($tier) && $limit !== null && $points >= $limit) {
                $points -= $limit;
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
            $base = -self::lossPoints($tier, $opponentTier);
            $delta = min(-self::LOSS_MIN, $base + $extra);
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
                    if (self::hasDivisions($tier) && $division < self::DIVISIONS) {
                        $division++;
                    } else {
                        $tier--;
                        $division = 1;
                    }
                    $points = self::relegatedPoints($tier, $division);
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

        return ['standing' => $next, 'delta' => $delta, 'base' => $base, 'bonuses' => $bonuses, 'event' => $event];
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
                'promoteAt' => self::promoteAt($tier, self::DIVISIONS),
                'thresholds' => self::leagueThresholds($tier),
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
            'promoteAt' => self::promoteAt($tier, $division),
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
