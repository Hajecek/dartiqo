<?php

declare(strict_types=1);

use App\Core\Application;
use App\Safety\SafetyMaintenance;
use App\Safety\SafetyShield;

/**
 * Safety Shield worker: zpracuje čekající moderační joby (retry s exponenciálním odstupem)
 * a jednou za běh údržbu (vypršení sankcí, retence, dočasné soubory).
 *
 *   php scripts/safety-worker.php            # jeden průchod (cron každou minutu)
 *   php scripts/safety-worker.php --loop     # běží stále (supervisor / systemd)
 */
require dirname(__DIR__) . '/bootstrap.php';

Application::create();
$loop = in_array('--loop', $argv, true);
$lock = fopen(sys_get_temp_dir() . '/dartiqo-safety-worker.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    // Souběžné běhy by si jen braly joby navzájem (zámky jobů to stejně ohlídají).
    fwrite(STDOUT, "Worker už běží.\n");
    exit(0);
}
$lastMaintenance = 0;
do {
    $shield = SafetyShield::instance();
    $done = $shield->runDue(50);
    if ($done > 0) {
        fwrite(STDOUT, gmdate('c') . " zpracováno jobů: {$done}\n");
    }
    if (time() - $lastMaintenance >= 300) {
        $stats = (new SafetyMaintenance($shield))->run();
        $lastMaintenance = time();
        $changed = array_filter($stats);
        if ($changed !== []) {
            fwrite(STDOUT, gmdate('c') . ' údržba: ' . json_encode($changed) . "\n");
        }
    }
    // Záznam o běhu pro System Health v Trust & Safety Center (neveřejné storage/safety).
    @file_put_contents(
        rtrim(\App\Safety\Quarantine::dir(''), '/') . '/worker.json',
        json_encode(['last_run' => gmdate('c'), 'processed' => $done, 'loop' => $loop, 'pid' => getmypid()]),
        LOCK_EX
    );
    if ($loop) {
        sleep($done > 0 ? 1 : 5);
    }
} while ($loop);
