<?php

declare(strict_types=1);

/**
 * Dartiqo Social: feed, viditelnost, příspěvky všech druhů, lajky, komentáře, nahlášení.
 *   php tests/social/run.php
 *
 * Hlavní DB je testovací kopie ze schema.sql (SOCIAL_MAIN_TEST_DB, výchozí dartiqo_social_main_test),
 * DB Social je SOCIAL_TEST_DB_DATABASE (výchozí dartiqo_social_test). Obě se před během založí znovu.
 */

$root = dirname(__DIR__, 2);
require $root . '/bootstrap.php';

use App\Career\Support\CareerMigrator;
use App\Core\Application;
use App\Core\Database;
use App\Repositories\MatchRepository;
use App\Services\MatchPayload;
use App\Services\MatchStats;
use App\Social\ChallengeRecorder;
use App\Social\MatchAudit;
use App\Social\SocialChallenges;
use App\Social\SocialMatchReader;
use App\Social\SocialCareerAchievements;
use App\Social\SocialNotFound;
use App\Social\SocialPeople;
use App\Social\SocialPayload;
use App\Social\SocialPhotoStorage;
use App\Social\SocialMediaStorage;
use App\Social\Stories\StoryCleaner;
use App\Social\Stories\StoryLayers;
use App\Social\Stories\StoryRepository;
use App\Social\Stories\StoryService;
use App\Social\Types\CreateContext;
use App\Social\SocialQuotaExceeded;
use App\Social\SocialRepository;
use App\Social\SocialService;
use App\Social\SocialText;
use App\Social\Types\SocialPostTypes;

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

function uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
    $b[8] = chr(ord($b[8]) & 0x3f | 0x80);

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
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
// Účet dartiqo_career nemá práva na tuhle testovací DB; stejně jako ostatní testovací DB jde přes účet hlavní DB.
putenv('CAREER_DB_USERNAME=' . $cfg['username']);
putenv('CAREER_DB_PASSWORD=' . $cfg['password']);
$server->exec("CREATE DATABASE IF NOT EXISTS `{$careerTest}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$app = Application::create();
$main = db();
$social = social_db();
$careerDb = career_db();
$careerCurrent = (string) $careerDb->pdo()->query('SELECT DATABASE()')->fetchColumn();
if ($careerCurrent !== $careerTest) {
    fwrite(STDERR, "Kariérní připojení nemíří do testovací DB ({$careerCurrent}).\n");
    exit(1);
}
$careerDb->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($careerDb->fetchAll('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = ?', [$careerTest]) as $row) {
    $careerDb->pdo()->exec('DROP TABLE `' . str_replace('`', '', $row['t']) . '`');
}
$careerDb->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');
(new CareerMigrator($careerDb, $careerTest, $mainTest, $root . '/database/career/migrations'))->migrate();
check('main test db', (string) $main->pdo()->query('SELECT DATABASE()')->fetchColumn() === $mainTest);
check('social test db', (string) $social->pdo()->query('SELECT DATABASE()')->fetchColumn() === $socialTest);
foreach ($social->fetchAll('SHOW TABLES') as $row) {
    $social->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
    $social->pdo()->exec('DROP TABLE `' . array_values($row)[0] . '`');
    $social->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');
}
(new CareerMigrator($social, $socialTest, $mainTest, $root . '/database/social/migrations', 'social_schema_migrations'))->migrate();

// Safety Shield: náhradní klasifikátor (vše bezpečné), aby se tu testovala sociální logika.
// Moderace samotná má vlastní testy v tests/safety/run.php. Limity jsou volné kvůli rychlým testům.
require_once $root . '/tests/safety/FakeModeration.php';
$safetySettings = new App\Safety\SafetySettings($social);
foreach (['rate_posts_per_hour' => 100000, 'rate_comments_per_minute' => 100000, 'rate_comments_per_hour' => 100000, 'rate_stories_per_hour' => 100000, 'rate_profile_changes_per_hour' => 100000, 'duplicate_max' => 100000, 'reports_per_day' => 100000, 'report_min_account_age_hours' => 0, 'unverified_media_policy' => 'approve'] as $key => $value) {
    $safetySettings->set($key, $value, null);
}
App\Safety\SafetyShield::setInstance(new App\Safety\SafetyShield($social, $main, $safetySettings, new Tests\Safety\FakeModeration()));

$colType = static fn (string $t, string $c): string => (string) $social->pdo()->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '{$socialTest}' AND TABLE_NAME = '{$t}' AND COLUMN_NAME = '{$c}'")->fetchColumn();
$hasTable = static fn (string $t): bool => (int) $social->pdo()->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$socialTest}' AND TABLE_NAME = '{$t}'")->fetchColumn() === 1;
check('kind is varchar', $colType('social_posts', 'kind') === 'varchar');
check('media table', $hasTable('social_post_media'));
check('mentions table', $hasTable('social_post_mentions'));
check('tags table', $hasTable('social_post_tags'));
check('old kinds still insert', !throws(fn () => $social->insert('social_posts', ['uuid' => uuid(), 'author_id' => 999999, 'kind' => 'poll', 'body' => 'x'])));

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
$anna = $user('anna');
$ben = $user('ben');
$cyril = $user('cyril', 'private');
$dana = $user('dana');
$main->insert('friendships', ['user_low' => min($anna, $cyril), 'user_high' => max($anna, $cyril), 'requester_id' => $anna, 'status' => 'accepted']);

$photos = new SocialPhotoStorage();
$svc = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$svc->setClientKinds(['post']);

// Registr druhů
check('registry knows post', SocialPostTypes::get('post')->kind() === 'post');
check('registry rejects foo', throws(fn () => SocialPostTypes::get('foo')));
check('post needs body or media', throws(fn () => $svc->create($anna, uuid(), ['kind' => 'post', 'body' => ''], null)));

// Text
check('empty text rejected', throws(fn () => $svc->create($anna, uuid(), ['kind' => 'text', 'body' => '  '], null)));
check('unknown kind rejected', throws(fn () => $svc->create($anna, uuid(), ['kind' => 'quiz', 'body' => 'x'], null)));
check('too long rejected', throws(fn () => $svc->create($anna, uuid(), ['kind' => 'text', 'body' => str_repeat('a', 2001)], null)));
$textId = uuid();
$post = $svc->create($anna, $textId, ['kind' => 'text', 'body' => "Dnes 3× 180!\r\n\r\n\r\n\r\nParáda"], null);
check('text stored', $post['body'] === "Dnes 3× 180!\n\nParáda" && $post['kind'] === 'text' && $post['mine'] === true);
check('author presented', $post['author']['username'] === 'anna' && !isset($post['author']['id']));
check('same uuid is idempotent', $svc->create($anna, $textId, ['kind' => 'text', 'body' => 'jiný'], null)['body'] === $post['body']);
check('uuid of other author refused', throws(fn () => $svc->create($ben, $textId, ['kind' => 'text', 'body' => 'x'], null)));

// Zápas
$matchPost = $svc->create($ben, uuid(), ['kind' => 'match', 'body' => 'Výhra', 'match' => [
    'title' => '501 · Ben vs Bot', 'mode' => '501', 'playedAt' => '2026-12-10T18:00:00Z', 'scoreLabel' => '3 : 1',
    'players' => [['name' => 'Ben', 'score' => 3, 'average' => 61.237, 'winner' => true], ['name' => 'Bot', 'score' => 1, 'average' => 250]],
    'highestCheckout' => 121, 'oneEighties' => 2,
]], null);
check('match stored', $matchPost['match']['players'][0]['average'] === 61.24 && (float) $matchPost['match']['players'][1]['average'] === 180.0);
$statsPost = $svc->create($ben, uuid(), ['kind' => 'match', 'match' => [
    'title' => 'Ben vs Ada', 'mode' => '501', 'scoreLabel' => 'Legy 2 : 1', 'detail' => 'Double out', 'duration' => 1800,
    'players' => [
        ['name' => 'Ben', 'score' => 2, 'winner' => true, 'first9' => 75.5, 'checkoutHits' => 2, 'checkoutDarts' => 7, 'best' => 999, 'bestLeg' => 18, 'ton40' => 3, 'hack' => 'x'],
        ['name' => 'Ada', 'score' => 1, 'winner' => false],
    ],
    'legs' => [['winner' => 0, 'darts' => 18, 'averages' => [83.5, 60, 99]], ['winner' => 7, 'darts' => 'x', 'averages' => 'no'], 'bad'],
]], null);
$stats = $statsPost['match'];
check('match stats stored', $stats['players'][0]['first9'] === 75.5 && $stats['players'][0]['checkoutDarts'] === 7 && $stats['players'][0]['best'] === 180 && !isset($stats['players'][0]['hack']) && !isset($stats['players'][1]['first9']));
check('match legs cleaned', count($stats['legs']) === 2 && $stats['legs'][0]['averages'] == [83.5, 60] && $stats['legs'][1]['winner'] === 1 && $stats['legs'][1]['darts'] === null && $stats['legs'][1]['averages'] === []);
check('match detail and duration', $stats['detail'] === 'Double out' && $stats['duration'] === 1800 && $matchPost['match']['legs'] === null);
check('match without players refused', throws(fn () => $svc->create($ben, uuid(), ['kind' => 'match', 'match' => ['title' => 'x', 'players' => []]], null)));

// Moment
$momentId = uuid();
check('missing moment refused', throws(fn () => $svc->create($anna, uuid(), ['kind' => 'moment', 'momentId' => $momentId], null)));
$main->insert('moments', [
    'user_id' => $anna, 'client_id' => $momentId, 'match_client_id' => uuid(), 'kind' => 'oneEighty', 'comment' => '',
    'match_title' => '501', 'match_started_at' => '2026-12-10 17:00:00', 'player_name' => 'Anna', 'leg' => 1,
    'visit_in_leg' => 3, 'credited' => 180, 'remaining' => 141, 'darts' => '["T20","T20","T20"]', 'score' => 'Legy 0 : 0',
    'duration_ms' => 5000, 'occurred_at' => '2026-12-10 17:05:00',
]);
check('foreign moment refused', throws(fn () => $svc->create($ben, uuid(), ['kind' => 'moment', 'momentId' => $momentId], null)));
$momentPostId = uuid();
$momentPost = $svc->create($anna, $momentPostId, ['kind' => 'moment', 'momentId' => $momentId, 'body' => 'Maximum!'], null);
check('moment snapshot', $momentPost['moment']['credited'] === 180 && $momentPost['moment']['hasVideo'] === false);
check('moment video absent', $svc->media($ben, $momentPostId, 'video') === null);
$main->query('UPDATE moments SET video_path = ? WHERE client_id = ?', ['storage/moments/1/x.mp4', $momentId]);
check('moment video live', $svc->show($ben, $momentPostId)['moment']['hasVideo'] === true);
check('moment video path', str_ends_with((string) ($svc->media($ben, $momentPostId, 'video')[0] ?? ''), 'storage/moments/1/x.mp4'));

// Fotka
check('photo required', throws(fn () => $svc->create($dana, uuid(), ['kind' => 'photo'], null)));
$tmp = tempnam(sys_get_temp_dir(), 'soc');
$img = imagecreatetruecolor(3200, 1600);
imagepng($img, $tmp);
$photoId = uuid();
$photoPost = $svc->create($dana, $photoId, ['kind' => 'photo', 'body' => 'Nový terč'], $tmp);
check('photo scaled', $photoPost['photo'] === ['width' => 1600, 'height' => 800]);
$photoFile = $svc->media($ben, $photoId, 'photo')[0] ?? '';
check('photo saved as jpeg', is_file($photoFile) && (getimagesize($photoFile)['mime'] ?? '') === 'image/jpeg');
file_put_contents($tmp, 'not an image');
check('broken photo refused', throws(fn () => $svc->create($dana, uuid(), ['kind' => 'photo'], $tmp)));
@unlink($tmp);

// Soukromý profil: Cyrila vidí jen kamarádka Anna
$cyrilPostId = uuid();
$svc->create($cyril, $cyrilPostId, ['kind' => 'text', 'body' => 'Jen pro kamarády'], null);
$ids = static fn (array $feed): array => array_column($feed['posts'], 'id');
check('friend sees private author', in_array($cyrilPostId, $ids($svc->feed($anna, 'all', null)), true));
check('stranger does not see private author', !in_array($cyrilPostId, $ids($svc->feed($ben, 'all', null)), true));
check('stranger cannot open private post', throws(fn () => $svc->show($ben, $cyrilPostId), SocialNotFound::class));
check('me alias is own profile', array_column($svc->authorFeed($cyril, 'me', null)['posts'], 'id') === array_column($svc->authorFeed($cyril, str_pad('cyril', 24, '0'), null)['posts'], 'id'));
check('private author feed hidden', $svc->authorFeed($ben, str_pad('cyril', 24, '0'), null)['private'] === true);
$svc->repost($anna, $cyrilPostId, true);
check('friend sees repost of private author', in_array($cyrilPostId, array_column($svc->authorFeed($anna, str_pad('anna', 24, '0'), null, 'reposts')['posts'], 'id'), true));
check('stranger does not see repost of private author', !in_array($cyrilPostId, array_column($svc->authorFeed($ben, str_pad('anna', 24, '0'), null, 'reposts')['posts'], 'id'), true));
$svc->repost($anna, $cyrilPostId, false);
check('author feed', $ids($svc->authorFeed($ben, str_pad('anna', 24, '0'), null)) === [$momentPostId, $textId]);
$friendsFeed = $ids($svc->feed($anna, 'friends', null));
check('friends scope', in_array($cyrilPostId, $friendsFeed, true) && in_array($textId, $friendsFeed, true) && !in_array($photoId, $friendsFeed, true));
check('feed newest first', $ids($svc->feed($ben, 'all', null))[0] === $photoId);

// Stránkování
for ($i = 0; $i < 25; $i++) {
    $svc->create($dana, uuid(), ['kind' => 'text', 'body' => "Příspěvek {$i}"], null);
}
$page1 = $svc->feed($ben, 'all', null);
$page2 = $svc->feed($ben, 'all', $page1['nextCursor']);
check('page size', count($page1['posts']) === SocialService::PAGE && $page1['nextCursor'] !== null);
check('pages do not overlap', array_intersect($ids($page1), $ids($page2)) === [] && count($page2['posts']) > 0);

// Lajky
$liked = $svc->like($ben, $textId, true);
check('like', $liked['likes'] === 1 && $liked['liked'] === true && $liked['reacted'] === false && $liked['emoji'] === '❤️');
check('like twice counts once', $svc->like($ben, $textId, true)['likes'] === 1);
$svc->like($dana, $textId, true);
check('liked flag', $svc->show($ben, $textId)['liked'] === true && $svc->show($anna, $textId)['liked'] === false);
check('unlike', $svc->like($ben, $textId, false)['likes'] === 1 && $svc->like($ben, $textId, false)['likes'] === 1);

// Foto-reakce
$selfie = tempnam(sys_get_temp_dir(), 'rx');
imagejpeg(imagecreatetruecolor(900, 1200), $selfie);
$reacted = $svc->like($dana, $matchPost['id'], true, $selfie);
check('photo reaction', $reacted['likes'] === 1 && $reacted['liked'] && $reacted['reacted']);
$first = $svc->reactionPhoto($ben, $matchPost['id'], str_pad('dana', 24, '0'));
check('reaction photo square', $first !== null && getimagesize($first)[0] === 480 && getimagesize($first)[1] === 480);
check('reaction in feed', ($svc->show($ben, $matchPost['id'])['reactions'][0]['author']['username'] ?? '') === 'dana');
check('my reaction flag', $svc->show($dana, $matchPost['id'])['myReaction'] === true && $svc->show($ben, $matchPost['id'])['myReaction'] === false);
imagejpeg(imagecreatetruecolor(600, 600), $selfie);
$svc->like($dana, $matchPost['id'], true, $selfie);
$second = $svc->reactionPhoto($ben, $matchPost['id'], str_pad('dana', 24, '0'));
check('new selfie replaces old', $second !== $first && !is_file((string) $first) && is_file((string) $second));
check('new selfie counts once', $svc->show($ben, $matchPost['id'])['likes'] === 1);
check('plain like keeps selfie', $svc->like($dana, $matchPost['id'], true)['reacted'] === true);
$svc->like($anna, $matchPost['id'], true);
$list = $svc->reactions($ben, $matchPost['id']);
check('reactions list photo first', count($list) === 2 && $list[0]['hasPhoto'] === true && $list[1]['hasPhoto'] === false);
file_put_contents($selfie, 'nope');
check('broken selfie refused', throws(fn () => $svc->like($ben, $matchPost['id'], true, $selfie)) && $svc->show($ben, $matchPost['id'])['liked'] === false);
check('unlike removes selfie', $svc->like($dana, $matchPost['id'], false)['reacted'] === false && !is_file((string) $second));
imagejpeg(imagecreatetruecolor(500, 500), $selfie);
$svc->like($ben, $matchPost['id'], true, $selfie);
$benPhoto = $svc->reactionPhoto($anna, $matchPost['id'], str_pad('ben', 24, '0'));
$svc->delete($ben, $matchPost['id']);
check('deleting post removes selfies', !is_file((string) $benPhoto));
@unlink($selfie);

// Emoji, reposty, záložky
$emo = $svc->create($anna, uuid(), ['kind' => 'text', 'body' => 'Emoji test'], null)['id'];
check('emoji like', $svc->like($ben, $emo, true, null, '🎯')['emoji'] === '🎯');
check('emoji change', $svc->like($ben, $emo, true, null, '🔥')['emoji'] === '🔥' && $svc->show($ben, $emo)['likes'] === 1);
check('plain like keeps emoji', $svc->like($ben, $emo, true)['emoji'] === '🔥');
check('unknown emoji refused', throws(fn () => $svc->like($ben, $emo, true, null, '💩')));
$svc->like($dana, $emo, true, null, '🔥');
$svc->like($anna, $emo, true);
check('top emojis', $svc->show($anna, $emo)['emojis'] === ['🔥', '❤️'] && $svc->show($ben, $emo)['myEmoji'] === '🔥');
check('reactions carry emoji', in_array('🔥', array_column($svc->reactions($anna, $emo), 'emoji'), true));
check('repost', $svc->repost($ben, $emo, true) === ['reposts' => 1, 'reposted' => true] && $svc->repost($ben, $emo, true)['reposts'] === 1);
check('repost flag', $svc->show($ben, $emo)['reposted'] === true && $svc->show($dana, $emo)['reposted'] === false);
check('own repost refused', throws(fn () => $svc->repost($anna, $emo, true)));
check('repost on profile', in_array($emo, array_column($svc->authorFeed($dana, str_pad('ben', 24, '0'), null, 'reposts')['posts'], 'id'), true)
    && !in_array($emo, array_column($svc->authorFeed($dana, str_pad('ben', 24, '0'), null)['posts'], 'id'), true));
check('unrepost', $svc->repost($ben, $emo, false)['reposts'] === 0 && !in_array($emo, array_column($svc->authorFeed($dana, str_pad('ben', 24, '0'), null, 'reposts')['posts'], 'id'), true));
$svc->bookmark($dana, $emo, true);
check('bookmark list', array_column($svc->bookmarks($dana, null)['posts'], 'id') === [$emo] && $svc->bookmarks($ben, null)['posts'] === []);
check('bookmark flag', $svc->show($dana, $emo)['bookmarked'] === true);
$svc->bookmark($dana, $emo, false);
check('unbookmark', $svc->bookmarks($dana, null)['posts'] === []);
$svc->delete($anna, $emo);

// Ankety
$poll = fn (array $p) => ['kind' => 'poll', 'body' => 'Nejlepší double?', 'poll' => $p];
check('poll needs question', throws(fn () => $svc->create($anna, uuid(), ['kind' => 'poll', 'body' => ' ', 'poll' => ['options' => ['a', 'b']]], null)));
check('poll needs 2 options', throws(fn () => $svc->create($anna, uuid(), $poll(['options' => ['D20', '  ']]), null)));
check('poll max 6 options', throws(fn () => $svc->create($anna, uuid(), $poll(['options' => ['1', '2', '3', '4', '5', '6', '7']]), null)));
check('poll duplicate options', throws(fn () => $svc->create($anna, uuid(), $poll(['options' => ['D20', 'd20']]), null)));
check('poll bad duration', throws(fn () => $svc->create($anna, uuid(), $poll(['options' => ['a', 'b'], 'hours' => 5]), null)));
check('poll option too long', throws(fn () => $svc->create($anna, uuid(), $poll(['options' => ['a', str_repeat('b', 81)]]), null)));
$single = uuid();
$p = $svc->create($anna, $single, $poll(['options' => ['D20', "D16\nnebo", 'Bull'], 'hours' => 24, 'changeable' => false]), null);
$opts = array_column($p['poll']['options'], 'id');
check('poll stored', $p['kind'] === 'poll' && array_column($p['poll']['options'], 'label') === ['D20', 'D16 nebo', 'Bull']
    && $p['poll']['multiple'] === false && $p['poll']['changeable'] === false && $p['poll']['anonymous'] === false
    && $p['poll']['closed'] === false && $p['poll']['voters'] === 0 && $p['poll']['myVotes'] === []);
check('single poll refuses two', throws(fn () => $svc->vote($ben, $single, [$opts[0], $opts[1]])));
check('vote needs option', throws(fn () => $svc->vote($ben, $single, [])));
check('foreign option refused', throws(fn () => $svc->vote($ben, $single, [999999])));
$r = $svc->vote($ben, $single, [$opts[0]]);
check('vote counted', $r['poll']['options'][0]['votes'] === 1 && $r['poll']['voters'] === 1 && $r['poll']['myVotes'] === [$opts[0]]);
check('same vote again is fine', $svc->vote($ben, $single, [$opts[0]])['poll']['voters'] === 1);
check('locked vote cannot change', throws(fn () => $svc->vote($ben, $single, [$opts[1]])));
check('locked vote cannot withdraw', throws(fn () => $svc->vote($ben, $single, [])));
$svc->vote($dana, $single, [$opts[2]]);
check('feed carries poll', ($svc->show($dana, $single)['poll']['myVotes'] ?? null) === [$opts[2]] && $svc->show($dana, $single)['poll']['voters'] === 2);
$voters = $svc->pollVoters($anna, $single);
check('voters listed', array_column($voters[0]['voters'], 'username') === ['ben'] && array_column($voters[2]['voters'], 'username') === ['dana'] && $voters[1]['voters'] === []);
$plain = $svc->create($ben, uuid(), ['kind' => 'text', 'body' => 'x'], null)['id'];
check('text post is no poll', throws(fn () => $svc->vote($ben, $plain, [1])));
$svc->delete($ben, $plain);

