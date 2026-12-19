<?php

declare(strict_types=1);

use App\Core\Application;
use App\Fantasy\Data\FantasyDataCollector;
use App\Fantasy\Data\ResultsFileProvider;
use App\Fantasy\Fantasy;
use App\Fantasy\Support\Text;
use App\Fantasy\Tactical\PlayerIntelligence;

/**
 * Nahraje do Fantasy skutečná data z database/fantasy/data (viz scripts/fantasy-fetch-wikipedia.php):
 * hráče se zeměmi, všechny žebříčky a termíny turnajů (zápasy jen u turnajů, které nejsou v dartscores-<rok>.json), potom přepočte dovednosti hráčů.
 *   php scripts/fantasy-import-tour.php [--reprice-draft]
 * --reprice-draft: u sezóny ve stavu DRAFT bez jediného klubu založí kategorie a počáteční ceny znovu z nejnovějšího Order of Merit.
 * Idempotentní. Úlohy se neplánují, takže import nikdy nespustí placené vyhledávání.
 */
require dirname(__DIR__) . '/bootstrap.php';
Application::create();
$db = fantasy_db();
$f = new Fantasy($db);
$importer = $f->importer();
$load = static function (string $file): array {
    $raw = (string) file_get_contents(dirname(__DIR__) . '/database/fantasy/data/' . $file);

    return [json_decode($raw, true, 512, JSON_THROW_ON_ERROR), hash('sha256', $raw)];
};

// Aliasy uložené dřívějším převodem diakritiky („jes us s alate“) srovnat s dnešním, jinak by se jméno nespárovalo
foreach ($db->fetchAll('SELECT id, player_id, alias, alias_normalized FROM pro_player_aliases') as $a) {
    $norm = mb_substr(Text::normalizeName((string) $a['alias']), 0, 160);
    if ($norm === '' || $norm === $a['alias_normalized']) {
        continue;
    }
    if ($db->fetch('SELECT id FROM pro_player_aliases WHERE player_id = ? AND alias_normalized = ?', [$a['player_id'], $norm]) !== null) {
        $db->query('DELETE FROM pro_player_aliases WHERE id = ?', [$a['id']]);
    } else {
        $db->update('pro_player_aliases', ['alias_normalized' => $norm], 'id = :wid', ['wid' => (int) $a['id']]);
    }
}

[$doc, $hash] = $load('rankings-2026.json');
$r = $importer->importPlayers($doc, 'wikipedia', $hash);
fwrite(STDOUT, "Hráči: nových {$r['created']}, aktualizovaných {$r['updated']}\n");
$r = $importer->importRankings($doc, 'wikipedia', $hash);
fwrite(STDOUT, "Žebříčky: nových {$r['created']}, aktualizovaných {$r['updated']}, odmítnutých {$r['rejected']}\n");

[$res] = $load('results-2026.json');
// Turnaje, které má dartsový web, se z Wikipedie neberou; nahrává je scripts/fantasy-import-dartscores.php
$direct = [];
foreach (glob(dirname(__DIR__) . '/database/fantasy/data/dartscores-*.json') ?: [] as $file) {
    $direct += array_fill_keys(array_column($load(basename($file))[0]['tournaments'], 'code'), true);
}
$players = array_column($doc['players'], null, 'slug');
$wiki = $importer->sourceId('wikipedia');
$collector = new FantasyDataCollector($db, $f->validator(), $f->settings, null, null);
$sum = array_fill_keys(['found', 'created', 'confirmed', 'kept', 'conflicts', 'review', 'rejected'], 0);
foreach ($res['tournaments'] as $t) {
    if ($t['matches'] === []) {
        continue;
    }
    $dates = array_column($t['matches'], 'date');
    $row = $db->fetch('SELECT * FROM pro_tournaments WHERE external_code = ?', [$t['code']]);
    if ($row === null && isset($t['create'])) {
        $db->insert('pro_tournaments', $t['create'] + ['external_code' => $t['code'], 'is_ranking' => $t['create']['category'] === 'MAJOR' ? 1 : 0, 'date_status' => 'wikipedia', 'source_id' => $wiki, 'verification_status' => 'PROVISIONAL']);
        $row = $db->fetch('SELECT * FROM pro_tournaments WHERE external_code = ?', [$t['code']]);
    }
    if ($row === null) {
        fwrite(STDERR, "Turnaj {$t['code']} v databázi chybí, přeskakuji.\n");
        continue;
    }
    // Chybějící termín doplní dny odehraných zápasů; termín z kalendáře opraví, jen když se zápasy hrály mimo něj a nikdo ho neověřil
    $outside = $row['start_date'] !== null && (min($dates) < $row['start_date'] || max($dates) > ($row['end_date'] ?? $row['start_date']));
    if ($outside) {
        fwrite(STDOUT, "  {$t['code']}: kalendář {$row['start_date']}, hrálo se " . min($dates) . ($row['verification_status'] === 'VERIFIED' ? " – ověřený termín neměním\n" : "\n"));
    }
    if ($row['start_date'] === null || ($outside && $row['verification_status'] !== 'VERIFIED')) {
        $db->update('pro_tournaments', ['start_date' => min($dates), 'end_date' => max($dates), 'date_status' => 'wikipedia', 'verification_status' => 'PROVISIONAL'], 'id = :wid', ['wid' => (int) $row['id']]);
    }
    if (isset($direct[$t['code']])) {
        continue;
    }
    $s = $collector->collectMatchResults((int) $row['id'], new ResultsFileProvider($t, $players));
    foreach ($sum as $k => $_) {
        $sum[$k] += $s[$k];
    }
    foreach ([...$s['batch_reasons'], ...array_map(static fn (array $x): string => $x['players'] . ': ' . implode(', ', $x['reasons']), $s['rejections'])] as $why) {
        fwrite(STDOUT, "  {$t['code']}: $why\n");
    }
}
fwrite(STDOUT, 'Zápasy: ' . json_encode($sum) . "\n");

$intelligence = new PlayerIntelligence($db);
foreach ($db->fetchAll("SELECT * FROM fantasy_seasons WHERE status = 'DRAFT'") as $season) {
    $id = (int) $season['id'];
    $intelligence->update($id, null, []);
    if (!in_array('--reprice-draft', $argv, true) || (int) $db->fetch('SELECT COUNT(*) n FROM fantasy_club_seasons WHERE season_id = ?', [$id])['n'] > 0) {
        continue;
    }
    $asOf = (string) $f->categories->latestRankingDate(gmdate('Y-m-d'));
    $db->transaction(static function () use ($db, $id): void {
        foreach (['fantasy_player_category_history', 'fantasy_player_price_history', 'fantasy_player_prices'] as $table) {
            $db->query("DELETE FROM $table WHERE season_id = ?", [$id]);
        }
    });
    $c = $f->categories->categorizeSeason($id, $asOf, gmdate('Y-m-d'));
    $intelligence->update($id, null, []);
    fwrite(STDOUT, "Sezóna {$season['code']}: {$c['priced']} hráčů s cenou (Order of Merit k $asOf)\n");
}
