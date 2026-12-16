<?php

declare(strict_types=1);

namespace App\Social\Messages\Watch;

/**
 * Zdroj zápasů pro Watch Together. Každý zdroj vrací zápas ve stejném tvaru (viz WatchMatch),
 * karta a tipování jsou na zdroji nezávislé. Nový poskytovatel = nová třída + řádek ve WatchProviders.
 */
interface WatchProvider
{
    /** Klíč zdroje (`social_watch_shares.source`). */
    public function source(): string;

    /** Je zdroj napojený a dodává skutečná data? Nenapojený zdroj nic nesdílí. */
    public function available(): bool;

    /** Krátký popis zdroje pro výběr v aplikaci. */
    public function label(): string;

    /**
     * Zápasy, které hráč teď může sdílet.
     *
     * @return list<array<string, mixed>> zápasy ve tvaru WatchMatch
     */
    public function shareable(int $viewer): array;

    /**
     * Aktuální stav zápasu; `$sharer` = kdo ho sdílel (zdroj ověří, že k němu smí). Null = zápas není (nebo k němu nesmí).
     *
     * @return array<string, mixed>|null
     */
    public function match(string $ref, int $sharer): ?array;
}
