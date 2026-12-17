<?php

declare(strict_types=1);

/**
 * DARTIQO FANTASY – automatický datový engine (CRON). Na serveru stačí jeden řádek crontabu:
 *
 *   * /5 * * * * php /cesta/k/dartiqo/scripts/fantasy-cron.php tick >> /var/log/dartiqo-fantasy.log 2>&1
 *
 *   tick           zařadí úlohy, jejichž interval uplynul (Administrace › Fantasy › Plán úloh), a zpracuje dávku fronty
 *   run [N]        zpracuje nejvýš N úloh z fronty (výchozí 5)
 *   job ID         spustí jednu konkrétní úlohu
 *   enqueue TYP    zařadí úlohu ručně: enqueue sync_season_calendar season=2027 | enqueue sync_entry_lists tournament_id=12
 *
 * Placené volání OpenAI hlídá rozpočet (denní/měsíční limit, throttling); po vyčerpání se úlohy přeskočí a admin dostane upozornění.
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
$cmd = $argv[1] ?? 'tick';
$db = $f->db;
$runId = $db->insert('fantasy_cron_runs', ['process' => 'fantasy-cron ' . $cmd]);
$finish = static function (string $status, int $items, string $message) use ($db, $runId): void {
    $db->query('UPDATE fantasy_cron_runs SET status = ?, items = ?, message = ?, finished_at = ? WHERE id = ?', [$status, $items, mb_substr($message, 0, 500), Clock::now()->format('Y-m-d H:i:s'), $runId]);
};
// Jen jeden běh najednou (zámek s expirací pro případ pádu)
$owner = (gethostname() ?: 'cron') . ':' . getmypid();
$db->query('DELETE FROM fantasy_locks WHERE lock_name = ? AND expires_at < ?', ['fantasy-cron', Clock::now()->format('Y-m-d H:i:s')]);
$locked = $db->query('INSERT IGNORE INTO fantasy_locks (lock_name, owner, expires_at) VALUES (?, ?, ?)', ['fantasy-cron', $owner, Clock::now()->modify('+30 minutes')->format('Y-m-d H:i:s')])->rowCount() === 1;
if (!$locked && $cmd !== 'enqueue') {
    $finish('SKIPPED', 0, 'Běží jiná instance.');
    fwrite(STDOUT, "Běží jiná instance, končím.\n");
    exit(0);
}
try {
    $out = match ($cmd) {
        'tick' => ['tick' => $f->scheduler()->tick(), 'run' => $f->runner()->run(5)],
        'run' => $f->runner()->run(max(1, (int) ($argv[2] ?? 5))),
        'job' => ['status' => $f->runner()->runNow((int) ($argv[2] ?? 0))],
        'enqueue' => (static function () use ($f, $argv): array {
            $payload = [];
            foreach (array_slice($argv, 3) as $kv) {
                [$k, $v] = array_pad(explode('=', $kv, 2), 2, '');
                $payload[$k] = ctype_digit($v) ? (int) $v : $v;
            }
            $scope = isset($payload['tournament_id']) ? 't:' . $payload['tournament_id'] : (isset($payload['season']) ? 's:' . $payload['season'] : 'manual');

            return $f->queue->enqueue((string) ($argv[2] ?? ''), $scope, $payload, 3);
        })(),
        default => throw new InvalidArgumentException('Neznámý příkaz ' . $cmd . ' (tick | run [N] | job ID | enqueue TYP k=v…)'),
    };
    $items = (int) ($out['run']['processed'] ?? $out['processed'] ?? 0);
    $finish('OK', $items, json_encode($out, JSON_UNESCAPED_UNICODE) ?: '');
    fwrite(STDOUT, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
} catch (Throwable $e) {
    $finish('FAILED', 0, $e->getMessage());
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
} finally {
    if ($locked) {
        $db->query('DELETE FROM fantasy_locks WHERE lock_name = ? AND owner = ?', ['fantasy-cron', $owner]);
    }
}
