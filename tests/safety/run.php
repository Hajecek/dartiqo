<?php

declare(strict_types=1);

/**
 * Dartiqo Safety Shield: moderace obsahu, filtr výrazů, strikes, reporty, odvolání, blokování.
 *   php tests/safety/run.php
 *
 * Testovací DB (vždy *_test) se před během založí znovu. OpenAI se nevolá: klasifikátor je
 * FakeModeration se syntetickými značkami ([[sexual:0.9]]), závažné kategorie jsou jen čísla.
 */

$root = dirname(__DIR__, 2);
require $root . '/bootstrap.php';
require_once __DIR__ . '/FakeModeration.php';

use App\Career\Support\CareerMigrator;
use App\Core\Application;
use App\Repositories\UserRepository;
use App\Safety\Community\AppealService;
use App\Safety\Community\BlockService;
use App\Safety\Community\ModerationActions;
use App\Safety\Community\ReportService;
use App\Safety\Exceptions\ContentRejectedException;
use App\Safety\Exceptions\ForbiddenException;
use App\Safety\Exceptions\RateLimitedException;
use App\Safety\Exceptions\RestrictedException;
use App\Safety\Media\ImageInspector;
use App\Safety\Media\Ocr;
use App\Safety\Media\VideoInspector;
use App\Safety\ModerationState as S;
use App\Safety\SafetyMaintenance;
use App\Safety\SafetySettings;
use App\Safety\SafetyShield;
use App\Safety\Text\ProfanityFilter;
use App\Safety\Text\TextNormalizer;
use App\Services\AvatarStorage;
use App\Services\ProfileService;
use App\Social\SocialNotFound;
use App\Social\SocialPeople;
use App\Social\SocialPhotoStorage;
use App\Social\SocialRepository;
use App\Social\SocialService;
use App\Social\Stories\StoryRepository;
use App\Social\Stories\StoryService;
use Tests\Safety\FakeModeration;

$mainTest = getenv('SAFETY_MAIN_TEST_DB') ?: 'dartiqo_safety_main_test';
$socialTest = getenv('SAFETY_SOCIAL_TEST_DB') ?: 'dartiqo_safety_social_test';
$careerTest = getenv('SAFETY_CAREER_TEST_DB') ?: 'dartiqo_safety_career_test';
foreach ([$mainTest, $socialTest, $careerTest] as $name) {
    if (!str_ends_with($name, '_test')) {
        fwrite(STDERR, "Testovací DB se musí jmenovat *_test (bezpečnostní pojistka).\n");
        exit(1);
    }
}

$startedAt = time();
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
        if (!$e instanceof $class) {
            fwrite(STDERR, '  (čekal jsem ' . $class . ', přišlo ' . get_class($e) . ': ' . $e->getMessage() . ")\n");
        }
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

