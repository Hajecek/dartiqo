<?php

declare(strict_types=1);

/**
 * Dartiqo Social: skupinové konverzace a Group League.
 *   php tests/social/groups.php
 *
 * Používá stejné testovací DB jako run.php (SOCIAL_*_TEST_DB), znovu je založí; nespouštět souběžně.
 */

$root = dirname(__DIR__, 2);
require $root . '/bootstrap.php';
// Group League je v produkci vypnutá; testy ji zapnou (a ověří i vypnutý stav).
putenv('SOCIAL_GROUP_LEAGUE=1');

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
check('group: hub has group', $S->hub($a, $guuid)['type'] === 'group' && $S->hub($a, $guuid)['canCreateLeague'] === true);
putenv('SOCIAL_GROUP_LEAGUE=0');
$offHub = $S->hub($a, $guuid);
check('league off: hub without league', $offHub['league'] === null && $offHub['canCreateLeague'] === false && $offHub['leaguesEnabled'] === false && $offHub['type'] === 'group');
check('league off: sweep idle', $S->leagues()->sweep() === ['voided' => 0, 'reminded' => 0, 'completed' => 0]);
putenv('SOCIAL_GROUP_LEAGUE=1');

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

// MARK: Liga
$L = $S->leagues();
$pushes = [];
$L->setPush(function (int $from, int $to, string $cu, string $text) use (&$pushes): void {
    $pushes[] = [$from, $to, $text];
});
$rules = ['startingScore' => 40, 'outRule' => 'double', 'legsToWin' => 1, 'setsToWin' => 1, 'format' => 'firstTo'];
[$grow, $gm] = $G->member($a, $guuid);
check('league: member cannot create', throws(fn () => $L->create($c, $grow, 'member', ['title' => 'Liga', 'rules' => $rules], 'l-x')));
check('league: bad settings refused', throws(fn () => $L->create($a, $grow, 'owner', ['title' => 'Liga', 'rules' => $rules, 'rounds' => 3], 'l-x')));
check('league: points loss < win', throws(fn () => $L->create($a, $grow, 'owner', ['title' => 'Liga', 'rules' => $rules, 'pointsWin' => 1, 'pointsLoss' => 1], 'l-x')));
$league = $L->create($a, $grow, 'owner', ['title' => 'Zimní liga', 'rules' => $rules, 'pointsWin' => 3], 'l-1');
check('league: created in setup', $league['status'] === 'setup' && (int) $league['season'] === 1);
check('league: idempotent', (int) $L->create($a, $grow, 'owner', ['title' => 'Zimní liga', 'rules' => $rules], 'l-1')['id'] === (int) $league['id']);
check('league: one open per group', throwsWith(fn () => $L->create($a, $grow, 'owner', ['title' => 'Druhá', 'rules' => $rules], 'l-2'), 'už jedna liga'));
check('league: invites pushed', count($pushes) === 3);
$card = $social->fetch("SELECT * FROM social_messages WHERE conversation_id = ? AND kind = 'league'", [(int) $grow['id']]);
$cardPayload = $card === null ? null : (array_column($S->messages($b, $guuid, null, null)['messages'], null, 'id')[$card['uuid']] ?? null);
check('league: card in group', $card !== null && (int) $card['author_id'] === 0 && str_contains((string) ($cardPayload['body'] ?? ''), 'Zimní liga')
    && ($cardPayload['attachment']['league']['status'] ?? null) === 'setup');
$luuid = (string) $league['uuid'];
$sumB = $L->summary($b, $league);
check('league: invited can join/decline', $sumB['actions'] === ['join', 'decline'] && $sumB['myStatus'] === 'invited');
$sumA = $L->summary($a, $league, 'owner');
check('league: no start with one player', $sumA['actions'] === ['cancel'] && $sumA['minPlayers'] === 2 && $sumA['isCreator'] === true && $sumB['isCreator'] === false);
check('league: waiting list', count($sumA['waiting']) === 3 && $sumA['invitedCount'] === 3 && $sumA['declinedCount'] === 0);
check('league: stranger cannot see', throws(fn () => $L->join($x, $luuid), SocialNotFound::class));
check('league: start needs 2 players', throwsWith(fn () => $L->start($a, $luuid), 'dva'));
$token = $S->messages($a, $guuid, null, null)['changedSince'];
usleep(5000);
$L->join($b, $luuid);
$L->join($c, $luuid);
$L->decline($d, $luuid);
$changed = array_column($S->messages($a, $guuid, null, null, $token)['changed'], null, 'id');
check('league: card refresh via changed_since', ($changed[$card['uuid']]['attachment']['league']['players'] ?? null) !== null
    && count($changed[$card['uuid']]['attachment']['league']['players']) === 3);
