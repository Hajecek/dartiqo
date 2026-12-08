<?php

declare(strict_types=1);

/**
 * Pravidla lig rankedu, bez databáze.
 *   php tests/ranked/run.php
 */

require dirname(__DIR__, 2) . '/app/Services/RankedLeagues.php';

use App\Services\RankedLeagues as L;

$failed = 0;
$passed = 0;
function check(string $name, bool $condition): void
{
    global $failed, $passed;
    if ($condition) {
        $passed++;
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL: {$name}\n");
}

$s = L::fresh();
check('start in Bronze III', $s['tier'] === 0 && $s['division'] === 3 && L::title(0, 3) === 'Bronz III');

// Výhra proti stejné lize dá 25 bodů, třetí výhra v řadě bonus.
$r = L::apply($s, true, 0);
check('win same tier +25', $r['delta'] === 25 && $r['standing']['points'] === 25 && $r['standing']['streak'] === 1);
$r = L::apply($r['standing'], true, 0);
check('second win no bonus', $r['delta'] === 25);
$r = L::apply($r['standing'], true, 0);
check('third win +5 bonus', $r['delta'] === 30 && $r['standing']['points'] === 80);

// Postup o úroveň v lize: Bronz III -> Bronz II, přebytek se přenese, bez ochrany.
$r = L::apply($r['standing'], true, 0);
check('division promotion', $r['event'] === 'promoted' && $r['standing']['tier'] === 0 && $r['standing']['division'] === 2 && $r['standing']['points'] === 10);
check('no shield for division', $r['standing']['shield'] === 0);
check('peak division', $r['standing']['peakDivision'] === 2);

// Z úrovně I do další ligy na III, s ochranou.
$top = ['tier' => 1, 'division' => 1, 'points' => 540, 'peakTier' => 1, 'peakDivision' => 1, 'played' => 10, 'wins' => 6, 'losses' => 4, 'streak' => 0, 'shield' => 0];
$r = L::apply($top, true, 1);
check('league promotion', $r['event'] === 'promoted' && $r['standing']['tier'] === 2 && $r['standing']['division'] === 3 && $r['standing']['points'] === 15);
check('league promotion shield', $r['standing']['shield'] === L::SHIELD_MATCHES && $r['standing']['peakTier'] === 2 && $r['standing']['peakDivision'] === 3);

// Pod nulou s ochranou se nesestupuje.
$r = L::apply($r['standing'], false, 2);
check('shield saves relegation', $r['event'] === 'shielded' && $r['standing']['tier'] === 2 && $r['standing']['points'] === 0);
check('streak flips to loss', $r['standing']['streak'] === -1);

// Bez ochrany: sestup o úroveň v lize.
$down = ['tier' => 2, 'division' => 2, 'points' => 5, 'peakTier' => 2, 'peakDivision' => 1, 'played' => 10, 'wins' => 5, 'losses' => 5, 'streak' => -2, 'shield' => 0];
$r = L::apply($down, false, 2);
check('division relegation', $r['event'] === 'relegated' && $r['standing']['tier'] === 2 && $r['standing']['division'] === 3 && $r['standing']['points'] === 490);
check('peak kept', $r['standing']['peakTier'] === 2 && $r['standing']['peakDivision'] === 1);

// Z úrovně III do předchozí ligy na I.
$down['division'] = 3;
$r = L::apply($down, false, 2);
check('league relegation', $r['event'] === 'relegated' && $r['standing']['tier'] === 1 && $r['standing']['division'] === 1);

// Bronz III je dno: nesestupuje a ztrácí polovinu.
$r = L::apply(L::fresh(), false, 0);
check('bronze III floor', $r['delta'] === -10 && $r['standing']['points'] === 0 && $r['event'] === null && $r['standing']['division'] === 3);
// Bronz II ale sestoupit do Bronzu III může.
$b2 = ['tier' => 0, 'division' => 2, 'points' => 3, 'peakTier' => 0, 'peakDivision' => 2, 'played' => 5, 'wins' => 3, 'losses' => 2, 'streak' => 0, 'shield' => 0];
$r = L::apply($b2, false, 0);
check('bronze II -> III', $r['event'] === 'relegated' && $r['standing']['division'] === 3);

// Silnější soupeř dá víc, slabší míň.
check('upset win', L::winPoints(1, 3, 0) === 35);
check('easy win floor', L::winPoints(5, 0, 0) === 10);
check('loss to stronger', L::lossPoints(2, 4) === 12);
check('loss to weaker', L::lossPoints(3, 1) === 28);

// Mistr I -> Legenda, Legenda bez úrovní a stropu.
$master = ['tier' => 5, 'division' => 1, 'points' => 3650, 'peakTier' => 5, 'peakDivision' => 1, 'played' => 1, 'wins' => 1, 'losses' => 0, 'streak' => 0, 'shield' => 0];
$r = L::apply($master, true, 5);
check('master I -> legend', $r['standing']['tier'] === 6 && $r['standing']['division'] === 1 && L::title(6, 1) === 'Legenda');
$legend = ['tier' => 6, 'division' => 1, 'points' => 95, 'peakTier' => 6, 'peakDivision' => 1, 'played' => 1, 'wins' => 1, 'losses' => 0, 'streak' => 0, 'shield' => 0];
$r = L::apply($legend, true, 6);
check('legend uncapped', $r['standing']['tier'] === 6 && $r['standing']['points'] === 120 && $r['event'] === null);
$legend['points'] = 5;
$r = L::apply($legend, false, 6);
check('legend -> master I', $r['standing']['tier'] === 5 && $r['standing']['division'] === 1 && $r['event'] === 'relegated');

check('steps', L::step(0, 3) === 0 && L::step(0, 1) === 2 && L::step(1, 3) === 3 && L::step(6, 1) === 20);
check('catalog has 7 leagues', count(L::catalog()) === 7 && L::catalog()[6]['promoteAt'] === null && L::catalog()[0]['divisions'] === 3);

// Odchod soupeře: výhra se počítá až po prvním dohraném legu.
check('forfeit before first leg is void', !L::forfeitCounts(['leg' => 1, 'set' => 1]) && !L::forfeitCounts([]));
check('forfeit after first leg counts', L::forfeitCounts(['leg' => 2, 'set' => 1]) && L::forfeitCounts(['leg' => 1, 'set' => 2]));
$v = L::void($s);
check('void keeps standing', $v['standing'] === $s && $v['delta'] === 0 && $v['event'] === 'void');

// Bonusy za výkon: 180 a procento zavírání.
check('180 bonus', L::bonuses(['scores180' => 2, 'checkouts' => 0, 'attempts' => 0]) === [['kind' => '180', 'points' => 4, 'count' => 2]]);
check('180 bonus capped', L::bonuses(['scores180' => 5, 'checkouts' => 0, 'attempts' => 0])[0]['points'] === L::BONUS_180_MAX);
check('checkout too few attempts', L::bonuses(['scores180' => 0, 'checkouts' => 0, 'attempts' => 3]) === []);
$good = L::bonuses(['scores180' => 0, 'checkouts' => 2, 'attempts' => 5]);
check('checkout good +4', $good[0]['kind'] === 'checkout' && $good[0]['points'] === 4 && $good[0]['percent'] === 40.0);
$poor = L::bonuses(['scores180' => 0, 'checkouts' => 1, 'attempts' => 6]);
check('checkout poor -3', $poor[0]['points'] === -3);
check('checkout middle nothing', L::bonuses(['scores180' => 0, 'checkouts' => 1, 'attempts' => 4]) === []);

$r = L::apply(L::fresh(), true, 0, [['kind' => '180', 'points' => 4], ['kind' => 'checkout', 'points' => 4]]);
check('win with bonuses', $r['delta'] === 33 && $r['base'] === 25 && $r['standing']['points'] === 33);
$r = L::apply(L::fresh(), true, 0, [['kind' => 'checkout', 'points' => -3]]);
check('win with checkout penalty', $r['delta'] === 22);
$mid = ['tier' => 2, 'division' => 2, 'points' => 50, 'peakTier' => 2, 'peakDivision' => 2, 'played' => 5, 'wins' => 3, 'losses' => 2, 'streak' => 0, 'shield' => 0];
$r = L::apply($mid, false, 2, [['kind' => '180', 'points' => 6]]);
check('loss softened', $r['delta'] === -14 && $r['base'] === -20);
$r = L::apply($mid, false, 2, [['kind' => '180', 'points' => 6], ['kind' => 'checkout', 'points' => 4]]);
check('loss softened more', $r['delta'] === -10);
$r = L::apply(L::fresh(), false, 0, [['kind' => '180', 'points' => 6], ['kind' => 'checkout', 'points' => 4]]);
check('loss never above -2', $r['delta'] === -L::LOSS_MIN);
$r = L::apply($mid, false, 2, [['kind' => 'checkout', 'points' => -3]]);
check('loss with checkout penalty', $r['delta'] === -23);

// Výkon z hodů: 180, zavření a pokusy na double.
$visits = [
    ['player' => 0, 'score' => 180, 'remaining' => 321, 'bust' => false, 'checkout' => false, 'darts' => [['score' => 60], ['score' => 60], ['score' => 60]]],
    ['player' => 1, 'score' => 180, 'remaining' => 321, 'bust' => false, 'checkout' => false, 'darts' => [['score' => 60], ['score' => 60], ['score' => 60]]],
    // 40 zbývá: dvakrát mimo, třetí šipka 1 -> zbude 39, tři pokusy.
    ['player' => 0, 'score' => 1, 'remaining' => 39, 'bust' => false, 'checkout' => false, 'darts' => [['score' => 0], ['score' => 0], ['score' => 1]]],
    // 32: první šipka 16 -> 16, druhá D8 zavře: dva pokusy, jedno zavření.
    ['player' => 0, 'score' => 32, 'remaining' => 0, 'bust' => false, 'checkout' => true, 'darts' => [['score' => 16], ['score' => 16]]],
    // Bust z 20: remaining je stav před návštěvou.
    ['player' => 0, 'score' => 0, 'remaining' => 20, 'bust' => true, 'checkout' => false, 'darts' => [['score' => 40]]],
];
$p = L::performance($visits, 0);
check('performance 180', $p['scores180'] === 1);
check('performance checkouts', $p['checkouts'] === 1);
check('performance attempts', $p['attempts'] === 6);
check('performance other player', L::performance($visits, 1)['scores180'] === 1 && L::performance($visits, 1)['attempts'] === 0);
check('straight out no attempts', L::performance($visits, 0, 'straight')['attempts'] === 0);

// Hranice postupu rostou s ligou, Legenda nemá strop.
check('promote per division', L::promoteAt(0, 3) === 100 && L::promoteAt(0, 2) === 150 && L::promoteAt(0, 1) === 220 && L::promoteAt(1, 3) === 310 && L::promoteAt(5, 3) === 2950 && L::promoteAt(5, 1) === 3670 && L::promoteAt(6, 1) === null);
check('league thresholds', L::leagueThresholds(2) === [700, 870, 1060] && L::leagueThresholds(6) === []);
check('relegated points share', L::relegatedPoints(0, 3) === 70 && L::relegatedPoints(1, 1) === 385 && L::relegatedPoints(5, 1) === 2569);
$silver = ['tier' => 1, 'division' => 3, 'points' => 110, 'peakTier' => 1, 'peakDivision' => 3, 'played' => 5, 'wins' => 3, 'losses' => 2, 'streak' => 0, 'shield' => 0];
$r = L::apply($silver, true, 1);
check('silver III 135 no promotion', $r['event'] === null && $r['standing']['points'] === 135);
$silver['points'] = 300;
$r = L::apply($silver, true, 1);
check('silver III 325 promotes with carry', $r['event'] === 'promoted' && $r['standing']['division'] === 2 && $r['standing']['points'] === 15);
$r = L::apply(['tier' => 6, 'division' => 1, 'points' => 5, 'peakTier' => 6, 'peakDivision' => 1, 'played' => 1, 'wins' => 1, 'losses' => 0, 'streak' => 0, 'shield' => 0], false, 6);
check('legend -> master I at 2569', $r['standing']['tier'] === 5 && $r['standing']['points'] === 2569);
check('catalog thresholds', L::catalog()[3]['promoteAt'] === 1270 && L::catalog()[3]['thresholds'] === [1270, 1500, 1750] && L::present(['tier' => 4, 'division' => 2, 'points' => 0, 'peakTier' => 4, 'played' => 0, 'wins' => 0, 'losses' => 0, 'streak' => 0, 'shield' => 0])['promoteAt'] === 2310);
// Bronz II -> Bronz I chce 150, Bronz I -> Stříbro 220.
$b = ['tier' => 0, 'division' => 2, 'points' => 140, 'peakTier' => 0, 'peakDivision' => 2, 'played' => 1, 'wins' => 1, 'losses' => 0, 'streak' => 0, 'shield' => 0];
$r = L::apply($b, true, 0);
check('bronze II needs 150', $r['event'] === 'promoted' && $r['standing']['division'] === 1 && $r['standing']['points'] === 15);
$b['division'] = 1;
$r = L::apply($b, true, 0);
check('bronze I needs 220', $r['event'] === null && $r['standing']['points'] === 165);

echo "{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