// ---------------------------------------------------------------- DB
$cfg = require $root . '/config/database.php';
$server = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4", $cfg['username'], $cfg['password']);
$server->exec("DROP DATABASE IF EXISTS `{$mainTest}`");
$server->exec("CREATE DATABASE `{$mainTest}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$server->exec("USE `{$mainTest}`");
$server->exec((string) preg_replace('/^\s*(CREATE DATABASE|USE)\b[^;]*;/mi', '', (string) file_get_contents($root . '/database/schema.sql')));
$server->exec("DROP DATABASE IF EXISTS `{$socialTest}`");
$server->exec("CREATE DATABASE `{$socialTest}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$server->exec("CREATE DATABASE IF NOT EXISTS `{$careerTest}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
putenv('DB_DATABASE=' . $mainTest);
putenv('SOCIAL_DB_DATABASE=' . $socialTest);
putenv('SOCIAL_DB_USERNAME=' . $cfg['username']);
putenv('SOCIAL_DB_PASSWORD=' . $cfg['password']);
putenv('CAREER_DB_DATABASE=' . $careerTest);
putenv('CAREER_DB_USERNAME=' . $cfg['username']);
putenv('CAREER_DB_PASSWORD=' . $cfg['password']);
// Testy nikdy nevolají skutečné OpenAI, ani když je klíč v prostředí.
putenv('OPENAI_API_KEY=');
$app = Application::create();
$main = db();
$social = social_db();
check('main test db', (string) $main->pdo()->query('SELECT DATABASE()')->fetchColumn() === $mainTest);
check('social test db', (string) $social->pdo()->query('SELECT DATABASE()')->fetchColumn() === $socialTest);
(new CareerMigrator($social, $socialTest, $mainTest, $root . '/database/social/migrations', 'social_schema_migrations'))->migrate();
check('migrations create moderation tables', $social->fetch("SHOW TABLES LIKE 'moderation_jobs'") !== null && $social->fetch("SHOW TABLES LIKE 'user_strikes'") !== null);
check('existing content defaults to approved', ($social->fetch("SHOW COLUMNS FROM social_posts LIKE 'moderation_state'")['Default'] ?? null) === 'APPROVED');

$settings = new SafetySettings($social);
$settings->set('rate_posts_per_hour', 1000, null);
$settings->set('rate_comments_per_hour', 1000, null);
$settings->set('rate_comments_per_minute', 1000, null);

$ai = new FakeModeration();
/** Nová instance Shieldu (jako nový požadavek), volitelně s náhradním OCR / videem. */
$shield = static function (?FakeModeration $provider = null, ?Ocr $ocr = null, ?VideoInspector $video = null) use ($social, $main, $settings, &$ai): SafetyShield {
    $settings->forget();
    $instance = new SafetyShield($social, $main, $settings, $provider ?? $ai, $ocr ?? new Ocr(), $video ?? new VideoInspector());
    SafetyShield::setInstance($instance);

    return $instance;
};
$shield();

$user = static function (string $name, string $role = 'user', int $ageDays = 30) use ($main): int {
    return $main->insert('users', [
        'public_id' => str_pad($name, 24, '0'),
        'username' => $name,
        'email' => $name . '@test.invalid',
        'password_hash' => 'x',
        'first_name' => ucfirst($name),
        'last_name' => 'Test',
        'role' => $role,
        'created_at' => gmdate('Y-m-d H:i:s', time() - $ageDays * 86400),
    ]);
};
$anna = $user('anna');
$ben = $user('ben');
$cyril = $user('cyril');
$dana = $user('dana');
$eva = $user('eva');
$admin = $user('boss', 'admin');
$newbie = $user('newbie', 'user', 0);

$svc = new SocialService(new SocialRepository($social), new SocialPeople($main), new SocialPhotoStorage());
$svc->setClientKinds(['post', 'text']);
$post = static fn (int $author, string $body, array $extra = [], array $files = [], array $posters = []) => $svc->create($author, uuid(), ['kind' => 'post', 'body' => $body] + $extra, null, $files, $posters);
$row = static fn (string $uuid): array => (array) $social->fetch('SELECT status, moderation_state FROM social_posts WHERE uuid = ?', [$uuid]);
$visibleTo = static function (int $viewer, string $uuid) use ($svc): bool {
    try {
        $svc->show($viewer, $uuid);

        return true;
    } catch (SocialNotFound) {
        return false;
    }
};
$jpeg = static function (int $w = 640, int $h = 480): string {
    $file = tempnam(sys_get_temp_dir(), 'saf');
    $img = imagecreatetruecolor($w, $h);
    imagefilledrectangle($img, 0, 0, $w, $h, imagecolorallocate($img, 30, 120, 200));
    imagejpeg($img, $file);

    return $file;
};

// ---------------------------------------------------------------- Normalizace a filtr výrazů
$filter = SafetyShield::instance()->filter();
$verdict = static fn (string $text): string => $filter->check($text)['action'];
check('safe text passes filter', $verdict('Dnes jsem trénoval double a dal 3× 180, paráda!') === 'pass');
check('czech profanity rejected', $verdict('Ty jsi ale kokot') === 'reject');
check('czech declension rejected', $verdict('vy kurvy jedny') === 'reject');
check('english profanity rejected', $verdict('what the fuck is this') === 'reject');
check('slovak profanity rejected', $verdict('ty si piča') === 'reject');
check('german profanity rejected', $verdict('du bist ein Arschloch') === 'reject');
check('polish profanity rejected', $verdict('kurwa mać') === 'reject');
check('dutch profanity rejected', $verdict('wat een klootzak') === 'reject');
check('dotted evasion', $verdict('ty k.u.r.v.o') === 'reject');
check('spaced evasion', $verdict('k u r v a') === 'reject');
check('leet evasion', $verdict('K0K0T') === 'reject');
check('symbol evasion', $verdict('f*ck you') === 'reject');
check('repeated letters evasion', $verdict('fuuuuuuck') === 'reject');
check('diacritics evasion', $verdict('píčo') === 'reject' && $verdict('pico') === 'reject');
check('zero-width evasion', $verdict("ko\u{200B}kot") === 'reject');
check('cyrillic confusables evasion', $verdict('kокоt') === 'reject');
check('fullwidth evasion', $verdict('ｆｕｃｋ') === 'reject');
$evasion = $filter->check('k.u.r.v.a');
check('evasion raises severity', $evasion['evasion'] !== [] && $evasion['matches'][0]['evasion'] === true);
$analysis = TextNormalizer::analyze("Ahoj\u{200B} svět");
check('invisible chars detected', $analysis['evasion']['invisible'] === true);
check('mixed scripts detected', TextNormalizer::analyze('pаypal')['evasion']['mixed_scripts'] === true);
// Falešné poplachy
check('scunthorpe not flagged', $verdict('Turnaj ve Scunthorpe byl super') === 'pass');
check('shiitake not flagged', $verdict('Po zápase shiitake rizoto') === 'pass');
check('cocktail not flagged', $verdict('Cocktail po výhře') === 'pass');
check('word boundary: analyse ok', $verdict('Analýza mého zápasu') === 'pass');
check('ordinary czech sentence passes', $verdict('Skvělý výkon, škoda posledního legu') === 'pass');
check('player names not flagged', $verdict('Michael van Gerwen, Luke Littler a Peter Wright hráli skvěle, Fallon Sherrock taky') === 'pass');
check('tournament names not flagged', $verdict('Premier League Darts a World Matchplay v Blackpoolu') === 'pass');
check('number 69 alone not flagged', $verdict('Dal jsem 69 bodů') === 'pass');
// Šipkový kontext
$darts = $filter->check('Kill the game! Destroyed my opponent with a 180 and a bullseye checkout. Double trouble!');
check('darts phrases pass filter', $darts['action'] === 'pass');
check('darts context recognized', in_array('kill the game', $darts['darts_context'], true) && in_array('bullseye', $darts['darts_context'], true));
check('darts whitelist does not hide slurs', $verdict('Killer checkout, ty kokote') === 'reject');

// ---------------------------------------------------------------- Workflow příspěvku
$safe = $post($anna, 'Dnešní trénink: 3× 180 a checkout 121!');
check('safe text approved', $row($safe['id'])['moderation_state'] === S::APPROVED && $row($safe['id'])['status'] === 'visible');
check('approved visible to others', $visibleTo($ben, $safe['id']));
check('approved post has no moderation block', ($safe['moderation'] ?? null) === null);
$job = SafetyShield::instance()->latest('post', $safe['id']);
check('job recorded once', $job !== null && $job['state'] === S::APPROVED && (int) $job['attempts'] === 1);
check('results stored', (int) $social->fetch('SELECT COUNT(*) AS n FROM moderation_results WHERE job_id = ?', [(int) $job['id']])['n'] >= 1);

$bad = $post($anna, 'Ty jsi kokot a debil');
check('profanity rejected', $row($bad['id'])['moderation_state'] === S::REJECTED && $row($bad['id'])['status'] === 'hidden');
check('rejected hidden from others', !$visibleTo($ben, $bad['id']));
check('rejected not in feed of others', !in_array($bad['id'], array_column($svc->feed($ben, 'all', null)['posts'] ?? $svc->feed($ben, 'all', null), 'id'), true));
check('author sees rejected', $visibleTo($anna, $bad['id']));
$mod = $svc->show($anna, $bad['id'])['moderation'] ?? null;
check('author gets moderation info', is_array($mod) && $mod['state'] === S::REJECTED && $mod['reason'] === 'offensive_language' && $mod['canEdit'] === true && $mod['canAppeal'] === true);
check('no scores leak to client', !str_contains(json_encode($mod), 'score') && !str_contains(json_encode($mod), 'kokot') && !str_contains(json_encode($mod), 'threshold'));
check('strike for profanity', (int) $social->fetch('SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ?', [$anna])['n'] === 1);
check('first strike is notice', $social->fetch("SELECT type FROM user_restrictions WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$anna])['type'] === 'notice');

// Úprava zamítnutého obsahu bez nového vytvoření
$fixed = $svc->edit($anna, $bad['id'], ['body' => 'Omlouvám se, super zápas']);
check('edit rejected content re-moderates', $row($bad['id'])['moderation_state'] === S::APPROVED && $visibleTo($ben, $bad['id']));
check('edit keeps same post id', $fixed['id'] === $bad['id']);
check('old job superseded', (int) $social->fetch('SELECT COUNT(*) AS n FROM moderation_jobs WHERE content_type = ? AND content_id = ? AND superseded = 1', ['post', $bad['id']])['n'] >= 1);
// Úprava schváleného obsahu na nevhodný
$svc->edit($anna, $safe['id'], ['body' => 'Upraveno: fuck everyone']);
check('editing approved to bad rejects', $row($safe['id'])['moderation_state'] === S::REJECTED && !$visibleTo($ben, $safe['id']));

// Opakované odeslání a zpracování
$retryId = uuid();
$svc->create($ben, $retryId, ['kind' => 'post', 'body' => 'Opakované odeslání'], null);
$svc->create($ben, $retryId, ['kind' => 'post', 'body' => 'Opakované odeslání'], null);
check('same uuid creates one job', (int) $social->fetch('SELECT COUNT(*) AS n FROM moderation_jobs WHERE content_id = ?', [$retryId])['n'] === 1);
$retryJob = SafetyShield::instance()->latest('post', $retryId);
check('reprocessing finished job is no-op', SafetyShield::instance()->process((int) $retryJob['id']) === null && (int) SafetyShield::instance()->job((int) $retryJob['id'])['attempts'] === 1);
$again = SafetyShield::instance()->submit('post', $retryId, $ben, 'create');
check('submit same content returns same job', (int) $again['id'] === (int) $retryJob['id']);

// Souběh: zamčený job druhý worker nepřevezme
$raceId = uuid();
$settings->set('inline_processing', false, null);
$shield();
$svc->create($ben, $raceId, ['kind' => 'post', 'body' => 'Souběžné zpracování'], null);
$raceJob = SafetyShield::instance()->latest('post', $raceId);
check('async job pending', $raceJob['state'] === S::PENDING && $row($raceId)['moderation_state'] === S::PENDING);
check('pending invisible to others', !$visibleTo($anna, $raceId));
$social->query("UPDATE moderation_jobs SET state = 'SCANNING', lock_token = 'other', locked_until = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 60 SECOND) WHERE id = ?", [(int) $raceJob['id']]);
check('locked job not claimed twice', SafetyShield::instance()->process((int) $raceJob['id']) === null && SafetyShield::instance()->job((int) $raceJob['id'])['lock_token'] === 'other');
$social->query("UPDATE moderation_jobs SET locked_until = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE id = ?", [(int) $raceJob['id']]);
check('stale lock recovered', SafetyShield::instance()->runDue(10) >= 1 && $row($raceId)['moderation_state'] === S::APPROVED);
$settings->set('inline_processing', true, null);
$shield();

// Obejití přes API: klient nemůže poslat stav moderace
$bypass = $svc->create($user('bypasser'), uuid(), ['kind' => 'post', 'body' => 'kurva drát', 'moderation_state' => 'APPROVED', 'status' => 'visible'], null);
check('client cannot force approval', $row($bypass['id'])['moderation_state'] === S::REJECTED && !$visibleTo($anna, $bypass['id']));

// Komentáře a odpovědi
$host = $post($cyril, 'Kdo jde na turnaj?');
$okComment = $svc->comment($ben, $host['id'], uuid(), 'Já! Bullseye čeká.');
check('safe comment visible', count($svc->comments($dana, $host['id'])) === 1);
$badComment = $svc->comment($ben, $host['id'], uuid(), 'ty zmrde');
check('bad comment rejected', ($badComment['moderation']['state'] ?? null) === S::REJECTED);
check('bad comment hidden from others', count($svc->comments($dana, $host['id'])) === 1);
$reply = $svc->comment($dana, $host['id'], uuid(), 'ty kurvo', (string) $okComment['id']);
check('bad reply rejected', ($reply['moderation']['state'] ?? null) === S::REJECTED);

// ---------------------------------------------------------------- AI kategorie (syntetické značky)
$threat = $post($user('threat1'), 'I will hurt you [[harassment/threatening:0.95]]');
check('threat rejected by AI', $row($threat['id'])['moderation_state'] === S::REJECTED);
$dartsViolence = $post($dana, 'Kill the game tonight, destroyed my opponent [[violence:0.82]]');
check('darts context softens violence', $row($dartsViolence['id'])['moderation_state'] === S::APPROVED);
$plainViolence = $post($dana, 'Popis bitky [[violence:0.82]]');
check('violence without darts context reviewed', $row($plainViolence['id'])['moderation_state'] === S::UNDER_REVIEW);
$dartsThreat = $post($user('threat2'), 'Killer checkout, I will find you [[harassment/threatening:0.9]]');
check('darts context does not soften threats', $row($dartsThreat['id'])['moderation_state'] === S::REJECTED);
$hate = $post($user('hater'), 'Text [[hate:0.9]]');
check('hate rejected', $row($hate['id'])['moderation_state'] === S::REJECTED);
$sexual = $post($user('sexer'), 'Text [[sexual:0.95]]');
check('sexual rejected', $row($sexual['id'])['moderation_state'] === S::REJECTED);
$illicit = $post($user('dealer'), 'Text [[illicit:0.95]]');
check('illicit rejected', $row($illicit['id'])['moderation_state'] === S::REJECTED);
// Sebepoškozování: podpora se netrestá
$strikesBefore = (int) $social->fetch('SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ?', [$cyril])['n'];
$selfHarm = $post($cyril, 'Poslední dobou mi není dobře [[self-harm:0.6]]');
check('self-harm goes to human review', $row($selfHarm['id'])['moderation_state'] === S::UNDER_REVIEW);
check('self-harm no strike', (int) $social->fetch('SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ?', [$cyril])['n'] === $strikesBefore);
check('self-harm offers support', (SafetyShield::instance()->presentFor('post', $selfHarm['id'])['support'] ?? false) === true);
check('self-harm under review shown as review', SafetyShield::instance()->presentFor('post', $selfHarm['id'])['state'] === S::UNDER_REVIEW);

// ---------------------------------------------------------------- CSAM podezření (jen syntetické skóre)
$csamUser = $user('suspect');
$csam = $post($csamUser, 'Synthetic [[sexual/minors:0.5]]', ['mediaMeta' => json_encode([['type' => 'photo']])], [$jpeg()]);
$csamJob = SafetyShield::instance()->latest('post', $csam['id']);
check('csam suspicion rejected', $csamJob['state'] === S::REJECTED && (int) $csamJob['critical'] === 1 && $csamJob['severity'] === 'CRITICAL');
check('csam account locked for review', throws(fn () => $post($csamUser, 'Další příspěvek'), RestrictedException::class));
check('csam cannot be appealed by user', SafetyShield::instance()->present($csamJob)['canAppeal'] === false);
$csamMedia = $social->fetch('SELECT m.path FROM social_post_media m JOIN social_posts p ON p.id = m.post_id WHERE p.uuid = ?', [$csam['id']]);
check('csam media quarantined', $csamMedia === null || $csamMedia['path'] === null || str_contains((string) $csamMedia['path'], 'critical'));
check('csam media not served', $svc->mediaFile($csamUser, $csam['id'], 0, false) === null);
check('critical audit entry', $social->fetch("SELECT 1 FROM moderation_audit_logs WHERE action LIKE 'critical%'") !== null);

// ---------------------------------------------------------------- Obrázky a video
$photoOk = $post($eva, '', ['mediaMeta' => json_encode([['type' => 'photo']])], [$jpeg()]);
check('safe image approved', $row($photoOk['id'])['moderation_state'] === S::APPROVED && $visibleTo($ben, $photoOk['id']));
$ai->imageScores = ['sexual' => 0.97];
$photoBad = $post($eva, 'Hezká fotka', ['mediaMeta' => json_encode([['type' => 'photo']])], [$jpeg()]);
$ai->imageScores = [];
check('unsafe image rejected', $row($photoBad['id'])['moderation_state'] === S::REJECTED);
check('unsafe image reason', SafetyShield::instance()->presentFor('post', $photoBad['id'])['reason'] === 'inappropriate_image');
check('unapproved image not served to others', throws(fn () => $svc->mediaFile($ben, $photoBad['id'], 0, false), SocialNotFound::class));
check('rejected image served to author', $svc->mediaFile($eva, $photoBad['id'], 0, false) !== null);
// Text v obrázku (OCR)
$fakeOcr = new class extends Ocr {
    public string $text = '';
    public function available(): bool { return true; }
    public function extract(string $imageFile): ?string { return $this->text; }
};
$shield(null, $fakeOcr);
$fakeOcr->text = 'KURVA DRÁT';
$ocrUser = $user('ocrer');
$ocrBad = $post($ocrUser, 'Moje šipky', ['mediaMeta' => json_encode([['type' => 'photo']])], [$jpeg()]);
check('image with bad text rejected', $row($ocrBad['id'])['moderation_state'] === S::REJECTED && SafetyShield::instance()->presentFor('post', $ocrBad['id'])['reason'] === 'text_in_image');
$fakeOcr->text = 'DOUBLE TROUBLE 180';
$ocrOk = $post($user('ocrer2'), 'Tabule', ['mediaMeta' => json_encode([['type' => 'photo']])], [$jpeg()]);
check('image with darts text approved', $row($ocrOk['id'])['moderation_state'] === S::APPROVED);
$shield();
// Bezpečné dekódování / skutečný typ souboru
$fake = tempnam(sys_get_temp_dir(), 'saf');
file_put_contents($fake, '<?php echo "x"; ?>');
check('php disguised as photo refused', throws(fn () => ImageInspector::assertSafeUpload($fake)));
$bomb = tempnam(sys_get_temp_dir(), 'saf');
$img = imagecreatetruecolor(1, 1);
imagepng($img, $bomb);
$png = (string) file_get_contents($bomb);
// Hlavička IHDR přepsaná na 50 000 × 50 000 px (dekompresní bomba) — odmítne se před dekódováním.
$png = substr_replace($png, pack('NN', 50000, 50000), 16, 8);
file_put_contents($bomb, $png);
check('decompression bomb refused', throws(fn () => ImageInspector::assertSafeUpload($bomb)));
check('real jpeg accepted', ImageInspector::assertSafeUpload($jpeg()) === 'image/jpeg');
$exifJpeg = $jpeg();
$stored = (new SocialPhotoStorage())->store($ben, uuid(), $exifJpeg);
$exif = @exif_read_data((new SocialPhotoStorage())->absolute($stored['path']));
check('stored photo has no exif gps', !is_array($exif) || !isset($exif['GPSLatitude']));
check('storage folder denies web access', str_contains((string) file_get_contents($root . '/storage/.htaccess'), 'Require all denied'));
// Video: nikdy podle samotného náhledu
$mp4 = tempnam(sys_get_temp_dir(), 'vid');
file_put_contents($mp4, "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41" . str_repeat("\x00", 64));
$videoPost = $post($eva, 'Video z turnaje', ['mediaMeta' => json_encode([['type' => 'video', 'durationMs' => 5000, 'width' => 640, 'height' => 480, 'poster' => true]])], [$mp4], [$jpeg()]);
check('video without frame analysis is not auto-approved', $row($videoPost['id'])['moderation_state'] === S::UNDER_REVIEW);
$frameVideo = new class extends VideoInspector {
    /** @var list<string> */
    public array $frames = [];
    public function available(): bool { return true; }
    public function frames(string $video, int $count): ?array
    {
        $out = [];
        foreach ($this->frames as $f) {
            $copy = tempnam(sys_get_temp_dir(), 'frm');
            copy($f, $copy);
            $out[] = $copy;
        }
        return $out;
    }
};
$frameVideo->frames = [$jpeg(), $jpeg(), $jpeg()];
$frameAi = new FakeModeration();
$shield($frameAi, null, $frameVideo);
$videoOk = $post($eva, 'Video 2', ['mediaMeta' => json_encode([['type' => 'video', 'durationMs' => 5000, 'width' => 640, 'height' => 480, 'poster' => true]])], [$mp4], [$jpeg()]);
check('video deferred to worker', $row($videoOk['id'])['moderation_state'] === S::PENDING);
SafetyShield::instance()->runDue(10);
check('video frames all checked', $row($videoOk['id'])['moderation_state'] === S::APPROVED && $frameAi->calls >= 4);
$frameAi->imageScores = ['violence/graphic' => 0.95];
$videoBad = $post($eva, 'Video 3', ['mediaMeta' => json_encode([['type' => 'video', 'durationMs' => 5000, 'width' => 640, 'height' => 480, 'poster' => true]])], [$mp4], [$jpeg()]);
SafetyShield::instance()->runDue(10);
check('bad video frame rejects video', $row($videoBad['id'])['moderation_state'] === S::REJECTED);
$shield();

// ---------------------------------------------------------------- Výpadek OpenAI, rate limit, opakování
$ai->down = true;
$outage = $post($cyril, 'Text během výpadku');
$outJob = SafetyShield::instance()->latest('post', $outage['id']);
check('outage keeps content pending', in_array($outJob['state'], [S::PENDING, S::ERROR], true) && $row($outage['id'])['moderation_state'] === S::PENDING && !$visibleTo($ben, $outage['id']));
check('outage schedules retry with backoff', strtotime($outJob['next_attempt_at'] . ' UTC') > time() && $outJob['last_error'] !== null);
check('user sees pending during outage', SafetyShield::instance()->presentFor('post', $outage['id'])['state'] === S::PENDING);
$settings->set('max_attempts', 3, null);
$shield();
for ($i = 0; $i < 5; $i++) {
    $social->query('UPDATE moderation_jobs SET next_attempt_at = UTC_TIMESTAMP() WHERE id = ?', [(int) $outJob['id']]);
    SafetyShield::instance()->process((int) $outJob['id']);
}
$outJob = SafetyShield::instance()->job((int) $outJob['id']);
check('limited retries end in ERROR', $outJob['state'] === S::ERROR && (int) $outJob['attempts'] === 3);
check('error content stays hidden', !$visibleTo($ben, $outage['id']));
$ai->down = false;
$social->query('UPDATE moderation_jobs SET attempts = 0, next_attempt_at = UTC_TIMESTAMP() WHERE id = ?', [(int) $outJob['id']]);
(new ModerationActions(SafetyShield::instance()))->perform((int) $outJob['id'], 'retry', $admin, []);
SafetyShield::instance()->runDue(10);
check('admin retry after outage approves', $row($outage['id'])['moderation_state'] === S::APPROVED);
$settings->set('max_attempts', 6, null);
$ai->rateLimited = true;
$limited = $post($cyril, 'Text při rate limitu');
$limJob = SafetyShield::instance()->latest('post', $limited['id']);
check('provider rate limit respects retry-after', strtotime($limJob['next_attempt_at'] . ' UTC') >= time() + 25 && $row($limited['id'])['moderation_state'] === S::PENDING);
$ai->rateLimited = false;
// Mezipaměť podle hashe: stejný text se podruhé neposílá
// (bez sítě: odpověď je předem v mezipaměti, klíč je neplatný testovací)
$openai = new App\Safety\Providers\OpenAiModeration($social, 'sk-test-invalid', 'omni-moderation-latest', 1, 30);
$cacheText = 'Text v mezipaměti';
$social->insert('moderation_cache', ['input_hash' => hash('sha256', 'text:' . $cacheText), 'model' => 'omni-moderation-latest', 'response' => json_encode(['flagged' => false, 'category_scores' => ['hate' => 0.01], 'category_applied_input_types' => ['hate' => ['text']]]), 'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600)]);
$cachedResult = $openai->classify($cacheText);
check('openai cache hit avoids request', $cachedResult['cached'] === true && $cachedResult['scores']['hate'] === 0.01);
check('cache is per model', $social->fetch('SELECT 1 FROM moderation_cache WHERE input_hash = ? AND model = ?', [hash('sha256', 'text:' . $cacheText), 'omni-moderation-2099']) === null);
check('cached call logged', $social->fetch('SELECT 1 FROM moderation_api_calls WHERE cached = 1') !== null);
check('missing key never calls api', throws(fn () => (new App\Safety\Providers\OpenAiModeration($social, '', 'omni-moderation-latest'))->classify('x'), App\Safety\Providers\ProviderUnavailable::class));

// Rate limity publikování
$settings->set('rate_comments_per_minute', 2, null);
$shield();
$svc->comment($eva, $host['id'], uuid(), 'První');
$svc->comment($eva, $host['id'], uuid(), 'Druhý');
check('comment rate limit enforced', throws(fn () => $svc->comment($eva, $host['id'], uuid(), 'Třetí'), RateLimitedException::class));
$settings->set('rate_comments_per_minute', 1000, null);
$shield();

// ---------------------------------------------------------------- Spam a podvody
$spammer = $user('spammer');
$post($spammer, 'Kup levné šipky na mém webu ' . 'A');
$post($spammer, 'Kup levné šipky na mém webu ' . 'A');
$post($spammer, 'Kup levné šipky na mém webu ' . 'A');
$dupe = $post($spammer, 'Kup levné šipky na mém webu A');
check('duplicate spam rejected', $row($dupe['id'])['moderation_state'] === S::REJECTED && SafetyShield::instance()->presentFor('post', $dupe['id'])['reason'] === 'spam');
$phish = $post($eva, 'Vyhrál jsi iPhone! Ověř účet na http://dartiqo-login.xyz/verify');
check('phishing link not published', in_array($row($phish['id'])['moderation_state'], [S::REJECTED, S::UNDER_REVIEW], true));
$short = $post($eva, 'Mrkni na https://bit.ly/abc123');
check('shortener reviewed', $row($short['id'])['moderation_state'] !== S::APPROVED);
$okLink = $post($eva, 'Výsledky na https://www.pdc.tv/news');
check('allowed domain fine', $row($okLink['id'])['moderation_state'] === S::APPROVED);
$newLink = $post($newbie, 'Koukni https://example.org/page');
check('new account links reviewed', $row($newLink['id'])['moderation_state'] !== S::APPROVED);
$normal = $post($newbie, 'Ahoj, jsem tu nový a těším se na zápasy');
check('normal new user not restricted', $row($normal['id'])['moderation_state'] === S::APPROVED);

// ---------------------------------------------------------------- Strikes a sankce
$striker = $user('striker');
$strikeTexts = ['ty kokote', 'ty debile zkurvenej', 'fuck you'];
foreach ($strikeTexts as $i => $text) {
    $post($striker, $text);
    $ladder = $social->fetch('SELECT type FROM user_restrictions WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$striker])['type'] ?? null;
    check('strike ladder step ' . ($i + 1), $ladder === ['notice', 'warning', 'publish_ban'][$i]);
}
check('third strike bans publishing 24h', $social->fetch("SELECT 1 FROM user_restrictions WHERE user_id = ? AND type = 'publish_ban'", [$striker]) !== null);
check('publish ban enforced on posts', throws(fn () => $post($striker, 'Normální text'), RestrictedException::class));
check('publish ban enforced on comments', throws(fn () => $svc->comment($striker, $host['id'], uuid(), 'Ahoj'), RestrictedException::class));
check('publish ban enforced on stories', throws(fn () => (new StoryService(new StoryRepository($social), new SocialRepository($social), new SocialPeople($main), new SocialPhotoStorage()))->create($striker, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => '[]'], null, null), RestrictedException::class));
$strikeCount = (int) $social->fetch('SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ?', [$striker])['n'];
check('one strike per rejected post', $strikeCount === count($strikeTexts));
$someJob = $social->fetch('SELECT job_id FROM user_strikes WHERE user_id = ? LIMIT 1', [$striker]);
SafetyShield::instance()->strikes()->addForJob((int) $someJob['job_id'], $striker, 'profanity', 'MEDIUM', 'auto', null);
check('duplicate strike ignored', (int) $social->fetch('SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ?', [$striker])['n'] === $strikeCount);
// Žádný automatický permanentní ban
check('no automatic permanent ban', $social->fetch("SELECT 1 FROM user_restrictions WHERE type = 'permanent_ban'") === null);
check('permanent ban needs admin', throws(fn () => SafetyShield::instance()->strikes()->restrict($striker, 'permanent_ban', null, 'x', null), LogicException::class));
// Vypršení
$social->query('UPDATE user_restrictions SET ends_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE user_id = ? AND ends_at IS NOT NULL', [$striker]);
$social->query('UPDATE user_strikes SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE user_id = ?', [$striker]);
SafetyShield::instance()->strikes()->expire();
check('expired ban lifts automatically', !throws(fn () => $post($striker, 'Zase hraju v klidu'), Throwable::class));
check('strikes expire', (int) $social->fetch("SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ? AND status = 'active'", [$striker])['n'] === 0);

// ---------------------------------------------------------------- Oprávnění moderátora
check('non-admin cannot moderate', throws(fn () => (new ModerationActions(SafetyShield::instance()))->perform((int) $csamJob['id'], 'approve', $ben, []), ForbiddenException::class));
check('non-admin cannot resolve appeals', throws(fn () => (new AppealService(SafetyShield::instance()))->resolve(1, true, $ben, ''), ForbiddenException::class));
$main->query("UPDATE users SET status = 'blocked' WHERE id = ?", [$admin]);
check('blocked admin cannot moderate', throws(fn () => (new ModerationActions(SafetyShield::instance()))->perform((int) $csamJob['id'], 'approve', $admin, []), ForbiddenException::class));
$main->query("UPDATE users SET status = 'active' WHERE id = ?", [$admin]);
$reviewJob = SafetyShield::instance()->latest('post', $plainViolence['id']);
(new ModerationActions(SafetyShield::instance()))->perform((int) $reviewJob['id'], 'approve', $admin, ['note' => 'Popis zápasu, ok']);
check('admin approve publishes', $row($plainViolence['id'])['moderation_state'] === S::APPROVED && $visibleTo($ben, $plainViolence['id']));
check('admin decision audited', $social->fetch("SELECT 1 FROM moderation_audit_logs WHERE actor_id = ? AND subject_id = ?", [$admin, $plainViolence['id']]) !== null);
$remJob = SafetyShield::instance()->latest('post', $dartsViolence['id']);
(new ModerationActions(SafetyShield::instance()))->perform((int) $remJob['id'], 'remove', $admin, ['note' => 'Po kontrole odstraněno', 'strike' => true]);
check('admin remove hides content', $row($dartsViolence['id'])['moderation_state'] === S::REMOVED && !$visibleTo($ben, $dartsViolence['id']));

// ---------------------------------------------------------------- Odvolání
$appealPost = $post($ben, 'ty vole kokot');
$appealJob = SafetyShield::instance()->latest('post', $appealPost['id']);
$appeals = new AppealService(SafetyShield::instance());
check('short appeal refused', throws(fn () => $appeals->appealJob($ben, (string) $appealJob['public_id'], 'no')));
check('foreign appeal refused', throws(fn () => $appeals->appealJob($anna, (string) $appealJob['public_id'], 'Tohle není fér')));
$appeal = $appeals->appealJob($ben, (string) $appealJob['public_id'], 'Byla to citace soupeře, ne urážka.');
check('appeal created', $appeal['status'] === 'pending' && SafetyShield::instance()->job((int) $appealJob['id'])['state'] === S::APPEALED);
check('appeal idempotent', $appeals->appealJob($ben, (string) $appealJob['public_id'], 'Ještě jednou')['appealId'] === $appeal['appealId']);
$benStrikes = (int) $social->fetch("SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ? AND status = 'active'", [$ben])['n'];
$appealRow = $social->fetch('SELECT id FROM moderation_appeals WHERE public_id = ?', [$appeal['appealId']]);
$appeals->resolve((int) $appealRow['id'], true, $admin, 'Uznáno');
check('overturned appeal publishes', $row($appealPost['id'])['moderation_state'] === S::APPROVED && $visibleTo($anna, $appealPost['id']));
check('overturned appeal removes strike', (int) $social->fetch("SELECT COUNT(*) AS n FROM user_strikes WHERE user_id = ? AND status = 'active'", [$ben])['n'] === $benStrikes - 1);
check('resolved appeal cannot be resolved again', throws(fn () => $appeals->resolve((int) $appealRow['id'], false, $admin, '')));
check('decision history kept', (int) $social->fetch('SELECT COUNT(*) AS n FROM moderation_decisions WHERE job_id = ?', [(int) $appealJob['id']])['n'] >= 3);
// Odvolání proti sankci
$banRow = $social->fetch("SELECT public_id, id FROM user_restrictions WHERE user_id = ? AND type = 'publish_ban' ORDER BY id DESC LIMIT 1", [$striker]);
$social->query("UPDATE user_restrictions SET status = 'active', ends_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 DAY) WHERE id = ?", [(int) $banRow['id']]);
$restrictionAppeal = $appeals->appealRestriction($striker, (string) $banRow['public_id'], 'Prosím o přezkoumání zákazu.');
$raRow = $social->fetch('SELECT id FROM moderation_appeals WHERE public_id = ?', [$restrictionAppeal['appealId']]);
$appeals->resolve((int) $raRow['id'], true, $admin, 'Zrušeno');
check('overturned restriction lifted', $social->fetch('SELECT status FROM user_restrictions WHERE id = ?', [(int) $banRow['id']])['status'] !== 'active');

// ---------------------------------------------------------------- Reporty
$target = $post($dana, 'Obyčejný příspěvek o tréninku');
$reports = new ReportService(SafetyShield::instance());
check('report own content refused', throws(fn () => $reports->report($dana, 'post', $target['id'], 'spam', '')));
check('unknown reason refused', throws(fn () => $reports->report($ben, 'post', $target['id'], 'boring', '')));
check('all 9 reasons known', count(ReportService::REASONS) === 9);
$r1 = $reports->report($ben, 'post', $target['id'], 'harassment', 'Nelíbí se mi');
check('duplicate report same id', $reports->report($ben, 'post', $target['id'], 'spam', '')['reportId'] === $r1['reportId']);
check('report count alone keeps content', $visibleTo($eva, $target['id']));
$reports->report($newbie, 'post', $target['id'], 'spam', '');
check('new account report low weight', (float) $social->fetch('SELECT weight FROM moderation_reports WHERE reporter_id = ? AND content_id = ?', [$newbie, $target['id']])['weight'] < 1.0);
check('reporter identity hidden from author', !str_contains(json_encode($svc->show($dana, $target['id'])), 'ben'));
check('reporter sees status', ($reports->mine($ben)[0]['status'] ?? '') === 'in_review');
$settings->set('reports_per_day', 1, null);
$shield();
check('report rate limit', throws(fn () => (new ReportService(SafetyShield::instance()))->report($ben, 'post', $phish['id'], 'scam', ''), RateLimitedException::class));
$settings->set('reports_per_day', 20, null);
$shield();
check('profile report', (new ReportService(SafetyShield::instance()))->report($eva, 'profile', (string) $dana, 'impersonation', '')['status'] === 'open');
// Koordinované falešné reporty: spolehlivost se snižuje
foreach (range(1, 6) as $i) {
    $social->insert('moderation_reports', ['public_id' => uuid(), 'content_type' => 'post', 'content_id' => uuid(), 'target_user_id' => $anna, 'reporter_id' => $cyril, 'reason' => 'spam', 'note' => '', 'weight' => 1, 'status' => 'dismissed']);
}
check('false reporter weight reduced', (new ReportService(SafetyShield::instance()))->weight($cyril) < 1.0);

// ---------------------------------------------------------------- Blokování a skrytí
$blocks = new BlockService($social, $main);
$annaPost = $post($anna, 'Annin příspěvek pro všechny');
$blocks->block($ben, str_pad('anna', 24, '0'));
$people = new SocialPeople($main);
$svcFresh = new SocialService(new SocialRepository($social), $people, new SocialPhotoStorage());
$svcFresh->setClientKinds(['post', 'text']);
check('blocked author hidden', throws(fn () => $svcFresh->show($ben, $annaPost['id']), SocialNotFound::class));
check('block works both ways', throws(fn () => $svcFresh->show($anna, $post($ben, 'Benův příspěvek')['id']), SocialNotFound::class));
check('blocked user cannot comment', throws(fn () => $svcFresh->comment($anna, $post($ben, 'Další Benův')['id'], uuid(), 'Ahoj'), Throwable::class));
check('cannot block self', throws(fn () => $blocks->block($ben, str_pad('ben', 24, '0'))));
$blocks->unblock($ben, str_pad('anna', 24, '0'));
BlockService::forget();
$svcAfter = new SocialService(new SocialRepository($social), new SocialPeople($main), new SocialPhotoStorage());
check('unblock restores', $svcAfter->show($ben, $annaPost['id'])['id'] === $annaPost['id']);
$blocks->hide($ben, 'post', $annaPost['id']);
$feedIds = array_column($svcAfter->feed($ben, 'all', null)['posts'] ?? [], 'id');
check('hidden content not in feed', !in_array($annaPost['id'], $feedIds, true));
$blocks->unhide($ben, 'post', $annaPost['id']);

// ---------------------------------------------------------------- Profil: jméno, bio, fotka
$users = new UserRepository($main);
$profiles = new ProfileService($users);
$prof = $user('profiler');
$evaRow = (array) $users->findById($prof);
$res = $profiles->update($evaRow, ['username' => 'kokot_master']);
check('offensive username rejected', $res['ok'] === false && isset($res['errors']['username']) && $users->findById($prof)['username'] === 'profiler');
$res = $profiles->update((array) $users->findById($prof), ['username' => 'prof_darts']);
check('clean username applied after check', $res['ok'] === true && $users->findById($prof)['username'] === 'prof_darts');
$res = $profiles->update((array) $users->findById($prof), ['first' => 'K.u.r.v.a']);
check('masked first name rejected', $res['ok'] === false && $users->findById($prof)['first_name'] === 'Profiler');
$pendingCount = static fn (): int => count(glob($root . '/' . AvatarStorage::PENDING_DIR . '/*') ?: []);
$pendingBefore = $pendingCount();
$ai->imageScores = ['sexual' => 0.99];
$photo = 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($jpeg(300, 300)));
$res = $profiles->update((array) $users->findById($prof), ['photo' => $photo]);
$ai->imageScores = [];
check('unsafe avatar rejected', $res['ok'] === false && isset($res['errors']['photo']) && $users->findById($prof)['avatar_path'] === null);
check('rejected avatar file removed', $pendingCount() === $pendingBefore);
$avatarOk = $user('avatarok');
$res = $profiles->update((array) $users->findById($avatarOk), ['photo' => $photo]);
$avatar = (string) $users->findById($avatarOk)['avatar_path'];
check('safe avatar promoted to public folder', $res['ok'] === true && str_starts_with($avatar, 'uploads/avatars/'));
// Fotka bez AI čeká mimo veřejnou složku
$shield(new FakeModeration(false));
$res = $profiles->update((array) $users->findById($dana), ['photo' => $photo]);
check('unverified avatar waits (not public)', $res['ok'] === true && $users->findById($dana)['avatar_path'] === null && ($res['moderation']['photo']['state'] ?? null) === S::UNDER_REVIEW);
$pendingFiles = glob($root . '/' . AvatarStorage::PENDING_DIR . '/*') ?: [];
check('pending avatar outside web root', $pendingFiles !== [] && str_contains($pendingFiles[0], '/storage/safety/'));
$shield();
check('bio profanity rejected', throws(fn () => $svc->saveBio($ben, 'Jsem kokot'), ContentRejectedException::class));
check('bio clean saved', $svc->saveBio($ben, 'Hraju šipky, 180 je můj cíl')['bio'] === 'Hraju šipky, 180 je můj cíl');

// ---------------------------------------------------------------- Stories
$stories = new StoryService(new StoryRepository($social), new SocialRepository($social), new SocialPeople($main), new SocialPhotoStorage());
$storyLayers = json_encode([['id' => uuid(), 'v' => 1, 'type' => 'text', 'x' => 0.5, 'y' => 0.5, 'scale' => 1, 'rotation' => 0, 'z' => 1, 'data' => ['text' => 'ty kokote'], 'style' => ['font' => 'classic', 'color' => '#FFFFFF', 'background' => 'none', 'align' => 'center', 'size' => 40, 'width' => 600]]]);
$badStory = null;
try {
    $badStory = $stories->create($cyril, uuid(), ['background' => 'gradient', 'gradient' => 'dusk', 'layers' => $storyLayers, 'audience' => 'everyone'], null, null);
} catch (Throwable $e) {
    fwrite(STDERR, '  story create: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine() . "\n");
}
check('story with bad text rejected', $badStory !== null && ($badStory['moderation']['state'] ?? null) === S::REJECTED);
check('rejected story not in tray', !in_array($badStory['id'] ?? '', array_column(array_merge(...array_column($stories->tray($ben)['authors'], 'stories')), 'id'), true));

// ---------------------------------------------------------------- Údržba a retence
$settings->set('retention_rejected_days', 0, null);
$shield();
$summary = (new SafetyMaintenance(SafetyShield::instance()))->run();
check('maintenance runs', is_array($summary));
check('critical evidence kept by retention', $social->fetch('SELECT 1 FROM social_posts WHERE uuid = ?', [$csam['id']]) !== null);

// ---------------------------------------------------------------- Ruleset version a mezipaměť
$v1 = $settings->rulesetVersion();
$settings->set('darts_context_boost', 0.2, null);
check('ruleset version bumps on change', $settings->rulesetVersion() !== $v1);

// Úklid souborů, které vytvořil tenhle běh (karanténa, čekající fotky, profilové fotky testovacích účtů).
foreach ($main->fetchAll('SELECT avatar_path FROM users WHERE avatar_path IS NOT NULL') as $r) {
    (new AvatarStorage())->delete((string) $r['avatar_path']);
}
foreach (['critical', 'pending/avatars', 'tmp'] as $dir) {
    foreach (glob($root . '/storage/safety/' . $dir . '/*') ?: [] as $file) {
        if (is_file($file) && filemtime($file) >= $startedAt) {
            @unlink($file);
        }
    }
}

echo "Safety: {$passed} ok, {$failed} chyb\n";
exit($failed > 0 ? 1 : 0);
