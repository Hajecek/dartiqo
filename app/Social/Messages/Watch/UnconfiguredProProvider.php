<?php

declare(strict_types=1);

namespace App\Social\Messages\Watch;

/**
 * Profesionální zápasy (PDC, WDF…) bez napojeného poskytovatele živých dat.
 * Záměrně nevrací žádné zápasy: aplikace ukáže, že zdroj není dostupný, a nic si nevymýšlí.
 * Poskytovatele napojíš třídou implementující WatchProvider se zdrojem `pro` a jejím zápisem ve WatchProviders.
 */
final class UnconfiguredProProvider implements WatchProvider
{
    public function source(): string
    {
        return 'pro';
    }

    public function available(): bool
    {
        return false;
    }

    public function label(): string
    {
        return 'Profesionální zápasy';
    }

    public function shareable(int $viewer): array
    {
        return [];
    }

    public function match(string $ref, int $sharer): ?array
    {
        return null;
    }
}
