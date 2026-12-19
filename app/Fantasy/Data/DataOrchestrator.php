<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * FantasyDataOrchestrator: pro každý typ údaje vybere zdroje podle matice priorit a spustí sběr.
 *
 *  1. API s klíčem (Darts API, DartConnect), která jsou dostupná a daný údaj umí – jinak se přeskočí.
 *  2. Web search omezený na PRIMÁRNÍ zdroje typu údaje (PDC, PDPA, DartConnect…).
 *  3. Sekundární zdroje jen jako doplnění: když primární běh nic nepřinesl, selhal,
 *     nebo když je potřeba nezávislé potvrzení (verify_pending_results).
 *
 * Každý běh je samostatný import, takže primární a sekundární sběr se mohou navzájem potvrdit.
 */
final class DataOrchestrator
{
    public function __construct(
        private readonly SourceRegistry $registry,
        private readonly FantasyDataCollector $collector,
        private readonly SeasonCalendarImporter $calendar,
        private readonly RankingImporter $rankings,
        private readonly ScopedProvider $search,
        /** @var list<DataProvider> API s klíčem nebo licencí v pořadí, v jakém se zkoušejí */
        private readonly array $apis = [],
        private readonly int $cooldownHours = 0,
    ) {
    }

    /**
     * @param list<string> $rounds
     * @param (callable(): bool)|null $satisfied sbírat zdroj po zdroji, dokud podmínka neplatí (ověření: nejdřív API zdarma, placené hledání jen na zbytek)
     * @return array{runs: list<array<string, mixed>>, total: array<string, int>}
     */
    public function results(int $tournamentId, ?int $jobId = null, bool $priority = false, array $rounds = [], string $mode = DataProvider::MODE_RESULTS, bool $corroborate = false, ?callable $satisfied = null): array
    {
        $type = match ($mode) {
            DataProvider::MODE_DRAW => 'draws',
            DataProvider::MODE_STATS => 'statistics',
            default => 'results',
        };

        // Kola omezují jen placené hledání; API pojmenuje totéž kolo jinak (LAST_64 × ROUND_2) a vrací turnaj celý
        return $this->run($type, fn (DataProvider $p): array => $this->collector->collectMatchResults($tournamentId, $p, $jobId, $priority, in_array($p, $this->apis, true) ? [] : $rounds, $mode),
            $satisfied !== null ? static fn (array $s): bool => $satisfied() : static fn (array $s): bool => $s['created'] + $s['confirmed'] + $s['corrected'] > 0, $corroborate && $satisfied === null);
    }

    /** @return array{runs: list<array<string, mixed>>, total: array<string, int>} */
    public function entryList(int $tournamentId, ?int $jobId = null, bool $priority = false, bool $withdrawalsOnly = false): array
    {
        return $this->run($withdrawalsOnly ? 'withdrawals' : 'entry_lists', fn (DataProvider $p): array => $this->collector->collectEntryList($tournamentId, $p, $jobId, $priority, $withdrawalsOnly),
            static fn (array $s): bool => $s['upserted'] > 0 || $s['list_status'] === 'NOT_PUBLISHED');
    }

    /** Kalendář: PDPA, potom kontrola proti PDC (obojí primární), sekundární jen při selhání. */
    public function seasonCalendar(int $season, ?int $jobId = null, bool $priority = false, string $type = 'calendar'): array
    {
        $plan = $this->registry->plan($type);
        $plan['primary'] = $this->registry->awake($plan['primary'], $this->cooldownHours);
        $runs = [];
        $ok = false;
        $calendarUseful = static fn (array $s): bool => ($s['created'] ?? 0) + ($s['confirmed'] ?? 0) + ($s['updated'] ?? 0) > 0;
        // Každý primární zdroj zvlášť, aby se kalendář potvrdil dvěma nezávislými sběry
        foreach ($plan['primary'] as $code) {
            $runs[] = $this->attempt([$code], fn (DataProvider $p): array => $this->calendar->collect($season, $p, $jobId, $priority), null, $calendarUseful);
            $ok = $ok || (($runs[count($runs) - 1]['summary']['created'] ?? 0) + ($runs[count($runs) - 1]['summary']['confirmed'] ?? 0) + ($runs[count($runs) - 1]['summary']['updated'] ?? 0)) > 0;
        }
        if (!$ok && $plan['secondary'] !== []) {
            $runs[] = $this->attempt($plan['secondary'], fn (DataProvider $p): array => $this->calendar->collect($season, $p, $jobId, $priority), null, $calendarUseful);
        }

        return $this->finish($type, $runs);
    }

    public function rankings(string $system, ?int $jobId = null, bool $priority = false): array
    {
        $type = $system === 'tour_card_holders' ? 'tour_cards' : 'rankings';

        return $this->run($type, fn (DataProvider $p): array => $this->rankings->collect($system, $p, $jobId, $priority),
            static fn (array $s): bool => $s['stored'] > 0);
    }

