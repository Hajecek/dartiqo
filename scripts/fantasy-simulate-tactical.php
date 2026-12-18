<?php

declare(strict_types=1);

/**
 * Vyvážení TACTICAL FIVE: celá sezóna přes skutečné služby v oddělené DB *_sim.
 *
 *   php scripts/fantasy-simulate-tactical.php [--dataset=synthetic|historical] [--seeds=1,2,3] [--managers=6] [--rounds=24]
 *       [--players=128] [--missing] [--variant='{"position_scoring":{"WARRIOR":{"MATCH_WIN":16}}}'] [--out=soubor] [--quiet]
 *
 * --missing = zdroj neuvádí 180 ani checkouty (náhradní profil). Varianta: position_scoring {POZICE nebo FALLBACK:POZICE: {UDÁLOST: body}},
 * rules {…pravidla sezóny}, starting_budget. Syntetická data jsou smyšlená a slouží jen k ověření mechaniky.
 */

$root = dirname(__DIR__);
require $root . '/bootstrap.php';

use App\Core\Application;
use App\Core\Database;
use App\Fantasy\Fantasy;
use App\Fantasy\Simulation\SeasonSimulator;
use App\Fantasy\Simulation\SimulationCommunity;
use App\Fantasy\Simulation\SimulationDatabase;
use App\Fantasy\Simulation\SyntheticDataset;
use App\Fantasy\Simulation\TacticalReport;
use App\Fantasy\Simulation\VerifiedHistoryDataset;

$opt = getopt('', ['dataset:', 'seeds:', 'managers:', 'rounds:', 'players:', 'variant:', 'out:', 'missing', 'quiet']);
$variant = isset($opt['variant']) ? json_decode((string) $opt['variant'], true) : [];
if (!is_array($variant)) {
    fwrite(STDERR, "--variant musí být JSON objekt.\n");
    exit(1);
}
$source = require $root . '/config/fantasy.php';
$simDb = getenv('FANTASY_SIM_DB_DATABASE') ?: $source['database'] . '_sim';
if (!str_ends_with($simDb, '_sim')) {
    fwrite(STDERR, "Simulační DB se musí jmenovat *_sim (bezpečnostní pojistka).\n");
    exit(1);
}
putenv('FANTASY_DB_DATABASE=' . $simDb);
putenv('OPENAI_API_KEY');
Application::create();
$db = fantasy_db();
$main = (string) app()->config('database')['database'];
$say = isset($opt['quiet']) ? null : static function (string $m): void {
    fwrite(STDERR, $m . "\n");
};
$runs = [];
foreach (array_filter(array_map('intval', explode(',', (string) ($opt['seeds'] ?? '1')))) as $seed) {
    $data = ($opt['dataset'] ?? 'synthetic') === 'historical' ? new VerifiedHistoryDataset(new Database($source))
        : new SyntheticDataset($seed, max(32, (int) ($opt['players'] ?? 128)), max(4, (int) ($opt['rounds'] ?? 24)), 6, true, isset($opt['missing']));
    if ($data->rounds() === []) {
        $c = $data->coverage();
        fwrite(STDOUT, "Historickou simulaci nejde spustit: v DB není žádný kompletně ověřený turnaj.\n" . implode("\n", array_map(static fn (string $n): string => '- ' . $n, $c['notes'])) . "\n");
        exit(2);
    }
    SimulationDatabase::reset($db, $root, $main);
    $run = (new SeasonSimulator(new Fantasy($db, new SimulationCommunity()), $db, $say))->run($data, array_replace_recursive(
        ['seed' => $seed, 'managers_per_strategy' => max(1, (int) ($opt['managers'] ?? 6)), 'rules' => ['game_mode' => 'TACTICAL_FIVE', 'rotation' => ['enabled' => false]]], $variant
    ));
    $runs[] = TacticalReport::collect($db, $run);
    fwrite(STDERR, "Semínko $seed: {$run['seconds']} s\n");
}
$m = TacticalReport::average($runs);
$md = TacticalReport::markdown($m);
if (isset($opt['out'])) {
    file_put_contents($opt['out'] . '.md', $md);
    file_put_contents($opt['out'] . '.json', json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
fwrite(STDOUT, $md);
