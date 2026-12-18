<?php

declare(strict_types=1);

use App\Core\Application;
use App\Fantasy\Data\DartsApiProvider;
use App\Fantasy\Data\FantasyDataCollector;
use App\Fantasy\Data\ProviderUnavailable;
use App\Fantasy\Data\RankingImporter;
use App\Fantasy\Fantasy;
use App\Fantasy\Tactical\PlayerIntelligence;

/**
 * Stáhne z Darts API (dartsapi.com) Order of Merit a výsledky se statistikami turnajů, které už v databázi jsou, a přepočte dovednosti.
 *   php scripts/fantasy-sync-dartsapi.php [--from=2026-01-01] [--to=2026-12-31] [--limit=N turnajů]
 * Klíč: administrace Fantasy → Data, nebo DARTSAPI_KEY v .env. Bezplatný klíč vidí jen včerejší výsledky; historii a statistiky má plán Archive nebo Complete.
 * Turnaj, jehož všechny zápasy už statistiky z Darts API mají, se přeskočí – přerušený běh tak jde spustit znovu.
 */
require dirname(__DIR__) . '/bootstrap.php';
Application::create();
$opts = getopt('', ['from::', 'to::', 'limit::']);
$db = fantasy_db();
$f = new Fantasy($db);
$api = new DartsApiProvider($f->sources, $f->secrets);
if (!$api->available()) {
    fwrite(STDERR, $api->unavailableReason() . "\n");
    exit(1);
}
$collector = new FantasyDataCollector($db, $f->validator(), $f->settings, null, null);
try {
    $r = (new RankingImporter($db, $f->validator(), $collector->journal(), $collector))->collect('pdc_order_of_merit', $api);
    fwrite(STDOUT, "Order of Merit: uloženo {$r['stored']}\n");
} catch (ProviderUnavailable $e) {
    fwrite(STDERR, 'Order of Merit: ' . $e->getMessage() . "\n");
    if ($e->getCode() === 401) {
        exit(1);
    }
}
$today = gmdate('Y-m-d');
$rows = $db->fetchAll(
    "SELECT t.id, t.external_code FROM pro_tournaments t WHERE t.start_date BETWEEN ? AND ? AND t.status <> 'CANCELLED' AND t.category IN ('PLAYERS_CHAMPIONSHIP', 'EUROPEAN_TOUR', 'MAJOR', 'PREMIER_LEAGUE', 'WORLD_SERIES')
       AND (COALESCE(t.end_date, t.start_date) >= ? OR NOT EXISTS (SELECT 1 FROM pro_matches m JOIN pro_data_sources d ON d.id = m.source_id JOIN pro_match_statistics s ON s.match_id = m.id WHERE m.tournament_id = t.id AND d.code = 'dartsapi' AND s.maximums_180 IS NOT NULL))
     ORDER BY t.start_date DESC LIMIT " . max(1, (int) ($opts['limit'] ?? 1000)),
    [(string) ($opts['from'] ?? '2025-12-01'), min($today, (string) ($opts['to'] ?? $today)), gmdate('Y-m-d', strtotime('-2 days'))]
);
$outside = 0;
foreach ($rows as $t) {
    try {
        $s = $collector->collectMatchResults((int) $t['id'], $api);
        fwrite(STDOUT, sprintf("%-46s nalezeno %d, nových %d, doplněných %d, ke kontrole %d, odmítnutých %d, rozporů %d\n", $t['external_code'], $s['found'], $s['created'], $s['confirmed'] + $s['corrected'], $s['review'], $s['rejected'], $s['conflicts']));
    } catch (ProviderUnavailable $e) {
        if ($e->getCode() === 402) {
            $outside++;
            continue;
        }
        fwrite(STDERR, $t['external_code'] . ': ' . $e->getMessage() . "\n");
        break;
    }
}
if ($outside > 0) {
    fwrite(STDOUT, "Mimo rozsah plánu: $outside turnajů.\n");
}
foreach ($db->fetchAll("SELECT id FROM fantasy_seasons WHERE status <> 'ARCHIVED' ORDER BY id DESC LIMIT 1") as $season) {
    $r = (new PlayerIntelligence($db))->update((int) $season['id'], null, []);
    fwrite(STDOUT, "Dovednosti: {$r['players']} hráčů, s celkovým hodnocením {$r['rated']}\n");
}