check('league: only creator starts', throws(fn () => $L->start($b, $luuid)));
$sumA = $L->summary($a, $L->repo()->byId((int) $league['id']) ?? $league, 'owner');
check('league: creator start/cancel with players', $sumA['actions'] === ['start', 'cancel'] && $sumA['waiting'] === [] && $sumA['declinedCount'] === 1);
$pushes = [];
$started = $L->start($a, $luuid);
check('league: running', $started['status'] === 'running' && $started['ends_at'] !== null);
$fixtures = $L->repo()->matches((int) $league['id']);
check('league: round robin 3 players = 3 matches in 3 rounds', count($fixtures) === 3 && count(array_unique(array_column($fixtures, 'round'))) === 3);
$pairs = array_map(fn ($f) => [min((int) $f['home_id'], (int) $f['away_id']), max((int) $f['home_id'], (int) $f['away_id'])], $fixtures);
check('league: each pair once', count(array_unique(array_map('json_encode', $pairs))) === 3 && !in_array($d, array_merge(...$pairs), true));
check('league: start pushes', count($pushes) === 2);
check('league: join after start refused', throws(fn () => $L->join($d, $luuid)));

$detail = $L->detail($a, $L->repo()->byId((int) $league['id']), 'owner');
check('league: table marks only me', count(array_filter($detail['table'], static fn (array $r): bool => $r['me'] === true)) === 1);
check('league: detail table', count($detail['table']) === 3 && $detail['table'][0]['points'] === 0 && count($detail['schedule']) === 3);
check('league: my matches', count($detail['myMatches']) === 2 && $detail['myMatches'][0]['actions'] === ['play', 'schedule']);

// Zápas a↔b: lobby, soupeř vstoupí, server dohraje, výsledek do skupiny.
$ab = array_values(array_filter($fixtures, fn ($f) => in_array((int) $f['home_id'], [$a, $b], true) && in_array((int) $f['away_id'], [$a, $b], true)))[0];
check('match: not my match', throws(fn () => $L->startMatch($c, (string) $ab['uuid'])));
check('match: schedule after due refused', throws(fn () => $L->schedule($a, (string) $ab['uuid'], gmdate('c', time() + 86400 * 40))));
$L->schedule($a, (string) $ab['uuid'], gmdate('c', time() + 3600));
check('match: scheduled', $L->repo()->matchByUuid((string) $ab['uuid'])['scheduled_at'] !== null);
$st = $L->startMatch($a, (string) $ab['uuid']);
$publicId = (string) $st['fixture']['match_public_id'];
check('match: lobby with league rules', strlen($publicId) === 24 && ($st['match']['rules']['startingScore'] ?? null) === 40);
check('match: second start returns same lobby', (string) $L->startMatch($b, (string) $ab['uuid'])['fixture']['match_public_id'] === $publicId);
$online = new OnlineMatchRepository($main);
$L->joinMatch($b, (string) $ab['uuid']);
check('match: opponent in lobby', count($online->show($b, $publicId)['players'] ?? []) === 2);
$online->ready($a, $publicId, true);
$online->ready($b, $publicId, true);
$online->start($userRow($a), $publicId);
$seq = (int) $main->fetch('SELECT seq FROM matches WHERE public_id = ?', [$publicId])['seq'];
$online->throwDart($userRow($a), $publicId, OnlineX01::dart(['seq' => $seq, 'dartId' => uuid(), 'dart' => ['segment' => 20, 'multiplier' => 2]]));
$done = $L->repo()->matchByUuid((string) $ab['uuid']);
check('match: completed from server log', $done['status'] === 'completed' && (int) $done['winner_id'] === $a);
$resMsg = $social->fetch('SELECT * FROM social_messages WHERE id = ?', [(int) $done['result_message_id']]);
check('match: result posted to group', $resMsg !== null && $resMsg['kind'] === 'league_result' && (int) $resMsg['conversation_id'] === (int) $grow['id']);
$L->recordMatch($publicId);
check('match: recorded once', (int) $social->query("SELECT COUNT(*) FROM social_messages WHERE kind = 'league_result'")->fetchColumn() === 1);
$resCard = array_column($S->messages($c, $guuid, null, null)['messages'], null, 'id')[$resMsg['uuid']]['attachment']['leagueResult'] ?? null;
check('match: result card', $resCard !== null && $resCard['match']['winner'] !== null && $resCard['final'] === false);
$table = $L->detail($a, $L->repo()->byId((int) $league['id']))['table'];
check('table: winner leads', $table[0]['player']['publicId'] === $pid('gra') && $table[0]['points'] === 3 && $table[0]['legDiff'] === 1
    && $table[0]['bestCheckout'] === 40 && $table[0]['form'] === ['W']);
