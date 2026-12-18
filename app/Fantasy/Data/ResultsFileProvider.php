<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Výsledky ze souboru dartiqo.pdc-results/1 (database/fantasy/data/results-2026.json, vyrábí scripts/fantasy-fetch-wikipedia.php).
 * Jdou stejnou cestou jako každý jiný zdroj: kontrola, pozorování, revize. Wikipedie zápas nikdy neověří, zůstane PROVISIONAL.
 */
final class ResultsFileProvider implements DataProvider
{
    /** Kola od nejstaršího, ať mají pozdější zápasy stejného dne vyšší ID. */
    private const ORDER = DataValidator::ROUND_ORDER;

    /**
     * @param array<string, mixed> $tournamentDoc turnaj ze souboru
     * @param array<string, array<string, mixed>> $players slug => hráč
     */
    public function __construct(private readonly array $tournamentDoc, private readonly array $players)
    {
    }

    public function sourceCode(): string
    {
        return 'wikipedia';
    }

    public function describe(): string
    {
        return 'Wikipedie (soubor)';
    }

    public function matchResults(array $tournament, ?int $jobId = null, bool $priority = false, array $rounds = [], string $mode = self::MODE_RESULTS): array
    {
        $url = (string) $this->tournamentDoc['url'];
        $matches = $this->tournamentDoc['matches'];
        usort($matches, static fn (array $a, array $b): int => [$a['date'], self::ORDER[$a['round']] ?? 0] <=> [$b['date'], self::ORDER[$b['round']] ?? 0]);
        $days = array_unique(array_column($matches, 'date'));
        $end = (string) ($tournament['end_date'] ?? '');
        foreach ($matches as &$m) {
            // Dny kol stránka neuvádí (všechno na prvním dni): vícedenní turnaj končí čtvrtfinále až finále posledním dnem
            if (count($days) === 1 && $end > $m['date'] && $end <= gmdate('Y-m-d') && in_array($m['round'], ['QUARTER_FINAL', 'SEMI_FINAL', 'FINAL'], true)) {
                $m['date'] = $end;
            }
            // World Matchplay se hraje o dva legy rozdílu, takže skóre může formát přesáhnout
            if (isset($m['best_of']) && max($m['score']) > intdiv((int) $m['best_of'], 2) + 1) {
                $m['best_of'] = null;
            }
        }
        unset($m);
        $side = function (array $m, int $i): array {
            $p = $this->players[$m[$i === 0 ? 'a' : 'b']];
            $sets = $m['format'] === 'SETS';

            return array_replace(array_fill_keys(DataValidator::STAT_KEYS, null), [
                'name' => trim($p['first_name'] . ' ' . $p['last_name']), 'country' => $p['country'] ?? null, 'external_id' => null,
                'legs_won' => $sets ? null : $m['score'][$i], 'sets_won' => $sets ? $m['score'][$i] : null, 'average' => isset($m['avg'][$i]) ? (float) $m['avg'][$i] : null,
            ]);
        };
        $out = array_map(static fn (array $m): array => [
            'external_id' => null, 'round' => $m['round'], 'match_status' => 'FINISHED', 'result_type' => 'PLAYED', 'format' => $m['format'],
            'best_of_legs' => $m['format'] === 'LEGS' ? ($m['best_of'] ?? null) : null, 'best_of_sets' => $m['format'] === 'SETS' ? ($m['best_of'] ?? null) : null,
            // Zdroj zná jen den zápasu, čas je poledne UTC
            'scheduled_start' => null, 'finished_at' => $m['date'] . 'T12:00:00Z', 'player_a' => $side($m, 0), 'player_b' => $side($m, 1),
            'winner' => $m['score'][0] > $m['score'][1] ? 'PLAYER_A' : 'PLAYER_B', 'source_urls' => [$url],
        ], $matches);

        return ['data' => ['schema_version' => Schemas::VERSION, 'tournament' => ['name' => (string) $tournament['name'], 'start_date' => $tournament['start_date'], 'end_date' => $tournament['end_date'], 'status' => 'UNKNOWN'],
            'matches' => $out, 'notes' => ''], 'citations' => [$url], 'model' => null];
    }

    public function entryList(array $tournament, ?int $jobId = null, bool $priority = false, bool $withdrawalsOnly = false): array
    {
        throw new ProviderUnavailable('Soubor výsledků startovní listiny neobsahuje.', false);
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
