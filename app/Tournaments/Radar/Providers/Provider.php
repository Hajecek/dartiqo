<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

/** Zdroj turnajů. Nový provider = nová třída + řádek v ProviderRegistry; hlavní architektura se nemění. */
interface Provider
{
    public function key(): string;

    public function label(): string;

    public function description(): string;

    /** Placená externí služba (vypnutá jako výchozí, nikdy nutná pro základní běh). */
    public function paid(): bool;

    /** null = připraveno, jinak důvod, proč provider nejde použít (chybí klíč, nastavení). */
    public function unavailableReason(): ?string;
}
