<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/** Sběr dat přes OpenAI Responses API + Web Search. Jeden centrální požadavek pro všechny manažery. */
final class OpenAiWebSearchProvider implements DataProvider
{
    public function __construct(private readonly OpenAiResponsesClient $client)
    {
    }

    public function sourceCode(): string
    {
        return 'openai_web_search';
    }

    public function matchResults(array $tournament, ?int $jobId = null, bool $priority = false, array $rounds = []): array
    {
        $prompt = sprintf(
            "Find the official results of every FINISHED match of the professional darts tournament \"%s\" (PDC, season %d), played %s to %s.\n"
            . "Prefer www.pdc.tv, pdpa.co.uk and DartConnect (tv.dartconnect.com) pages. For each match return the round, both players' full names, "
            . "legs (and sets if it is a set-play match), the winner and only those statistics the source explicitly states "
            . "(three-dart average, number of 180s, checkouts 100-169 count, 170 checkouts count, highest checkout, nine-darters). "
            . "Unknown statistics must be null. Do not include matches from any other tournament or year. schema_version must be \"%s\".",
            (string) $tournament['name'], (int) $tournament['season'], (string) ($tournament['start_date'] ?? 'unknown'), (string) ($tournament['end_date'] ?? 'unknown'), Schemas::VERSION
        );
        if ($rounds !== []) {
            $prompt .= "\nReturn ONLY matches of these rounds: " . implode(', ', $rounds) . '.';
        }
        $res = $this->client->structured($prompt, Schemas::matchResults(), 'fantasy_match_results', ['operation' => 'match_results', 'job_id' => $jobId, 'priority' => $priority]);

        return ['data' => $res['data'], 'citations' => $res['citations'], 'model' => $res['model']];
    }

    public function entryList(array $tournament, ?int $jobId = null, bool $priority = false): array
    {
        $prompt = sprintf(
            "Find the official entry list / draw of the professional darts tournament \"%s\" (PDC, season %d, starting %s).\n"
            . "Return every player listed, with status CONFIRMED, WITHDRAWN (if the source says the player withdrew) or UNCONFIRMED (list not final). "
            . "If no entry list is published yet, return list_status NOT_PUBLISHED and an empty list. schema_version must be \"%s\".",
            (string) $tournament['name'], (int) $tournament['season'], (string) ($tournament['start_date'] ?? 'unknown'), Schemas::VERSION
        );
        $res = $this->client->structured($prompt, Schemas::entryList(), 'fantasy_entry_list', ['operation' => 'entry_list', 'job_id' => $jobId, 'priority' => $priority]);

        return ['data' => $res['data'], 'citations' => $res['citations'], 'model' => $res['model']];
    }
}
