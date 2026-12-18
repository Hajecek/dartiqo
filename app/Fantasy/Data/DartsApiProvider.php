<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Fantasy\Support\Clock;
use App\Fantasy\Support\SecretStore;

/**
 * Darts API (https://dartsapi.com, dokumentace /documentation/manual.md): výsledky, statistiky zápasů a Order of Merit.
 *
 * Klíč zadá administrátor (Fantasy → Data) nebo proměnná DARTSAPI_KEY; nikdy se neposílá do aplikace ani do adresy.
 * Bezplatný klíč vidí jen včerejší výsledky bez statistik a dnešní Order of Merit, historii a statistiky má plán Archive/Complete.
 * Co API neuvádí, zůstává null – hlavně počet zavření 100+: zná jen nejvyšší zavření, takže jistá je jen nula.
 */
final class DartsApiProvider implements DataProvider
{
    private const BASE = 'https://api.dartsapi.com';
    private const TYPES = ['results', 'statistics', 'rankings'];
    private const ROUNDS = [
        'final' => 'FINAL', 'semi_final' => 'SEMI_FINAL', 'quarter_final' => 'QUARTER_FINAL', 'last_16' => 'LAST_16', 'last_32' => 'LAST_32', 'last_64' => 'LAST_64', 'last_128' => 'LAST_128',
        'round_1' => 'ROUND_1', 'round_2' => 'ROUND_2', 'round_3' => 'ROUND_3', 'round_4' => 'ROUND_4', 'round_robin' => 'GROUP', 'group' => 'GROUP', 'preliminary' => 'PRELIM',
    ];
    private const COUNTRIES = [
        'GB-ENG' => 'ENG', 'GB-SCT' => 'SCO', 'GB-WLS' => 'WAL', 'GB-NIR' => 'NIR', 'IE' => 'IRL', 'NL' => 'NED', 'BE' => 'BEL', 'DE' => 'GER', 'AT' => 'AUT', 'CH' => 'SUI', 'CZ' => 'CZE', 'SK' => 'SVK',
        'PL' => 'POL', 'HU' => 'HUN', 'HR' => 'CRO', 'SI' => 'SLO', 'LV' => 'LAT', 'LT' => 'LTU', 'SE' => 'SWE', 'NO' => 'NOR', 'DK' => 'DEN', 'FI' => 'FIN', 'ES' => 'ESP', 'PT' => 'POR', 'FR' => 'FRA', 'IT' => 'ITA',
        'US' => 'USA', 'CA' => 'CAN', 'AU' => 'AUS', 'NZ' => 'NZL', 'ZA' => 'RSA', 'JP' => 'JPN', 'PH' => 'PHI', 'HK' => 'HKG', 'SG' => 'SGP', 'IN' => 'IND', 'CN' => 'CHN',
    ];

    /** @var callable(string, array<string, string>, string): array{status: int, body: string} */
    private $transport;

    /** @param callable(string, array<string, string>, string): array{status: int, body: string}|null $transport cesta, parametry, klíč (v testech podvržené) */
    public function __construct(private readonly SourceRegistry $registry, private readonly SecretStore $secrets, ?callable $transport = null)
    {
        $this->transport = $transport ?? self::http(...);
    }

    public function sourceCode(): string
    {
        return 'dartsapi';
    }

    public function describe(): string
    {
        return 'Darts API';
    }

    /** Které typy údajů API umí; ostatní orchestrátor hledá jinde. */
    public function supports(string $dataType): bool
    {
        return in_array($dataType, self::TYPES, true);
    }

    public function unavailableReason(): ?string
    {
        $src = $this->registry->byCode('dartsapi');
        if ($src === null || (int) $src['is_active'] !== 1) {
            return 'Zdroj Darts API je vypnutý.';
        }
        if ((int) $src['automation_allowed'] !== 1 || $src['license_status'] !== 'ALLOWED') {
            return 'Darts API nemá schválenou licenci.';
        }

        return $this->secrets->get('dartsapi_key') === null ? 'Chybí klíč Darts API.' : null;
    }

    public function available(): bool
    {
        return $this->unavailableReason() === null;
    }

