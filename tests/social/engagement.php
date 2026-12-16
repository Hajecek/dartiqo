<?php

declare(strict_types=1);

/**
 * Dartiqo Social: Daily Duel, Dart Streak, reakce a efekty zpráv.
 *   php tests/social/engagement.php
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


use App\Social\Messages\Duels\DuelChallenges;
use App\Social\Messages\MessageReactions;
use App\Social\Messages\Streaks\PairStreaks;

function uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/** @param list<mixed> $params */
function scalar(App\Core\Database $db, string $sql, array $params = []): mixed
{
    return $db->query($sql, $params)->fetchColumn();
}

$S = new MessageService(new MessageRepository($social), new SocialPeople($main));
$a = $user('enga');
$b = $user('engb');
$c = $user('engc');
$stranger = $user('engx');
$friends($a, $b);
$friends($a, $c);

$cards = $S->cards();
$duels = $cards->duels();
$streaks = $cards->streaks();
$now = microtime(true);
$duels->setClock(function () use (&$now): float {
    return $now;
});
$pushes = [];
$duels->setPush(function (int $from, int $to, string $conv, string $text) use (&$pushes): void {
    $pushes[] = ['duel', $from, $to, $text];
});
$streaks->setPush(function (int $to, int $conv, string $uuid, string $text) use (&$pushes): void {
    $pushes[] = ['streak', $to, $conv, $text];
});
$t20 = [['s' => 20, 'm' => 3], ['s' => 20, 'm' => 3], ['s' => 20, 'm' => 3]];
$mixed = [['s' => 20, 'm' => 3], ['s' => 1, 'm' => 1], ['s' => 5, 'm' => 1]];

// --- Daily Duel: karta, idempotence, pravidla ---------------------------------------------------
$sent = $S->send($a, $pid('engb'), 'duel-1', '', null, 'daily_duel', ['challenge' => 't20']);
$card = $sent['message']['attachment']['duel'] ?? null;
$conv = $sent['conversation']['id'];
check('duel: card open', $sent['message']['kind'] === 'daily_duel' && $card['status'] === 'open' && $card['role'] === 'challenger');
check('duel: challenge info', $card['challenge']['key'] === 't20' && $card['challenge']['maxDarts'] === 30);
check('duel: challenger actions', $card['actions'] === ['play', 'cancel']);
check('duel: fallback body', $sent['message']['body'] === '🎯 Daily Duel: T20 z 30');
check('duel: replay same duel', $S->send($a, $pid('engb'), 'duel-1', '', null, 'daily_duel', ['challenge' => 't20'])['message']['attachment']['duel']['duelId'] === $card['duelId']);
check('duel: one open per pair', throwsWith(fn () => $S->send($b, $pid('enga'), 'duel-2', '', null, 'daily_duel', []), 'rozehraný'));
check('duel: no orphan after refusal', (int) $social->query('SELECT COUNT(*) FROM social_duels')->fetchColumn() === 1);
check('duel: non-friend refused', throwsWith(fn () => $S->send($stranger, $pid('enga'), 'duel-3', '', null, 'daily_duel', []), 'kamarádovi'));
check('duel: unknown challenge refused', throwsWith(fn () => $S->send($a, $pid('engc'), 'duel-4', '', null, 'daily_duel', ['challenge' => 'x999']), 'Neznámá'));
check('duel: result kind server-only', throwsWith(fn () => $S->send($a, $pid('engb'), 'duel-5', '', null, 'duel_result', []), 'jen server'));
$daily = $S->send($a, $pid('engc'), 'duel-6', '', null, 'daily_duel', []);
check('duel: default is challenge of the day', $daily['message']['attachment']['duel']['challenge']['key'] === DuelChallenges::ofDay((int) $now));
$uuid = $card['duelId'];
$forB = array_column($S->messages($b, $conv, null, null)['messages'], null, 'id')[$sent['message']['id']]['attachment']['duel'];
check('duel: opponent can play or decline', $forB['actions'] === ['play', 'decline'] && $forB['role'] === 'opponent');
check('duel: stranger cannot see', throws(fn () => $duels->play($stranger, $uuid), SocialNotFound::class));

