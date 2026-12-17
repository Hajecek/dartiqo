<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Fantasy\FantasySettings;
use App\Fantasy\Pro\PlayerMatcher;
use App\Fantasy\Support\Text;

/**
 * Kontrola dat od poskytovatele, než se čehokoli dotknou. Odpověď GPT se nikdy nepovažuje za pravdivou jen proto,
 * že prošla JSON schématem:
 *  - struktura a typy (znovu, i když schéma bylo strict),
 *  - shoda turnaje a data (žádné výsledky jiného ročníku),
 *  - původ: každá URL musí být http(s), z povolené domény a skutečně citovaná poskytovatelem (žádné vymyšlené URL),
 *  - mapování hráčů na interní ID (neznámý / nejednoznačný hráč → ruční kontrola, nikdy odhad),
 *  - logické rozpory (vítěz vs. legy, legy vs. formát, nemožné checkouty, průměry mimo rozsah…),
 *  - walkover / bye / skreč bez vymyšlených legů a statistik,
 *  - chybějící statistika zůstává NULL.
 */
final class DataValidator
{
    public const ACCEPTED = 'ACCEPTED';
    public const REJECTED = 'REJECTED';
    public const MANUAL_REVIEW = 'MANUAL_REVIEW';

    public const ROUND_ORDER = [
        'PRELIM' => 1, 'GROUP' => 2, 'ROUND_1' => 10, 'LAST_128' => 10, 'ROUND_2' => 20, 'LAST_64' => 20, 'ROUND_3' => 30, 'LAST_32' => 30,
        'ROUND_4' => 40, 'LAST_16' => 40, 'QUARTER_FINAL' => 50, 'SEMI_FINAL' => 60, 'FINAL' => 70, 'OTHER' => 0,
    ];

    /** Neexistující zavření (bogey numbers) a horní mez. */
    private const IMPOSSIBLE_CHECKOUTS = [159, 162, 163, 165, 166, 168, 169];

    private const STAT_KEYS = ['legs_won', 'sets_won', 'average', 'maximums_180', 'checkouts_100_169', 'checkouts_170', 'highest_checkout', 'nine_darters'];

    public function __construct(private readonly PlayerMatcher $matcher, private readonly FantasySettings $settings)
    {
    }

    /**
     * @param array<string, mixed> $tournament řádek pro_tournaments
     * @param array{data: array<string, mixed>, citations: list<string>} $result
     * @return array{batch_ok: bool, batch_reasons: list<string>, matches: list<array{status: string, reasons: list<string>, match: array<string, mixed>|null, raw: array<string, mixed>, sources: list<string>, has_official: bool}>}
     */
    public function matchResults(array $tournament, array $result): array
    {
        $data = $result['data'];
        $batch = [];
        if (($data['schema_version'] ?? null) !== Schemas::VERSION || !is_array($data['matches'] ?? null) || !is_array($data['tournament'] ?? null)) {
            return ['batch_ok' => false, 'batch_reasons' => ['INVALID_STRUCTURE'], 'matches' => []];
        }
        if (!$this->sameTournament((string) $tournament['name'], (string) ($data['tournament']['name'] ?? ''))) {
            $batch[] = 'TOURNAMENT_MISMATCH';
        }
        foreach (['start_date', 'end_date'] as $k) {
            $got = $data['tournament'][$k] ?? null;
            if ($got !== null && !$this->dateWithin((string) $got, $tournament)) {
                $batch[] = 'DATE_MISMATCH';
                break;
            }
        }
        if ($batch !== []) {
            return ['batch_ok' => false, 'batch_reasons' => array_values(array_unique($batch)), 'matches' => []];
        }
        $out = [];
        $seen = [];
        foreach ($data['matches'] as $raw) {
            $item = is_array($raw) ? $this->oneMatch($tournament, $raw, $result['citations']) : ['status' => self::REJECTED, 'reasons' => ['INVALID_STRUCTURE'], 'match' => null, 'raw' => [], 'sources' => [], 'has_official' => false];
            if ($item['match'] !== null) {
                $key = $item['match']['match_key'];
                if (isset($seen[$key])) {
                    $item['status'] = self::REJECTED;
                    $item['reasons'][] = 'DUPLICATE_IN_BATCH';
                }
                $seen[$key] = true;
            }
            $out[] = $item;
        }

        return ['batch_ok' => true, 'batch_reasons' => [], 'matches' => $out];
    }

