<?php

declare(strict_types=1);

/**
 * Pomocný proces pro testy souběhu (tests/fantasy/security.php): provede jednu operaci proti testovací DB
 * ve stejný okamžik jako ostatní procesy a vypíše JSON {ok, code, message}. Sám se nespouští.
 *   php tests/fantasy/worker.php <base64 JSON úlohy>
 */

$root = dirname(__DIR__, 2);
require $root . '/bootstrap.php';
$testDb = getenv('FANTASY_TEST_DB_DATABASE') ?: 'dartiqo_fantasy_test';
if (!str_ends_with($testDb, '_test')) {
    fwrite(STDOUT, json_encode(['ok' => false, 'code' => 'NOT_TEST_DB']));
    exit(1);
}
putenv('FANTASY_DB_DATABASE=' . $testDb);
putenv('OPENAI_API_KEY');

use App\Core\Application;
use App\Fantasy\Fantasy;
use App\Fantasy\Simulation\SimulationCommunity;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;

Application::create();
$task = json_decode((string) base64_decode($argv[1] ?? '', true), true);
if (!is_array($task)) {
    fwrite(STDOUT, json_encode(['ok' => false, 'code' => 'BAD_TASK']));
    exit(1);
}
Clock::freeze((string) $task['clock']);
$f = new Fantasy(fantasy_db(), new SimulationCommunity());
$f->db->pdo();
// Bariéra: všechny procesy začnou ve stejný okamžik
$wait = (float) $task['start_at'] - microtime(true);
if ($wait > 0) {
    usleep((int) ($wait * 1_000_000));
}
try {
    $result = match ($task['op']) {
        'confirm' => $f->teams->confirm(
            $f->db->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ?', [(int) $task['club_season_id']]),
            (array) $task['input'], (string) $task['key'], (int) $task['user_id']
        ),
        'settle' => $f->gameweeks()->settle((int) $task['gameweek_id']),
        'chip' => $f->teams->activateChip($f->db->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ?', [(int) $task['club_season_id']]), (array) $task['input'], (int) $task['user_id']),
        'join' => $f->clubs->joinSeason((int) $task['club_id'], $f->seasons->find((int) $task['season_id'])),
        default => throw new InvalidArgumentException('Neznámá operace'),
    };
    fwrite(STDOUT, json_encode(['ok' => true, 'code' => null]));
} catch (FantasyException $e) {
    fwrite(STDOUT, json_encode(['ok' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()]));
} catch (Throwable $e) {
    fwrite(STDOUT, json_encode(['ok' => false, 'code' => get_class($e), 'message' => $e->getMessage()]));
}
