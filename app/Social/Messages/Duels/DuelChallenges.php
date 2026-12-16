<?php

declare(strict_types=1);

namespace App\Social\Messages\Duels;

use InvalidArgumentException;

/**
 * Pravidla výzev Daily Duel. Skóre se vždy přepočítá ze všech náhozů (žádné průběžné součty od klienta).
 *
 * Šipka: {"s": 0–20 | 25, "m": 1–3} (s = 0 je mimo terč, bull jen m 1–2). Nához má 1–3 šipky;
 * kratší nához je jen poslední (konec výzvy) nebo u 501 přetažení / zavření.
 */
final class DuelChallenges
{
    public const TIMEZONE = 'Europe/Prague';

    /** key => [název, popis, jednotka] */
    public const LIST = [
        'nine_darts' => ['9 šipek', 'Co nejvíc bodů devíti šipkami.', 'bodů'],
        't20' => ['T20 z 30', 'Co nejvíc zásahů T20 třiceti šipkami.', 'T20'],
        'bull' => ['Bull z 30', 'Třicet šipek na bull: 25 = 1 bod, bull = 2 body.', 'bodů'],
        'bobs27' => ["Bob's 27", 'Start na 27 bodech, doubly D1–D20 a bull po třech šipkách. Zásah přičte double, tři vedle ho odečtou.', 'bodů'],
        'around_clock' => ['Kolem hodin', 'Postupně 1 až 20 a bull, nejvýš 60 šipek. Rozhodují zásahy, pak méně šipek.', 'polí'],
        'doubles' => ['Doubly z 30', 'Deset kol po třech šipkách na zadaný double. Rozhoduje počet zásahů.', 'zásahů'],
        'x501' => ['Nejrychlejší 501', 'Jeden leg 501 double out, nejvýš 60 šipek. Rozhoduje méně šipek.', 'šipek'],
    ];

