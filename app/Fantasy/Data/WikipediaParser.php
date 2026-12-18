<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

use App\Fantasy\Support\Text;

/**
 * Čtení žebříčků, hráčů a výsledků z wikitextu anglické Wikipedie (pavouky, skupiny, tabulky UK Open).
 * Jen čte, co na stránce je: nedohraný zápas, kontumace nebo volný los se nepřevede, chybějící průměr zůstane null.
 */
final class WikipediaParser
{
    /** Různé zápisy zemí → kódy používané v Dartiqo (kódy šipkařských svazů, ENG/SCO/WAL/NIR zvlášť). */
    private const COUNTRIES = [
        'IRE' => 'IRL', 'CHE' => 'SUI', 'DEU' => 'GER', 'NLD' => 'NED', 'PRT' => 'POR', 'HRV' => 'CRO', 'LVA' => 'LAT', 'SVN' => 'SLO', 'GRC' => 'GRE', 'JAP' => 'JPN',
        'MNG' => 'MGL', 'MYS' => 'MAS', 'PHL' => 'PHI', 'SIN' => 'SGP', 'SPA' => 'ESP', 'TWN' => 'TPE', 'TAI' => 'TPE', 'ZAF' => 'RSA', 'DNK' => 'DEN', 'BHR' => 'BRN', 'BHS' => 'BAH',
    ];
    private const MONTHS = ['january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6, 'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12];
    private const FLAG = '\{\{(?:#invoke:DartsRankings\|)?PDCFlagR?\|((?:[^{}]|\{\{[^{}]*\}\})*)\}\}';

    public static function country(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return preg_match('/^[A-Z]{3}$/', $code) === 1 ? (self::COUNTRIES[$code] ?? $code) : null;
    }

    /**
     * Modul Module:DartsRankings/data/… (jen aktuální tabulka, ne předchozí).
     *
     * @return array{as_of: string, rows: list<array{name: string, position: int, value: int}>}
     */
    public static function rankingModule(string $lua): array
    {
        if (preg_match('/data\.updated\s*=\s*\{\s*day\s*=\s*(\d+)\s*,\s*month\s*=\s*\'(\w+)\'\s*,\s*year\s*=\s*(\d{4})/', $lua, $d) !== 1
            || preg_match('/data\.rankings\s*=\s*\{(.*?)(?:data\.\w+\s*=|\z)/s', $lua, $body) !== 1) {
            throw new \RuntimeException('Modul žebříčku nemá očekávaný tvar.');
        }
        preg_match_all('/^\s*\{\s*"([^"]+)"\s*,\s*(\d+)\s*,\s*"£?([\d,]+)"/mu', $body[1], $m, PREG_SET_ORDER);

        return ['as_of' => sprintf('%s-%02d-%02d', $d[3], self::MONTHS[strtolower($d[2])], $d[1]),
            'rows' => array_map(static fn (array $r): array => ['name' => trim($r[1]), 'position' => (int) $r[2], 'value' => (int) str_replace(',', '', $r[3])], $m)];
    }

    /** Seznam hráčů modulu: normalizované jméno → [jméno, příjmení, země]. @return array<string, array{first: string, last: string, country: string|null}> */
    public static function playerModule(string $lua): array
    {
        preg_match_all('/^\s*\{\s*"([^"]+)"\s*,\s*"([^"]*)"\s*,\s*"([^"]*)"\s*,\s*"([^"]*)"/m', $lua, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $r) {
            if ($r[1] === 'Name') {
                continue;
            }
            $out[Text::normalizeName($r[1])] ??= ['first' => trim($r[3]), 'last' => trim($r[4]), 'country' => self::country($r[2])];
        }

        return $out;
    }

