<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Kalendář sepsaný ručně v database/fantasy/data/calendar-<rok>.json. Každý turnaj má nejvýš dva zdroje; $pass vybere, který se
 * tentokrát dokládá, takže každý zdroj je samostatné pozorování a termín ověří až jejich shoda.
 */
final class CalendarFileProvider implements DataProvider
{
    /** @param array<string, mixed> $doc */
    public function __construct(private readonly array $doc, private readonly int $pass = 0)
    {
    }

    public function sourceCode(): string
    {
        return 'admin_manual';
    }

    public function describe(): string
    {
        return 'ručně sepsaný kalendář, zdroj ' . ($this->pass + 1);
    }

    public function seasonCalendar(int $season, ?int $jobId = null, bool $priority = false): array
    {
        $rows = [];
        foreach ($this->doc['tournaments'] as $t) {
            $url = $t['sources'][$this->pass] ?? null;
            if ($url === null) {
                continue;
            }
            // Místo a uzávěrka přihlášek jen z prvního zdroje; druhý dokládá termín
            $first = $this->pass === 0;
            $rows[] = ['name' => $t['name'], 'category' => $t['category'], 'start_date' => $t['start_date'], 'end_date' => $t['end_date'], 'date_status' => $t['start_date'] === null ? 'TBC' : 'CONFIRMED',
                'venue' => null, 'city' => $first ? $t['city'] : null, 'country' => $first ? $t['country'] : null, 'format' => $t['format'] ?? 'UNKNOWN',
                'registration_deadline' => $first ? $t['registration_deadline'] : null, 'prize_fund_gbp' => null, 'status' => 'SCHEDULED', 'source_urls' => [$url]];
        }

        return ['data' => ['schema_version' => Schemas::VERSION, 'season' => (int) $this->doc['season'], 'tournaments' => $rows, 'notes' => (string) ($this->doc['note'] ?? '')],
            'citations' => array_values(array_unique(array_merge([], ...array_column($rows, 'source_urls')))), 'model' => null];
    }

    public function matchResults(array $tournament, ?int $jobId = null, bool $priority = false, array $rounds = [], string $mode = self::MODE_RESULTS): array
    {
        throw new ProviderUnavailable('Soubor kalendáře výsledky neobsahuje.', false);
    }

    public function entryList(array $tournament, ?int $jobId = null, bool $priority = false, bool $withdrawalsOnly = false): array
    {
        throw new ProviderUnavailable('Soubor kalendáře startovní listiny neobsahuje.', false);
    }

    public function rankings(string $system, ?int $jobId = null, bool $priority = false): array
    {
        throw new ProviderUnavailable('Soubor kalendáře žebříčky neobsahuje.', false);
    }
}
