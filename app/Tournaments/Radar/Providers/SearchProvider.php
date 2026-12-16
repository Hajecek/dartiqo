<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

use App\Tournaments\Radar\DiscoveryResult;

/** Provider, který z vyhledávacího dotazu najde turnaje nebo URL. */
interface SearchProvider extends Provider
{
    /** @param array<string, mixed> $query řádek tournament_search_queries (+ `text` s časovým vymezením) */
    public function search(array $query, ?int $jobId = null): DiscoveryResult;
}
