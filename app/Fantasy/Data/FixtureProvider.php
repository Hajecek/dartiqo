<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Testovací poskytovatel se SMYŠLENÝMI daty. Zdroj test_fixture se nikdy nestane VERIFIED ani se nezobrazí
 * jako skutečný výsledek. Odpovědi se zadávají klíčem (results:{kód}, draw:{kód}, stats:{kód}, entries:{kód},
 * withdrawals:{kód}, calendar:{sezóna}, rankings:{systém}); klíč s „@zdroj“ platí jen pro běh omezený na ten zdroj.
 */
final class FixtureProvider implements ScopedProvider
{
    /** @var array<string, array{data: array<string, mixed>, citations: list<string>}> */
    private array $responses = [];

    /** @var list<string> */
    private array $codes = [];

    /** @var list<string> klíče, na které se poskytovatel ptal (pro testy orchestrátoru) */
    public array $asked = [];

    /** @param array<string, array{data: array<string, mixed>, citations: list<string>}> $responses */
    public function __construct(array $responses = [], private readonly string $source = 'test_fixture')
    {
        $this->responses = $responses;
    }

    public function sourceCode(): string
    {
        return $this->source;
    }

    public function describe(): string
    {
        return 'fixture' . ($this->codes === [] ? '' : ': ' . implode(', ', $this->codes));
    }

    public function withSources(array $sourceCodes): static
    {
        // Sdílí odpovědi i záznam dotazů s původní instancí
        $clone = clone $this;
        $clone->codes = array_values($sourceCodes);
        $clone->responses = &$this->responses;
        $clone->asked = &$this->asked;

        return $clone;
    }

    public function scope(): array
    {
        return $this->codes;
    }

    public function set(string $key, array $data, array $citations): void
    {
        $this->responses[$key] = ['data' => $data, 'citations' => $citations];
    }

    /** Odpověď na klíč bude výjimka (výpadek, rozpočet…). */
    public function fail(string $key, \Throwable $e): void
    {
        $this->responses[$key] = ['error' => $e];
    }

    public function matchResults(array $tournament, ?int $jobId = null, bool $priority = false, array $rounds = [], string $mode = self::MODE_RESULTS): array
    {
        return $this->get(($mode === self::MODE_RESULTS ? 'results' : $mode) . ':' . $tournament['external_code']);
    }

    public function entryList(array $tournament, ?int $jobId = null, bool $priority = false, bool $withdrawalsOnly = false): array
    {
        return $this->get(($withdrawalsOnly ? 'withdrawals' : 'entries') . ':' . $tournament['external_code']);
    }

    public function seasonCalendar(int $season, ?int $jobId = null, bool $priority = false): array
    {
        return $this->get('calendar:' . $season);
    }

    public function rankings(string $system, ?int $jobId = null, bool $priority = false): array
    {
        return $this->get('rankings:' . $system);
    }

    /** @return array{data: array<string, mixed>, citations: list<string>, model: null} */
    private function get(string $key): array
    {
        $scoped = $this->codes === [] ? null : $key . '@' . implode('+', $this->codes);
        $this->asked[] = $scoped ?? $key;
        if ($scoped !== null && isset($this->responses[$scoped])) {
            $r = $this->responses[$scoped];
        } else {
            $r = $this->responses[$key] ?? throw new ProviderUnavailable('Fixture ' . ($scoped ?? $key) . ' neexistuje.', false);
        }
        if (isset($r['error'])) {
            throw $r['error'];
        }

        return ['data' => $r['data'], 'citations' => $r['citations'], 'model' => null];
    }
}
