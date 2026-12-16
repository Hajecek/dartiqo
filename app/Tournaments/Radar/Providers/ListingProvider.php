<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

/**
 * Zdroj s veřejným přehledem turnajů, který se čte přímo (bez AI) jako jeden zdroj.
 * Jeho další adresy se jako samostatné zdroje nepřidávají a jeho turnaje se ověřují novým čtením přehledu.
 */
interface ListingProvider extends SourceProvider
{
    /** Patří adresa k tomuto webu (a nemá se přidávat jako samostatný zdroj)? */
    public static function handles(?string $url): bool;

    /** Adresa hlavního zdroje v katalogu. */
    public static function sourceUrl(): string;

    /** Ověření: první stránka přehledu jde načíst; vrací počet řádků. */
    public function probe(): int;
}
