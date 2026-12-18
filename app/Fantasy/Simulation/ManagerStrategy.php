<?php

declare(strict_types=1);

namespace App\Fantasy\Simulation;

/**
 * Typ simulovaného manažera. Rozhoduje jen z veřejných údajů kola (cena, kategorie, účast, forma z minulých kol,
 * stav rotace vlastního klubu) – stejně jako skutečný uživatel. Server pak každou změnu ověří stejně jako z aplikace.
 */
final class ManagerStrategy
{
    public const FAVOURITES = 'FAVOURITES';
    public const BALANCED = 'BALANCED';
    public const FORM = 'FORM';
    public const VALUE = 'VALUE';
    public const RANDOM = 'RANDOM';
    public const AGGRESSIVE = 'AGGRESSIVE';
    public const CONSERVATIVE = 'CONSERVATIVE';
    public const LATE_ENTRY = 'LATE_ENTRY';
    public const SKIPPER = 'SKIPPER';

    public const ALL = [self::FAVOURITES, self::BALANCED, self::FORM, self::VALUE, self::RANDOM, self::AGGRESSIVE, self::CONSERVATIVE, self::LATE_ENTRY, self::SKIPPER];

    public const LABELS = [
        self::FAVOURITES => 'Výběr favoritů', self::BALANCED => 'Vyvážená strategie', self::FORM => 'Podle aktuální formy',
        self::VALUE => 'Poměr ceny a výkonu', self::RANDOM => 'Náhodný výběr', self::AGGRESSIVE => 'Agresivní obchodování',
        self::CONSERVATIVE => 'Konzervativní obchodování', self::LATE_ENTRY => 'Vstup v polovině sezóny', self::SKIPPER => 'Vynechávání kol',
    ];

    // Tactical Five
    public const CAPTAIN_HEAVY = 'CAPTAIN_HEAVY';
    public const POWER_HEAVY = 'POWER_HEAVY';
    public const FINISHER_HEAVY = 'FINISHER_HEAVY';
    public const SNIPER_HEAVY = 'SNIPER_HEAVY';
    public const WARRIOR_HEAVY = 'WARRIOR_HEAVY';
    public const EVEN_SPLIT = 'EVEN_SPLIT';
    public const BEST_VALUE = 'BEST_VALUE';
    public const BEST_BUDGET = 'BEST_BUDGET';
    public const PATIENT = 'PATIENT';
    public const ACTIVE_TRADER = 'ACTIVE_TRADER';

    public const TACTICAL = [self::CAPTAIN_HEAVY, self::POWER_HEAVY, self::FINISHER_HEAVY, self::SNIPER_HEAVY, self::WARRIOR_HEAVY, self::EVEN_SPLIT, self::BEST_VALUE, self::BEST_BUDGET, self::PATIENT, self::ACTIVE_TRADER,
        self::RANDOM, self::LATE_ENTRY, self::SKIPPER];

    public const TACTICAL_LABELS = [
        self::CAPTAIN_HEAVY => 'Drahý Captain, levní specialisté', self::POWER_HEAVY => 'Drahý Power, zbytek vyrovnaný', self::FINISHER_HEAVY => 'Silný Finisher', self::SNIPER_HEAVY => 'Silný Sniper',
        self::WARRIOR_HEAVY => 'Silný Warrior', self::EVEN_SPLIT => 'Vyrovnaná sestava', self::BEST_VALUE => 'Nejlepší poměr ceny a výkonu', self::BEST_BUDGET => 'Nejlepší možný tým do rozpočtu',
        self::PATIENT => 'Dlouhodobé držení, minimum přestupů', self::ACTIVE_TRADER => 'Agresivní přestupy', self::RANDOM => 'Náhodný výběr', self::LATE_ENTRY => 'Vstup v polovině sezóny', self::SKIPPER => 'Vynechávání kol',
    ];

    /** Karty, které simulace nepoužívá (potřebují dočasnou sestavu / ruční volbu hráče). */
    public const UNSIMULATED_CHIPS = ['MONEY_BOOST', 'FREE_PASS'];

    public function __construct(public readonly string $kind, private readonly Rng $rng)
    {
    }

    public function label(): string
    {
        return self::LABELS[$this->kind] ?? self::TACTICAL_LABELS[$this->kind];
    }

    /** Kolo, ve kterém manažer vstoupí do sezóny. */
    public function joinsAt(int $rounds): int
    {
        return $this->kind === self::LATE_ENTRY ? intdiv($rounds, 2) + 1 : 1;
    }

