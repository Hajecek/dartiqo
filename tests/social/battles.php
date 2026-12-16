<?php

declare(strict_types=1);

/**
 * Dartiqo Social: Smart Message Cards – Dart Battle, výsledek, Head to Head, checkout, statistiky.
 *   php tests/social/battles.php
 *
 * Používá stejné testovací DB jako run.php (SOCIAL_*_TEST_DB), znovu je založí; nespouštět souběžně.
 */

$root = dirname(__DIR__, 2);
require $root . '/bootstrap.php';

use App\Career\Support\CareerMigrator;
use App\Core\Application;
use App\Social\Messages\MessageRepository;
use App\Social\Messages\MessageService;
use App\Social\SocialNotFound;
use App\Social\SocialPeople;

$mainTest = getenv('SOCIAL_MAIN_TEST_DB') ?: 'dartiqo_social_main_test';
$socialTest = getenv('SOCIAL_TEST_DB_DATABASE') ?: 'dartiqo_social_test';
$careerTest = getenv('SOCIAL_CAREER_TEST_DB') ?: 'dartiqo_social_career_test';
foreach ([$mainTest, $socialTest, $careerTest] as $name) {
    if (!str_ends_with($name, '_test')) {
        fwrite(STDERR, "Testovací DB se musí jmenovat *_test (bezpečnostní pojistka).\n");
        exit(1);
    }
}

$failed = 0;
$passed = 0;
function check(string $name, bool $condition): void
{
    global $failed, $passed;
    if ($condition) {
        $passed++;
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL: {$name}\n");
}

/** Vyhodí callback výjimku, jejíž text obsahuje $needle? @param callable(): mixed $fn */
function throwsWith(callable $fn, string $needle): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return str_contains($e->getMessage(), $needle);
    }

    return false;
}

/** @param callable(): mixed $fn */
function throws(callable $fn, string $class = InvalidArgumentException::class): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $class;
    }

    return false;
}