// --- Hra: náhozy validuje a počítá server ------------------------------------------------------
check('duel: visit before play refused', throwsWith(fn () => $duels->addVisit($a, $uuid, 0, $t20), 'Nejdřív'));
$duels->play($a, $uuid);
check('duel: play pushes opponent', in_array(['duel', $a, $b], array_map(static fn ($p) => array_slice($p, 0, 3), $pushes), true));
check('duel: too fast refused', throwsWith(fn () => $duels->addVisit($a, $uuid, 0, $t20), 'rychle'));
$now += 10;
$duels->addVisit($a, $uuid, 0, $t20);
check('duel: replay same visit no-op', $duels->addVisit($a, $uuid, 0, $t20)['status'] === 'open');
check('duel: conflicting visit refused', throwsWith(fn () => $duels->addVisit($a, $uuid, 0, $mixed), 'jinak'));
check('duel: gap refused', throwsWith(fn () => $duels->addVisit($a, $uuid, 5, $t20), 'Chybí'));
check('duel: bad dart refused', throws(fn () => $duels->addVisit($a, $uuid, 1, [['s' => 25, 'm' => 3], ['s' => 1, 'm' => 1], ['s' => 1, 'm' => 1]])));
check('duel: short visit refused', throws(fn () => $duels->addVisit($a, $uuid, 1, [['s' => 20, 'm' => 3]])));
$play = $S->duelPlay($a, $duels->repo()->byUuid($uuid));
check('duel: server state after 1 visit', $play['attempt']['state']['darts'] === 3 && $play['attempt']['state']['value'] === 3 && !$play['attempt']['finished']);
check('duel: continue action', $play['duel']['actions'] === ['continue', 'cancel']);
check('duel: challenger cannot decline', throwsWith(fn () => $duels->decline($a, $uuid), 'vyzvaný'));
for ($i = 1; $i < 10; $i++) {
    $now += 10;
    $duels->addVisit($a, $uuid, $i, $t20);
}
$aDone = $S->duelPlay($a, $duels->repo()->byUuid($uuid));
check('duel: A finished 30/30', $aDone['attempt']['finished'] && $aDone['attempt']['state']['value'] === 30 && $aDone['duel']['me']['display'] !== null);
check('duel: dart after finish refused', throwsWith(fn () => $duels->addVisit($a, $uuid, 10, $t20), 'dohranou'));
check('duel: finish pushes opponent', str_contains(end($pushes)[3], 'Teď ty'));
// Soupeř nevidí skóre, dokud sám nedohraje.
$forB = $S->duelPayload($b, $duels->repo()->byUuid($uuid));
check('duel: opponent value hidden', $forB['them']['progress'] === 'finished' && $forB['them']['hidden'] === true && $forB['them']['value'] === null);
$duels->play($b, $uuid);
check('duel: cancel refused once opponent plays', throwsWith(fn () => $duels->cancel($a, $uuid), 'hraje'));
check('duel: decline refused once playing', throwsWith(fn () => $duels->decline($b, $uuid), 'Rozehraný'));
for ($i = 0; $i < 10; $i++) {
    $now += 10;
    $duels->addVisit($b, $uuid, $i, $mixed);
}
$done = $duels->repo()->byUuid($uuid);
check('duel: completed when both finished', $done['status'] === 'completed' && (int) $done['winner_id'] === $a && $done['open_key'] === null);
$forA = $S->duelPayload($a, $done);
check('duel: winner me, values revealed', $forA['winner'] === 'me' && $forA['them']['value'] === 10 && $forA['actions'] === ['rematch', 'share']);
check('duel: winner them for B', $S->duelPayload($b, $done)['winner'] === 'them');
$resultMsg = $social->fetch('SELECT * FROM social_messages WHERE id = ?', [(int) $done['result_message_id']]);
check('duel: system result message', $resultMsg !== null && $resultMsg['kind'] === 'duel_result' && (int) $resultMsg['author_id'] === 0);
$page = array_column($S->messages($b, $conv, null, null)['messages'], null, 'id');
$res = $page[$resultMsg['uuid']] ?? null;
check('duel: result card and fallback', $res !== null && $res['system'] && $res['attachment']['duel']['winner'] === 'them' && str_starts_with((string) $res['body'], '🏆 Daily Duel – T20 z 30: Enga 30'));
check('duel: verified effect on result', ($res['effect'] ?? null) === ['key' => 'game_shot', 'verified' => true]);
check('duel: results pushed to both', count(array_filter($pushes, static fn ($p) => $p[0] === 'duel' && (str_contains($p[3], 'Vyhrál') || str_contains($p[3], 'prohrán')))) === 2);
check('duel: counts for streak', (int) scalar($social, 'SELECT COUNT(*) FROM social_pair_activity WHERE source = ?', ['duel']) === 1);

