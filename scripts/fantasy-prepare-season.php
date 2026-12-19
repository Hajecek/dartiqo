<?php

declare(strict_types=1);

/**
 * Příprava ročníku Fantasy z ručně sepsaného kalendáře (database/fantasy/data/calendar-<rok>.json). Nic nestahuje.
 *
 *   php scripts/fantasy-prepare-season.php 2027
 *
 * Založí turnaje a ověří termíny shodou dvou zdrojů, vytvoří a zveřejní herní kola, spočítá ceny z nejnovějšího Order of Merit
 * a připraví sezónu (UPCOMING). Aktivní se stane sama, až doběhne předchozí ročník. Opakované spuštění nic nezdvojí.
 */
require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Application;
use App\Fantasy\Fantasy;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
Application::create();
$year = (int) ($argv[1] ?? 0);
$file = dirname(__DIR__) . '/database/fantasy/data/calendar-' . $year . '.json';
if (!is_file($file)) {
    fwrite(STDERR, "Chybí soubor kalendáře: $file\n");
    exit(1);
}
$f = new Fantasy(fantasy_db());
$r = $f->planner()->prepare(json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
fwrite(STDOUT, json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
foreach ($f->db->fetchAll("SELECT name, verification_status v FROM pro_tournaments WHERE season = ? AND fantasy_eligible = 1 AND verification_status <> 'VERIFIED'", [$year]) as $t) {
    fwrite(STDOUT, 'Bez ověřeného termínu: ' . $t['name'] . "\n");
}
