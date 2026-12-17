<?php

declare(strict_types=1);

use App\Core\Application;
use App\Fantasy\Fantasy;

/**
 * Import profesionálních dat do dartiqo_fantasy ze souborů v repozitáři (stejná data jako kariéra):
 *   php scripts/fantasy-import.php                      hráči, Tour Card, Order of Merit, katalog turnajů 2026
 *   php scripts/fantasy-import.php --create-season=2027 navíc založí sezónu (DRAFT) a kategorie + počáteční ceny
 *                                                       z posledního dostupného Order of Merit
 * Idempotentní: opakované spuštění nic nezdvojí. Nic se nevymýšlí – neověřená data dostanou stav PROVISIONAL/PENDING.
 */
require dirname(__DIR__) . '/bootstrap.php';

$opts = getopt('', ['create-season::', 'dir::']);
$dir = (string) ($opts['dir'] ?? dirname(__DIR__) . '/database/career/data');
Application::create();
$f = new Fantasy(fantasy_db());
$importer = $f->importer();

$load = static function (string $file) use ($dir): array {
    $path = $dir . '/' . $file;
    $raw = is_file($path) ? (string) file_get_contents($path) : throw new RuntimeException('Chybí soubor ' . $path);
    $doc = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

    return [$doc, hash('sha256', $raw)];
};

try {
    [$doc, $hash] = $load('pdc-2026-tour-cards.json');
    $r = $importer->importPlayers($doc, 'wikipedia', $hash);
    fwrite(STDOUT, "Hráči (Tour Card): nových {$r['created']}, aktualizovaných {$r['updated']}\n");
    foreach (['pdc-2026-order-of-merit.json', 'pdc-2026-start-rankings.json'] as $file) {
        [$doc, $hash] = $load($file);
        $r = $importer->importRankings($doc, 'wikipedia', $hash);
        fwrite(STDOUT, "Žebříček {$file}: nových {$r['created']}, aktualizovaných {$r['updated']}, odmítnutých {$r['rejected']}\n");
    }
    [$doc, $hash] = $load('pdc-2026-catalog.json');
    $r = $importer->importTournamentCatalog($doc, 'pdpa', $hash);
    fwrite(STDOUT, "Turnaje: nových {$r['created']}, aktualizovaných {$r['updated']}, přeskočených {$r['skipped']}\n");

    if (isset($opts['create-season'])) {
        $year = (int) $opts['create-season'];
        $season = fantasy_db()->fetch('SELECT * FROM fantasy_seasons WHERE code = ?', [(string) $year])
            ?? $f->seasons->create((string) $year, 'DARTIQO FANTASY ' . $year, $year, null, null, null);
        $asOf = $f->categories->latestRankingDate(gmdate('Y-m-d')) ?? throw new RuntimeException('Není importovaný žádný Order of Merit.');
        $c = $f->categories->categorizeSeason((int) $season['id'], $asOf, gmdate('Y-m-d'));
        fwrite(STDOUT, "Sezóna {$season['code']} ({$season['status']}): kategorie {$c['categorized']}, nové ceny {$c['priced']}, změněno {$c['changed']} (OoM k {$c['ranking_as_of']})\n");
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Chyba importu: ' . $e->getMessage() . "\n");
    exit(1);
}