$multi = uuid();
$m = $svc->create($anna, $multi, $poll(['options' => ['a', 'b', 'c'], 'multiple' => true, 'anonymous' => true, 'hours' => 1]), null);
$mo = array_column($m['poll']['options'], 'id');
$r = $svc->vote($ben, $multi, [$mo[0], $mo[2], $mo[2]]);
check('multiple votes', array_column($r['poll']['options'], 'votes') === [1, 0, 1] && $r['poll']['voters'] === 1);
$r = $svc->vote($ben, $multi, [$mo[1]]);
check('change vote', array_column($r['poll']['options'], 'votes') === [0, 1, 0] && $r['poll']['myVotes'] === [$mo[1]]);
$r = $svc->vote($ben, $multi, []);
check('withdraw vote', array_column($r['poll']['options'], 'votes') === [0, 0, 0] && $r['poll']['voters'] === 0);
check('anonymous voters hidden', throws(fn () => $svc->pollVoters($anna, $multi)));
$social->query('UPDATE social_polls SET closes_at = ? WHERE post_id = (SELECT id FROM social_posts WHERE uuid = ?)', [gmdate('Y-m-d H:i:s', time() - 5), $multi]);
check('closed poll', $svc->show($ben, $multi)['poll']['closed'] === true && throws(fn () => $svc->vote($ben, $multi, [$mo[0]])));
check('private author poll hidden', throws(fn () => $svc->vote($ben, $svc->create($cyril, uuid(), $poll(['options' => ['x', 'y']]), null)['id'], [1]), SocialNotFound::class));
$svc->delete($anna, $multi);
$svc->delete($anna, $single);
check('poll rows cascade', (int) $social->fetch('SELECT COUNT(*) AS n FROM social_poll_votes')['n'] === 0 && (int) $social->fetch('SELECT COUNT(*) AS n FROM social_poll_options o JOIN social_posts p ON p.id = o.post_id WHERE p.author_id = ?', [$anna])['n'] === 0);

// Živá aktualizace
$l1 = $svc->create($ben, uuid(), ['kind' => 'text', 'body' => 'live 1'], null);
$l2 = $svc->create($ben, uuid(), ['kind' => 'text', 'body' => 'live 2'], null);
$privateLive = $svc->create($cyril, uuid(), ['kind' => 'text', 'body' => 'live private'], null);
$live = $svc->live($dana, 'all', null, $l1['cursor'], [$l1['id'], $privateLive['id'], 'garbage']);
check('live fresh after cursor', array_column($live['fresh'], 'id') === [$l2['id']]);
check('live refresh only visible', array_column($live['posts'], 'id') === [$l1['id']]);
$svc->like($dana, $l1['id'], true);
check('live refresh carries counts', $svc->live($ben, 'all', null, null, [$l1['id']])['posts'][0]['likes'] === 1);
check('live author scope', array_column($svc->live($dana, 'author', str_pad('ben', 24, '0'), $l1['cursor'], [])['fresh'], 'id') === [$l2['id']]);
check('live private author scope empty', $svc->live($ben, 'author', str_pad('cyril', 24, '0'), 0, [])['fresh'] === []);
check('live friends scope', !in_array($l2['id'], array_column($svc->live($anna, 'friends', null, 0, [])['fresh'], 'id'), true));
check('live bookmarks no fresh', $svc->live($dana, 'bookmarks', null, 0, [])['fresh'] === []);
$svc->delete($ben, $l2['id']);
check('live deleted post missing', $svc->live($dana, 'all', null, null, [$l2['id']])['posts'] === []);
$svc->delete($ben, $l1['id']);
$svc->delete($cyril, $privateLive['id']);

// Komentáře
check('empty comment refused', throws(fn () => $svc->comment($ben, $textId, uuid(), ' ')));
$c1 = uuid();
$comment = $svc->comment($ben, $textId, $c1, 'Gratulace!');
check('comment added', $comment['body'] === 'Gratulace!' && $comment['canDelete'] === true);
$svc->comment($ben, $textId, $c1, 'Gratulace!');
check('comment idempotent', $svc->show($ben, $textId)['comments'] === 1);
$c2 = uuid();
$svc->comment($dana, $textId, $c2, 'Super');
$list = $svc->comments($anna, $textId);
check('comments listed oldest first', array_column($list, 'id') === [$c1, $c2] && $list[0]['canDelete'] === true && $list[0]['mine'] === false);
check('stranger cannot delete comment', throws(fn () => $svc->deleteComment($dana, $c1)));
$svc->deleteComment($anna, $c1);
check('post author deletes comment', $svc->show($ben, $textId)['comments'] === 1);

// Nahlášení
check('own post report refused', throws(fn () => $svc->report($anna, $textId, null, ['reason' => 'spam'])));
check('bad reason refused', throws(fn () => $svc->report($ben, $textId, null, ['reason' => 'boring'])));
$svc->report($ben, $textId, null, ['reason' => 'spam']);
$svc->report($ben, $textId, null, ['reason' => 'spam']);
$svc->report($dana, $textId, null, ['reason' => 'abuse']);
check('two reporters keep post visible', $svc->show($ben, $textId)['hidden'] === false);
$svc->report($cyril, $textId, null, ['reason' => 'inappropriate']);
// Safety Shield: počet reportů sám o porušení nerozhoduje — 3 reporty pošlou obsah moderátorům, ale neskryjí ho.
$reportJob = App\Safety\SafetyShield::instance()->latest('post', $textId);
check('three reporters queue review', $reportJob !== null && $reportJob['trigger_source'] === 'report' && $reportJob['state'] === App\Safety\ModerationState::UNDER_REVIEW);
check('three reporters keep post visible', $svc->show($ben, $textId)['hidden'] === false);
check('one report per reporter', (int) $social->fetch('SELECT COUNT(*) AS n FROM moderation_reports WHERE content_id = ?', [$textId])['n'] === 3);
// Při dosažení váhy pro skrytí se obsah do rozhodnutí moderátora skryje.
$safetySettings->set('report_hide_weight', 3.0, null);
$hideId = uuid();
$svc->create($anna, $hideId, ['kind' => 'text', 'body' => 'Druhý text na report'], null);
foreach ([$ben, $dana, $cyril] as $reporter) {
    $svc->report($reporter, $hideId, null, ['reason' => 'spam']);
}
check('heavy reports hide post', throws(fn () => $svc->show($ben, $hideId), SocialNotFound::class));
check('author still sees hidden post', $svc->show($anna, $hideId)['hidden'] === true);
check('hidden post not in feed', !in_array($hideId, $ids($svc->feed($ben, 'all', null)), true));
$c3 = uuid();
$svc->comment($ben, $photoId, $c3, 'spam spam');
foreach ([$anna, $dana, $cyril] as $reporter) {
    $svc->report($reporter, $photoId, $c3, ['reason' => 'spam']);
}
$safetySettings->set('report_hide_weight', 5.0, null);
check('reported comment hidden for others', $svc->comments($anna, $photoId) === []);
check('comment author still sees it', ($svc->comments($ben, $photoId)[0]['hidden'] ?? false) === true);

// Mazání
check('only author deletes post', throws(fn () => $svc->delete($ben, $photoId)));
$svc->delete($dana, $photoId);
check('post deleted', throws(fn () => $svc->show($dana, $photoId), SocialNotFound::class));
check('photo file deleted', !is_file($photoFile));
check('comments cascade', (int) $social->fetch('SELECT COUNT(*) AS n FROM social_comments WHERE uuid = ?', [$c3])['n'] === 0);
$svc->delete($dana, $photoId);
check('delete twice is fine', true);

// Soukromí: publikum, komentáře, sdílení a výchozí nastavení
$eva = $user('eva');
$main->insert('friendships', ['user_low' => min($eva, $ben), 'user_high' => max($eva, $ben), 'requester_id' => $eva, 'status' => 'accepted']);
$svcP = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$friendsPost = uuid();
$onlyMe = uuid();
$open = uuid();
$svcP->create($eva, $friendsPost, ['kind' => 'text', 'body' => 'Pro kamarády', 'audience' => 'friends', 'comments' => 'friends'], null);
$svcP->create($eva, $onlyMe, ['kind' => 'text', 'body' => 'Jen pro mě', 'audience' => 'me'], null);
$openPost = $svcP->create($eva, $open, ['kind' => 'text', 'body' => 'Pro všechny', 'comments' => 'off'], null);
check('bad audience refused', throws(fn () => $svcP->create($eva, uuid(), ['kind' => 'text', 'body' => 'x', 'audience' => 'world'], null)));
check('default audience everyone', $openPost['audience'] === 'everyone' && $openPost['commentPolicy'] === 'off' && $openPost['canComment'] === true);
check('friend sees friends post', in_array($friendsPost, $ids($svcP->feed($ben, 'all', null)), true) && $svcP->show($ben, $friendsPost)['canComment'] === true);
check('stranger misses friends post', !in_array($friendsPost, $ids($svcP->feed($dana, 'all', null)), true) && throws(fn () => $svcP->show($dana, $friendsPost), SocialNotFound::class));
check('only me hidden from friend', !in_array($onlyMe, $ids($svcP->feed($ben, 'all', null)), true) && throws(fn () => $svcP->show($ben, $onlyMe), SocialNotFound::class));
check('author sees all own', count(array_intersect([$friendsPost, $onlyMe, $open], $ids($svcP->authorFeed($eva, 'me', null)))) === 3);
check('stranger profile shows only public', $ids($svcP->authorFeed($dana, str_pad('eva', 24, '0'), null)) === [$open]);
check('comments off refused', throws(fn () => $svcP->comment($dana, $open, uuid(), 'ahoj')));
check('author comments even when off', $svcP->comment($eva, $open, uuid(), 'já můžu')['body'] === 'já můžu');
check('friends post cannot be reposted', $svcP->show($ben, $friendsPost)['canRepost'] === false && throws(fn () => $svcP->repost($ben, $friendsPost, true)));
check('public post can be reposted', $svcP->show($dana, $open)['canRepost'] === true);
check('privacy only by author', throws(fn () => $svcP->privacy($dana, $open, ['audience' => 'me'])));
$changed = $svcP->privacy($eva, $onlyMe, ['audience' => 'everyone', 'comments' => 'friends']);
check('privacy changed', $changed['audience'] === 'everyone' && $changed['commentPolicy'] === 'friends' && $svcP->show($dana, $onlyMe)['canComment'] === false);
check('settings default', $svcP->settings($eva) === ['audience' => 'everyone', 'comments' => 'everyone', 'reposts' => true, 'activity' => true, 'privateProfile' => false]);
$saved = $svcP->saveSettings($eva, ['audience' => 'friends', 'reposts' => false]);
check('settings saved', $saved['audience'] === 'friends' && $saved['comments'] === 'everyone' && $saved['reposts'] === false);
check('bad settings refused', throws(fn () => $svcP->saveSettings($eva, ['comments' => 'all'])));
$defaulted = $svcP->create($eva, uuid(), ['kind' => 'text', 'body' => 'Výchozí'], null);
check('new post uses default audience', $defaulted['audience'] === 'friends');
check('reposts disabled by author', (new SocialService(new SocialRepository($social), new SocialPeople($main), $photos))->show($dana, $open)['canRepost'] === false
    && throws(fn () => $svcP->repost($dana, $open, true)));
check('private profile flag', $svcP->settings($cyril)['privateProfile'] === true);

// Sledování, profil, odpovědi
$fol = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$annaId = str_pad('anna', 24, '0');
check('cannot follow self', throws(fn () => $fol->follow($anna, 'me', true)));
check('follow unknown refused', throws(fn () => $fol->follow($ben, str_pad('nikdo', 24, '0'), true), SocialNotFound::class));
check('follow', $fol->follow($ben, $annaId, true) === ['isFollowing' => true, 'followers' => 1] && $fol->follow($ben, $annaId, true)['followers'] === 1);
$fol->follow($dana, $annaId, true);
$fol->follow($anna, str_pad('dana', 24, '0'), true);
$profile = $fol->profile($ben, $annaId);
check('profile counts', $profile['followers'] === 2 && $profile['following'] === 1 && $profile['posts'] >= 1);
check('profile relation', $profile['isFollowing'] === true && $fol->profile($ben, $annaId)['mine'] === false && $fol->profile($dana, $annaId)['followsMe'] === true);
check('profile follow flag', $fol->profile($ben, $annaId)['author']['username'] === 'anna' && $fol->profile($anna, 'me')['mine'] === true);
$followers = $fol->followList($ben, $annaId, true);
check('followers list', array_column(array_column($followers['users'], 'author'), 'username') === ['dana', 'ben'] && $followers['users'][1]['mine'] === true);
check('following list', array_column(array_column($fol->followList($ben, $annaId, false)['users'], 'author'), 'username') === ['dana']);
check('private profile hides lists', $fol->followList($ben, str_pad('cyril', 24, '0'), true)['private'] === true && $fol->profile($ben, str_pad('cyril', 24, '0'))['private'] === true);
$fol->follow($ben, $annaId, false);
check('unfollow', $fol->profile($dana, $annaId)['followers'] === 1);
// Feed Přátelé ukazuje i sledované
$followedPost = uuid();
$fol->create($dana, $followedPost, ['kind' => 'text', 'body' => 'Pro sledující'], null);
check('followed in friends feed', in_array($followedPost, $ids($fol->feed($anna, 'friends', null)), true) && !in_array($followedPost, $ids($fol->feed($ben, 'friends', null)), true));
// Odpovědi
$replyId = uuid();
$fol->comment($ben, $followedPost, $replyId, 'Super!');
$replies = $fol->replies($anna, str_pad('ben', 24, '0'), null);
check('replies list', ($replies['replies'][0]['comment']['id'] ?? '') === $replyId && $replies['replies'][0]['post']['id'] === $followedPost);
$fol->privacy($dana, $followedPost, ['audience' => 'me']);
check('reply hidden when post hidden', !in_array($replyId, array_column(array_column($fol->replies($anna, str_pad('ben', 24, '0'), null)['replies'], 'comment'), 'id'), true));
// Bio
check('bio saved', $fol->saveBio($anna, "  Hraju   šipky  ")['bio'] === 'Hraju šipky' && $fol->profile($ben, $annaId)['bio'] === 'Hraju šipky');
check('bio too long', throws(fn () => $fol->saveBio($anna, str_repeat('a', 161))));

// Standardní příspěvek s médii (až 10 fotek, videí a Momentů)
$hana = $user('hana');
$jpeg = static function (int $w, int $h): string {
    $file = tempnam(sys_get_temp_dir(), 'med');
    imagejpeg(imagecreatetruecolor($w, $h), $file);

    return $file;
};
$mp4 = static function (): string {
    $file = tempnam(sys_get_temp_dir(), 'vid');
    file_put_contents($file, "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41" . str_repeat("\x00", 64));

    return $file;
};
$mediaCount = static fn (): int => (int) $social->fetch('SELECT COUNT(*) AS n FROM social_post_media')['n'];
$postCount = static fn (): int => (int) $social->fetch('SELECT COUNT(*) AS n FROM social_posts')['n'];
$files = static fn (int $userId): array => array_merge(
    glob($root . '/storage/social/' . $userId . '/*') ?: [],
    glob($root . '/storage/social/video/' . $userId . '/*') ?: []
);

$textPostId = uuid();
$textPost = $svc->create($hana, $textPostId, ['kind' => 'post', 'body' => 'Jen text'], null);
check('post with text stored as post', $textPost['kind'] === 'post' && $textPost['body'] === 'Jen text' && $textPost['media'] === []
    && $social->fetch('SELECT kind FROM social_posts WHERE uuid = ?', [$textPostId])['kind'] === 'post');
check('payload keeps type data', array_key_exists('media', \App\Social\SocialPayload::post(['kind' => 'post', 'body' => 'x'])));
check('legacy photo post presents one media item', count($photoPost['media']) === 1 && $photoPost['media'][0]['type'] === 'photo'
    && $photoPost['media'][0]['url'] === '/api/v1/social/posts/' . $photoId . '/photo' && $photoPost['media'][0]['width'] === 1600);
check('text post has no media', $post['media'] === []);

$twoId = uuid();
$a = $jpeg(800, 1200);
$b = $jpeg(3200, 1600);
$two = $svc->create($hana, $twoId, ['kind' => 'post', 'body' => '', 'mediaMeta' => json_encode([['type' => 'photo'], ['type' => 'photo']])], null, [$a, $b]);
check('post with 2 photos stores 2 media', count($two['media']) === 2 && $two['media'][0]['position'] === 0 && $two['media'][1]['position'] === 1);
check('media photo sizes', $two['media'][0]['width'] === 800 && $two['media'][1]['width'] === 1600 && $two['media'][1]['height'] === 800);
check('media url', $two['media'][1]['url'] === '/api/v1/social/posts/' . $twoId . '/media/1' && $two['media'][1]['moment'] === null);
$second = $svc->mediaFile($ben, $twoId, 1, false);
check('media file served', $second !== null && is_file($second[0]) && $second[1] === 'image/jpeg' && getimagesize($second[0])[0] === 1600);
check('media missing position', $svc->mediaFile($ben, $twoId, 5, false) === null);
$before = $mediaCount();
$again = $svc->create($hana, $twoId, ['kind' => 'post', 'body' => 'jiný', 'mediaMeta' => json_encode([['type' => 'photo']])], null, [$a]);
check('retry same uuid returns same post', $again['id'] === $two['id'] && $again['cursor'] === $two['cursor'] && $mediaCount() === $before);

check('media size stored', (int) $social->fetch('SELECT SUM(m.size_bytes) AS n FROM social_post_media m JOIN social_posts p ON p.id = m.post_id WHERE p.uuid = ?', [$twoId])['n']
    === filesize($svc->mediaFile($ben, $twoId, 0, false)[0]) + filesize($second[0]));

// Přerostlé tělo požadavku (post_max_size) a limit objemu médií
check('ini bytes', SocialPayload::iniBytes('40M') === 40 * 1024 * 1024 && SocialPayload::iniBytes('512k') === 524288
    && SocialPayload::iniBytes('1G') === 1024 ** 3 && SocialPayload::iniBytes('0') === 0 && SocialPayload::iniBytes('') === 0);
check('body over post_max_size', SocialPayload::bodyTooLarge('multipart/form-data; boundary=x', 50 * 1024 * 1024, false, false, '40M'));
check('emptied multipart is too large', SocialPayload::bodyTooLarge('multipart/form-data; boundary=x', 0, true, true, '40M'));
check('multipart with fields is fine', !SocialPayload::bodyTooLarge('multipart/form-data; boundary=x', 1000, false, true, '40M'));
check('empty json body is not too large', !SocialPayload::bodyTooLarge('application/json', 0, true, true, '40M'));
check('no ini limit', !SocialPayload::bodyTooLarge('application/json', PHP_INT_MAX, false, false, '0'));
$posts = $postCount();
$huge = tempnam(sys_get_temp_dir(), 'big');
$fh = fopen($huge, 'r+');
ftruncate($fh, SocialPayload::MAX_TOTAL_MEDIA_BYTES - 10);
fclose($fh);
$error = '';
try {
    $svc->create($hana, uuid(), ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'photo'], ['type' => 'photo']])], null, [$huge, $a]);
} catch (InvalidArgumentException $e) {
    $error = $e->getMessage();
}
check('total media over 35 MB rejected', $error === SocialPayload::TOO_LARGE_MESSAGE && $postCount() === $posts && count($files($hana)) === 2);
@unlink($huge);
$kamil = $user('kamil');
$oldPost = $social->insert('social_posts', ['uuid' => uuid(), 'author_id' => $kamil, 'kind' => 'post', 'body' => 'starý', 'created_at' => gmdate('Y-m-d H:i:s', time() - 90000)]);
$social->insert('social_post_media', ['post_id' => $oldPost, 'position' => 0, 'type' => 'photo', 'path' => 'x/old.jpg', 'size_bytes' => SocialPayload::DAILY_MEDIA_BYTES]);
$kamilOk = $svc->create($kamil, uuid(), ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'photo']])], null, [$a]);
check('media older than 24 h does not count', count($kamilOk['media']) === 1);
$todayPost = $social->insert('social_posts', ['uuid' => uuid(), 'author_id' => $kamil, 'kind' => 'post', 'body' => 'dnes']);
$social->insert('social_post_media', ['post_id' => $todayPost, 'position' => 0, 'type' => 'photo', 'path' => 'x/today.jpg', 'size_bytes' => SocialPayload::DAILY_MEDIA_BYTES - 1000]);
$social->insert('social_post_media', ['post_id' => $todayPost, 'position' => 1, 'type' => 'photo', 'path' => 'x/legacy.jpg']);
$error = '';
$kamilPosts = $postCount();
try {
    $svc->create($kamil, uuid(), ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'photo']])], null, [$a]);
} catch (SocialQuotaExceeded $e) {
    $error = $e->getMessage();
}
check('daily media budget exceeded', $error === SocialPayload::DAILY_LIMIT_MESSAGE && $postCount() === $kamilPosts);
check('daily budget does not block text', $svc->create($kamil, uuid(), ['kind' => 'post', 'body' => 'jen text'], null)['body'] === 'jen text');
check('other author has own budget', !throws(fn () => $svc->delete($hana, $svc->create($hana, uuid(), ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'photo']])], null, [$a])['id'])));
$svc->delete($kamil, $kamilOk['id']);
$social->query('DELETE FROM social_posts WHERE author_id = ?', [$kamil]);
@rmdir($root . '/storage/social/' . $kamil);

$posts = $postCount();
$eleven = array_fill(0, 11, ['type' => 'photo']);
$error = '';
try {
    $svc->create($hana, uuid(), ['kind' => 'post', 'body' => 'x', 'mediaMeta' => json_encode($eleven)], null, array_fill(0, 11, $a));
} catch (InvalidArgumentException $e) {
    $error = $e->getMessage();
}
check('11 media rejected', $error === 'Příspěvek může mít nejvýš 10 fotek a videí.' && $postCount() === $posts);

$video = $mp4();
$error = '';
try {
    $svc->create($hana, uuid(), ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'video', 'durationMs' => 61000]])], null, [$video]);
} catch (InvalidArgumentException $e) {
    $error = $e->getMessage();
}
check('video over 60 s rejected', $error === 'Video může mít nejvýš 60 sekund.');
check('video without duration rejected', throws(fn () => $svc->create($hana, uuid(), ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'video']])], null, [$video])));
check('fake video rejected', throws(fn () => $svc->create($hana, uuid(), ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'video', 'durationMs' => 5000]])], null, [$a])));
check('missing file rejected', throws(fn () => $svc->create($hana, uuid(), ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'photo'], ['type' => 'photo']])], null, [$a])));
check('unknown media type rejected', throws(fn () => $svc->create($hana, uuid(), ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'gif']])], null, [$a])));