    /** Vynechá toto kolo úplně (nepřihlásí se – ani povinné výměny)? První tým staví vždy. */
    public function skips(bool $hasTeam): bool
    {
        return $hasTeam && $this->kind === self::SKIPPER && $this->rng->chance(0.35);
    }

    /** Kolik dobrovolných přestupů nad rámec povinných udělá (už po první uzávěrce). */
    public function maxVoluntary(int $free): int
    {
        return match ($this->kind) {
            self::AGGRESSIVE, self::ACTIVE_TRADER => 5,
            self::CONSERVATIVE, self::PATIENT => 0,
            self::RANDOM => $this->rng->int(0, $free),
            default => $free,
        };
    }

    /** Body penalizace za placený přestup, které strategie bere v úvahu (agresivní je podceňuje). */
    public function penaltyWeight(): float
    {
        return in_array($this->kind, [self::AGGRESSIVE, self::ACTIVE_TRADER], true) ? 0.4 : 1.0;
    }

    /**
     * Ohodnocení hráče (větší = lepší) z veřejných údajů.
     *
     * @param array{price: int, form: float|null, expected: float, mult: float} $p
     */
    public function score(array $p): float
    {
        $form = $p['form'] ?? $p['expected'];

        return match ($this->kind) {
            self::FAVOURITES => $p['price'] / 1_000_000,
            self::FORM, self::AGGRESSIVE => $form * $p['mult'],
            self::VALUE => $form * $p['mult'] / max(1.0, $p['price'] / 1_000_000) * 10,
            self::RANDOM => $this->rng->float() * 10,
            default => (0.5 * $form + 0.5 * $p['expected']) * $p['mult'],
        };
    }

    /**
     * Hodnota hráče na pozici podle stylu (Tactical Five). $points = veřejně očekávané body, $price v £M.
     * „Silná“ pozice = manažer na ni chce výrazně lepšího hráče, i když to nemusí být nejlepší tah.
     */
    public function positional(string $position, float $points, float $price): float
    {
        // Manažer nehodnotí přesně podle modelu: vlastní odhad ±12 %
        $points *= 1 + 0.24 * ($this->rng->float() - 0.5);
        $heavy = ['CAPTAIN_HEAVY' => 'CAPTAIN', 'POWER_HEAVY' => 'POWER', 'FINISHER_HEAVY' => 'FINISHER', 'SNIPER_HEAVY' => 'SNIPER', 'WARRIOR_HEAVY' => 'WARRIOR'][$this->kind] ?? null;

        return match (true) {
            $heavy !== null => $points * ($heavy === $position ? 3.0 : 1.0),
            $this->kind === self::EVEN_SPLIT => $points - 2.0 * max(0.0, abs($price - 20) - 5),
            $this->kind === self::BEST_VALUE => $points / sqrt(max(3.0, $price)) * 4,
            $this->kind === self::RANDOM => $this->rng->float() * 10,
            default => $points,
        };
    }

    /** Odhad bodů pro kapitána a karty (vždy z formy, bez ohledu na styl výběru). @param array{form: float|null, expected: float, mult: float} $p */
    public function expected(array $p): float
    {
        return ($p['form'] ?? $p['expected']) * $p['mult'];
    }

    /** Používá role? */
    public function usesRoles(): bool
    {
        return !in_array($this->kind, [self::SKIPPER], true);
    }

    /**
     * Kterou kartu v kole zapnout (nebo null).
     *
     * @param list<string> $available kódy karet použitelných teď
     */
    public function chip(array $available, bool $major, bool $hasHotUnderdog, int $sequence): ?string
    {
        $available = array_values(array_diff($available, self::UNSIMULATED_CHIPS));
        if ($available === []) {
            return null;
        }
        $has = static fn (string $c): bool => in_array($c, $available, true);

        return match ($this->kind) {
            self::CONSERVATIVE => null,
            self::AGGRESSIVE => $has('TRIPLE_CAPTAIN') ? 'TRIPLE_CAPTAIN' : ($has('ALL_IN') ? 'ALL_IN' : ($hasHotUnderdog && $has('GIANT_KILLER') ? 'GIANT_KILLER' : ($has('MAXIMUM_STORM') ? 'MAXIMUM_STORM' : null))),
            self::RANDOM => $this->rng->chance(0.1) ? $this->rng->pick($available) : null,
            default => match (true) {
                $major && $has('TRIPLE_CAPTAIN') => 'TRIPLE_CAPTAIN',
                $major && $has('ALL_IN') => 'ALL_IN',
                $major && $has('MAXIMUM_STORM') => 'MAXIMUM_STORM',
                $hasHotUnderdog && $has('GIANT_KILLER') && $sequence > 3 => 'GIANT_KILLER',
                default => null,
            },
        };
    }
}
