<?php

declare(strict_types=1);

/**
 * DARTIQO FANTASY – test datové proveditelnosti přes skutečný orchestrátor (PLACENÉ: OpenAI web search).
 * Každý krok jde stejnou cestou jako CRON (primární zdroje → sekundární fallback, validace, ověření).
 *
 *   php scripts/fantasy-feasibility.php                      všechny kroky
 *   php scripts/fantasy-feasibility.php pc et                jen vybrané kroky
 *   php scripts/fantasy-feasibility.php --json=/cesta.json   výsledek i do souboru
 *
 * Kroky: pc (Players Championship), et (European Tour), major, sets (set play), entries (startovní listina),
 *        rankings (PDC Order of Merit), calendar (kalendář příští sezóny). Rozpočet hlídá UsageMeter.
 */
require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Application;
use App\Fantasy\Fantasy;
use App\Fantasy\Support\Clock;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
Application::create();
$f = new Fantasy(fantasy_db());
$args = array_slice($argv, 1);
$jsonOut = null;
foreach ($args as $i => $a) {
    if (str_starts_with($a, '--json=')) {
        $jsonOut = substr($a, 7);
        unset($args[$i]);
    }
}
$tid = static function (string $name, int $season) use ($f): int {
    $r = $f->db->fetch('SELECT id FROM pro_tournaments WHERE name = ? AND season = ?', [$name, $season]);
    if ($r === null) {
        throw new RuntimeException('Turnaj ' . $name . ' ' . $season . ' není v katalogu.');
    }

    return (int) $r['id'];
};
$season = (int) Clock::now()->format('Y');
$steps = [
    'pc' => ['Players Championship 33 (QF–F)', static fn () => $f->orchestrator()->results($tid('Players Championship 33', $season), null, false, ['QUARTER_FINAL', 'SEMI_FINAL', 'FINAL'])],
    'et' => ['Dutch Darts Championship (QF–F)', static fn () => $f->orchestrator()->results($tid('Dutch Darts Championship', $season), null, false, ['QUARTER_FINAL', 'SEMI_FINAL', 'FINAL'])],
    'major' => ['Grand Slam of Darts (SF–F)', static fn () => $f->orchestrator()->results($tid('Grand Slam of Darts', $season), null, false, ['SEMI_FINAL', 'FINAL'])],
    'sets' => ['World Grand Prix – set play (SF–F)', static fn () => $f->orchestrator()->results($tid('World Grand Prix', $season), null, false, ['SEMI_FINAL', 'FINAL'])],
    'entries' => ['World Darts Championship – startovní listina', static fn () => $f->orchestrator()->entryList($tid('World Darts Championship', $season))],
    'rankings' => ['PDC Order of Merit', static fn () => $f->orchestrator()->rankings('pdc_order_of_merit')],
    'calendar' => ['Kalendář ' . ($season + 1), static fn () => $f->orchestrator()->seasonCalendar($season + 1)],
];
$selected = $args === [] ? array_keys($steps) : array_values(array_intersect(array_keys($steps), $args));
$report = [];
foreach ($selected as $key) {
    [$label, $fn] = $steps[$key];
    $before = $f->usage->today();
    $t0 = microtime(true);
    fwrite(STDOUT, "▶ {$label}\n");
    try {
        $out = $fn();
        $row = ['ok' => true, 'runs' => array_map(static fn (array $r): array => ['scope' => $r['scope'], 'ok' => $r['ok'], 'error' => $r['error'], 'summary' => array_diff_key($r['summary'], ['rejections' => 1, 'finished_ids' => 1])], $out['runs']), 'total' => $out['total']];
    } catch (Throwable $e) {
        $row = ['ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage()];
    }
    $after = $f->usage->today();
    $row += ['step' => $key, 'label' => $label, 'seconds' => round(microtime(true) - $t0, 1), 'cost_usd' => round($after['cost'] - $before['cost'], 4), 'calls' => $after['requests'] - $before['requests'], 'web_searches' => $after['web'] - $before['web']];
    $report[] = $row;
    fwrite(STDOUT, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
}
if ($jsonOut !== null) {
    file_put_contents($jsonOut, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}
fwrite(STDOUT, sprintf("Celkem: %.4f USD, %d volání\n", array_sum(array_column($report, 'cost_usd')), array_sum(array_column($report, 'calls'))));
