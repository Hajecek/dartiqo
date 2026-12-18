<?php

declare(strict_types=1);

namespace App\Fantasy\Simulation;

/**
 * SYNTETICKÝ model sezóny: smyšlení hráči „Sim Hráč NNN“ a vyřazovací turnaje generované z jednoduchého modelu
 * (průměr podle pořadí, náhodně se měnící forma, legy podle rozdílu výkonnosti). Slouží jen k ověření mechaniky,
 * ekonomiky a zátěže – výsledky nejsou a nesmí být vydávány za skutečné sportovní výsledky.
 */
final class SyntheticDataset implements Dataset
{
    private const COUNTRIES = ['ENG', 'NED', 'SCO', 'WAL', 'GER', 'BEL', 'NIR', 'IRL', 'AUS', 'POL', 'CZE', 'AUT'];
    private const ROUNDS = [128 => 'LAST_128', 64 => 'LAST_64', 32 => 'LAST_32', 16 => 'LAST_16', 8 => 'QUARTER_FINAL', 4 => 'SEMI_FINAL', 2 => 'FINAL'];

    /** @var list<array{key: string, name: string, country: string, rank: int}>|null */
    private ?array $players = null;
    /** @var list<array<string, mixed>>|null */
    private ?array $rounds = null;
    /** @var array<string, array{180: float, ton: float}> */
    private array $traits = [];

    /**
     * @param int $playerCount hráčů v modelu (pole Players Championship = 128)
     * @param int $roundCount herních kol (jedno kolo = jeden turnaj)
     * @param int $majorEvery každé N-té kolo je Major (0 = žádný)
     * @param bool $specialists hráči se stejným průměrem se liší v 180, zavírání a vyrovnanosti (Tactical Five)
     * @param bool $missingDetails zdroj neuvádí 180 ani checkouty (test náhradního profilu)
     */
    public function __construct(
        private readonly int $seed = 1,
        private readonly int $playerCount = 128,
        private readonly int $roundCount = 30,
        private readonly int $majorEvery = 6,
        private readonly bool $specialists = false,
        private readonly bool $missingDetails = false,
    ) {
    }

    public function label(): string
    {
        return sprintf('SYNTETICKÝ model (semínko %d, %d hráčů, %d kol) – smyšlená data jen pro mechaniku', $this->seed, $this->playerCount, $this->roundCount);
    }

    public function synthetic(): bool
    {
        return true;
    }

    public function players(): array
    {
        if ($this->players !== null) {
            return $this->players;
        }
        $rng = new Rng($this->seed * 7919 + 1);
        $out = [];
        for ($r = 1; $r <= $this->playerCount; $r++) {
            $out[] = ['key' => sprintf('sim-%03d', $r), 'name' => sprintf('Sim Hráč %03d', $r), 'country' => $rng->pick(self::COUNTRIES), 'rank' => $r];
        }

        return $this->players = $out;
    }

    /** Dlouhodobá výkonnost (průměr na 3 šipky) podle pořadí: 1. ≈ 100,5, poslední ≈ 86,5. */
    private function baseAverage(int $rank): float
    {
        $x = ($rank - 1) / max(1, $this->playerCount - 1);

        return 100.5 - 14.0 * $x ** 0.8;
    }

    public function rounds(): array
    {
        if ($this->rounds !== null) {
            return $this->rounds;
        }
        $rng = new Rng($this->seed);
        $players = $this->players();
        $form = array_fill_keys(array_column($players, 'key'), 0.0);
        $rounds = [];
        for ($g = 1; $g <= $this->roundCount; $g++) {
            foreach ($form as $k => $f) {
                $form[$k] = 0.7 * $f + $rng->gaussian(0, 1.6);
            }
            $major = $this->majorEvery > 0 && $g % $this->majorEvery === 0;
            // Majory se střídají: pole jen pro TOP 32 (jako Matchplay/Grand Prix) a pole 96 (jako MS)
            $field = $major ? ((intdiv($g, $this->majorEvery) % 2 === 1) ? 32 : 96) : null;
            $entries = [];
            foreach ($players as $p) {
                // Major jen pro nejlepší z pole, jinak účast ~93 % (špička vynechává častěji)
                $in = $major ? $p['rank'] <= $field : $rng->chance($p['rank'] <= 8 ? 0.85 : 0.93);
                if ($in) {
                    $entries[] = $p;
                }
            }
            $rounds[] = [
                'name' => ($major ? 'Sim Major (TOP ' . $field . ') ' : 'Sim Players Championship ') . $g,
                'major' => $major,
                'entries' => array_column($entries, 'key'),
                'matches' => $this->knockout($rng, $entries, $form, $major),
            ];
        }

        return $this->rounds = $rounds;
    }