    /**
     * @param array<string, mixed> $tournament
     * @param array{data: array<string, mixed>, citations: list<string>} $result
     * @return array{batch_ok: bool, batch_reasons: list<string>, list_status: string|null, players: list<array{status: string, reasons: list<string>, player_id: int|null, entry_status: string|null, seed: int|null, raw: array<string, mixed>}>, sources: list<string>}
     */
    public function entryList(array $tournament, array $result): array
    {
        $data = $result['data'];
        if (($data['schema_version'] ?? null) !== Schemas::VERSION || !is_array($data['players'] ?? null)) {
            return ['batch_ok' => false, 'batch_reasons' => ['INVALID_STRUCTURE'], 'list_status' => null, 'players' => [], 'sources' => []];
        }
        if (!$this->sameTournament((string) $tournament['name'], (string) ($data['tournament_name'] ?? ''))) {
            return ['batch_ok' => false, 'batch_reasons' => ['TOURNAMENT_MISMATCH'], 'list_status' => null, 'players' => [], 'sources' => []];
        }
        [$sources] = $this->sources((array) ($data['source_urls'] ?? []), $result['citations']);
        $listStatus = (string) ($data['list_status'] ?? 'NOT_PUBLISHED');
        if ($listStatus !== 'NOT_PUBLISHED' && $sources === []) {
            return ['batch_ok' => false, 'batch_reasons' => ['NO_VALID_SOURCE'], 'list_status' => $listStatus, 'players' => [], 'sources' => []];
        }
        $players = [];
        $seen = [];
        foreach ($data['players'] as $p) {
            $m = $this->matcher->match((string) ($p['name'] ?? ''), $this->iso3($p['country'] ?? null));
            $status = $m['status'] === PlayerMatcher::MATCHED ? self::ACCEPTED : self::MANUAL_REVIEW;
            $reasons = $m['status'] === PlayerMatcher::MATCHED ? [] : [$m['status'] . '_PLAYER'];
            if ($m['player_id'] !== null && isset($seen[$m['player_id']])) {
                $status = self::REJECTED;
                $reasons[] = 'DUPLICATE_PLAYER';
            }
            if ($m['player_id'] !== null) {
                $seen[$m['player_id']] = true;
            }
            $entry = (string) ($p['status'] ?? 'UNCONFIRMED');
            // Neuzavřená listina nikdy nedává CONFIRMED
            if ($listStatus !== 'FINAL' && $entry === 'CONFIRMED') {
                $entry = 'UNCONFIRMED';
            }
            $players[] = [
                'status' => $status, 'reasons' => $reasons, 'player_id' => $m['player_id'],
                'entry_status' => in_array($entry, ['CONFIRMED', 'WITHDRAWN', 'UNCONFIRMED'], true) ? $entry : null,
                'seed' => isset($p['seed']) && is_int($p['seed']) && $p['seed'] > 0 ? $p['seed'] : null, 'raw' => $p,
            ];
        }

        return ['batch_ok' => true, 'batch_reasons' => [], 'list_status' => $listStatus, 'players' => $players, 'sources' => $sources];
    }

    /** Kanonický otisk výsledku (nezávislý na pořadí hráčů ve zdroji). @param array<string, mixed> $m */
    public static function contentHash(array $m): string
    {
        $canon = [
            'r' => $m['round_code'], 's' => $m['status'], 't' => $m['result_type'], 'f' => $m['format'],
            'bl' => $m['best_of_legs'], 'bs' => $m['best_of_sets'],
            'a' => [$m['player_a_id'], $m['legs_a'], $m['sets_a'], $m['stats_a']],
            'b' => [$m['player_b_id'], $m['legs_b'], $m['sets_b'], $m['stats_b']],
            'w' => $m['winner'],
        ];

        return hash('sha256', Text::json($canon));
    }

