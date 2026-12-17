<?php

declare(strict_types=1);

use App\Core\Application;
use App\Fantasy\Data\BudgetExceeded;
use App\Fantasy\Data\ProviderUnavailable;
use App\Fantasy\Fantasy;

/**
 * FÁZE 0 – datový proof of concept (OpenAI Responses API + Web Search → validátor → pro_* tabulky).
 *
 *   php scripts/fantasy-data-poc.php --tournament=2026:players_championship_34            jen ukáže, co by se dělo (zdarma)
 *   php scripts/fantasy-data-poc.php --tournament=2026:players_championship_34 --execute  PLACENÉ volání OpenAI
 *   … --entries                                                                            startovní listina místo výsledků
 *
 * Výsledky se uloží nejvýš jako PROVISIONAL. Vše se započte do rozpočtu (fantasy_api_usage, výchozí 25 USD/měsíc).
 */
require dirname(__DIR__) . '/bootstrap.php';

$opts = getopt('', ['tournament:', 'execute', 'entries']);
$code = (string) ($opts['tournament'] ?? '');
if ($code === '') {
    fwrite(STDERR, "Použití: php scripts/fantasy-data-poc.php --tournament=<external_code> [--entries] [--execute]\n");
    exit(1);
}
Application::create();
$f = new Fantasy(fantasy_db());
$t = fantasy_db()->fetch('SELECT * FROM pro_tournaments WHERE external_code = ?', [$code]);
if ($t === null) {
    fwrite(STDERR, "Turnaj {$code} neexistuje (nejdřív php scripts/fantasy-import.php).\n");
    exit(1);
}
$month = $f->usage->month();
fwrite(STDOUT, sprintf("Turnaj: %s (%s – %s, %s)\nModel: %s | web search domény: %s\nSpotřeba tento měsíc: %.4f USD z %.2f USD\n",
    $t['name'], $t['start_date'] ?? '?', $t['end_date'] ?? '?', $t['status'], $f->settings->string('openai_model'),
    implode(', ', $f->settings->list('allowed_domains')), $month['cost'], $f->settings->float('monthly_budget_usd')));
if (!isset($opts['execute'])) {
    fwrite(STDOUT, "Suchý běh: nic se nevolá. Přidej --execute pro skutečné (placené) volání.\n");
    exit(0);
}
try {
    $provider = $f->openAiProvider();
    $collector = $f->collector();
    $started = microtime(true);
    $r = isset($opts['entries']) ? $collector->collectEntryList((int) $t['id'], $provider) : $collector->collectMatchResults((int) $t['id'], $provider);
    fwrite(STDOUT, json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    $after = $f->usage->month();
    fwrite(STDOUT, sprintf("Doba: %.1f s | cena volání: %.4f USD\n", microtime(true) - $started, $after['cost'] - $month['cost']));
} catch (BudgetExceeded $e) {
    fwrite(STDERR, 'Rozpočet: ' . $e->getMessage() . "\n");
    exit(2);
} catch (ProviderUnavailable $e) {
    fwrite(STDERR, 'Poskytovatel nedostupný: ' . $e->getMessage() . "\n");
    exit(3);
}
