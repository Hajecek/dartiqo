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

    /** Karty, které simulace nepoužívá (potřebují dočasnou sestavu / ruční volbu hráče). */
    public const UNSIMULATED_CHIPS = ['MONEY_BOOST', 'FREE_PASS'];

    public function __construct(public readonly string $kind, private readonly Rng $rng)
    {
    }

    public function label(): string
    {
        return self::LABELS[$this->kind];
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
            self::AGGRESSIVE => 5,
            self::CONSERVATIVE => 0,
            self::RANDOM => $this->rng->int(0, $free),
            default => $free,
        };
    }

    /** Body penalizace za placený přestup, které strategie bere v úvahu (agresivní je podceňuje). */
    public function penaltyWeight(): float
    {
        return $this->kind === self::AGGRESSIVE ? 0.4 : 1.0;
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