// Odveta a sdílení do feedu.
$rematch = $S->send($b, $pid('enga'), 'duel-r1', '', null, 'daily_duel', ['challenge' => 't20', 'rematch_of' => $uuid]);
check('duel: rematch open', $rematch['message']['attachment']['duel']['status'] === 'open');
check('duel: rematch of other pair refused', throwsWith(fn () => $S->send($a, $pid('engc'), 'duel-r2', '', null, 'daily_duel', ['rematch_of' => $uuid]), 'stejné dvojice'));
$r2 = $rematch['message']['attachment']['duel']['duelId'];
check('duel: opponent declines', $duels->decline($a, $r2)['status'] === 'declined');
$feed = new App\Social\SocialService(new App\Social\SocialRepository($social), new SocialPeople($main), new App\Social\SocialPhotoStorage());
$feed->setClientKinds(['duel']);
$post = $feed->create($a, uuid(), ['kind' => 'duel', 'duel' => $uuid, 'body' => 'GG'], null);
check('feed: duel post built by server', ($post['duel']['winner'] ?? null) === 'author' && $post['duel']['author']['value'] === 30 && $post['duel']['opponent']['value'] === 10);
check('feed: unfinished duel refused', throwsWith(fn () => $feed->create($a, uuid(), ['kind' => 'duel', 'duel' => $r2], null), 'dohraný'));
check('feed: stranger cannot share', throwsWith(fn () => $feed->create($stranger, uuid(), ['kind' => 'duel', 'duel' => $uuid], null), 'nemůžeš'));
$feed->setClientKinds(null);
check('feed: old app gets placeholder', ($feed->show($a, $post['id'])['kind'] ?? '') !== 'duel');