check('table: loser', $table[2]['player']['publicId'] === $pid('grb') || $table[1]['player']['publicId'] === $pid('grb'));
check('match: completed cannot start', throws(fn () => $L->startMatch($a, (string) $ab['uuid'])));

// Zbylé zápasy po termínu propadnou, liga se vyhodnotí.
$L->setClock(fn (): int => time() + 86400 * 30);
$sw = $L->sweep();
check('sweep: voided overdue', $sw['voided'] === 2 && $sw['completed'] === 1);
$final = $L->repo()->byId((int) $league['id']);
check('league: completed with winner', $final['status'] === 'completed' && (int) $final['winner_id'] === $a && $final['open_key'] === null);
check('league: final card', (int) $social->query("SELECT COUNT(*) FROM social_messages WHERE kind = 'league_result'")->fetchColumn() === 2);
check('league: sweep idempotent', $L->sweep()['completed'] === 0);
$L->setClock(fn (): int => time());
$hub = $S->hub($a, $guuid);
check('hub: completed league + new season action', $hub['league']['status'] === 'completed' && in_array('newSeason', $hub['league']['actions'], true) && $hub['canCreateLeague'] === true);
$s2 = $L->newSeason($a, $luuid, $grow, 'owner', 'l-s2');
check('season: second season', (int) $s2['season'] === 2 && (int) $s2['previous_id'] === (int) $league['id'] && $s2['status'] === 'setup');
$old = $L->summary($a, $L->repo()->byId((int) $league['id']), 'owner');
check('season: old league no longer offers new season', !in_array('newSeason', $old['actions'], true));
check('season: new season only from latest league', throws(fn () => $L->newSeason($a, $luuid, $grow, 'owner', 'l-s2-dup')));
check('season: replay returns same season', (int) $L->newSeason($a, $luuid, $grow, 'owner', 'l-s2')['id'] === (int) $s2['id']);
$hub = $S->hub($a, $guuid);
check('hub: past seasons', $hub['league']['season'] === 2 && count($hub['seasons']) === 1 && $hub['seasons'][0]['winner']['publicId'] === $pid('gra'));
$L->cancel($a, (string) $s2['uuid'], 'owner');
check('season: cancelled frees group', $L->repo()->openIn((int) $grow['id']) === null);

// Schedule: kruhová metoda.
use App\Social\Messages\Leagues\LeagueSchedule;
foreach ([2, 4, 5, 8] as $n) {
    $ps = range(1, $n);
    $fx = LeagueSchedule::roundRobin($ps, 2, 7);
    $pairs = [];
    foreach ($fx as $f) {
        $pairs[] = min($f['home'], $f['away']) . '-' . max($f['home'], $f['away']);
    }
    $perRound = [];
    foreach ($fx as $f) {
        $perRound[$f['round']][] = $f['home'];
        $perRound[$f['round']][] = $f['away'];
    }
    $noDouble = array_reduce($perRound, fn ($ok, $r) => $ok && count($r) === count(array_unique($r)), true);
    check("schedule {$n}: double round robin", count($fx) === $n * ($n - 1) && count(array_unique($pairs)) === $n * ($n - 1) / 2 && $noDouble);
}

// Odchod ze skupiny: vlastník předá skupinu.
$G->leave($a, $guuid);
check('leave: owner transferred to admin', $S->conversation($b, $guuid)['group']['role'] === 'owner');
check('leave: left member cannot read', throws(fn () => $S->messages($a, $guuid, null, null), SocialNotFound::class));
check('leave: left member cannot send', throws(fn () => $S->sendToGroup($a, $guuid, 'gm-9', 'x'), SocialNotFound::class));

echo "groups: {$passed} ok, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
