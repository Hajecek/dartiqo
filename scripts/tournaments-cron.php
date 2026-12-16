<?php

declare(strict_types=1);

/**
 * DartRadar AI – CRON vstup. Na serveru stačí jeden řádek crontabu (každých 5 minut):
 *
 *   * /5 * * * * php /cesta/k/dartiqo/scripts/tournaments-cron.php tick >> /var/log/dartiqo-radar.log 2>&1
 *
 * `tick` spustí úlohy podle harmonogramu z administrace (03:00, 06:00, 12:00, 18:00, 23:00 – konfigurovatelné),
 * zpracuje dávku fronty a odešle upozornění. Ruční spuštění jedné úlohy:
 *
 *   php scripts/tournaments-cron.php run ai_discovery
 *
 * Úlohy: known_sources, ai_discovery, verification, facebook_discovery, maintenance, find_duplicates, process_queue, refresh_sources.
 */
require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Application;
use App\Tournaments\Radar\JobRunner;
use App\Tournaments\TournamentHub;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
Application::create();
$cmd = $argv[1] ?? 'tick';
$hub = TournamentHub::instance();
if (!TournamentHub::installedIn($hub->db)) {
    fwrite(STDERR, "DB Tournament Hub není nainstalovaná (php scripts/tournaments-migrate.php).\n");
    exit(1);
}
try {
    if ($cmd === 'tick') {
        $out = $hub->runner()->tick();
    } elseif ($cmd === 'run' && isset(JobRunner::JOBS[$argv[2] ?? ''])) {
        // --actor=ID: spuštěno tlačítkem v administraci (zapíše se do auditu).
        $actor = null;
        foreach (array_slice($argv, 3) as $arg) {
            if (preg_match('/^--actor=(\d+)$/', $arg, $m) === 1) {
                $actor = (int) $m[1];
            }
        }
        $out = $hub->runner()->run($argv[2], 'manual', $actor);
    } else {
        fwrite(STDERR, "Použití: tournaments-cron.php tick | run <" . implode('|', array_keys(JobRunner::JOBS)) . ">\n");
        exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, gmdate('c') . ' chyba: ' . $e->getMessage() . "\n");
    exit(1);
}
fwrite(STDOUT, gmdate('c') . ' ' . json_encode($out, JSON_UNESCAPED_UNICODE) . "\n");