$hanaMoment = uuid();
$main->insert('moments', [
    'user_id' => $hana, 'client_id' => $hanaMoment, 'match_client_id' => uuid(), 'kind' => 'oneEighty', 'comment' => '',
    'match_title' => '501', 'match_started_at' => '2026-12-10 17:00:00', 'player_name' => 'Eva', 'leg' => 1,
    'visit_in_leg' => 3, 'credited' => 180, 'remaining' => 141, 'darts' => '["T20","T20","T20"]', 'score' => 'Legy 0 : 0',
    'duration_ms' => 5000, 'occurred_at' => '2026-12-10 17:05:00',
]);
$poster = $jpeg(2000, 1000);
check('poster count mismatch rejected', throws(fn () => $svc->create($hana, uuid(), ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'video', 'durationMs' => 5000, 'poster' => true]])], null, [$video], []))
    && count($files($hana)) === 2);
$mixedId = uuid();
$mixed = $svc->create($hana, $mixedId, ['kind' => 'post', 'body' => 'Mix', 'mediaMeta' => json_encode([
    ['type' => 'video', 'durationMs' => 12500, 'width' => 1080, 'height' => 1920, 'poster' => true],
    ['type' => 'moment', 'momentId' => strtoupper($hanaMoment)],
    ['type' => 'photo'],
])], null, [$video, $a], [$poster]);
check('video item', $mixed['media'][0]['type'] === 'video' && $mixed['media'][0]['durationMs'] === 12500 && $mixed['media'][0]['width'] === 1080
    && $mixed['media'][0]['url'] === '/api/v1/social/posts/' . $mixedId . '/media/0');
check('moment item', $mixed['media'][1]['type'] === 'moment' && $mixed['media'][1]['url'] === null && ($mixed['media'][1]['moment']['credited'] ?? 0) === 180);
check('photo after moment', $mixed['media'][2]['type'] === 'photo' && $mixed['media'][2]['position'] === 2);
$videoFile = $svc->mediaFile($ben, $mixedId, 0, false);
check('video file served', $videoFile !== null && $videoFile[1] === 'video/mp4' && is_file($videoFile[0])
    && str_contains($videoFile[0], '/storage/social/video/' . $hana . '/' . $mixedId . '-0-'));
check('video poster url', $mixed['media'][0]['thumbUrl'] === '/api/v1/social/posts/' . $mixedId . '/media/0?thumb=1' && $mixed['media'][2]['thumbUrl'] === null);
$posterFile = $svc->mediaFile($ben, $mixedId, 0, true);
check('video poster served', $posterFile !== null && $posterFile[1] === 'image/jpeg' && is_file($posterFile[0]) && getimagesize($posterFile[0])[0] === 1600);
check('moment without video has no file', $svc->mediaFile($ben, $mixedId, 1, false) === null);
// Moment v příspěvku vidí i jiný hráč, který příspěvek vidí (Moment routy jsou jen pro majitele).
$main->query('UPDATE moments SET video_path = ?, thumbnail_path = ? WHERE client_id = ?', ["storage/moments/{$hana}/m.mp4", "storage/moments/{$hana}/m.jpg", $hanaMoment]);
$momentItem = $svc->show($ben, $mixedId)['media'][1];
check('moment item urls', $momentItem['url'] === '/api/v1/social/posts/' . $mixedId . '/media/1' && $momentItem['thumbUrl'] === $momentItem['url'] . '?thumb=1');
$momentVideo = $svc->mediaFile($ben, $mixedId, 1, false);
$momentThumb = $svc->mediaFile($ben, $mixedId, 1, true);
check('moment item served to viewer', $momentVideo !== null && $momentVideo[1] === 'video/mp4' && str_ends_with($momentVideo[0], "storage/moments/{$hana}/m.mp4")
    && $momentThumb !== null && $momentThumb[1] === 'image/jpeg' && str_ends_with($momentThumb[0], "storage/moments/{$hana}/m.jpg"));
$svc->privacy($hana, $mixedId, ['audience' => 'me']);
check('hidden media not served', throws(fn () => $svc->mediaFile($ben, $mixedId, 0, false), SocialNotFound::class));
check('hidden moment item not served', throws(fn () => $svc->mediaFile($ben, $mixedId, 1, false), SocialNotFound::class)
    && throws(fn () => $svc->mediaFile($ben, $mixedId, 1, true), SocialNotFound::class));
check('feed presents media', count($svc->authorFeed($hana, 'me', null)['posts'][0]['media']) === 3);

$failId = uuid();
check('bad moment rejected', throws(fn () => $svc->create($hana, $failId, ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'photo'], ['type' => 'moment', 'momentId' => uuid()]])], null, [$a])));
check('failed insert deletes files', (glob($root . '/storage/social/' . $hana . '/' . $failId . '-*') ?: []) === [] && $postCount() === $posts + 1);

// Souběh: druhý pokus se stejným uuid narazí při vložení na unikátní klíč, protože první mezitím doběhl.
$raceId = uuid();
$racing = new class ($photos, new SocialService(new SocialRepository($social), new SocialPeople($main), $photos), $raceId, $hana, $a) extends \App\Social\SocialMediaStorage {
    /** @var array<string, mixed>|null */
    public ?array $winner = null;

    public function __construct(SocialPhotoStorage $photos, private readonly SocialService $other, private readonly string $uuid, private readonly int $author, private readonly string $file)
    {
        parent::__construct($photos);
    }

    public function photo(int $userId, string $uuid, int $position, string $tmpFile): array
    {
        if ($this->winner === null) {
            $this->winner = $this->other->create($this->author, $this->uuid, ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'photo']])], null, [$this->file]);
        }

        return parent::photo($userId, $uuid, $position, $tmpFile);
    }
};
$loser = (new SocialService(new SocialRepository($social), new SocialPeople($main), $photos, $racing))
    ->create($hana, $raceId, ['kind' => 'post', 'mediaMeta' => json_encode([['type' => 'photo']])], null, [$a]);
$winnerFile = $svc->mediaFile($hana, $raceId, 0, false);
check('race returns existing post', $racing->winner !== null && $loser['id'] === $racing->winner['id'] && $loser['cursor'] === $racing->winner['cursor']);
check('race keeps winner files', $winnerFile !== null && is_file($winnerFile[0])
    && count(glob($root . '/storage/social/' . $hana . '/' . $raceId . '-*') ?: []) === 1 && $postCount() === $posts + 2);
check('race needs same author', throws(fn () => (new SocialService(new SocialRepository($social), new SocialPeople($main), $photos))->create($ben, $raceId, ['kind' => 'post', 'body' => 'x'], null)));

// Zmínky, hashtagy, lokalita, hledání hráčů
check('text tags', SocialText::tags('Hra #Šipky! a #šipky #501') === ['šipky', '501']);
check('text mentions', SocialText::mentions('ahoj @testik a mail@domena.cz @testik @AB') === ['testik']);
$mentionCount = static fn (): int => (int) $social->pdo()->query('SELECT COUNT(*) FROM social_post_mentions')->fetchColumn();
$m0 = $mentionCount();
$noMention = $svc->create($anna, uuid(), ['kind' => 'text', 'body' => 'ahoj @neexistuje'], null);
check('unknown mention not stored', $mentionCount() === $m0 && $noMention['mentions'] === [] && $noMention['location'] === null && $noMention['editedAt'] === null);
$withMention = $svc->create($anna, uuid(), ['kind' => 'text', 'body' => 'hej @BEN, @ben a #Šipky', 'location' => ['name' => 'Hospoda U Šipky', 'lat' => 50.08, 'lng' => 14.42]], null);
check('mention stored', $mentionCount() === $m0 + 1 && count($withMention['mentions']) === 1
    && $withMention['mentions'][0]['publicId'] === str_pad('ben', 24, '0') && $withMention['mentions'][0]['handle'] === 'ben');
check('location stored', $withMention['location'] === ['name' => 'Hospoda U Šipky', 'lat' => 50.08, 'lng' => 14.42]);
$nameOnly = $svc->create($anna, uuid(), ['kind' => 'text', 'body' => 'doma #501', 'location' => json_encode(['name' => 'Doma'])], null);
check('location name only', $nameOnly['location'] === ['name' => 'Doma', 'lat' => null, 'lng' => null]);
check('location name too long', throws(fn () => $svc->create($anna, uuid(), ['kind' => 'text', 'body' => 'x', 'location' => ['name' => str_repeat('a', 121)]], null)));
check('location lat out of range', throws(fn () => $svc->create($anna, uuid(), ['kind' => 'text', 'body' => 'x', 'location' => ['name' => 'x', 'lat' => 91, 'lng' => 10]], null)));
check('location needs both coords', throws(fn () => $svc->create($anna, uuid(), ['kind' => 'text', 'body' => 'x', 'location' => ['name' => 'x', 'lat' => 10]], null)));
$accent = $svc->create($anna, uuid(), ['kind' => 'text', 'body' => 'cvičím #šipky #sipky'], null);
check('accent-only tag duplicates collapse', (int) $social->pdo()->query("SELECT COUNT(*) FROM social_post_tags t JOIN social_posts p ON p.id = t.post_id WHERE p.uuid = '{$accent['id']}'")->fetchColumn() === 1);
check('tag feed accent-insensitive', in_array($accent['id'], array_column($svc->tagFeed($ben, 'sipky', null)['posts'], 'id'), true));
$secret = $svc->create($anna, uuid(), ['kind' => 'text', 'body' => 'soukromé #Šipky', 'audience' => 'me'], null);
$tagged = $svc->tagFeed($ben, '#Šipky', null);
$taggedIds = array_column($tagged['posts'], 'id');
check('tag feed has tagged post', in_array($withMention['id'], $taggedIds, true) && !in_array($nameOnly['id'], $taggedIds, true));
check('tag feed respects audience', !in_array($secret['id'], $taggedIds, true));
check('tag feed author sees own private', in_array($secret['id'], array_column($svc->tagFeed($anna, 'šipky', null)['posts'], 'id'), true));
check('tag feed unknown tag empty', $svc->tagFeed($ben, 'nic-takoveho', null)['posts'] === []);
$testik = $user('testik');
$tester = $user('tester');
$main->insert('users', ['public_id' => str_pad('tesblock', 24, '0'), 'username' => 'tesblock', 'email' => 'tesblock@test.invalid', 'password_hash' => 'x', 'first_name' => 'B', 'last_name' => 'T', 'status' => 'blocked']);
$stranger = $user('testzed');
$svc->follow($anna, str_pad('testik', 24, '0'), true);
$svc->follow($tester, str_pad('anna', 24, '0'), true);
$found = array_column($svc->searchUsers($anna, 'tes'), 'username');
check('search ranks followed, then followers, then others', $found === ['testik', 'tester', 'testzed']);
check('search skips blocked', !in_array('tesblock', $found, true));
check('search excludes me', !in_array('anna', array_column($svc->searchUsers($anna, 'ann'), 'username'), true));
$followed = array_column($svc->searchUsers($anna, ''), 'username');
check('search empty q returns following', in_array('testik', $followed, true) && !in_array('tester', $followed, true) && !in_array('anna', $followed, true));
check('search with leading @', array_column($svc->searchUsers($anna, '@testi'), 'username') === ['testik']);
check('text mention before dot', SocialText::mentions('díky @testik.') === ['testik']);
check('search treats % literally', $svc->searchUsers($anna, '%') === []);

$ed = $svc->create($anna, uuid(), ['kind' => 'post', 'body' => 'trénink #staryTag @ben'], null);
check('editable listed on own post', $ed['editable'] === ['body', 'location', 'audience', 'comments'] && $ed['editedAt'] === null);
check('editable hidden on foreign post', !array_key_exists('editable', $svc->show($ben, $ed['id'])));
$hiddenEd = $svc->create($anna, uuid(), ['kind' => 'post', 'body' => 'skryje moderátor'], null);
$social->query("UPDATE social_posts SET status = 'hidden' WHERE uuid = ?", [$hiddenEd['id']]);
check('hidden own post is not editable', $svc->show($anna, $hiddenEd['id'])['editable'] === []);
$social->query('DELETE FROM social_posts WHERE uuid = ?', [$hiddenEd['id']]);
$e1 = $svc->edit($anna, $ed['id'], ['body' => 'nový #novyTag']);
check('edit own post body', $e1['body'] === 'nový #novyTag' && $e1['editedAt'] !== null && $e1['mentions'] === []);
check('edit recomputes tags', !in_array($ed['id'], array_column($svc->tagFeed($ben, 'staryTag', null)['posts'], 'id'), true)
    && in_array($ed['id'], array_column($svc->tagFeed($ben, 'novyTag', null)['posts'], 'id'), true));
check('edit foreign post', throws(fn () => $svc->edit($ben, $ed['id'], ['body' => 'cizí']), SocialNotFound::class));
check('edit unknown post', throws(fn () => $svc->edit($anna, uuid(), ['body' => 'x']), SocialNotFound::class));
check('edit empty body refused', throws(fn () => $svc->edit($anna, $ed['id'], ['body' => '  '])));
check('edit body too long', throws(fn () => $svc->edit($anna, $ed['id'], ['body' => str_repeat('a', 2001)])));
$ed2 = $svc->create($anna, uuid(), ['kind' => 'post', 'body' => 'beze změny'], null);
$e2 = $svc->edit($anna, $ed2['id'], ['audience' => 'friends', 'comments' => 'off']);
check('privacy edit is not marked edited', $e2['editedAt'] === null && $e2['audience'] === 'friends' && $e2['commentPolicy'] === 'off');
check('same body is not marked edited', $svc->edit($anna, $ed2['id'], ['body' => 'beze změny'])['editedAt'] === null);
$e3 = $svc->edit($anna, $ed2['id'], ['location' => ['name' => 'Klub', 'lat' => 50.1, 'lng' => 14.4]]);
check('edit sets location', $e3['location'] === ['name' => 'Klub', 'lat' => 50.1, 'lng' => 14.4] && $e3['editedAt'] !== null && $e3['body'] === 'beze změny');
$e4 = $svc->edit($anna, $ed2['id'], ['location' => null]);
check('edit removes location', $e4['location'] === null);
check('edit bad audience refused', throws(fn () => $svc->edit($anna, $ed2['id'], ['audience' => 'xx'])));
$pe = $svc->create($anna, uuid(), $poll(['options' => ['a', 'b']]), null);
check('edit poll body before vote', $svc->edit($anna, $pe['id'], ['body' => 'Jiná otázka?'])['body'] === 'Jiná otázka?');
$pv = $svc->create($anna, uuid(), $poll(['options' => ['a', 'b']]), null);
$svc->vote($ben, $pv['id'], [$pv['poll']['options'][0]['id']]);
check('poll editable shrinks after vote', $svc->show($anna, $pv['id'])['editable'] === ['location', 'audience', 'comments']);
check('edit poll body after vote', throws(fn () => $svc->edit($anna, $pv['id'], ['body' => 'Změna?']), InvalidArgumentException::class)
    && !throws(fn () => $svc->edit($anna, $pv['id'], ['audience' => 'everyone']), InvalidArgumentException::class));
try {
    $svc->edit($anna, $pv['id'], ['body' => 'Změna?']);
    check('edit poll body after vote message', false);
} catch (SocialNotFound) {
    check('edit poll body after vote message', false);
} catch (InvalidArgumentException $ex) {
    check('edit poll body after vote message', $ex->getMessage() === 'Tohle už po zveřejnění upravit nejde.');
}
// Souběh: rozhodnutí "jde upravit" je zastaralé, protože hlas přišel až po kontrole; zápis ho pod zámkem odmítne.
$pr = $svc->create($anna, uuid(), $poll(['options' => ['a', 'b']]), null);
$prId = (int) $pr['cursor'];
$repoRace = new SocialRepository($social);
$svc->vote($ben, $pr['id'], [$pr['poll']['options'][0]['id']]);
check('stale edit decision rejected under lock', throws(fn () => $repoRace->updatePost($prId, ['body' => 'Podvod?'], ['mentions' => [], 'tags' => []], true, true), InvalidArgumentException::class)
    && $svc->show($anna, $pr['id'])['body'] === $pr['body']);
check('edit poll location after vote', $svc->edit($anna, $pv['id'], ['location' => ['name' => 'Bar']])['location']['name'] === 'Bar');

