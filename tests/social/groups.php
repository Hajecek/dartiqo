<?php

declare(strict_types=1);

/**
 * Dartiqo Social: skupinové konverzace.
 *   php tests/social/groups.php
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
$a = $user('gra');
$b = $user('grb');
$c = $user('grc');
$d = $user('grd');
$x = $user('grx');
$friends($a, $b);
$friends($a, $c);
$friends($a, $d);
$userRow = static fn (int $id): array => $main->fetch('SELECT * FROM users WHERE id = ?', [$id]);
$G = $S->groups();

// MARK: Skupiny
check('group: non-friend member refused', throws(fn () => $G->create($a, 'Šipkaři', [$pid('grx')], 'g-0')));
check('group: empty title refused', throws(fn () => $G->create($a, '  ', [$pid('grb')], 'g-0')));
$row = $G->create($a, 'Šipkaři', [$pid('grb'), $pid('grc')], 'g-1');
check('group: created', $row['type'] === 'group' && $row['title'] === 'Šipkaři');
check('group: idempotent create', (int) $G->create($a, 'Šipkaři', [$pid('grb'), $pid('grc')], 'g-1')['id'] === (int) $row['id']);
$guuid = (string) $row['uuid'];
$conv = $S->conversation($a, $guuid);
check('group: payload', $conv['type'] === 'group' && $conv['group']['memberCount'] === 3 && $conv['group']['role'] === 'owner');
check('group: system message', (int) $social->query("SELECT COUNT(*) FROM social_messages WHERE conversation_id = ? AND kind = 'system_event'", [(int) $row['id']])->fetchColumn() === 1);
check('group: hidden from old apps', array_filter($S->list($b, 'inbox', null)['conversations'], fn ($c2) => $c2['id'] === $guuid) === []);
check('group: listed with groups flag', count(array_filter($S->list($b, 'inbox', null, true)['conversations'], fn ($c2) => $c2['id'] === $guuid)) === 1);
check('group: stranger cannot read', throws(fn () => $S->messages($x, $guuid, null, null), SocialNotFound::class));

$m1 = $S->sendToGroup($b, $guuid, 'gm-1', 'Ahoj všichni');
check('group: member sends', $m1['message']['body'] === 'Ahoj všichni');
check('group: send replay', $S->sendToGroup($b, $guuid, 'gm-1', 'Ahoj všichni')['message']['id'] === $m1['message']['id']);
$pageC = array_column($S->messages($c, $guuid, null, null)['messages'], null, 'id');
check('group: author on message', ($pageC[$m1['message']['id']]['author']['publicId'] ?? null) === $pid('grb'));
check('group: unread for others', $S->unread($c, false, true)['unread'] >= 1);
check('group: checkout command', $S->sendToGroup($c, $guuid, 'gm-2', '@dartiqo checkout 121')['message']['kind'] === 'checkout');
check('group: battle kind refused', throws(fn () => $S->sendToGroup($a, $guuid, 'gm-3', '', null, 'dart_challenge', ['rules' => []])));
check('group: hub has group', $S->hub($a, $guuid)['type'] === 'group' && !array_key_exists('league', $S->hub($a, $guuid)));

check('group: member cannot add', throws(fn () => $G->addMembers($b, $guuid, [$pid('grd')])));
$G->addMembers($a, $guuid, [$pid('grd')]);
check('group: added member', $S->conversation($a, $guuid)['group']['memberCount'] === 4);
check('group: new member does not see old history', !isset(array_column($S->messages($d, $guuid, null, null)['messages'], null, 'id')[$m1['message']['id']]));
$G->rename($a, $guuid, 'Šipkaři Praha');
check('group: renamed', $S->conversation($b, $guuid)['group']['title'] === 'Šipkaři Praha');
check('group: member cannot rename', throws(fn () => $G->rename($b, $guuid, 'X')));
$renameEvent = null;
foreach ($S->messages($b, $guuid, null, null)['messages'] as $m) {
    if (($m['attachment']['event']['type'] ?? null) === 'renamed') { $renameEvent = $m['attachment']['event']; }
}
check('group: event names actor', $renameEvent !== null && ($renameEvent['actor']['publicId'] ?? '') !== '' && str_contains($renameEvent['text'], 'přejmenoval'));

// Fotka skupiny: jen správce, čtverec 512 px, adresa se mění, členům se vydá soubor.
$img = imagecreatetruecolor(900, 600);
imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
$tmpPhoto = tempnam(sys_get_temp_dir(), 'grp') . '.jpg';
imagejpeg($img, $tmpPhoto, 90);
check('avatar: none by default', $S->conversation($a, $guuid)['group']['avatar'] === null);
check('avatar: member cannot set', throws(fn () => $G->setAvatar($b, $guuid, $tmpPhoto)));
$G->setAvatar($a, $guuid, $tmpPhoto);
$av1 = $S->conversation($c, $guuid)['group']['avatar'];
check('avatar: url for members', is_string($av1) && str_starts_with($av1, '/api/v1/social/groups/' . $guuid . '/avatar?v='));
$file1 = $G->avatarFile($c, $guuid);
check('avatar: square 512 jpeg', $file1 !== null && is_file($file1) && getimagesize($file1)[0] === 512 && getimagesize($file1)[1] === 512 && getimagesize($file1)['mime'] === 'image/jpeg');
check('avatar: stranger cannot read', throws(fn () => $G->avatarFile($x, $guuid), SocialNotFound::class));
check('avatar: system event', (int) $social->query("SELECT COUNT(*) FROM social_messages WHERE conversation_id = ? AND kind = 'system_event' AND attachment LIKE '%fotku skupiny%'", [(int) $row['id']])->fetchColumn() === 1);
$G->setAvatar($a, $guuid, $tmpPhoto);
$av2 = $S->conversation($a, $guuid)['group']['avatar'];
check('avatar: new url after change', $av2 !== $av1 && !is_file($file1));
$bad = tempnam(sys_get_temp_dir(), 'grp');
file_put_contents($bad, 'not an image');
check('avatar: invalid file refused', throws(fn () => $G->setAvatar($a, $guuid, $bad)) && $S->conversation($a, $guuid)['group']['avatar'] === $av2);
$file2 = $G->avatarFile($a, $guuid);
$G->setAvatar($a, $guuid, null);
check('avatar: removed', $S->conversation($a, $guuid)['group']['avatar'] === null && !is_file((string) $file2) && $G->avatarFile($a, $guuid) === null);
check('avatar: list has avatar key', array_key_exists('avatar', array_values(array_filter($S->list($b, 'inbox', null, true)['conversations'], fn ($c2) => $c2['id'] === $guuid))[0]['group']));
@unlink($tmpPhoto);
@unlink($bad);
$G->setRole($a, $guuid, $pid('grb'), 'admin');
check('group: admin role', $S->conversation($b, $guuid)['group']['role'] === 'admin');
check('group: admin cannot remove owner', throws(fn () => $G->removeMember($b, $guuid, $pid('gra'))));

// Odchod ze skupiny: vlastník předá skupinu.
$G->leave($a, $guuid);
check('leave: owner transferred to admin', $S->conversation($b, $guuid)['group']['role'] === 'owner');
check('leave: left member cannot read', throws(fn () => $S->messages($a, $guuid, null, null), SocialNotFound::class));
check('leave: left member cannot send', throws(fn () => $S->sendToGroup($a, $guuid, 'gm-9', 'x'), SocialNotFound::class));

echo "groups: {$passed} ok, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
