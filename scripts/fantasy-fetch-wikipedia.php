<?php

declare(strict_types=1);

use App\Fantasy\Data\WikipediaParser;
use App\Fantasy\Support\Text;

/**
 * Stáhne z anglické Wikipedie (CC BY-SA) skutečná data pro Fantasy a uloží je do database/fantasy/data:
 *   rankings-2026.json  hráči a žebříčky (PDC, ProTour, Challenge, Development, Women's Series, WDF)
 *   results-2026.json   dohrané zápasy turnajů s výsledky a průměry
 *   php scripts/fantasy-fetch-wikipedia.php [--cache=adresář]
 * Nic nezapisuje do databáze (to dělá scripts/fantasy-import.php). Opakované spuštění data jen obnoví.
 */
require dirname(__DIR__) . '/bootstrap.php';

$opts = getopt('', ['cache::']);
$cache = isset($opts['cache']) ? rtrim((string) $opts['cache'], '/') : null;
$root = dirname(__DIR__);
$today = gmdate('Y-m-d');

$get = static function (string $title) use ($cache): string {
    $file = $cache === null ? null : $cache . '/' . sha1($title);
    if ($file !== null && is_file($file)) {
        return (string) file_get_contents($file);
    }
    $ctx = stream_context_create(['http' => ['header' => "User-Agent: DartsDataImporter/1.0\r\n", 'timeout' => 30, 'ignore_errors' => true]]);
    for ($i = 1; $i <= 4; $i++) {
        usleep(600000);
        $raw = @file_get_contents('https://en.wikipedia.org/w/index.php?' . http_build_query(['title' => $title, 'action' => 'raw']), false, $ctx);
        $status = (int) (explode(' ', (string) ($http_response_header[0] ?? ''))[1] ?? 0);
        if ($raw !== false && $status === 200 && $raw !== '') {
            if ($file !== null) {
                file_put_contents($file, $raw);
            }

            return $raw;
        }
        if ($status === 404) {
            break;
        }
        sleep(5 * $i);
    }
    throw new RuntimeException('Stránku „' . $title . '“ se nepodařilo stáhnout.');
};
$save = static function (string $name, array $doc) use ($root): void {
    file_put_contents($root . '/database/fantasy/data/' . $name, json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
};
$source = static fn (string $name): array => ['code' => 'wikipedia', 'name' => $name, 'url' => 'https://en.wikipedia.org/', 'license' => 'CC BY-SA 4.0', 'retrieved_at' => $today];

// ── Hráči: stejný slug jako v datech Tour Card, ať se nikdo nezaloží dvakrát ──
$slugs = [];
$countries = [];
foreach (['pdc-2026-tour-cards.json', 'pdc-2026-order-of-merit.json', 'pdc-2026-start-rankings.json'] as $file) {
    $doc = json_decode((string) file_get_contents($root . '/database/career/data/' . $file), true, 512, JSON_THROW_ON_ERROR);
    foreach ($doc['players'] as $p) {
        $key = Text::normalizeName($p['first_name'] . ' ' . $p['last_name']);
        $slugs[$key] ??= ['slug' => $p['slug'], 'first' => $p['first_name'], 'last' => $p['last_name']];
        $countries[$p['slug']] ??= $p['country'] ?? null;
    }
}
$library = WikipediaParser::playerModule($get('Module:DartsRankings/data/PDC Players')) + WikipediaParser::playerModule($get('Module:DartsRankings/data/WDF Players'));
/** @var array<string, array<string, mixed>> $players */
$players = [];
/** Slug hráče; podle jména z dat Tour Card, jinak ze jména na Wikipedii. Upřesnění v závorce („(Wigan)“) ve jménu nezůstane. */
$player = static function (string $name, ?string $country = null) use (&$players, $slugs, $countries, $library): string {
    $clean = trim((string) preg_replace('/\s*\([^)]*\)/', '', $name));
    $known = $slugs[Text::normalizeName($name)] ?? $slugs[Text::normalizeName($clean)] ?? null;
    $lib = $library[Text::normalizeName($name)] ?? $library[Text::normalizeName($clean)] ?? null;
    // Jmenovec z jiné země je jiný člověk
    if ($known !== null && $country !== null && ($countries[$known['slug']] ?? $lib['country'] ?? $country) !== $country) {
        $known = null;
        $lib = null;
        $name .= ' ' . $country;
    }
    $words = explode(' ', $clean);
    $slug = $known['slug'] ?? Text::slug($name);
    $players[$slug] ??= ['slug' => $slug, 'first_name' => $known['first'] ?? (count($words) > 1 ? (string) array_shift($words) : ''), 'last_name' => $known['last'] ?? implode(' ', $words)];
    $players[$slug]['country'] ??= $countries[$slug] ?? $country ?? $lib['country'] ?? null;

    return $slug;
};

// ── Žebříčky ──
$rankings = [];
$add = static function (string $system, array $r, bool $money) use (&$rankings, $player): void {
    $seen = [];
    foreach ($r['rows'] as $row) {
        $slug = $player($row['name'], $row['country'] ?? null);
        if (isset($seen[$slug])) {
            continue;
        }
        $seen[$slug] = true;
        $rankings[] = ['player' => $slug, 'ranking_system' => $system, 'position' => $row['position'], 'as_of' => $r['as_of']] + ($money ? ['amount' => $row['value']] : ['points' => $row['value']]);
    }
    fwrite(STDOUT, sprintf("%-34s k %s: %d hráčů\n", $system, $r['as_of'], count($seen)));
};
$add('pdc_order_of_merit', WikipediaParser::rankingModule($get('Module:DartsRankings/data/PDC Rankings')), true);
$add('protour_order_of_merit', WikipediaParser::rankingModule($get('Module:DartsRankings/data/PDC Pro Tour Rankings')), true);
$add('challenge_tour_order_of_merit', WikipediaParser::tourTable($get('2026 PDC Challenge Tour')), true);
$add('development_tour_order_of_merit', WikipediaParser::tourTable($get('2026 PDC Development Tour')), true);
$add('womens_series_order_of_merit', WikipediaParser::tourTable($get("2026 PDC Women's Series")), true);
$add('wdf_open_ranking', WikipediaParser::rankingModule($get('Module:DartsRankings/data/WDF Rankings')), false);
$add('wdf_womens_ranking', WikipediaParser::rankingModule($get("Module:DartsRankings/data/WDF Women's Rankings")), false);

// ── Výsledky: kód katalogu turnajů → stránka a první den ──
$pages = [
    'poland_darts_open' => ['2026 Poland Darts Open', '2026-02-20'], 'european_darts_trophy' => ['2026 European Darts Trophy', '2026-03-13'], 'belgian_darts_open' => ['2026 Belgian Darts Open', '2026-03-20'],
    'german_darts_grand_prix' => ['2026 German Darts Grand Prix', '2026-04-04'], 'european_darts_grand_prix' => ['2026 European Darts Grand Prix', '2026-04-17'], 'austrian_darts_open' => ['2026 Austrian Darts Open', '2026-05-08'],
    'international_darts_open' => ['2026 International Darts Open', '2026-05-22'], 'baltic_sea_darts_open' => ['2026 Baltic Sea Darts Open', '2026-05-29'], 'slovak_darts_open' => ['2026 Slovak Darts Open', '2026-06-19'],
    'european_darts_open' => ['2026 European Darts Open', '2026-07-10'], 'hungarian_darts_trophy' => ['2026 Hungarian Darts Trophy', '2026-08-28'], 'czech_darts_open' => ['2026 Czech Darts Open', '2026-09-04'],
    'flanders_darts_trophy' => ['2026 Flanders Darts Trophy', '2026-09-11'], 'swiss_darts_trophy' => ['2026 Swiss Darts Trophy', '2026-10-09'], 'dutch_darts_championship' => ['2026 Dutch Darts Championship', '2026-10-16'],
    'world_masters' => ['2026 PDC World Masters', '2026-01-28'], 'uk_open' => ['2026 UK Open', '2026-03-06'], 'world_matchplay' => ['2026 World Matchplay', '2026-07-18'],
    'world_grand_prix' => ['2026 World Grand Prix (darts)', '2026-09-28'], 'european_championship' => ['2026 European Championship (darts)', '2026-10-22'], 'grand_slam_of_darts' => ['2026 Grand Slam of Darts', '2026-11-14'],
    'players_championship_finals' => ['2026 Players Championship Finals', '2026-11-27'], 'world_darts_championship' => ['2027 PDC World Darts Championship', '2026-12-11'],
    'world_series_of_darts_finals' => ['2026 World Series of Darts Finals', '2026-09-17'], 'bahrain_darts_masters' => ['2026 Bahrain Darts Masters', '2026-01-15'], 'saudi_arabia_darts_masters' => ['2026 Saudi Arabia Darts Masters', '2026-01-19'],
    'nordic_darts_masters' => ['2026 Nordic Darts Masters', '2026-06-05'], 'us_darts_masters' => ['2026 US Darts Masters', '2026-06-25'], 'new_zealand_darts_masters' => ['2026 New Zealand Darts Masters', '2026-08-14'],
    'australia_darts_masters' => ['2026 Australian Darts Masters', '2026-08-21'],
];
$tournaments = [];
$total = 0;
$push = static function (string $code, string $page, string $start, string $wiki, ?array $new = null) use (&$tournaments, &$total, $today, $player): void {
    $matches = array_map(static function (array $m) use ($player): array {
        [$ca, $cb] = $m['countries'] ?? [null, null];
        unset($m['countries']);

        return ['a' => $player($m['a'], $ca), 'b' => $player($m['b'], $cb)] + $m;
    }, WikipediaParser::matches($wiki, $start, $today));
    $matches = array_values(array_filter($matches, static fn (array $m): bool => $m['a'] !== $m['b']));
    $tournaments[] = ['code' => $code, 'url' => 'https://en.wikipedia.org/wiki/' . str_replace(' ', '_', $page)] + ($new === null ? [] : ['create' => $new]) + ['matches' => $matches];
    $total += count($matches);
    fwrite(STDOUT, sprintf("%-46s %3d zápasů\n", $code, count($matches)));
};
$push('2025:world_darts_championship', '2026 PDC World Darts Championship', '2025-12-11', $get('2026 PDC World Darts Championship'),
    ['season' => 2025, 'name' => '2026 PDC World Darts Championship', 'category' => 'MAJOR', 'start_date' => '2025-12-11', 'end_date' => '2026-01-03']);
foreach ($pages as $code => [$page, $start]) {
    $push('2026:' . $code, $page, $start, $get($page));
}
$page = '2026 PDC Players Championship series';
foreach (WikipediaParser::sections($get($page)) as [$title, $text]) {
    if (preg_match('/^Players Championship (\d+)$/', $title, $n) === 1 && preg_match('/(\d{1,2}) (\w+) 2026/', $text, $d) === 1) {
        $push('2026:players_championship_' . $n[1], $page, gmdate('Y-m-d', (int) strtotime($d[0] . ' UTC')), $text);
    }
}
$page = '2026 Premier League Darts';
foreach (WikipediaParser::sections($get($page)) as [$title, $text]) {
    if (preg_match('/^(\d{1,2} \w+) – (?:Night (\d+)|(Finals?|Play-offs).*)$/u', $title, $n) === 1) {
        $day = gmdate('Y-m-d', (int) strtotime($n[1] . ' 2026 UTC'));
        $night = ($n[2] ?? '') !== '' ? (int) $n[2] : 17;
        $push('2026:premier_league_night_' . $night, $page, $day, $text,
            ['season' => 2026, 'name' => 'Premier League Darts – ' . ($night === 17 ? 'finálový večer' : $night . '. večer'), 'category' => 'PREMIER_LEAGUE', 'start_date' => $day, 'end_date' => $day]);
    }
}
if ($total < 1000) {
    throw new RuntimeException('Jen ' . $total . ' zápasů – stránky zřejmě změnily tvar, data se neukládají.');
}

$list = static fn (array $slugs): array => array_values(array_map(static fn (array $p): array => array_filter($p, static fn (mixed $v): bool => $v !== null), $slugs));
ksort($players);
$save('rankings-2026.json', ['schema' => 'dartiqo.pdc/1', 'season' => 2026, 'source' => $source('Wikipedia: Module:DartsRankings a stránky PDC tour'), 'verification' => ['status' => 'unverified'],
    'notes' => 'Žebříčky podle Wikipedie. WDF žebříčky mají body místo peněz. Challenge a Development Tour: prvních 16, Women\'s Series: prvních 10 (víc stránky neuvádějí).',
    'players' => $list($players), 'rankings' => $rankings]);
$save('results-2026.json', ['schema' => 'dartiqo.pdc-results/1', 'season' => 2026, 'source' => $source('Wikipedia: stránky turnajů 2026'), 'verification' => ['status' => 'unverified'],
    'notes' => 'Dohrané zápasy s výsledkem a průměrem. Players Championship od čtvrtfinále (dřívější kola stránka neuvádí). 180 a zavření Wikipedie po zápasech nemá.',
    'tournaments' => $tournaments]);
fwrite(STDOUT, 'Celkem ' . count($players) . ' hráčů, ' . count($rankings) . ' umístění, ' . $total . " zápasů.\n");