// Společný základ hlasování (anketa, This or That, kvíz)
$columns = static function (string $table) use ($social, $socialTest): array {
    $out = [];
    foreach ($social->fetchAll('SELECT COLUMN_NAME, IS_NULLABLE, COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$socialTest, $table]) as $c) {
        $out[$c['COLUMN_NAME']] = $c;
    }

    return $out;
};
$pollCols = $columns('social_polls');
$optionCols = $columns('social_poll_options');
check('migration adds voting modes', ($pollCols['mode']['COLUMN_TYPE'] ?? null) === "enum('poll','this_or_that','quiz')"
    && isset($pollCols['correct_option_id'], $pollCols['explanation'], $optionCols['media_id'])
    && ($pollCols['closes_at']['IS_NULLABLE'] ?? null) === 'YES');
$fresh = $svc->create($anna, uuid(), $poll(['options' => ['a', 'b']]), null);
check('poll keeps working', ($fresh['poll']['mode'] ?? null) === 'poll'
    && array_map(static fn (array $o): array => [array_key_exists('photo', $o), $o['photo'] ?? null], $fresh['poll']['options']) === [[true, null], [true, null]]
    && $social->fetch('SELECT mode FROM social_polls WHERE post_id = ?', [(int) $fresh['cursor']])['mode'] === 'poll');
$social->query('UPDATE social_polls SET closes_at = NULL WHERE post_id = ?', [(int) $fresh['cursor']]);
$open = $svc->show($ben, $fresh['id'])['poll'];
$r = null;
try {
    $r = $svc->vote($ben, $fresh['id'], [$fresh['poll']['options'][1]['id']]);
} catch (InvalidArgumentException) {
}
check('open-ended quiz accepts votes', $open['closesAt'] === null && $open['closed'] === false && $r !== null
    && $r['poll']['closesAt'] === null && $r['poll']['closed'] === false && $r['poll']['voters'] === 1
    && $svc->show($ben, $fresh['id'])['poll']['myVotes'] === [$fresh['poll']['options'][1]['id']]);
$svc->delete($anna, $fresh['id']);
// Možnost ukazuje na médium téhož příspěvku podle pozice, správná odpověď se ukládá podle indexu.
$repoVote = new SocialRepository($social);
$host = $svc->create($anna, uuid(), ['kind' => 'post', 'body' => 'host', 'mediaMeta' => json_encode([['type' => 'photo'], ['type' => 'photo']])], null, [$jpeg(400, 300), $jpeg(300, 400)]);
$hostId = (int) $host['cursor'];
$repoVote->insertPoll($hostId, ['mode' => 'this_or_that', 'options' => [['label' => 'A', 'media_position' => 1], ['label' => 'B', 'media_position' => null]], 'hours' => null, 'multiple' => false, 'anonymous' => false, 'changeable' => true, 'correct' => 1, 'explanation' => 'Proto.']);
$stored = $repoVote->polls([$hostId], $ben)[$hostId];
$mediaIds = array_column($repoVote->media([$hostId])[$hostId], 'id', 'position');
check('poll option media and correct answer stored', $stored['poll']['mode'] === 'this_or_that' && $stored['poll']['closes_at'] === null
    && (int) $stored['options'][0]['media_id'] === (int) $mediaIds[1] && $stored['options'][1]['media_id'] === null
    && (int) $stored['poll']['correct_option_id'] === (int) $stored['options'][1]['id'] && $stored['poll']['explanation'] === 'Proto.');
$svc->delete($anna, $host['id']);

// Kvíz: správná odpověď a vysvětlení jen pro autora, hlasujícího a po konci.
$qz = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$qz->setClientKinds(['post', 'quiz']);
$message = static function (callable $fn): ?string {
    try {
        $fn();
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }

    return null;
};
$quiz = static fn (array $q, string $body = 'Kolik je max checkout?'): array => ['kind' => 'quiz', 'body' => $body, 'quiz' => $q];
$explain = 'Protože T20 T20 Bull dává přesně 170.';
$qPost = $qz->create($anna, $qId = uuid(), $quiz(['options' => ['160', '170', '180'], 'correct' => 1, 'explanation' => $explain]), null);
$qOpts = array_column($qPost['poll']['options'], 'id');
check('quiz stored', $qPost['kind'] === 'quiz' && $qPost['poll']['mode'] === 'quiz' && count($qOpts) === 3
    && $qPost['poll']['correctOptionId'] === $qOpts[1] && $qPost['poll']['explanation'] === $explain && $qPost['poll']['resultsHidden'] === false
    && $qPost['poll']['multiple'] === false && $qPost['poll']['anonymous'] === false && $qPost['poll']['changeable'] === false
    && $qPost['poll']['closesAt'] === null && $qPost['poll']['closed'] === false);
$qJsonPost = $qz->create($anna, $qJson = uuid(), ['kind' => 'quiz', 'body' => 'JSON?', 'quiz' => json_encode(['options' => ['a', 'b'], 'correct' => 0])], null);
check('quiz accepts JSON string', $qJsonPost['poll']['correctOptionId'] === $qJsonPost['poll']['options'][0]['id']);
$qz->delete($anna, $qJson);
// Někdo jiný už hlasoval, ať je co skrývat.
$qz->vote($ben, $qId, [$qOpts[1]]);
$hiddenOk = static fn (?array $p): bool => $p !== null && $p['correctOptionId'] === null && $p['explanation'] === null && $p['resultsHidden'] === true
    && array_column($p['options'], 'votes') === [0, 0, 0] && $p['voters'] === 1 && $p['myVotes'] === [];
$feedRaw = $qz->feed($dana, 'all', null);
$inFeed = array_values(array_filter($feedRaw['posts'], static fn (array $p): bool => $p['id'] === $qId))[0]['poll'] ?? null;
$profile = array_values(array_filter($qz->authorFeed($dana, str_pad('anna', 24, '0'), null)['posts'], static fn (array $p): bool => $p['id'] === $qId))[0]['poll'] ?? null;
$edited = $qz->edit($anna, $qId, ['location' => ['name' => 'Hospoda']]);
check('quiz hides answer from feed, detail and edit', $hiddenOk($inFeed) && $hiddenOk($qz->show($dana, $qId)['poll']) && $hiddenOk($profile)
    && !str_contains(json_encode($feedRaw, JSON_UNESCAPED_UNICODE), $explain) && !str_contains(json_encode($feedRaw), 'correct_option_id')
    && $edited['poll']['correctOptionId'] === $qOpts[1] && $edited['poll']['resultsHidden'] === false
    && !array_key_exists('correct_option_id', $edited['poll']) && array_column($edited['poll']['options'], 'votes') === [0, 1, 0]);
$voted = $qz->vote($dana, $qId, [$qOpts[0]]);
$after = array_values(array_filter($qz->feed($dana, 'all', null)['posts'], static fn (array $p): bool => $p['id'] === $qId))[0]['poll'] ?? null;
check('quiz vote reveals', $voted['poll']['correctOptionId'] === $qOpts[1] && $voted['poll']['explanation'] === $explain
    && $voted['poll']['resultsHidden'] === false && array_column($voted['poll']['options'], 'votes') === [1, 1, 0]
    && $after !== null && $after['correctOptionId'] === $qOpts[1] && $after['explanation'] === $explain && $after['myVotes'] === [$qOpts[0]]);
check('quiz author cannot vote', $message(fn () => $qz->vote($anna, $qId, [$qOpts[1]])) === 'Ve vlastním kvízu nehlasuješ.');
check('quiz one answer', $message(fn () => $qz->vote($cyril, $qId, [$qOpts[0], $qOpts[1]])) === 'Vyber jednu odpověď.');
check('quiz vote locked', throws(fn () => $qz->vote($dana, $qId, [$qOpts[1]])) && throws(fn () => $qz->vote($dana, $qId, []))
    && $qz->show($dana, $qId)['poll']['myVotes'] === [$qOpts[0]]);
$qVoters = $qz->pollVoters($dana, $qId);
check('quiz voters hidden before answer', $message(fn () => $qz->pollVoters($cyril, $qId)) === 'Výsledky uvidíš po své odpovědi.'
    && count($qz->pollVoters($anna, $qId)) === 3 && count($qVoters[0]['voters']) === 1);
$shape = static fn (array $q, string $body = 'Otázka?'): ?string => $message(fn () => $qz->create($anna, uuid(), $quiz($q, $body), null));
check('quiz shape', $shape(['options' => ['a'], 'correct' => 0]) === 'Kvíz potřebuje 2 až 4 odpovědi.'
    && $shape(['options' => ['a', 'b', 'c', 'd', 'e'], 'correct' => 0]) === 'Kvíz potřebuje 2 až 4 odpovědi.'
    && $shape(['options' => ['D20', 'd20'], 'correct' => 0]) === 'Dvě odpovědi jsou stejné.'
    && $shape(['options' => ['a', 'b'], 'correct' => 2]) === 'Označ správnou odpověď.'
    && $shape(['options' => ['a', 'b'], 'correct' => -1]) === 'Označ správnou odpověď.'
    && $shape(['options' => ['a', 'b']]) === 'Označ správnou odpověď.'
    && $shape(['options' => ['a', 'b'], 'correct' => 0, 'explanation' => str_repeat('x', 281)]) === 'Vysvětlení je moc dlouhé.'
    && $shape(['options' => ['a', 'b'], 'correct' => 0, 'hours' => 5]) === 'Taková délka hlasování není.'
    && $shape(['options' => ['a', 'b'], 'correct' => 0], ' ') === 'Napiš otázku kvízu.'
    && $shape(['options' => ['a', 'b'], 'correct' => 0], str_repeat('q', 301)) === 'Otázka kvízu může mít nejvýše 300 znaků.');
$qOpen = $qz->create($anna, $qOpenId = uuid(), $quiz(['options' => ['a', 'b'], 'correct' => 0, 'hours' => null, 'explanation' => str_repeat('x', 280)]), null);
$qTimed = $qz->create($anna, $qTimedId = uuid(), $quiz(['options' => ['a', 'b'], 'correct' => 1, 'hours' => 24]), null);
check('quiz body edit limit', $message(fn () => $qz->edit($anna, $qOpenId, ['body' => str_repeat('q', 301)])) === 'Otázka kvízu může mít nejvýše 300 znaků.'
    && $qz->edit($anna, $qOpenId, ['body' => str_repeat('q', 300)])['body'] === str_repeat('q', 300));
check('quiz hours', $qOpen['poll']['closesAt'] === null && $qTimed['poll']['closesAt'] !== null);
$social->query('UPDATE social_polls SET closes_at = ? WHERE post_id = ?', [gmdate('Y-m-d H:i:s', time() - 5), (int) $qTimed['cursor']]);
$closedQ = $qz->show($dana, $qTimedId)['poll'];
check('quiz closed reveals', $closedQ['closed'] === true && $closedQ['correctOptionId'] === $qTimed['poll']['options'][1]['id'] && $closedQ['resultsHidden'] === false
    && count($qz->pollVoters($dana, $qTimedId)) === 2);
$oldQ = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$oldQuiz = $oldQ->show($dana, $qId);
check('old client sees quiz as placeholder', $oldQuiz['kind'] === 'text' && $oldQuiz['body'] === "Tenhle příspěvek potřebuje novější Dartiqo.\n\nKolik je max checkout?"
    && ($oldQuiz['poll'] ?? null) === null && !str_contains(json_encode($oldQuiz, JSON_UNESCAPED_UNICODE), $explain));
foreach ([$qId, $qOpenId, $qTimedId] as $id) {
    $qz->delete($anna, $id);
}

// This or That: přesně dvě možnosti, každá s volitelnou fotkou.
$tt = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$tt->setClientKinds(['post', 'this_or_that']);
$tot = static fn (array $t, array $meta = [], string $body = 'Co radši?'): array => ['kind' => 'this_or_that', 'body' => $body, 'thisOrThat' => $t]
    + ($meta === [] ? [] : ['mediaMeta' => json_encode($meta)]);
$ttFiles = static fn (): array => glob($root . '/storage/social/' . $anna . '/*') ?: [];
$ttFilesBefore = count($ttFiles());
// Pořadí souborů jde podle mediaMeta: první soubor patří možnosti 1.
$ttTwo = $tt->create($anna, $ttTwoId = uuid(), $tot(['options' => [['label' => 'Steel'], ['label' => 'Soft']]], [['type' => 'photo', 'option' => 1], ['type' => 'photo', 'option' => 0]]), null, [$jpeg(800, 1200), $jpeg(3200, 1600)]);
$ttBase = '/api/v1/social/posts/' . $ttTwoId . '/media/';
$ttOpts = $ttTwo['poll']['options'] ?? [];
check('this_or_that two photos', $ttTwo['kind'] === 'this_or_that' && $ttTwo['poll']['mode'] === 'this_or_that' && count($ttOpts) === 2
    && array_column($ttOpts, 'label') === ['Steel', 'Soft']
    && $ttOpts[0]['photo']['url'] === $ttBase . '0' && $ttOpts[0]['photo']['width'] === 1600 && $ttOpts[0]['photo']['height'] === 800
    && $ttOpts[1]['photo']['url'] === $ttBase . '1' && $ttOpts[1]['photo']['width'] === 800 && $ttOpts[1]['photo']['height'] === 1200
    && $ttTwo['poll']['multiple'] === false && $ttTwo['poll']['anonymous'] === false && $ttTwo['poll']['changeable'] === true
    && $ttTwo['poll']['closesAt'] === null && $ttTwo['poll']['closed'] === false
    && (int) $social->fetch('SELECT COUNT(*) AS n FROM social_post_media WHERE post_id = ? AND size_bytes > 0', [(int) $ttTwo['cursor']])['n'] === 2
    && count($ttFiles()) === $ttFilesBefore + 2);
$ttOne = $tt->create($anna, $ttOneId = uuid(), $tot(['options' => [['label' => 'Ráno'], ['label' => 'Večer']], 'hours' => 24], [['type' => 'photo', 'option' => 0]]), null, [$jpeg(600, 600)]);
check('this_or_that one photo', $ttOne['poll']['options'][0]['photo']['url'] === '/api/v1/social/posts/' . $ttOneId . '/media/0'
    && $ttOne['poll']['options'][0]['photo']['width'] === 600 && $ttOne['poll']['options'][1]['photo'] === null
    && $ttOne['poll']['closesAt'] !== null && count($ttOne['media']) === 1);
$ttNone = $tt->create($anna, $ttNoneId = uuid(), $tot(['options' => [['label' => 'Pivo'], ['label' => 'Limo']]]), null);
check('this_or_that no photos', array_column($ttNone['poll']['options'], 'photo') === [null, null] && $ttNone['media'] === []
    && array_column($ttNone['poll']['options'], 'label') === ['Pivo', 'Limo']);
$ttIds = array_column($ttOpts, 'id');
$tt->vote($ben, $ttTwoId, [$ttIds[0]]);
$ttChanged = $tt->vote($ben, $ttTwoId, [$ttIds[1]]);
check('this_or_that vote and change', $ttChanged['poll']['myVotes'] === [$ttIds[1]] && array_column($ttChanged['poll']['options'], 'votes') === [0, 1]
    && $ttChanged['poll']['voters'] === 1 && $message(fn () => $tt->vote($ben, $ttTwoId, $ttIds)) === 'V téhle anketě jde vybrat jen jedna odpověď.');
$ttShape = static fn (array $t, array $meta = [], array $files = [], string $body = 'Co radši?'): ?string => $message(fn () => $tt->create($anna, uuid(), $tot($t, $meta, $body), null, $files));
$ttPair = ['options' => [['label' => 'A'], ['label' => 'B']]];
$ttPosts = $postCount();
check('this_or_that shape', $ttShape(['options' => [['label' => 'A']]]) === 'This or That má přesně dvě možnosti.'
    && $ttShape(['options' => [['label' => 'A'], ['label' => 'B'], ['label' => 'C']]]) === 'This or That má přesně dvě možnosti.'
    && $ttShape(['options' => [['label' => 'A'], ['label' => ' ']]]) === 'This or That má přesně dvě možnosti.'
    && $ttShape([]) === 'This or That má přesně dvě možnosti.'
    && $ttShape(['options' => [['label' => 'Bull'], ['label' => 'bull']]]) === 'Dvě možnosti jsou stejné.'
    && $ttShape($ttPair, [['type' => 'photo', 'option' => 0], ['type' => 'photo', 'option' => 0]], [$jpeg(10, 10), $jpeg(10, 10)]) === 'Každá možnost potřebuje fotku jen jednu.'
    && $ttShape($ttPair, [['type' => 'video', 'option' => 0, 'durationMs' => 1000]], [$mp4()]) === 'Do This or That patří jen fotky.'
    && $ttShape($ttPair + ['hours' => 5]) === 'Taková délka hlasování není.'
    && $ttShape($ttPair, [], [], ' ') === 'Napiš otázku.'
    && $ttShape($ttPair, [], [], str_repeat('q', 301)) === 'Otázka může mít nejvýše 300 znaků.'
    && $ttShape($ttPair, [['type' => 'photo', 'option' => 2]], [$jpeg(10, 10)]) !== null
    && $ttShape($ttPair, [['type' => 'photo', 'option' => 0]]) !== null
    && $postCount() === $ttPosts && count($ttFiles()) === $ttFilesBefore + 3);
check('this_or_that body edit limit', $message(fn () => $tt->edit($anna, $ttNoneId, ['body' => str_repeat('q', 301)])) === 'Otázka může mít nejvýše 300 znaků.');
$oldTt = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$oldTot = $oldTt->show($dana, $ttTwoId);
$oldTotVote = $oldTt->vote($dana, $ttOneId, [$ttOne['poll']['options'][0]['id']]);
check('old client sees this_or_that as poll', $oldTot['kind'] === 'poll' && count($oldTot['poll']['options']) === 2
    && is_string($oldTot['poll']['closesAt']) && $oldTot['poll']['closed'] === false
    && $oldTot['poll']['closesAt'] === gmdate('Y-m-d\TH:i:s\Z', strtotime($oldTot['createdAt'] . ' +100 years'))
    && !array_key_exists('photo', $oldTot['poll']['options'][0]) && !array_key_exists('media', $oldTot)
    && array_column($oldTot['poll']['options'], 'label') === ['Steel', 'Soft']
    && is_string($oldTotVote['poll']['closesAt']) && !array_key_exists('photo', $oldTotVote['poll']['options'][0]));
$ttServed = $tt->mediaFile($ben, $ttTwoId, 0, false);
check('this_or_that media served', $ttServed !== null && is_file($ttServed[0]) && $ttServed[1] === 'image/jpeg' && getimagesize($ttServed[0])[0] === 1600);
foreach ([$ttTwoId, $ttOneId, $ttNoneId] as $id) {
    $tt->delete($anna, $id);
}
$ttPostIds = [(int) $ttTwo['cursor'], (int) $ttOne['cursor'], (int) $ttNone['cursor']];
check('this_or_that cascade', (int) $social->fetch('SELECT COUNT(*) AS n FROM social_poll_options WHERE post_id IN (?, ?, ?)', $ttPostIds)['n'] === 0
    && (int) $social->fetch('SELECT COUNT(*) AS n FROM social_polls WHERE post_id IN (?, ?, ?)', $ttPostIds)['n'] === 0
    && (int) $social->fetch('SELECT COUNT(*) AS n FROM social_post_media WHERE post_id IN (?, ?, ?)', $ttPostIds)['n'] === 0
    && count($ttFiles()) === $ttFilesBefore);

// Kompatibilita: starší aplikace dostane nové druhy ve tvaru, který zná.
$old = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$oldText = $old->show($hana, $textPostId);
check('old client: text post is text', $oldText['kind'] === 'text' && $oldText['body'] === 'Jen text' && !array_key_exists('media', $oldText));
$onePhoto = $svc->create($hana, $onePhotoId = uuid(), ['kind' => 'post', 'body' => 'Jedna', 'mediaMeta' => json_encode([['type' => 'photo']])], null, [$a]);
$oldOne = $old->show($hana, $onePhotoId);
check('old client: one photo is photo kind', $oldOne['kind'] === 'photo' && $oldOne['body'] === 'Jedna' && $oldOne['photo']['width'] === 800 && !array_key_exists('media', $oldOne));
$oldPhotoFile = $old->media($ben, $onePhotoId, 'photo');
check('old client: /photo serves first media photo', $oldPhotoFile !== null && is_file($oldPhotoFile[0]) && getimagesize($oldPhotoFile[0])[0] === 800);
$oldTwo = $old->show($hana, $twoId);
check('old client: two photos is photo with hint', $oldTwo['kind'] === 'photo' && $oldTwo['body'] === '+ další v novějším Dartiqo' && $oldTwo['photo']['width'] === 800);
$oldMixed = $old->show($hana, $mixedId);
check('old client: mixed media is photo with hint', $oldMixed['kind'] === 'photo' && str_ends_with($oldMixed['body'], "\n\n+ další v novějším Dartiqo") && $oldMixed['photo']['width'] === 800);
$videoOnlyId = uuid();
$svc->create($hana, $videoOnlyId, ['kind' => 'post', 'body' => 'Klip', 'mediaMeta' => json_encode([['type' => 'video', 'durationMs' => 5000]])], null, [$video]);
$oldVideo = $old->show($hana, $videoOnlyId);
check('old client: video only is placeholder', $oldVideo['kind'] === 'text' && $oldVideo['body'] === "Tenhle příspěvek potřebuje novější Dartiqo.\n\nKlip" && $oldVideo['photo'] === null);
check('old client: /photo of video post is empty', $old->media($ben, $videoOnlyId, 'photo') === null);
$svc->delete($hana, $videoOnlyId);
$svc->delete($hana, $onePhotoId);
$feedKinds = array_unique(array_column($old->feed($hana, 'all', null)['posts'], 'kind'));
check('old client feed has only legacy kinds', $feedKinds !== [] && array_diff($feedKinds, SocialPostTypes::LEGACY) === []);
$new = $svc->show($hana, $twoId);
check('new client gets post with full media', $new['kind'] === 'post' && count($new['media']) === 2);
$headerOnly = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$headerOnly->setClientKinds([' Post ', 'zzz']);
check('kinds header is trimmed and lowercased', $headerOnly->show($hana, $twoId)['kind'] === 'post');
// Neznámý druh v DB nesmí shodit celý feed.
$zzzBefore = array_column($svc->feed($hana, 'all', null)['posts'], 'id');
$zzzId = uuid();
$social->insert('social_posts', ['uuid' => $zzzId, 'author_id' => $hana, 'kind' => 'zzz', 'body' => 'Z budoucnosti']);
$zzzFeed = $svc->feed($hana, 'all', null)['posts'];
$zzz = array_values(array_filter($zzzFeed, static fn (array $p): bool => $p['id'] === $zzzId))[0] ?? null;
check('unknown kind row presented as placeholder', $zzz !== null && $zzz['kind'] === 'text' && $zzz['body'] === "Tenhle příspěvek potřebuje novější Dartiqo.\n\nZ budoucnosti");
check('unknown kind does not break feed', count($zzzFeed) === min(count($zzzBefore) + 1, SocialService::PAGE) && count($zzzBefore) > 1
    && array_slice(array_column($zzzFeed, 'id'), 1, 5) === array_slice($zzzBefore, 0, 5));
$social->query('DELETE FROM social_posts WHERE uuid = ?', [$zzzId]);

$stored = $files($hana);
check('media files on disk', count($stored) === 6);
foreach ([$textPostId, $twoId, $mixedId, $raceId] as $id) {
    $svc->delete($hana, $id);
}
check('delete removes media files', $files($hana) === []);
foreach ([$a, $b, $video, $poster] as $file) {
    @unlink($file);
}
@rmdir($root . '/storage/social/' . $hana);
@rmdir($root . '/storage/social/video/' . $hana);
@rmdir($root . '/storage/social/video');

// Vlákna komentářů a lajky komentářů
$threadPost = uuid();
$svc->create($anna, $threadPost, ['kind' => 'text', 'body' => 'Vlákno'], null);
$rootComment = uuid();
$svc->comment($ben, $threadPost, $rootComment, 'Hlavní');
$r1 = uuid();
$reply = $svc->comment($dana, $threadPost, $r1, '@ben souhlas', $rootComment);
check('reply points to root', $reply['parentId'] === $rootComment && $reply['likes'] === 0 && $reply['liked'] === false);
$r2 = uuid();
check('reply to reply goes under root', $svc->comment($anna, $threadPost, $r2, '@dana díky', $r1)['parentId'] === $rootComment);
check('reply counts as comment', $svc->show($ben, $threadPost)['comments'] === 3);
$listed = $svc->comments($ben, $threadPost);
check('thread listed', array_column($listed, 'id') === [$rootComment, $r1, $r2] && $listed[0]['parentId'] === null && $listed[2]['parentId'] === $rootComment);
check('reply to missing comment refused', throws(fn () => $svc->comment($ben, $threadPost, uuid(), 'x', uuid())));
$other = uuid();
$svc->create($anna, $other, ['kind' => 'text', 'body' => 'Jiný'], null);
check('reply across posts refused', throws(fn () => $svc->comment($ben, $other, uuid(), 'x', $rootComment)));
check('comment like', $svc->likeComment($dana, $rootComment, true) === ['likes' => 1, 'liked' => true]);
check('comment like idempotent', $svc->likeComment($dana, $rootComment, true)['likes'] === 1 && $svc->likeComment($anna, $rootComment, true)['likes'] === 2);
$byDana = $svc->comments($dana, $threadPost);
check('liked flag per viewer', $byDana[0]['liked'] === true && $byDana[0]['likes'] === 2 && $svc->comments($ben, $threadPost)[0]['liked'] === false);
check('comment unlike', $svc->likeComment($dana, $rootComment, false) === ['likes' => 1, 'liked' => false]);
check('like missing comment refused', throws(fn () => $svc->likeComment($dana, uuid(), true), SocialNotFound::class));
$svc->deleteComment($anna, $rootComment);
check('deleting root removes replies', $svc->comments($ben, $threadPost) === [] && $svc->show($ben, $threadPost)['comments'] === 0);

// Úspěch
$ach = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$ach->setClientKinds(['post', 'achievement']);
$achInput = ['kind' => 'achievement', 'body' => 'Hotovo', 'achievement' => ['source' => 'training', 'key' => 'first-180', 'title' => 'První 180', 'date' => '2026-12-01']];
$achPost = $ach->create($anna, $achId = uuid(), $achInput, null);
check('achievement training round-trip', $achPost['kind'] === 'achievement' && $achPost['achievement']['title'] === 'První 180'
    && $achPost['achievement']['source'] === 'training' && $achPost['achievement']['date'] === '2026-12-01');
$achJson = $ach->create($anna, uuid(), ['achievement' => json_encode($achInput['achievement'])] + $achInput, null);
check('achievement accepts json string', $achJson['achievement']['key'] === 'first-180');
// Rekordy zkouší vlastní hráč, aby odmítnutí nezpůsobil hodinový limit příspěvků.
$recorder = $user('rekord');
$rec = static fn (string $key, string $value): array => ['kind' => 'achievement', 'achievement' => ['source' => 'record', 'key' => $key, 'title' => 'Rekord', 'value' => $value]];
check('achievement record over range refused', throws(fn () => $ach->create($recorder, uuid(), $rec('best-visit', '181'), null)));
check('achievement record in range ok', !throws(fn () => $ach->create($recorder, uuid(), $rec('best-visit', '180'), null)));
check('achievement record unknown key refused', throws(fn () => $ach->create($recorder, uuid(), $rec('nope', '5'), null)));
check('achievement record non-numeric refused', throws(fn () => $ach->create($recorder, uuid(), $rec('leg-darts', 'abc'), null)));
$recordRanges = [
    'match-average' => ['0', '180', null, '180.01'],
    'best-visit' => ['1', '180', '0', '181'],
    'highest-checkout' => ['2', '180', '1', '181'],
    'leg-darts' => ['1', '200', '0', '201'],
];
foreach ($recordRanges as $recKey => [$min, $max, $belowMin, $aboveMax]) {
    check("achievement record $recKey min ok", !throws(fn () => $ach->create($recorder, uuid(), $rec($recKey, $min), null)));
    check("achievement record $recKey max ok", !throws(fn () => $ach->create($recorder, uuid(), $rec($recKey, $max), null)));
    if ($belowMin !== null) {
        check("achievement record $recKey below min refused", throws(fn () => $ach->create($recorder, uuid(), $rec($recKey, $belowMin), null)));
    }
    check("achievement record $recKey above max refused", throws(fn () => $ach->create($recorder, uuid(), $rec($recKey, $aboveMax), null)));
}
// match-average má minimum 0, pod ním je jen záporné číslo, které tvar hodnoty odmítne.
check('achievement record match-average below min refused', throws(fn () => $ach->create($recorder, uuid(), $rec('match-average', '-0.5'), null)));
check('achievement record decimal ok', !throws(fn () => $ach->create($recorder, uuid(), $rec('match-average', '57.25'), null)));
foreach (['1e2', ' 5', '+180', '5 ', '57.', '.5', '57.123', '1000', '0x10'] as $badValue) {
    check("achievement record value '$badValue' refused", throws(fn () => $ach->create($recorder, uuid(), $rec('best-visit', $badValue), null)));
}
$bad = static fn (array $a): array => ['kind' => 'achievement', 'achievement' => $a];
$good = ['source' => 'training', 'key' => 'k', 'title' => 'T'];
check('achievement rejects missing payload', throws(fn () => $ach->create($anna, uuid(), ['kind' => 'achievement', 'body' => 'x'], null)));
check('achievement rejects unknown source', throws(fn () => $ach->create($anna, uuid(), $bad(['source' => 'x'] + $good), null)));
check('achievement rejects empty title', throws(fn () => $ach->create($anna, uuid(), $bad(['title' => ' '] + $good), null)));
check('achievement rejects long title', throws(fn () => $ach->create($anna, uuid(), $bad(['title' => str_repeat('a', 81)] + $good), null)));
check('achievement rejects bad date', throws(fn () => $ach->create($anna, uuid(), $bad(['date' => '2026-13-40'] + $good), null)));
check('achievement rejects bad key', throws(fn () => $ach->create($anna, uuid(), $bad(['key' => 'Bad Key'] + $good), null)));
check('achievement career needs careerId shape', throws(fn () => $ach->create($anna, uuid(), $bad(['source' => 'career', 'careerId' => 'zz'] + $good), null)));
$oldAch = $old->show($anna, $achId);
check('old client sees achievement as placeholder', $oldAch['kind'] === 'text' && str_starts_with($oldAch['body'], 'Tenhle příspěvek potřebuje novější Dartiqo.'));
$achEd = $ach->show($anna, $achId);
check('achievement editable', $achEd['editable'] === ['body', 'location', 'audience', 'comments']);

// Kariérní úspěch se ověřuje proti kariéře autora
$career = static function (int $userId, string $publicId, string $status = 'active') use ($careerDb): int {
    return $careerDb->insert('career_saves', [
        'public_id' => $publicId, 'user_id' => $userId, 'name' => 'Kariéra', 'status' => $status,
        'difficulty' => 'normal', 'career_type' => 'realistic', 'start_level' => 'amateur', 'ability_mode' => 'beginner',
        'start_season' => 2026, 'current_season' => 2026, 'current_game_date' => '2026-01-01', 'simulation_seed' => 1,
    ]);
};
$careerAch = static function (int $careerId, string $key, string $title = 'Mistr 2027') use ($careerDb): void {
    $careerDb->insert('career_achievements', [
        'career_id' => $careerId, 'type' => 'title', 'title' => $title, 'detail' => 'Vyhrál jsi liga', 'game_date' => '2027-05-01', 'achievement_key' => $key,
    ]);
};
$ownCid = str_repeat('a', 24);
$foreignCid = str_repeat('b', 24);
$inactiveCid = str_repeat('c', 24);
$ownCareerId = $career($anna, $ownCid);
$careerAch($ownCareerId, 'title:42');
$careerAch($ownCareerId, 'first_title', 'První titul');
$careerAch($career($ben, $foreignCid), 'title:42');
$careerAch($career($anna, $inactiveCid, 'deleted'), 'title:42');
$careerSvc = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos, null, new SocialCareerAchievements($careerDb));
$careerSvc->setClientKinds(['post', 'achievement']);
$careerInput = static fn (string $cid, string $key = 'title:42', string $title = 'Podvrh'): array => ['kind' => 'achievement', 'achievement' => [
    'source' => 'career', 'key' => $key, 'title' => $title, 'careerId' => $cid]];
