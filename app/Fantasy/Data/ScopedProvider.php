<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Poskytovatel, kterého jde omezit na vybrané zdroje registru (OpenAI web search s filtrem domén).
 * Orchestrátor tak nejdřív prohledá primární zdroje a sekundární použije jen jako doplnění.
 */
interface ScopedProvider extends DataProvider
{
    /** @param list<string> $sourceCodes kódy zdrojů z pro_data_sources v pořadí priority */
    public function withSources(array $sourceCodes): static;

    /** @return list<string> */
    public function scope(): array;
}
