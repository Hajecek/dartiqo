<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Adaptér poskytovatele profesionálních dat. Fantasy Engine zná jen toto rozhraní, takže GPT web search,
 * licencované API (DartConnect, DartsAPI, Sportradar…) nebo testovací fixtures jsou zaměnitelné
 * a bodovací engine se při změně poskytovatele nemění.
 *
 * Každá metoda vrací surová data podle Schemas a seznam URL, které poskytovatel skutečně otevřel (citations).
 * Poskytovatel nic neukládá ani neověřuje – to dělá DataValidator.
 * Nedostupnost (chybí licence, klíč, rozpočet) se hlásí výjimkou ProviderUnavailable / BudgetExceeded.
 */
interface DataProvider
{
    public const MODE_RESULTS = 'results';
    public const MODE_DRAW = 'draw';
    public const MODE_STATS = 'stats';

    /** Kód zdroje v pro_data_sources. */
    public function sourceCode(): string;

    /** Krátký popis rozsahu běhu do logu (např. „web search: pdpa.co.uk“). */
    public function describe(): string;

    /**
     * Zápasy turnaje: výsledky (MODE_RESULTS), losování bez výsledků (MODE_DRAW) nebo doplnění statistik (MODE_STATS).
     *
     * @param array<string, mixed> $tournament řádek pro_tournaments
     * @param list<string> $rounds jen tato kola (prázdné = všechna); velké turnaje se sbírají po částech kvůli limitu výstupu
     * @return array{data: array<string, mixed>, citations: list<string>, model: string|null}
     */
    public function matchResults(array $tournament, ?int $jobId = null, bool $priority = false, array $rounds = [], string $mode = self::MODE_RESULTS): array;

    /**
     * Startovní listina; $withdrawalsOnly = jen změny (odhlášení, náhradníci) proti známé listině.
     *
     * @param array<string, mixed> $tournament řádek pro_tournaments
     * @return array{data: array<string, mixed>, citations: list<string>, model: string|null}
     */
    public function entryList(array $tournament, ?int $jobId = null, bool $priority = false, bool $withdrawalsOnly = false): array;

    /** @return array{data: array<string, mixed>, citations: list<string>, model: string|null} */
    public function seasonCalendar(int $season, ?int $jobId = null, bool $priority = false): array;

    /** @return array{data: array<string, mixed>, citations: list<string>, model: string|null} */
    public function rankings(string $system, ?int $jobId = null, bool $priority = false): array;
}