$careerPost = $careerSvc->create($anna, uuid(), $careerInput($ownCid), null);
check('career achievement verified', $careerPost['kind'] === 'achievement' && $careerPost['achievement']['careerId'] === $ownCid);
check('career achievement title from DB', $careerPost['achievement']['title'] === 'Mistr 2027'
    && $careerPost['achievement']['detail'] === 'Vyhrál jsi liga' && $careerPost['achievement']['date'] === '2027-05-01');
$rejected = static function (callable $fn): bool {
    try {
        $fn();
    } catch (InvalidArgumentException $e) {
        return $e->getMessage() === 'Tenhle úspěch v tvé kariéře není.';
    }

    return false;
};
$withValue = $careerInput($ownCid);
$withValue['achievement']['value'] = 'PODVRH';
check('career achievement value dropped', $careerSvc->create($anna, uuid(), $withValue, null)['achievement']['value'] === null);
check('career key with underscore ok', $careerSvc->create($anna, uuid(), $careerInput($ownCid, 'first_title'), null)['achievement']['title'] === 'První titul');
check('key with uppercase rejected', throws(fn () => $careerSvc->create($anna, uuid(), $careerInput($ownCid, 'Title:42'), null)));
check('key with space rejected', throws(fn () => $careerSvc->create($anna, uuid(), $careerInput($ownCid, 'title 42'), null)));
check('foreign career rejected', $rejected(fn () => $careerSvc->create($anna, uuid(), $careerInput($foreignCid), null)));
check('unknown key rejected', $rejected(fn () => $careerSvc->create($anna, uuid(), $careerInput($ownCid, 'nope'), null)));
check('inactive career rejected', $rejected(fn () => $careerSvc->create($anna, uuid(), $careerInput($inactiveCid), null)));
check('career achievement without verifier rejected', $rejected(fn () => $ach->create($anna, uuid(), $careerInput($ownCid), null)));
$queries = (new \App\Career\CareerEngine($careerDb, $main))->queries;
$apiRow = $queries->achievements(['id' => (int) $careerDb->fetch('SELECT id FROM career_saves WHERE public_id = ?', [$ownCid])['id']]);
check('career api exposes key', count($apiRow) === 2 && in_array('title:42', array_column($apiRow, 'key'), true) && in_array('first_title', array_column($apiRow, 'key'), true));

// Výzva (challenge)
$host = $user('hostch');
$fresh = static fn (): int => $user('ch' . bin2hex(random_bytes(4)));
$chs = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$chs->setClientKinds(['post', 'challenge']);
$chInput = static fn (array $c = [], string $body = 'Týden o průměr'): array => ['kind' => 'challenge', 'body' => $body, 'challenge' => $c + ['discipline' => 'average', 'days' => 7]];
$chPost = $chs->create($host, uuid(), $chInput(['description' => 'Kdo dá nejvyšší průměr']), null);
$c = $chPost['challenge'];
check('challenge stored', $chPost['kind'] === 'challenge' && $c['discipline'] === 'average' && $c['format'] === 'leaderboard' && $c['goal'] === null
    && $c['description'] === 'Kdo dá nejvyšší průměr' && $c['participants'] === 0 && $c['completed'] === 0 && $c['joined'] === false && $c['me'] === null
    && $c['top'] === [] && $c['ended'] === false && $chPost['body'] === 'Týden o průměr');
check('challenge times', preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $c['startsAt']) === 1
    && strtotime($c['endsAt']) - strtotime($c['startsAt']) === 7 * 86400 && abs(strtotime($c['startsAt']) - time()) < 10);
check('challenge accepts json string', $chs->create($host, uuid(), ['challenge' => json_encode(['discipline' => 'wins', 'days' => 3, 'goal' => 5])] + $chInput(), null)['challenge']['goal'] === 5);
$chGoal = $chs->create($host, uuid(), $chInput(['discipline' => 'oneEighties', 'goal' => 20, 'days' => 14]), null)['challenge'];
check('challenge default format goal', $chGoal['format'] === 'goal' && $chGoal['goal'] === 20);
$chLeader = $chs->create($host, uuid(), $chInput(['format' => 'leaderboard', 'goal' => 999]), null)['challenge'];
check('challenge leaderboard ignores goal', $chLeader['goal'] === null);
check('challenge average goal one decimal', $chs->create($host, uuid(), $chInput(['format' => 'goal', 'goal' => 60.46]), null)['challenge']['goal'] === 60.5);
$future = gmdate('Y-m-d\TH:i:s\Z', time() + 5 * 86400);
check('challenge future start', abs(strtotime($chs->create($host, uuid(), $chInput(['startsAt' => $future]), null)['challenge']['startsAt']) - (time() + 5 * 86400)) < 5);

