<?php

declare(strict_types=1);

namespace App\Fantasy\Simulation;

/**
 * Zdroj dat pro simulaci sezóny. Simulátor z něj staví oddělenou simulační DB; do provozní DB nic nezapisuje.
 *
 * Hráč: key (stabilní klíč), name, country, rank (pořadí žebříčku pro počáteční kategorii a cenu).
 * Kolo: name, major, entries (klíče potvrzených účastníků), matches. Zápas: a, b, round, best_of, legs_a, legs_b,
 * type (PLAYED/WALKOVER/BYE/RETIREMENT), stats_a/stats_b (average, 180, ton, 170, nine – null = údaj chybí).
 */
interface Dataset
{
    /** Krátký popis zdroje do reportu. */
    public function label(): string;

    /** true = smyšlená data modelu (jen na mechaniku a zátěž, nikdy jako sportovní výsledky). */
    public function synthetic(): bool;

    /** @return list<array{key: string, name: string, country: string, rank: int}> */
    public function players(): array;

    /** @return list<array{name: string, major: bool, entries: list<string>, matches: list<array<string, mixed>>}> */
    public function rounds(): array;

    /**
     * Pokrytí dat: kolik kol, zápasů a statistik je k dispozici a co chybí.
     *
     * @return array{rounds: int, matches: int, matches_with_stats: int, stats_complete_pct: float, sufficient: bool, notes: list<string>}
     */
    public function coverage(): array;
}