// Hlavní testovací DB ze schématu (bez CREATE DATABASE / USE dartiqo).
$cfg = require $root . '/config/database.php';
$server = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4", $cfg['username'], $cfg['password']);
$server->exec("DROP DATABASE IF EXISTS `{$mainTest}`");
$server->exec("CREATE DATABASE `{$mainTest}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$server->exec("USE `{$mainTest}`");
$server->exec((string) preg_replace('/^\s*(CREATE DATABASE|USE)\b[^;]*;/mi', '', (string) file_get_contents($root . '/database/schema.sql')));
putenv('DB_DATABASE=' . $mainTest);
putenv('SOCIAL_DB_DATABASE=' . $socialTest);
putenv('CAREER_DB_DATABASE=' . $careerTest);
// Účet dartiqo_career nemá práva na testovací DB; jde to přes účet hlavní DB.
putenv('CAREER_DB_USERNAME=' . $cfg['username']);
putenv('CAREER_DB_PASSWORD=' . $cfg['password']);
$server->exec("CREATE DATABASE IF NOT EXISTS `{$careerTest}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
Application::create();
$main = db();
$social = social_db();
check('main test db', (string) $main->pdo()->query('SELECT DATABASE()')->fetchColumn() === $mainTest);
check('social test db', (string) $social->pdo()->query('SELECT DATABASE()')->fetchColumn() === $socialTest);
foreach ($social->fetchAll('SHOW TABLES') as $row) {
    $social->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
    $social->pdo()->exec('DROP TABLE `' . array_values($row)[0] . '`');
    $social->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');
}
(new CareerMigrator($social, $socialTest, $mainTest, $root . '/database/social/migrations', 'social_schema_migrations'))->migrate();

// Safety Shield: náhradní klasifikátor, volné limity (konkrétní limity se testují zvlášť s vlastní instancí).
require_once $root . '/tests/safety/FakeModeration.php';
$safetySettings = new App\Safety\SafetySettings($social);
foreach (['rate_messages_per_minute' => 100000, 'rate_message_requests_per_day' => 100000, 'reports_per_day' => 100000, 'report_min_account_age_hours' => 0] as $key => $value) {
    $safetySettings->set($key, $value, null);
}
App\Safety\SafetyShield::setInstance(new App\Safety\SafetyShield($social, $main, $safetySettings, new Tests\Safety\FakeModeration()));

$user = static function (string $name, string $visibility = 'public') use ($main): int {
    return $main->insert('users', [
        'public_id' => str_pad($name, 24, '0'),
        'username' => $name,
        'email' => $name . '@test.invalid',
        'password_hash' => 'x',
        'first_name' => ucfirst($name),
        'last_name' => 'Test',
        'visibility' => $visibility,
    ]);
};
$friends = static function (int $a, int $b) use ($main): void {
    $main->insert('friendships', ['user_low' => min($a, $b), 'user_high' => max($a, $b), 'requester_id' => $a, 'status' => 'accepted']);
};
$follows = static function (int $follower, int $followee) use ($social): void {
    $social->insert('social_follows', ['follower_id' => $follower, 'followee_id' => $followee]);
};
$pid = static fn (string $name): string => str_pad($name, 24, '0');


use App\Repositories\OnlineMatchRepository;
use App\Services\OnlineX01;
use App\Social\Messages\Battles\BattleService;
use App\Social\Messages\CheckoutSolver;

function uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

$S = new MessageService(new MessageRepository($social), new SocialPeople($main));
$a = $user('bata');
$b = $user('batb');
$c = $user('batc');
$friends($a, $b);
$friends($a, $c);
$stranger = $user('batx');
$userRow = static fn (int $id): array => $main->fetch('SELECT * FROM users WHERE id = ?', [$id]);

// Výzva: karta, zástupný text, idempotence.
$rules = ['startingScore' => 40, 'outRule' => 'double', 'legsToWin' => 1, 'setsToWin' => 1, 'format' => 'firstTo'];
$sent = $S->send($a, $pid('batb'), 'bat-1', 'Dáš to?', null, 'dart_challenge', ['rules' => json_encode($rules)]);
$card = $sent['message']['attachment']['battle'] ?? null;
check('battle: card pending', $sent['message']['kind'] === 'dart_challenge' && $card['status'] === 'pending' && $card['role'] === 'challenger');
check('battle: challenger can cancel only', $card['actions'] === ['cancel']);
check('battle: title and players', $card['title'] === '40 · First to 1 leg' && $card['opponent']['publicId'] === $pid('batb'));
check('battle: fallback body for old apps', str_starts_with($sent['message']['body'], '⚔️ Dart Battle: 40 · First to 1 leg') && $sent['message']['caption'] === 'Dáš to?');
check('battle: replay same battle', $S->send($a, $pid('batb'), 'bat-1', 'Dáš to?', null, 'dart_challenge', ['rules' => $rules])['message']['attachment']['battle']['battleId'] === $card['battleId']);
check('battle: one battle row', (int) $social->query('SELECT COUNT(*) FROM social_battles')->fetchColumn() === 1);
check('battle: second open challenge refused', throwsWith(fn () => $S->send($b, $pid('bata'), 'bat-2', '', null, 'dart_challenge', ['rules' => $rules]), 'otevřenou výzvu'));
check('battle: failed send leaves no orphan', (int) $social->query('SELECT COUNT(*) FROM social_battles')->fetchColumn() === 1);
check('battle: non-friend refused', throwsWith(fn () => $S->send($stranger, $pid('bata'), 'bat-3', '', null, 'dart_challenge', ['rules' => $rules]), 'kamaráda'));
check('battle: bad rules refused', throws(fn () => $S->send($a, $pid('batc'), 'bat-4', '', null, 'dart_challenge', ['rules' => ['startingScore' => 1]])));
check('battle: server-only kind refused', throwsWith(fn () => $S->send($a, $pid('batb'), 'bat-5', '', null, 'match_result', []), 'jen server'));
check('battle: schedule too soon refused', throwsWith(fn () => $S->send($a, $pid('batc'), 'bat-6', '', null, 'dart_challenge', ['rules' => $rules, 'scheduled_at' => gmdate('c', time() + 60)]), '5 minut'));

$battles = $S->cards()->battles();
$uuid = $card['battleId'];
$conv = $sent['conversation']['id'];
$forB = array_column($S->messages($b, $conv, null, null)['messages'], null, 'id')[$sent['message']['id']]['attachment']['battle'];
check('battle: opponent sees accept/decline', $forB['actions'] === ['accept', 'decline'] && $forB['role'] === 'opponent');
check('battle: challenger cannot accept', throwsWith(fn () => $battles->accept($a, $uuid), 'vyzvaný'));
check('battle: stranger cannot see', throws(fn () => $battles->accept($stranger, $uuid), SocialNotFound::class));
$token = $S->messages($a, $conv, null, null)['changedSince'];
usleep(5000);
$battles->accept($b, $uuid);
$changed = array_column($S->messages($a, $conv, $sent['message']['cursor'], null, $token)['changed'], null, 'id');
check('battle: accept reaches challenger via changed_since', ($changed[$sent['message']['id']]['attachment']['battle']['status'] ?? null) === 'accepted');
check('battle: accept twice refused', throws(fn () => $battles->accept($b, $uuid)));

// Start: lobby s pravidly výzvy, soupeř vstoupí, zápas se odehraje na serveru.
$started = $battles->start($a, $uuid);
check('battle: start creates lobby', $started['battle']['status'] === 'in_progress' && strlen((string) $started['battle']['match_public_id']) === 24
    && ($started['match']['rules']['startingScore'] ?? null) === 40);
check('battle: host opens, other joins', $S->battlePayload($a, $started['battle'])['actions'] === ['open'] && $S->battlePayload($b, $started['battle'])['actions'] === ['join']);
check('battle: second start returns same lobby', $battles->start($b, $uuid)['battle']['match_public_id'] === $started['battle']['match_public_id']);
$matchId = (string) $started['battle']['match_public_id'];
$online = new OnlineMatchRepository($main);
check('battle: opponent in lobby', count($online->show($b, $matchId)['players'] ?? []) === 2);
$online->ready($a, $matchId, true);
$online->ready($b, $matchId, true);
$live = $online->start($userRow($a), $matchId);
$seq = (int) $main->fetch('SELECT seq FROM matches WHERE public_id = ?', [$matchId])['seq'];
$online->throwDart($userRow($a), $matchId, OnlineX01::dart(['seq' => $seq, 'dartId' => uuid(), 'dart' => ['segment' => 20, 'multiplier' => 2]]));
$done = $social->fetch('SELECT * FROM social_battles WHERE uuid = ?', [$uuid]);
check('battle: completed by server result', $done['status'] === 'completed' && (int) $done['winner_id'] === $a && $done['open_key'] === null);
$resultMsg = $social->fetch('SELECT * FROM social_messages WHERE id = ?', [(int) $done['result_message_id']]);
check('battle: system result message', $resultMsg !== null && $resultMsg['kind'] === 'match_result' && (int) $resultMsg['author_id'] === 0);
check('battle: finished match counts to pair streak', $social->query("SELECT COUNT(*) FROM social_pair_activity WHERE source = 'match' AND ref = ?", [$matchId])->fetchColumn() == 1);
check('battle: result has verified game shot effect', (array_column($S->messages($a, $conv, null, null)['messages'], null, 'id')[$resultMsg['uuid']]['effect'] ?? null) === ['key' => 'game_shot', 'verified' => true]);
$page = array_column($S->messages($b, $conv, null, null)['messages'], null, 'id');
$res = $page[$resultMsg['uuid']] ?? null;
check('battle: result card for opponent', $res !== null && $res['system'] === true && $res['mine'] === false
    && $res['attachment']['battle']['result']['winner'] === 'challenger'
    && $res['attachment']['battle']['result']['challenger']['legs'] === 1
    && $res['attachment']['battle']['actions'] === ['rematch']);
check('battle: result recorded once', (int) $social->query("SELECT COUNT(*) FROM social_messages WHERE kind = 'match_result'")->fetchColumn() === 1);
$battles->recordMatch($matchId);
check('battle: recordMatch idempotent', (int) $social->query("SELECT COUNT(*) FROM social_messages WHERE kind = 'match_result'")->fetchColumn() === 1);

// Head to Head ze skutečného zápasu.
$h2h = $S->hub($a, $conv);
check('h2h: one match, my win', $h2h['headToHead']['total'] === 1 && $h2h['headToHead']['me']['wins'] === 1 && $h2h['headToHead']['them']['wins'] === 0);
check('h2h: stats from log', $h2h['headToHead']['me']['bestCheckout'] === 40 && $h2h['headToHead']['me']['average'] === 120.0 && $h2h['headToHead']['me']['bestLegDarts'] === 1);
check('h2h: streak', $h2h['headToHead']['streak'] === ['holder' => 'me', 'length' => 1]);
check('h2h: mirrored for other', $S->hub($b, $conv)['headToHead']['streak']['holder'] === 'them');
check('hub: recent battle, no active', count($h2h['recentBattles']) === 1 && $h2h['activeBattles'] === [] && $h2h['friends'] === true);
check('hub: stranger refused', throws(fn () => $S->hub($stranger, $conv), SocialNotFound::class));
check('h2h: history paging', $S->headToHead($a, $conv, 20)['history'] === []);

// Odveta: nová výzva se stejnými pravidly, opponent = soupeř.
$re = $S->send($b, $pid('bata'), 'bat-re', '', null, 'dart_challenge', ['rules' => $rules, 'rematch_of' => $uuid]);
check('rematch: new pending battle', $re['message']['attachment']['battle']['status'] === 'pending' && $re['message']['attachment']['battle']['role'] === 'challenger');
$reUuid = $re['message']['attachment']['battle']['battleId'];
$battles->decline($a, $reUuid);
check('decline: declined, pair free again', $social->fetch('SELECT status, open_key FROM social_battles WHERE uuid = ?', [$reUuid]) === ['status' => 'declined', 'open_key' => null]);

// Plánovaný zápas: přijetí → scheduled, start až 15 min předem, expirace úklidem.
$sch = $S->send($a, $pid('batb'), 'bat-sch', '', null, 'dart_challenge', ['rules' => $rules, 'scheduled_at' => gmdate('c', time() + 3600)]);
$schUuid = $sch['message']['attachment']['battle']['battleId'];
$battles->accept($b, $schUuid);
check('schedule: accepted is scheduled', $social->fetch('SELECT status FROM social_battles WHERE uuid = ?', [$schUuid])['status'] === 'scheduled');
check('schedule: early start refused', throwsWith(fn () => $battles->start($a, $schUuid), '15 minut'));
$sw = $battles->sweep(time() + 3600 - 600);
check('schedule: reminder once', $sw['reminded'] === 1 && $battles->sweep(time() + 3600 - 600)['reminded'] === 0);
$battles->sweep(time() + 3600 + 7300);
check('schedule: overdue expires', $social->fetch('SELECT status FROM social_battles WHERE uuid = ?', [$schUuid])['status'] === 'expired');

// Zrušení a zaniklá lobby.
$cx = $S->send($a, $pid('batc'), 'bat-c', '', null, 'dart_challenge', ['rules' => $rules]);
$cxUuid = $cx['message']['attachment']['battle']['battleId'];
check('cancel: opponent cannot cancel pending', throws(fn () => $battles->cancel($c, $cxUuid)));
$battles->accept($c, $cxUuid);
$st = $battles->start($c, $cxUuid);
$main->query("UPDATE matches SET status = 'abandoned', code = NULL WHERE public_id = ?", [$st['battle']['match_public_id']]);
$back = $battles->refresh($social->fetch('SELECT * FROM social_battles WHERE uuid = ?', [$cxUuid]));
check('refresh: dead lobby back to accepted', $back['status'] === 'accepted' && $back['match_public_id'] === null);
$battles->cancel($c, $cxUuid);
check('cancel: accepted cancelled by opponent', $social->fetch('SELECT status FROM social_battles WHERE uuid = ?', [$cxUuid])['status'] === 'cancelled');

// Asistent checkoutu a statistiky.
$co = $S->send($a, $pid('batb'), 'bat-co', '@Dartiqo checkout 121');
check('checkout: command becomes card', $co['message']['kind'] === 'checkout' && $co['message']['attachment']['checkout']['score'] === 121
    && count($co['message']['attachment']['checkout']['routes']) === 2 && str_starts_with($co['message']['body'], '🎯 Checkout 121: '));
check('checkout: routes add up', array_sum(array_column($co['message']['attachment']['checkout']['routes'][0]['darts'], 'score')) === 121);
check('checkout: bogey number has setup', CheckoutSolver::solve(169)['routes'] === [] && CheckoutSolver::solve(169)['setup']['leave'] === 109);
check('checkout: every finish 2-170 valid', (function (): bool {
    foreach (range(2, 170) as $n) {
        foreach (CheckoutSolver::solve($n)['routes'] as $route) {
            $last = end($route['darts']);
            if (array_sum(array_column($route['darts'], 'score')) !== $n || $last['multiplier'] !== 2 || count($route['darts']) > 3) {
                return false;
            }
        }
        if (CheckoutSolver::solve($n)['routes'] === [] && !in_array($n, [159, 162, 163, 165, 166, 168, 169], true)) {
            return false;
        }
    }
    return true;
})());
check('checkout: out of range refused', throws(fn () => $S->send($a, $pid('batb'), 'bat-co2', '', null, 'checkout', ['score' => 171])));
check('checkout: plain text untouched', $S->send($a, $pid('batb'), 'bat-co3', '@dartiqo checkout please')['message']['kind'] === 'text');
$stats = $S->send($a, $pid('batb'), 'bat-st', '', null, 'player_statistics', ['period' => '30d']);
check('stats: computed by server', $stats['message']['attachment']['statistics']['stats']['matches'] === 1
    && $stats['message']['attachment']['statistics']['stats']['wins'] === 1
    && $stats['message']['attachment']['statistics']['player']['publicId'] === $pid('bata'));
check('stats: client numbers ignored', $S->send($a, $pid('batb'), 'bat-st2', '', null, 'player_statistics', ['period' => '30d', 'stats' => ['average' => 180]])['message']['attachment']['statistics']['stats']['average'] == 120);
check('stats: bad period refused', throws(fn () => $S->send($a, $pid('batb'), 'bat-st3', '', null, 'player_statistics', ['period' => 'forever'])));

App\Social\SocialPush::clearPending();
echo $failed === 0 ? "{$passed} ok, 0 chyb\n" : "{$passed} ok, {$failed} chyb\n";
exit($failed === 0 ? 0 : 1);
