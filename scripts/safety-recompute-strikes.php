<?php

declare(strict_types=1);

use App\Core\Application;
use App\Safety\SafetyShield;

/**
 * Přepočítá platnost aktivních prohřešků podle strike_expiry_steps (např. po nasazení
 * odstupňované platnosti) a hned nechá vypršet ty, které už platit nemají.
 *
 *   php scripts/safety-recompute-strikes.php
 */
require dirname(__DIR__) . '/bootstrap.php';

Application::create();
$strikes = SafetyShield::instance()->strikes();
$changed = $strikes->recomputeExpiry();
$expired = $strikes->expire();
fwrite(STDOUT, "Přepočítáno: {$changed}, vypršelo strikes: {$expired['strikes']}, sankcí: {$expired['restrictions']}\n");
