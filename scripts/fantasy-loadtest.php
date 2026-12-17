<?php

declare(strict_types=1);

/**
 * Zátěžový test DARTIQO FANTASY (fáze 8).
 *
 *   php scripts/fantasy-loadtest.php [--clubs=2000] [--rounds=3] [--workers=8] [--seed=1]
 *
 * Běží v oddělené DB <fantasy DB>_sim (před během ji vyprázdní) se syntetickým modelem výsledků – smyšlená data,
 * jen pro měření. Všechny kluby jdou přes skutečné služby (TeamService, GameweekEngine). Měří:
 *   - rozhodnutí manažera (náhled + potvrzení sestavy), otevření, uzávěrku a uzavření kola (body, odměny, ceny, žebříčky),
 *   - v posledním kole souběžnou vlnu požadavků z --workers procesů (změna kapitána + čtení sestavy a žebříčku),
 *   - čtení stránky žebříčku a sestavy po sezóně,
 * a na konci ověří invarianty: účetní kniha sedí, hotovost nikdy záporná, odměna nejvýš jednou na klub a kolo,
 * body sestavy jednou na kolo.
 */

$root = dirname(__DIR__);
require $root . '/bootstrap.php';

use App\Core\Application;
use App\Fantasy\Fantasy;
use App\Fantasy\Simulation\ManagerStrategy;
use App\Fantasy\Simulation\SeasonSimulator;
use App\Fantasy\Simulation\SimulationCommunity;
use App\Fantasy\Simulation\SimulationDatabase;
use App\Fantasy\Simulation\SyntheticDataset;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;

$opt = getopt('', ['clubs:', 'rounds:', 'workers:', 'seed:', 'worker:']);
$sourceConfig = require $root . '/config/fantasy.php';
// Pracovní proces dědí prostředí rodiče (FANTASY_DB_DATABASE už je *_sim)
$simDb = getenv('FANTASY_SIM_DB_DATABASE') ?: (str_ends_with((string) $sourceConfig['database'], '_sim') ? (string) $sourceConfig['database'] : $sourceConfig['database'] . '_sim');
if (!str_ends_with($simDb, '_sim')) {
    fwrite(STDERR, "Zátěžový test běží jen v DB *_sim (bezpečnostní pojistka).\n");
    exit(1);
}
putenv('FANTASY_DB_DATABASE=' . $simDb);
putenv('OPENAI_API_KEY');
Application::create();

/** @param list<float> $ms @return array{n: int, avg_ms: float, p50_ms: float, p95_ms: float, max_ms: float} */
function lt_stats(array $ms): array
{
    sort($ms);
    $n = count($ms);
    $q = static fn (float $p): float => $n === 0 ? 0.0 : $ms[min($n - 1, (int) floor($p * ($n - 1)))];

    return ['n' => $n, 'avg_ms' => $n ? round(array_sum($ms) / $n, 1) : 0.0, 'p50_ms' => round($q(0.5), 1), 'p95_ms' => round($q(0.95), 1), 'max_ms' => round($n ? max($ms) : 0.0, 1)];
}

// ── Pracovní proces souběžné vlny ──
if (isset($opt['worker'])) {
    $task = json_decode((string) base64_decode((string) $opt['worker'], true), true);
    Clock::freeze((string) $task['clock']);
    $f = new Fantasy(fantasy_db(), new SimulationCommunity());
    $f->db->pdo();
    $wait = (float) $task['start_at'] - microtime(true);
    if ($wait > 0) {
        usleep((int) ($wait * 1_000_000));
    }
    $write = $read = [];
    $errors = [];
    foreach ($task['clubs'] as $i => $c) {
        try {
            $t0 = microtime(true);
            $cs = $f->db->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ?', [(int) $c['cs']]);
            $view = $f->teams->view($cs);
            $cap = $vice = null;
            foreach ($view['players'] as $p) {
                $p['is_captain'] ? $cap = (int) $p['player_id'] : null;
                $p['is_vice_captain'] ? $vice = (int) $p['player_id'] : null;
            }
            $f->leaderboards->page((int) $task['season_id'], 'SEASON', '', 1, 50, (int) $c['cs']);
            $read[] = (microtime(true) - $t0) * 1000;
            if ($cap === null || $vice === null) {
                continue;
            }
            $t0 = microtime(true);
            // Stejný požadavek dvakrát (opakované odeslání z aplikace) – druhý vrátí uložený výsledek
            $key = 'lt-' . $task['worker'] . '-' . $i . '-' . $c['cs'];
            $f->teams->confirm($cs, ['captain' => $vice, 'vice_captain' => $cap], $key, (int) $c['user']);
            $f->teams->confirm($cs, ['captain' => $vice, 'vice_captain' => $cap], $key, (int) $c['user']);
            $write[] = (microtime(true) - $t0) * 1000;
        } catch (FantasyException $e) {
            $errors[$e->errorCode] = ($errors[$e->errorCode] ?? 0) + 1;
        } catch (Throwable $e) {
            $errors[get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 120)] = ($errors[get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 120)] ?? 0) + 1;
        }
    }
    echo json_encode(['write' => $write, 'read' => $read, 'errors' => $errors]);
    exit(0);
}

