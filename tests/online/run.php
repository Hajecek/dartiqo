<?php

declare(strict_types=1);

/**
 * Výpadek spojení v online zápase, bez databáze.
 *   php tests/online/run.php
 */

require dirname(__DIR__, 2) . '/app/Services/OnlinePresence.php';

use App\Services\OnlinePresence as P;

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

$now = 1_000_000;

// Soupeř je tu, nebo má ještě čas.
check('opponent present', P::verdict($now, $now - 1, $now - 2) === 'ok');
check('opponent within grace', P::verdict($now, $now - 1, $now - P::GRACE_SECONDS) === 'ok');

// Soupeř je pryč déle než limit a hráč tu celou dobu byl: soupeř prohrál.
check('opponent dropped out', P::verdict($now, $now - 1, $now - P::GRACE_SECONDS - 1) === 'forfeit');

// Pryč byli oba: nikdo neprohraje, soupeř dostane nový limit.
check('both away', P::verdict($now, $now - 300, $now - 300) === 'refresh');
check('viewer back after long gap', P::verdict($now, $now - 60, $now - 200) === 'refresh');

// Stav pro obrazovku soupeře.
$fresh = P::status($now, $now - 1);
check('fresh connected', $fresh['connected'] === true && $fresh['graceLeft'] === P::GRACE_SECONDS - 1);
$away = P::status($now, $now - 30);
check('away disconnected', $away['connected'] === false && $away['graceLeft'] === P::GRACE_SECONDS - 30);
$gone = P::status($now, $now - 500);
check('grace never negative', $gone['graceLeft'] === 0);
check('future seen is connected', P::status($now, $now + 5)['connected'] === true);

echo "{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