    /**
     * Vyřazovací pavouk nasazený podle pořadí. Chybějící místa = postup bez zápasu (žádný zápas, žádné body).
     *
     * @param list<array{key: string, rank: int}> $entries
     * @param array<string, float> $form
     * @return list<array<string, mixed>>
     */
    private function knockout(Rng $rng, array $entries, array $form, bool $major): array
    {
        usort($entries, static fn (array $a, array $b): int => $a['rank'] <=> $b['rank']);
        $size = 2;
        while ($size < count($entries)) {
            $size *= 2;
        }
        $seeds = self::bracket($size);
        $slots = array_map(static fn (int $s): ?array => $entries[$s - 1] ?? null, $seeds);
        $matches = [];
        while (count($slots) > 1) {
            $round = self::ROUNDS[count($slots)] ?? 'ROUND_1';
            $bestOf = $major ? match ($round) { 'FINAL' => 25, 'SEMI_FINAL' => 23, 'QUARTER_FINAL' => 21, default => 19 }
                : match ($round) { 'FINAL' => 15, 'SEMI_FINAL' => 13, default => 11 };
            $next = [];
            for ($i = 0; $i < count($slots); $i += 2) {
                [$a, $b] = [$slots[$i], $slots[$i + 1]];
                if ($a === null || $b === null) {
                    $next[] = $a ?? $b;
                    continue;
                }
                $m = $this->match($rng, $a, $b, $form, $round, $bestOf);
                $matches[] = $m;
                $next[] = $m['winner'] === 'A' ? $a : $b;
            }
            $slots = $next;
        }

        return $matches;
    }

    /** Pořadí nasazených v pavouku (1 vs N, 2 vs N-1 … tak, aby se favorité potkali až na konci). @return list<int> */
    private static function bracket(int $size): array
    {
        $order = [1, 2];
        while (count($order) < $size) {
            $n = count($order) * 2 + 1;
            $next = [];
            foreach ($order as $s) {
                $next[] = $s;
                $next[] = $n - $s;
            }
            $order = $next;
        }

        return $order;
    }

    /**
     * @param array{key: string, rank: int} $a
     * @param array{key: string, rank: int} $b
     * @param array<string, float> $form
     * @return array<string, mixed>
     */
    private function match(Rng $rng, array $a, array $b, array $form, string $round, int $bestOf): array
    {
        if ($rng->chance(0.004)) {
            return ['a' => $a['key'], 'b' => $b['key'], 'round' => $round, 'best_of' => $bestOf, 'legs_a' => null, 'legs_b' => null,
                'type' => 'WALKOVER', 'winner' => 'A', 'stats_a' => null, 'stats_b' => null];
        }
        $effA = $this->baseAverage($a['rank']) + $form[$a['key']] + $rng->gaussian(0, 2.5);
        $effB = $this->baseAverage($b['rank']) + $form[$b['key']] + $rng->gaussian(0, 2.5);
        $pA = 1.0 / (1.0 + exp(-($effA - $effB) / 5.0));
        $target = intdiv($bestOf, 2) + 1;
        $la = $lb = 0;
        while ($la < $target && $lb < $target) {
            $rng->chance($pA) ? $la++ : $lb++;
        }
        $legs = $la + $lb;

        return ['a' => $a['key'], 'b' => $b['key'], 'round' => $round, 'best_of' => $bestOf, 'legs_a' => $la, 'legs_b' => $lb,
            'type' => 'PLAYED', 'winner' => $la > $lb ? 'A' : 'B', 'stats_a' => $this->stats($rng, $effA, $legs, $la, $a['key']), 'stats_b' => $this->stats($rng, $effB, $legs, $lb, $b['key'])];
    }

    /** Povaha hráče: násobek četnosti 180 a vysokých checkoutů (nezávisle na výkonnosti). @return array{180: float, ton: float} */
    private function trait(string $key): array
    {
        if (!$this->specialists) {
            return ['180' => 1.0, 'ton' => 1.0];
        }

        return $this->traits[$key] ??= (function () use ($key): array {
            $rng = new Rng($this->seed * 104_729 + (int) substr($key, 4));

            return ['180' => exp($rng->gaussian(0, 0.28)), 'ton' => exp($rng->gaussian(0, 0.28))];
        })();
    }

    /** @return array{average: float, 180: int|null, ton: int|null, 170: int|null, nine: int|null} */
    private function stats(Rng $rng, float $eff, int $legs, int $won, string $key): array
    {
        $t = $this->trait($key);
        $avg = max(70.0, min(118.0, $eff + $rng->gaussian(0, 1.5)));
        $rate180 = max(0.05, min(0.5, 0.18 + 0.02 * ($avg - 90)));

        if ($this->missingDetails) {
            return ['average' => round($avg, 2), '180' => null, 'ton' => null, '170' => null, 'nine' => null];
        }

        return [
            'average' => round($avg, 2),
            '180' => $rng->poisson($legs * $rate180 * $t['180']),
            'ton' => $rng->binomial($won, max(0.03, min(0.25, 0.10 + 0.004 * ($avg - 90))) * $t['ton']),
            '170' => $rng->binomial($won, 0.006),
            'nine' => $rng->binomial($legs, 0.0007),
        ];
    }

    public function coverage(): array
    {
        $matches = array_merge(...array_map(static fn (array $r): array => $r['matches'], $this->rounds()));
        $withStats = count(array_filter($matches, static fn (array $m): bool => $m['stats_a'] !== null));

        return ['rounds' => count($this->rounds()), 'matches' => count($matches), 'matches_with_stats' => $withStats,
            'stats_complete_pct' => 100.0, 'sufficient' => true,
            'notes' => ['Syntetická data: výsledky jsou smyšlené, slouží jen k ověření mechaniky, ekonomiky a zátěže.']];
    }
}
