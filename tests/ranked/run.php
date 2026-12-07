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
$top = ['tier' => 1, 'division' => 1, 'points' => 90, 'peakTier' => 1, 'peakDivision' => 1, 'played' => 10, 'wins' => 6, 'losses' => 4, 'streak' => 0, 'shield' => 0];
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
check('division relegation', $r['event'] === 'relegated' && $r['standing']['tier'] === 2 && $r['standing']['division'] === 3 && $r['standing']['points'] === L::RELEGATED_POINTS);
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
$master = ['tier' => 5, 'division' => 1, 'points' => 95, 'peakTier' => 5, 'peakDivision' => 1, 'played' => 1, 'wins' => 1, 'losses' => 0, 'streak' => 0, 'shield' => 0];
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

echo "{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
