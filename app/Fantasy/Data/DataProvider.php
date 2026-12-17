<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Adaptér poskytovatele profesionálních dat. Fantasy Engine zná jen toto rozhraní, takže GPT jde
 * později doplnit nebo nahradit klasickým šipkařským API bez přepisu enginu.
 *
 * Každá metoda vrací surová data podle Schemas a seznam URL, které poskytovatel skutečně otevřel (citations).
 * Poskytovatel nic neukládá ani neověřuje – to dělá DataValidator.
 */
interface DataProvider
{
    /** Kód zdroje v pro_data_sources. */
    public function sourceCode(): string;

    /**
     * @param array<string, mixed> $tournament řádek pro_tournaments
     * @param list<string> $rounds jen tato kola (prázdné = všechna); velké turnaje se sbírají po částech kvůli limitu výstupu
     * @return array{data: array<string, mixed>, citations: list<string>, model: string|null}
     */
    public function matchResults(array $tournament, ?int $jobId = null, bool $priority = false, array $rounds = []): array;

    /**
     * @param array<string, mixed> $tournament řádek pro_tournaments
     * @return array{data: array<string, mixed>, citations: list<string>, model: string|null}
     */
    public function entryList(array $tournament, ?int $jobId = null, bool $priority = false): array;
}
