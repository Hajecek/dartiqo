<?php

declare(strict_types=1);

/**
 * Simulátor sezóny (fáze 8): krátká syntetická sezóna přes skutečné služby. Ověřuje, že každá strategie projde
 * pravidly bez odmítnutí, že je běh deterministický (stejné semínko = stejné body) a že sedí účetnictví.
 * Výsledky jsou smyšlené (SyntheticDataset) – jen pro mechaniku, nikdy se neukládají do provozní DB.
 */

use App\Fantasy\Simulation\ManagerStrategy;
use App\Fantasy\Simulation\SeasonSimulator;
use App\Fantasy\Simulation\SimulationReport;
use App\Fantasy\Simulation\SyntheticDataset;
use App\Fantasy\Simulation\VerifiedHistoryDataset;

function sim_run(int $seed, string $mode = 'CLASSIC'): array
{
    $rules = ['game_mode' => $mode, 'rotation' => ['enabled' => $mode === 'CLASSIC']];
    $run = (new SeasonSimulator(f(), fantasy_db()))->run(new SyntheticDataset($seed, 96, 4, 0), ['seed' => $seed, 'managers_per_strategy' => 1, 'rules' => $rules]);

    return [$run, SimulationReport::collect(fantasy_db(), $run)];
}

test('simulace: krátká syntetická sezóna projde pravidly, deterministicky a se sedícím účetnictvím', function () use ($db, $root, $testDb): void {
    [$run, $m] = sim_run(7);
    same(4, count($run['gameweeks']));
    ok(array_sum(array_column($run['gameweeks'], 'failed')) === 0, 'žádné rozhodnutí manažera neodmítnuto: ' . json_encode($run['counters']));
    same(0.0, (float) $m['availability']['invalid_pct_active'], 'neplatné sestavy aktivních manažerů');
    same(count(ManagerStrategy::ALL), $m['managers']);
    foreach ($run['managers'] as $man) {
        if ($man['club_season_id'] !== null) {
            ok(f()->ledger->verify((int) $man['club_season_id']), 'účetní kniha klubu ' . $man['club_season_id']);
        }
    }
    same(0, (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_club_seasons WHERE cash < 0')['c']);
    // Cenový index v2 je středově vyvážený: forma, fantasy a aktivita kolem nuly, žádný jednostranný drift
    $pf = fantasy_db()->fetch('SELECT AVG(form_score) form, AVG(fantasy_score) fantasy, AVG(activity_score) activity, AVG(price_index) idx FROM fantasy_price_calculations');
    foreach (['form', 'fantasy', 'activity', 'idx'] as $k) {
        ok(abs((float) $pf[$k]) < 5.0, 'průměr faktoru ' . $k . ' je ' . $pf[$k]);
    }
    $codes = array_column(SimulationReport::checks($m), 'code');
    ok(in_array('SYNTHETIC_DATA', $codes, true), 'report vždy označí smyšlená data');
    $points = array_map(static fn (array $s): array => array_column($s, 'points'), $run['snapshots']);
    // Stejné semínko na čisté DB = stejný výsledek
    fresh_db($db, $root, $testDb);
    [$again] = sim_run(7);
    same($points, array_map(static fn (array $s): array => array_column($s, 'points'), $again['snapshots']), 'deterministický běh');
});

test('simulace: bez ověřené historie nejsou kola ani pokrytí – nic se nedomýšlí', function (): void {
    $ds = new VerifiedHistoryDataset(fantasy_db());
    same([], $ds->rounds());
    same(false, $ds->synthetic());
    $cov = $ds->coverage();
    same(false, $cov['sufficient']);
    same(0, $cov['rounds']);
});
