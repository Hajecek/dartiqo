<?php

declare(strict_types=1);

use App\Core\Application;
use App\Fantasy\Data\PastSeasonImporter;
use App\Fantasy\Fantasy;

/**
 * Založí Fantasy sezónu z odehraného ročníku (kola, účast, body hráčů) a zapne ji jako aktivní:
 *   php scripts/fantasy-import-season.php --season=2026
 * Výsledky musí být stažené předem (fantasy-import-tour.php, fantasy-sync-dartsapi.php). Opakované spuštění doplní nové výsledky a nic nezdvojí.
 */
require dirname(__DIR__) . '/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$year = (int) (getopt('', ['season:'])['season'] ?? 0);
if ($year < 2020 || $year > 2100) {
    fwrite(STDERR, "Použití: php scripts/fantasy-import-season.php --season=2026\n");
    exit(1);
}
Application::create();
try {
    $r = (new PastSeasonImporter(new Fantasy(fantasy_db())))->import($year, static function (string $line): void {
        fwrite(STDOUT, $line . "\n");
    });
    fwrite(STDOUT, "Hotovo: turnajů {$r['tournaments']}, nových kol {$r['gameweeks']}, importovaných {$r['imported']}, přepočtených {$r['rescored']}, čeká na otevření {$r['future']}\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'Chyba importu sezóny: ' . $e->getMessage() . "\n");
    exit(1);
}