    private const DARTS = ['nine_darts' => 9, 't20' => 30, 'bull' => 30, 'bobs27' => 63, 'around_clock' => 60, 'doubles' => 30, 'x501' => 60];
    private const CLOCK = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 25];

    public static function exists(string $key): bool
    {
        return isset(self::LIST[$key]);
    }

    /** Výzva dne (stejná pro všechny, mění se o půlnoci v Praze). */
    public static function ofDay(?int $now = null): string
    {
        $date = (new \DateTimeImmutable('@' . ($now ?? time())))->setTimezone(new \DateTimeZone(self::TIMEZONE));
        $days = intdiv((int) $date->setTime(12, 0)->format('U'), 86400);
        $keys = array_keys(self::LIST);

        return $keys[$days % count($keys)];
    }

    /** @return array{key: string, title: string, description: string, unit: string, maxDarts: int} */
    public static function info(string $key): array
    {
        [$title, $description, $unit] = self::LIST[$key] ?? throw new InvalidArgumentException('Neznámá výzva.');

        return ['key' => $key, 'title' => $title, 'description' => $description, 'unit' => $unit, 'maxDarts' => self::DARTS[$key]];
    }

    /**
     * Ověří jeden nához od klienta a vrátí ho v normalizované podobě.
     *
     * @return list<array{s: int, m: int}>
     */
    public static function visit(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw) || !array_is_list($raw) || count($raw) < 1 || count($raw) > 3) {
            throw new InvalidArgumentException('Nához má jednu až tři šipky.');
        }
        $out = [];
        foreach ($raw as $dart) {
            $s = is_array($dart) ? ($dart['s'] ?? null) : null;
            $m = is_array($dart) ? ($dart['m'] ?? null) : null;
            if (!is_int($s) || !is_int($m)) {
                throw new InvalidArgumentException('Neplatná šipka.');
            }
            $ok = match (true) {
                $s === 0 => $m === 0 || $m === 1,
                $s === 25 => $m === 1 || $m === 2,
                $s >= 1 && $s <= 20 => $m >= 1 && $m <= 3,
                default => false,
            };
            if (!$ok) {
                throw new InvalidArgumentException('Neplatná šipka.');
            }
            $out[] = ['s' => $s, 'm' => $s === 0 ? 0 : $m];
        }

        return $out;
    }

    /**
     * Stav pokusu přepočítaný ze všech náhozů. Neplatná posloupnost (šipka navíc, nához po konci) vyhodí výjimku.
     *
     * @param list<list<array{s: int, m: int}>> $visits
     * @return array{darts: int, finished: bool, value: int, rank: int, display: string, target: ?string, detail: array<string, mixed>}
     */
    public static function state(string $key, int $seed, array $visits): array
    {
        if (!self::exists($key)) {
            throw new InvalidArgumentException('Neznámá výzva.');
        }
        $max = self::DARTS[$key];
        $darts = 0;
        $finished = false;
        // Průběh podle výzvy.
        $value = $key === 'bobs27' ? 27 : ($key === 'x501' ? 501 : 0);
        $clock = 0;
        $checkedOut = false;
        foreach ($visits as $visit) {
            if ($finished) {
                throw new InvalidArgumentException('Výzva už je dohraná.');
            }
            $n = count($visit);
            if ($darts + $n > $max) {
                throw new InvalidArgumentException('Tolik šipek výzva nemá.');
            }
            switch ($key) {
                case 'nine_darts':
                case 't20':
                case 'bull':
                    if ($n !== 3) {
                        throw new InvalidArgumentException('Nához má tři šipky.');
                    }
                    foreach ($visit as $d) {
                        $value += match ($key) {
                            'nine_darts' => $d['s'] * $d['m'],
                            't20' => $d['s'] === 20 && $d['m'] === 3 ? 1 : 0,
                            default => $d['s'] === 25 ? $d['m'] : 0,
                        };
                    }
                    $darts += $n;
                    $finished = $darts >= $max;
                    break;
                case 'bobs27':
                    if ($n !== 3) {
                        throw new InvalidArgumentException("Bob's 27 se hraje po třech šipkách.");
                    }
                    $target = self::CLOCK[intdiv($darts, 3)];
                    $hits = 0;
                    foreach ($visit as $d) {
                        $hits += $d['s'] === $target && $d['m'] === 2 ? 1 : 0;
                    }
                    $value += $hits > 0 ? $hits * 2 * $target : -2 * $target;
                    $darts += 3;
                    $finished = $value <= 0 || $darts >= $max;
                    break;
                case 'around_clock':
                    foreach ($visit as $j => $d) {
                        $darts++;
                        if ($d['s'] === self::CLOCK[$clock]) {
                            $clock++;
                        }
                        if ($clock >= count(self::CLOCK) && $j < $n - 1) {
                            throw new InvalidArgumentException('Po zásahu bullu už se nehází.');
                        }
                    }
                    // Kratší nához jen ten, který zasáhl bull (konec výzvy).
                    if ($clock < count(self::CLOCK) && $n !== 3) {
                        throw new InvalidArgumentException('Nához má tři šipky.');
                    }
                    $value = $clock;
                    $finished = $clock >= count(self::CLOCK) || $darts >= $max;
                    break;
                case 'doubles':
                    if ($n !== 3) {
                        throw new InvalidArgumentException('Doubly se hází po třech šipkách.');
                    }
                    $target = self::doubleTarget($seed, intdiv($darts, 3));
                    foreach ($visit as $d) {
                        $value += $d['s'] === $target && $d['m'] === 2 ? 1 : 0;
                    }
                    $darts += 3;
                    $finished = $darts >= $max;
                    break;
                case 'x501':
                    $start = $value;
                    $ended = false;
                    foreach ($visit as $d) {
                        if ($ended) {
                            throw new InvalidArgumentException('Po přetažení nebo zavření už se v náhozu nehází.');
                        }
                        $darts++;
                        $left = $value - $d['s'] * $d['m'];
                        if ($left < 0 || $left === 1 || ($left === 0 && $d['m'] !== 2)) {
                            // Přetaženo: nához končí, skóre se vrací.
                            $value = $start;
                            $ended = true;
                            continue;
                        }
                        $value = $left;
                        if ($left === 0) {
                            $checkedOut = true;
                            $ended = true;
                        }
                    }
                    if (!$ended && $n !== 3) {
                        throw new InvalidArgumentException('Nához má tři šipky.');
                    }
                    $finished = $checkedOut || $darts >= $max;
                    break;
            }
        }

        return self::summary($key, $seed, $darts, $finished, $value, $clock, $checkedOut);
    }

    /** Pořadí dvou výsledků: >0 první je lepší, 0 remíza. @param array{rank: int} $a @param array{rank: int} $b */
    public static function compare(array $a, array $b): int
    {
        return $a['rank'] <=> $b['rank'];
    }

    /** Double pro kolo `round` (0–9) výzvy doublů; stejné semínko = stejné pořadí pro oba hráče. */
    public static function doubleTarget(int $seed, int $round): int
    {
        return (crc32($seed . ':' . $round) % 20) + 1;
    }

    /** @return array{darts: int, finished: bool, value: int, rank: int, display: string, target: ?string, detail: array<string, mixed>} */
    private static function summary(string $key, int $seed, int $darts, bool $finished, int $value, int $clock, bool $checkedOut): array
    {
        $target = null;
        $detail = [];
        switch ($key) {
            case 'nine_darts':
                $rank = $value;
                $display = self::points($value);
                break;
            case 't20':
                $rank = $value;
                $display = $value . '× T20';
                break;
            case 'bull':
                $rank = $value;
                $display = self::points($value);
                break;
            case 'bobs27':
                $rank = $value;
                $display = self::points($value);
                if (!$finished) {
                    $t = self::CLOCK[intdiv($darts, 3)];
                    $target = $t === 25 ? 'Bull' : 'D' . $t;
                }
                break;
            case 'around_clock':
                $rank = $clock * 1000 - $darts;
                $display = $clock . '/21 · ' . self::darts($darts);
                if (!$finished) {
                    $t = self::CLOCK[$clock];
                    $target = $t === 25 ? 'Bull' : (string) $t;
                }
                break;
            case 'doubles':
                $rank = $value;
                $display = $value . '/30 (' . (int) round($value / 30 * 100) . ' %)';
                if (!$finished) {
                    $target = 'D' . self::doubleTarget($seed, intdiv($darts, 3));
                }
                break;
            default:
                // x501: zavřený leg vždy před nezavřeným, pak méně šipek / méně zbývajících bodů.
                $rank = $checkedOut ? 100000 - $darts : 1000 - $value;
                $display = $checkedOut ? self::darts($darts) : 'nezavřeno · zbývá ' . $value;
                $detail = ['left' => $value, 'checkedOut' => $checkedOut];
                if (!$finished) {
                    $target = (string) $value;
                }
                break;
        }

        return [
            'darts' => $darts,
            'finished' => $finished,
            'value' => $key === 'x501' ? ($checkedOut ? $darts : $value) : $value,
            'rank' => $rank,
            'display' => $display,
            'target' => $target,
            'detail' => $detail,
        ];
    }

    private static function points(int $n): string
    {
        return $n . ' ' . self::plural($n, 'bod', 'body', 'bodů');
    }

    private static function darts(int $n): string
    {
        return $n . ' ' . self::plural($n, 'šipka', 'šipky', 'šipek');
    }

    private static function plural(int $n, string $one, string $few, string $many): string
    {
        $abs = abs($n);

        return $abs === 1 ? $one : ($abs >= 2 && $abs <= 4 ? $few : $many);
    }
}
