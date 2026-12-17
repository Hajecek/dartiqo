<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Testovací poskytovatel: vrací předem připravená, zřetelně SMYŠLENÁ data (zdroj test_fixture).
 * Nikdy se nepoužívá v produkci a jeho výstup se nezobrazuje jako skutečný výsledek.
 */
final class FixtureProvider implements DataProvider
{
    /** @param array<string, array{data: array<string, mixed>, citations: list<string>}> $responses klíč = "results:{external_code}" / "entries:{external_code}" */
    public function __construct(private array $responses, private readonly string $source = 'test_fixture')
    {
    }

    public function sourceCode(): string
    {
        return $this->source;
    }

    public function set(string $key, array $data, array $citations): void
    {
        $this->responses[$key] = ['data' => $data, 'citations' => $citations];
    }

    public function matchResults(array $tournament, ?int $jobId = null, bool $priority = false, array $rounds = []): array
    {
        return $this->get('results:' . $tournament['external_code']);
    }

    public function entryList(array $tournament, ?int $jobId = null, bool $priority = false): array
    {
        return $this->get('entries:' . $tournament['external_code']);
    }

    /** @return array{data: array<string, mixed>, citations: list<string>, model: null} */
    private function get(string $key): array
    {
        $r = $this->responses[$key] ?? throw new ProviderUnavailable('Fixture ' . $key . ' neexistuje.', false);

        return ['data' => $r['data'], 'citations' => $r['citations'], 'model' => null];
    }
}
