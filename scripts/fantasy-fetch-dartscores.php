<?php

declare(strict_types=1);

use App\Core\Application;
use App\Fantasy\Data\DartScoresPage;
use App\Fantasy\Data\PastSeasonImporter;

/**
 * Stáhne výsledky ročníku z dartscores.co.uk do database/fantasy/data/dartscores-<rok>.json (bez zápisu do databáze).
 *   php scripts/fantasy-fetch-dartscores.php --season=2026 --cache=/cesta [--only=players_championship_12] [--offline]
 * Jedna stránka na turnaj; k ní průběh legů každého zápasu, ze kterého se počítají 180 a zavření. Nejvýš jeden požadavek za sekundu,
 * stažené soubory v --cache se znovu nestahují (pro nové výsledky smaž p/<turnaj>.html; --offline nestahuje nic). Pak php scripts/fantasy-import-dartscores.php.
 */
require dirname(__DIR__) . '/bootstrap.php';
Application::create();
$opts = getopt('', ['season:', 'cache:', 'only::', 'offline']);
$year = (int) ($opts['season'] ?? 0);
$cache = rtrim((string) ($opts['cache'] ?? ''), '/');
if ($year < 2020 || $cache === '') {
    fwrite(STDERR, "Použití: php scripts/fantasy-fetch-dartscores.php --season=2026 --cache=/cesta\n");
    exit(1);
}
foreach (['p', 'v'] as $d) {
    is_dir("$cache/$d") || mkdir("$cache/$d", 0775, true);
}
$offline = isset($opts['offline']);
$get = static function (string $url, string $file) use ($offline): ?string {
    if (is_file($file)) {
        return (string) file_get_contents($file);
    }
    if ($offline) {
        return null;
    }
    usleep(1_000_000);
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 60, CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'DartsDataImporter/1.0']);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if (!is_string($body) || $status !== 200) {
        fwrite(STDERR, "HTTP $status: $url\n");

        return null;
    }
    file_put_contents($file, $body);

    return $body;
};
// Adresa na webu => kód turnaje tam, kde se jméno liší
$slugs = ['world_masters' => 'pdc-world-masters', 'uk_open' => 'pdc-uk-open', 'world_matchplay' => 'pdc-world-matchplay', 'world_grand_prix' => 'pdc-world-grand-prix', 'grand_slam_of_darts' => 'pdc-grand-slam-of-darts',
    'players_championship_finals' => 'pdc-players-championship-finals', 'world_series_of_darts_finals' => 'pdc-world-series-of-darts-finals', 'world_darts_championship' => 'pdc-world-darts-championship',
    'bahrain_darts_masters' => 'world-series-bahrain-masters', 'saudi_arabia_darts_masters' => 'world-series-saudi-arabia-masters', 'nordic_darts_masters' => 'world-series-nordic-masters',
    'us_darts_masters' => 'world-series-us-masters', 'new_zealand_darts_masters' => 'world-series-new-zealand-masters', 'australia_darts_masters' => 'world-series-australian-masters'];
// Chybné výsledky na stránce (nesedí na další kolo), opravené podle Darts Database; průměry obou zdrojů souhlasí
$fixes = ['2026:players_championship_2|Danny Noppert|Stefan Bellmont' => [6, 5], '2026:players_championship_10|Karel Sedlacek|James Hurrell' => [6, 4],
    '2026:players_championship_10|Brendan Dolan|Scott Waites' => [4, 6], '2026:flanders_darts_trophy|Gian van Veen|Chris Dobey' => [6, 3]];
// Kola pojmenovaná jako ve zbytku databáze (pořadí kola v turnaji, ne počet hráčů)
$rounds = ['EUROPEAN_TOUR' => ['LAST_64' => 'ROUND_1', 'LAST_32' => 'ROUND_2', 'LAST_16' => 'ROUND_3'],
    'world_darts_championship' => ['LAST_128' => 'ROUND_1', 'LAST_64' => 'ROUND_2', 'LAST_32' => 'ROUND_3', 'LAST_16' => 'ROUND_4']];
// UK Open má na webu u části prvního dne popletené nadpisy kol
$roundFixes = ['2026:uk_open|Rob Owen|Stefaan Henderyck' => 'ROUND_2', '2026:uk_open|Rob Owen|Darryl Pilgrim' => 'ROUND_3',
    '2026:uk_open|Danny van Trijp|Scott Campbell' => 'ROUND_1', '2026:uk_open|Matthias Ehlers|Marvin Kraft' => 'ROUND_1'];
