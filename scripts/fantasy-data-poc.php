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

$opts = getopt('', ['tournament:', 'execute', 'entries', 'rounds:']);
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
    $r = isset($opts['entries']) ? $collector->collectEntryList((int) $t['id'], $provider) : $collector->collectMatchResults((int) $t['id'], $provider, null, false, isset($opts['rounds']) ? array_values(array_filter(array_map('trim', explode(',', strtoupper((string) $opts['rounds']))))) : []);
    fwrite(STDOUT, json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    $imp = $f->db->fetch('SELECT model, citations_json, raw_payload FROM pro_data_imports WHERE id = ?', [$r['import_id']]);
    $raw = json_decode((string) ($imp['raw_payload'] ?? 'null'), true) ?? [];
    $cites = json_decode((string) ($imp['citations_json'] ?? '[]'), true) ?? [];
    fwrite(STDOUT, sprintf("Model: %s | položek v odpovědi: %d | stav turnaje podle modelu: %s\nPoznámka modelu: %s\nCitované zdroje (%d):\n  %s\n",
        $imp['model'] ?? '?', count($raw['matches'] ?? $raw['players'] ?? []), $raw['tournament']['status'] ?? ($raw['list_status'] ?? '?'),
        $raw['notes'] ?? '-', count($cites), implode("\n  ", $cites) ?: '-'));
    $after = $f->usage->month();
    fwrite(STDOUT, sprintf("Doba: %.1f s | cena volání: %.4f USD\n", microtime(true) - $started, $after['cost'] - $month['cost']));
} catch (BudgetExceeded $e) {
    fwrite(STDERR, 'Rozpočet: ' . $e->getMessage() . "\n");
    exit(2);
} catch (ProviderUnavailable $e) {
    fwrite(STDERR, 'Poskytovatel nedostupný: ' . $e->getMessage() . "\n");
    exit(3);
}
