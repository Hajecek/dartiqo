<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/**
 * Turnaj na dartscores.co.uk: kde na webu je a jak se jeho stránka převede na doklad pro DartScoresFileProvider.
 * Používá ho hromadné stažení ročníku (scripts/fantasy-fetch-dartscores.php) i denní CRON (DartScoresSync), aby obojí dávalo stejná data.
 */
final class DartScoresEvent
{
    public const BASE = 'https://dartscores.co.uk';

    /** Adresa na webu tam, kde se jméno liší od kódu turnaje */
    private const SLUGS = ['world_masters' => 'pdc-world-masters', 'uk_open' => 'pdc-uk-open', 'world_matchplay' => 'pdc-world-matchplay', 'world_grand_prix' => 'pdc-world-grand-prix', 'grand_slam_of_darts' => 'pdc-grand-slam-of-darts',
        'players_championship_finals' => 'pdc-players-championship-finals', 'world_series_of_darts_finals' => 'pdc-world-series-of-darts-finals', 'world_darts_championship' => 'pdc-world-darts-championship',
        'bahrain_darts_masters' => 'world-series-bahrain-masters', 'saudi_arabia_darts_masters' => 'world-series-saudi-arabia-masters', 'nordic_darts_masters' => 'world-series-nordic-masters',
        'us_darts_masters' => 'world-series-us-masters', 'new_zealand_darts_masters' => 'world-series-new-zealand-masters', 'australia_darts_masters' => 'world-series-australian-masters'];

    /** Chybné výsledky na stránce (nesedí na další kolo), opravené podle Darts Database; průměry obou zdrojů souhlasí */
    private const FIXES = ['2026:players_championship_2|Danny Noppert|Stefan Bellmont' => [6, 5], '2026:players_championship_10|Karel Sedlacek|James Hurrell' => [6, 4],
        '2026:players_championship_10|Brendan Dolan|Scott Waites' => [4, 6], '2026:flanders_darts_trophy|Gian van Veen|Chris Dobey' => [6, 3]];

    /** Kola pojmenovaná jako ve zbytku databáze (pořadí kola v turnaji, ne počet hráčů) */
    private const ROUNDS = ['EUROPEAN_TOUR' => ['LAST_64' => 'ROUND_1', 'LAST_32' => 'ROUND_2', 'LAST_16' => 'ROUND_3'],
        'world_darts_championship' => ['LAST_128' => 'ROUND_1', 'LAST_64' => 'ROUND_2', 'LAST_32' => 'ROUND_3', 'LAST_16' => 'ROUND_4']];

    /** UK Open má na webu u části prvního dne popletené nadpisy kol */
    private const ROUND_FIXES = ['2026:uk_open|Rob Owen|Stefaan Henderyck' => 'ROUND_2', '2026:uk_open|Rob Owen|Darryl Pilgrim' => 'ROUND_3',
        '2026:uk_open|Danny van Trijp|Scott Campbell' => 'ROUND_1', '2026:uk_open|Matthias Ehlers|Marvin Kraft' => 'ROUND_1'];

    /** @param array<string, mixed> $t řádek pro_tournaments */
    public static function key(array $t): string
    {
        return explode(':', (string) $t['external_code'], 2)[1] ?? '';
    }

    /** Rok, pod kterým je turnaj na webu: MS je pod rokem, kdy končí. @param array<string, mixed> $t */
    public static function year(array $t): int
    {
        return (int) $t['season'] + (self::key($t) === 'world_darts_championship' ? 1 : 0);
    }

    /**
     * Možné adresy turnaje, nejpravděpodobnější první. Nové turnaje web pojmenuje podle názvu, nebo s předponou „pdc“.
     *
     * @param array<string, mixed> $t
     * @return list<string>
     */
    public static function slugs(array $t): array
    {
        $key = self::key($t);
        if (self::night($t) !== null) {
            return ['pdc-premier-league-darts'];
        }
        if (isset(self::SLUGS[$key])) {
            return [self::SLUGS[$key]];
        }
        $slug = str_replace('_', '-', $key);

        return $t['category'] === 'MAJOR' ? ['pdc-' . $slug, $slug] : [$slug];
    }

    /** @param array<string, mixed> $t */
    public static function url(array $t, string $slug): string
    {
        return self::BASE . '/events/' . self::year($t) . '/' . $slug;
    }

    /** @param array<string, mixed> $t */
    public static function sets(array $t): bool
    {
        return in_array(self::key($t), ['world_darts_championship', 'world_grand_prix', 'world_masters'], true);
    }

    /**
     * Dohrané zápasy stránky v podobě pro DartScoresFileProvider, zatím jen se statistikami ze stránky.
     *
     * @param array<string, mixed> $t
     * @param callable(string): void|null $warn
     * @return list<array<string, mixed>>
     */
    public static function matches(array $t, string $html, ?callable $warn = null): array
    {
        $key = self::key($t);
        $night = self::night($t);
        $out = [];
        foreach (DartScoresPage::matches($html, (int) substr((string) $t['start_date'], 0, 4), self::sets($t)) as $m) {
            if ($night !== null && ($night === 17 ? !in_array($m['round'], ['SEMI_FINAL', 'FINAL'], true) : $m['label'] !== 'Week ' . $night)) {
                continue;
            }
            if ($m['date'] !== null && $m['date'] < (new \DateTimeImmutable((string) $t['start_date']))->modify('-30 days')->format('Y-m-d')) {
                $m['date'] = (new \DateTimeImmutable($m['date']))->modify('+1 year')->format('Y-m-d'); // lednové zápasy MS
            }
            $fix = $t['external_code'] . '|' . implode('|', $m['players']);
            $m['score'] = self::FIXES[$fix] ?? $m['score'];
            $m['round'] = self::ROUND_FIXES[$fix] ?? self::ROUNDS[$key][$m['round']] ?? self::ROUNDS[$t['category']][$m['round']] ?? $m['round'];
            if ($t['category'] === 'PLAYERS_CHAMPIONSHIP' && max($m['score']) < 6) {
                $m['result'] = 'RETIREMENT'; // hraje se na šest vyhraných legů
            }
            if ($m['score'][0] === $m['score'][1]) {
                $warn === null || $warn($t['external_code'] . ': ' . implode(' – ', $m['players']) . ' bez platného skóre, vynechávám');
                continue;
            }
            unset($m['label']);
            $out[] = $m;
        }

        // Stránka občas uvádí tentýž zápas i v předchozím kole, tam ale bez statistik
        return array_values(array_filter($out, static function (array $m) use ($out): bool {
            foreach ($m['stats'][0]['avg'] === null ? $out : [] as $o) {
                if ($o['players'] === $m['players'] && $o['score'] === $m['score'] && $o['date'] === $m['date'] && $o['stats'][0]['avg'] !== null) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** @param array<string, mixed> $t @param list<array<string, mixed>> $matches @param list<string> $entrants @return array<string, mixed> */
    public static function doc(array $t, string $url, array $matches, array $entrants = []): array
    {
        return ['code' => $t['external_code'], 'url' => $url, 'format' => self::sets($t) ? 'SETS' : 'LEGS'] + ($entrants === [] ? [] : ['entrants' => $entrants]) + ['matches' => $matches];
    }

    /** @param array<string, mixed> $t */
    private static function night(array $t): ?int
    {
        return preg_match('/^premier_league_night_(\d+)$/', self::key($t), $n) === 1 ? (int) $n[1] : null;
    }
}
