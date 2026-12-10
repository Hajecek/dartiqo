<?php

declare(strict_types=1);

namespace App\Career\Import;

/**
 * Převod katalogu turnajů (`schema_version` 1.x: tournaments s prize_money_by_result_gbp)
 * na interní formát dartiqo.pdc/1. Nic nedopočítává: chybějící datum zůstane null,
 * neznámé prize money zůstane null (null není nula).
 */
final class PdcCatalogAdapter
{
    /** Verze převodu; mění se s každou změnou výstupu (viz kontrolní součet v PdcDataImporter). */
    public const VERSION = 2;

    /** Pořadí výsledků od vyřazení nejdřív po vítěze; bonusy na konci. */
    public const RESULT_ORDER = [
        'preliminary_last_128', 'preliminary_last_64', 'preliminary_last_32', 'preliminary_last_16',
        'last_1024', 'last_512', 'last_256', 'last_128', 'last_96', 'last_64', 'last_48', 'last_32', 'last_24',
        'group_third', 'group_second', 'last_16',
        'quarter_final', 'tenth', 'ninth', 'eighth', 'seventh', 'sixth', 'fifth', 'semi_final', 'runner_up', 'winner',
        'night_winner_bonus',
    ];

    public const RESULT_NAMES = [
        'winner' => 'Vítěz', 'runner_up' => 'Finále', 'semi_final' => 'Semifinále', 'quarter_final' => 'Čtvrtfinále',
        'last_16' => 'Osmifinále', 'last_24' => 'Posledních 24', 'last_32' => 'Posledních 32', 'last_48' => 'Posledních 48',
        'last_64' => 'Posledních 64', 'last_96' => 'Posledních 96', 'last_128' => 'Posledních 128', 'last_256' => 'Posledních 256',
        'last_512' => 'Posledních 512', 'last_1024' => 'Posledních 1024',
        'group_second' => 'Skupina (vyšší výplata)', 'group_third' => 'Skupina (nižší výplata)',
        'fifth' => '5. místo', 'sixth' => '6. místo', 'seventh' => '7. místo', 'eighth' => '8. místo', 'ninth' => '9. místo', 'tenth' => '10. místo',
        'night_winner_bonus' => 'Bonus za vítězství večera',
        'preliminary_last_16' => 'Předkolo (16)', 'preliminary_last_32' => 'Předkolo (32)', 'preliminary_last_64' => 'Předkolo (64)', 'preliminary_last_128' => 'Předkolo (128)',
    ];

