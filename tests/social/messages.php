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
check('blocked: reason', $msg->with($radek, $pid('pavla'))['reason'] === 'blocked' && $msg->with($pavla, $pid('radek'))['reason'] === 'blocked');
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

echo $failed === 0 ? "{$passed} ok, 0 chyb\n" : "{$passed} ok, {$failed} chyb\n";
exit($failed === 0 ? 0 : 1);
