<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Převod stránky turnaje z dartscores.co.uk a průběhu legů na řádky souboru dartiqo.dartscores/1.
 *
 * Stránka u části zápasů neuvádí zavření správně: „nejvyšší zavření 0“ u hráče s vyhranými legy a „0 zavření 100+“ vedle
 * nejvyššího zavření 121 znamenají chybějící údaj. Takové hodnoty jsou null, dokud je přesně nespočítá úplný průběh legů.
 * Úspěšnost označená „(visits)“ se počítá z návštěv, ne z šipek na double, proto se nepřebírá.
 */
final class DartScoresPage
{
    private const ROUNDS = ['final' => 'FINAL', 'semi-finals' => 'SEMI_FINAL', 'quarter-finals' => 'QUARTER_FINAL', 'last 16' => 'LAST_16', 'last 32' => 'LAST_32', 'last 48' => 'LAST_64',
        'last 64' => 'LAST_64', 'last 96' => 'LAST_128', 'last 128' => 'LAST_128', 'round 1' => 'GROUP', 'round 2' => 'GROUP', 'round 3' => 'GROUP'];

    /** @return list<array<string, mixed>> dohrané zápasy stránky */
    public static function matches(string $html, int $year): array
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
                'players' => [self::name($s[1]), self::name($s[3])], 'score' => $score, 'stats' => [self::stats($stats, 'home', $score[0]), self::stats($stats, 'away', $score[1])]];
        }

        return $out;
    }

    /** Potřebuje zápas průběh legů, aby měl úplná a jistá zavření? @param array<string, mixed> $m */
    public static function needsVisits(array $m): bool
    {
        foreach ($m['stats'] as $s) {
            if ($s['avg'] === null || $s['co100'] === null || $s['co170'] === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Doplní chybějící statistiky z průběhu legů. Použije ho, jen když je úplný: každý leg končí zavřením a výhry legů dají výsledek zápasu.
     *
     * @param array<string, mixed> $m
     * @param array<string, mixed> $visits odpověď /api/match-visits.php
     * @return array<string, mixed>
     */
    public static function withVisits(array $m, array $visits, bool $sets): array
    {
        $legs = (array) ($visits['legs'] ?? []);
        $won = ['home' => 0, 'away' => 0];
        $s = array_fill_keys(['home', 'away'], ['points' => 0, 'darts' => 0, '180' => 0, 'co100' => 0, 'co170' => 0, 'hi' => 0, 'nine' => 0]);
        foreach ($legs as $leg) {
            $left = ['home' => 501, 'away' => 501];
            $darts = ['home' => 0, 'away' => 0];
            $closed = null;
            foreach ((array) ($leg['visits'] ?? []) as $v) {
                $side = $v['side'] ?? '';
                if (!isset($left[$side]) || !is_int($v['score'] ?? null) || !is_int($v['darts'] ?? null) || $closed !== null) {
                    return $m;
                }
                $left[$side] -= $v['score'];
                if ($left[$side] !== ($v[$side . '_remaining'] ?? null)) {
                    return $m; // některá návštěva chybí
                }
                $darts[$side] += $v['darts'];
                $s[$side]['points'] += $v['score'];
                $s[$side]['darts'] += $v['darts'];
                $s[$side]['180'] += $v['score'] === 180 ? 1 : 0;
                if (($v['checkout'] ?? false) === true) {
                    $closed = $side;
                    $s[$side]['hi'] = max($s[$side]['hi'], $v['score']);
                    $s[$side]['co170'] += $v['score'] === 170 ? 1 : 0;
                    $s[$side]['co100'] += $v['score'] >= 100 && $v['score'] < 170 ? 1 : 0;
                    $s[$side]['nine'] += $darts[$side] === 9 ? 1 : 0;
                }
            }
            if ($closed === null || $left[$closed] !== 0 || $closed !== ($leg['winner'] ?? null)) {
                return $m;
            }
            $won[$closed]++;
        }
        if ($legs === [] || (!$sets && [$won['home'], $won['away']] !== $m['score'])) {
            return $m;
        }
        foreach (['home', 'away'] as $i => $side) {
            $x = $s[$side];
            $m['stats'][$i] = array_replace($m['stats'][$i], [
                'avg' => $m['stats'][$i]['avg'] ?? ($x['darts'] > 0 ? round($x['points'] / $x['darts'] * 3, 2) : null),
                '180' => $m['stats'][$i]['180'] ?? $x['180'], 'co100' => $x['co100'], 'co170' => $x['co170'], 'hi' => $x['hi'] > 0 ? $x['hi'] : null, 'nine' => $x['nine'],
            ]);
        }

        return $m;
    }

    /** @param array<string, mixed> $st @return array<string, int|float|null> */
    private static function stats(array $st, string $side, int $won): array
    {
        $int = static fn (mixed $v): ?int => is_string($v) && ctype_digit($v) ? (int) $v : (is_int($v) ? $v : null);
        $high = $int($st[$side . '_high_checkout'] ?? null);
        $tons = $int($st[$side . '_checkout_100_plus'] ?? null);
        $avg = $st['average_' . $side] ?? null;
        $co100 = $co170 = null;
        if ($st !== [] && $won === 0) {
            [$high, $co100, $co170] = [null, 0, 0];
        } elseif ($high === null || $high < 2) {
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