$out = [];
foreach (fantasy_db()->fetchAll("SELECT external_code, name, start_date, category FROM pro_tournaments WHERE season = ? AND category IN ('PLAYERS_CHAMPIONSHIP', 'EUROPEAN_TOUR', 'MAJOR', 'WORLD_SERIES', 'PREMIER_LEAGUE') AND start_date <= ? ORDER BY start_date, id", [$year, gmdate('Y-m-d')]) as $t) {
    $key = explode(':', (string) $t['external_code'], 2)[1];
    if (isset($opts['only']) && $opts['only'] !== $key) {
        continue;
    }
    $night = preg_match('/^premier_league_night_(\d+)$/', $key, $n) === 1 ? (int) $n[1] : null;
    // MS je na webu pod rokem, kdy končí
    $path = ($key === 'world_darts_championship' ? $year + 1 : $year) . '/' . ($night !== null ? 'pdc-premier-league-darts' : ($slugs[$key] ?? str_replace('_', '-', $key)));
    $url = 'https://dartscores.co.uk/events/' . $path;
    $html = $get($url, "$cache/p/" . str_replace('/', '_', $path) . '.html');
    if ($html === null) {
        continue;
    }
    $sets = in_array($key, ['world_darts_championship', 'world_grand_prix', 'world_masters'], true);
    $matches = [];
    foreach (DartScoresPage::matches($html, (int) substr((string) $t['start_date'], 0, 4), $sets) as $m) {
        if ($night !== null && ($night === 17 ? !in_array($m['round'], ['SEMI_FINAL', 'FINAL'], true) : $m['label'] !== 'Week ' . $night)) {
            continue;
        }
        if ($m['date'] !== null && $m['date'] < (new DateTimeImmutable($t['start_date']))->modify('-30 days')->format('Y-m-d')) {
            $m['date'] = (new DateTimeImmutable($m['date']))->modify('+1 year')->format('Y-m-d'); // lednové zápasy MS
        }
        $fix = $t['external_code'] . '|' . implode('|', $m['players']);
        if (isset($fixes[$fix])) {
            $m['score'] = $fixes[$fix];
        }
        $m['round'] = $roundFixes[$fix] ?? $rounds[$key][$m['round']] ?? $rounds[$t['category']][$m['round']] ?? $m['round'];
        if ($t['category'] === 'PLAYERS_CHAMPIONSHIP' && max($m['score']) < 6) {
            $m['result'] = 'RETIREMENT'; // hraje se na šest vyhraných legů
        }
        if ($m['score'][0] === $m['score'][1]) {
            fwrite(STDERR, "{$t['external_code']}: " . implode(' – ', $m['players']) . " bez platného skóre, vynechávám\n");
            continue;
        }
        if ($m['id'] !== null) {
            $v = $get('https://dartscores.co.uk/api/match-visits.php?match=' . $m['id'], "$cache/v/{$m['id']}.json");
            $m = $v === null ? $m : DartScoresPage::withVisits($m, (array) json_decode($v, true), $sets);
        }
        unset($m['label']);
        $matches[] = $m;
    }
    // Stránka občas uvádí tentýž zápas i v předchozím kole, tam ale bez statistik
    $matches = array_values(array_filter($matches, static function (array $m) use ($matches): bool {
        foreach ($m['stats'][0]['avg'] === null ? $matches : [] as $o) {
            if ($o['players'] === $m['players'] && $o['score'] === $m['score'] && $o['date'] === $m['date'] && $o['stats'][0]['avg'] !== null) {
                return false;
            }
        }

        return true;
    }));
    if ($matches !== []) {
        // Běžící turnaj: los říká, kdo hraje, i když zápas ještě nezačal
        $entrants = PastSeasonImporter::field((string) $t['external_code']) !== null ? ['entrants' => DartScoresPage::entrants($html)] : [];
        $out[] = ['code' => $t['external_code'], 'url' => $url, 'format' => $sets ? 'SETS' : 'LEGS'] + $entrants + ['matches' => $matches];
    }
    fwrite(STDOUT, sprintf("%-45s %d zápasů, úplná zavření %d\n", $t['external_code'], count($matches), count(array_filter($matches, static fn (array $m): bool => DartScoresPage::isComplete($m)))));
}
if (!isset($opts['only'])) {
    $json = json_encode(['schema' => 'dartiqo.dartscores/1', 'season' => $year, 'fetched_on' => gmdate('Y-m-d'), 'source' => 'https://dartscores.co.uk'], JSON_UNESCAPED_SLASHES);
    $rows = array_map(static fn (array $t): string => json_encode($t, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $out);
    file_put_contents(dirname(__DIR__) . "/database/fantasy/data/dartscores-$year.json", substr((string) $json, 0, -1) . ",\"tournaments\":[\n" . implode(",\n", $rows) . "\n]}\n");
}
