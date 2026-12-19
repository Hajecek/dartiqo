<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Výsledky z database/fantasy/data/dartscores-<rok>.json (vyrábí scripts/fantasy-fetch-dartscores.php) a doplňky z jiných webů
 * v extra-results-<rok>.json; ty mají u turnaje uvedený kód zdroje (openai_web_search = stránka nalezená přes GPT).
 * Jdou stejnou kontrolou jako každý jiný zdroj a zůstanou PROVISIONAL, dokud je někdo neověří.
 */
final class DartScoresFileProvider implements DataProvider
{
    /** @param array<string, mixed> $doc turnaj ze souboru */
    public function __construct(private readonly array $doc)
    {
    }

    public function sourceCode(): string
    {
        return (string) ($this->doc['source'] ?? 'dartscores');
    }

    public function describe(): string
    {
        return $this->sourceCode() . ' (soubor)';
    }

    public function matchResults(array $tournament, ?int $jobId = null, bool $priority = false, array $rounds = [], string $mode = self::MODE_RESULTS): array
    {
        $url = (string) $this->doc['url'];
        $sets = $this->doc['format'] === 'SETS';
        $side = static fn (array $m, int $i): array => array_replace(array_fill_keys(DataValidator::STAT_KEYS, null), [
            'name' => $m['players'][$i], 'country' => null, 'external_id' => null, 'legs_won' => $sets ? ($m['stats'][$i]['legs'] ?? null) : $m['score'][$i], 'sets_won' => $sets ? $m['score'][$i] : null,
            'average' => isset($m['stats'][$i]['avg']) ? (float) $m['stats'][$i]['avg'] : null, 'maximums_180' => $m['stats'][$i]['180'] ?? null,
            'checkouts_100_169' => $m['stats'][$i]['co100'] ?? null, 'checkouts_170' => $m['stats'][$i]['co170'] ?? null, 'highest_checkout' => $m['stats'][$i]['hi'] ?? null,
            'checkout_percentage' => isset($m['stats'][$i]['pct']) ? (float) $m['stats'][$i]['pct'] : null, 'nine_darters' => $m['stats'][$i]['nine'] ?? null,
        ]);
        // Délka zápasu plyne z výsledku: kdo vyhrál 6:3, hrál nejvýš na jedenáct. U nedohraného zápasu ji výsledek neříká
        $best = fn (array $m): ?int => ($m['result'] ?? 'PLAYED') === 'PLAYED' && $this->sourceCode() !== 'openai_web_search' ? max($m['score']) * 2 - 1 : null;
        $matches = $this->doc['matches'];
        usort($matches, static fn (array $a, array $b): int => [$a['date'], DataValidator::ROUND_ORDER[$a['round']]] <=> [$b['date'], DataValidator::ROUND_ORDER[$b['round']]]);

        // Druhý web (`also`) dodal jen statistiky, výsledek nepotvrzuje: cituje se u importu, ne u zápasu
        return ['data' => ['schema_version' => Schemas::VERSION, 'tournament' => ['name' => (string) $tournament['name'], 'start_date' => $tournament['start_date'], 'end_date' => $tournament['end_date'], 'status' => 'UNKNOWN'],
            'matches' => array_map(static fn (array $m): array => [
                'external_id' => isset($m['id']) ? (string) $m['id'] : null, 'round' => $m['round'], 'match_status' => 'FINISHED', 'result_type' => $m['result'] ?? 'PLAYED', 'format' => $sets ? 'SETS' : 'LEGS',
                'best_of_legs' => $sets ? null : $best($m), 'best_of_sets' => $sets ? $best($m) : null, 'scheduled_start' => null, 'finished_at' => $m['date'] === null ? null : $m['date'] . 'T12:00:00Z',
                'player_a' => $side($m, 0), 'player_b' => $side($m, 1), 'winner' => $m['score'][0] > $m['score'][1] ? 'PLAYER_A' : 'PLAYER_B', 'source_urls' => [$url],
            ], $matches), 'notes' => ''], 'citations' => array_values(array_unique([$url, ...array_merge([], ...array_map(static fn (array $m): array => (array) ($m['also'] ?? []), $matches))])), 'model' => null];
    }

    public function entryList(array $tournament, ?int $jobId = null, bool $priority = false, bool $withdrawalsOnly = false): array
    {
        if (($this->doc['entrants'] ?? []) === []) {
            throw new ProviderUnavailable('Soubor výsledků startovní listinu turnaje neobsahuje.', false);
        }
        $url = (string) $this->doc['url'];
        // Uzavřená je jen listina s celým polem turnaje
        $final = count($this->doc['entrants']) === PastSeasonImporter::field((string) $this->doc['code']);

        return ['data' => ['schema_version' => Schemas::VERSION, 'tournament_name' => (string) $tournament['name'], 'list_status' => $final ? 'FINAL' : 'PROVISIONAL',
            'players' => array_map(static fn (string $n): array => ['name' => $n, 'country' => null, 'status' => 'CONFIRMED', 'seed' => null, 'entry_route' => null], $this->doc['entrants']),
            'source_urls' => [$url], 'notes' => ''], 'citations' => [$url], 'model' => null];
    }

    public function seasonCalendar(int $season, ?int $jobId = null, bool $priority = false): array
    {
        throw new ProviderUnavailable('Soubor výsledků kalendář neobsahuje.', false);
    }

    public function rankings(string $system, ?int $jobId = null, bool $priority = false): array
    {
        throw new ProviderUnavailable('Soubor výsledků žebříčky neobsahuje.', false);
    }
}
