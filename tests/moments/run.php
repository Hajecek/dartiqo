<?php

declare(strict_types=1);

/**
 * Moments: kontrola údajů z aplikace, tabulka moments a soubory.
 *   php tests/moments/run.php
 *
 * Běží proti samostatné DB (MOMENTS_TEST_DB_DATABASE, výchozí dartiqo_moments_test),
 * kterou před během znovu založí ze schema.sql. Hlavní DB Dartiqo se nedotkne.
 */

$root = dirname(__DIR__, 2);
require $root . '/bootstrap.php';
$testDb = getenv('MOMENTS_TEST_DB_DATABASE') ?: 'dartiqo_moments_test';
if (!str_ends_with($testDb, '_test')) {
    fwrite(STDERR, "Testovací DB se musí jmenovat *_test (bezpečnostní pojistka).\n");
    exit(1);
}

use App\Core\Application;
use App\Repositories\MomentRepository;
use App\Services\MomentPayload;
use App\Services\MomentStorage;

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

// Testovací DB ze schématu.
$cfg = require $root . '/config/database.php';
$server = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4", $cfg['username'], $cfg['password']);
$server->exec("DROP DATABASE IF EXISTS `{$testDb}`");
$server->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$server->exec("USE `{$testDb}`");
// Schéma začíná CREATE DATABASE dartiqo / USE dartiqo; ty řádky se vynechají, ať nic nejde do hlavní DB.
$schema = preg_replace('/^\s*(CREATE DATABASE|USE)\b[^;]*;/mi', '', (string) file_get_contents($root . '/database/schema.sql'));
$server->exec((string) $schema);
putenv('DB_DATABASE=' . $testDb);
Application::create();
$db = db();
check('connected to test db', (string) $db->pdo()->query('SELECT DATABASE()')->fetchColumn() === $testDb);

// Soubory jdou do skutečného storage/moments/{id}: testovací hráč dostane id, které nepatří žádné
// existující složce, aby test nesahal na klipy skutečných hráčů (a nenarazil na jejich oprávnění).
$testUserId = 900000000 + random_int(0, 99999999);
while (is_dir($root . '/storage/moments/' . $testUserId)) {
    $testUserId++;
}
$db->pdo()->exec('ALTER TABLE users AUTO_INCREMENT = ' . $testUserId);
$userId = $db->insert('users', [
    'public_id' => 'momentstest0000000000001',
    'username' => 'moments_test',
    'email' => 'moments@test.invalid',
    'password_hash' => 'x',
    'first_name' => 'Test',
    'last_name' => 'Moments',
]);

$input = [
    'id' => '11111111-2222-3333-4444-555555555555',
    'createdAt' => '2026-12-10T18:36:12Z',
    'kind' => 'oneEighty',
    'comment' => 'Maximum! Michal hodil 180.',
    'matchID' => 'AAAAAAAA-BBBB-CCCC-DDDD-EEEEEEEEEEEE',
    'matchTitle' => '501 · Michal vs Bot 8',
    'matchStartedAt' => '2026-12-10T18:30:00Z',
    'playerName' => 'Michal',
    'leg' => 1,
    'visitInLeg' => 2,
    'credited' => 180,
    'remaining' => 321,
    'darts' => ['T20', 'T20', 'T20'],
    'score' => 'Legy 0 : 0',
    'duration' => 9.5,
    'videoFile' => 'x.mp4',
];

// Údaje z aplikace
$columns = MomentPayload::parse($input);
check('match id lowercased', $columns['match_client_id'] === 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee');
check('duration in ms', $columns['duration_ms'] === 9500);
check('no set', $columns['set_no'] === null);
check('utc date', $columns['occurred_at'] === '2026-12-10 18:36:12');
foreach ([['kind' => 'nope'], ['matchID' => 'x'], ['darts' => [1, 2, 3, 4]], ['createdAt' => 'never'], ['leg' => 'abc']] as $bad) {
    $threw = false;
    try {
        MomentPayload::parse($bad + $input);
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    check('rejects ' . json_encode($bad), $threw);
}

// Uložení, přepsání komentáře, výpis
$moments = new MomentRepository($db);
$id = $input['id'];
$moments->save($userId, $id, $columns);
$moments->save($userId, $id, MomentPayload::parse(['comment' => 'Nový komentář'] + $input));
$list = $moments->forUser($userId);
check('one row after resend', count($list) === 1);
check('comment updated', $list[0]['comment'] === 'Nový komentář');
check('round trip like the app', $list[0]['id'] === $id && $list[0]['darts'] === ['T20', 'T20', 'T20']
    && $list[0]['duration'] === 9.5 && $list[0]['createdAt'] === '2026-12-10T18:36:12Z' && $list[0]['set'] === null);
check('no video yet', $list[0]['hasVideo'] === false);
check('other user sees nothing', $moments->forUser($userId + 1) === []);

// Soubory
$tmp = sys_get_temp_dir() . '/moment-test-' . bin2hex(random_bytes(4));
mkdir($tmp);
file_put_contents("{$tmp}/v.mp4", "\0\0\0\x18ftypmp42" . str_repeat("\0", 64));
file_put_contents("{$tmp}/bad.mp4", 'hello world, not a video');
$img = imagecreatetruecolor(8, 8);
imagejpeg($img, "{$tmp}/t.jpg");
$storage = new MomentStorage();
$threw = false;
try {
    $storage->storeVideo($userId, $id, "{$tmp}/bad.mp4");
} catch (InvalidArgumentException) {
    $threw = true;
}
check('rejects non-mp4', $threw);
$video = $storage->storeVideo($userId, $id, "{$tmp}/v.mp4");
$thumb = $storage->storeThumbnail($userId, $id, "{$tmp}/t.jpg");
check('video stored in storage/moments', str_starts_with($video, 'storage/moments/' . $userId . '/') && is_file($storage->absolute($video)));
$moments->attachFiles($userId, $id, $video, 80, $thumb);
check('has video', $moments->forUser($userId)[0]['hasVideo'] === true);
$moments->save($userId, $id, $columns);
check('resend keeps video', $moments->find($userId, $id)['video_path'] === $video);

// Smazání
$row = $moments->delete($userId, $id);
$storage->delete($row['video_path']);
$storage->delete($row['thumbnail_path']);
check('deleted row', $moments->find($userId, $id) === null);
check('deleted files', !is_file($storage->absolute($video)) && !is_file($storage->absolute($thumb)));
@rmdir($storage->absolute('storage/moments/' . $userId));
array_map('unlink', glob("{$tmp}/*"));
rmdir($tmp);

$server->exec("DROP DATABASE `{$testDb}`");
echo "moments: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
