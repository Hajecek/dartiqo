<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Převod stránky turnaje z dartscores.co.uk a průběhu legů na řádky souboru dartiqo.dartscores/1.
 *
 * Stránka u části zápasů neuvádí zavření správně: „nejvyšší zavření 0“ u hráče s vyhranými legy a „0 zavření 100+“ vedle
 * nejvyššího zavření 121 znamenají chybějící údaj. Takové hodnoty jsou null, dokud je přesně nespočítá úplný průběh legů.
 * Přednost má vždy úplný průběh legů (withVisits).
 * Úspěšnost označená „(visits)“ se počítá z návštěv, ne z šipek na double, proto se nepřebírá.
 */
final class DartScoresPage
{
    private const ROUNDS = ['final' => 'FINAL', 'semi-finals' => 'SEMI_FINAL', 'quarter-finals' => 'QUARTER_FINAL', 'last 16' => 'LAST_16', 'last 32' => 'LAST_32', 'last 48' => 'LAST_64',
        'last 64' => 'LAST_64', 'last 96' => 'LAST_128', 'last 128' => 'LAST_128', 'round 1' => 'GROUP', 'round 2' => 'GROUP', 'round 3' => 'GROUP'];

    /** @return list<array<string, mixed>> dohrané zápasy stránky */
    public static function matches(string $html, int $year, bool $sets = false): array
    {
        $out = [];
        $divider = '';
        preg_match_all('#<span class="round-divider-label">([^<]*)</span>|<article class="darts-match-card[^"]*">(.*?)</article>#s', $html, $blocks, PREG_SET_ORDER);
        foreach ($blocks as $b) {
            if (!isset($b[2])) {
                $divider = trim(html_entity_decode($b[1]));
                continue;
            }
            $card = $b[2];
            if (preg_match('#class="darts-status final">#', $card) !== 1
                || preg_match('#class="darts-score" aria-label="([^"]*)"#', $card, $label) !== 1
                || preg_match('/^(.+?) (\d+), (.+) (\d+)$/u', html_entity_decode($label[1], ENT_QUOTES), $s) !== 1) {
                continue;
            }
            preg_match('#darts-match-context right">\s*<span>([^<]*)</span>#', $card, $own);
            $round = $divider !== '' ? $divider : trim(html_entity_decode($own[1] ?? ''));
            preg_match('#data-match-visits-id="(\d+)"#', $card, $id);
            preg_match('#darts-match-context">\s*<strong>([^<]*)</strong>#', $card, $day);
            $stats = preg_match('#data-match-share="([^"]*)"#', $card, $share) === 1 ? (json_decode(html_entity_decode($share[1], ENT_QUOTES), true)['stats'] ?? []) : [];
            $score = [(int) $s[2], (int) $s[4]];
            $out[] = ['id' => isset($id[1]) ? (int) $id[1] : null, 'round' => self::ROUNDS[strtolower($round)] ?? 'OTHER', 'label' => $round, 'date' => self::date($day[1] ?? '', $year),
                'players' => [self::name($s[1]), self::name($s[3])], 'score' => $score, 'stats' => [self::stats($stats, 'home', !$sets && $score[0] === 0), self::stats($stats, 'away', !$sets && $score[1] === 0)]];
        }

        return $out;
    }

    /** Všichni hráči z losu, i ti, kteří svůj první zápas teprve hrají (místo bez soupeře odkaz nemá). @return list<string> */
    public static function entrants(string $html): array
    {
        preg_match_all('#<article class="darts-match-card[^"]*">.*?</article>#s', $html, $cards);
        preg_match_all('#class="darts-player-name-link"[^>]*>([^<]+)</a>#', implode('', $cards[0]), $names);

        return array_values(array_unique(array_map(static fn (string $n): string => self::name(html_entity_decode($n, ENT_QUOTES)), $names[1])));
    }