    /**
     * Tabulka „… ranking top N (as of …)“ ze stránky sekundární tour.
     *
     * @return array{as_of: string, rows: list<array{name: string, country: string|null, position: int, value: int}>}
     */
    public static function tourTable(string $wiki): array
    {
        if (preg_match('/\|\+[^\n]*ranking top \d+[^\n]*/', $wiki, $cap, PREG_OFFSET_CAPTURE) !== 1) {
            throw new \RuntimeException('Stránka nemá tabulku Order of Merit.');
        }
        if (preg_match('/\{\{As of\|(\d{4})\|(\d{1,2})\|(\d{1,2})/i', $cap[0][0], $d) === 1) {
            $asOf = sprintf('%s-%02d-%02d', $d[1], $d[2], $d[3]);
        } elseif (preg_match('/as of (\d{1,2}) (\w+) (\d{4})/i', $cap[0][0], $d) === 1) {
            $asOf = sprintf('%s-%02d-%02d', $d[3], self::MONTHS[strtolower($d[2])], $d[1]);
        } else {
            throw new \RuntimeException('Tabulka Order of Merit nemá datum.');
        }
        $table = substr($wiki, $cap[0][1]);
        $table = substr($table, 0, (int) (strpos($table, "\n|}") ?: strlen($table)));
        preg_match_all('/\|align=center\|\s*(\d+)\s*\|\|[^\n]*?\{\{flagathlete\|(?:\[\[(?:[^\]|]*\|)?([^\]]+)\]\]|([^|\[\]]+))\|(\w{3})\}\}[^\n]*?£([\d,]+)/u', $table, $m, PREG_SET_ORDER);

        return ['as_of' => $asOf, 'rows' => array_map(static fn (array $r): array => [
            'name' => trim($r[2] !== '' ? $r[2] : $r[3]), 'country' => self::country($r[4]), 'position' => (int) $r[1], 'value' => (int) str_replace(',', '', $r[5]),
        ], $m)];
    }