$clubs = max(9, (int) ($opt['clubs'] ?? 2000));
$rounds = max(2, min(10, (int) ($opt['rounds'] ?? 3)));
$workers = max(1, min(32, (int) ($opt['workers'] ?? 8)));
$seed = (int) ($opt['seed'] ?? 1);
$db = fantasy_db();
SimulationDatabase::reset($db, $root, (string) app()->config('database')['database']);
$f = new Fantasy($db, new SimulationCommunity());
$strategies = [ManagerStrategy::BALANCED, ManagerStrategy::FORM, ManagerStrategy::VALUE, ManagerStrategy::RANDOM, ManagerStrategy::CONSERVATIVE];
$sim = new SeasonSimulator($f, $db, static fn (string $m) => fwrite(STDERR, $m . "\n"));
$wave = null;
$sim->beforeLock(function (array $gw, array $managers) use (&$wave, $rounds, $workers, $root): void {
    if ((int) $gw['sequence'] !== $rounds) {
        return;
    }
    // Souběžná vlna: kluby rozdělené mezi procesy, všechny začnou ve stejný okamžik
    $list = array_values(array_filter(array_map(static fn (array $m): ?array => $m['club_season'] === null ? null : ['cs' => (int) $m['club_season']['id'], 'user' => (int) $m['user']], $managers)));
    $chunks = array_chunk($list, (int) ceil(count($list) / $workers));
    $start = microtime(true) + 2.0;
    $procs = [];
    foreach ($chunks as $w => $chunk) {
        $task = ['worker' => $w, 'clubs' => $chunk, 'clock' => Clock::nowSql(), 'start_at' => $start, 'season_id' => (int) $gw['season_id']];
        $proc = proc_open([PHP_BINARY, __FILE__, '--worker=' . base64_encode((string) json_encode($task))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
        $procs[] = [$proc, $pipes];
    }
    $write = $read = [];
    $errors = [];
    foreach ($procs as [$proc, $pipes]) {
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        $r = json_decode((string) $out, true);
        if (!is_array($r)) {
            $errors['WORKER_FAILED: ' . mb_substr(trim($out . ' ' . $err), 0, 200)] = 1;
            continue;
        }
        array_push($write, ...$r['write']);
        array_push($read, ...$r['read']);
        foreach ($r['errors'] as $k => $n) {
            $errors[$k] = ($errors[$k] ?? 0) + $n;
        }
    }
    $wall = max(0.001, microtime(true) - $start);
    $wave = ['processes' => count($chunks), 'clubs' => count($list), 'seconds' => round($wall, 2),
        'throughput_per_s' => round((count($write) * 2 + count($read)) / max(0.001, $wall), 1),
        'confirm_twice' => lt_stats($write), 'read_view_leaderboard' => lt_stats($read), 'errors' => $errors];
});

$started = microtime(true);
$run = $sim->run(new SyntheticDataset($seed, 128, $rounds), [
    'seed' => $seed, 'strategies' => $strategies, 'managers_per_strategy' => (int) ceil($clubs / count($strategies)),
]);
$season = (int) $run['season_id'];

// Čtení po sezóně
$pageMs = $viewMs = [];
$cs = array_values(array_filter(array_column($run['managers'], 'club_season_id')));
for ($i = 0; $i < 50; $i++) {
    $id = $cs[($i * 37) % count($cs)];
    $t0 = microtime(true);
    $f->leaderboards->page($season, 'SEASON', '', 1 + ($i % 20), 50, $id);
    $pageMs[] = (microtime(true) - $t0) * 1000;
    $t0 = microtime(true);
    $f->teams->view($db->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ?', [$id]));
    $viewMs[] = (microtime(true) - $t0) * 1000;
}
$t0 = microtime(true);
$f->leaderboards->rebuild($season);
$rebuildMs = (microtime(true) - $t0) * 1000;

// Invarianty
$broken = 0;
foreach ($cs as $id) {
    $broken += $f->ledger->verify((int) $id) ? 0 : 1;
}
$inv = [
    'ledger_mismatch' => $broken,
    'negative_balance' => (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_wallet_transactions WHERE balance_after < 0')['c'],
    'negative_cash' => (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_club_seasons WHERE cash < 0')['c'],
    'duplicate_rewards' => (int) $db->fetch("SELECT COUNT(*) c FROM (SELECT club_season_id, reference_id FROM fantasy_wallet_transactions WHERE kind = 'REWARD' GROUP BY club_season_id, reference_id HAVING COUNT(*) > 1) x")['c'],
    'duplicate_lineup_points' => (int) $db->fetch('SELECT COUNT(*) c FROM (SELECT club_season_id, gameweek_id FROM fantasy_club_gameweek_points GROUP BY club_season_id, gameweek_id HAVING COUNT(*) > 1) x')['c'],
    'duplicate_starting_capital' => (int) $db->fetch("SELECT COUNT(*) c FROM (SELECT club_season_id FROM fantasy_wallet_transactions WHERE kind = 'STARTING_CAPITAL' GROUP BY club_season_id HAVING COUNT(*) > 1) x")['c'],
];
$timing = array_map(static fn (array $t): array => ['n' => $t['n'], 'avg_ms' => round($t['total_ms'] / max(1, $t['n']), 1), 'max_ms' => round($t['max_ms'], 1)], $run['timings']);
$result = [
    'data' => 'SYNTETICKÝ model – smyšlená data jen pro měření',
    'clubs' => count($cs), 'rounds' => $rounds, 'seconds' => round(microtime(true) - $started, 1),
    'timings' => $timing,
    'concurrent_wave' => $wave,
    'after_season' => ['leaderboard_page' => lt_stats($pageMs), 'team_view' => lt_stats($viewMs), 'leaderboard_rebuild_ms' => round($rebuildMs, 1),
        'leaderboard_rows' => (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_leaderboards WHERE season_id = ?', [$season])['c']],
    'invariants' => $inv,
    'counters' => $run['counters'],
];
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
$failed = array_sum($inv) > 0 || ($wave['errors'] ?? []) !== [];
fwrite(STDERR, $failed ? "✗ Invarianty nebo souběžná vlna selhaly.\n" : "✓ Invarianty v pořádku.\n");
exit($failed ? 1 : 0);
