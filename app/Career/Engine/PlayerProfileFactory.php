<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Career\Support\DeterministicRandom;

/**
 * Počáteční simulační atributy. Skutečné metriky (průměr, checkout) jsou odděleně od odvozených
 * 0–100 atributů; odkud hodnoty jsou, zapisuje `source` a `source_snapshot`.
 */
final class PlayerProfileFactory
{
    /** Presety schopností: průměr, prvních 9, checkout %, 180 na leg. Simulační hodnoty, ne data PDC. */
    public const PRESETS = [
        'beginner' => [42.0, 46.0, 16.0, 0.004],
        'advanced' => [66.0, 71.0, 28.0, 0.05],
        'professional' => [90.0, 97.0, 38.0, 0.24],
    ];

    /** Kolik zápasů z Dartiqo je potřeba, aby statistiky stačily na profil. */
    public const MIN_MATCHES = 3;

    /**
     * @param array<string, mixed> $input validovaný vstup z CareerInput::creation
     * @param array<string, mixed>|null $dartiqoStats snapshot z DartiqoStatsReader
     * @return array<string, mixed>
     */
    public function forUser(array $input, ?array $dartiqoStats, int $seed): array
    {
        $mode = $input['ability_mode'];
        $snapshot = ['mode' => $mode];
        $source = 'preset';
        if ($mode === 'dartiqo_stats') {
            $snapshot['dartiqo'] = $dartiqoStats;
            $usable = $dartiqoStats !== null && $dartiqoStats['matches'] >= self::MIN_MATCHES && $dartiqoStats['average'] !== null;
            if ($usable) {
                $avg = (float) $dartiqoStats['average'];
                $f9 = (float) ($dartiqoStats['first9'] ?? $avg * 1.06);
                $co = $dartiqoStats['attempts'] > 0 ? (float) $dartiqoStats['checkoutRate'] : $this->checkoutFor($avg);
                $per180 = $dartiqoStats['legs'] > 0 ? $dartiqoStats['scores180'] / $dartiqoStats['legs'] : $this->per180For($avg);
                $source = 'dartiqo_stats';
            } else {
                // Málo dat: poctivě spadne na začátečnický preset a v profilu to zůstane poznamenané.
                [$avg, $f9, $co, $per180] = self::PRESETS['beginner'];
                $snapshot['fallback'] = 'insufficient_dartiqo_stats';
            }
        } elseif ($mode === 'custom') {
            $avg = (float) $input['custom']['three_dart_average'];
            $f9 = (float) $input['custom']['first9_average'];
            $co = (float) $input['custom']['checkout_pct'];
            $per180 = $this->per180For($avg);
            $source = 'custom';
        } else {
            [$avg, $f9, $co, $per180] = self::PRESETS[$mode];
        }

        return $this->derive($avg, $f9, $co, $per180, DeterministicRandom::for($seed, 'user-profile'), $source, $snapshot);
    }

    /**
     * Atributy z reálných metrik (hráč PDC, uživatel). Mentální složky nejsou ze statistik zjistitelné,
     * proto se odvodí z úrovně s deterministickým rozptylem a jsou označené jako simulační.
     *
     * @param array<string, mixed> $snapshot
     * @return array<string, mixed>
     */
    public function derive(float $avg, float $f9, float $co, float $per180, DeterministicRandom $rng, string $source, array $snapshot = []): array
    {
        $level = self::clamp(($avg - 30) / 80 * 100);
        $vary = static fn (float $base, float $sd): int => (int) round(self::clamp($base + $rng->gaussian(0, $sd)));

        return [
            'three_dart_average' => round($avg, 2),
            'first9_average' => round($f9, 2),
            'checkout_pct' => round($co, 2),
            'per_leg_180' => round($per180, 3),
            'scoring' => (int) round(self::clamp(($f9 - 30) / 85 * 100)),
            'finishing' => (int) round(self::clamp(($co - 5) / 50 * 100)),
            'consistency' => $vary($level, 6),
            'pressure' => $vary($level * 0.8 + 10, 10),
            'mental' => $vary($level * 0.8 + 10, 10),
            'deciding_leg' => $vary($level * 0.8 + 10, 10),
            'form' => 50,
            'fatigue' => 0,
            'source' => $source,
            'source_snapshot' => $snapshot + ['derived' => 'consistency, pressure, mental, deciding_leg jsou simulační odhady'],
        ];
    }