    public static function accepts(mixed $data): bool
    {
        return is_array($data) && !isset($data['schema']) && isset($data['schema_version'], $data['tournaments']) && is_array($data['tournaments']);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function convert(array $data, string $fileName): array
    {
        $season = is_int($data['season'] ?? null) ? $data['season'] : null;
        $sources = array_values(array_filter((array) ($data['sources'] ?? []), 'is_string'));
        $out = [
            'schema' => PdcDatasetValidator::SCHEMA,
            'season' => $season,
            'source' => [
                'code' => 'pdc-catalog-' . ($season ?? 'unknown'),
                'name' => mb_substr('Katalog turnajů PDC ' . ($season ?? '') . ' (' . $fileName . ')', 0, 160),
                'url' => $sources[0] ?? null,
            ],
            'verification' => ['status' => 'unverified'],
            'notes' => 'Převedeno z katalogu schema_version ' . (string) ($data['schema_version'] ?? '?') . '. Zdroje: ' . implode(', ', $sources),
            'tournaments' => [],
            'editions' => [],
        ];
        if ($out['source']['url'] === null) {
            unset($out['source']['url']);
        }
        $seenTournaments = [];
        foreach ($data['tournaments'] as $i => $t) {
            if (!is_array($t)) {
                $out['editions'][] = ['invalid' => $i];
                continue;
            }
            $id = (string) ($t['id'] ?? '');
            $series = is_string($t['series'] ?? null) && $t['series'] !== '' ? $t['series'] : null;
            $sequence = is_int($t['sequence'] ?? null) ? $t['sequence'] : null;
            // Číslovaná série (např. Players Championship 1–34) = jeden turnaj s více edicemi
            $tournamentSlug = self::slug($series !== null && $sequence !== null ? $series : $id);
            $category = (string) ($t['category'] ?? 'other');
            if (!isset($seenTournaments[$tournamentSlug])) {
                $seenTournaments[$tournamentSlug] = true;
                $out['tournaments'][] = array_filter([
                    'slug' => $tournamentSlug,
                    'name' => $series !== null && $sequence !== null ? self::seriesName((string) ($t['name'] ?? $series)) : (string) ($t['name'] ?? $id),
                    'category' => mb_substr($category, 0, 60),
                    'is_ranking' => (bool) ($t['ranking'] ?? false),
                    'order_of_merit' => !empty($t['counts_toward_pdc_order_of_merit']) || ($t['ranking_system'] ?? null) === 'pdc_order_of_merit' ? ['pdc'] : null,
                ], static fn ($v): bool => $v !== null);
            }
            $prizes = is_array($t['prize_money_by_result_gbp'] ?? null) ? $t['prize_money_by_result_gbp'] : [];
            $rounds = [];
            $order = 1;
            foreach (self::RESULT_ORDER as $key) {
                if (array_key_exists($key, $prizes)) {
                    $rounds[] = array_filter([
                        'order' => $order++,
                        'code' => $key,
                        'name' => self::RESULT_NAMES[$key],
                        'prize' => is_int($prizes[$key]) || is_float($prizes[$key]) ? $prizes[$key] : null,
                    ], static fn ($v): bool => $v !== null);
                }
            }
            foreach (array_diff(array_keys($prizes), self::RESULT_ORDER) as $unknown) {
                // Neznámý výsledek: částka zůstane uložená (nic se neztratí), engine ji ale nevyplácí
                $rounds[] = array_filter([
                    'order' => $order++,
                    'code' => mb_substr(preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $unknown) ?? 'x', 0, 20),
                    'name' => mb_substr((string) $unknown, 0, 80),
                    'prize' => is_int($prizes[$unknown]) || is_float($prizes[$unknown]) ? $prizes[$unknown] : null,
                ], static fn ($v): bool => $v !== null);
            }
            $edition = array_filter([
                'tournament' => $tournamentSlug,
                'season' => is_int($t['season'] ?? null) ? $t['season'] : $season,
                'edition' => $sequence ?? 1,
                'series' => $series,
                'name' => (string) ($t['name'] ?? $id),
                'start_date' => $t['start_date'] ?? null,
                'end_date' => $t['end_date'] ?? null,
                'date_status' => $t['date_status'] ?? null,
                'currency' => $t['currency'] ?? null,
                'prize_fund' => $t['prize_fund_gbp'] ?? null,
                'prize_money_status' => $t['prize_money_status'] ?? null,
                'ranking_system' => $t['ranking_system'] ?? null,
                'field_size' => $t['field_size'] ?? null,
                'rounds' => $rounds === [] ? null : $rounds,
                // Bez data je záznam neúplný; jinak neověřený (katalog sám uvádí, že není rozpis zápasů)
                'verification' => ['status' => ($t['start_date'] ?? null) === null ? 'incomplete' : 'unverified'],
            ], static fn ($v): bool => $v !== null);
            $out['editions'][] = $edition;
        }

        return $out;
    }

    public static function slug(string $id): string
    {
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $id) ?? '', '-'));

        return $slug !== '' ? mb_substr($slug, 0, 120) : 'unknown';
    }

    private static function seriesName(string $name): string
    {
        // „Players Championship 12“ → „Players Championship“
        return trim(preg_replace('/\s*\d+$/', '', $name) ?? $name) ?: $name;
    }
}