    public static function matchKey(int $tournamentId, string $round, int $a, ?int $b): string
    {
        $ids = [$a, $b ?? 0];
        sort($ids);

        return hash('sha256', $tournamentId . '|' . $round . '|' . $ids[0] . '|' . $ids[1]);
    }

    /**
     * @param array<string, mixed> $tournament
     * @param array<string, mixed> $raw
     * @param list<string> $citations
     * @return array{status: string, reasons: list<string>, match: array<string, mixed>|null, raw: array<string, mixed>, sources: list<string>, has_official: bool}
     */
    private function oneMatch(array $tournament, array $raw, array $citations): array
    {
        $reasons = [];
        $review = [];
        [$sources, $official] = $this->sources((array) ($raw['source_urls'] ?? []), $citations);
        if ($sources === []) {
            $reasons[] = 'NO_VALID_SOURCE';
        }
        $status = (string) ($raw['match_status'] ?? '');
        if (!in_array($status, ['SCHEDULED', 'IN_PROGRESS', 'FINISHED', 'CANCELLED'], true)) {
            return $this->fail(['INVALID_STATUS'], $raw, $sources, $official);
        }
        $round = (string) ($raw['round'] ?? '');
        if (!isset(self::ROUND_ORDER[$round])) {
            return $this->fail(['INVALID_ROUND'], $raw, $sources, $official);
        }
        $format = (string) ($raw['format'] ?? '');
        if (!in_array($format, ['LEGS', 'SETS'], true)) {
            return $this->fail(['INVALID_FORMAT'], $raw, $sources, $official);
        }
        $resultType = $raw['result_type'] ?? null;
        if ($status === 'FINISHED' && !in_array($resultType, ['PLAYED', 'WALKOVER', 'BYE', 'RETIREMENT'], true)) {
            $reasons[] = 'MISSING_RESULT_TYPE';
        }
        $pa = is_array($raw['player_a'] ?? null) ? $raw['player_a'] : null;
        $pb = is_array($raw['player_b'] ?? null) ? $raw['player_b'] : null;
        if ($pa === null || ($pb === null && $resultType !== 'BYE')) {
            return $this->fail(['MISSING_PLAYER'], $raw, $sources, $official);
        }
        $ma = $this->matcher->match((string) ($pa['name'] ?? ''), $this->iso3($pa['country'] ?? null));
        $mb = $pb === null ? null : $this->matcher->match((string) ($pb['name'] ?? ''), $this->iso3($pb['country'] ?? null));
        foreach ([$ma, $mb] as $m) {
            if ($m !== null && $m['status'] !== PlayerMatcher::MATCHED) {
                $review[] = $m['status'] . '_PLAYER';
            }
        }
        if ($ma['player_id'] !== null && $mb !== null && $ma['player_id'] === $mb['player_id']) {
            $reasons[] = 'SAME_PLAYER_TWICE';
        }

        $statsA = $this->stats($pa, $reasons);
        $statsB = $pb === null ? null : $this->stats($pb, $reasons);
        $winner = $raw['winner'] ?? null;
        $bestLegs = $this->posInt($raw['best_of_legs'] ?? null);
        $bestSets = $this->posInt($raw['best_of_sets'] ?? null);

        if ($status === 'FINISHED') {
            if ($winner !== 'PLAYER_A' && $winner !== 'PLAYER_B') {
                $reasons[] = 'MISSING_WINNER';
            }
            if ($resultType === 'BYE' && $winner !== 'PLAYER_A') {
                $reasons[] = 'BYE_WINNER';
            }
            if (in_array($resultType, ['WALKOVER', 'BYE'], true)) {
                // Žádné vymyšlené legy ani statistiky u nehraného zápasu
                foreach ([$statsA, $statsB] as $s) {
                    if ($s !== null && array_filter($s, static fn ($v): bool => $v !== null && $v !== 0) !== []) {
                        $reasons[] = 'STATS_ON_UNPLAYED';
                        break;
                    }
                }
            }
            if ($resultType === 'PLAYED' && $statsB !== null) {
                $this->checkScore($format, $statsA, $statsB, (string) $winner, $bestLegs, $bestSets, $reasons);
            }
        } elseif ($winner !== null) {
            $reasons[] = 'WINNER_BEFORE_FINISH';
        }
        if ($status === 'FINISHED' && !$this->dateWithin(null, $tournament)) {
            $reasons[] = 'TOURNAMENT_NOT_STARTED';
        }

        if ($reasons !== [] || $ma['player_id'] === null || ($mb !== null && $mb['player_id'] === null)) {
            $all = array_values(array_unique(array_merge($reasons, $review)));

            return ['status' => $reasons !== [] ? self::REJECTED : self::MANUAL_REVIEW, 'reasons' => $all, 'match' => null, 'raw' => $raw, 'sources' => $sources, 'has_official' => $official];
        }

        // Kanonická orientace: hráč A = menší interní ID (stejný zápas ze dvou zdrojů = stejný řádek a otisk)
        $a = ['id' => (int) $ma['player_id'], 'stats' => $statsA];
        $b = $mb === null ? null : ['id' => (int) $mb['player_id'], 'stats' => $statsB];
        if ($b !== null && $b['id'] < $a['id']) {
            [$a, $b] = [$b, $a];
            $winner = $winner === 'PLAYER_A' ? 'PLAYER_B' : ($winner === 'PLAYER_B' ? 'PLAYER_A' : null);
        }
        $match = [
            'tournament_id' => (int) $tournament['id'],
            'round_code' => $round,
            'round_order' => self::ROUND_ORDER[$round],
            'player_a_id' => $a['id'],
            'player_b_id' => $b['id'] ?? null,
            'status' => $status,
            'result_type' => $status === 'FINISHED' ? $resultType : null,
            'format' => $format,
            'best_of_legs' => $bestLegs,
            'best_of_sets' => $bestSets,
            'legs_a' => $a['stats']['legs_won'],
            'legs_b' => $b['stats']['legs_won'] ?? null,
            'sets_a' => $a['stats']['sets_won'],
            'sets_b' => $b['stats']['sets_won'] ?? null,
            'stats_a' => $a['stats'],
            'stats_b' => $b['stats'] ?? null,
            'winner' => $winner,
        ];
        $match['match_key'] = self::matchKey((int) $tournament['id'], $round, $a['id'], $b['id'] ?? null);
        $match['content_hash'] = self::contentHash($match);

        return ['status' => self::ACCEPTED, 'reasons' => [], 'match' => $match, 'raw' => $raw, 'sources' => $sources, 'has_official' => $official];
    }

