<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

/** Ruční přidání turnaje adminem, organizátorem nebo hráčem (formulář). */
final class ManualImportProvider implements Provider
{
    public function key(): string
    {
        return 'manual_import';
    }

    public function label(): string
    {
        return 'Manual Import';
    }

    public function description(): string
    {
        return 'Ruční přidání z administrace a návrhy hráčů (hráčské vždy přes schválení).';
    }

    public function paid(): bool
    {
        return false;
    }

    public function unavailableReason(): ?string
    {
        return null;
    }
}