// Termín: kdo dohrál, vyhrává; nikdo = propadl.
$ac = $daily['message']['attachment']['duel']['duelId'];
$duels->play($a, $ac);
$key = DuelChallenges::ofDay((int) $now);
$max = DuelChallenges::info($key)['maxDarts'];
$visitsDone = 0;
for ($i = 0; $i < 30 && $duels->repo()->attempt((int) $duels->repo()->byUuid($ac)['id'], $a)['status'] !== 'finished'; $i++) {
    $now += 10;
    $v = match ($key) {
        'x501' => [['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1]],
        default => [['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1]],
    };
    $duels->addVisit($a, $ac, $i, $v);
}
$now += 86400;
check('duel: play after expiry refused', throws(fn () => $duels->play($c, $ac)));
$duels->sweep();
$walk = $duels->repo()->byUuid($ac);
check('duel: walkover win at expiry', $walk['status'] === 'completed' && (int) $walk['winner_id'] === $a && $S->duelPayload($c, $walk)['walkover'] === true);
check('duel: walkover not counted to streak', (int) scalar($social, 'SELECT COUNT(*) FROM social_pair_activity WHERE ref = ?', [$ac]) === 0);
$cancel = $S->send($a, $pid('engc'), 'duel-7', '', null, 'daily_duel', ['challenge' => 'bull'])['message']['attachment']['duel']['duelId'];
check('duel: cancel by challenger', $duels->cancel($a, $cancel)['status'] === 'cancelled');
$exp = $S->send($a, $pid('engc'), 'duel-8', '', null, 'daily_duel', ['challenge' => 'bull'])['message']['attachment']['duel']['duelId'];
$now += 86401;
$duels->sweep();
check('duel: nobody played → expired', $duels->repo()->byUuid($exp)['status'] === 'expired');

// Pravidla výzev.
$st = DuelChallenges::state('nine_darts', 1, [$t20, $t20, $t20]);
check('rules: 9 darts 540', $st['finished'] && $st['value'] === 540);
$st = DuelChallenges::state('x501', 1, [$t20, $t20, [['s' => 20, 'm' => 3], ['s' => 19, 'm' => 3], ['s' => 12, 'm' => 2]]]);
check('rules: 501 nine-darter', $st['finished'] && $st['darts'] === 9);
check('rules: compare', DuelChallenges::compare(['rank' => 5], ['rank' => 3]) > 0);

// --- Dart Streak -------------------------------------------------------------------------------
$convAB = (int) scalar($social, 'SELECT id FROM social_conversations WHERE uuid = ?', [$conv]);
$social->query('DELETE FROM social_pair_activity WHERE conversation_id = ?', [$convAB]);
$social->query('DELETE FROM social_streaks WHERE conversation_id = ?', [$convAB]);
$pushes = [];
$day = static fn (int $daysAgo): int => (int) strtotime('today 12:00 Europe/Prague') - $daysAgo * 86400;
$streaks->record($convAB, 'test', 'd2', $day(2));
$streaks->record($convAB, 'test', 'd1', $day(1));
$streaks->record($convAB, 'test', 'd1', $day(1));
check('streak: duplicate activity ignored', (int) scalar($social, 'SELECT COUNT(*) FROM social_pair_activity WHERE conversation_id = ?', [$convAB]) === 2);
$sum = $streaks->summary($convAB);
check('streak: 2 days, at risk today', $sum['current'] === 2 && $sum['today'] === false && $sum['atRisk'] === true && $sum['next'] === 3);
$streaks->record($convAB, 'test', 'd0', $day(0));
$sum = $streaks->summary($convAB);
check('streak: 3 days today', $sum['current'] === 3 && $sum['today'] === true && $sum['longest'] === 3);
$milestone = $social->fetch("SELECT * FROM social_messages WHERE conversation_id = ? AND kind = 'system_event' ORDER BY id DESC LIMIT 1", [$convAB]);
check('streak: milestone system message', $milestone !== null && str_contains((string) $milestone['attachment'], 'streak_milestone') && str_contains((string) $milestone['attachment'], '"days":3'));
check('streak: milestone pushed to both', count(array_filter($pushes, static fn ($p) => $p[0] === 'streak')) === 2);
$streaks->record($convAB, 'test', 'd0b', $day(0));
check('streak: milestone celebrated once', (int) scalar($social, "SELECT COUNT(*) FROM social_messages WHERE conversation_id = ? AND kind = 'system_event'", [$convAB]) === 1);
$details = $streaks->details($convAB);
check('streak: history 28 days', count($details['history']) === 28 && end($details['history'])['count'] === 2);
check('streak: milestones list', $details['milestones'][0]['days'] === 3 && $details['milestones'][0]['reached'] === true && $details['milestones'][1]['reached'] === false);
check('streak: in conversation payload', $S->messages($a, $conv, null, null)['conversation']['streak']['current'] === 3);
// Přerušení.
$social->query('DELETE FROM social_pair_activity WHERE conversation_id = ?', [$convAB]);
$streaks->record($convAB, 'test', 'old', $day(5));
check('streak: broken streak shows 0, keeps longest', $streaks->summary($convAB)['current'] === 0 && $streaks->summary($convAB)['longest'] >= 3);
check('streak: runs helper', PairStreaks::runs(['2026-01-05', '2026-01-04', '2026-01-02', '2026-01-01', '2025-12-31']) === [2, '2026-01-04', 3]);
// Vypnutá upozornění.
$S->setStreakNotifications($b, $conv, false);
check('streak: notifications flag', $S->messages($b, $conv, null, null)['conversation']['streakNotifications'] === false && $S->messages($a, $conv, null, null)['conversation']['streakNotifications'] === true);
check('streak: hub details', ($S->hub($a, $conv)['streak']['current'] ?? null) === 0 && array_key_exists('activeDuels', $S->hub($a, $conv)));

// --- Reakce a efekty ----------------------------------------------------------------------------
$msg = $S->send($b, $pid('enga'), 'react-1', 'Hoď 180!')['message'];
$r = $S->react($a, $msg['id'], '180');
check('react: dart reaction', $r['reactions'] === [['key' => '180', 'count' => 1, 'mine' => true]]);
check('react: other sees not mine', array_column($S->messages($b, $conv, null, null)['messages'], null, 'id')[$msg['id']]['reactions'] === [['key' => '180', 'count' => 1, 'mine' => false]]);
$r = $S->react($b, $msg['id'], '❤️');
check('react: two reactions', count($r['reactions']) === 2);
$r = $S->react($a, $msg['id'], 'bullseye');
check('react: replace own reaction', in_array(['key' => 'bullseye', 'count' => 1, 'mine' => true], $r['reactions'], true) && !in_array('180', array_column($r['reactions'], 'key'), true));
check('react: unknown refused', throwsWith(fn () => $S->react($a, $msg['id'], 'pivo'), 'neznáme'));
check('react: stranger refused', throws(fn () => $S->react($stranger, $msg['id'], '180'), SocialNotFound::class));
$r = $S->react($a, $msg['id'], null);
check('react: remove', $r['reactions'] === [['key' => '❤️', 'count' => 1, 'mine' => false]]);
check('react: labels', MessageReactions::label('nine_darter') === '🎯 9 Darter' && MessageReactions::valid('unlucky') && !MessageReactions::valid('x'));
$fx = $S->send($a, $pid('engb'), 'fx-1', 'Maximum!', null, 'text', ['effect' => '180'])['message'];
check('effect: chosen effect unverified', $fx['effect'] === ['key' => '180', 'verified' => false]);
check('effect: unknown effect refused', throwsWith(fn () => $S->send($a, $pid('engb'), 'fx-2', 'x', null, 'text', ['effect' => 'fireworks']), 'efekt'));
check('effect: plain message none', $msg['effect'] === null);
check('effect: replay keeps effect', $S->send($a, $pid('engb'), 'fx-1', 'Maximum!', null, 'text', ['effect' => '180'])['message']['effect']['key'] === '180');
check('effect: verified from match', MessageReactions::effect(['kind' => 'match_result'], ['battle' => ['result' => ['forfeit' => false, 'challenger' => ['bestLegDarts' => 9], 'opponent' => []]]]) === ['key' => 'nine_darter', 'verified' => true]);
check('effect: 180 in match', MessageReactions::effect(['kind' => 'match_result'], ['battle' => ['result' => ['challenger' => ['scores180' => 2, 'bestLegDarts' => 15]]]]) === ['key' => '180', 'verified' => true]);
check('effect: forfeit no effect', MessageReactions::effect(['kind' => 'match_result'], ['battle' => ['result' => ['forfeit' => true]]]) === null);

App\Social\SocialPush::clearPending();
echo $failed === 0 ? "{$passed} ok, 0 chyb\n" : "{$passed} ok, {$failed} chyb\n";
exit($failed === 0 ? 0 : 1);