    /**
     * Dohrané zápasy jedné stránky nebo její části.
     *
     * @param string $start první den turnaje (YYYY-MM-DD), $today den stažení – nic pozdějšího se neukládá
     * @return list<array<string, mixed>>
     */
    public static function matches(string $wiki, string $start, string $today): array
    {
        $wiki = (string) preg_replace(['/<ref[^>]*\/>/', '/<ref.*?<\/ref>/s', '/<!--.*?-->/s'], '', $wiki);
        $days = self::schedule($wiki, $start);
        $out = [];
        // Pavouky: |RD2-team03 = …, sousední liché a sudé číslo hrají spolu
        foreach (self::templates($wiki, '/\{\{(?:#invoke:bracket\|)?\d+TeamBracket/') as $b) {
            preg_match_all('/\|\s*RD(\d)\s*=\s*([^\n]*)/', $b, $heads, PREG_SET_ORDER);
            $rounds = array_column(array_map(static fn (array $h): array => [(int) $h[1], self::roundHead($h[2], $start)], $heads), 1, 0);
            preg_match_all('/\|\s*RD(\d)-team(\d+)\s*=((?:(?!\|\s*RD\d-).)*)/s', $b, $teams, PREG_SET_ORDER);
            preg_match_all('/\|\s*RD(\d)-score(\d+)\s*=([^\n]*)/', $b, $scores, PREG_SET_ORDER);
            $t = $s = [];
            foreach ($teams as $x) {
                $t[(int) $x[1]][(int) $x[2]] = self::player($x[3]);
            }
            foreach ($scores as $x) {
                $s[(int) $x[1]][(int) $x[2]] = trim(str_replace("'", '', $x[3]));
            }
            foreach ($t as $r => $list) {
                foreach ($list as $n => $a) {
                    if ($n % 2 === 1) {
                        $out[] = self::match($rounds[$r] ?? null, $a, $list[$n + 1] ?? null, $s[$r][$n] ?? '', $s[$r][$n + 1] ?? '', $days, $start, $today);
                    }
                }
            }
        }
        // Skupiny (Grand Slam) a tabulky kol (UK Open): hráč – výsledek – hráč
        foreach (self::sections($wiki) as [$title, $text]) {
            $round = match (true) {
                preg_match('/^Group [A-H]$/', $title) === 1 => 'GROUP',
                preg_match('/^(First|Second|Third|Fourth|Fifth|Sixth) round$/', $title) === 1 => ['First' => 'ROUND_1', 'Second' => 'ROUND_2', 'Third' => 'ROUND_3', 'Fourth' => 'ROUND_4', 'Fifth' => 'LAST_32', 'Sixth' => 'LAST_16'][strtok($title, ' ')],
                $title === 'Quarter-finals' => 'QUARTER_FINAL',
                default => null,
            };
            if ($round === null || str_contains($text, 'TeamBracket')) {
                continue;
            }
            preg_match_all('/' . self::FLAG . '([^{]*?(?:\{\{dart score\|(\d+)\|(\d+)\}\}|\|\s*\'*(\d+)\'*\s*–\s*\'*(\d+)\'*\s*\n)[^{]*?)' . self::FLAG . '/u', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($m as $x) {
                $date = self::lastDate(substr($wiki, 0, strpos($wiki, $text) + $x[0][1]), $start);
                $out[] = self::match(['code' => $round, 'from' => $date, 'to' => $date, 'best_of' => null, 'format' => 'LEGS'],
                    self::player('{{PDCFlag|' . $x[1][0] . '}}'), self::player('{{PDCFlag|' . $x[7][0] . '}}'),
                    $x[3][0] !== '' && $x[3][1] >= 0 ? $x[3][0] : $x[5][0], $x[4][0] !== '' && $x[4][1] >= 0 ? $x[4][0] : $x[6][0], $days, $start, $today);
            }
        }
        $seen = [];

        return array_values(array_filter($out, static function (?array $m) use (&$seen): bool {
            if ($m === null) {
                return false;
            }
            $names = [Text::normalizeName($m['a']), Text::normalizeName($m['b'])];
            sort($names);
            $key = $m['round'] . '|' . implode('|', $names);

            return !isset($seen[$key]) && ($seen[$key] = true);
        }));
    }

    /** Oddíly stránky podle nadpisů všech úrovní. @return list<array{0: string, 1: string}> */
    public static function sections(string $wiki): array
    {
        $parts = preg_split('/^=+\s*(.+?)\s*=+\s*$/m', $wiki, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $out = [];
        for ($i = 1; $i < count($parts); $i += 2) {
            $out[] = [trim($parts[$i]), $parts[$i + 1] ?? ''];
        }

        return $out;
    }

    /** „16 October“ nebo „October 16“ vůči začátku turnaje (leden po prosincovém začátku je další rok). */
    private static function date(string $day, string $month, string $start): ?string
    {
        $mo = self::MONTHS[strtolower($month)] ?? null;
        if ($mo === null) {
            return null;
        }
        $year = (int) substr($start, 0, 4) + ($mo < (int) substr($start, 5, 2) - 6 ? 1 : 0);

        return checkdate($mo, (int) $day, $year) ? sprintf('%d-%02d-%02d', $year, $mo, $day) : null;
    }

    /** @return array{code: string, from: string|null, to: string|null, best_of: int|null, format: string}|null */
    private static function roundHead(string $raw, string $start): ?array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', str_replace(["'", '{{nowrap|1=', '{{nowrap|', '}}'], ' ', strip_tags(str_replace('<br', ' <br', $raw)))));
        $code = null;
        foreach (['/^First round/i' => 'ROUND_1', '/^Second round/i' => 'ROUND_2', '/^Third round/i' => 'ROUND_3', '/^Fourth round/i' => 'ROUND_4', '/^Last 64/i' => 'LAST_64', '/^Last 32/i' => 'LAST_32',
            '/^Last 16/i' => 'LAST_16', '/^Quarter-?finals?/i' => 'QUARTER_FINAL', '/^Semi-?finals?/i' => 'SEMI_FINAL', '/^Final/i' => 'FINAL'] as $re => $c) {
            if (preg_match($re, $text) === 1) {
                $code = $c;
                break;
            }
        }
        if ($code === null) {
            return null;
        }
        preg_match('/best of (\d+) (legs|sets)/i', $text, $b);
        $from = $to = null;
        if (preg_match('/(\d{1,2})(?: (\w+))?(?:\s*–\s*(\d{1,2}))? (' . implode('|', array_keys(self::MONTHS)) . ')/iu', $text, $d) === 1) {
            $to = self::date(($d[3] ?? '') !== '' ? $d[3] : $d[1], $d[4], $start);
            $from = self::date($d[1], isset(self::MONTHS[strtolower($d[2] ?? '')]) ? $d[2] : $d[4], $start);
        }

        return ['code' => $code, 'from' => $from, 'to' => $to, 'best_of' => isset($b[1]) ? (int) $b[1] : null, 'format' => strtolower($b[2] ?? 'legs') === 'sets' ? 'SETS' : 'LEGS'];
    }

    /** Rozpis po dnech: dvojice jmen → den (kvůli kolům hraným víc dní). @return array<string, string> */
    private static function schedule(string $wiki, string $start): array
    {
        $out = [];
        $day = null;
        $months = implode('|', array_keys(self::MONTHS));
        foreach (explode("\n", $wiki) as $line) {
            if (preg_match('/(?:Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)day,? (\d{1,2}) (' . $months . ')/i', $line, $d) === 1 && !str_contains($line, 'PDCFlag')) {
                $day = self::date($d[1], $d[2], $start);
            }
            if ($day !== null && preg_match_all('/' . self::FLAG . '/', $line, $f) === 2) {
                $out[self::pair(self::args($f[1][0])['name'], self::args($f[1][1])['name'])][] = $day;
            }
        }

        return array_map(static fn (array $d): string => implode(',', array_unique($d)), $out);
    }

    private static function lastDate(string $before, string $start): ?string
    {
        preg_match_all('/(\d{1,2}) (' . implode('|', array_keys(self::MONTHS)) . ')\b/i', $before, $m, PREG_SET_ORDER);
        $last = end($m);

        return $last === false ? null : self::date($last[1], $last[2], $start);
    }

    private static function pair(string $a, string $b): string
    {
        $n = [Text::normalizeName($a), Text::normalizeName($b)];
        sort($n);

        return implode('|', $n);
    }

    /** @return array{name: string, country: string|null, avg: float|null} */
    private static function args(string $raw): array
    {
        $out = ['name' => '', 'country' => null, 'avg' => null];
        $raw = (string) preg_replace(['/\{\{[^{}]*\}\}/', '/\[\[(?:[^\]|]*\|)?([^\]]+)\]\]/'], ['', '$1'], $raw);
        $txt = null;
        foreach (explode('|', $raw) as $arg) {
            $arg = trim((string) preg_replace('/\s+/u', ' ', $arg));
            if (preg_match('/^avg\s*=\s*\(?([\d.]+)/', $arg, $m) === 1) {
                $out['avg'] = (float) $m[1];
            } elseif (preg_match('/^(flag|txt)\s*=\s*(.+)$/', $arg, $m) === 1) {
                $m[1] === 'flag' ? $out['country'] = self::country($m[2]) : $txt = $m[2];
            } elseif ($out['name'] === '' && $arg !== '' && !str_contains($arg, '=') && preg_match('/\p{L}/u', $arg) === 1) {
                $out['name'] = trim($arg, "' ");
            }
        }
        if ($out['name'] === '' && $txt !== null && !str_starts_with($txt, '(')) {
            $out['name'] = trim($txt, "' ");
        }
        if ($out['avg'] !== null && ($out['avg'] < 30 || $out['avg'] > 170)) {
            $out['avg'] = null;
        }

        return $out;
    }

    /** @return array{name: string, country: string|null, avg: float|null}|null */
    private static function player(string $raw): ?array
    {
        if (preg_match('/' . self::FLAG . '/', $raw, $m) !== 1) {
            return null;
        }
        $p = self::args($m[1]);

        return $p['name'] === '' ? null : $p;
    }

    /**
     * @param array{code: string, from: string|null, to: string|null, best_of: int|null, format: string}|null $round
     * @param array<string, string> $days
     * @return array<string, mixed>|null
     */
    private static function match(?array $round, ?array $a, ?array $b, string $sa, string $sb, array $days, string $start, string $today): ?array
    {
        if ($round === null || $a === null || $b === null || !ctype_digit($sa) || !ctype_digit($sb) || $sa === $sb || ($sa . $sb) === '00') {
            return null;
        }
        $need = $round['best_of'] === null ? null : intdiv($round['best_of'], 2) + 1;
        // Rozehraný zápas (nikdo ještě nemá potřebný počet) není výsledek
        if ($need !== null && max((int) $sa, (int) $sb) < $need) {
            return null;
        }
        $date = $round['from'] ?? $start;
        if ($round['to'] !== null && $round['to'] !== $round['from']) {
            foreach (explode(',', $days[self::pair($a['name'], $b['name'])] ?? '') as $d) {
                if ($d >= $date && $d <= $round['to']) {
                    $date = $d;
                    break;
                }
            }
        }
        if ($date > $today) {
            return null;
        }

        return array_filter(['round' => $round['code'], 'date' => $date, 'format' => $round['format'], 'best_of' => $round['best_of'], 'a' => $a['name'], 'b' => $b['name'],
            'score' => [(int) $sa, (int) $sb], 'avg' => [$a['avg'], $b['avg']], 'countries' => $a['country'] === null && $b['country'] === null ? null : [$a['country'], $b['country']]], static fn (mixed $v): bool => $v !== null);
    }

    /** Celé šablony začínající vzorem $open (včetně vnořených). @return list<string> */
    private static function templates(string $wiki, string $open): array
    {
        $out = [];
        $at = 0;
        while (preg_match($open, $wiki, $m, PREG_OFFSET_CAPTURE, $at) === 1) {
            $at = $m[0][1];
            $depth = 0;
            for ($i = $at, $n = strlen($wiki); $i < $n - 1; $i++) {
                $two = $wiki[$i] . $wiki[$i + 1];
                if ($two === '{{') {
                    $depth++;
                    $i++;
                } elseif ($two === '}}') {
                    $depth--;
                    $i++;
                    if ($depth === 0) {
                        break;
                    }
                }
            }
            $out[] = substr($wiki, $at, $i - $at + 1);
            $at = $i;
        }

        return $out;
    }
}
