<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

use App\Tournaments\Radar\DiscoveryResult;

/** Provider, který zpracuje známý zdroj (web, kalendář, RSS). */
interface SourceProvider extends Provider
{
    /** @param array<string, mixed> $source řádek tournament_sources */
    public function scan(array $source, ?int $jobId = null): DiscoveryResult;
}
