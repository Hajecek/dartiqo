<?php

declare(strict_types=1);

/**
 * DARTIQO FANTASY – přepočet ověření po změně official_hosts, feed skupin v registru zdrojů nebo verze otisku.
 * Neplacené: pracuje jen s uloženými citacemi a surovými daty, nic nevolá.
 *
 *   php scripts/fantasy-reverify.php
 */

use App\Core\Application;
use App\Fantasy\Fantasy;

require dirname(__DIR__) . '/bootstrap.php';

Application::create();
$f = new Fantasy(fantasy_db());
$r = $f->collector()->reassessOfficialSources();
fwrite(STDOUT, sprintf("Pozorování přehodnocena: %d | otisky zápasů přepočteny: %d | VERIFIED → PROVISIONAL: %d | nově VERIFIED: %d\n", $r['observations_changed'], $r['rehashed'], $r['downgraded'], $r['verified']));