    /**
     * @param array<string, mixed> $p
     * @param list<string> $reasons
     * @return array<string, int|float|null>
     */
    private function stats(array $p, array &$reasons): array
    {
        $out = [];
        foreach (self::STAT_KEYS as $k) {
            $v = $p[$k] ?? null;
            if ($v === null) {
                $out[$k] = null;
                continue;
            }
            if ($k === 'average') {
                if (!is_int($v) && !is_float($v)) {
                    $reasons[] = 'INVALID_AVERAGE';
                    $out[$k] = null;
                    continue;
                }
                $v = round((float) $v, 2);
                if ($v < $this->settings->float('average_min') || $v > $this->settings->float('average_max')) {
                    $reasons[] = 'AVERAGE_OUT_OF_RANGE';
                }
                $out[$k] = $v;
                continue;
            }
            if (!is_int($v) || $v < 0) {
                $reasons[] = 'INVALID_' . strtoupper($k);
                $out[$k] = null;
                continue;
            }
            $out[$k] = $v;
        }
        $hc = $out['highest_checkout'];
        if ($hc !== null && ($hc < 2 || $hc > 170 || in_array($hc, self::IMPOSSIBLE_CHECKOUTS, true))) {
            $reasons[] = 'IMPOSSIBLE_CHECKOUT';
        }
        if ($hc !== null && $hc < 170 && ($out['checkouts_170'] ?? 0) > 0) {
            $reasons[] = 'CHECKOUT_170_ABOVE_HIGHEST';
        }
        if ($hc !== null && $hc < 100 && ($out['checkouts_100_169'] ?? 0) > 0) {
            $reasons[] = 'TON_CHECKOUT_ABOVE_HIGHEST';
        }
        $legs = $out['legs_won'];
        if ($legs !== null) {
            $checkouts = ($out['checkouts_100_169'] ?? 0) + ($out['checkouts_170'] ?? 0);
            if ($checkouts > $legs || ($out['nine_darters'] ?? 0) > $legs) {
                $reasons[] = 'MORE_CHECKOUTS_THAN_LEGS';
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     * @param list<string> $reasons
     */
    private function checkScore(string $format, array $a, array $b, string $winner, ?int $bestLegs, ?int $bestSets, array &$reasons): void
    {
        $key = $format === 'SETS' ? 'sets_won' : 'legs_won';
        $best = $format === 'SETS' ? $bestSets : $bestLegs;
        $wa = $a[$key];
        $wb = $b[$key];
        if ($wa === null || $wb === null) {
            // Vítěz je známý, skóre ne: BASIC bez legů (statistiky zůstanou NULL)
            return;
        }
        if ($wa === $wb) {
            $reasons[] = 'DRAW_SCORE';

            return;
        }
        if (($wa > $wb ? 'PLAYER_A' : 'PLAYER_B') !== $winner) {
            $reasons[] = 'WINNER_SCORE_MISMATCH';
        }
        if ($best !== null) {
            $need = intdiv($best, 2) + 1;
            if (max($wa, $wb) !== $need || min($wa, $wb) >= $need) {
                $reasons[] = 'SCORE_FORMAT_MISMATCH';
            }
        }
        $legsTotal = ($a['legs_won'] ?? 0) + ($b['legs_won'] ?? 0);
        foreach ([$a, $b] as $s) {
            if ($s['maximums_180'] !== null && $legsTotal > 0 && $s['maximums_180'] > $legsTotal * 4) {
                $reasons[] = 'TOO_MANY_180S';
            }
        }
    }

    /**
     * Povolené jen URL, které: jsou http(s), z povolené domény a poskytovatel je opravdu otevřel / citoval.
     *
     * @param list<mixed> $urls
     * @param list<string> $citations
     * @return array{0: list<string>, 1: bool}
     */
    /** Oficiální zdroj = přesný host z official_hosts; subdomény (omg.pdc.tv…) se nepočítají. */
    public function isOfficialUrl(string $url): bool
    {
        $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));
        $hosts = array_map(static fn (string $h): string => strtolower(trim($h)), $this->settings->list('official_hosts'));

        return $host !== '' && in_array($host, $hosts, true);
    }

    /** Do které nezávislé domény z corroborating_domains URL patří (subdoména = stejná doména), jinak null. */
    public function corroboratingDomain(string $url): ?string
    {
        $host = (string) preg_replace('/^www\./', '', strtolower((string) parse_url(trim($url), PHP_URL_HOST)));
        if ($host === '') {
            return null;
        }
        foreach ($this->settings->list('corroborating_domains') as $d) {
            $d = (string) preg_replace('/^www\./', '', strtolower(trim($d)));
            if ($d !== '' && ($host === $d || str_ends_with($host, '.' . $d))) {
                return $d;
            }
        }

        return null;
    }

    private function sources(array $urls, array $citations): array
    {
        $allowed = $this->settings->list('allowed_domains');
        $cited = [];
        foreach ($citations as $c) {
            $cited[$this->canonUrl($c)] = true;
        }
        $ok = [];
        $official = false;
        foreach ($urls as $u) {
            if (!is_string($u) || !preg_match('#^https?://#i', $u)) {
                continue;
            }
            $host = strtolower((string) parse_url($u, PHP_URL_HOST));
            if (!$this->domainIn($host, $allowed) || !isset($cited[$this->canonUrl($u)])) {
                continue;
            }
            $ok[] = $u;
            $official = $official || $this->isOfficialUrl($u);
        }

        return [array_values(array_unique($ok)), $official];
    }

    private function canonUrl(string $u): string
    {
        $p = parse_url(trim($u));
        if (!is_array($p) || !isset($p['host'])) {
            return $u;
        }
        // utm_* a fragment nemění obsah stránky
        $query = '';
        if (isset($p['query'])) {
            parse_str($p['query'], $q);
            $q = array_filter($q, static fn ($k): bool => !str_starts_with((string) $k, 'utm_'), ARRAY_FILTER_USE_KEY);
            ksort($q);
            $query = $q === [] ? '' : '?' . http_build_query($q);
        }

        return strtolower((string) preg_replace('/^www\./', '', $p['host'])) . rtrim((string) ($p['path'] ?? ''), '/') . $query;
    }

    /** @param list<string> $domains */
    private function domainIn(string $host, array $domains): bool
    {
        $host = (string) preg_replace('/^www\./', '', $host);
        foreach ($domains as $d) {
            $d = (string) preg_replace('/^www\./', '', strtolower(trim($d)));
            if ($host === $d || str_ends_with($host, '.' . $d)) {
                return true;
            }
        }

        return false;
    }

    private function sameTournament(string $expected, string $got): bool
    {
        $e = Text::normalizeName($expected);
        $g = Text::normalizeName($got);
        if ($e === '' || $g === '') {
            return false;
        }
        // Číslované turnaje (Players Championship 12) se musí shodovat i v čísle
        preg_match('/\b(\d{1,3})$/', $e, $ne);
        preg_match('/\b(\d{1,3})\b/', $g, $ng);
        if (($ne[1] ?? null) !== null && ($ng[1] ?? null) !== $ne[1]) {
            return false;
        }
        $e = (string) preg_replace('/\b(19|20)\d{2}\b/', '', $e);

        return str_contains($g, trim($e));
    }

    /** Datum (nebo „dnes“, když $date je null) leží v okně turnaje ±1 den. */
    private function dateWithin(?string $date, array $tournament): bool
    {
        $start = $tournament['start_date'] ?? null;
        $end = $tournament['end_date'] ?? $start;
        if ($start === null) {
            return $date === null;
        }
        if ($date === null) {
            return \App\Fantasy\Support\Clock::now()->format('Y-m-d') >= $start;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $from = (new \DateTimeImmutable($start))->modify('-1 day')->format('Y-m-d');
        $to = (new \DateTimeImmutable((string) $end))->modify('+1 day')->format('Y-m-d');

        return $date >= $from && $date <= $to;
    }

    private function posInt(mixed $v): ?int
    {
        return is_int($v) && $v > 0 ? $v : null;
    }

    private function iso3(mixed $c): ?string
    {
        $c = strtoupper(trim((string) ($c ?? '')));

        return preg_match('/^[A-Z]{3}$/', $c) === 1 ? $c : null;
    }

    /**
     * @param list<string> $reasons
     * @param array<string, mixed> $raw
     * @param list<string> $sources
     * @return array{status: string, reasons: list<string>, match: null, raw: array<string, mixed>, sources: list<string>, has_official: bool}
     */
    private function fail(array $reasons, array $raw, array $sources, bool $official): array
    {
        return ['status' => self::REJECTED, 'reasons' => $reasons, 'match' => null, 'raw' => $raw, 'sources' => $sources, 'has_official' => $official];
    }
}
