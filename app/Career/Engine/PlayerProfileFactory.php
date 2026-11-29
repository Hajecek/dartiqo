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