// Tvar vstupu
check('challenge empty title', $message(fn () => $chs->create($host, uuid(), $chInput([], '  '), null)) === 'Napiš název výzvy.');
check('challenge long title', $message(fn () => $chs->create($host, uuid(), $chInput([], str_repeat('a', 101)), null)) === 'Název výzvy může mít nejvýše 100 znaků.');
check('challenge title 100 ok', !throws(fn () => $chs->create($fresh(), uuid(), $chInput([], str_repeat('a', 100)), null)));
check('challenge unknown discipline', $message(fn () => $chs->create($host, uuid(), $chInput(['discipline' => 'bull']), null)) === 'Taková disciplína ve výzvě není.');
check('challenge missing input', $message(fn () => $chs->create($host, uuid(), ['kind' => 'challenge', 'body' => 'x'], null)) === 'Taková disciplína ve výzvě není.');
check('challenge unknown format', $message(fn () => $chs->create($host, uuid(), $chInput(['format' => 'race']), null)) === 'Takový formát výzvy není.');
check('challenge goal required', $message(fn () => $chs->create($host, uuid(), $chInput(['discipline' => 'wins', 'format' => 'goal']), null)) === 'Zadej cíl výzvy.');
foreach (['average' => [20, 120], 'oneEighties' => [1, 500], 'checkout' => [2, 170], 'legDarts' => [9, 50], 'wins' => [1, 200]] as $discipline => [$lo, $hi]) {
    check("challenge $discipline goal below range", $message(fn () => $chs->create($host, uuid(), $chInput(['discipline' => $discipline, 'format' => 'goal', 'goal' => $lo - 1]), null)) === 'Cíl je mimo povolený rozsah.');
    check("challenge $discipline goal above range", $message(fn () => $chs->create($host, uuid(), $chInput(['discipline' => $discipline, 'format' => 'goal', 'goal' => $hi + 1]), null)) === 'Cíl je mimo povolený rozsah.');
    check("challenge $discipline goal edges ok", !throws(fn () => $chs->create($fresh(), uuid(), $chInput(['discipline' => $discipline, 'format' => 'goal', 'goal' => $lo]), null))
        && !throws(fn () => $chs->create($fresh(), uuid(), $chInput(['discipline' => $discipline, 'format' => 'goal', 'goal' => $hi]), null)));
}
check('challenge bad days', $message(fn () => $chs->create($host, uuid(), $chInput(['days' => 5]), null)) === 'Taková délka výzvy není.');
check('challenge missing days', $message(fn () => $chs->create($host, uuid(), ['kind' => 'challenge', 'body' => 'x', 'challenge' => ['discipline' => 'average']], null)) === 'Taková délka výzvy není.');
check('challenge start in 31 days', $message(fn () => $chs->create($host, uuid(), $chInput(['startsAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 31 * 86400)]), null)) === 'Výzva může začít nejpozději za 30 dní.');
check('challenge description 501', $message(fn () => $chs->create($host, uuid(), $chInput(['description' => str_repeat('a', 501)]), null)) === 'Popis může mít nejvýše 500 znaků.');
check('challenge description 500 ok', !throws(fn () => $chs->create($fresh(), uuid(), $chInput(['description' => str_repeat('a', 500)]), null)));

// Zapojení a odchod
$joinId = $chs->create($host, uuid(), $chInput(), null)['id'];
$joined = $chs->joinChallenge($ben, $joinId)['post']['challenge'];
check('challenge join', $joined['participants'] === 1 && $joined['joined'] === true && $joined['me'] === ['value' => null, 'rank' => null, 'completedAt' => null]);
check('challenge author sees not joined', $chs->show($host, $joinId)['challenge']['joined'] === false && $chs->show($host, $joinId)['challenge']['participants'] === 1);
$again = $chs->joinChallenge($ben, $joinId)['post']['challenge'];
check('challenge join twice no change', $again['participants'] === 1 && $again['joined'] === true);
$left = $chs->leaveChallenge($ben, $joinId)['post']['challenge'];
check('challenge leave', $left['participants'] === 0 && $left['joined'] === false && $left['me'] === null);
check('challenge leave twice no change', $chs->leaveChallenge($ben, $joinId)['post']['challenge']['participants'] === 0);
// Odchod smaže i zápasy a upraví completed_count
$chsRepo = new SocialRepository($social);
$joinPostId = (int) $social->fetch('SELECT id FROM social_posts WHERE uuid = ?', [$joinId])['id'];
$chs->joinChallenge($ben, $joinId);
$social->query('UPDATE social_challenge_entries SET value = 90, reached_at = UTC_TIMESTAMP(), completed_at = UTC_TIMESTAMP() WHERE post_id = ? AND user_id = ?', [$joinPostId, $ben]);
$social->query('UPDATE social_challenges SET completed_count = 1 WHERE post_id = ?', [$joinPostId]);
$social->insert('social_challenge_matches', ['post_id' => $joinPostId, 'user_id' => $ben, 'match_uuid' => uuid(), 'value' => 90, 'finished_at' => gmdate('Y-m-d H:i:s')]);
$chs->leaveChallenge($ben, $joinId);
$counts = $social->fetch('SELECT participant_count, completed_count FROM social_challenges WHERE post_id = ?', [$joinPostId]);
check('challenge leave clears matches and counts', (int) $counts['participant_count'] === 0 && (int) $counts['completed_count'] === 0
    && (int) $social->fetch('SELECT COUNT(*) AS n FROM social_challenge_matches WHERE post_id = ?', [$joinPostId])['n'] === 0
    && (int) $social->fetch('SELECT COUNT(*) AS n FROM social_challenge_entries WHERE post_id = ?', [$joinPostId])['n'] === 0);
$friendsOnly = $chs->create($host, uuid(), $chInput() + ['audience' => 'friends'], null)['id'];
check('challenge outside audience not found', throws(fn () => $chs->joinChallenge($ben, $friendsOnly), SocialNotFound::class));
$onlyMe = $chs->create($host, uuid(), $chInput() + ['audience' => 'me'], null)['id'];
check('challenge hidden audience not found', throws(fn () => $chs->joinChallenge($ben, $onlyMe), SocialNotFound::class));
$plainId = $chs->create($host, uuid(), ['kind' => 'text', 'body' => 'Jen text'], null)['id'];
check('challenge join non-challenge', $message(fn () => $chs->joinChallenge($ben, $plainId)) === 'Tohle není výzva.');

// Top a me (hodnoty doplní zápasy; tady přímo v DB)
$board = $chs->create($host, uuid(), $chInput(['discipline' => 'legDarts']), null)['id'];
$boardId = (int) $social->fetch('SELECT id FROM social_posts WHERE uuid = ?', [$board])['id'];
foreach ([$host, $ben, $dana] as $u) {
    $chs->joinChallenge($u, $board);
}
$set = static fn (int $u, ?float $v, ?string $at) => $social->query('UPDATE social_challenge_entries SET value = ?, reached_at = ? WHERE post_id = ? AND user_id = ?', [$v, $at, $boardId, $u]);
$set($host, 18, '2026-12-02 10:00:00');
$set($ben, 15, '2026-12-03 10:00:00');
$set($dana, null, null);
$top = $chs->show($dana, $board)['challenge'];
check('challenge legDarts ranks ascending', array_column($top['top'], 'rank') === [1, 2] && array_column($top['top'], 'value') === [15.0, 18.0]
    && $top['top'][0]['author']['username'] === 'ben' && $top['me'] === ['value' => null, 'rank' => null, 'completedAt' => null]);
check('challenge me rank', $chs->show($host, $board)['challenge']['me']['rank'] === 2 && $chs->show($ben, $board)['challenge']['me']['rank'] === 1);
$chOut = $chs->show($cyril, $board);
check('challenge top for non-joined viewer', $chOut['challenge']['joined'] === false && count($chOut['challenge']['top']) === 2);
check('challenge goal has no top', $chs->show($host, $chs->create($host, uuid(), $chInput(['discipline' => 'wins', 'goal' => 3]), null)['id'])['challenge']['top'] === []);
$board2 = $chs->create($host, uuid(), $chInput(['discipline' => 'average']), null)['id'];
$board2Id = (int) $social->fetch('SELECT id FROM social_posts WHERE uuid = ?', [$board2])['id'];
foreach ([$host, $ben] as $u) {
    $chs->joinChallenge($u, $board2);
}
$social->query('UPDATE social_challenge_entries SET value = 70, reached_at = ? WHERE post_id = ? AND user_id = ?', ['2026-12-05 10:00:00', $board2Id, $host]);
$social->query('UPDATE social_challenge_entries SET value = 70, reached_at = ? WHERE post_id = ? AND user_id = ?', ['2026-12-04 10:00:00', $board2Id, $ben]);
$tie = $chs->show($host, $board2)['challenge'];
check('challenge tie goes to earlier reached_at', $tie['top'][0]['author']['username'] === 'ben' && $tie['me']['rank'] === 2);
check('challenge top lists leaderboard repo', array_column($chsRepo->challenges()->leaderboard($board2Id, 10), 'user_id') === [$ben, $host]);
// Soukromý hráč mimo přátele není v top 3 (pořadí ostatních zůstává), sám sebe ale vidí
$board3 = $chs->create($host, uuid(), $chInput(['discipline' => 'legDarts']), null)['id'];
$board3Id = (int) $social->fetch('SELECT id FROM social_posts WHERE uuid = ?', [$board3])['id'];
foreach ([$host, $ben, $cyril] as $u) {
    $chs->joinChallenge($u, $board3);
}
foreach ([[$cyril, 10, '2026-12-01 10:00:00'], [$ben, 15, '2026-12-03 10:00:00'], [$host, 18, '2026-12-02 10:00:00']] as [$u, $v, $at]) {
    $social->query('UPDATE social_challenge_entries SET value = ?, reached_at = ? WHERE post_id = ? AND user_id = ?', [$v, $at, $board3Id, $u]);
}
$hiddenTop = $chs->show($ben, $board3)['challenge'];
check('challenge top hides private non-friend', array_column($hiddenTop['top'], 'rank') === [2, 3]
    && array_column(array_column($hiddenTop['top'], 'author'), 'username') === ['ben', 'hostch'] && $hiddenTop['me']['rank'] === 2);
$ownTop = $chs->show($cyril, $board3)['challenge'];
check('challenge top keeps private viewer', array_column($ownTop['top'], 'rank') === [1, 2, 3] && $ownTop['top'][0]['author']['username'] === 'cyril' && $ownTop['me']['rank'] === 1);

// Konec výzvy
$endId = $chs->create($host, uuid(), $chInput(), null)['id'];
$endPostId = (int) $social->fetch('SELECT id FROM social_posts WHERE uuid = ?', [$endId])['id'];
$chs->joinChallenge($ben, $endId);
$social->query("UPDATE social_challenges SET ends_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE post_id = ?", [$endPostId]);
check('challenge ended rejects join', $message(fn () => $chs->joinChallenge($dana, $endId)) === 'Výzva už skončila.');
check('challenge ended rejects leave', $message(fn () => $chs->leaveChallenge($ben, $endId)) === 'Výzva už skončila.');
check('challenge ended flag', $chs->show($ben, $endId)['challenge']['ended'] === true && $chs->show($ben, $endId)['challenge']['joined'] === true);

// Úpravy
$editId = $chs->create($host, uuid(), $chInput(), null)['id'];
check('challenge editable before participants', $chs->show($host, $editId)['editable'] === ['body', 'location', 'audience', 'comments']);
check('challenge body edit before participants', $chs->edit($host, $editId, ['body' => 'Nový název'])['body'] === 'Nový název');
check('challenge edit empty title', $message(fn () => $chs->edit($host, $editId, ['body' => ' '])) === 'Napiš název výzvy.');
check('challenge edit long title', $message(fn () => $chs->edit($host, $editId, ['body' => str_repeat('a', 101)])) === 'Název výzvy může mít nejvýše 100 znaků.');
$chs->joinChallenge($ben, $editId);
check('challenge editable after participants', $chs->show($host, $editId)['editable'] === ['location', 'audience', 'comments']);
check('challenge edit lock', throws(fn () => $chs->edit($host, $editId, ['body' => 'Jiný název'])));
check('challenge location after participants', $chs->edit($host, $editId, ['location' => ['name' => 'Praha']])['location']['name'] === 'Praha');

// Starý klient
$oldCh = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$oldCh->setClientKinds(['post']);
$oldChallenge = $oldCh->show($host, $editId);
check('old client sees challenge as placeholder', $oldChallenge['kind'] === 'text' && $oldChallenge['body'] === "Tenhle příspěvek potřebuje novější Dartiqo.\n\nNový název"
    && !array_key_exists('challenge', $oldChallenge));

// Výsledky výzev ze zápasů
$dartOf = static function (string $label): array {
    return match (true) {
        $label === 'MISS' => ['s' => 0, 'm' => 1],
        $label === 'BULL' => ['s' => 25, 'm' => 2],
        $label === '25' => ['s' => 25, 'm' => 1],
        default => ['s' => (int) substr($label, 1), 'm' => ['S' => 1, 'D' => 2, 'T' => 3][$label[0]]],
    };
};
/**
 * X01 zápas pro MatchPayload: $turns = [[hráč, 'T20 T20 T20', leg?], ...]. Skóre, zbytek, bust a zavření (double out)
 * dopočítá. $o: start, kinds (výchozí owner + guest), legs, at (konec zápasu), handicap (hráče 0).
 */
$x01 = static function (array $turns, array $o = []) use ($dartOf): array {
    $start = $o['start'] ?? 501;
    $kinds = $o['kinds'] ?? ['owner', 'guest'];
    $left = [];
    $visits = [];
    $winner = null;
    foreach ($turns as $turn) {
        [$p, $labels] = $turn;
        $leg = $turn[2] ?? 1;
        $before = $left[$leg][$p] ?? $start;
        $darts = array_map($dartOf, explode(' ', $labels));
        $score = array_sum(array_map(static fn (array $d): int => $d['s'] * $d['m'], $darts));
        $after = $before - $score;
        $bust = $after < 0 || $after === 1 || ($after === 0 && end($darts)['m'] !== 2);
        if ($bust) {
            $score = 0;
            $after = $before;
        }
        $left[$leg][$p] = $after;
        $visits[] = ['player' => $p, 'leg' => $leg, 'darts' => $darts, 'score' => $score, 'remaining' => $after, 'bust' => $bust, 'checkout' => $after === 0];
        if ($after === 0) {
            $winner = $p;
        }
    }
    $players = [];
    foreach ($kinds as $i => $kind) {
        $players[] = ['id' => uuid(), 'kind' => $kind, 'name' => 'Hráč ' . $i]
            + ($kind === 'bot' ? ['bot' => ['level' => 5]] : [])
            + ($i === 0 && isset($o['handicap']) ? ['handicap' => $o['handicap']] : []);
    }
    $at = $o['at'] ?? time() - 3600;

    return [
        'status' => 'finished',
        'config' => ['mode' => 'x01', 'startingScore' => $start, 'outRule' => 'double', 'legsToWin' => $o['legs'] ?? 1],
        'players' => $players,
        'visits' => $visits,
        'winner' => $winner,
        'startedAt' => gmdate('c', $at - 900),
        'finishedAt' => gmdate('c', $at),
    ];
};
$filler = [1, 'S1 S1 S1'];
$lostWith = static fn (array $ownerVisits, array $o = []) => $x01(array_merge(...array_map(
    static fn (string $v, int $i): array => [[0, $v], [1, ['T20 S20 S20', 'T20 S20 S20', 'T20 S20 S20', 'T20 S20 S20', 'T17 S10 D20'][$i] ?? 'S1 S1 S1']],
    $ownerVisits,
    array_keys($ownerVisits)
)), $o);
// Průměr 55,2 (276 bodů / 15 šipek) a 61,4 (307 / 15); soupeř zavře 501 na 15 šipek.
$avg552 = static fn (array $o = []) => $lostWith(['S20 S20 S20', 'S20 S20 S20', 'S20 S20 S20', 'S20 S20 S20', 'S12 S12 S12'], $o);
$avg614 = static fn (array $o = []) => $lostWith(['S20 S20 S20', 'S20 S20 S20', 'S20 S20 S20', 'S20 S20 S20', 'T17 S10 S6'], $o);
// Vítězné legy vlastníka: 12 šipek (140, 140, 140, 81) a 15 šipek (100 ×4, 101).
$win12 = static fn (int $leg = 1): array => [[0, 'T20 T20 S20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T20 T20 S20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T20 T20 S20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T15 S12 D12', $leg]];
$win15 = static fn (int $leg = 1): array => [[0, 'T20 S20 S20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T20 S20 S20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T20 S20 S20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T20 S20 S20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T17 S10 D20', $leg]];
// Dvě 180 a zavření 141 (9 šipek).
$two180 = static fn (int $leg = 1): array => [[0, 'T20 T20 T20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T20 T20 T20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T20 T19 D12', $leg]];
// Jedna 180 (180, 100, 140, 81 = 12 šipek).
$one180 = static fn (int $leg = 1): array => [[0, 'T20 T20 T20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T20 S20 S20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T20 T20 S20', $leg], [1, 'S1 S1 S1', $leg], [0, 'T15 S12 D12', $leg]];

$matchRepo = new MatchRepository($main);
$upload = static function (int $userId, array $input, ?string $clientId = null) use ($matchRepo): string {
    $clientId ??= uuid();
    $match = MatchPayload::parse($input);
    $matchRepo->save($userId, $clientId, $match, MatchStats::analyze($match));

    return $clientId;
};
$reader = new SocialMatchReader($main);
$audit = new MatchAudit();
$recorder = new ChallengeRecorder($reader, $audit, new SocialChallenges($social));
$chPostId = static fn (string $uuid): int => (int) $social->fetch('SELECT id FROM social_posts WHERE uuid = ?', [$uuid])['id'];
/** Výzva s termínem posunutým o $from/$to sekund od teď a hráči zapojenými před $joined sekundami. */
$challengeAt = static function (array $c, int $from, int $to, array $joiners, int $joined) use ($chs, $host, $chInput, $chPostId, $social): array {
    $uuid = $chs->create($host, uuid(), $chInput($c), null)['id'];
    $postId = $chPostId($uuid);
    foreach ($joiners as $u) {
        $chs->joinChallenge($u, $uuid);
    }
    $social->query('UPDATE social_challenges SET starts_at = ?, ends_at = ? WHERE post_id = ?', [gmdate('Y-m-d H:i:s', time() + $from), gmdate('Y-m-d H:i:s', time() + $to), $postId]);
    $social->query('UPDATE social_challenge_entries SET joined_at = ? WHERE post_id = ?', [gmdate('Y-m-d H:i:s', time() - $joined), $postId]);

    return [$uuid, $postId];
};
$entry = static fn (int $postId, int $u): ?array => $social->fetch('SELECT * FROM social_challenge_entries WHERE post_id = ? AND user_id = ?', [$postId, $u]);
$counted = static fn (int $postId, int $u): int => (int) $social->fetch('SELECT COUNT(*) AS n FROM social_challenge_matches WHERE post_id = ? AND user_id = ?', [$postId, $u])['n'];
$day = 86400;

// audit rejects forged visits
$auditUser = $fresh();
$lostId = $upload($auditUser, $avg552());
$lostLog = $reader->finished($auditUser, $lostId)['log'];
$wonId = $upload($auditUser, $x01($win12()));
$wonLog = $reader->finished($auditUser, $wonId)['log'];
check('reader finished shape', $reader->finished($auditUser, $lostId)['kind'] === 'local' && is_string($reader->finished($auditUser, $lostId)['finishedAt']) && is_array($lostLog['visits']));
check('reader unknown match', $reader->finished($auditUser, uuid()) === null && $reader->finished($fresh(), $lostId) === null);
$ownerVisits = static fn (array $log): array => array_keys(array_filter($log['visits'], static fn (array $v): bool => $v['player'] === 0));
check('audit valid lost match', $audit->trusted($lostLog, 0) === true);
check('audit valid won match', $audit->trusted($wonLog, 0) === true);
$forged = $lostLog;
$forged['visits'][$ownerVisits($lostLog)[0]]['darts'] = ['S20', 'S20', 'S19'];
check('audit rejects darts sum', $audit->trusted($forged, 0) === false);
$forged = $lostLog;
$forged['visits'][$ownerVisits($lostLog)[0]]['darts'] = ['S20', 'S20', 'S10', 'S10'];
check('audit rejects four darts', $audit->trusted($forged, 0) === false);
$lastOwner = $ownerVisits($lostLog)[4];
$forged = $lostLog;
$forged['visits'][$lastOwner] = ['score' => 179, 'after' => $lostLog['visits'][$lastOwner]['before'] - 179, 'enteredAsTotal' => true] + $forged['visits'][$lastOwner];
check('audit rejects score 179', $audit->trusted($forged, 0) === false);
$forged['visits'][$lastOwner] = ['score' => 180, 'after' => $lostLog['visits'][$lastOwner]['before'] - 180, 'darts' => ['T20', 'T20', 'T20']] + $forged['visits'][$lastOwner];
check('audit accepts entered total 180', $audit->trusted($forged, 0) === true);
$forged = $lostLog;
$second = $ownerVisits($lostLog)[1];
$forged['visits'][$second]['before'] += 20;
$forged['visits'][$second]['after'] += 20;
check('audit rejects broken chain', $audit->trusted($forged, 0) === false);
$forged = $lostLog;
$forged['visits'][$second]['after'] -= 20;
check('audit rejects after mismatch', $audit->trusted($forged, 0) === false);
$forged = $lostLog;
foreach ($ownerVisits($lostLog) as $i) {
    $forged['visits'][$i]['before'] -= 20;
    $forged['visits'][$i]['after'] -= 20;
}
check('audit rejects wrong leg start', $audit->trusted($forged, 0) === false);
$closeIdx = $ownerVisits($wonLog)[3];
$forged = $wonLog;
$forged['visits'][$closeIdx]['darts'] = ['T15', 'S12', 'S12', 'S12'];
check('audit rejects four dart close', $audit->trusted($forged, 0) === false);
$singleId = $upload($auditUser, $x01([[0, 'T20 T20 S20'], [1, 'S1 S1 S1'], [0, 'T20 T20 S20'], [1, 'S1 S1 S1'], [0, 'T20 T20 S20'], [1, 'S1 S1 S1'], [0, 'T17 S10 D10']]));
$singleLog = $reader->finished($auditUser, $singleId)['log'];
check('audit valid D10 close', $audit->trusted($singleLog, 0) === true);
$forged = $singleLog;
$forged['visits'][array_key_last($forged['visits'])]['darts'] = ['T17', 'S10', 'S20'];
check('audit rejects single close at double out', $audit->trusted($forged, 0) === false);
$forged = $singleLog;
$forged['visits'][array_key_last($forged['visits'])]['bust'] = true;
check('audit rejects bust with score', $audit->trusted($forged, 0) === false);
$forged = $lostLog;
$forged['players'][0]['result'] = 'won';
check('audit rejects win without own close', $audit->trusted($forged, 0) === false);
$bustId = $upload($auditUser, $x01([[0, 'T20 T20 T20'], [1, 'S1 S1 S1'], [0, 'T20 T20 T20'], [1, 'S1 S1 S1'], [0, 'T20 T20 T20'], [1, 'S1 S1 S1'], [0, 'T20 T19 D12']]));
check('audit valid with bust', $audit->trusted($reader->finished($auditUser, $bustId)['log'], 0) === true);
$cricket = $reader->finished($auditUser, $upload($auditUser, ['status' => 'finished', 'config' => ['mode' => 'cricket'], 'players' => [['id' => uuid(), 'kind' => 'owner'], ['id' => uuid(), 'kind' => 'guest']],
    'visits' => [['player' => 0, 'leg' => 1, 'darts' => [['s' => 20, 'm' => 3]], 'score' => 0]], 'winner' => 0, 'finishedAt' => gmdate('c', time() - 60)]))['log'];
check('audit non-x01 trusted', $audit->trusted($cricket, 0) === true);
$forged = $wonLog;
foreach ($ownerVisits($wonLog) as $n => $i) {
    $forged['visits'][$i] = ['darts' => [['T20', 'T20', 'S20', 'D12'][$n] ?? 'T20'], 'enteredAsTotal' => true] + $forged['visits'][$i];
}
check('audit rejects one dart total visits', $audit->trusted($forged, 0) === false);
$reviewer = $wonLog;
$reviewer['visits'] = [
    ['n' => 1, 'set' => 1, 'leg' => 1, 'player' => 0, 'darts' => ['T20'], 'score' => 180, 'before' => 501, 'after' => 321, 'enteredAsTotal' => true],
    ['n' => 2, 'set' => 1, 'leg' => 1, 'player' => 0, 'darts' => ['T20'], 'score' => 180, 'before' => 321, 'after' => 141, 'enteredAsTotal' => true],
    ['n' => 3, 'set' => 1, 'leg' => 1, 'player' => 0, 'darts' => ['D12'], 'score' => 141, 'before' => 141, 'after' => 0, 'checkout' => true, 'enteredAsTotal' => true],
];
check('audit rejects review forge (one dart totals)', $audit->trusted($reviewer, 0) === false);
$short = $lostLog;
$first = $ownerVisits($lostLog)[0];
$short['visits'][$first]['darts'] = ['T20'];
check('audit rejects one dart non-checkout visit', $audit->trusted($short, 0) === false);
// Zadání součtem jako v aplikaci: cesta doplněná MISS, zavření s méně šipkami, bust MISS šipkami.
$totalId = $upload($auditUser, ['status' => 'finished', 'config' => ['mode' => 'x01', 'startingScore' => 501, 'outRule' => 'double', 'entry' => 'total'],
    'players' => [['id' => uuid(), 'kind' => 'owner'], ['id' => uuid(), 'kind' => 'guest']],
    'visits' => [
        ['player' => 0, 'leg' => 1, 'darts' => [['s' => 0, 'm' => 1], ['s' => 20, 'm' => 3], ['s' => 20, 'm' => 3]], 'score' => 120, 'remaining' => 381, 'total' => true],
        ['player' => 1, 'leg' => 1, 'darts' => [['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1]], 'score' => 0, 'remaining' => 501, 'total' => true],
        ['player' => 0, 'leg' => 1, 'darts' => [['s' => 20, 'm' => 3], ['s' => 20, 'm' => 3], ['s' => 20, 'm' => 3]], 'score' => 180, 'remaining' => 201, 'total' => true],
        ['player' => 1, 'leg' => 1, 'darts' => [['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1]], 'score' => 0, 'remaining' => 501, 'total' => true],
        ['player' => 0, 'leg' => 1, 'darts' => [['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1]], 'score' => 0, 'remaining' => 201, 'bust' => true, 'total' => true],
        ['player' => 1, 'leg' => 1, 'darts' => [['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1]], 'score' => 0, 'remaining' => 501, 'total' => true],
        ['player' => 0, 'leg' => 1, 'darts' => [['s' => 0, 'm' => 1], ['s' => 20, 'm' => 3], ['s' => 20, 'm' => 3]], 'score' => 120, 'remaining' => 81, 'total' => true],
        ['player' => 1, 'leg' => 1, 'darts' => [['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1], ['s' => 0, 'm' => 1]], 'score' => 0, 'remaining' => 501, 'total' => true],
        ['player' => 0, 'leg' => 1, 'darts' => [['s' => 15, 'm' => 3], ['s' => 12, 'm' => 1], ['s' => 12, 'm' => 2]], 'score' => 81, 'remaining' => 0, 'checkout' => true, 'total' => true],
    ], 'winner' => 0, 'finishedAt' => gmdate('c', time() - 60)]);
check('audit legit total entry trusted', $audit->trusted($reader->finished($auditUser, $totalId)['log'], 0) === true);

// challenge records average
$pa = $fresh();
[$avgId, $avgPost] = $challengeAt(['discipline' => 'average'], -3 * $day, 4 * $day, [$pa], 2 * $day);
$m1 = $upload($pa, $avg552(['at' => time() - $day]));
$recorder->recordMatch($pa, $m1);
check('challenge records first average', (float) $entry($avgPost, $pa)['value'] === 55.2);
$t2 = time() - 12 * 3600;
$m2 = $upload($pa, $avg614(['at' => $t2]));
$recorder->recordMatch($pa, $m2);
$e = $entry($avgPost, $pa);
check('challenge records average', (float) $e['value'] === 61.4 && $e['best_match_uuid'] === $m2
    && $e['reached_at'] === gmdate('Y-m-d H:i:s', $t2) && $counted($avgPost, $pa) === 2);
$m3 = $upload($pa, $avg552(['at' => time() - 6 * 3600]));
$recorder->recordMatch($pa, $m3);
$e = $entry($avgPost, $pa);
check('challenge worse average keeps best', (float) $e['value'] === 61.4 && $e['best_match_uuid'] === $m2 && $e['reached_at'] === gmdate('Y-m-d H:i:s', $t2));
check('challenge present shows my value', $chs->show($pa, $avgId)['challenge']['me']['value'] === 61.4);
$viaHelper = $upload($pa, $avg552(['at' => time() - 3 * 3600]));
record_challenge_match($pa, $viaHelper);
check('record_challenge_match helper wiring', $counted($avgPost, $pa) === 4);

// challenge records sums
$ps = $fresh();
[$sumId, $sumPost] = $challengeAt(['discipline' => 'oneEighties', 'goal' => 5], -3 * $day, 4 * $day, [$ps], 2 * $day);
$s1 = $upload($ps, $x01($two180(), ['at' => time() - $day]));
$recorder->recordMatch($ps, $s1);
check('challenge sums first', (float) $entry($sumPost, $ps)['value'] === 2.0 && $entry($sumPost, $ps)['completed_at'] === null);
$s2 = $upload($ps, $x01(array_merge($two180(1), [[0, 'T20 T20 T20', 2], [1, 'S1 S1 S1', 2], [0, 'T20 S20 S20', 2], [1, 'S1 S1 S1', 2], [0, 'T20 T20 S20', 2], [1, 'S1 S1 S1', 2], [0, 'T15 S12 D12', 2]]), ['legs' => 2, 'at' => $ts2 = time() - 3600]));
check('challenge three 180 fixture', ($reader->finished($ps, $s2)['log']['players'][0]['stats']['scores180'] ?? 0) === 3);
$recorder->recordMatch($ps, $s2);
$e = $entry($sumPost, $ps);
$sumShown = $chs->show($ps, $sumId)['challenge'];
check('challenge records sums', (float) $e['value'] === 5.0 && $e['completed_at'] === gmdate('Y-m-d H:i:s', $ts2)
    && $sumShown['completed'] === 1 && $sumShown['me']['completedAt'] !== null);
$s3 = $upload($ps, $x01($one180(), ['at' => time() - 1800]));
$recorder->recordMatch($ps, $s3);
check('challenge completed counted once', (float) $entry($sumPost, $ps)['value'] === 6.0 && $chs->show($ps, $sumId)['challenge']['completed'] === 1
    && $entry($sumPost, $ps)['completed_at'] === gmdate('Y-m-d H:i:s', $ts2));
$zero = $upload($ps, $avg552(['at' => time() - 600]));
$recorder->recordMatch($ps, $zero);
check('challenge sum ignores match without 180', $counted($sumPost, $ps) === 3 && (float) $entry($sumPost, $ps)['value'] === 6.0);

// challenge records legDarts min
$pl = $fresh();
[$ldId, $ldPost] = $challengeAt(['discipline' => 'legDarts'], -3 * $day, 4 * $day, [$pl], 2 * $day);
$recorder->recordMatch($pl, $upload($pl, $x01($win12(), ['at' => time() - $day])));
$recorder->recordMatch($pl, $upload($pl, $x01($win15(), ['at' => time() - 3600])));
check('challenge records legDarts min', (float) $entry($ldPost, $pl)['value'] === 12.0 && $counted($ldPost, $pl) === 2);
$recorder->recordMatch($pl, $upload($pl, $avg552(['at' => time() - 1800])));
check('challenge legDarts ignores lost leg', $counted($ldPost, $pl) === 2);

// challenge wins
$pw = $fresh();
[$winId, $winPost] = $challengeAt(['discipline' => 'wins', 'goal' => 3], -3 * $day, 4 * $day, [$pw], 2 * $day);
$recorder->recordMatch($pw, $upload($pw, $x01($win12(), ['kinds' => ['owner', 'bot'], 'at' => time() - $day])));
check('challenge win against bot ignored', $entry($winPost, $pw)['value'] === null && $counted($winPost, $pw) === 0);
$recorder->recordMatch($pw, $upload($pw, $x01($win12(), ['kinds' => ['owner', 'ghost'], 'at' => time() - $day])));
check('challenge win against ghost ignored', $counted($winPost, $pw) === 0);
$recorder->recordMatch($pw, $upload($pw, $avg552(['at' => time() - $day])));
check('challenge lost match no win', $counted($winPost, $pw) === 0);
$recorder->recordMatch($pw, $upload($pw, $x01($win12(), ['at' => time() - 3600])));
check('challenge wins against guest', (float) $entry($winPost, $pw)['value'] === 1.0 && $counted($winPost, $pw) === 1);
$recorder->recordMatch($pw, $upload($pw, $x01($win15(), ['kinds' => ['owner', 'friend', 'guest'], 'at' => time() - 1800])));
check('challenge wins sum', (float) $entry($winPost, $pw)['value'] === 2.0);
$forgedWin = $upload($pw, $x01($win12(), ['at' => time() - 1200]));
$fw = $reader->finished($pw, $forgedWin)['log'];
$fw['visits'][array_key_last($fw['visits'])]['darts'] = ['T15', 'S12', 'S12'];
$main->query('UPDATE matches SET log = ? WHERE user_id = ? AND client_id = ?', [json_encode($fw), $pw, $forgedWin]);
$recorder->recordMatch($pw, $forgedWin);
check('challenge forged win ignored', (float) $entry($winPost, $pw)['value'] === 2.0);

// challenge window and dedupe
$pd = $fresh();
[$wId, $wPost] = $challengeAt(['discipline' => 'average'], -3 * $day, 4 * $day, [$pd], 2 * $day);
$recorder->recordMatch($pd, $upload($pd, $avg614(['at' => time() - (int) (2.5 * $day)])));
check('challenge match before join ignored', $counted($wPost, $pd) === 0 && $entry($wPost, $pd)['value'] === null);
$recorder->recordMatch($pd, $upload($pd, $avg614(['at' => time() - $day, 'start' => 301])));
check('challenge 301 ignored for average', $counted($wPost, $pd) === 0);
$recorder->recordMatch($pd, $upload($pd, $avg614(['at' => time() - $day, 'handicap' => ['outRule' => 'straight']])));
check('challenge handicap ignored', $counted($wPost, $pd) === 0);
$dup = $upload($pd, $avg552(['at' => time() - $day]));
$recorder->recordMatch($pd, $dup);
$recorder->recordMatch($pd, $dup);
$upload($pd, $avg552(['at' => time() - $day]), $dup);
$recorder->recordMatch($pd, $dup);
check('challenge same match counted once', $counted($wPost, $pd) === 1 && (float) $entry($wPost, $pd)['value'] === 55.2);
[$w2Id, $w2Post] = $challengeAt(['discipline' => 'average'], -1 * $day, 6 * $day, [$pd], 5 * $day);
$recorder->recordMatch($pd, $upload($pd, $avg614(['at' => time() - 2 * $day])));
check('challenge match before startsAt ignored', $counted($w2Post, $pd) === 0);
$recorder->recordMatch($pd, $upload($pd, $avg614(['at' => time() - 3600])));
check('challenge match inside window counted', $counted($w2Post, $pd) === 1);
[$w3Id, $w3Post] = $challengeAt(['discipline' => 'average'], -3 * $day, -3600, [$pd], 2 * $day);
$recorder->recordMatch($pd, $upload($pd, $avg614(['at' => time() - 1800])));
check('challenge match after endsAt ignored', $counted($w3Post, $pd) === 0);
$notJoined = $fresh();
$recorder->recordMatch($notJoined, $upload($notJoined, $avg614(['at' => time() - 3600])));
check('challenge not joined ignored', (int) $social->fetch('SELECT COUNT(*) AS n FROM social_challenge_matches WHERE user_id = ?', [$notJoined])['n'] === 0);
$forgedAvg = $upload($pd, $avg614(['at' => time() - 600]));
$fa = $reader->finished($pd, $forgedAvg)['log'];
$fa['visits'][0]['darts'] = ['T20', 'T20', 'S20'];
$main->query('UPDATE matches SET log = ? WHERE user_id = ? AND client_id = ?', [json_encode($fa), $pd, $forgedAvg]);
$w2Before = $counted($w2Post, $pd);
$recorder->recordMatch($pd, $forgedAvg);
check('challenge forged local match ignored', $counted($w2Post, $pd) === $w2Before);

// online match counts without audit
$main->query("UPDATE matches SET kind = 'online' WHERE user_id = ? AND client_id = ?", [$pd, $forgedAvg]);
$recorder->recordMatch($pd, $forgedAvg);
check('online match counts without audit', $counted($w2Post, $pd) === $w2Before + 1);
$main->query("UPDATE matches SET status = 'abandoned' WHERE user_id = ? AND client_id = ?", [$pd, $dup]);
check('reader ignores unfinished', $reader->finished($pd, $dup) === null);

// leaderboard ties and order
[$la, $lb, $lc, $ld, $le] = [$fresh(), $fresh(), $fresh(), $fresh(), $fresh()];
[$lbId, $lbPost] = $challengeAt(['discipline' => 'average'], -3 * $day, 4 * $day, [$la, $lb, $lc, $ld, $le], 2 * $day);
$recorder->recordMatch($la, $upload($la, $avg614(['at' => time() - 10 * 3600])));
$recorder->recordMatch($lb, $upload($lb, $avg614(['at' => time() - 20 * 3600])));
$recorder->recordMatch($lc, $upload($lc, $avg552(['at' => time() - 3600])));
$recorder->recordMatch($le, $upload($le, $avg552(['at' => time() - 7200])));
$board = $chs->challengeLeaderboard($la, $lbId);
$names = array_map(static fn (array $l): string => $l['author']['username'], $board['entries']);
$byId = array_column($main->fetchAll('SELECT id, username FROM users'), 'username', 'id');
check('leaderboard ties and order', $names === [$byId[$lb], $byId[$la], $byId[$le], $byId[$lc], $byId[$ld]]
    && array_column($board['entries'], 'rank') === [1, 2, 3, 4, null]
    && array_column($board['entries'], 'value') === [61.4, 61.4, 55.2, 55.2, null]);
check('leaderboard me', $board['me'] === ['rank' => 2, 'value' => 61.4, 'completedAt' => null]);
check('leaderboard me not joined', $chs->challengeLeaderboard($host, $lbId)['me'] === null);
check('leaderboard entry shape', array_keys($board['entries'][0]) === ['rank', 'author', 'value', 'completedAt'] && isset($board['entries'][0]['author']['publicId']));
$lbShown = $chs->show($ld, $lbId)['challenge'];
check('leaderboard present top max 3', count($lbShown['top']) === 3 && array_column($lbShown['top'], 'rank') === [1, 2, 3] && $lbShown['me']['rank'] === null);
[$ldId2, $ldPost2] = $challengeAt(['discipline' => 'legDarts'], -3 * $day, 4 * $day, [$la, $lb], 2 * $day);
$recorder->recordMatch($la, $upload($la, $x01($win15(), ['at' => time() - 3600])));
$recorder->recordMatch($lb, $upload($lb, $x01($win12(), ['at' => time() - 1800])));
check('leaderboard legDarts ascending', array_column($chs->challengeLeaderboard($la, $ldId2)['entries'], 'value') === [12.0, 15.0]
    && $chs->challengeLeaderboard($la, $ldId2)['entries'][0]['author']['username'] === $byId[$lb]);
[$goalId, $goalPost] = $challengeAt(['discipline' => 'oneEighties', 'goal' => 2], -3 * $day, 4 * $day, [$la, $lb, $lc], 2 * $day);
$recorder->recordMatch($la, $upload($la, $x01($two180(), ['at' => $tg = time() - 20 * 3600])));
$recorder->recordMatch($lb, $upload($lb, $x01($two180(), ['at' => time() - 10 * 3600])));
$recorder->recordMatch($lb, $upload($lb, $x01($one180(), ['at' => time() - 5 * 3600])));
$recorder->recordMatch($lc, $upload($lc, $x01($one180(), ['at' => time() - 30 * 3600])));
$goalBoard = $chs->challengeLeaderboard($lc, $goalId);
check('leaderboard goal completed first by completedAt', array_map(static fn (array $l): string => $l['author']['username'], $goalBoard['entries']) === [$byId[$la], $byId[$lb], $byId[$lc]]
    && array_column($goalBoard['entries'], 'value') === [2.0, 3.0, 1.0] && $goalBoard['entries'][0]['completedAt'] === gmdate('Y-m-d\TH:i:s\Z', $tg)
    && $goalBoard['entries'][2]['completedAt'] === null);
check('leaderboard goal me rank', $chs->show($lb, $goalId)['challenge']['me']['rank'] === 2 && $goalBoard['me']['rank'] === 3);
$hiddenBoard = $chs->create($host, uuid(), $chInput() + ['audience' => 'me'], null)['id'];
check('leaderboard hidden post not found', throws(fn () => $chs->challengeLeaderboard($ben, $hiddenBoard), SocialNotFound::class));
check('leaderboard non-challenge', $message(fn () => $chs->challengeLeaderboard($host, $chs->create($host, uuid(), ['kind' => 'text', 'body' => 'x'], null)['id'])) === 'Tohle není výzva.');

// recorder failure keeps match upload
$previousLog = ini_set('error_log', '/dev/null');
$broken = new Database(['database' => 'dartiqo_missing_test'] + $cfg);
$failId = $upload($pd, $avg614(['at' => time() - 300]));
check('recorder failure keeps match upload', !throws(fn () => (new ChallengeRecorder($reader, $audit, new SocialChallenges($broken)))->recordMatch($pd, $failId), Throwable::class)
    && !throws(fn () => (new ChallengeRecorder($reader, $audit, new SocialChallenges($main)))->recordMatch($pd, $failId), Throwable::class)
    && !throws(fn () => (new ChallengeRecorder(new SocialMatchReader($broken), $audit, new SocialChallenges($social)))->recordMatch($pd, $failId), Throwable::class)
    && $reader->finished($pd, $failId) !== null);
ini_set('error_log', $previousLog === false ? '' : $previousLog);

// Hledám soupeře (find_opponent)
$ohost = $user('opphost');
$op1 = $user('oppone');
$op2 = $user('opptwo');
$op3 = $user('oppthree');
$pidOf = static fn (int $u): string => (string) $main->fetch('SELECT public_id FROM users WHERE id = ?', [$u])['public_id'];
$ops = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos, null, null, new SocialMatchReader($main));
$ops->setClientKinds(['post', 'find_opponent']);
$oppAt = static fn (int $plusSeconds = 86400): string => gmdate('Y-m-d\TH:i:s\Z', time() + $plusSeconds);
$oppInput = static fn (array $o = [], string $body = '', array $extra = []): array => ['kind' => 'find_opponent', 'body' => $body, 'opponent' => $o + [
    'mode' => 'x01', 'startingScore' => 501, 'outRule' => 'double', 'legsToWin' => 3, 'setsToWin' => 1, 'format' => 'firstTo', 'online' => false, 'at' => $oppAt(),
]] + $extra;
$oppNew = static fn (array $o = [], string $body = '', array $extra = []): array => $ops->create($ohost, uuid(), $oppInput($o, $body, $extra), null);

$o1 = $oppNew(['levelMin' => 40, 'levelMax' => 60], 'Zahrajeme 501?', ['location' => ['name' => 'Hospoda U Šipky']]);
$op = $o1['opponent'];
check('opponent stored', $o1['kind'] === 'find_opponent' && $op['mode'] === 'x01' && $op['startingScore'] === 501 && $op['outRule'] === 'double'
    && $op['legsToWin'] === 3 && $op['setsToWin'] === 1 && $op['format'] === 'firstTo' && $op['online'] === false
    && $op['levelMin'] === 40 && $op['levelMax'] === 60 && $o1['location']['name'] === 'Hospoda U Šipky'
    && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $op['at']) === 1
    && $op['status'] === 'open' && $op['offers'] === 0 && $op['myStatus'] === null && $op['applicants'] === [] && $op['opponent'] === null && $op['lobbyCode'] === null);
$oppRow = $social->fetch('SELECT payload FROM social_posts WHERE uuid = ?', [$o1['id']]);
$stored = json_decode((string) $oppRow['payload'], true)['opponent'];
check('opponent payload server state', $stored['status'] === 'open' && $stored['opponentId'] === null && $stored['lobbyCode'] === null && $stored['lobbyAt'] === null);
$forged = $oppNew(['status' => 'agreed', 'opponentId' => $op1, 'lobbyCode' => 'ABCDEF', 'lobbyAt' => $oppAt()]);
$forgedStored = json_decode((string) $social->fetch('SELECT payload FROM social_posts WHERE uuid = ?', [$forged['id']])['payload'], true)['opponent'];
check('opponent server state not from client', $forged['opponent']['status'] === 'open' && $forgedStored['opponentId'] === null && $forgedStored['lobbyCode'] === null && $forgedStored['lobbyAt'] === null);
$offlineCricket = $oppNew(['mode' => 'cricket', 'startingScore' => null, 'outRule' => null]);
check('opponent cricket has no x01 rules', $offlineCricket['opponent']['startingScore'] === null && $offlineCricket['opponent']['outRule'] === null);
check('opponent accepts json string', $ops->create($ohost, uuid(), ['kind' => 'find_opponent', 'body' => '', 'opponent' => json_encode($oppInput()['opponent'])], null)['opponent']['mode'] === 'x01');
check('opponent zone-less at is UTC', abs(strtotime($ops->create($ohost, uuid(), $oppInput(['at' => gmdate('Y-m-d\TH:i:s', time() + 7200)]), null)['opponent']['at']) - (time() + 7200)) < 5);
check('opponent offset at converted', abs(strtotime($ops->create($ohost, uuid(), $oppInput(['at' => gmdate('Y-m-d\TH:i:s', time() + 10800) . '+02:00']), null)['opponent']['at']) - (time() + 3600)) < 5);

$bad = static fn (array $o, string $body = ''): ?string => $message(fn () => $ops->create($ohost, uuid(), $oppInput($o, $body), null));
check('opponent shape: unknown mode', $bad(['mode' => 'golf']) === 'Takový herní režim není.');
check('opponent shape: online cricket', $bad(['mode' => 'cricket', 'online' => true]) === 'Online jde hrát jen X01.');
check('opponent shape: startingScore 401', $bad(['startingScore' => 401]) === 'Takové pravidlo zápasu není.');
check('opponent shape: unknown outRule', $bad(['outRule' => 'triple']) === 'Takové pravidlo zápasu není.');
check('opponent shape: unknown format', $bad(['format' => 'race']) === 'Takové pravidlo zápasu není.');
check('opponent shape: legs 0 and 16', $bad(['legsToWin' => 0]) === 'Takové pravidlo zápasu není.' && $bad(['legsToWin' => 16]) === 'Takové pravidlo zápasu není.');
check('opponent shape: sets 0 and 12', $bad(['setsToWin' => 0]) === 'Takové pravidlo zápasu není.' && $bad(['setsToWin' => 12]) === 'Takové pravidlo zápasu není.');
check('opponent shape: legs and sets edges ok', !throws(fn () => $ops->create($ohost, uuid(), $oppInput(['legsToWin' => 15, 'setsToWin' => 11]), null)));
check('opponent shape: levelMin > levelMax', $bad(['levelMin' => 70, 'levelMax' => 60]) === 'Úroveň je mimo rozsah.');
check('opponent shape: level out of range', $bad(['levelMax' => 181]) === 'Úroveň je mimo rozsah.' && $bad(['levelMin' => -1]) === 'Úroveň je mimo rozsah.' && $bad(['levelMin' => 'x']) === 'Úroveň je mimo rozsah.');
check('opponent shape: level one side and edges ok', !throws(fn () => $ops->create($ohost, uuid(), $oppInput(['levelMin' => 0]), null)) && !throws(fn () => $ops->create($ohost, uuid(), $oppInput(['levelMin' => 180, 'levelMax' => 180]), null)));
check('opponent shape: at in 61 days', $bad(['at' => $oppAt(61 * 86400)]) === 'Termín může být nejvýš za 60 dní.');
check('opponent shape: at in 59 days ok', $bad(['at' => $oppAt(59 * 86400)]) === null);
check('opponent shape: at in the past', $bad(['at' => $oppAt(-3600)]) === 'Zadej, kdy chceš hrát.');
check('opponent shape: at 4 minutes ago tolerated', $bad(['at' => $oppAt(-240)]) === null);
check('opponent shape: at missing or junk', $bad(['at' => null]) === 'Zadej, kdy chceš hrát.' && $bad(['at' => 'zítra']) === 'Zadej, kdy chceš hrát.');
check('opponent shape: missing input', $message(fn () => $ops->create($ohost, uuid(), ['kind' => 'find_opponent', 'body' => ''], null)) === 'Takový herní režim není.');
check('opponent shape: body 501', $bad([], str_repeat('a', 501)) === 'Text může mít nejvýše 500 znaků.');
check('opponent shape: body 500 ok', $bad([], str_repeat('a', 500)) === null);

// nabídka a stažení
$offerId = $o1['id'];
$r = $ops->offerOpponent($op1, $offerId)['post']['opponent'];
check('opponent offer', $r['offers'] === 1 && $r['myStatus'] === 'offered' && $r['applicants'] === []);
check('opponent offer twice no change', $ops->offerOpponent($op1, $offerId)['post']['opponent']['offers'] === 1);
$ops->offerOpponent($op2, $offerId);
check('opponent offers counted', $ops->show($op3, $offerId)['opponent']['offers'] === 2 && $ops->show($op3, $offerId)['opponent']['myStatus'] === null);
$ownerView = $ops->show($ohost, $offerId)['opponent'];
check('opponent author sees applicants', $ownerView['offers'] === 2 && count($ownerView['applicants']) === 2 && $ownerView['myStatus'] === null
    && array_column($ownerView['applicants'], 'status') === ['offered', 'offered']
    && in_array('oppone', array_map(static fn (array $a): string => $a['author']['username'], $ownerView['applicants']), true));
check('opponent others do not see applicants', $ops->show($op1, $offerId)['opponent']['applicants'] === []);
$w = $ops->withdrawOpponent($op2, $offerId)['post']['opponent'];
check('opponent withdraw', $w['offers'] === 1 && $w['myStatus'] === 'withdrawn');
check('opponent withdraw twice no change', $ops->withdrawOpponent($op2, $offerId)['post']['opponent']['offers'] === 1);
check('opponent withdraw without offer no change', $ops->withdrawOpponent($op3, $offerId)['post']['opponent']['myStatus'] === null);
check('opponent withdrawn not in applicants', count($ops->show($ohost, $offerId)['opponent']['applicants']) === 1);
check('opponent re-offer after withdraw', $ops->offerOpponent($op2, $offerId)['post']['opponent']['myStatus'] === 'offered');
$ops->withdrawOpponent($op2, $offerId);
check('opponent author cannot offer', $message(fn () => $ops->offerOpponent($ohost, $offerId)) === 'Na vlastní nabídku se nehlásíš.');
$friendsOpp = $oppNew([], '', ['audience' => 'friends'])['id'];
check('opponent outside audience not found', throws(fn () => $ops->offerOpponent($op3, $friendsOpp), SocialNotFound::class));
check('opponent outside audience withdraw not found', throws(fn () => $ops->withdrawOpponent($op3, $friendsOpp), SocialNotFound::class));
check('opponent offer non-opponent post', $message(fn () => $ops->offerOpponent($op1, $ops->create($ohost, uuid(), ['kind' => 'text', 'body' => 'Jen text'], null)['id'])) === 'Tohle není hledání soupeře.');

// edit lock
$lockId = $oppNew([], 'Edit')['id'];
check('opponent editable before offer', $ops->show($ohost, $lockId)['editable'] === ['body', 'location', 'audience', 'comments']);
check('opponent edit audience before offer ok', !throws(fn () => $ops->edit($ohost, $lockId, ['audience' => 'friends'])));
$ops->edit($ohost, $lockId, ['audience' => 'everyone']);
$ops->offerOpponent($op1, $lockId);
check('opponent editable after offer', $ops->show($ohost, $lockId)['editable'] === ['body', 'location', 'comments']);
check('opponent edit lock: audience refused', $message(fn () => $ops->edit($ohost, $lockId, ['audience' => 'friends'])) === 'Tohle už po zveřejnění upravit nejde.');
check('opponent edit lock: body passes', $ops->edit($ohost, $lockId, ['body' => 'Nový text'])['body'] === 'Nový text');
check('opponent edit body 501 refused', $message(fn () => $ops->edit($ohost, $lockId, ['body' => str_repeat('a', 501)])) === 'Text může mít nejvýše 500 znaků.');
$ops->withdrawOpponent($op1, $lockId);
check('opponent edit stays locked after withdraw', $ops->show($ohost, $lockId)['editable'] === ['body', 'location', 'comments']);
// souběh: nabídka přišla po výpočtu povolených polí, ale před zápisem
$staleLock = $oppNew([], 'Souběh')['id'];
$staleId = (int) $social->fetch('SELECT id FROM social_posts WHERE uuid = ?', [$staleLock])['id'];
$social->insert('social_opponent_responses', ['post_id' => $staleId, 'user_id' => $op1, 'status' => 'offered']);
check('opponent edit lock enforced under row lock', throws(fn () => (new SocialRepository($social))->updatePost($staleId, ['audience' => 'friends'], null, false, lockedByOpponent: true)));

// accept
$accId = $oppNew([], 'Přijmu')['id'];
$ops->offerOpponent($op1, $accId);
$ops->offerOpponent($op2, $accId);
check('opponent accept only by author', $message(fn () => $ops->acceptOpponent($op1, $accId, $pidOf($op1))) === 'Soupeře vybírá autor.');
check('opponent accept unknown player', $message(fn () => $ops->acceptOpponent($ohost, $accId, str_pad('neexistuje', 24, '0'))) === 'Tenhle hráč se nenabídl.');
check('opponent accept player who never offered', $message(fn () => $ops->acceptOpponent($ohost, $accId, $pidOf($op3))) === 'Tenhle hráč se nenabídl.');
check('opponent bookmark none before accept', $social->fetch('SELECT COUNT(*) AS n FROM social_bookmarks WHERE user_id = ?', [$op1])['n'] == 0);
$a = $ops->acceptOpponent($ohost, $accId, $pidOf($op1))['post']['opponent'];
check('opponent accept', $a['status'] === 'agreed' && $a['opponent']['username'] === 'oppone' && $a['applicants'] === [] && $a['offers'] === 1);
$accRow = (int) $social->fetch('SELECT id FROM social_posts WHERE uuid = ?', [$accId])['id'];
$statuses = array_column($social->fetchAll('SELECT user_id, status FROM social_opponent_responses WHERE post_id = ?', [$accRow]), 'status', 'user_id');
check('opponent accept declines others', $statuses[$op1] === 'accepted' && $statuses[$op2] === 'declined');
check('opponent accept bookmarks for opponent', (int) $social->fetch('SELECT COUNT(*) AS n FROM social_bookmarks WHERE user_id = ? AND post_id = ?', [$op1, $accRow])['n'] === 1
    && $ops->show($op1, $accId)['bookmarked'] === true);
check('opponent visible to author and opponent only', $ops->show($ohost, $accId)['opponent']['opponent']['username'] === 'oppone'
    && $ops->show($op1, $accId)['opponent']['opponent']['username'] === 'oppone'
    && $ops->show($op3, $accId)['opponent']['opponent'] === null && $ops->show($op2, $accId)['opponent']['opponent'] === null
    && $ops->show($op3, $accId)['opponent']['status'] === 'agreed');
check('opponent myStatus after accept', $ops->show($op1, $accId)['opponent']['myStatus'] === 'accepted' && $ops->show($op2, $accId)['opponent']['myStatus'] === 'declined');
check('opponent offer after agreed refused', $message(fn () => $ops->offerOpponent($op3, $accId)) === 'Nabídka už je uzavřená.');
check('opponent accepted cannot withdraw', $message(fn () => $ops->withdrawOpponent($op1, $accId)) === 'Nabídka už je uzavřená.'
    && $ops->show($op1, $accId)['opponent']['myStatus'] === 'accepted');
check('opponent editable after offers', $ops->show($ohost, $accId)['editable'] === ['body', 'location', 'comments']);

// accept withdrawn or twice
$wtId = $oppNew([], 'Stažená')['id'];
$ops->offerOpponent($op1, $wtId);
$ops->offerOpponent($op2, $wtId);
$ops->withdrawOpponent($op1, $wtId);
check('accept withdrawn or twice: withdrawn', $message(fn () => $ops->acceptOpponent($ohost, $wtId, $pidOf($op1))) === 'Tenhle hráč se nenabídl.'
    && $ops->show($ohost, $wtId)['opponent']['status'] === 'open');
$ops->acceptOpponent($ohost, $wtId, $pidOf($op2));
check('accept withdrawn or twice: twice', $message(fn () => $ops->acceptOpponent($ohost, $wtId, $pidOf($op2))) === 'Nabídka už je uzavřená.'
    && $message(fn () => $ops->acceptOpponent($ohost, $wtId, $pidOf($op1))) === 'Nabídka už je uzavřená.'
    && $ops->show($ohost, $wtId)['opponent']['opponent']['username'] === 'opptwo');
$wtRow = (int) $social->fetch('SELECT id FROM social_posts WHERE uuid = ?', [$wtId])['id'];
check('accept withdrawn or twice: nobody overwritten', json_decode((string) $social->fetch('SELECT payload FROM social_posts WHERE id = ?', [$wtRow])['payload'], true)['opponent']['opponentId'] === $op2
    && $social->fetch('SELECT status FROM social_opponent_responses WHERE post_id = ? AND user_id = ?', [$wtRow, $op1])['status'] === 'withdrawn');

// close
$clId = $oppNew([], 'Zavřu')['id'];
$ops->offerOpponent($op1, $clId);
check('opponent close only by author', $message(fn () => $ops->closeOpponent($op1, $clId)) === 'Tohle smí jen autor.');
check('opponent close', $ops->closeOpponent($ohost, $clId)['post']['opponent']['status'] === 'closed');
check('opponent close twice refused', $message(fn () => $ops->closeOpponent($ohost, $clId)) === 'Nabídka už je uzavřená.');
check('opponent offer after close refused', $message(fn () => $ops->offerOpponent($op2, $clId)) === 'Nabídka už je uzavřená.');
check('opponent accept after close refused', $message(fn () => $ops->acceptOpponent($ohost, $clId, $pidOf($op1))) === 'Nabídka už je uzavřená.');
check('opponent close after agreed refused', $message(fn () => $ops->closeOpponent($ohost, $accId)) === 'Nabídka už je uzavřená.');

// lobby
$lbId = $oppNew(['online' => true], 'Online')['id'];
$lbRow = (int) $social->fetch('SELECT id FROM social_posts WHERE uuid = ?', [$lbId])['id'];
$lobbyRow = static fn (int $host, string $code, string $status = 'lobby', string $kind = 'online'): int => $main->insert('matches', [
    'public_id' => bin2hex(random_bytes(12)), 'user_id' => $host, 'client_id' => uuid(), 'status' => $status, 'mode' => 'x01', 'title' => 'Lobby',
    'player_count' => 2, 'kind' => $kind, 'code' => $code, 'started_at' => gmdate('Y-m-d H:i:s'), 'log' => '{}',
]);
$ops->offerOpponent($op1, $lbId);
check('opponent lobby before agreed refused', $message(fn () => $ops->lobbyOpponent($ohost, $lbId, 'ABCDEF')) === 'Nejdřív vyber soupeře.');
$ops->acceptOpponent($ohost, $lbId, $pidOf($op1));
check('opponent lobby only by author', $message(fn () => $ops->lobbyOpponent($op1, $lbId, 'ABCDEF')) === 'Tohle smí jen autor.');
check('opponent lobby code unknown', $message(fn () => $ops->lobbyOpponent($ohost, $lbId, 'ABCDEF')) === 'Taková lobby není.');
check('opponent lobby code junk', $message(fn () => $ops->lobbyOpponent($ohost, $lbId, 'x')) === 'Taková lobby není.' && $message(fn () => $ops->lobbyOpponent($ohost, $lbId, '')) === 'Taková lobby není.');
$lobbyRow($op3, 'FOREIG');
check('opponent lobby of someone else', $message(fn () => $ops->lobbyOpponent($ohost, $lbId, 'FOREIG')) === 'Taková lobby není.');
$lobbyRow($ohost, 'LIVEXX', 'live');
check('opponent lobby not in lobby state', $message(fn () => $ops->lobbyOpponent($ohost, $lbId, 'LIVEXX')) === 'Taková lobby není.');
$lobbyRow($ohost, 'LOCALX', 'lobby', 'local');
check('opponent lobby local match', $message(fn () => $ops->lobbyOpponent($ohost, $lbId, 'LOCALX')) === 'Taková lobby není.');
$lobbyRow($ohost, 'GOODCD');
$l = $ops->lobbyOpponent($ohost, $lbId, 'goodcd')['post']['opponent'];
check('opponent lobby code valid', $l['lobbyCode'] === 'GOODCD' && $l['status'] === 'agreed');
check('opponent lobby code visible to two players only', $ops->show($op1, $lbId)['opponent']['lobbyCode'] === 'GOODCD' && $ops->show($ohost, $lbId)['opponent']['lobbyCode'] === 'GOODCD'
    && $ops->show($op3, $lbId)['opponent']['lobbyCode'] === null && $ops->show($op2, $lbId)['opponent']['lobbyCode'] === null);
$social->query("UPDATE social_posts SET payload = JSON_SET(payload, '$.opponent.lobbyAt', ?) WHERE id = ?", [gmdate('Y-m-d\TH:i:s\Z', time() - 16 * 60), $lbRow]);
check('opponent lobby code expires after 15 minutes', $ops->show($ohost, $lbId)['opponent']['lobbyCode'] === null && $ops->show($op1, $lbId)['opponent']['lobbyCode'] === null);
$social->query("UPDATE social_posts SET payload = JSON_SET(payload, '$.opponent.lobbyAt', ?) WHERE id = ?", [gmdate('Y-m-d\TH:i:s\Z', time() - 14 * 60), $lbRow]);
check('opponent lobby code still valid after 14 minutes', $ops->show($op1, $lbId)['opponent']['lobbyCode'] === 'GOODCD');
$lobbyRow($ohost, 'SECOND');
check('opponent lobby can be replaced', $ops->lobbyOpponent($ohost, $lbId, 'SECOND')['post']['opponent']['lobbyCode'] === 'SECOND');
$offlineId = $oppNew([], 'Offline')['id'];
$ops->offerOpponent($op1, $offlineId);
$ops->acceptOpponent($ohost, $offlineId, $pidOf($op1));
check('opponent lobby offline refused', $message(fn () => $ops->lobbyOpponent($ohost, $offlineId, 'SECOND')) === 'Tahle hra není online.');
$noReader = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
check('opponent lobby without reader refused', $message(fn () => $noReader->lobbyOpponent($ohost, $lbId, 'SECOND')) === 'Taková lobby není.');

// starý klient
$oldOpp = new SocialService(new SocialRepository($social), new SocialPeople($main), $photos);
$oldView = $oldOpp->show($op3, $accId);
check('old client sees opponent as placeholder', $oldView['kind'] === 'text' && str_starts_with($oldView['body'], 'Tenhle příspěvek potřebuje novější Dartiqo.') && !array_key_exists('editable', $oldView));

// Stories
check('stories table', $hasTable('social_stories'));
check('story views table', $hasTable('social_story_views'));
check('maintenance row', (int) $social->pdo()->query("SELECT COUNT(*) FROM social_maintenance WHERE name = 'stories_cleanup'")->fetchColumn() === 1);
$storyRepo = new StoryRepository($social);
$nowS = gmdate('Y-m-d H:i:s');
$sid = $storyRepo->create(['uuid' => uuid(), 'author_id' => $anna, 'background_kind' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]', 'audience' => 'everyone', 'bytes' => 0, 'created_at' => $nowS, 'expires_at' => gmdate('Y-m-d H:i:s', time() + 86400)]);
check('repo active count', $storyRepo->activeCount($anna, $nowS) === 1);
check('repo first view counts', $storyRepo->markViewed($sid, $ben) === true && $storyRepo->markViewed($sid, $ben) === false);
check('repo view_count once', (int) $social->pdo()->query("SELECT view_count FROM social_stories WHERE id = {$sid}")->fetchColumn() === 1);
$storyRepo->react($sid, $ben, '🔥');
check('repo reaction stored', ($storyRepo->viewsOf($ben, [$sid])[$sid]['reaction'] ?? null) === '🔥');
check('repo claim cleanup once', $storyRepo->claimCleanup($nowS, 600) === true && $storyRepo->claimCleanup($nowS, 600) === false);
$storyRepo->delete($sid);
check('repo delete cascades views', (int) $social->pdo()->query("SELECT COUNT(*) FROM social_story_views WHERE story_id = {$sid}")->fetchColumn() === 0);

// Vrstvy Story
$ctxFor = fn (int $who) => new CreateContext(new SocialRepository($social), new SocialPeople($main), $photos, new SocialMediaStorage($photos), $who, uuid(), null, [], [], null);
$layer = fn (string $type, array $data = [], array $style = [], array $extra = []) => ['id' => uuid(), 'type' => $type, 'v' => 1, 'x' => 0.5, 'y' => 0.5, 'scale' => 1, 'rotation' => 0, 'z' => 1, 'data' => $data, 'style' => $style] + $extra;
$text = $layer('text', ['text' => 'Ahoj'], ['font' => 'bold', 'color' => '#FFD60A', 'background' => 'solid', 'align' => 'center', 'size' => 64, 'width' => 900]);
$ok = StoryLayers::validate(json_encode([$text]), $anna, new SocialPeople($main), $ctxFor($anna));
check('layers text kept', $ok[0]['data']['text'] === 'Ahoj' && $ok[0]['style']['font'] === 'bold' && $ok[0]['x'] === 0.5);
check('layers unknown type', throws(fn () => StoryLayers::validate([$layer('gif')], $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers bad version', throws(fn () => StoryLayers::validate([['v' => 2] + $text], $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers x out of range', throws(fn () => StoryLayers::validate([['x' => 1.2] + $text], $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers x string', throws(fn () => StoryLayers::validate([['x' => 'a'] + $text], $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers layers not list', throws(fn () => StoryLayers::validate('{"a":1}', $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers data missing', throws(fn () => StoryLayers::validate([['data' => 'x'] + $text], $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers empty text', throws(fn () => StoryLayers::validate([$layer('text', ['text' => '  '], $text['style'])], $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers bad font', throws(fn () => StoryLayers::validate([$layer('text', ['text' => 'x'], ['font' => 'comic'] + $text['style'])], $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers max 30', throws(fn () => StoryLayers::validate(array_map(fn () => $layer('emoji', ['emoji' => '🎯']), range(1, 31)), $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers max 10 dartiqo', throws(fn () => StoryLayers::validate(array_map(fn () => $layer('playWithMe', [], ['variant' => 'dark']), range(1, 11)), $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers emoji one grapheme', throws(fn () => StoryLayers::validate([$layer('emoji', ['emoji' => '🎯🎯'])], $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers hashtag lowercased', StoryLayers::validate([$layer('hashtag', ['tag' => 'Darts180'], ['variant' => 'light'])], $anna, new SocialPeople($main), $ctxFor($anna))[0]['data']['tag'] === 'darts180');
check('layers mention unknown', throws(fn () => StoryLayers::validate([$layer('mention', ['publicId' => str_repeat('z', 24)], ['variant' => 'light'])], $anna, new SocialPeople($main), $ctxFor($anna))));
$m = StoryLayers::validate([$layer('mention', ['publicId' => str_pad('ben', 24, '0')], ['variant' => 'light'])], $anna, new SocialPeople($main), $ctxFor($anna));
check('layers mention stores user id', $m[0]['data']['userId'] === $ben);
check('layers mention self', throws(fn () => StoryLayers::validate([$layer('mention', ['publicId' => str_pad('anna', 24, '0')], ['variant' => 'light'])], $anna, new SocialPeople($main), $ctxFor($anna))));
$pres = StoryLayers::present($m, [$ben => ['username' => 'ben', 'publicId' => str_pad('ben', 24, '0')]]);
check('layers present mention', $pres[0]['data'] === ['username' => 'ben', 'publicId' => str_pad('ben', 24, '0')] && StoryLayers::present($m, []) === []);
$emptyJson = json_encode(StoryLayers::present(array_map(fn ($l) => json_decode(json_encode($l), true), [$layer('emoji', ['emoji' => '🎯']), $layer('playWithMe', [], ['variant' => 'dark'])]), []));
check('layers present empty objects', str_contains($emptyJson, '"style":{}') && str_contains($emptyJson, '"data":{}') && !str_contains($emptyJson, '[]'));
foreach (['family' => '👨‍👩‍👧', 'flag' => '🏴󠁧󠁢󠁥󠁮󠁧󠁿'] as $name => $emo) {
    check("layers emoji {$name} ok", StoryLayers::validate([$layer('emoji', ['emoji' => $emo])], $anna, new SocialPeople($main), $ctxFor($anna))[0]['data']['emoji'] === $emo);
}
check('layers record bounds', throws(fn () => StoryLayers::validate([$layer('record', ['key' => 'match-average', 'title' => 'Průměr', 'value' => '181'], ['variant' => 'dark'])], $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers record ok', StoryLayers::validate([$layer('record', ['key' => 'match-average', 'title' => 'Průměr', 'value' => '87.5'], ['variant' => 'dark'])], $anna, new SocialPeople($main), $ctxFor($anna))[0]['data']['source'] === 'record');
check('layers career without lookup rejected', throws(fn () => StoryLayers::validate([$layer('achievement', ['source' => 'career', 'key' => 'first-win', 'title' => 'X', 'careerId' => str_repeat('a', 24)], ['variant' => 'dark'])], $anna, new SocialPeople($main), $ctxFor($anna))));
check('layers duplicate id', throws(fn () => StoryLayers::validate([$text, $text], $anna, new SocialPeople($main), $ctxFor($anna))));

// Vytvoření Story
$stories = new StoryService($storyRepo, new SocialRepository($social), new SocialPeople($main), $photos);
$sLayers = json_encode([$text]);
$gid = uuid();
$g = $stories->create($anna, $gid, ['background' => 'gradient', 'gradient' => 'ocean', 'layers' => $sLayers], null, null);
check('story gradient created', $g['id'] === $gid && $g['background']['kind'] === 'gradient' && $g['mine'] === true && $g['viewCount'] === 0);
check('story media urls', $g['background']['mediaUrl'] === null && $g['background']['posterUrl'] === null);
check('story expires in 24h', abs(strtotime($g['expiresAt']) - strtotime($g['createdAt']) - 86400) <= 1);
check('same story uuid is idempotent', $stories->create($anna, $gid, ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]'], null, null)['background']['gradient'] === 'ocean');
check('story uuid of other author refused', throws(fn () => $stories->create($ben, $gid, ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]'], null, null)));
check('story bad gradient', throws(fn () => $stories->create($anna, uuid(), ['background' => 'gradient', 'gradient' => 'pink', 'layers' => '[]'], null, null)));
$designKey = 'rings.coral-prism.flow';
$designStory = null;
try {
    $designStory = $stories->create($dana, uuid(), ['background' => 'gradient', 'gradient' => $designKey, 'layers' => '[]'], null, null);
} catch (Throwable) {
}
check('story design key accepted and returned unchanged', $designStory !== null && $designStory['background']['gradient'] === $designKey);
check('story old gradient key still valid', $stories->create($dana, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]'], null, null)['background']['gradient'] === 'dusk');
foreach (['rings.coral-prism', 'rings.unknown.flow', 'RINGS.coral-prism.flow', str_repeat('a', 49), 'rings.coral-prism.flow.x', 'nope.coral-prism.still'] as $badKey) {
    check('story bad design key refused: ' . $badKey, throws(fn () => $stories->create($dana, uuid(), ['background' => 'gradient', 'gradient' => $badKey, 'layers' => '[]'], null, null)));
}
$v2Key = 'rings.flow.c24a3a22cf6e3c8cf086a8f6d2d6ff1c1214.095100095080035055050';
$v2Story = null;
try {
    $v2Story = $stories->create($dana, uuid(), ['background' => 'gradient', 'gradient' => $v2Key, 'layers' => '[]'], null, null);
} catch (Throwable) {
}
check('story v2 design key accepted and returned unchanged', $v2Story !== null && $v2Story['background']['gradient'] === $v2Key);
$v2Hex = 'c24a3a22cf6e3c8cf086a8f6d2d6ff1c1214';
$v2Num = '095100095080035055050';
foreach ([
    'triplet 101' => 'rings.flow.' . $v2Hex . '.095101095080035055050',
    'uppercase hex' => 'rings.flow.' . strtoupper($v2Hex) . '.' . $v2Num,
    '35 hex' => 'rings.flow.' . substr($v2Hex, 0, 35) . '.' . $v2Num,
    'unknown style' => 'nope.flow.' . $v2Hex . '.' . $v2Num,
    'unknown motion' => 'rings.fast.' . $v2Hex . '.' . $v2Num,
    'missing part' => 'rings.flow.' . $v2Hex,
    '20 digits' => 'rings.flow.' . $v2Hex . '.' . substr($v2Num, 0, 20),
    '22 digits' => 'rings.flow.' . $v2Hex . '.' . $v2Num . '0',
    'trailing newline' => 'rings.flow.' . $v2Hex . '.' . $v2Num . "\n",
] as $label => $badKey) {
    check('story bad v2 key refused: ' . $label, throws(fn () => $stories->create($dana, uuid(), ['background' => 'gradient', 'gradient' => $badKey, 'layers' => '[]'], null, null)));
}
check('story audience me refused', throws(fn () => $stories->create($dana, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]', 'audience' => 'me'], null, null)));
$svc->saveSettings($dana, ['audience' => 'me']);
check('story default audience me becomes friends', $stories->create($dana, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]'], null, null)['audience'] === 'friends');
$svc->saveSettings($dana, ['audience' => 'everyone']);
$tmpS = tempnam(sys_get_temp_dir(), 'sto');
imagejpeg(imagecreatetruecolor(1080, 1920), $tmpS);
$p = $stories->create($dana, uuid(), ['background' => 'photo', 'layers' => '[]'], $tmpS, null);
check('story photo media url', $p['background']['mediaUrl'] === '/api/v1/social/stories/' . $p['id'] . '/media' && $p['background']['posterUrl'] === null);
check('story photo scaled', $p['background']['kind'] === 'photo' && $p['background']['height'] === 1600);
check('story photo needs file', throws(fn () => $stories->create($dana, uuid(), ['background' => 'photo', 'layers' => '[]'], null, null)));
check('story video too long', throws(fn () => $stories->create($dana, uuid(), ['background' => 'video', 'durationMs' => 15001, 'layers' => '[]'], $tmpS, $tmpS)));
$failId = uuid();
imagejpeg(imagecreatetruecolor(100, 100), $tmpS);
check('failed story refused', throws(fn () => $stories->create($dana, $failId, ['background' => 'photo', 'layers' => '[{"type":"gif"}]'], $tmpS, null)));
check('failed story leaves no files', glob($photos->absolute(SocialPhotoStorage::DIR . '/' . $dana) . '/' . $failId . '*') === []);
$social->query('UPDATE social_stories SET expires_at = ? WHERE uuid = ?', [gmdate('Y-m-d H:i:s', time() + 86400), $gid]);
for ($i = $storyRepo->activeCount($ben, gmdate('Y-m-d H:i:s')); $i < 30; $i++) {
    $stories->create($ben, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]'], null, null);
}
check('story max 30 active', throws(fn () => $stories->create($ben, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]'], null, null), SocialQuotaExceeded::class));
@unlink($tmpS);

// Řada, zobrazení, reakce, diváci, smazání
$svc->follow($ben, str_pad('anna', 24, '0'), true);
$svc->follow($ben, str_pad('cyril', 24, '0'), true);
$friendsOnly = $stories->create($anna, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]', 'audience' => 'friends'], null, null);
$cyrilStory = $stories->create($cyril, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]'], null, null);
$tray = $stories->tray($ben);
$trayIds = fn (array $t) => array_merge(...array_map(fn ($a) => array_column($a['stories'], 'id'), $t['authors']));
check('tray first is me', $tray['authors'][0]['author']['username'] === 'ben');
check('tray shows followed public', in_array($gid, $trayIds($tray), true));
check('tray hides friends-only of non-friend', !in_array($friendsOnly['id'], $trayIds($tray), true));
check('tray hides private non-friend', !in_array($cyrilStory['id'], $trayIds($tray), true));
check('tray hides not followed', !in_array($p['id'], $trayIds($tray), true));
check('friend sees friends-only', in_array($friendsOnly['id'], $trayIds($stories->tray($cyril)), true));
$entryOf = fn (array $t, string $name) => array_values(array_filter($t['authors'], fn ($a) => $a['author']['username'] === $name))[0] ?? null;
$storyIn = fn (array $t, string $id) => array_values(array_filter(array_merge(...array_map(fn ($a) => $a['stories'], $t['authors'])), fn ($s) => $s['id'] === $id))[0] ?? null;
check('tray anna unseen before view', $entryOf($stories->tray($ben), 'anna')['allSeen'] === false);
$stories->view($ben, $gid);
check('story seen flag', $storyIn($stories->tray($ben), $gid)['seen'] === true);
check('tray anna all seen', $entryOf($stories->tray($ben), 'anna')['allSeen'] === true);
$stories->view($anna, $gid);
check('own view not recorded', $storyRepo->viewsOf($anna, [(int) $storyRepo->byUuid($gid)['id']]) === []);
check('react bad emoji', throws(fn () => $stories->react($ben, $gid, '🍕')));
$stories->react($ben, $gid, '🎯');
check('viewers for author', $stories->viewers($anna, $gid)[0]['reaction'] === '🎯' && $stories->viewers($anna, $gid)[0]['author']['username'] === 'ben');
check('viewers hidden from others', throws(fn () => $stories->viewers($ben, $gid), SocialNotFound::class));
check('react own refused', throws(fn () => $stories->react($anna, $gid, '🎯')));
$mentionStory = $stories->create($anna, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => json_encode([$layer('mention', ['publicId' => str_pad('dana', 24, '0')], ['variant' => 'light'])])], null, null);
check('mention of active user kept', count($storyIn($stories->tray($ben), $mentionStory['id'])['layers'] ?? []) === 1);
$main->query("UPDATE users SET status = 'blocked' WHERE id = ?", [$dana]);
check('create mention of active user has publicId', ($mentionStory['layers'][0]['data']['publicId'] ?? null) === str_pad('dana', 24, '0'));
check('mention of inactive user dropped', ($storyIn($stories->tray($ben), $mentionStory['id'])['layers'] ?? null) === []);
$retryId = $mentionStory['id'];
check('create retry drops inactive mention too', $stories->create($anna, $retryId, ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]'], null, null)['layers'] === []);
$main->query("UPDATE users SET status = 'active' WHERE id = ?", [$dana]);
$social->query('UPDATE social_stories SET expires_at = ? WHERE uuid = ?', [gmdate('Y-m-d H:i:s', time() - 1), $gid]);
check('story view after expiry 404', throws(fn () => $stories->view($ben, $gid), SocialNotFound::class));
check('expired not in tray', !in_array($gid, $trayIds($stories->tray($ben)), true));
check('expired media 404', throws(fn () => $stories->mediaFile($ben, $gid, false), SocialNotFound::class));
check('expired react 404', throws(fn () => $stories->react($ben, $gid, '🎯'), SocialNotFound::class));
check('expired viewers 404', throws(fn () => $stories->viewers($anna, $gid), SocialNotFound::class));
check('author delete expired 404', throws(fn () => $stories->delete($anna, $gid), SocialNotFound::class) && $storyRepo->byUuid($gid) !== null);
check('delete only author', throws(fn () => $stories->delete($ben, $friendsOnly['id']), SocialNotFound::class));
$stories->delete($dana, $p['id']);
check('delete removes story', $storyRepo->byUuid($p['id']) === null);

// Úklid prošlých Stories
$cleaner = new StoryCleaner($storyRepo, new SocialMediaStorage($photos));
imagejpeg(imagecreatetruecolor(100, 100), $tmpS);
$old = $stories->create($anna, uuid(), ['background' => 'photo', 'layers' => '[]'], $tmpS, null);
$oldRow = $storyRepo->byUuid($old['id']);
$social->query('UPDATE social_stories SET expires_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 60), $oldRow['id']]);
check('cleaner deletes expired', $cleaner->run() >= 1 && $storyRepo->byUuid($old['id']) === null);
check('cleaner deletes file', !is_file($photos->absolute((string) $oldRow['media_path'])));
check('cleaner keeps active', $storyRepo->byUuid($friendsOnly['id']) !== null);
$withCleaner = new StoryService($storyRepo, new SocialRepository($social), new SocialPeople($main), $photos, null, null, $cleaner);
$old2 = $stories->create($anna, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]'], null, null);
$social->query('UPDATE social_stories SET expires_at = ? WHERE uuid = ?', [gmdate('Y-m-d H:i:s', time() - 60), $old2['id']]);
$social->query("UPDATE social_maintenance SET ran_at = '2000-01-01 00:00:00' WHERE name = 'stories_cleanup'");
$withCleaner->tray($ben);
check('tray triggers throttled cleanup', $storyRepo->byUuid($old2['id']) === null);
$old3 = $stories->create($anna, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]'], null, null);
$social->query('UPDATE social_stories SET expires_at = ? WHERE uuid = ?', [gmdate('Y-m-d H:i:s', time() - 60), $old3['id']]);
$withCleaner->tray($ben);
check('cleanup throttled to 10 minutes', $storyRepo->byUuid($old3['id']) !== null);

// Úklid: soubor, který nejde smazat, nechá řádek a run() skončí
$stuckTmp = tempnam(sys_get_temp_dir(), 'sto');
imagejpeg(imagecreatetruecolor(100, 100), $stuckTmp);
$stuck = $stories->create($anna, uuid(), ['background' => 'photo', 'layers' => '[]'], $stuckTmp, null);
@unlink($stuckTmp);
$stuckRow = $storyRepo->byUuid($stuck['id']);
$stuckDir = dirname($photos->absolute((string) $stuckRow['media_path']));
$social->query('UPDATE social_stories SET expires_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 60), $stuckRow['id']]);
$prevLog = ini_set('error_log', '/dev/null');
chmod($stuckDir, 0555);
try {
    $cleaner->run(); // musí skončit i s nesmazatelným řádkem
    check('cleaner keeps row when file stays', $storyRepo->byUuid($stuck['id']) !== null && is_file($photos->absolute((string) $stuckRow['media_path'])));
} finally {
    chmod($stuckDir, 0755);
    ini_set('error_log', $prevLog === false ? '' : $prevLog);
}
check('cleaner retries later', $cleaner->run() >= 1 && $storyRepo->byUuid($stuck['id']) === null && !is_file($photos->absolute((string) $stuckRow['media_path'])));
check('repo expired after cursor', $storyRepo->expired(gmdate('Y-m-d H:i:s', time() + 999999), 10, PHP_INT_MAX) === []);

$photos->delete(null);
@rmdir(dirname($photoFile));

fwrite(STDOUT, "Social: {$passed} ok, {$failed} chyb\n");
exit($failed === 0 ? 0 : 1);
