<?php

declare(strict_types=1);

use App\Core\Application;
use App\Fantasy\Data\DartScoresFileProvider;
use App\Fantasy\Data\FantasyDataCollector;
use App\Fantasy\Fantasy;
use App\Fantasy\Pro\PlayerMatcher;
use App\Fantasy\Pro\PlayerMerger;

/**
 * Nahraje do Fantasy výsledky z database/fantasy/data/dartscores-<rok>.json a extra-results-<rok>.json (zápasy, které první web nemá).
 * Nahrazuje jimi neověřené výsledky z Wikipedie. Idempotentní.
 *   php scripts/fantasy-import-dartscores.php --season=2026
 * Body kol pak přepočte php scripts/fantasy-import-season.php --season=2026.
 */
require dirname(__DIR__) . '/bootstrap.php';
Application::create();
$year = (int) (getopt('', ['season:'])['season'] ?? 0);
$file = dirname(__DIR__) . "/database/fantasy/data/dartscores-$year.json";
if (!is_file($file)) {
    fwrite(STDERR, "Chybí $file, nejdřív php scripts/fantasy-fetch-dartscores.php.\n");
    exit(1);
}
$raw = (string) file_get_contents($file);
$doc = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
$extra = dirname(__DIR__) . "/database/fantasy/data/extra-results-$year.json";
$more = is_file($extra) ? json_decode((string) file_get_contents($extra), true, 512, JSON_THROW_ON_ERROR) : [];
$db = fantasy_db();
$f = new Fantasy($db);
$matcher = new PlayerMatcher($db);
// Hráči založení dvakrát pod různým zápisem jména
foreach ($year === 2026 ? ['robert-owen' => 'rob-owen', 'dominik-grullich' => 'dominik-gruellich', 'bruno-stockli' => 'bruno-stoeckli', 'chris-wickenden' => 'christopher-wickenden'] : [] as $drop => $keep) {
    if ((new PlayerMerger($db))->merge($drop, $keep, $year)) {
        fwrite(STDOUT, "Sloučený hráč: $drop → $keep\n");
    }
}
// Jiný zápis jména na webu => hráč v databázi
foreach (['Thomas Sykes' => 'Tom Sykes', 'Alexander Fehlmann' => 'Alex Fehlmann', 'Jamie Jacobs' => 'Jaimy Jacobs', 'Robert Owen' => 'Rob Owen',
    'Dominik Grüllich' => 'Dominik Gruellich', 'Bruno Stockli' => 'Bruno Stoeckli', 'Chris Wickenden' => 'Christopher Wickenden', 'Xiao-Chen Zong' => 'Xiaochen Zong', 'Stowe Buntz-sr' => 'Stowe Buntz'] as $alias => $name) {
    $p = $matcher->match($name);
    if ($p['player_id'] !== null && $matcher->match($alias)['status'] === PlayerMatcher::UNKNOWN) {
        $matcher->addAlias($p['player_id'], $alias);
    }
}
// Hráči, kteří nejsou v žebříčcích (náhradníci na Tour, kvalifikanti MS)
$f->importer()->importPlayers(['schema' => 'dartiqo.pdc/1', 'players' => array_values(array_filter([
    ['slug' => 'arron-monk', 'first_name' => 'Arron', 'last_name' => 'Monk', 'country' => 'ENG'],
    ['slug' => 'dan-hands', 'first_name' => 'Dan', 'last_name' => 'Hands', 'country' => 'ENG'],
    ['slug' => 'jose-justicia', 'first_name' => 'Jose-Antonio', 'last_name' => 'Justicia-Perales', 'country' => 'ESP'],
    ['slug' => 'jose-marques', 'first_name' => 'Jose', 'last_name' => 'Marques', 'country' => 'POR'],
    ['slug' => 'lihao-wen', 'first_name' => 'Lihao', 'last_name' => 'Wen', 'country' => 'CHN'],
], static fn (array $p): bool => $year === 2026 && $matcher->match($p['first_name'] . ' ' . $p['last_name'])['status'] === PlayerMatcher::UNKNOWN))], 'dartscores', hash('sha256', $raw));

