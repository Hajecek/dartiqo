<?php

declare(strict_types=1);

/**
 * DARTIQO FANTASY – přepočet oficiálních zdrojů po změně nastavení official_hosts.
 * Neplacené: pracuje jen s uloženými citacemi, nic nevolá.
 *
 *   php scripts/fantasy-reverify.php
 */

use App\Core\Application;
use App\Fantasy\Fantasy;

require dirname(__DIR__) . '/bootstrap.php';

Application::create();
$f = new Fantasy(fantasy_db());
$r = $f->collector()->reassessOfficialSources();
fwrite(STDOUT, sprintf("Citace přehodnoceny: %d | VERIFIED → PROVISIONAL: %d | nově VERIFIED: %d\n", $r['observations_changed'], $r['downgraded'], $r['verified']));
