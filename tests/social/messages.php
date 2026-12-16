<?php

declare(strict_types=1);

/**
 * Dartiqo Social: zprávy 1:1 (schéma, odesílání, pravidla „kdo komu smí psát“).
 *   php tests/social/messages.php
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

// Podproces pro test souběhu: jen pošle zprávu a vypíše její kurzor; DB nemaže (dělá to rodič).
if (($argv[1] ?? '') === 'child-send') {
    $childCfg = require $root . '/config/database.php';
    putenv('DB_DATABASE=' . $mainTest);
    putenv('SOCIAL_DB_DATABASE=' . $socialTest);
    putenv('CAREER_DB_DATABASE=' . $careerTest);
    putenv('CAREER_DB_USERNAME=' . $childCfg['username']);
    putenv('CAREER_DB_PASSWORD=' . $childCfg['password']);
    Application::create();
    $service = new MessageService(new MessageRepository(social_db()), new SocialPeople(db()));
    echo json_encode($service->send((int) $argv[2], $argv[3], $argv[4], $argv[5])['message']['cursor']);
    exit(0);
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

$msg = new MessageService(new MessageRepository($social), new SocialPeople($main));
$msg2 = new MessageService(new MessageRepository($social), new SocialPeople($main));

// Cizí lidé: žádost, idempotence, jedna zpráva před přijetím.
$eva = $user('eva');
$filip = $user('filip');
$r = $msg->send($filip, $pid('eva'), 'c-1', '  Ahoj, zápas?  ');
check('stranger lands in requests', $r['conversation']['state'] === 'request' && $r['message']['body'] === 'Ahoj, zápas?');
check('request shape for sender', $r['conversation']['outgoingRequest'] === true && $r['conversation']['box'] === 'inbox' && $r['conversation']['unread'] === false);
check('message shape', $r['message']['mine'] === true && $r['message']['deleted'] === false && $r['message']['clientId'] === 'c-1' && is_int($r['message']['cursor']) && str_ends_with($r['message']['createdAt'], 'Z'));
check('other presented', $r['conversation']['other']['publicId'] === $pid('eva') && !isset($r['conversation']['other']['id']));
check('same client_id idempotent', $msg->send($filip, $pid('eva'), 'c-1', 'jiný')['message']['id'] === $r['message']['id']);
check('second message before accept refused', throws(fn () => $msg->send($filip, $pid('eva'), 'c-2', 'Haló?')));
check('only one message stored', (int) $social->query('SELECT COUNT(*) FROM social_messages')->fetchColumn() === 1);
check('sender read cursor set', (int) $social->fetch('SELECT last_read_message_id AS r FROM social_conversation_members WHERE user_id = ?', [$filip])['r'] === $r['message']['cursor']);
$withEva = $msg->with($eva, $pid('filip'));
check('with: recipient sees request in requests box', $withEva['conversation']['box'] === 'requests' && $withEva['conversation']['unread'] === true && $withEva['canMessage'] === true);
check('with: sender pending', $msg->with($filip, $pid('eva'))['reason'] === 'pending' && $msg->with($filip, $pid('eva'))['canMessage'] === false);

// Odpověď příjemce = přijetí.
$rep = $msg->send($eva, $pid('filip'), 'c-r', 'Jasně!');
check('reply accepts request', $rep['conversation']['state'] === 'active' && $rep['conversation']['box'] === 'inbox');
check('after accept sender can write', $msg->send($filip, $pid('eva'), 'c-3', 'Super')['conversation']['state'] === 'active');

// Validace vstupu.
$gita = $user('gita');
$hugo = $user('hugo');
$friends($gita, $hugo);
check('empty refused', throws(fn () => $msg->send($gita, $pid('hugo'), 'c-4', '   ')));
check('1000 chars ok', !throws(fn () => $msg->send($gita, $pid('hugo'), 'c-5', str_repeat('a', 1000))));
check('1001 chars refused', throws(fn () => $msg->send($gita, $pid('hugo'), 'c-6', str_repeat('a', 1001))));
check('self refused', throws(fn () => $msg->send($gita, $pid('gita'), 'c-7', 'x')));
check('empty client_id refused', throws(fn () => $msg->send($gita, $pid('hugo'), '', 'x')));
check('unknown recipient not found', throws(fn () => $msg->send($gita, $pid('nikdo'), 'c-8', 'x'), SocialNotFound::class));
check('friends go straight to active', $msg->send($hugo, $pid('gita'), 'c-9', 'Čau')['conversation']['state'] === 'active');

// Soukromý profil: cizí ne, kamarád ano.
$ivana = $user('ivana', 'private');
$jarda = $user('jarda');
$karel = $user('karel');
$friends($karel, $ivana);
check('private profile: stranger cannot', $msg->with($jarda, $pid('ivana'))['reason'] === 'private');
check('private profile: stranger send refused', throws(fn () => $msg->send($jarda, $pid('ivana'), 'c-10', 'Ahoj')));
check('private profile: friend can', $msg->send($karel, $pid('ivana'), 'c-11', 'Ahoj')['conversation']['state'] === 'active');

// Příjemce sleduje odesílatele: rovnou do inboxu.
$lena = $user('lena');
$marek = $user('marek');
$follows($lena, $marek);
check('followed by recipient goes to inbox', $msg->send($marek, $pid('lena'), 'c-12', 'Gratuluju!')['conversation']['state'] === 'active');
// Opačně (odesílatel sleduje příjemce) žádost zůstává.
$nina = $user('nina');
$ondra = $user('ondra');
$follows($nina, $ondra);
check('sender following recipient is still a request', $msg->send($nina, $pid('ondra'), 'c-13', 'Ahoj')['conversation']['state'] === 'request');

// Blokace oběma směry, neaktivní účet.
$pavla = $user('pavla');
$radek = $user('radek');
(new App\Safety\Community\BlockService($social, $main))->block($pavla, $pid('radek'));
// Blokující vidí „blocked“, zablokovaný jen „unavailable“ (nepozná, že ho druhý zablokoval).
check('blocked: blocker sees blocked', $msg->with($pavla, $pid('radek'))['reason'] === 'blocked');
check('blocked: blocked party sees unavailable', $msg->with($radek, $pid('pavla'))['reason'] === 'unavailable' && $msg->with($radek, $pid('pavla'))['canMessage'] === false);
check('blocked: send refused', throws(fn () => $msg->send($radek, $pid('pavla'), 'c-14', 'x')));
$sara = $user('sara');
$tom = $user('tom');
$main->update('users', ['status' => 'blocked'], 'id = :id', ['id' => $tom]);
check('inactive account: unavailable', $msg->with($sara, $pid('tom'))['reason'] === 'unavailable');
check('self: reason self', $msg->with($sara, $pid('sara'))['reason'] === 'self');
check('no conversation yet: null', $msg->with($sara, $pid('pavla'))['conversation'] === null && $msg->with($sara, $pid('pavla'))['canMessage'] === true);

// Žádost se po vzniku přátelství přesune do konverzací; skrytá konverzace se zprávou zase objeví.
$uma = $user('uma');
$vojta = $user('vojta');
$msg->send($uma, $pid('vojta'), 'c-15', 'Ahoj');
$friends($uma, $vojta);
// SocialPeople si pamatuje přátele po dobu požadavku, proto nová instance po změně přátelství.
$msgFresh = new MessageService(new MessageRepository($social), new SocialPeople($main));
$again = $msgFresh->send($uma, $pid('vojta'), 'c-16', 'Už jsme kamarádi');
check('friendship promotes open request', $again['conversation']['state'] === 'active');
$social->query('UPDATE social_conversation_members SET hidden = 1 WHERE user_id = ?', [$vojta]);
$msgFresh->send($uma, $pid('vojta'), 'c-17', 'Jsi tu?');
check('new message unhides for both', (int) $social->query('SELECT COUNT(*) FROM social_conversation_members WHERE hidden = 1')->fetchColumn() === 0);

// Smazaná žádost: pisatel čeká 30 dnů.
$xena = $user('xena');
$yvet = $user('yvet');
$first = $msg->send($xena, $pid('yvet'), 'c-18', 'Ahoj');
$social->query('UPDATE social_conversation_members SET declined_at = ? WHERE user_id = ?', [gmdate('Y-m-d H:i:s', time() - 86400), $yvet]);
check('declined within 30 days refused', $msg->with($xena, $pid('yvet'))['reason'] === 'declined' && throws(fn () => $msg->send($xena, $pid('yvet'), 'c-19', 'Haló?')));
$social->query('UPDATE social_conversation_members SET declined_at = ? WHERE user_id = ?', [gmdate('Y-m-d H:i:s', time() - 31 * 86400), $yvet]);
$fresh = $msg->send($xena, $pid('yvet'), 'c-19', 'Zkouším znovu');
check('after 30 days a fresh request is possible', $fresh['conversation']['state'] === 'request' && $fresh['message']['id'] !== $first['message']['id']);
check('fresh request clears decline', $social->fetch('SELECT declined_at FROM social_conversation_members WHERE user_id = ?', [$yvet])['declined_at'] === null);

// Souběh: A→B a B→A dvěma instancemi dá jednu konverzaci, odpověď = přijetí.
$zora = $user('zora');
$adam = $user('adam');
$msg->send($zora, $pid('adam'), 'c-20', 'Ahoj');
$msg2->send($adam, $pid('zora'), 'c-21', 'Čau');
$low = min($zora, $adam);
$high = max($zora, $adam);
$count = (int) $social->query('SELECT COUNT(*) FROM social_conversations WHERE user_low = ? AND user_high = ?', [$low, $high])->fetchColumn();
$state = $social->fetch('SELECT state FROM social_conversations WHERE user_low = ? AND user_high = ?', [$low, $high])['state'];
check('crossing sends: one conversation, active', $count === 1 && $state === 'active');
// Obě směry naráz se stejnou dvojicí hned od začátku (nová dvojice, B→A první).
$bara = $user('bara');
$cenek = $user('cenek');
$msg2->send($cenek, $pid('bara'), 'c-22', 'Ahoj');
$msg->send($bara, $pid('cenek'), 'c-23', 'Ahoj také');
check('crossing sends reversed: one conversation, active', (int) $social->query('SELECT COUNT(*) FROM social_conversations WHERE user_low = ? AND user_high = ?', [min($bara, $cenek), max($bara, $cenek)])->fetchColumn() === 1);

// ===== Úkol 2: seznam, čtení, žádosti a mazání =====
$svc = static fn (): MessageService => new MessageService(new MessageRepository($social), new SocialPeople($main));
$blocks = new App\Safety\Community\BlockService($social, $main);

// Žádost v Žádostech příjemce; pisatel ji vidí v konverzacích a nepozná přečtení.
$rben = $user('rben');
$rdana = $user('rdana');
$msg->send($rben, $pid('rdana'), 'l-1', 'Ahoj, zahrajeme si?');
$s = $svc();
$req = $s->list($rdana, 'requests', null);
check('list requests: one request, count 1', count($req['conversations']) === 1 && $req['requests'] === 1 && $req['unread'] === 0 && $req['nextCursor'] === null);
check('list requests: shape', $req['conversations'][0]['box'] === 'requests' && $req['conversations'][0]['unread'] === true && $req['conversations'][0]['last']['body'] === 'Ahoj, zahrajeme si?');
check('requests not in recipient inbox', $s->list($rdana, 'inbox', null)['conversations'] === []);
$out = $s->list($rben, 'inbox', null);
check('sender sees outgoing request in inbox', count($out['conversations']) === 1 && $out['conversations'][0]['outgoingRequest'] === true && $out['conversations'][0]['otherLastReadCursor'] === null && $out['requests'] === 0);
check('sender does not see it in requests', $s->list($rben, 'requests', null)['conversations'] === []);
$rUuid = $req['conversations'][0]['id'];
$s->markRead($rdana, $rUuid);
check('markRead does not reveal read to sender', $s->list($rben, 'inbox', null)['conversations'][0]['otherLastReadCursor'] === null);
check('markRead clears unread flag', $s->list($rdana, 'requests', null)['conversations'][0]['unread'] === false);
check('unread excludes requests', $s->unread($rdana) === ['unread' => 0, 'requests' => 1]);

// Přijetí: konverzace v Danině inboxu, pisatel smí psát dál a po přečtení vidí kurzor.
$s->accept($rdana, $rUuid);
$inbox = $s->list($rdana, 'inbox', null);
check('accept moves to inbox', count($inbox['conversations']) === 1 && $inbox['conversations'][0]['state'] === 'active' && $inbox['requests'] === 0);
check('after accept sender writes again', $s->send($rben, $pid('rdana'), 'l-2', 'Super')['conversation']['state'] === 'active');
$s->markRead($rdana, $rUuid);
check('after accept sender sees read cursor', is_int($s->list($rben, 'inbox', null)['conversations'][0]['otherLastReadCursor']));

// Smazání žádosti: pisatel dostane tutéž hlášku, po 30 dnech projde nová zpráva a stará je skrytá.
$sben = $user('sben');
$sdana = $user('sdana');
$msg->send($sben, $pid('sdana'), 'd-1', 'Stará zpráva');
$s = $svc();
$dUuid = $s->list($sdana, 'requests', null)['conversations'][0]['id'];
$s->decline($sdana, $dUuid);
check('decline removes request', $s->list($sdana, 'requests', null)['conversations'] === [] && $s->list($sdana, 'requests', null)['requests'] === 0);
check('decline: sender gets generic pending message', throwsWith(fn () => $s->send($sben, $pid('sdana'), 'd-2', 'Haló?'), 'Počkej, až hráč žádost přijme.'));
check('decline: sender still sees conversation', count($s->list($sben, 'inbox', null)['conversations']) === 1);
$social->query('UPDATE social_conversation_members SET declined_at = ? WHERE user_id = ?', [gmdate('Y-m-d H:i:s', time() - 31 * 86400), $sdana]);
$s->send($sben, $pid('sdana'), 'd-3', 'Nová zpráva');
$seen = $s->messages($sdana, $dUuid, null, null);
check('after 30 days recipient sees only the new message', count($seen['messages']) === 1 && $seen['messages'][0]['body'] === 'Nová zpráva');
check('after 30 days it is a request again', $s->list($sdana, 'requests', null)['requests'] === 1);

// Smazání u sebe: nová zpráva konverzaci vrátí, starší zůstanou skryté.
$hanna = $user('hanna');
$hdana = $user('hdana');
$friends($hanna, $hdana);
$s = $svc();
$s->send($hdana, $pid('hanna'), 'h-1', 'Ahoj');
$s->send($hanna, $pid('hdana'), 'h-2', 'Čau');
$hUuid = $s->list($hanna, 'inbox', null)['conversations'][0]['id'];
$s->hide($hanna, $hUuid);
check('hide removes from own list', $s->list($hanna, 'inbox', null)['conversations'] === []);
check('hide does not touch the other side', count($s->list($hdana, 'inbox', null)['conversations']) === 1);
$s->send($hdana, $pid('hanna'), 'h-3', 'Jsi tu?');
$back = $s->list($hanna, 'inbox', null);
$hMsgs = $s->messages($hanna, $hUuid, null, null);
check('new message brings it back', count($back['conversations']) === 1 && $back['conversations'][0]['unread'] === true);
check('older messages stay hidden', count($hMsgs['messages']) === 1 && $hMsgs['messages'][0]['body'] === 'Jsi tu?');
check('other side keeps whole history', count($s->messages($hdana, $hUuid, null, null)['messages']) === 3);

// Mazání zpráv.
$eben = $user('eben');
$edana = $user('edana');
$friends($eben, $edana);
$s = $svc();
$e1 = $s->send($eben, $pid('edana'), 'e-1', 'Tajemství');
$eUuid = $e1['conversation']['id'];
check('delete foreign message refused', throws(fn () => $s->deleteMessage($edana, $e1['message']['id'])));
check('delete unknown message not found', throws(fn () => $s->deleteMessage($edana, '00000000-0000-4000-8000-000000000000'), SocialNotFound::class));
$stranger = $user('estranger');
check('delete by non-participant not found', throws(fn () => $s->deleteMessage($stranger, $e1['message']['id']), SocialNotFound::class));
$s->deleteMessage($eben, $e1['message']['id']);
$gone = $s->messages($edana, $eUuid, null, null)['messages'][0];
check('deleted message has null body', $gone['body'] === null && $gone['deleted'] === true);
check('deleted message preview in list', $s->list($edana, 'inbox', null)['conversations'][0]['last']['deleted'] === true);
check('deleted last message is not unread', $s->unread($edana)['unread'] === 0);

// Počet nepřečtených: jen konverzace v inboxu s cizí poslední zprávou.
$uann = $user('uann');
$ubob = $user('ubob');
$ustr = $user('ustr');
$friends($uann, $ubob);
$s = $svc();
$s->send($ubob, $pid('uann'), 'u-1', 'Ahoj');
$s->send($ustr, $pid('uann'), 'u-2', 'Cizinec');
check('unread counts inbox only, requests separately', $s->unread($uann) === ['unread' => 1, 'requests' => 1]);
$uUuid = $s->list($uann, 'inbox', null)['conversations'][0]['id'];
$s->markRead($uann, $uUuid);
check('markRead zeroes unread', $s->unread($uann)['unread'] === 0);
$s->send($uann, $pid('ubob'), 'u-3', 'Odpověď');
check('own last message is not unread', $s->unread($uann)['unread'] === 0 && $s->unread($ubob)['unread'] === 1);

// Samočinné přijetí žádosti, když příjemce pisatele začne sledovat.
$pben = $user('pben');
$pdana = $user('pdana');
$msg->send($pben, $pid('pdana'), 'p-1', 'Ahoj');
check('request is a request before follow', $svc()->list($pdana, 'requests', null)['requests'] === 1);
$follows($pdana, $pben);
$s = $svc();
$promoted = $s->list($pdana, 'inbox', null);
check('follow promotes request to inbox', count($promoted['conversations']) === 1 && $promoted['conversations'][0]['state'] === 'active' && $promoted['requests'] === 0);
check('promoted request leaves requests box', $s->list($pdana, 'requests', null)['conversations'] === []);

// Blokace skryje konverzaci oběma.
$bben = $user('bben');
$bdana = $user('bdana');
$friends($bben, $bdana);
$s = $svc();
$bUuid = $s->send($bben, $pid('bdana'), 'b-1', 'Ahoj')['conversation']['id'];
check('before block both see it', count($s->list($bben, 'inbox', null)['conversations']) === 1 && count($s->list($bdana, 'inbox', null)['conversations']) === 1);
$blocks->block($bdana, $pid('bben'));
$s = $svc();
check('block hides conversation for both', $s->list($bben, 'inbox', null)['conversations'] === [] && $s->list($bdana, 'inbox', null)['conversations'] === []);
check('block: messages not found for both', throws(fn () => $s->messages($bben, $bUuid, null, null), SocialNotFound::class) && throws(fn () => $s->messages($bdana, $bUuid, null, null), SocialNotFound::class));
check('block: unread not counted', $s->unread($bdana) === ['unread' => 0, 'requests' => 0] && $s->unread($bben) === ['unread' => 0, 'requests' => 0]);

// Čtení zpráv: stránkování a oprávnění.
$gann = $user('gann');
$gbob = $user('gbob');
$gout = $user('gout');
$friends($gann, $gbob);
$s = $svc();
for ($i = 1; $i <= 55; $i++) {
    $s->send($gann, $pid('gbob'), 'g-' . $i, 'zpráva ' . $i);
}
$gUuid = $s->list($gbob, 'inbox', null)['conversations'][0]['id'];
$page = $s->messages($gbob, $gUuid, null, null);
check('messages: latest 50 ascending', count($page['messages']) === 50 && $page['hasMore'] === true && $page['messages'][0]['body'] === 'zpráva 6' && $page['messages'][49]['body'] === 'zpráva 55');
check('messages: conversation in payload', $page['conversation']['id'] === $gUuid && $page['conversation']['other']['publicId'] === $pid('gann'));
$older = $s->messages($gbob, $gUuid, null, $page['messages'][0]['cursor']);
check('messages: before gives older, no more', count($older['messages']) === 5 && $older['hasMore'] === false && $older['messages'][0]['body'] === 'zpráva 1');
$newer = $s->messages($gbob, $gUuid, $older['messages'][0]['cursor'], null);
check('messages: after is ascending from cursor', count($newer['messages']) === 50 && $newer['hasMore'] === true && $newer['messages'][0]['body'] === 'zpráva 2');
check('messages: after last has nothing', $s->messages($gbob, $gUuid, $page['messages'][49]['cursor'], null)['messages'] === []);
check('messages: non-participant not found', throws(fn () => $s->messages($gout, $gUuid, null, null), SocialNotFound::class));
check('messages: unknown uuid not found', throws(fn () => $s->messages($gbob, '00000000-0000-4000-8000-000000000000', null, null), SocialNotFound::class));
// Seznam stránkuje po 30 kurzorem last_message_id.
$many = $user('many');
for ($i = 1; $i <= 32; $i++) {
    $other = $user('mp' . chr(97 + intdiv($i, 26)) . chr(97 + $i % 26));
    $friends($many, $other);
    $svc()->send($other, $pid('many'), 'm-' . $i, 'Ahoj ' . $i);
}
$s = $svc();
$p1 = $s->list($many, 'inbox', null);
check('list: first page 30, newest first, cursor', count($p1['conversations']) === 30 && $p1['nextCursor'] !== null && $p1['conversations'][0]['last']['body'] === 'Ahoj 32');
$p2 = $s->list($many, 'inbox', $p1['nextCursor']);
check('list: second page 2, no cursor', count($p2['conversations']) === 2 && $p2['nextCursor'] === null);

// Ztlumení.
$s->setMuted($many, $p1['conversations'][0]['id'], true);
check('muted flag in list', $s->list($many, 'inbox', null)['conversations'][0]['muted'] === true);
$s->setMuted($many, $p1['conversations'][0]['id'], false);
check('unmuted again', $s->list($many, 'inbox', null)['conversations'][0]['muted'] === false);

// Opravy z revize úkolu 1: neplatné UTF-8 dostane chybu kódování, ne „prázdná“.
$kbad = $user('kbad');
$kfr = $user('kfr');
$friends($kbad, $kfr);
check('invalid utf-8 gets encoding error', throwsWith(fn () => $msg->send($kbad, $pid('kfr'), 'k-1', "\xC3\x28 ahoj"), 'není platný text'));
check('invalid utf-8 only whitespace-ish still encoding error', throwsWith(fn () => $msg->send($kbad, $pid('kfr'), 'k-2', "\xff\xfe"), 'není platný text'));

// Souběh: klient zopakuje odeslání, zatímco první požadavek už zprávu uložil a drží zámek konverzace.
// Vnější kontrola client_id proběhne dřív, než zpráva vznikne; podproces pak čeká na zámek řádku konverzace
// (ensureConversation na existující řádek nesahá, takže čeká až v transakci) a vnitřní kontrola po zámku musí vrátit originál.
$waitForLockWait = static function () use ($server): bool {
    for ($i = 0; $i < 200; $i++) {
        if ((int) $server->query("SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS")->fetchColumn() > 0) {
            return true;
        }
        // INNODB_LOCK_WAITS bývá na některých instalacích MariaDB (XAMPP) trvale prázdná, i když dotaz čeká na zámek.
        // Pak stačí zamykací SELECT na konverzaci, který běží už aspoň sekundu (nic jiného ho nezdrží).
        if ((int) $server->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB = " . $server->quote($GLOBALS['socialTest']) . " AND TIME >= 1 AND INFO LIKE 'SELECT * FROM social_conversations WHERE id = ? FOR UPDATE%'")->fetchColumn() > 0) {
            return true;
        }
        usleep(50_000);
    }

    return false;
};
$rp = $user('rcp');
$rq = $user('rcq');
$friends($rp, $rq);
$msg->send($rp, $pid('rcq'), 'r-0', 'start');
$cid = (int) $social->query('SELECT id FROM social_conversations WHERE user_low = ? AND user_high = ?', [min($rp, $rq), max($rp, $rq)])->fetchColumn();
$raw = (new App\Core\Database(require $root . '/config/social.php'))->pdo();
$raw->beginTransaction();
$raw->query('SELECT id FROM social_conversations WHERE id = ' . $cid . ' FOR UPDATE')->fetchAll();
$proc = proc_open([PHP_BINARY, __FILE__, 'child-send', (string) $rp, $pid('rcq'), 'r-race', 'Ahoj z cesty'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$w = $waitForLockWait();
check('retry is blocked on the conversation lock', $w && proc_get_status($proc)['running'] === true);
$raw->prepare('INSERT INTO social_messages (uuid, conversation_id, author_id, client_id, body, created_at) VALUES (?, ?, ?, ?, ?, ?)')
    ->execute(['11111111-2222-4333-8444-555555555555', $cid, $rp, 'r-race', 'Ahoj z cesty', gmdate('Y-m-d H:i:s')]);
$firstId = (int) $raw->lastInsertId();
$raw->prepare('UPDATE social_conversations SET last_message_id = ?, last_message_at = ? WHERE id = ?')->execute([$firstId, gmdate('Y-m-d H:i:s'), $cid]);
$raw->commit();
$childOut = stream_get_contents($pipes[1]);
$childErr = stream_get_contents($pipes[2]);
proc_close($proc);
check('retry during in-flight send returns original message', trim($childOut) === (string) $firstId);
check('retry stored no duplicate', (int) $social->query('SELECT COUNT(*) FROM social_messages WHERE author_id = ? AND client_id = ?', [$rp, 'r-race'])->fetchColumn() === 1);
if (trim($childOut) !== (string) $firstId) {
    fwrite(STDERR, 'child: ' . $childOut . $childErr . "\n");
}

// Souběžné odeslání téhož autora do dvou různých konverzací nesmí skončit deadlockem (žádný gap lock na client_id).
$cx = $user('cxa');
$okAll = true;
for ($round = 0; $round < 5; $round++) {
    $procs = [];
    foreach ([0, 1] as $k) {
        $name = 'cx' . chr(98 + $round * 2 + $k);
        $to = $user($name);
        $friends($cx, $to);
        $procs[] = proc_open([PHP_BINARY, __FILE__, 'child-send', (string) $cx, $pid($name), 'cx-' . $round . '-' . $k, 'Ahoj'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes_k);
        $pipesAll[$round . $k] = $pipes_k;
    }
    foreach ($procs as $k => $pr) {
        $out = stream_get_contents($pipesAll[$round . $k][1]);
        $err = stream_get_contents($pipesAll[$round . $k][2]);
        proc_close($pr);
        if (!ctype_digit(trim($out))) {
            $okAll = false;
            fwrite(STDERR, 'concurrent child: ' . $out . $err . "\n");
        }
    }
}
check('concurrent sends by one author to different players all succeed', $okAll);
check('concurrent sends stored', (int) $social->query('SELECT COUNT(*) FROM social_messages WHERE author_id = ? AND client_id LIKE ?', [$cx, 'cx-%'])->fetchColumn() === 10);

// Odblokování vrátí konverzaci oběma.
$ublocker = $user('ubl');
$ublocked = $user('ubd');
$friends($ublocker, $ublocked);
$s = $svc();
$s->send($ublocked, $pid('ubl'), 'ub-1', 'Ahoj');
$blocks->block($ublocker, $pid('ubd'));
check('blocked pair hidden', $svc()->list($ublocker, 'inbox', null)['conversations'] === []);
$blocks->unblock($ublocker, $pid('ubd'));
$s = $svc();
check('unblock restores conversation for both', count($s->list($ublocker, 'inbox', null)['conversations']) === 1 && count($s->list($ublocked, 'inbox', null)['conversations']) === 1 && $s->unread($ublocker)['unread'] === 1);

// Žádost se přesune do konverzací i po vzniku přátelství.
$fa = $user('fra');
$fb = $user('frb');
$msg->send($fa, $pid('frb'), 'fr-1', 'Ahoj');
check('request before friendship', $svc()->list($fb, 'requests', null)['requests'] === 1);
$friends($fa, $fb);
$s = $svc();
$fl = $s->list($fb, 'inbox', null);
check('friendship promotes request to inbox', count($fl['conversations']) === 1 && $fl['conversations'][0]['state'] === 'active' && $fl['requests'] === 0);

// Žádost doručená znovu po 30 dnech se při sledování zase přesune (declined_at se při novém doručení maže).
$ra = $user('rda');
$rb = $user('rdb');
$msg->send($ra, $pid('rdb'), 'rd-1', 'Stará');
$s = $svc();
$s->decline($rb, $s->list($rb, 'requests', null)['conversations'][0]['id']);
$social->query('UPDATE social_conversation_members SET declined_at = ? WHERE user_id = ?', [gmdate('Y-m-d H:i:s', time() - 31 * 86400), $rb]);
$msg->send($ra, $pid('rdb'), 'rd-2', 'Nová');
check('redelivered request is visible again', $svc()->list($rb, 'requests', null)['requests'] === 1);
$follows($rb, $ra);
$s = $svc();
$rl = $s->list($rb, 'inbox', null);
check('redelivered request promotes on follow', count($rl['conversations']) === 1 && $rl['conversations'][0]['state'] === 'active' && $s->list($rb, 'requests', null)['requests'] === 0);

// hide() na příchozí žádosti = smazání žádosti; accept() na skryté žádosti ji vrátí.
$ha = $user('hia');
$hb = $user('hib');
$msg->send($ha, $pid('hib'), 'hi-1', 'Ahoj');
$s = $svc();
$hiUuid = $s->list($hb, 'requests', null)['conversations'][0]['id'];
$s->hide($hb, $hiUuid);
check('hide on incoming request sets declined_at', $social->fetch('SELECT declined_at FROM social_conversation_members WHERE user_id = ?', [$hb])['declined_at'] !== null);
check('hide on incoming request: sender blocked for 30 days', throwsWith(fn () => $s->send($ha, $pid('hib'), 'hi-2', 'Haló?'), 'Počkej, až hráč žádost přijme.'));
$social->query('UPDATE social_conversation_members SET declined_at = ? WHERE user_id = ?', [gmdate('Y-m-d H:i:s', time() - 31 * 86400), $hb]);
check('hide on incoming request: sender can retry after 30 days', !throws(fn () => $s->send($ha, $pid('hib'), 'hi-3', 'Znovu')));
$ca = $user('hca');
$cb = $user('hcb');
$msg->send($ca, $pid('hcb'), 'hc-1', 'Ahoj');
$s = $svc();
$hcUuid = $s->list($cb, 'requests', null)['conversations'][0]['id'];
$s->hide($cb, $hcUuid);
$s->accept($cb, $hcUuid);
$acc = $s->list($cb, 'inbox', null);
check('accept on hidden request restores it with history', count($acc['conversations']) === 1 && $acc['conversations'][0]['state'] === 'active' && count($s->messages($cb, $hcUuid, null, null)['messages']) === 1);

// Safety Shield: lexikon, sankce, limity, nahlášení.
$sa = $user('sfa');
$sb = $user('sfb');
$lex = throws(fn () => $msg->send($sa, $pid('sfb'), 'sf-1', 'Ty jsi ale kokot'), App\Safety\Exceptions\ContentRejectedException::class);
check('lexicon: forbidden word rejected', $lex);
check('lexicon: nothing stored', (int) $social->query('SELECT COUNT(*) FROM social_messages WHERE author_id = ' . $sa)->fetchColumn() === 0 && $social->fetch('SELECT 1 FROM social_conversations WHERE user_low = ? OR user_high = ?', [$sa, $sa]) === null);
check('lexicon: clean text passes', !throws(fn () => $msg->send($sa, $pid('sfb'), 'sf-2', 'Ahoj, dáme zápas?')));

$ban = $user('sfban');
$bf = $user('sfbf');
$friends($ban, $bf);
$social->insert('user_restrictions', ['public_id' => App\Safety\Strikes\StrikeService::uuid(), 'user_id' => $ban, 'type' => 'publish_ban', 'reason' => 'test', 'ends_at' => gmdate('Y-m-d H:i:s', time() + 3600)]);
check('publish_ban: send refused', throws(fn () => $msg->send($ban, $pid('sfbf'), 'sf-3', 'Ahoj'), App\Safety\Exceptions\RestrictedException::class));
check('publish_ban: nothing stored', (int) $social->query('SELECT COUNT(*) FROM social_messages WHERE author_id = ' . $ban)->fetchColumn() === 0);

// Konkrétní limity: vlastní instance Shieldu s přísnými hodnotami, po testu se vrací volná.
$strict = new App\Safety\SafetySettings($social);
$strict->set('rate_message_requests_per_day', 2, null);
$strict->set('rate_messages_per_minute', 3, null);
$strictShield = new App\Safety\SafetyShield($social, $main, $strict, new Tests\Safety\FakeModeration());
$limited = new MessageService(new MessageRepository($social), new SocialPeople($main), $strictShield);
$ra = $user('sfra');
$r1 = $user('sfr1');
$r2 = $user('sfr2');
$r3 = $user('sfr3');
$limited->send($ra, $pid('sfr1'), 'rl-1', 'Ahoj');
$limited->send($ra, $pid('sfr2'), 'rl-2', 'Ahoj');
check('request limit: third new request limited', throws(fn () => $limited->send($ra, $pid('sfr3'), 'rl-3', 'Ahoj'), App\Safety\Exceptions\RateLimitedException::class));
check('request limit: refused request stored nothing', $social->fetch('SELECT 1 FROM social_messages WHERE author_id = ? AND client_id = ?', [$ra, 'rl-3']) === null);
$hits = static fn (int $uid, string $action): int => (int) ($social->fetch('SELECT COALESCE(SUM(hits), 0) AS h FROM moderation_rate_counters WHERE user_id = ? AND action = ?', [$uid, $action])['h'] ?? 0);
$before = $hits($ra, 'message_request');
$limited->send($ra, $pid('sfr1'), 'rl-1', 'Ahoj');
check('request limit: retry with same client_id does not count', $hits($ra, 'message_request') === $before && $before === 2);
// Odmítnutá pravidly (druhá zpráva před přijetím) se do limitu nezapočítá.
$m0 = $hits($ra, 'message_m');
check('rules refusal: second message refused', throws(fn () => $limited->send($ra, $pid('sfr1'), 'rl-4', 'Haló?')));
check('rules refusal: no rate hit', $hits($ra, 'message_m') === $m0 && $hits($ra, 'message_request') === 2);
// Odpověď a zprávy v přijaté konverzaci nejsou žádosti; minutový limit platí.
$mf = $user('sfm1');
$mg = $user('sfm2');
$friends($mf, $mg);
$limited->send($mf, $pid('sfm2'), 'rm-1', 'a');
$limited->send($mf, $pid('sfm2'), 'rm-2', 'b');
$limited->send($mf, $pid('sfm2'), 'rm-3', 'c');
check('minute limit: fourth message limited', throws(fn () => $limited->send($mf, $pid('sfm2'), 'rm-4', 'd'), App\Safety\Exceptions\RateLimitedException::class));
check('friends messages are not requests', $hits($mf, 'message_request') === 0);
$strict->set('rate_message_requests_per_day', 100000, null);
$strict->set('rate_messages_per_minute', 100000, null);

// Nahlášení zprávy.
$da = $user('sfda');
$db_ = $user('sfdb');
$sent = $msg->send($da, $pid('sfdb'), 'rp-1', 'Nabízím sázky na zápasy');
$reports = new App\Safety\Community\ReportService(App\Safety\SafetyShield::instance());
check('report message passes', !throws(fn () => $reports->report($db_, 'message', $sent['message']['id'], 'spam', '')));
check('report stored', $social->fetch("SELECT 1 FROM moderation_reports WHERE content_type = 'message' AND content_id = ? AND reporter_id = ?", [$sent['message']['id'], $db_]) !== null);
$outsider = $user('sfout');
check('report by non-participant refused', throwsWith(fn () => $reports->report($outsider, 'message', $sent['message']['id'], 'spam', ''), 'Obsah neexistuje.'));
check('report own message refused', throws(fn () => $reports->report($da, 'message', $sent['message']['id'], 'spam', '')));
$adapter = App\Safety\SafetyShield::instance()->adapter('message');
check('adapter: author', $adapter->authorOf($sent['message']['id']) === $da);
check('adapter: describe text', str_contains($adapter->describe($sent['message']['id'], null)['text'], 'Nabízím sázky'));
$adapter->apply($sent['message']['id'], 'APPROVED', null);
check('adapter: public state keeps message', $social->fetch('SELECT deleted_at FROM social_messages WHERE uuid = ?', [$sent['message']['id']])['deleted_at'] === null);
$adapter->apply($sent['message']['id'], 'REMOVED', null);
$row = $social->fetch('SELECT deleted_at, moderation_state FROM social_messages WHERE uuid = ?', [$sent['message']['id']]);
check('adapter: removed state hides message', $row['deleted_at'] !== null && $row['moderation_state'] === 'REMOVED');
$adapter->apply($sent['message']['id'], 'APPROVED', null);
$row = $social->fetch('SELECT deleted_at, moderation_state FROM social_messages WHERE uuid = ?', [$sent['message']['id']]);
check('adapter: approve restores moderation-hidden message', $row['deleted_at'] === null && $row['moderation_state'] === 'APPROVED');
$dc = $user('sfdc');
$friends($da, $dc);
$own = $msg->send($da, $pid('sfdc'), 'rp-2', 'Smazu to sám');
$msg->deleteMessage($da, $own['message']['id']);
$adapter->apply($own['message']['id'], 'REMOVED', null);
$adapter->apply($own['message']['id'], 'APPROVED', null);
check('adapter: user-deleted message stays deleted after approve', $social->fetch('SELECT deleted_at FROM social_messages WHERE uuid = ?', [$own['message']['id']])['deleted_at'] !== null);
// Moderace zprávu skryje, autor ji pak smaže: pozdější schválení ji nevrátí.
$mhS = $svc();
$mh = $mhS->send($da, $pid('sfdc'), 'rp-3', 'Skryje moderace, pak smažu');
$adapter->apply($mh['message']['id'], 'REMOVED', null);
$mhS->deleteMessage($da, $mh['message']['id']);
$adapter->apply($mh['message']['id'], 'APPROVED', null);
$row = $social->fetch('SELECT deleted_at FROM social_messages WHERE uuid = ?', [$mh['message']['id']]);
check('adapter: author delete after moderation hide survives approve', $row['deleted_at'] !== null);
$mhPage = $mhS->messages($dc, $mh['conversation']['id'], null, null)['messages'];
check('adapter: author-deleted message has no body for reader', end($mhPage)['deleted'] === true && end($mhPage)['body'] === null);

// Push: dedupe 10 s na konverzaci, ztlumení, tělo žádosti, odznak a vlákno.
$pa = $user('sfpa');
$pb = $user('sfpb');
$friends($pa, $pb);
$push = App\Social\SocialPush::make();
App\Social\SocialPush::clearPending();
$first = $msg->send($pa, $pid('sfpb'), 'pp-1', str_repeat('Dlouhá zpráva ', 20));
$push->message($pa, $pb, $first['conversation'], $first['message']['body'], false);
$second = $msg->send($pa, $pid('sfpb'), 'pp-2', 'Druhá hned po ní');
$push->message($pa, $pb, $second['conversation'], $second['message']['body'], false);
$convUuid = $first['conversation']['id'];
check('push: two messages in 10 s = one log row', (int) $social->fetch('SELECT COUNT(*) AS c FROM social_push_log WHERE user_id = ? AND dedupe_key = ?', [$pb, 'msg:' . $convUuid])['c'] === 1);
$queue = App\Social\SocialPush::pending();
check('push: one queued item', count($queue) === 1);
check('push: type social.message', ($queue[0][3] ?? '') === 'social.message');
check('push: title is sender name', ($queue[0][1] ?? '') === 'Sfpa Test');
check('push: body shortened to 100', mb_strlen((string) ($queue[0][2] ?? '')) <= 100 && str_ends_with((string) ($queue[0][2] ?? ''), '…'));
check('push: data has thread and conversation', ($queue[0][4]['threadId'] ?? '') === $convUuid && ($queue[0][4]['conversationId'] ?? '') === $convUuid);
check('push: data has sender publicId', ($queue[0][4]['senderPublicId'] ?? '') === $pid('sfpa'));
check('push: badge counts unread conversation', ($queue[0][4]['badge'] ?? '') === '1');
App\Social\SocialPush::clearPending();

// Ztlumená konverzace nic nezařadí (a nezapíše dedupe).
$pc = $user('sfpc');
$friends($pa, $pc);
$mute = $msg->send($pa, $pid('sfpc'), 'pp-3', 'Ahoj');
$msg->setMuted($pc, $mute['conversation']['id'], true);
$push->message($pa, $pc, $mute['conversation'], 'Ahoj', false);
check('push: muted conversation queues nothing', App\Social\SocialPush::pending() === []);

// Žádost: pevné tělo bez textu zprávy, odznak bez žádostí.
$pd = $user('sfpd');
$req = $msg->send($pa, $pid('sfpd'), 'pp-4', 'Tajný text cizince');
check('push: request is outgoing request', $req['conversation']['outgoingRequest'] === true);
$push->message($pa, $pd, $req['conversation'], 'Tajný text cizince', true);
$queue = App\Social\SocialPush::pending();
check('push: request body fixed', ($queue[0][2] ?? '') === 'Chce ti poslat zprávu.');
check('push: request type', ($queue[0][3] ?? '') === 'social.message_request');
check('push: request does not raise badge', ($queue[0][4]['badge'] ?? '') === '0');
App\Social\SocialPush::clearPending();


// Odznak je u každého pushe stejný: upozornění + nepřečtené konverzace (žádosti ne, ztlumené ano).
$ba = $user('sfba');
$bb = $user('sfbb');
$friends($ba, $bb);
$bm = $msg->send($ba, $pid('sfbb'), 'pb-1', 'Ahoj');
$msg->setMuted($bb, $bm['conversation']['id'], true);
$notifyUnread = (new App\Social\SocialNotifications($social, new SocialPeople($main)))->list($bb)['unread'];
check('badgeFor = notifications + unread conversations (muted counts)', $push->badgeFor($bb) === $notifyUnread + 1);
App\Social\SocialPush::clearPending();
$push->liked($ba, ['author_id' => $bb, 'uuid' => '0b0b0b0b-0000-4000-8000-000000000001'], null, false);
$queue = App\Social\SocialPush::pending();
check('like push carries unread conversations in badge', count($queue) === 1 && ($queue[0][4]['badge'] ?? '') === (string) ($notifyUnread + 1));
App\Social\SocialPush::clearPending();

// Soukromý hráč napsal první: cizí příjemce mu smí odpovědět; jiný cizí hráč pořád ne.
$pa = $user('pva', 'private');
$pb = $user('pvb');
$pc = $user('pvc');
$pvS = new MessageService(new MessageRepository($social), new SocialPeople($main));
$pvFirst = $pvS->send($pa, $pid('pvb'), 'pv-1', 'Ahoj, zahrajem si?');
check('private sender: request to stranger', $pvFirst['conversation']['state'] === 'request');
check('private sender: stranger can reply (with)', $pvS->with($pb, $pid('pva'))['canMessage'] === true);
$pvReply = $pvS->send($pb, $pid('pva'), 'pv-2', 'Jasně');
check('private sender: stranger reply accepts', $pvReply['conversation']['state'] === 'active');
check('private sender: other stranger still refused', $pvS->with($pc, $pid('pva'))['reason'] === 'private' && throws(fn () => $pvS->send($pc, $pid('pva'), 'pv-3', 'Ahoj')));
// Přijetí tlačítkem a pak psaní.
$pd = $user('pvd');
$pvS->send($pa, $pid('pvd'), 'pv-4', 'Ahoj');
$pvConv = $pvS->with($pd, $pid('pva'))['conversation']['id'];
$pvS->accept($pd, $pvConv);
check('private sender: accept then write', $pvS->send($pd, $pid('pva'), 'pv-5', 'Díky')['conversation']['state'] === 'active');

// client_id znovu použité pro jiného příjemce: 422, ne cizí zpráva.
$ra = $user('rca');
$rb = $user('rcb');
$rc = $user('rcc');
$friends($ra, $rb);
$friends($ra, $rc);
$rcS = new MessageService(new MessageRepository($social), new SocialPeople($main));
$rcFirst = $rcS->send($ra, $pid('rcb'), 'rc-1', 'Ahoj B');
check('client_id replay same pair returns original', $rcS->send($ra, $pid('rcb'), 'rc-1', 'Ahoj B')['message']['id'] === $rcFirst['message']['id']);
check('client_id replay other recipient refused', throws(fn () => $rcS->send($ra, $pid('rcc'), 'rc-1', 'Ahoj C')));
check('client_id replay other recipient: no message to C', $rcS->with($ra, $pid('rcc'))['conversation'] === null);

// Kdy byl hráč naposledy aktivní: jen přijatá konverzace a jen když to mají zapnuté oba.
$token = static function (int $userId, ?string $lastUsed) use ($main): void {
    $main->insert('api_tokens', ['user_id' => $userId, 'token_hash' => bin2hex(random_bytes(32)), 'name' => 'test', 'last_used_at' => $lastUsed, 'expires_at' => gmdate('Y-m-d H:i:s', time() + 86400)]);
};
$laS = new MessageService(new MessageRepository($social), new SocialPeople($main));
$laSettings = new App\Social\SocialService(new App\Social\SocialRepository($social), new SocialPeople($main), new App\Social\SocialPhotoStorage());
$la = $user('laa');
$lb = $user('lab');
$friends($la, $lb);
$token($lb, '2026-12-14 10:00:00');
$token($lb, '2026-12-14 11:30:00');
$token($lb, null);
$token($la, '2026-12-14 09:00:00');
$laFirst = $laS->send($la, $pid('lab'), 'la-1', 'Ahoj');
check('last active: active conversation shows latest token use', $laFirst['conversation']['state'] === 'active' && $laFirst['conversation']['lastActiveAt'] === '2026-12-14T11:30:00Z');
check('last active: other side sees mine', $laS->with($lb, $pid('laa'))['conversation']['lastActiveAt'] === '2026-12-14T09:00:00Z');
$laList = array_values(array_filter($laS->list($la, 'inbox', null)['conversations'], fn (array $c): bool => $c['id'] === $laFirst['conversation']['id']));
check('last active: list carries it', ($laList[0]['lastActiveAt'] ?? null) === '2026-12-14T11:30:00Z');
check('last active: messages carries it', $laS->messages($la, $laFirst['conversation']['id'], null, null)['conversation']['lastActiveAt'] === '2026-12-14T11:30:00Z');
check('settings: activity default on', $laSettings->settings($lb)['activity'] === true);
// Druhý to vypne: nevidím ho já, a on nevidí mě.
$offSaved = $laSettings->saveSettings($lb, ['activity' => false]);
check('settings: activity saved off', $offSaved['activity'] === false && $laSettings->settings($lb)['activity'] === false && $offSaved['reposts'] === true);
check('last active: other off -> null', $laS->with($la, $pid('lab'))['conversation']['lastActiveAt'] === null);
check('last active: viewer off -> null', $laS->with($lb, $pid('laa'))['conversation']['lastActiveAt'] === null);
$laList = array_values(array_filter($laS->list($la, 'inbox', null)['conversations'], fn (array $c): bool => $c['id'] === $laFirst['conversation']['id']));
check('last active: list null when other off', array_key_exists('lastActiveAt', $laList[0] ?? []) && $laList[0]['lastActiveAt'] === null);
check('settings: activity back on', $laSettings->saveSettings($lb, ['activity' => 'true'])['activity'] === true);
check('last active: back on shows again', $laS->with($la, $pid('lab'))['conversation']['lastActiveAt'] === '2026-12-14T11:30:00Z');
$laSettings->saveSettings($la, ['activity' => false]);
check('last active: my own switch off hides theirs', $laS->with($la, $pid('lab'))['conversation']['lastActiveAt'] === null);
$laSettings->saveSettings($la, ['activity' => true]);
// Žádost (oba směry) nic neukazuje.
$lc = $user('lac');
$token($lc, '2026-12-14 11:00:00');
$laReq = $laS->send($la, $pid('lac'), 'la-2', 'Ahoj cizinče');
check('last active: outgoing request -> null', $laReq['conversation']['state'] === 'request' && $laReq['conversation']['lastActiveAt'] === null);
check('last active: incoming request -> null', $laS->with($lc, $pid('laa'))['conversation']['lastActiveAt'] === null);
$laReqs = $laS->list($lc, 'requests', null)['conversations'];
check('last active: requests list -> null', $laReqs !== [] && array_reduce($laReqs, fn (bool $ok, array $c): bool => $ok && $c['lastActiveAt'] === null, true));
// Bez tokenu = neznámé.
$ld = $user('lad');
$friends($la, $ld);
check('last active: never used token -> null', $laS->send($la, $pid('lad'), 'la-3', 'Ahoj')['conversation']['lastActiveAt'] === null);

// ===== Hlášení aplikace: „Aktivní teď“ jen v popředí, „před…“ od odchodu do pozadí =====
$acConv = static fn (int $viewer, string $otherName): array => $laS->with($viewer, $pid($otherName))['conversation'];
check('activity: old token -> not now', $acConv($la, 'lab')['activeNow'] === false && $acConv($la, 'lab')['lastActiveAt'] === '2026-12-14T11:30:00Z');
$laS->reportActivity($lb, true);
$acNow = $acConv($la, 'lab');
check('activity: foreground -> active now', $acNow['activeNow'] === true && abs(strtotime($acNow['lastActiveAt']) - time()) <= 2);
$laS->reportActivity($lb, false);
$acLeft = $social->fetch('SELECT seen_at FROM social_activity WHERE user_id = ?', [$lb])['seen_at'];
$acBg = $acConv($la, 'lab');
check('activity: background -> since leaving', $acBg['activeNow'] === false && $acBg['lastActiveAt'] === gmdate('Y-m-d\TH:i:s\Z', strtotime($acLeft . ' UTC')));
check('activity: report beats newer token', $acBg['lastActiveAt'] !== '2026-12-14T11:30:00Z');
$laS->reportActivity($lb, true);
$social->query('UPDATE social_activity SET seen_at = ? WHERE user_id = ?', [gmdate('Y-m-d H:i:s', time() - MessageService::FOREGROUND_GRACE - 30), $lb]);
$acStale = $acConv($la, 'lab');
check('activity: killed app (no heartbeat) -> not now, last heartbeat', $acStale['activeNow'] === false && strtotime($acStale['lastActiveAt']) <= time() - MessageService::FOREGROUND_GRACE - 29);
$laS->reportActivity($lb, true);
$laSettings->saveSettings($lb, ['activity' => false]);
check('activity: hidden -> nothing', $acConv($la, 'lab')['activeNow'] === false && $acConv($la, 'lab')['lastActiveAt'] === null);
$laSettings->saveSettings($lb, ['activity' => true]);
$laList = array_values(array_filter($laS->list($la, 'inbox', null)['conversations'], fn (array $c): bool => $c['id'] === $laFirst['conversation']['id']));
check('activity: list carries activeNow', ($laList[0]['activeNow'] ?? null) === true);
// Starší aplikace bez hlášení: čerstvý token je „teď“.
$aca = $user('aca');
$acb = $user('acb');
$friends($aca, $acb);
$token($acb, gmdate('Y-m-d H:i:s', time() - 60));
$acOld = $laS->send($aca, $pid('acb'), 'ac-1', 'Ahoj')['conversation'];
check('activity: fresh token without reports -> now', $acOld['state'] === 'active' && $acOld['activeNow'] === true);

// ===== V chatu a píše: obnovuje se dotazem na zprávy a „píšu“, po pár sekundách vyprší =====
$prS = new MessageService(new MessageRepository($social), new SocialPeople($main));
$pra = $user('pra');
$prb = $user('prb');
$friends($pra, $prb);
$prUuid = $prS->send($pra, $pid('prb'), 'pr-1', 'Ahoj')['conversation']['id'];
$prc = $user('prc');
$prConvId = (int) $social->fetch('SELECT id FROM social_conversations WHERE uuid = ?', [$prUuid])['id'];
$prAge = static function (int $userId, string $column, int $seconds) use ($social, $prConvId): void {
    $social->query("UPDATE social_conversation_members SET {$column} = ? WHERE conversation_id = ? AND user_id = ?",
        [gmdate('Y-m-d H:i:s', time() - $seconds) . '.000', $prConvId, $userId]);
};
$social->query('UPDATE social_conversation_members SET chat_seen_at = NULL, typing_at = NULL WHERE conversation_id = ?', [$prConvId]);
check('presence: nobody in chat yet', $prS->messages($pra, $prUuid, null, null)['presence'] === ['inChat' => false, 'typing' => false]);
check('presence: other sees me after my poll', $prS->messages($prb, $prUuid, null, null)['presence'] === ['inChat' => true, 'typing' => false]);
$prS->presence($prb, $prUuid, true, false);
check('presence: typing shows', $prS->messages($pra, $prUuid, null, null)['presence'] === ['inChat' => true, 'typing' => true]);
$prS->presence($prb, $prUuid, false, false);
check('presence: stopped typing', $prS->messages($pra, $prUuid, null, null)['presence'] === ['inChat' => true, 'typing' => false]);
$prS->presence($prb, $prUuid, true, false);
$prAge($prb, 'typing_at', MessageService::TYPING_SECONDS + 2);
check('presence: stale typing expires', $prS->messages($pra, $prUuid, null, null)['presence']['typing'] === false);
$prAge($prb, 'chat_seen_at', MessageService::PRESENCE_SECONDS + 2);
check('presence: stale visit expires', $prS->messages($pra, $prUuid, null, null)['presence'] === ['inChat' => false, 'typing' => false]);
$prS->messages($prb, $prUuid, null, null);
$prS->presence($prb, $prUuid, false, true);
$prS->messages($prb, $prUuid, null, null, null, true);
check('presence: peek does not enter the chat', $prS->messages($pra, $prUuid, null, null)['presence']['inChat'] === false);
check('presence: leave clears at once', $prS->messages($pra, $prUuid, null, null)['presence'] === ['inChat' => false, 'typing' => false]);
$prS->presence($prb, $prUuid, true, false);
$laSettings->saveSettings($prb, ['activity' => false]);
check('presence: other hides activity -> nothing', $prS->messages($pra, $prUuid, null, null)['presence'] === ['inChat' => false, 'typing' => false]);
$laSettings->saveSettings($prb, ['activity' => true]);
$laSettings->saveSettings($pra, ['activity' => false]);
check('presence: my activity off hides theirs', $prS->messages($pra, $prUuid, null, null)['presence'] === ['inChat' => false, 'typing' => false]);
$laSettings->saveSettings($pra, ['activity' => true]);
check('presence: non-participant refused', throws(fn () => $prS->presence($prc, $prUuid, true, false), SocialNotFound::class));
// Žádost (neschválená konverzace) nic neukazuje.
$prReqUuid = $prS->send($pra, $pid('prc'), 'pr-2', 'Ahoj cizinče')['conversation']['id'];
$prS->presence($prc, $prReqUuid, true, false);
check('presence: request shows nothing', $prS->messages($pra, $prReqUuid, null, null)['presence'] === ['inChat' => false, 'typing' => false]);

// ===== Odpověď, úprava, smazání jen pro mě, „změněno od“ =====
$xS = new MessageService(new MessageRepository($social), new SocialPeople($main));
$xa = $user('xra');
$xb = $user('xrb');
$xc = $user('xrc');
$friends($xa, $xb);
$friends($xa, $xc);
$x1 = $xS->send($xa, $pid('xrb'), 'x-1', 'Ahoj, jak se máš? ' . str_repeat('dlouhý text ', 20));
$xUuid = $x1['conversation']['id'];
$xOther = $xS->send($xa, $pid('xrc'), 'x-c1', 'Ahoj C');
// Odpověď: stejná konverzace ano, jiná 422.
$x2 = $xS->send($xb, $pid('xra'), 'x-2', 'Dobře', $x1['message']['id']);
check('reply: payload carries quote', ($x2['message']['replyTo']['id'] ?? null) === $x1['message']['id'] && $x2['message']['replyTo']['mine'] === false
    && $x2['message']['replyTo']['deleted'] === false && mb_strlen((string) $x2['message']['replyTo']['body']) === 140
    && $x2['message']['replyTo']['authorName'] === 'Xra Test');
check('reply: other conversation refused', throwsWith(fn () => $xS->send($xb, $pid('xra'), 'x-3', 'Ne', $xOther['message']['id']), 'Citovaná zpráva neexistuje.'));
check('reply: unknown uuid refused', throws(fn () => $xS->send($xb, $pid('xra'), 'x-4', 'Ne', '00000000-0000-4000-8000-000000000000')));
check('reply: refused stores nothing', $social->fetch('SELECT 1 FROM social_messages WHERE author_id = ? AND client_id IN (\'x-3\', \'x-4\')', [$xb]) === null);
$xView = $xS->messages($xa, $xUuid, null, null)['messages'];
check('reply: author sees quote of own message as mine', end($xView)['replyTo']['mine'] === true && end($xView)['replyTo']['authorName'] === null);
check('plain message: no reply, not edited', $xView[0]['replyTo'] === null && $xView[0]['edited'] === false);

// changedSince: značka z prvního načtení, po úpravě a smazání se starší zprávy vrátí v `changed`.
$xFirst = $xS->messages($xb, $xUuid, null, null);
check('changedSince: token returned', preg_match('/^t\d+$/', $xFirst['changedSince']) === 1 && $xFirst['changed'] === []);
$xLast = end($xFirst['messages'])['cursor'];
$x5 = $xS->send($xa, $pid('xrb'), 'x-5', 'Překlep');
// Úprava: jen autor, do 15 min, stejný lexikon.
check('edit: non-author refused', throwsWith(fn () => $xS->edit($xb, $x5['message']['id'], 'Hack'), 'Upravit jde jen vlastní zprávu.'));
check('edit: non-participant not found', throws(fn () => $xS->edit($xc, $x5['message']['id'], 'Hack'), SocialNotFound::class));
check('edit: lexicon refusal', throws(fn () => $xS->edit($xa, $x5['message']['id'], 'Ty jsi ale kokot'), App\Safety\Exceptions\ContentRejectedException::class));
check('edit: empty refused with send text', throwsWith(fn () => $xS->edit($xa, $x5['message']['id'], '   '), 'Zpráva je prázdná.'));
check('edit: too long refused', throws(fn () => $xS->edit($xa, $x5['message']['id'], str_repeat('a', 1001))));
$convBefore = $social->fetch('SELECT last_message_id, last_message_at FROM social_conversations WHERE uuid = ?', [$xUuid]);
$unreadBefore = $xS->unread($xb);
$xEdited = $xS->edit($xa, $x5['message']['id'], 'Opraveno');
check('edit: payload', $xEdited['message']['body'] === 'Opraveno' && $xEdited['message']['edited'] === true && $xEdited['message']['id'] === $x5['message']['id']);
check('edit: conversation order unchanged', $social->fetch('SELECT last_message_id, last_message_at FROM social_conversations WHERE uuid = ?', [$xUuid]) === $convBefore);
check('edit: unread unchanged', $xS->unread($xb) === $unreadBefore);
$xHist = $social->fetchAll('SELECT body FROM social_message_edits WHERE message_id = ?', [$x5['message']['cursor']]);
check('edit: history stored', count($xHist) === 1 && $xHist[0]['body'] === 'Překlep');
$xS->edit($xa, $x5['message']['id'], 'Opraveno');
check('edit: same text no new history', (int) $social->query('SELECT COUNT(*) FROM social_message_edits WHERE message_id = ' . (int) $x5['message']['cursor'])->fetchColumn() === 1);
$xDesc = App\Safety\SafetyShield::instance()->adapter('message')->describe($x5['message']['id'], null)['text'];
check('edit: adapter describe shows original and current', str_contains($xDesc, 'Překlep') && str_contains($xDesc, 'Aktuální znění:') && str_contains($xDesc, 'Opraveno'));
// Odpověď na x1 je v konverzaci; smazání x1 autorem „změní“ i odpověď (náhled citace).
$xS->deleteMessage($xa, $x1['message']['id']);
$xPoll = $xS->messages($xb, $xUuid, $xLast, null, $xFirst['changedSince']);
$xById = [];
foreach ($xPoll['changed'] as $m) {
    $xById[$m['id']] = $m;
}
check('changedSince: after still returns only new', count($xPoll['messages']) === 1 && $xPoll['messages'][0]['id'] === $x5['message']['id'] && $xPoll['messages'][0]['body'] === 'Opraveno');
check('changedSince: edit returned', ($xById[$x5['message']['id']]['body'] ?? null) === 'Opraveno' && $xById[$x5['message']['id']]['edited'] === true);
check('changedSince: delete returned', ($xById[$x1['message']['id']]['deleted'] ?? null) === true && $xById[$x1['message']['id']]['body'] === null);
check('changedSince: reply quoting deleted message returned', ($xById[$x2['message']['id']]['replyTo']['deleted'] ?? null) === true && $xById[$x2['message']['id']]['replyTo']['body'] === null);
check('changedSince: invalid token ignored', $xS->messages($xb, $xUuid, $xLast, null, 'garbage')['changed'] === []);
check('changedSince: without token no changed', $xS->messages($xb, $xUuid, $xLast, null)['changed'] === []);
$xFuture = 't' . ((int) (microtime(true) * 1000) + 60000);
check('changedSince: nothing changed later', $xS->messages($xb, $xUuid, $xLast, null, $xFuture)['changed'] === []);
check('old after: unchanged without token', array_column($xS->messages($xb, $xUuid, $xFirst['messages'][0]['cursor'], null)['messages'], 'id') === [$x2['message']['id'], $x5['message']['id']]);
check('edit: deleted refused', throwsWith(fn () => $xS->edit($xa, $x1['message']['id'], 'Zpět'), 'Smazanou zprávu nejde upravit.'));
// Po 15 minutách už nejde upravit (zpráva backdatovaná v DB).
$x6 = $xS->send($xa, $pid('xrb'), 'x-6', 'Stará');
$social->query('UPDATE social_messages SET created_at = ? WHERE uuid = ?', [gmdate('Y-m-d H:i:s', time() - MessageService::EDIT_WINDOW + 30), $x6['message']['id']]);
check('edit: within 15 min passes', !throws(fn () => $xS->edit($xa, $x6['message']['id'], 'Stará upravená')));
$social->query('UPDATE social_messages SET created_at = ? WHERE uuid = ?', [gmdate('Y-m-d H:i:s', time() - MessageService::EDIT_WINDOW - 5), $x6['message']['id']]);
check('edit: after 15 min refused', throwsWith(fn () => $xS->edit($xa, $x6['message']['id'], 'Pozdě'), 'Zprávu už nejde upravit.'));
check('delete for everyone: no time limit', !throws(fn () => $xS->deleteMessage($xa, $x6['message']['id'])));
// Úprava se počítá do minutového limitu zpráv.
$xStrict = new App\Safety\SafetySettings($social);
$xStrict->set('rate_messages_per_minute', 1, null);
$xLimited = new MessageService(new MessageRepository($social), new SocialPeople($main), new App\Safety\SafetyShield($social, $main, $xStrict, new Tests\Safety\FakeModeration()));
$xd = $user('xrd');
$xe = $user('xre');
$friends($xd, $xe);
$xR = $xLimited->send($xd, $pid('xre'), 'x-r1', 'Jedna');
check('edit: rate limited', throws(fn () => $xLimited->edit($xd, $xR['message']['id'], 'Dvě'), App\Safety\Exceptions\RateLimitedException::class));
check('edit: rate limited stores nothing', $social->fetch('SELECT body FROM social_messages WHERE uuid = ?', [$xR['message']['id']])['body'] === 'Jedna');
$xStrict->set('rate_messages_per_minute', 100000, null);

// Smazání jen pro mě: cizí i vlastní zpráva zůstane mně jako zástupná bublina bez textu, druhý ji vidí dál.
$xFind = static function (array $list, string $id): ?array {
    foreach ($list as $m) {
        if ($m['id'] === $id) {
            return $m;
        }
    }

    return null;
};
$x7 = $xS->send($xb, $pid('xra'), 'x-7', 'Poslední od B');
$hTok = $xS->messages($xa, $xUuid, null, null)['changedSince'];
check('hide: non-participant not found', throws(fn () => $xS->hideMessage($xc, $x7['message']['id']), SocialNotFound::class));
$xS->hideMessage($xa, $x7['message']['id']);
$xS->hideMessage($xa, $x7['message']['id']);
$xaPage = $xS->messages($xa, $xUuid, null, null);
$xPh = $xFind($xaPage['messages'], $x7['message']['id']);
check('hide: placeholder for me', $xPh !== null && $xPh['hiddenForMe'] === true && $xPh['body'] === null && $xPh['replyTo'] === null
    && $xPh['edited'] === false && $xPh['deleted'] === true && $xPh['updatedAt'] !== null);
check('hide: body never in my payload', !str_contains((string) json_encode($xaPage, JSON_UNESCAPED_UNICODE), 'Poslední od B'));
$xOtherSide = $xFind($xS->messages($xb, $xUuid, null, null)['messages'], $x7['message']['id']);
check('hide: other still sees it normally', ($xOtherSide['hiddenForMe'] ?? null) === false && $xOtherSide['body'] === 'Poslední od B');
$xPoll = $xS->messages($xa, $xUuid, $x6['message']['cursor'], null)['messages'];
check('hide: poll after returns placeholder', count($xPoll) === 1 && $xPoll[0]['hiddenForMe'] === true && $xPoll[0]['body'] === null);
$xOther = $xFind($xS->messages($xa, $xUuid, $x7['message']['cursor'], null, $hTok)['changed'], $x7['message']['id']);
check('hide: changed delivers hide to my other devices', ($xOther['hiddenForMe'] ?? null) === true && $xOther['body'] === null);
check('hide: other side changed not affected', $xFind($xS->messages($xb, $xUuid, $x7['message']['cursor'], null, $hTok)['changed'], $x7['message']['id']) === null);
$xPreview = static function (int $viewer) use ($xS, $xUuid): ?array {
    foreach ($xS->list($viewer, 'inbox', null)['conversations'] as $c) {
        if ($c['id'] === $xUuid) {
            return $c['last'];
        }
    }

    return null;
};
$xLp = $xPreview($xa);
check('hide: list preview shows placeholder for me', ($xLp['id'] ?? null) === $x7['message']['id'] && $xLp['hiddenForMe'] === true && $xLp['body'] === null);
$xLo = $xPreview($xb);
check('hide: list preview unchanged for other', ($xLo['id'] ?? null) === $x7['message']['id'] && $xLo['hiddenForMe'] === false && $xLo['body'] === 'Poslední od B');
$xS->edit($xb, $x7['message']['id'], 'Poslední od B (upraveno)');
$xAfterEdit = $xS->messages($xa, $xUuid, null, null, $xFirst['changedSince']);
$xPhEdited = $xFind($xAfterEdit['changed'], $x7['message']['id']);
check('hide: other side edit stays placeholder for me', ($xPhEdited['hiddenForMe'] ?? null) === true && $xPhEdited['body'] === null && $xPhEdited['edited'] === false
    && !str_contains((string) json_encode($xAfterEdit['changed'], JSON_UNESCAPED_UNICODE), 'Poslední od B'));
$x8 = $xS->send($xa, $pid('xrb'), 'x-8', 'Odpověď na skrytou', $x7['message']['id']);
check('hide: reply to hidden-for-me allowed, preview shown', ($x8['message']['replyTo']['body'] ?? null) === 'Poslední od B (upraveno)');
$xS->hideMessage($xb, $x5['message']['id']);
check('hide: own message hidden only for me', ($xFind($xS->messages($xa, $xUuid, null, null)['messages'], $x5['message']['id'])['hiddenForMe'] ?? null) === false
    && ($xFind($xS->messages($xb, $xUuid, null, null)['messages'], $x5['message']['id'])['hiddenForMe'] ?? null) === true);

// ===== Opravy z revize: plná stránka změn, moderace, verze =====
// Čistá funkce značky: neúplná stránka = záložní značka, plná = pozice posledního řádku.
check('token: partial page keeps fallback', MessageService::nextChangedToken([['updated_at' => '2026-12-15 08:00:00.123', 'id' => 5]], 100, 'tX') === 'tX');
check('token: empty keeps fallback', MessageService::nextChangedToken([], 100, 'tX') === 'tX');
$tokFull = MessageService::nextChangedToken([['updated_at' => '2026-12-15 08:00:00.000', 'id' => 1], ['updated_at' => '2026-12-15 08:00:00.123', 'id' => 7]], 2, 'tX');
check('token: full page = last row position', $tokFull === 't' . (strtotime('2026-12-15 08:00:00 UTC') * 1000 + 123) . '.7');
check('token: parse position', MessageService::parseChangedToken($tokFull) === ['at' => '2026-12-15 08:00:00.123', 'id' => 7]);
check('token: parse plain', MessageService::parseChangedToken('t1797321600123') === ['at' => '2026-12-15 08:00:00.123', 'id' => null]);
check('token: parse garbage', MessageService::parseChangedToken('t1.x') === null && MessageService::parseChangedToken(null) === null);
// Víc než 100 změn se stejným časem: druhé kolo vrátí zbytek, nic se nepřeskočí ani nezacyklí.
$ya = $user('yra');
$yb = $user('yrb');
$friends($ya, $yb);
$yFirst = null;
for ($i = 0; $i < 105; $i++) {
    $sentY = $xS->send($ya, $pid('yrb'), 'y-' . $i, 'Zpráva ' . $i);
    $yFirst ??= $sentY;
}
$yUuid = $yFirst['conversation']['id'];
$yStart = $xS->messages($yb, $yUuid, null, null);
$social->query('UPDATE social_messages SET updated_at = ? WHERE conversation_id = (SELECT id FROM social_conversations WHERE uuid = ?)', [MessageRepository::now3(), $yUuid]);
$yLast = end($yStart['messages'])['cursor'];
$yP1 = $xS->messages($yb, $yUuid, $yLast, null, $yStart['changedSince']);
check('full page: first round 100 changes', count($yP1['changed']) === 100 && str_contains($yP1['changedSince'], '.'));
$yP2 = $xS->messages($yb, $yUuid, $yLast, null, $yP1['changedSince']);
$yAll = array_unique(array_merge(array_column($yP1['changed'], 'id'), array_column($yP2['changed'], 'id')));
check('full page: second round returns the rest', count($yP2['changed']) === 5 && count($yAll) === 105);
check('full page: then fallback token', !str_contains($yP2['changedSince'], '.'));
check('token: more flag forces position on partial page', str_contains(MessageService::nextChangedToken([['changed_at' => '2026-12-15 08:00:00.123', 'id' => 5]], 100, 'tX', true), '.5'));
// Dva dotazy (úpravy + moje skrytí) sloučené: 105 upravených a pak 60 z nich skrytých pro yb, bez ztráty i duplicit.
$yIds = array_map('intval', array_column($social->fetchAll('SELECT id FROM social_messages WHERE conversation_id = (SELECT id FROM social_conversations WHERE uuid = ?) ORDER BY id', [$yUuid]), 'id'));
$yTok0 = $xS->messages($yb, $yUuid, null, null)['changedSince'];
$social->query('UPDATE social_messages SET updated_at = ? WHERE conversation_id = (SELECT id FROM social_conversations WHERE uuid = ?)', [MessageRepository::now3(), $yUuid]);
usleep(5000);
foreach (array_slice($yIds, 0, 60) as $hid) {
    (new MessageRepository($social))->hideMessageFor($yb, $hid);
}
$ySeen = [];
$yHiddenSeen = 0;
$yTokN = $yTok0;
for ($round = 0; $round < 5; $round++) {
    $yr = $xS->messages($yb, $yUuid, $yLast, null, $yTokN);
    foreach ($yr['changed'] as $m) {
        $ySeen[$m['id']] = $m['hiddenForMe'];
    }
    $yTokN = $yr['changedSince'];
    if (!str_contains($yTokN, '.')) {
        break;
    }
}
check('two-query changed: all 105 delivered, 60 as hidden', count($ySeen) === 105 && count(array_filter($ySeen)) === 60);
// Moderace skryje / obnoví citovanou zprávu: posune verzi zprávy i odpovědí (náhled citace).
$yQ = $xS->send($yb, $pid('yra'), 'y-q', 'Citace', $yFirst['message']['id']);
$social->query('UPDATE social_messages SET updated_at = NULL WHERE conversation_id = (SELECT id FROM social_conversations WHERE uuid = ?)', [$yUuid]);
$yTok = $xS->messages($ya, $yUuid, null, null)['changedSince'];
$yAdapter = App\Safety\SafetyShield::instance()->adapter('message');
$yAdapter->apply($yFirst['message']['id'], 'REMOVED', null);
$yCh = [];
foreach ($xS->messages($ya, $yUuid, $yQ['message']['cursor'], null, $yTok)['changed'] as $m) {
    $yCh[$m['id']] = $m;
}
check('moderation hide: message in changed', ($yCh[$yFirst['message']['id']]['deleted'] ?? null) === true && $yCh[$yFirst['message']['id']]['updatedAt'] !== null);
check('moderation hide: reply quote refreshed', ($yCh[$yQ['message']['id']]['replyTo']['deleted'] ?? null) === true);
$yAdapter->apply($yFirst['message']['id'], 'APPROVED', null);
$yCh = [];
foreach ($xS->messages($ya, $yUuid, $yQ['message']['cursor'], null, $yTok)['changed'] as $m) {
    $yCh[$m['id']] = $m;
}
check('moderation restore: quote back', ($yCh[$yQ['message']['id']]['replyTo']['body'] ?? null) === 'Zpráva 0' && ($yCh[$yFirst['message']['id']]['deleted'] ?? null) === false);
check('version: updatedAt iso ms', preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/', (string) $yCh[$yFirst['message']['id']]['updatedAt']) === 1);
check('version: untouched message null', $xS->messages($ya, $yUuid, null, null)['messages'][0]['updatedAt'] === null);

// Přílohy: fotka, úspěch, zápas, pozvánka do online zápasu.
$atA = $user('atya');
$atB = $user('atyb');
$atC = $user('atyc');
$friends($atA, $atB);
$atS = new MessageService(new MessageRepository($social), new SocialPeople($main));
$atImg = imagecreatetruecolor(64, 48);
$atTmp = tempnam(sys_get_temp_dir(), 'msgphoto');
imagejpeg($atImg, $atTmp);
$atPhoto = $atS->send($atA, $pid('atyb'), 'at-photo', '  ', null, 'photo', [], ['media' => $atTmp, 'poster' => null]);
check('photo: kind and media url', $atPhoto['message']['kind'] === 'photo'
    && $atPhoto['message']['attachment']['type'] === 'photo'
    && $atPhoto['message']['attachment']['width'] === 64
    && str_ends_with((string) $atPhoto['message']['attachment']['url'], '/media'));
check('photo: fallback body for old apps, no caption', $atPhoto['message']['body'] === '📷 Fotka' && $atPhoto['message']['caption'] === null);
$atFile = $atS->mediaFile($atB, $atPhoto['message']['id'], false);
check('photo: recipient gets file', $atFile !== null && is_file($atFile[0]) && $atFile[1] === 'image/jpeg');
check('photo: stranger gets 404', throws(fn () => $atS->mediaFile($atC, $atPhoto['message']['id'], false), SocialNotFound::class));
check('photo: replay does not store twice', $atS->send($atA, $pid('atyb'), 'at-photo', '', null, 'photo', [], ['media' => $atTmp, 'poster' => null])['message']['id'] === $atPhoto['message']['id']);
check('photo: missing file rejected', throwsWith(fn () => $atS->send($atA, $pid('atyb'), 'at-photo2', '', null, 'photo', [], ['media' => null, 'poster' => null]), 'Chybí fotka'));
check('photo: cannot edit', throwsWith(fn () => $atS->edit($atA, $atPhoto['message']['id'], 'x'), 'textovou'));
check('unknown kind rejected', throwsWith(fn () => $atS->send($atA, $pid('atyb'), 'at-x', 'x', null, 'sticker'), 'Neznámý typ'));
check('text still needs body', throwsWith(fn () => $atS->send($atA, $pid('atyb'), 'at-empty', '  '), 'prázdná'));

$atAch = $atS->send($atA, $pid('atyb'), 'at-ach', 'Koukej!', null, 'achievement', ['achievement' => json_encode(['source' => 'training', 'key' => 'first-180', 'title' => 'První 180', 'detail' => null, 'value' => null, 'date' => '2026-12-01'])]);
check('achievement: attachment and caption', $atAch['message']['attachment']['achievement']['title'] === 'První 180'
    && $atAch['message']['caption'] === 'Koukej!' && $atAch['message']['body'] === "🏆 První 180\nKoukej!");
check('achievement: invalid rejected', throws(fn () => $atS->send($atA, $pid('atyb'), 'at-ach2', '', null, 'achievement', ['achievement' => ['source' => 'nope']])));
$atMatch = $atS->send($atA, $pid('atyb'), 'at-match', '', null, 'match', ['match' => ['title' => '501 · First to 3', 'players' => [['name' => 'Atya', 'score' => 3, 'average' => 61.2, 'winner' => true], ['name' => 'Atyb', 'score' => 1, 'average' => 55.0]]]]);
check('match: snapshot', count($atMatch['message']['attachment']['match']['players']) === 2 && $atMatch['message']['body'] === '🎯 501 · First to 3');
$atReply = $atS->send($atB, $pid('atya'), 'at-reply', 'Pěkný', $atMatch['message']['id']);
check('reply to attachment: preview with kind', $atReply['message']['replyTo']['kind'] === 'match' && $atReply['message']['replyTo']['body'] === '🎯 501 · First to 3');

// Pozvánka: skutečná online lobby v hlavní DB.
$atUser = $main->fetch('SELECT * FROM users WHERE id = ?', [$atA]);
$atLobby = (new App\Repositories\OnlineMatchRepository($main))->create($atUser, App\Services\OnlineX01::lobby(['isPublic' => false, 'startingScore' => 301, 'legsToWin' => 3]));
$atInv = $atS->send($atA, $pid('atyb'), 'at-inv', '', null, 'invite', ['match' => $atLobby['id']]);
check('invite: pending with rules', $atInv['message']['attachment']['status'] === 'pending'
    && $atInv['message']['attachment']['startingScore'] === 301 && $atInv['message']['attachment']['matchId'] === $atLobby['id']);
check('invite: author cannot accept', throwsWith(fn () => $atS->acceptInvite($atA, $atInv['message']['id']), 'není pozvánka'));
check('invite: non-friend refused', throws(fn () => $atS->send($atA, $pid('atyc'), 'at-inv-c', '', null, 'invite', ['match' => $atLobby['id']])));
$atUuid = $atInv['conversation']['id'];
$atTok = $atS->messages($atA, $atUuid, null, null)['changedSince'];
$atAccepted = $atS->acceptInvite($atB, $atInv['message']['id']);
check('invite: accept joins lobby', ($atAccepted['match']['id'] ?? null) === $atLobby['id'] && $atAccepted['message']['attachment']['status'] === 'accepted');
$atChanged = array_column($atS->messages($atA, $atUuid, $atReply['message']['cursor'], null, $atTok)['changed'], null, 'id');
check('invite: sender sees accepted via changed_since', ($atChanged[$atInv['message']['id']]['attachment']['status'] ?? null) === 'accepted');
$main->query("UPDATE matches SET status = 'abandoned', code = NULL WHERE public_id = ?", [$atLobby['id']]);
$atLobby2 = (new App\Repositories\OnlineMatchRepository($main))->create($atUser, App\Services\OnlineX01::lobby(['isPublic' => false]));
$atInv2 = $atS->send($atA, $pid('atyb'), 'at-inv2', '', null, 'invite', ['match' => $atLobby2['id']]);
$atS->declineInvite($atB, $atInv2['message']['id']);
$atList = array_column($atS->messages($atB, $atUuid, null, null)['messages'], null, 'id');
check('invite: declined state', $atList[$atInv2['message']['id']]['attachment']['status'] === 'declined');
$main->query("UPDATE matches SET status = 'abandoned', code = NULL WHERE public_id = ?", [$atLobby2['id']]);
$atLobby3 = (new App\Repositories\OnlineMatchRepository($main))->create($atUser, App\Services\OnlineX01::lobby(['isPublic' => false]));
$atInv3 = $atS->send($atA, $pid('atyb'), 'at-inv3', '', null, 'invite', ['match' => $atLobby3['id']]);
$main->query("UPDATE matches SET status = 'abandoned', code = NULL WHERE public_id = ?", [$atLobby3['id']]);
$atList = array_column($atS->messages($atB, $atUuid, null, null)['messages'], null, 'id');
check('invite: closed lobby is expired', $atList[$atInv3['message']['id']]['attachment']['status'] === 'expired');
// Profil chatu: fotky a videa, hledání.
$atMedia = $atS->media($atB, $atUuid, null);
check('media: photo listed, other kinds not', array_column($atMedia['messages'], 'id') === [$atPhoto['message']['id']] && $atMedia['hasMore'] === false);
check('media: counts on first page', $atS->media($atB, $atUuid, null)['counts'] === ['photo' => 1, 'video' => 0]);
check('media: no counts on later page', !array_key_exists('counts', $atS->media($atB, $atUuid, PHP_INT_MAX)));
check('media: photo filter', array_column($atS->media($atB, $atUuid, null, 'photo')['messages'], 'id') === [$atPhoto['message']['id']]);
check('media: video filter excludes photo', $atS->media($atB, $atUuid, null, 'video')['messages'] === []);
check('media: unknown filter = all', count($atS->media($atB, $atUuid, null, 'sticker')['messages']) === 1);
check('media: before skips newer', $atS->media($atB, $atUuid, $atPhoto['message']['cursor'])['messages'] === []);
check('media: stranger refused', throws(fn () => $atS->media($atC, $atUuid, null), SocialNotFound::class));
$atS->send($atA, $pid('atyb'), 'at-s1', 'Zítra v 18:00 u Matěje, 100% jistota_');
check('search: finds text, newest first', array_column($atS->search($atB, $atUuid, 'matěje', null)['messages'], 'body') === ['Zítra v 18:00 u Matěje, 100% jistota_']);
check('search: accent and case insensitive', count($atS->search($atB, $atUuid, 'MATEJE', null)['messages']) === 1);
check('search: finds caption', array_column($atS->search($atB, $atUuid, 'koukej', null)['messages'], 'id') === [$atAch['message']['id']]);
check('search: % and _ are literal', count($atS->search($atB, $atUuid, '0%', null)['messages']) === 1
    && $atS->search($atB, $atUuid, 'a_b', null)['messages'] === [] && count($atS->search($atB, $atUuid, 'jistota_', null)['messages']) === 1);
check('search: too short finds nothing', $atS->search($atB, $atUuid, ' z ', null) === ['messages' => [], 'hasMore' => false]);
check('search: stranger refused', throws(fn () => $atS->search($atC, $atUuid, 'matěje', null), SocialNotFound::class));
$atHid = $atS->send($atA, $pid('atyb'), 'at-s2', 'Tajný vzkaz Matěje');
$atS->hideMessage($atB, $atHid['message']['id']);
check('search: hidden for me not found', count($atS->search($atB, $atUuid, 'matěje', null)['messages']) === 1
    && count($atS->search($atA, $atUuid, 'matěje', null)['messages']) === 2);
// Hlasová zpráva: M4A, délka a průběh hlasitosti; mezi fotky a videa nepatří.
$atVoiceTmp = tempnam(sys_get_temp_dir(), 'msgvoice');
copy(__DIR__ . '/fixtures/voice.m4a', $atVoiceTmp);
$atVoice = $atS->send($atA, $pid('atyb'), 'at-voice', '', null, 'voice', ['duration_ms' => '1000', 'waveform' => '0,50,100,150,-3'], ['media' => $atVoiceTmp, 'poster' => null]);
check('voice: attachment', $atVoice['message']['kind'] === 'voice'
    && $atVoice['message']['attachment']['type'] === 'voice'
    && $atVoice['message']['attachment']['durationMs'] === 1000
    && $atVoice['message']['attachment']['waveform'] === [0, 50, 100, 100, 0]
    && $atVoice['message']['body'] === '🎤 Hlasová zpráva');
$atVoiceFile = $atS->mediaFile($atB, $atVoice['message']['id'], false);
check('voice: recipient gets audio', $atVoiceFile !== null && is_file($atVoiceFile[0]) && $atVoiceFile[1] === 'audio/mp4');
check('voice: no thumbnail', $atS->mediaFile($atB, $atVoice['message']['id'], true) === null);
check('voice: not in shared media', $atS->media($atB, $atUuid, null)['counts'] === ['photo' => 1, 'video' => 0]);
$atLong = $atS->send($atA, $pid('atyb'), 'at-voice-long', '', null, 'voice', ['duration_ms' => '2000', 'waveform' => implode(',', range(0, 99))], ['media' => __DIR__ . '/fixtures/voice.m4a', 'poster' => null]);
check('voice: long waveform squeezed to 64 bars', count($atLong['message']['attachment']['waveform']) === 64
    && $atLong['message']['attachment']['waveform'][63] === 99);
check('voice: bad waveform dropped', $atS->send($atA, $pid('atyb'), 'at-voice-bad', '', null, 'voice', ['duration_ms' => '900', 'waveform' => '1,x'], ['media' => __DIR__ . '/fixtures/voice.m4a', 'poster' => null])['message']['attachment']['waveform'] === []);
check('voice: too short rejected', throwsWith(fn () => $atS->send($atA, $pid('atyb'), 'at-voice2', '', null, 'voice', ['duration_ms' => '200'], ['media' => __DIR__ . '/fixtures/voice.m4a', 'poster' => null]), 'krátká'));
check('voice: too long rejected', throwsWith(fn () => $atS->send($atA, $pid('atyb'), 'at-voice3', '', null, 'voice', ['duration_ms' => '300001'], ['media' => __DIR__ . '/fixtures/voice.m4a', 'poster' => null]), '5 minut'));
check('voice: missing file rejected', throwsWith(fn () => $atS->send($atA, $pid('atyb'), 'at-voice4', '', null, 'voice', ['duration_ms' => '1000'], ['media' => null, 'poster' => null]), 'Chybí nahrávka'));
check('voice: not audio rejected', throwsWith(fn () => $atS->send($atA, $pid('atyb'), 'at-voice5', '', null, 'voice', ['duration_ms' => '1000'], ['media' => $atTmp, 'poster' => null]), 'M4A'));
foreach ([$atVoice, $atLong] as $atV) {
    $atF = $atS->mediaFile($atA, $atV['message']['id'], false);
    if ($atF !== null) { @unlink($atF[0]); }
}
@unlink($atVoiceTmp);
$atS->deleteMessage($atA, $atPhoto['message']['id']);
check('media: deleted photo gone', $atS->media($atB, $atUuid, null)['messages'] === []);
check('deleted attachment: hidden and file 404', $atS->messages($atB, $atUuid, null, null)['messages'][0]['attachment'] === null
    && throws(fn () => $atS->mediaFile($atB, $atPhoto['message']['id'], false), SocialNotFound::class));
// Úklid: run.php počítá soubory hráčů ve stejné složce (id hráčů se v testovací DB opakují).
@unlink($atFile[0]);
@unlink($atTmp);

echo $failed === 0 ? "{$passed} ok, 0 chyb\n" : "{$passed} ok, {$failed} chyb\n";
exit($failed === 0 ? 0 : 1);
