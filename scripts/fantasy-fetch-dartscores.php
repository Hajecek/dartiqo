<?php

declare(strict_types=1);

use App\Core\Application;
use App\Fantasy\Data\DartScoresEvent;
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
$out = [];
foreach (fantasy_db()->fetchAll("SELECT external_code, season, name, start_date, category FROM pro_tournaments WHERE season = ? AND category IN ('PLAYERS_CHAMPIONSHIP', 'EUROPEAN_TOUR', 'MAJOR', 'WORLD_SERIES', 'PREMIER_LEAGUE') AND start_date <= ? ORDER BY start_date, id", [$year, gmdate('Y-m-d')]) as $t) {
    if (isset($opts['only']) && $opts['only'] !== DartScoresEvent::key($t)) {
        continue;
    }
    $html = null;
    foreach (DartScoresEvent::slugs($t) as $slug) {
        $url = DartScoresEvent::url($t, $slug);
        $html = $get($url, "$cache/p/" . DartScoresEvent::year($t) . "_$slug.html");
        if ($html !== null) {
            break;
        }
    }
    if ($html === null) {
        continue;
    }
    $matches = DartScoresEvent::matches($t, $html, static fn (string $w): int|false => fwrite(STDERR, $w . "\n"));
    foreach ($matches as $i => $m) {
        $v = $m['id'] === null ? null : $get(DartScoresEvent::BASE . '/api/match-visits.php?match=' . $m['id'], "$cache/v/{$m['id']}.json");
        $matches[$i] = $v === null ? $m : DartScoresPage::withVisits($m, (array) json_decode($v, true), DartScoresEvent::sets($t));
    }
    if ($matches !== []) {
        // Běžící turnaj: los říká, kdo hraje, i když zápas ještě nezačal
        $out[] = DartScoresEvent::doc($t, $url, $matches, PastSeasonImporter::field((string) $t['external_code']) !== null ? DartScoresPage::entrants($html) : []);
    }
    fwrite(STDOUT, sprintf("%-45s %d zápasů, úplná zavření %d\n", $t['external_code'], count($matches), count(array_filter($matches, static fn (array $m): bool => DartScoresPage::isComplete($m)))));
}
if (!isset($opts['only'])) {
    $json = json_encode(['schema' => 'dartiqo.dartscores/1', 'season' => $year, 'fetched_on' => gmdate('Y-m-d'), 'source' => 'https://dartscores.co.uk'], JSON_UNESCAPED_SLASHES);
    $rows = array_map(static fn (array $t): string => json_encode($t, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $out);
    file_put_contents(dirname(__DIR__) . "/database/fantasy/data/dartscores-$year.json", substr((string) $json, 0, -1) . ",\"tournaments\":[\n" . implode(",\n", $rows) . "\n]}\n");
}
