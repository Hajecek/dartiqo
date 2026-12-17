<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * GPTWebSearchProvider: OpenAI Responses API + web_search, omezený filtrem domén na zdroje z registru.
 * Bez omezení prohledává všechny povolené domény; withSources() ho zúží (PDCCalendarProvider = tento
 * poskytovatel omezený na pdc, PDPACalendarProvider = na pdpa, FlashscoreResultsProvider = na flashscore…).
 *
 * GPT jen hledá a strukturuje: body, ceny, odměny ani ověření nerozhoduje.
 */
final class OpenAiWebSearchProvider implements ScopedProvider
{
    /** @var list<string> */
    private array $codes = [];

    public function __construct(private readonly OpenAiResponsesClient $client, private readonly SourceRegistry $registry)
    {
    }

    public function sourceCode(): string
    {
        return 'openai_web_search';
    }

    public function withSources(array $sourceCodes): static
    {
        $clone = clone $this;
        $clone->codes = array_values($sourceCodes);

        return $clone;
    }

    public function scope(): array
    {
        return $this->codes;
    }

    public function describe(): string
    {
        return 'web search: ' . implode(', ', $this->domains());
    }

    public function matchResults(array $tournament, ?int $jobId = null, bool $priority = false, array $rounds = [], string $mode = self::MODE_RESULTS): array
    {
        $what = match ($mode) {
            self::MODE_DRAW => 'Find the official draw / bracket (first-round pairings and scheduled matches) of',
            self::MODE_STATS => 'Find detailed match statistics (DartConnect match reports or official stats) for the finished matches of',
            default => 'Find the official results of every FINISHED match of',
        };
        $prompt = sprintf(
            "%s the professional darts tournament \"%s\" (PDC, season %d), played %s to %s.\n"
            . "%s"
            . "For each match return the round, both players' full names, legs (and sets if it is a set-play match), the winner and only those statistics "
            . "the source explicitly states (three-dart average, first 9 average, 180s, 140+ scores, 100+ scores, checkouts 100-169 count, 170 checkouts, "
            . "highest checkout, checkout percentage, nine-darters). Unknown statistics must be null, never 0. "
            . "%s"
            . "Do not include matches from any other tournament or year. schema_version must be \"%s\".",
            $what, (string) $tournament['name'], (int) $tournament['season'], (string) ($tournament['start_date'] ?? 'unknown'), (string) ($tournament['end_date'] ?? 'unknown'),
            $this->sourceHint(),
            $mode === self::MODE_DRAW ? 'Matches not yet played must have match_status SCHEDULED, winner null and no statistics. ' : '',
            Schemas::VERSION
        );
        if ($rounds !== []) {
            $prompt .= "\nReturn ONLY matches of these rounds: " . implode(', ', $rounds) . '.';
        }
        $ttl = match ($mode) { self::MODE_DRAW => 1800, self::MODE_STATS => 3600, default => 600 };

        return $this->call($prompt, Schemas::matchResults(), 'fantasy_match_results', $mode === self::MODE_RESULTS ? 'match_results' : 'match_' . $mode, $jobId, $priority, $ttl);
    }

    public function entryList(array $tournament, ?int $jobId = null, bool $priority = false, bool $withdrawalsOnly = false): array
    {
        $prompt = sprintf(
            "Find the official entry list of the professional darts tournament \"%s\" (PDC, season %d, starting %s).\n%s"
            . "Return every player listed with status CONFIRMED (in the final field), UNCONFIRMED (list not final), WITHDRAWN (the source says the player withdrew), "
            . "NOT_QUALIFIED (the source says the player failed to qualify) or NOT_PARTICIPATING (the source says the player will not take part). "
            . "%s"
            . "If no entry list is published yet, return list_status NOT_PUBLISHED and an empty list. Never build the list from rankings or expectations. "
            . "schema_version must be \"%s\".",
            (string) $tournament['name'], (int) $tournament['season'], (string) ($tournament['start_date'] ?? 'unknown'), $this->sourceHint(),
            $withdrawalsOnly ? 'Focus on withdrawals and replacements announced since the entry list was published; include every player whose status changed. ' : '',
            Schemas::VERSION
        );

        return $this->call($prompt, Schemas::entryList(), 'fantasy_entry_list', $withdrawalsOnly ? 'withdrawals' : 'entry_list', $jobId, $priority, $withdrawalsOnly ? 1800 : 3600);
    }

    public function seasonCalendar(int $season, ?int $jobId = null, bool $priority = false): array
    {
        $prompt = sprintf(
            "Find the official PDC calendar for the %d season (all Players Championship events, European Tour events, Majors such as the UK Open, World Matchplay, "
            . "World Grand Prix, Grand Slam of Darts, European Championship, Players Championship Finals, World Masters and the World Darts Championship, "
            . "plus Premier League, World Cup of Darts and World Series events).\n%s"
            . "For each event return the exact dates only if the source states them (date_status CONFIRMED); if the source gives only a month or says TBC, "
            . "return date_status TBC and null dates. Return venue, city, country (ISO 3166-1 alpha-3), format (LEGS or SETS if stated), "
            . "registration deadline for professional players and prize fund in GBP only if stated. Never derive dates from previous seasons. "
            . "season must be %d and schema_version must be \"%s\".",
            $season, $this->sourceHint(), $season, Schemas::VERSION
        );

        return $this->call($prompt, Schemas::seasonCalendar(), 'fantasy_season_calendar', 'season_calendar', $jobId, $priority, 43200);
    }

    public function rankings(string $system, ?int $jobId = null, bool $priority = false): array
    {
        $label = Schemas::RANKING_SYSTEMS[$system] ?? throw new \InvalidArgumentException('Neznámý žebříček ' . $system);
        $prompt = sprintf(
            "Find the current official %s.\n%s"
            . "%s Return as_of (the date the source states the list is valid for), complete = true only if you return the whole list, "
            . "each player's full name, country (ISO 3166-1 alpha-3) and prize money in GBP if stated. ranking_system must be \"%s\" and schema_version \"%s\".",
            $label, $this->sourceHint(),
            $system === 'tour_card_holders' ? 'Return every current PDC Tour Card holder (position = order in the list, may be null).' : 'Return every ranked player with their position.',
            $system, Schemas::VERSION
        );

        return $this->call($prompt, Schemas::rankings(), 'fantasy_rankings', 'rankings_' . $system, $jobId, $priority, 43200);
    }

    /** @return list<string> */
    private function domains(): array
    {
        return $this->registry->searchDomains($this->codes === [] ? null : $this->codes);
    }

    private function sourceHint(): string
    {
        $d = $this->domains();

        return $d === [] ? '' : 'Search these sources, in this order of preference: ' . implode(', ', $d) . ".\n";
    }

    /**
     * @param array<string, mixed> $schema
     * @return array{data: array<string, mixed>, citations: list<string>, model: string|null}
     */
    private function call(string $prompt, array $schema, string $name, string $operation, ?int $jobId, bool $priority, int $ttl): array
    {
        $domains = $this->domains();
        if ($domains === []) {
            throw new ProviderUnavailable('Žádný povolený zdroj pro web search v rozsahu ' . ($this->codes === [] ? 'všech zdrojů' : implode(', ', $this->codes)) . '.', false);
        }
        $res = $this->client->structured($prompt, $schema, $name, [
            'operation' => $operation, 'job_id' => $jobId, 'priority' => $priority, 'allowed_domains' => $domains, 'cache_ttl' => $ttl,
        ]);

        return ['data' => $res['data'], 'citations' => $res['citations'], 'model' => $res['model']];
    }
}