    public function matchResults(array $tournament, ?int $jobId = null, bool $priority = false, array $rounds = [], string $mode = self::MODE_RESULTS): array
    {
        if ($mode === self::MODE_DRAW) {
            throw new ProviderUnavailable('Darts API losování bez výsledků neposkytuje.', false);
        }
        if (($tournament['start_date'] ?? null) === null) {
            throw new ProviderUnavailable('Turnaj nemá termín, v Darts API ho nejde najít.', false);
        }
        $urls = [];
        $matches = [];
        $event = null;
        $cursor = null;
        do {
            [$page, $url] = $this->get('/v1/results', ['from' => (string) $tournament['start_date'], 'to' => (string) ($tournament['end_date'] ?? $tournament['start_date']), 'limit' => '200'] + ($cursor === null ? [] : ['cursor' => $cursor]));
            $urls[] = $url;
            foreach ((array) ($page['data'] ?? []) as $m) {
                if (is_array($m) && self::sameEvent($tournament, (array) ($m['event'] ?? [])) && ($m['result_status'] ?? '') === 'final') {
                    $event ??= $m['event'];
                    $matches[] = $m;
                }
            }
            $cursor = $page['meta']['next_cursor'] ?? null;
        } while (is_string($cursor) && $cursor !== '' && count($urls) < 50);
        $format = self::format($tournament);
        $out = [];
        $noStats = false;
        foreach ($matches as $m) {
            $round = self::ROUNDS[(string) ($m['round'] ?? '')] ?? 'OTHER';
            if ($rounds !== [] && !in_array($round, $rounds, true)) {
                continue;
            }
            $stats = [];
            $sources = [$urls[0]];
            if (!$noStats) {
                try {
                    [$s, $u] = $this->get('/v1/matches/' . rawurlencode((string) $m['match_id']) . '/statistics', []);
                    $sources[] = $urls[] = $u;
                    foreach ((array) ($s['data']['players'] ?? []) as $p) {
                        $stats[(string) ($p['player_id'] ?? '')] = (array) ($p['statistics'] ?? []);
                    }
                } catch (ProviderUnavailable $e) {
                    // Plán bez statistik (402): výsledky platí i bez nich. Zápas bez statistik (404) jen přeskočit.
                    if (!in_array($e->getCode(), [402, 404], true)) {
                        throw $e;
                    }
                    $noStats = $e->getCode() === 402;
                }
            }
            $out[] = [
                'external_id' => (string) $m['match_id'], 'round' => $round, 'match_status' => 'FINISHED', 'result_type' => 'PLAYED', 'format' => $format, 'best_of_legs' => null, 'best_of_sets' => null,
                // API uvádí jen den, čas je poledne UTC
                'scheduled_start' => null, 'finished_at' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($m['played_on'] ?? '')) === 1 ? $m['played_on'] . 'T12:00:00Z' : null,
                'player_a' => self::side((array) $m['winner'], $format, $stats[(string) ($m['winner']['player_id'] ?? '')] ?? []),
                'player_b' => self::side((array) $m['loser'], $format, $stats[(string) ($m['loser']['player_id'] ?? '')] ?? []),
                'winner' => 'PLAYER_A', 'source_urls' => $sources,
            ];
        }