    /**
     * @param callable(DataProvider): array<string, mixed> $collect
     * @param callable(array<string, mixed>): bool $useful
     * @return array{runs: list<array<string, mixed>>, total: array<string, int>}
     */
    private function run(string $dataType, callable $collect, callable $useful, bool $corroborate = false): array
    {
        $plan = $this->registry->plan($dataType);
        $plan['primary'] = $this->registry->awake($plan['primary'], $this->cooldownHours);
        $runs = [];
        $done = false;
        foreach ($this->apis as $api) {
            if ($done || !in_array($api->sourceCode(), $plan['primary'], true) || !method_exists($api, 'available') || !$api->available()
                || (method_exists($api, 'supports') && !$api->supports($dataType))) {
                continue;
            }
            $run = $this->attempt(null, $collect, $api);
            $runs[] = $run;
            $done = $run['ok'] && $useful($run['summary']);
        }
        // Darts API je jen API: web search na jeho stránkách nic nehledá
        $plan['primary'] = array_values(array_diff($plan['primary'], ['dartsapi']));
        if (!$done && $plan['primary'] !== []) {
            $run = $this->attempt($plan['primary'], $collect, null, $useful);
            $runs[] = $run;
            $done = $run['ok'] && $useful($run['summary']);
        }
        if ((!$done || $corroborate) && $plan['secondary'] !== []) {
            $runs[] = $this->attempt($plan['secondary'], $collect, null, $useful);
        }

        return $this->finish($dataType, $runs);
    }

    /**
     * @param list<array<string, mixed>> $runs
     * @return array{runs: list<array<string, mixed>>, total: array<string, int>}
     */
    private function finish(string $dataType, array $runs): array
    {
        if ($runs === []) {
            throw new ProviderUnavailable('Pro typ údaje ' . $dataType . ' není povolený žádný zdroj.', false);
        }
        $failed = array_filter($runs, static fn (array $r): bool => !$r['ok']);
        if (count($failed) === count($runs)) {
            // Všechny běhy selhaly: rozpočet má přednost (úloha se odloží), jinak první chyba
            foreach ($failed as $f) {
                if ($f['exception'] instanceof BudgetExceeded) {
                    throw $f['exception'];
                }
            }
            throw $failed[array_key_first($failed)]['exception'];
        }

        return ['runs' => array_map(static fn (array $r): array => array_diff_key($r, ['exception' => true]), $runs), 'total' => $this->total($runs)];
    }

    /**
     * @param list<string>|null $codes
     * @return array{scope: list<string>, ok: bool, summary: array<string, mixed>, error: string|null, exception: \Throwable|null}
     */
    private function attempt(?array $codes, callable $collect, ?DataProvider $provider = null, ?callable $useful = null): array
    {
        $provider ??= $this->search->withSources($codes ?? []);
        try {
            $summary = $collect($provider);
            if ($codes !== null && isset($summary['import_id'])) {
                $this->recordHealth($codes, (int) $summary['import_id'], $useful === null || $useful($summary));
            }

            return ['scope' => $codes ?? [$provider->sourceCode()], 'ok' => true, 'summary' => $summary, 'error' => null, 'exception' => null];
        } catch (BudgetExceeded $e) {
            return ['scope' => $codes ?? [], 'ok' => false, 'summary' => [], 'error' => $e->getMessage(), 'exception' => $e];
        } catch (ProviderUnavailable $e) {
            if ($codes === null) {
                $this->registry->recordResult($provider->sourceCode(), false, $e->getMessage());
            }

            return ['scope' => $codes ?? [$provider->sourceCode()], 'ok' => false, 'summary' => [], 'error' => $e->getMessage(), 'exception' => $e];
        }
    }

    /**
     * Stav zdrojů pro administraci: úspěch = běh přinesl použitelná data a odpověď zdroj citovala;
     * neúspěch = zdroj byl v rozsahu, ale data z něj nepřišla (typicky JS web, který vyhledávač neindexuje).
     *
     * @param list<string> $codes
     */
    private function recordHealth(array $codes, int $importId, bool $useful): void
    {
        $cited = [];
        foreach ((array) json_decode((string) $this->registry->importCitations($importId), true) as $u) {
            $s = is_string($u) ? $this->registry->forUrl($u) : null;
            if ($s !== null) {
                $cited[$s['code']] = true;
            }
        }
        foreach ($codes as $c) {
            if ($useful && isset($cited[$c])) {
                $this->registry->recordResult($c, true);
            } else {
                $this->registry->recordResult($c, false, ($useful ? 'Odpověď zdroj necitovala' : 'Bez použitelných dat') . ' (import ' . $importId . ').');
            }
        }
    }

    /**
     * @param list<array{ok: bool, summary: array<string, mixed>}> $runs
     * @return array<string, int>
     */
    private function total(array $runs): array
    {
        $t = [];
        foreach ($runs as $r) {
            foreach ($r['summary'] as $k => $v) {
                if (is_int($v) && $k !== 'import_id') {
                    $t[$k] = ($t[$k] ?? 0) + $v;
                }
            }
        }

        return $t;
    }
}