    /** Začátek prvního dosud neodehraného zápasu (UTC); stránka uvádí britský čas. Bez zveřejněného času null. */
    public static function firstStart(string $html, int $year): ?string
    {
        preg_match_all('#darts-match-context">\s*<strong>([^<]*)</strong>\s*<span>(\d{1,2}:\d{2}) UK</span>#', $html, $rows, PREG_SET_ORDER);
        $first = null;
        foreach ($rows as $r) {
            $day = self::date($r[1], $year);
            if ($day !== null) {
                $at = (new \DateTimeImmutable($day . ' ' . $r[2], new \DateTimeZone('Europe/London')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                $first = $first === null ? $at : min($first, $at);
            }
        }

        return $first;
    }

    /** Má zápas u obou hráčů průměr a jistá zavření? @param array<string, mixed> $m */
    public static function isComplete(array $m): bool
    {
        foreach ($m['stats'] as $s) {
            if ($s['avg'] === null || $s['co100'] === null || $s['co170'] === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Nahradí statistiky ze stránky výpočtem z průběhu legů. Použije ho, jen když je úplný: každá návštěva navazuje na předchozí,
     * každý leg končí zavřením a výhry legů (setů) dají výsledek zápasu. Ručně psaná čísla stránky proti němu obsahují překlepy.
     * Průměr se z legů bere, jen když jsou počty šipek u všech zavření možné; část zápasů tam má špatné číslo (72 jednou šipkou).
     * Když chybí konec posledního legu, platí jen to, co zbylé návštěvy už změnit nemohly; ostatní je null (viz certain()).
     * Zápas s neúplným průběhem má `partial`: průměr na stránce je počítaný ze stejných děravých dat a přednost má jiný web.
     *
     * @param array<string, mixed> $m
     * @param array<string, mixed> $visits odpověď /api/match-visits.php
     * @return array<string, mixed>
     */
    public static function withVisits(array $m, array $visits, bool $sets): array
    {
        $legs = (array) ($visits['legs'] ?? []);
        if ($legs === []) {
            return $m;
        }
        $winner = $m['score'][0] > $m['score'][1] ? 'home' : 'away';
        $broken = ['partial' => true] + $m;
        $cut = null;
        $won = ['home' => 0, 'away' => 0];
        $bySet = [];
        $dartsKnown = true;
        $s = array_fill_keys(['home', 'away'], ['points' => 0, 'darts' => 0, '180' => 0, 'co100' => 0, 'co170' => 0, 'hi' => 0, 'nine' => 0]);
        foreach ($legs as $n => $leg) {
            $left = ['home' => 501, 'away' => 501];
            $turns = ['home' => 0, 'away' => 0];
            $closed = null;
            foreach ((array) ($leg['visits'] ?? []) as $v) {
                $side = $v['side'] ?? '';
                $score = $v['score'] ?? null;
                if (!isset($left[$side]) || !is_int($score) || $score < 0 || $score > 180 || $closed !== null) {
                    return $broken;
                }
                $left[$side] -= $score;
                if ($left[$side] !== ($v[$side . '_remaining'] ?? null)) {
                    return $broken; // některá návštěva chybí
                }
                $out = ($v['checkout'] ?? false) === true;
                $darts = $v['darts'] ?? null;
                $dartsKnown = $dartsKnown && is_int($darts) && ($out ? $darts <= 3 && $darts >= self::minDarts($score) : $darts === 3);
                $turns[$side]++;
                $s[$side]['points'] += $score;
                $s[$side]['darts'] += (int) $darts;
                $s[$side]['180'] += $score === 180 ? 1 : 0;
                if ($out) {
                    $closed = $side;
                    $s[$side]['hi'] = max($s[$side]['hi'], $score);
                    $s[$side]['co170'] += $score === 170 ? 1 : 0;
                    $s[$side]['co100'] += $score >= 100 && $score < 170 ? 1 : 0;
                    $s[$side]['nine'] += $turns[$side] === 3 ? 1 : 0;
                }
            }
            if ($closed === null && $n === array_key_last($legs)) {
                [$closed, $cut] = [$winner, $left]; // poslední leg zápasu vždy vyhrál vítěz
            } elseif ($closed === null || $left[$closed] !== 0 || $closed !== ($leg['winner'] ?? null)) {
                return $broken;
            }
            $won[$closed]++;
            $bySet[(int) ($leg['set'] ?? 1)][] = $closed;
        }
        if (!$sets && $cut === null && [$won['home'] + (int) ($winner === 'home'), $won['away'] + (int) ($winner === 'away')] === $m['score']) {
            $won[$winner]++; // poslední leg v záznamu není vůbec
            $cut = ['home' => 501, 'away' => 501];
        }
        $legsWon = $won;
        if ($sets) {
            $won = ['home' => 0, 'away' => 0];
            foreach ($bySet as $winners) {
                $won[end($winners)]++; // set končí legem, kterým ho někdo vyhrál
            }
        }
        if ([$won['home'], $won['away']] !== $m['score']) {
            return $broken;
        }
        foreach (['home', 'away'] as $i => $side) {
            $x = $cut === null ? $s[$side] : self::certain($s[$side], $cut[$side], $side === $winner);
            $page = $m['stats'][$i]['avg'];
            // Víc, než je v neúplném záznamu, má stránka odjinud: tam platí ona
            foreach (['180', 'hi'] as $k) {
                $x[$k] ??= ($m['stats'][$i][$k] ?? 0) > $s[$side][$k] ? $m['stats'][$i][$k] : null;
            }
            if ($x['co100'] === null && $x['hi'] !== null && $x['hi'] < 100) {
                [$x['co100'], $x['co170']] = [0, 0];
            }
            $avg = $dartsKnown && $cut === null && $x['darts'] > 0 ? round($x['points'] / $x['darts'] * 3, 2) : $page;
            if ($page !== null && abs($avg - $page) >= 1) {
                $m['stats'][$i]['pct'] = null; // stránka má u hráče čísla z jiného zápasu, úspěšnost z legů spočítat nejde
            }
            $m['stats'][$i] = array_replace($m['stats'][$i], [
                'avg' => $avg,
                '180' => $x['180'], 'co100' => $x['co100'], 'co170' => $x['co170'], 'hi' => $x['hi'] === 0 ? null : $x['hi'], 'nine' => $x['nine'],
            ]);
            if ($sets) {
                $m['stats'][$i]['legs'] = $legsWon[$side];
            }
        }

        return $cut === null ? $m : ['partial' => true] + $m;
    }

    /**
     * Co o hráči platí jistě, když chybí konec posledního legu a zbývalo mu $left.
     *
     * @param array<string, int> $x
     * @return array<string, int|null>
     */
    private static function certain(array $x, int $left, bool $winner): array
    {
        if ($left - 180 >= 2) {
            $x['180'] = null; // mohl hodit další 180
        }
        if ($winner) {
            // Zavřel nejvýš to, co mu zbývalo
            $max = min($left, 170);
            $x['hi'] = $x['hi'] >= $max ? $x['hi'] : null;
            $x['co100'] = $max < 100 ? $x['co100'] : null;
            $x['co170'] = $max < 170 ? $x['co170'] : null;
            $x['nine'] = $left < 141 ? $x['nine'] : null; // devítka končí nejméně 141
        }

        return $x;
    }

    /** Nejmenší počet šipek, kterým jde skóre zavřít; 4 = zavřít nejde. */
    private static function minDarts(int $score): int
    {
        return match (true) {
            $score < 2 || $score > 170 || in_array($score, [159, 162, 163, 165, 166, 168, 169], true) => 4,
            $score === 50 || ($score <= 40 && $score % 2 === 0) => 1,
            $score <= 98 || in_array($score, [100, 101, 104, 107, 110], true) => 2,
            default => 3,
        };
    }

    /** @param array<string, mixed> $st @return array<string, int|float|null> */
    private static function stats(array $st, string $side, bool $noLeg): array
    {
        $int = static fn (mixed $v): ?int => is_string($v) && ctype_digit($v) ? (int) $v : (is_int($v) ? $v : null);
        $high = $int($st[$side . '_high_checkout'] ?? null);
        $tons = $int($st[$side . '_checkout_100_plus'] ?? null);
        $avg = $st['average_' . $side] ?? null;
        $co100 = $co170 = null;
        if ($st !== [] && $noLeg) { // bez vyhraného legu není zavření; kdo prohrál 0:3 na sety, legy vyhrát mohl
            [$high, $co100, $co170] = [null, 0, 0];
        } elseif ($high === null || self::minDarts($high) > 3) {
            $high = null;
        } elseif ($high < 100) {
            [$co100, $co170] = ($tons ?? 0) === 0 ? [0, 0] : [null, null];
        } elseif (($tons ?? 0) > 0) {
            // Počet 100+ zahrnuje i 170; u víc zavření se 170 není jisté, kolikrát padlo
            [$co100, $co170] = $high < 170 ? [$tons, 0] : ($tons === 1 ? [0, 1] : [null, null]);
        }
        $pct = (string) ($st[$side . '_checkout_accuracy'] ?? '');

        // Průměr pod 30 je na Tour překlep (9.97), ne výkon
        $avg = is_numeric($avg) && (float) $avg >= 30 ? (float) $avg : null;

        return ['avg' => $avg, '180' => $avg !== null ? $int($st[$side . '_180s'] ?? null) : null,
            'co100' => $co100, 'co170' => $co170, 'hi' => $high, 'pct' => preg_match('/^(\d+(?:\.\d+)?)%$/', $pct, $p) === 1 ? (float) $p[1] : null, 'nine' => null];
    }

    /** „Michael Smith-ENG“ i „Michael Smith (ENG)“ = Michael Smith */
    private static function name(string $name): string
    {
        return trim((string) preg_replace('/\s*(?:-|\()([A-Z]{3})\)?$/', '', trim($name)));
    }

    private static function date(string $day, int $year): ?string
    {
        $d = \DateTimeImmutable::createFromFormat('!D j M Y', trim($day) . ' ' . $year);

        return $d === false ? null : $d->format('Y-m-d');
    }
}
