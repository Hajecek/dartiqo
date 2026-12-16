<?php

declare(strict_types=1);

/**
 * Dartiqo Social: Watch Together (sdílený zápas, tipy) a vysvětlení checkoutu.
 *   php tests/social/watch.php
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

use App\Social\Messages\CheckoutCoach;

$S = new MessageService(new MessageRepository($social), new SocialPeople($main));
$a = $user('wta');
$b = $user('wtb');
$c = $user('wtc');
$x = $user('wtx');
$friends($a, $b);
$friends($a, $c);
$friends($b, $c);
$userRow = static fn (int $id): array => $main->fetch('SELECT * FROM users WHERE id = ?', [$id]);
$W = $S->cards()->watch();

// Online zápas a vs b (lobby).
$online = new OnlineMatchRepository($main);
$rules = ['startingScore' => 40, 'outRule' => 'double', 'legsToWin' => 1, 'setsToWin' => 1, 'format' => 'firstTo'];
$m = $online->create($userRow($a), OnlineX01::lobby($rules + ['kind' => 'classic', 'visibility' => 'private']));
$publicId = (string) $m['id'];
$online->invite($userRow($a), $publicId, $b, true);
$inv = (int) $main->fetch('SELECT i.id FROM online_invites i JOIN matches m ON m.id = i.match_id WHERE m.public_id = ? AND i.invitee_id = ?', [$publicId, $b])['id'];
$online->acceptInvite($userRow($b), $inv);

$sources = array_column($W->sources($a), null, 'source');
check('sources: dartiqo has my lobby', $sources['dartiqo']['available'] === true && in_array($publicId, array_column($sources['dartiqo']['matches'], 'ref'), true));
check('sources: pro not connected, no fake data', $sources['pro']['available'] === false && $sources['pro']['matches'] === []);
check('sources: stranger sees nothing', array_column($W->sources($x), null, 'source')['dartiqo']['matches'] === []);

check('share: pro refused', throwsWith(fn () => $S->send($a, $pid('wtb'), 'w-0', '', null, 'watch_match', ['source' => 'pro', 'ref' => 'abc']), 'nejsou napojená'));
check('share: not my match refused', throwsWith(fn () => $S->send($c, $pid('wta'), 'w-0', '', null, 'watch_match', ['source' => 'dartiqo', 'ref' => $publicId]), 'nehraješ'));
check('share: bad ref refused', throws(fn () => $S->send($a, $pid('wtb'), 'w-0', '', null, 'watch_match', ['source' => 'dartiqo', 'ref' => 'x'])));
check('share: failed send leaves no share', (int) $social->query('SELECT COUNT(*) FROM social_watch_shares')->fetchColumn() === 0);

$sent = $S->send($a, $pid('wtc'), 'w-1', '', null, 'watch_match', ['source' => 'dartiqo', 'ref' => $publicId]);
$card = $sent['message']['attachment']['watch'] ?? null;
check('share: card', $card !== null && $card['status'] === 'scheduled' && $card['match']['home']['player']['publicId'] === $pid('wta')
    && $card['match']['away']['player']['publicId'] === $pid('wtb') && $card['match']['tournament'] === 'Dartiqo Online');
check('share: fallback text', str_contains($sent['message']['body'], 'Sledujme spolu') && str_contains($sent['message']['body'], ' vs '));
check('share: can vote, realtime', $card['canVote'] === true && $card['refreshSeconds'] === 5 && $card['votes']['total'] === 0);
$wid = $card['watchId'];
$conv = $sent['conversation']['id'];

check('vote: bad pick', throws(fn () => $W->vote($c, $wid, 'draw')));
check('vote: stranger cannot', throws(fn () => $W->vote($x, $wid, 'home'), SocialNotFound::class));
check('vote: player in match but not in chat cannot', throws(fn () => $W->vote($b, $wid, 'home'), SocialNotFound::class));
$token = $S->messages($a, $conv, null, null)['changedSince'];
usleep(5000);
$v = $W->vote($c, $wid, 'away');
check('vote: counted', $v['votes'] === ['home' => 0, 'away' => 1, 'total' => 1] && $v['myVote'] === 'away');
$v = $W->vote($c, $wid, 'home');
check('vote: change, one per user', $v['votes'] === ['home' => 1, 'away' => 0, 'total' => 1]);
$W->vote($a, $wid, 'away');
$changed = array_column($S->messages($a, $conv, null, null, $token)['changed'], null, 'id');
check('vote: card refresh via changed_since', ($changed[$sent['message']['id']]['attachment']['watch']['votes']['total'] ?? null) === 2);

// Zápas se odehraje na serveru: karta se uzavře s vítězem.
$online->ready($a, $publicId, true);
$online->ready($b, $publicId, true);
$online->start($userRow($a), $publicId);
check('live: status live', $W->show($c, $wid)['status'] === 'live');
$seq = (int) $main->fetch('SELECT seq FROM matches WHERE public_id = ?', [$publicId])['seq'];
$online->throwDart($userRow($a), $publicId, OnlineX01::dart(['seq' => $seq, 'dartId' => uuid(), 'dart' => ['segment' => 20, 'multiplier' => 2]]));
$share = $social->fetch('SELECT * FROM social_watch_shares WHERE uuid = ?', [$wid]);
check('finish: closed by hook', $share['status'] === 'finished' && $share['winner'] === 'home');
$view = $W->show($c, $wid);
check('finish: c guessed right', $view['myVoteCorrect'] === true && $view['canVote'] === false && $view['refreshSeconds'] === null);
check('finish: a guessed wrong', $W->show($a, $wid)['myVoteCorrect'] === false);
check('finish: no votes after end', throwsWith(fn () => $W->vote($c, $wid, 'away'), 'do konce'));
check('finish: finished match cannot be shared', throwsWith(fn () => $S->send($a, $pid('wtc'), 'w-2', '', null, 'watch_match', ['source' => 'dartiqo', 'ref' => $publicId]), 'neskončil'));

// Živý přenos lokálního zápasu ve skupině.
$livePid = str_repeat('ab', 12);
$main->insert('matches', [
    'public_id' => $livePid, 'user_id' => $a, 'client_id' => 'local-1', 'kind' => 'local', 'status' => 'live', 'seq' => 3, 'mode' => 'x01',
    'title' => '501', 'player_count' => 2, 'has_bot' => 0, 'is_solo' => 0, 'result' => 'none', 'darts_thrown' => 9, 'play_seconds' => 60,
    'started_at' => gmdate('Y-m-d H:i:s', time() - 120), 'updated_at' => gmdate('Y-m-d H:i:s'),
    'log' => json_encode(['board' => ['title' => '501 • Double out', 'winner' => null, 'legsToWin' => 3, 'setsToWin' => 1,
        'players' => [['name' => 'Wta', 'score' => '341', 'legs' => 1, 'sets' => 0, 'average' => 53.3, 'darts' => 9, 'photo' => 'data:x'],
                      ['name' => 'Soused', 'score' => '401', 'legs' => 0, 'sets' => 0, 'average' => 33.3, 'darts' => 9]]]]),
]);
$group = $S->groups()->create($a, 'Sledujeme', [$pid('wtb'), $pid('wtc')], 'wg-1');
$gs = $S->sendToGroup($a, (string) $group['uuid'], 'w-3', '', null, 'watch_match', ['source' => 'dartiqo', 'ref' => $livePid]);
$gw = $gs['message']['attachment']['watch'];
check('local: live board', $gw['status'] === 'live' && $gw['match']['home']['score'] === 341 && $gw['match']['away']['name'] === 'Soused'
    && $gw['match']['home']['photo'] === null && $gw['match']['stats'][0]['label'] === 'Průměr');
check('local: group member votes', $W->vote($b, $gw['watchId'], 'away')['votes']['away'] === 1);
$main->query("UPDATE matches SET updated_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE public_id = ?", [$livePid]);
check('local: stale broadcast unavailable, votes closed', $W->show($c, $gw['watchId'])['status'] === 'unavailable' && $W->show($c, $gw['watchId'])['canVote'] === false);

// Checkout: deterministické rady, AI jen se zapnutým serverem (tady náhradní model) a z cache.
$tips = CheckoutCoach::tips(121, [['label' => 'T20', 'score' => 60, 'segment' => 20, 'multiplier' => 3], ['label' => 'T11', 'score' => 33, 'segment' => 11, 'multiplier' => 3], ['label' => 'D14', 'score' => 28, 'segment' => 14, 'multiplier' => 2]]);
check('coach: single miss leave', str_contains($tips[1], 'zbude 101'));
$coach = new CheckoutCoach($social);
$rulesOnly = $coach->explain($a, 121);
check('coach: rules without AI', $rulesOnly['source'] === 'rules' && $rulesOnly['route'] !== [] && $rulesOnly['tips'] !== []);
check('coach: no checkout', throwsWith(fn () => $coach->explain($a, 169), 'nedá'));
$calls = 0;
$coach->setCaller(function (string $model, string $prompt) use (&$calls): string {
    $calls++;

    return 'Začni T20, pak dorovnej a zavři na doublu.';
});
$ai = $coach->explain($a, 100);
check('coach: ai text', $ai['source'] === 'ai' && str_starts_with($ai['text'], 'Začni'));
$coach->explain($b, 100);
check('coach: cached, paid once', $calls === 1 && (int) $social->query('SELECT hits FROM social_checkout_explanations')->fetchColumn() === 1);
$coach->setCaller(fn (string $m, string $p): ?string => null);
check('coach: AI failure falls back', $coach->explain($a, 99)['source'] === 'rules');
$chk = $S->send($a, $pid('wtb'), 'w-ck', '@dartiqo checkout 121')['message']['attachment']['checkout'];
check('coach: card has tips and AI flag', count($chk['tips']) === count($chk['routes']) && $chk['aiExplain'] === false);

echo "watch: {$passed} ok, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