    /** Posun cílové úrovně soupeřů proti průměru uživatele podle obtížnosti (legend = skutečné PDC). */
    public const DIFFICULTY_OFFSET = ['easy' => -6.0, 'normal' => 0.0, 'hard' => 6.0];

    /** Průměr typického držitele Tour Card, kterému se v kariéře přiřadí cílová úroveň. */
    private const ANCHOR = 88.0;

    /**
     * Měřítko síly soupeřů: typický držitel Tour Card hraje průměr uživatele (+ posun obtížnosti).
     * Simulační přepočet; skutečné hodnoty PDC zůstávají v source_snapshot.real.
     */
    public function strengthScale(float $userAverage, string $difficulty): float
    {
        if (!isset(self::DIFFICULTY_OFFSET[$difficulty])) {
            return 1.0;
        }
        $k = ($userAverage + self::DIFFICULTY_OFFSET[$difficulty] - 20) / (self::ANCHOR - 20);

        return round(max(0.15, min(1.0, $k)), 3);
    }

    /**
     * Přepočte atributy hráče měřítkem síly. Pořadí hráčů zůstává, mentální složky se posunou s úrovní.
     *
     * @param array<string, mixed> $attrs výsledek derive()
     * @return array<string, mixed>
     */
    public function scale(array $attrs, float $k): array
    {
        if ($k >= 1.0) {
            return $attrs;
        }
        $avg = (float) $attrs['three_dart_average'];
        $f9 = (float) $attrs['first9_average'];
        $co = (float) $attrs['checkout_pct'];
        $per180 = (float) $attrs['per_leg_180'];
        $avg2 = 20 + ($avg - 20) * $k;
        $f92 = $avg > 0 ? $avg2 * ($f9 / $avg) : $avg2;
        $co2 = max(5.0, 5 + ($co - 5) * $k);
        // Mentální složky: základ z přepočtené úrovně + osobní odchylka hráče od základu jeho skutečné úrovně
        $level = self::clamp(($avg - 30) / 80 * 100);
        $level2 = self::clamp(($avg2 - 30) / 80 * 100);
        $shift = static fn (string $key, float $base, float $base2): int => (int) round(self::clamp($base2 + ((float) $attrs[$key] - $base)));

        return [
            'three_dart_average' => round($avg2, 2),
            'first9_average' => round($f92, 2),
            'checkout_pct' => round($co2, 2),
            'per_leg_180' => round(max(0.0, min($per180, $this->per180For($avg2))), 3),
            'scoring' => (int) round(self::clamp(($f92 - 30) / 85 * 100)),
            'finishing' => (int) round(self::clamp(($co2 - 5) / 50 * 100)),
            'consistency' => $shift('consistency', $level, $level2),
            'pressure' => $shift('pressure', $level * 0.8 + 10, $level2 * 0.8 + 10),
            'mental' => $shift('mental', $level * 0.8 + 10, $level2 * 0.8 + 10),
            'deciding_leg' => $shift('deciding_leg', $level * 0.8 + 10, $level2 * 0.8 + 10),
            'source_snapshot' => $attrs['source_snapshot'] + [
                'real' => ['three_dart_average' => $avg, 'first9_average' => $f9, 'checkout_pct' => $co, 'per_leg_180' => $per180,
                    'scoring' => $attrs['scoring'], 'finishing' => $attrs['finishing'], 'consistency' => $attrs['consistency'],
                    'pressure' => $attrs['pressure'], 'mental' => $attrs['mental'], 'deciding_leg' => $attrs['deciding_leg']],
                'strength_scale' => $k,
            ],
        ] + $attrs;
    }

    private function checkoutFor(float $avg): float
    {
        return round(max(8.0, min(45.0, 8 + ($avg - 35) * 0.5)), 2);
    }

    private function per180For(float $avg): float
    {
        // Hrubý simulační vztah: pod 50 průměru téměř žádné 180, nad 100 kolem 0,35 na leg.
        return round(max(0.0, min(0.4, (($avg - 45) / 55) ** 3 * 0.35)), 3);
    }

    private static function clamp(float $value, float $min = 1, float $max = 99): float
    {
        return max($min, min($max, $value));
    }
}