$collector = new FantasyDataCollector($db, $f->validator(), $f->settings, null, null);
$sum = array_fill_keys(['found', 'created', 'confirmed', 'kept', 'conflicts', 'review', 'rejected'], 0);
// Průměry z druhého webu k zápasům, u kterých je první nemá
foreach ($doc['tournaments'] as &$t) {
    foreach ($more['averages'] ?? [] as $a) {
        foreach ($a['code'] === $t['code'] ? $t['matches'] : [] as $i => $m) {
            $ids = array_map(static fn (string $n): ?int => $matcher->match($n)['player_id'], $m['players']);
            foreach ($a['rows'] as [$x, $y, $avgX, $avgY]) {
                $pair = [$matcher->match($x)['player_id'], $matcher->match($y)['player_id']];
                if ((empty($m['partial']) && ($m['stats'][0]['avg'] !== null || $m['stats'][1]['avg'] !== null)) || in_array(null, $ids, true) || ($pair !== $ids && array_reverse($pair) !== $ids)) {
                    continue;
                }
                [$t['matches'][$i]['stats'][0]['avg'], $t['matches'][$i]['stats'][1]['avg']] = $pair === $ids ? [$avgX, $avgY] : [$avgY, $avgX];
                $t['matches'][$i]['also'] = $a['url'];
            }
        }
    }
    // Statistiky dohledané přes GPT (Darts Database, Darts Orakel): doplní jen to, co první web nemá, a jen u zápasu se stejnou dvojicí
    foreach ($more['stats'] ?? [] as $extra) {
        foreach ($extra['code'] === $t['code'] ? $t['matches'] : [] as $i => $m) {
            foreach ($extra['rows'] as $row) {
                if ($row['players'] !== $m['players']) {
                    continue;
                }
                foreach (array_diff_key($row, ['players' => true]) as $key => $values) {
                    foreach ($values as $side => $value) {
                        $t['matches'][$i]['stats'][$side][$key] ??= $value;
                    }
                }
                $t['matches'][$i]['also'] = $extra['urls'];
            }
        }
    }
}
unset($t);
foreach ([...$doc['tournaments'], ...($more['tournaments'] ?? [])] as $t) {
    $row = $db->fetch('SELECT id FROM pro_tournaments WHERE external_code = ?', [$t['code']]);
    if ($row === null) {
        fwrite(STDERR, "Turnaj {$t['code']} v databázi chybí, přeskakuji.\n");
        continue;
    }
    $s = $collector->collectMatchResults((int) $row['id'], new DartScoresFileProvider($t));
    if (($t['entrants'] ?? []) !== []) {
        $e = $collector->collectEntryList((int) $row['id'], new DartScoresFileProvider($t));
        fwrite(STDOUT, sprintf("%-45s los: hráčů %d (%s), nepřiřazených %d\n", $t['code'], $e['upserted'], $e['list_status'], $e['review'] + $e['rejected']));
    }
    foreach ($sum as $k => $_) {
        $sum[$k] += $s[$k];
    }
    foreach ([...$s['batch_reasons'], ...array_map(static fn (array $x): string => $x['players'] . ': ' . implode(', ', $x['reasons']), $s['rejections'])] as $why) {
        fwrite(STDOUT, "  {$t['code']}: $why\n");
    }
    if ($s['created'] + $s['conflicts'] + $s['review'] > 0) {
        fwrite(STDOUT, sprintf("%-45s nových %d, doplněných %d, rozporů %d, ke kontrole %d\n", $t['code'], $s['created'], $s['confirmed'], $s['conflicts'], $s['review']));
    }
}
fwrite(STDOUT, 'Zápasy: ' . json_encode($sum) . "\n");
