<?php

declare(strict_types=1);

use App\Core\Application;
use App\Fantasy\Fantasy;
use App\Fantasy\Tactical\TacticalMarket;

/**
 * Snímek skutečných hráčů (ceny, fotky, pořadí, dovednosti, poslední zápasy) pro ukázkový režim iOS aplikace (jen DEBUG build):
 *   php scripts/fantasy-export-demo.php cesta/FantasyDemoPros.swift
 * Pořadí je záměrné: nejdřív tři nejlepší z každé kategorie (ukázka s nimi skládá tým), potom ostatní podle žebříčku.
 */
require dirname(__DIR__) . '/bootstrap.php';
Application::create();
$target = $argv[1] ?? throw new InvalidArgumentException('Chybí cesta k souboru.');
$f = new Fantasy(fantasy_db());
$season = (int) (fantasy_db()->fetch('SELECT id FROM fantasy_seasons ORDER BY id DESC LIMIT 1')['id'] ?? 0);
$market = new TacticalMarket(fantasy_db());
$all = [];
for ($page = 1; $page < 20; $page++) {
    $r = $market->search($season, ['sort' => 'rank', 'per_page' => 200, 'page' => $page]);
    array_push($all, ...$r['players']);
    if (count($all) >= $r['total']) {
        break;
    }
}
$first = [];
foreach (['SUPERSTAR', 'ELITE', 'CHALLENGER', 'CONTENDER', 'UNDERDOG'] as $c) {
    array_push($first, ...array_slice(array_values(array_filter($all, static fn (array $p): bool => $p['category'] === $c)), 0, 3));
}
$ids = array_column($first, 'player_id');
$rows = [...$first, ...array_values(array_filter($all, static fn (array $p): bool => !in_array($p['player_id'], $ids, true)))];
$clean = static fn (array $a): array => array_filter($a, static fn (mixed $v): bool => $v !== null && $v !== []);
$lines = [];
foreach ($rows as $i => $p) {
    $t = $p['tactical'];
    $matches = array_map(static fn (array $m): array => $clean(['tournament' => $m['tournament'], 'round' => $m['round'], 'opponent' => $m['opponent'], 'won' => $m['won'], 'score' => $m['score'], 'date' => $m['date'], 'average' => $m['average']]),
        array_slice($market->schedule((int) $p['player_id'])['matches'], 0, 5));
    $lines[] = json_encode($clean(['id' => 101 + $i, 'name' => $p['name'], 'country' => $p['country'], 'category' => $p['category'], 'price' => $p['price']['amount'], 'rank' => $p['world_rank'], 'photo' => $p['photo'],
        'skills' => (object) $clean($t['skills']), 'fit' => (object) $clean(array_map(static fn (array $x): ?int => $x['fit'], $t['positions'])), 'best' => $t['best_position'], 'form' => $t['form'] === null ? null : (float) $t['form'],
        'sample' => (int) $t['sample_matches'], 'badges' => $t['badges']]) + ['matches' => $matches, 'badges' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}
file_put_contents($target, "#if DEBUG\n/// Vygenerováno na serveru skriptem scripts/fantasy-export-demo.php, neupravovat ručně. Stav k " . gmdate('j. n. Y') . ".\n"
    . "/// Skuteční hráči: pořadí PDC Order of Merit, výsledky a průměry z Wikipedie (CC BY-SA 4.0), fotky Wikimedia Commons (autor a licence u každé).\n"
    . "enum FantasyDemoPros {\n    static let json = #\"\"\"\n[\n" . implode(",\n", $lines) . "\n]\n\"\"\"#\n}\n#endif\n");
fwrite(STDOUT, count($rows) . " hráčů → $target\n");