        return ['data' => ['schema_version' => Schemas::VERSION,
            'tournament' => ['name' => (string) $tournament['name'], 'start_date' => $tournament['start_date'], 'end_date' => $tournament['end_date'] ?? null, 'status' => 'UNKNOWN'],
            'matches' => $out, 'notes' => $event === null ? 'Turnaj v Darts API nenalezen.' : 'Darts API: ' . (string) $event['name']], 'citations' => $urls, 'model' => null];
    }

    public function entryList(array $tournament, ?int $jobId = null, bool $priority = false, bool $withdrawalsOnly = false): array
    {
        throw new ProviderUnavailable('Darts API startovní listiny neposkytuje.', false);
    }

    public function seasonCalendar(int $season, ?int $jobId = null, bool $priority = false): array
    {
        throw new ProviderUnavailable('Darts API neuvádí první den ani místo turnaje.', false);
    }

    public function rankings(string $system, ?int $jobId = null, bool $priority = false): array
    {
        if ($system !== 'pdc_order_of_merit') {
            throw new ProviderUnavailable('Darts API tento žebříček neposkytuje s datem.', false);
        }
        [$page, $url] = $this->get('/v1/order-of-merit', []);
        $entries = array_map(static fn (array $r): array => [
            'position' => (int) $r['position'], 'name' => (string) $r['name'], 'country' => self::COUNTRIES[strtoupper((string) ($r['country_code'] ?? ''))] ?? null,
            'prize_money_gbp' => isset($r['prize_money_gbp']) ? (int) $r['prize_money_gbp'] : null,
        ], array_values(array_filter((array) ($page['data']['table'] ?? []), is_array(...))));

        return ['data' => ['schema_version' => Schemas::VERSION, 'ranking_system' => $system, 'as_of' => $page['data']['date'] ?? null, 'complete' => count($entries) >= 100,
            'entries' => $entries, 'source_urls' => [$url], 'notes' => ''], 'citations' => [$url], 'model' => null];
    }

    /** Turnaj poznáme podle názvu nebo pořadí v sérii a posledního dne; jinak raději nic. @param array<string, mixed> $t @param array<string, mixed> $event */
    private static function sameEvent(array $t, array $event): bool
    {
        // „2026 PDC World Darts Championship“ = „World Championship“
        $norm = static fn (string $s): string => trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/\b(pdc|darts|20\d\d)\b|[^a-z0-9 ]/', ' ', strtolower($s))));
        $name = $norm((string) ($event['name'] ?? ''));
        $sameDay = ($event['date'] ?? null) === ($t['end_date'] ?? $t['start_date']);
        $series = isset($t['series'], $t['sequence']) ? $norm($t['series'] . ' ' . $t['sequence']) : null;

        return match ((string) ($t['category'] ?? '')) {
            'WORLD_SERIES' => $name === $norm((string) $t['name']) || ($sameDay && str_starts_with($name, 'world series')),
            'PREMIER_LEAGUE' => str_starts_with($name, 'premier league'),
            default => $name !== '' && ($name === $norm((string) $t['name']) || $name === $series),
        };
    }

    /** @param array<string, mixed> $t */
    private static function format(array $t): string
    {
        $f = (string) ($t['format_type'] ?? 'UNKNOWN');

        return in_array($f, ['LEGS', 'SETS'], true) ? $f : (preg_match('/World (Darts )?Championship|World Grand Prix|World Masters/i', (string) $t['name']) === 1 ? 'SETS' : 'LEGS');
    }

    /** @param array<string, mixed> $p @param array<string, mixed> $s @return array<string, mixed> */
    private static function side(array $p, string $format, array $s): array
    {
        $num = static fn (mixed $v): ?float => is_int($v) || is_float($v) ? (float) $v : null;
        $int = static fn (mixed $v): ?int => is_int($v) || is_float($v) ? (int) $v : null;
        $high = $int($s['finishing']['highest_checkout'] ?? null);
        $score = $int($p['score'] ?? null);

        return [
            'name' => (string) ($p['name'] ?? ''), 'country' => null, 'external_id' => isset($p['player_id']) ? (string) $p['player_id'] : null,
            'legs_won' => $format === 'LEGS' ? $score : null, 'sets_won' => $format === 'SETS' ? $score : null,
            'average' => $num($s['scoring']['three_dart_avg'] ?? null), 'first_nine_average' => $num($s['scoring']['first_9_avg'] ?? null),
            'maximums_180' => $int($s['big_scores']['count_180'] ?? null), 'scores_140_plus' => null, 'scores_100_plus' => null,
            'checkouts_100_169' => $high !== null && $high < 100 ? 0 : null, 'checkouts_170' => $high !== null && $high < 170 ? 0 : null,
            'highest_checkout' => $high, 'checkout_percentage' => $num($s['finishing']['checkout_pct'] ?? null), 'nine_darters' => null,
        ];
    }

    /** @param array<string, string> $query @return array{0: array<string, mixed>, 1: string} odpověď a adresa (bez klíče) */
    private function get(string $path, array $query): array
    {
        $reason = $this->unavailableReason();
        if ($reason !== null) {
            throw new ProviderUnavailable($reason, false);
        }
        $url = self::BASE . $path . ($query === [] ? '' : '?' . http_build_query($query));
        $r = ($this->transport)($path, $query, (string) $this->secrets->get('dartsapi_key'));
        if ($r['status'] !== 200) {
            $error = json_decode($r['body'], true);
            $message = match ($r['status']) {
                401 => 'Darts API klíč odmítlo.', 402 => 'Darts API: tohle vyžaduje placený plán.', 404 => 'Darts API: záznam neexistuje.', 429 => 'Darts API: vyčerpaný limit volání.',
                default => 'Darts API odpovědělo ' . $r['status'] . '.',
            };
            throw new ProviderUnavailable($message . (is_string($error['error']['message'] ?? null) ? ' ' . mb_substr($error['error']['message'], 0, 200) : ''), $r['status'] === 429 || $r['status'] >= 500 || $r['status'] === 0, $r['status']);
        }
        $data = json_decode($r['body'], true);
        if (!is_array($data) || !array_key_exists('data', $data)) {
            throw new ProviderUnavailable('Darts API vrátilo neplatnou odpověď.', true);
        }

        return [$data, $url];
    }

    /** @param array<string, string> $query @return array{status: int, body: string} */
    private static function http(string $path, array $query, string $key): array
    {
        static $last = 0.0;
        // Nejnižší plán povoluje 60 volání za minutu
        $wait = 1.05 - (microtime(true) - $last);
        if ($wait > 0) {
            usleep((int) ($wait * 1e6));
        }
        $last = microtime(true);
        $ch = curl_init(self::BASE . $path . ($query === [] ? '' : '?' . http_build_query($query)));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Accept: application/json']]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return ['status' => $status, 'body' => is_string($body) ? $body : ''];
    }
}
