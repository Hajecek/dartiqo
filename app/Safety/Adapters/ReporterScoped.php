<?php

declare(strict_types=1);

namespace App\Safety\Adapters;

/** Adaptér obsahu, který smí nahlásit jen omezený okruh hráčů (např. účastníci soukromé konverzace). */
interface ReporterScoped
{
    public function canReport(int $reporterId, string $id): bool;
}
