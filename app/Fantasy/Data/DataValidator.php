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

    public const STAT_KEYS = ['legs_won', 'sets_won', 'average', 'first_nine_average', 'maximums_180', 'scores_140_plus', 'scores_100_plus',
        'checkouts_100_169', 'checkouts_170', 'highest_checkout', 'checkout_percentage', 'nine_darters'];

    /** Statistiky s desetinnou hodnotou a jejich věrohodný rozsah (nastavení / pevná mez). */
    private const FLOAT_STATS = ['average', 'first_nine_average', 'checkout_percentage'];

    public function __construct(
        private readonly PlayerMatcher $matcher,
        private readonly FantasySettings $settings,
        private readonly SourceRegistry $registry,
    ) {
    }

    public function registry(): SourceRegistry
    {
        return $this->registry;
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
                'entry_status' => in_array($entry, Schemas::ENTRY_STATUSES, true) ? $entry : null,
                'seed' => isset($p['seed']) && is_int($p['seed']) && $p['seed'] > 0 ? $p['seed'] : null,
                'entry_route' => is_string($p['entry_route'] ?? null) ? mb_substr(trim($p['entry_route']), 0, 48) : null, 'raw' => $p,
            ];
        }

        return ['batch_ok' => true, 'batch_reasons' => [], 'list_status' => $listStatus, 'players' => $players, 'sources' => $sources];
    }

    /**
     * Kalendář sezóny. Termín se přijme jen jako CONFIRMED se zdrojem; odhad nebo „TBC“ se uloží bez data.
     *
     * @param array{data: array<string, mixed>, citations: list<string>} $result
     * @return array{batch_ok: bool, batch_reasons: list<string>, items: list<array{status: string, reasons: list<string>, row: array<string, mixed>|null, sources: list<string>, has_official: bool, raw: array<string, mixed>}>}
     */
    public function seasonCalendar(int $season, array $result): array
    {
        $data = $result['data'];
        if (($data['schema_version'] ?? null) !== Schemas::VERSION || !is_array($data['tournaments'] ?? null)) {
            return ['batch_ok' => false, 'batch_reasons' => ['INVALID_STRUCTURE'], 'items' => []];
        }
        if ((int) ($data['season'] ?? 0) !== $season) {
            return ['batch_ok' => false, 'batch_reasons' => ['SEASON_MISMATCH'], 'items' => []];
        }
        // Sezóna PDC začíná MS v prosinci předchozího roku
        $from = ($season - 1) . '-11-01';
        $to = $season . '-12-31';
        $items = [];
        $seen = [];
        foreach ($data['tournaments'] as $t) {
            if (!is_array($t)) {
                $items[] = ['status' => self::REJECTED, 'reasons' => ['INVALID_STRUCTURE'], 'row' => null, 'sources' => [], 'has_official' => false, 'raw' => []];
                continue;
            }
            $reasons = [];
            [$sources, $official] = $this->sources((array) ($t['source_urls'] ?? []), $result['citations']);
            if ($sources === []) {
                $reasons[] = 'NO_VALID_SOURCE';
            }
            $name = trim((string) ($t['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 160) {
                $reasons[] = 'INVALID_NAME';
            }
            $category = (string) ($t['category'] ?? '');
            if (!in_array($category, Schemas::CALENDAR_CATEGORIES, true)) {
                $reasons[] = 'INVALID_CATEGORY';
            }
            $dateStatus = (string) ($t['date_status'] ?? 'TBC');
            $start = $this->isoDate($t['start_date'] ?? null);
            $end = $this->isoDate($t['end_date'] ?? null) ?? $start;
            if ($dateStatus === 'CONFIRMED') {
                if ($start === null) {
                    $reasons[] = 'MISSING_DATE';
                } elseif ($start < $from || $start > $to) {
                    $reasons[] = 'DATE_OUTSIDE_SEASON';
                } elseif ($end < $start || (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable((string) $end))->days > 24) {
                    $reasons[] = 'INVALID_DATE_RANGE';
                }
            } else {
                // Nepotvrzený termín se nikdy neuloží jako datum
                $start = null;
                $end = null;
            }
            $deadline = $this->isoDate($t['registration_deadline'] ?? null);
            if ($deadline !== null && $start !== null && $deadline > $start) {
                $deadline = null;
            }
            $prize = $t['prize_fund_gbp'] ?? null;
            $prize = is_int($prize) && $prize > 0 && $prize <= 50_000_000 ? $prize : null;
            $key = Text::normalizeName($name);
            if ($key !== '' && isset($seen[$key])) {
                $reasons[] = 'DUPLICATE_IN_BATCH';
            }
            $seen[$key] = true;
            $format = (string) ($t['format'] ?? 'UNKNOWN');
            $status = (string) ($t['status'] ?? 'SCHEDULED');
            $row = $reasons !== [] ? null : [
                'name' => $name, 'category' => $category, 'start_date' => $start, 'end_date' => $end, 'date_status' => $dateStatus,
                'venue' => $this->shortText($t['venue'] ?? null, 160), 'city' => $this->shortText($t['city'] ?? null, 120),
                'country_code' => $this->iso3($t['country'] ?? null), 'format_type' => in_array($format, ['LEGS', 'SETS', 'MIXED', 'UNKNOWN'], true) ? $format : 'UNKNOWN',
                'registration_deadline' => $deadline, 'prize_fund_gbp' => $prize,
                'status' => in_array($status, ['SCHEDULED', 'RESCHEDULED', 'POSTPONED', 'CANCELLED', 'IN_PROGRESS', 'COMPLETED'], true) ? $status : 'SCHEDULED',
            ];
            $items[] = ['status' => $reasons === [] ? self::ACCEPTED : self::REJECTED, 'reasons' => $reasons, 'row' => $row, 'sources' => $sources, 'has_official' => $official, 'raw' => $t];
        }

        return ['batch_ok' => true, 'batch_reasons' => [], 'items' => $items];
    }

    /**
     * Žebříček / seznam Tour Card. Neznámý hráč se nikdy nepřiřadí odhadem.
     *
     * @param array{data: array<string, mixed>, citations: list<string>} $result
     * @return array{batch_ok: bool, batch_reasons: list<string>, as_of: string|null, complete: bool, sources: list<string>, has_official: bool, entries: list<array{status: string, reasons: list<string>, player_id: int|null, position: int, amount: int|null, name: string, country: string|null}>}
     */
    public function rankings(string $system, array $result): array
    {
        $data = $result['data'];
        $empty = ['as_of' => null, 'complete' => false, 'sources' => [], 'has_official' => false, 'entries' => []];
        if (($data['schema_version'] ?? null) !== Schemas::VERSION || !is_array($data['entries'] ?? null)) {
            return ['batch_ok' => false, 'batch_reasons' => ['INVALID_STRUCTURE']] + $empty;
        }
        if (($data['ranking_system'] ?? null) !== $system) {
            return ['batch_ok' => false, 'batch_reasons' => ['RANKING_SYSTEM_MISMATCH']] + $empty;
        }
        [$sources, $official] = $this->sources((array) ($data['source_urls'] ?? []), $result['citations']);
        $asOf = $this->isoDate($data['as_of'] ?? null);
        $batch = [];
        if ($sources === []) {
            $batch[] = 'NO_VALID_SOURCE';
        }
        if ($asOf === null || $asOf > \App\Fantasy\Support\Clock::now()->modify('+1 day')->format('Y-m-d')) {
            $batch[] = 'INVALID_AS_OF';
        }
        if ($batch !== []) {
            return ['batch_ok' => false, 'batch_reasons' => $batch] + $empty;
        }
        $isList = $system === 'tour_card_holders';
        $entries = [];
        $positions = [];
        $players = [];
        foreach ($data['entries'] as $i => $e) {
            $name = trim((string) ($e['name'] ?? ''));
            $pos = $isList ? $i + 1 : ($e['position'] ?? null);
            $reasons = [];
            if (!is_int($pos) || $pos < 1 || $pos > 5000) {
                $reasons[] = 'INVALID_POSITION';
                $pos = 0;
            } elseif (!$isList && isset($positions[$pos])) {
                // Dělené pořadí je v Order of Merit možné jen při stejné částce
                $prev = $entries[$positions[$pos]];
                if ($prev['amount'] === null || $prev['amount'] !== ($e['prize_money_gbp'] ?? null)) {
                    $reasons[] = 'DUPLICATE_POSITION';
                }
            }
            $amount = $e['prize_money_gbp'] ?? null;
            $amount = is_int($amount) && $amount >= 0 ? $amount : null;
            $country = $this->iso3($e['country'] ?? null);
            $m = $this->matcher->match($name, $country);
            $status = $m['status'] === PlayerMatcher::MATCHED ? self::ACCEPTED : self::MANUAL_REVIEW;
            if ($m['status'] !== PlayerMatcher::MATCHED) {
                $reasons[] = $m['status'] . '_PLAYER';
            }
            if ($m['player_id'] !== null && isset($players[$m['player_id']])) {
                $reasons[] = 'DUPLICATE_PLAYER';
            }
            if (array_intersect($reasons, ['INVALID_POSITION', 'DUPLICATE_POSITION', 'DUPLICATE_PLAYER']) !== []) {
                $status = self::REJECTED;
            }
            if ($m['player_id'] !== null) {
                $players[$m['player_id']] = true;
            }
            $positions[$pos] = count($entries);
            $entries[] = ['status' => $status, 'reasons' => $reasons, 'player_id' => $m['player_id'], 'position' => $pos, 'amount' => $amount, 'name' => $name, 'country' => $country, 'match' => $m['status']];
        }

        return ['batch_ok' => true, 'batch_reasons' => [], 'as_of' => $asOf, 'complete' => (bool) ($data['complete'] ?? false), 'sources' => $sources, 'has_official' => $official, 'entries' => $entries];
    }

    /** Kanonický otisk výsledku (nezávislý na pořadí hráčů ve zdroji). @param array<string, mixed> $m */
    public static function contentHash(array $m): string
    {
        // Chybějící statistika (NULL) se do otisku nepočítá: nové pole ve schématu tak nezmění otisk starších pozorování
        $strip = static fn (?array $s): ?array => $s === null ? null : array_filter($s, static fn ($v): bool => $v !== null);
        $m['stats_a'] = $strip($m['stats_a'] ?? null);
        $m['stats_b'] = $strip($m['stats_b'] ?? null);
        if (is_array($m['stats_a'])) {
            ksort($m['stats_a']);
        }
        if (is_array($m['stats_b'])) {
            ksort($m['stats_b']);
        }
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
            // Metadata mimo otisk výsledku
            'external_id' => is_string($raw['external_id'] ?? null) && preg_match('/^[A-Za-z0-9_\-:.]{1,128}$/', $raw['external_id']) === 1 ? $raw['external_id'] : null,
            'scheduled_at' => $this->dateTimeIn($raw['scheduled_start'] ?? null, $tournament),
            'finished_at' => $status === 'FINISHED' ? $this->dateTimeIn($raw['finished_at'] ?? null, $tournament) : null,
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
            if (in_array($k, self::FLOAT_STATS, true)) {
                if (!is_int($v) && !is_float($v)) {
                    $reasons[] = 'INVALID_' . strtoupper($k);
                    $out[$k] = null;
                    continue;
                }
                $v = round((float) $v, 2);
                [$min, $max] = match ($k) {
                    'average' => [$this->settings->float('average_min'), $this->settings->float('average_max')],
                    // First 9 bývá vyšší než průměr zápasu; 180 = devět šipek za 180
                    'first_nine_average' => [$this->settings->float('average_min'), 180.0],
                    default => [0.0, 100.0],
                };
                if ($v < $min || $v > $max) {
                    $reasons[] = strtoupper($k) . '_OUT_OF_RANGE';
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
        if ($wa === null && $wb === null) {
            // Vítěz je známý, skóre ne: BASIC bez legů (statistiky zůstanou NULL)
            return;
        }
        if ($wa === null || $wb === null) {
            // Skóre jen jednoho hráče = neúplný nebo špatně přečtený výsledek
            $reasons[] = 'PARTIAL_SCORE';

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

    /** Oficiální zdroj = přesný host z official_hosts; subdomény (omg.pdc.tv…) se nepočítají. */
    public function isOfficialUrl(string $url): bool
    {
        $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));
        $hosts = array_map(static fn (string $h): string => strtolower(trim($h)), $this->settings->list('official_hosts'));

        return $host !== '' && in_array($host, $hosts, true);
    }

    /**
     * Nezávislý zdroj pro ověření shodou = feed skupina z registru (Flashscore, Livesport a Darts24 jsou jedna skupina).
     * Null, když se zdroj do shody nepočítá (Wikipedie, odvozené žebříčky, vypnutý zdroj).
     */
    public function corroboratingGroup(string $url): ?string
    {
        return $this->registry->feedGroupForUrl($url);
    }

    /**
     * Povolené jen URL, které: jsou http(s), patří aktivnímu zdroji povolenému pro web search
     * a poskytovatel je opravdu otevřel / citoval.
     *
     * @param list<mixed> $urls
     * @param list<string> $citations
     * @return array{0: list<string>, 1: bool}
     */
    public function sources(array $urls, array $citations): array
    {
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
            if (!$this->registry->isSearchAllowedUrl($u) || !isset($cited[$this->canonUrl($u)])) {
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

    /** ISO 8601 čas převedený na UTC; jen v okně turnaje ±2 dny, jinak null (čas se nikdy nedomýšlí). */
    private function dateTimeIn(mixed $v, array $tournament): ?string
    {
        if (!is_string($v) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})?$/', $v) !== 1) {
            return null;
        }
        try {
            $t = (new \DateTimeImmutable($v, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
        $day = $t->format('Y-m-d');
        $from = isset($tournament['start_date']) ? (new \DateTimeImmutable((string) $tournament['start_date']))->modify('-2 days')->format('Y-m-d') : null;
        $to = isset($tournament['end_date']) ? (new \DateTimeImmutable((string) $tournament['end_date']))->modify('+2 days')->format('Y-m-d') : null;
        if (($from !== null && $day < $from) || ($to !== null && $day > $to)) {
            return null;
        }

        return $t->format('Y-m-d H:i:s');
    }

    private function isoDate(mixed $v): ?string
    {
        if (!is_string($v) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $v;
    }

    private function shortText(mixed $v, int $max): ?string
    {
        $v = is_string($v) ? trim(strip_tags($v)) : '';

        return $v === '' ? null : mb_substr($v, 0, $max);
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
