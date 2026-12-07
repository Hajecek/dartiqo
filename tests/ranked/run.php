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

// Výhra proti stejné lize dá 25 bodů, třetí výhra v řadě bonus.
$r = L::apply($s, true, 0);
check('win same tier +25', $r['delta'] === 25 && $r['standing']['points'] === 25 && $r['standing']['streak'] === 1);
$r = L::apply($r['standing'], true, 0);
check('second win no bonus', $r['delta'] === 25);
$r = L::apply($r['standing'], true, 0);
check('third win +5 bonus', $r['delta'] === 30 && $r['standing']['points'] === 80);

// Postup přenese přebytek a dá ochranu.
$r = L::apply($r['standing'], true, 0);
check('promotion', $r['event'] === 'promoted' && $r['standing']['tier'] === 1 && $r['standing']['points'] === 10);
check('promotion shield', $r['standing']['shield'] === L::SHIELD_MATCHES && $r['standing']['peakTier'] === 1);

// Pod nulou s ochranou se nesestupuje.
$r = L::apply($r['standing'], false, 1);
check('shield saves relegation', $r['event'] === 'shielded' && $r['standing']['tier'] === 1 && $r['standing']['points'] === 0);
check('streak flips to loss', $r['standing']['streak'] === -1);

// Bez ochrany pod nulou sestup na 70 bodů.
$down = ['tier' => 2, 'points' => 5, 'peakTier' => 2, 'played' => 10, 'wins' => 5, 'losses' => 5, 'streak' => -2, 'shield' => 0];
$r = L::apply($down, false, 2);
check('relegation', $r['event'] === 'relegated' && $r['standing']['tier'] === 1 && $r['standing']['points'] === L::RELEGATED_POINTS);
check('peak kept', $r['standing']['peakTier'] === 2);

// Bronz nesestupuje a ztrácí polovinu.
$r = L::apply(L::fresh(), false, 0);
check('bronze loss halved, floor 0', $r['delta'] === -10 && $r['standing']['points'] === 0 && $r['event'] === null);

// Silnější soupeř dá víc, slabší míň.
check('upset win', L::winPoints(1, 3, 0) === 35);
check('easy win floor', L::winPoints(5, 0, 0) === 10);
check('loss to stronger', L::lossPoints(2, 4) === 12);
check('loss to weaker', L::lossPoints(3, 1) === 28);

// Legenda nemá strop.
$legend = ['tier' => 6, 'points' => 95, 'peakTier' => 6, 'played' => 1, 'wins' => 1, 'losses' => 0, 'streak' => 0, 'shield' => 0];
$r = L::apply($legend, true, 6);
check('legend uncapped', $r['standing']['tier'] === 6 && $r['standing']['points'] === 120 && $r['event'] === null);

check('catalog has 7 leagues', count(L::catalog()) === 7 && L::catalog()[6]['promoteAt'] === null);

echo "{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
