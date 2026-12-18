<?php

declare(strict_types=1);

/**
 * Historická simulace a balancování DARTIQO FANTASY (fáze 8), režim CLASSIC. Tactical Five: fantasy-simulate-tactical.php.
 *
 *   php scripts/fantasy-simulate.php [--dataset=historical|synthetic] [--seeds=1,2,3] [--managers=8]
 *       [--rounds=30] [--players=128] [--season=2026] [--variant='{"multipliers":{"UNDERDOG":1.5}}'] [--out=soubor]
 *
 * Běží v ODDĚLENÉ DB (FANTASY_SIM_DB_DATABASE, výchozí <fantasy DB>_sim), kterou před každým během vyprázdní.
 * Provozní DB se jen čte (--dataset=historical: ověřené výsledky). Syntetický model je smyšlený a slouží jen
 * k ověření mechaniky – report to vždy uvádí. Varianta = stejná semínka s upravenými parametry (porovnání).
 * Klíče varianty: multipliers {KATEGORIE: násobič}, major_multiplier, starting_budget, rules {…pravidla sezóny}, advanced_majors.
 */

$root = dirname(__DIR__);
require $root . '/bootstrap.php';

use App\Core\Application;
use App\Core\Database;
use App\Fantasy\Fantasy;
use App\Fantasy\Simulation\SeasonSimulator;
use App\Fantasy\Simulation\SimulationCommunity;
use App\Fantasy\Simulation\SimulationDatabase;
use App\Fantasy\Simulation\SimulationReport;
use App\Fantasy\Simulation\SyntheticDataset;
use App\Fantasy\Simulation\VerifiedHistoryDataset;

$opt = getopt('', ['dataset:', 'seeds:', 'managers:', 'rounds:', 'players:', 'season:', 'variant:', 'out:', 'quiet']);
$datasetKind = (string) ($opt['dataset'] ?? 'synthetic');
if (!in_array($datasetKind, ['historical', 'synthetic'], true)) {
    fwrite(STDERR, "--dataset musí být historical nebo synthetic.\n");
    exit(1);
}
$seeds = array_values(array_filter(array_map('intval', explode(',', (string) ($opt['seeds'] ?? '1')))));
$managers = max(1, (int) ($opt['managers'] ?? 8));
$rounds = max(2, min(60, (int) ($opt['rounds'] ?? 30)));
$playerCount = max(32, min(256, (int) ($opt['players'] ?? 128)));
$variant = null;
if (isset($opt['variant'])) {
    $variant = json_decode((string) $opt['variant'], true);
    if (!is_array($variant)) {
        fwrite(STDERR, "--variant musí být JSON objekt.\n");
        exit(1);
    }
}
$quiet = isset($opt['quiet']);

// Provozní DB jen pro čtení historických dat; simulace běží v *_sim
$sourceConfig = require $root . '/config/fantasy.php';
$simDb = getenv('FANTASY_SIM_DB_DATABASE') ?: $sourceConfig['database'] . '_sim';
if (!str_ends_with($simDb, '_sim')) {
    fwrite(STDERR, "Simulační DB se musí jmenovat *_sim (bezpečnostní pojistka).\n");
    exit(1);
}
putenv('FANTASY_DB_DATABASE=' . $simDb);
putenv('OPENAI_API_KEY');
$app = Application::create();
try {
    $db = fantasy_db();
    $db->pdo();
} catch (Throwable $e) {
    fwrite(STDERR, "Simulační DB {$simDb} není dostupná: {$e->getMessage()}\nZaložte ji: php scripts/fantasy-setup-db.php\n");
    exit(1);
}
$main = (string) app()->config('database')['database'];
$say = static function (string $m) use ($quiet): void {
    if (!$quiet) {
        fwrite(STDERR, $m . "\n");
    }
};

$dataset = static function (int $seed) use ($datasetKind, $sourceConfig, $opt, $playerCount, $rounds) {
    return $datasetKind === 'historical'
        ? new VerifiedHistoryDataset(new Database($sourceConfig), isset($opt['season']) ? (int) $opt['season'] : null)
        : new SyntheticDataset($seed, $playerCount, $rounds);
};

if ($datasetKind === 'historical') {
    $cov = $dataset(1)->coverage();
    $say(sprintf('Ověřená historie: %d kol, %d zápasů, statistiky %.1f %%.', $cov['rounds'], $cov['matches'], $cov['stats_complete_pct']));
    if ($cov['rounds'] === 0) {
        fwrite(STDOUT, "# DARTIQO FANTASY – historická simulace\n\nSimulaci nejde spustit: v DB není žádný kompletně ověřený turnaj.\n\n" . implode("\n", array_map(static fn (string $n): string => '- ' . $n, $cov['notes'])) . "\n");
        exit(2);
    }
}

$runAll = static function (array $extra, string $title) use ($seeds, $dataset, $db, $root, $main, $managers, $say): array {
    $metrics = [];
    foreach ($seeds as $seed) {
        $say("{$title}: semínko {$seed}");
        SimulationDatabase::reset($db, $root, $main);
        $sim = new SeasonSimulator(new Fantasy($db, new SimulationCommunity()), $db, $say);
        $run = $sim->run($dataset($seed), ['seed' => $seed, 'managers_per_strategy' => $managers, 'rules' => ['game_mode' => 'CLASSIC', 'rotation' => ['enabled' => true]] + (array) ($extra['rules'] ?? [])] + $extra);
        $metrics[] = SimulationReport::collect($db, $run);
    }

    return SimulationReport::average($metrics);
};

$base = $runAll([], 'Základ');
$var = $variant === null ? null : $runAll($variant + ['variant' => $variant], 'Varianta');
if ($var !== null) {
    $var['config']['variant'] = $variant;
}
$md = SimulationReport::markdown($base, $var);
$out = (string) ($opt['out'] ?? ($root . '/storage/fantasy/simulations/sim-' . gmdate('Ymd-His')));
if (!is_dir(dirname($out))) {
    mkdir(dirname($out), 0775, true);
}
file_put_contents($out . '.md', $md);
file_put_contents($out . '.json', json_encode(['base' => $base, 'variant' => $var, 'checks' => SimulationReport::checks($base)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
fwrite(STDOUT, $md);
$say("Report: {$out}.md (+ .json)");
