<?php

declare(strict_types=1);

/**
 * Testy Tournament Hub a DartRadar AI bez sítě a bez placených API.
 *   php tests/tournaments/run.php [filtr]
 *
 * Běží proti samostatné DB (TOURNAMENTS_TEST_DB_DATABASE, výchozí dartiqo_tournaments_test), kterou před během
 * vyprázdní a znovu zmigruje. OpenAI, HTTP, geocoding i push jsou podvržené; hlavní DB Dartiqo se jen čte.
 */

$root = dirname(__DIR__, 2);
require $root . '/bootstrap.php';
$testDb = getenv('TOURNAMENTS_TEST_DB_DATABASE') ?: 'dartiqo_tournaments_test';
if (!str_ends_with($testDb, '_test')) {
    fwrite(STDERR, "Testovací DB se musí jmenovat *_test (bezpečnostní pojistka).\n");
    exit(1);
}
putenv('TOURNAMENTS_DB_DATABASE=' . $testDb);
putenv('TOURNAMENTS_TESTING=1');
putenv('OPENAI_API_KEY');
putenv('SERPAPI_KEY');
putenv('APIFY_TOKEN');

use App\Career\Support\CareerMigrator;
use App\Core\Application;
use App\Tournaments\Admin\RadarAdmin;
use App\Tournaments\Community\Claims;
use App\Tournaments\Community\Engagement;
use App\Tournaments\Ingest\Deduplicator;
use App\Tournaments\Ingest\Facts;
use App\Tournaments\Ingest\ImportContext;
use App\Tournaments\Radar\BudgetExceeded;
use App\Tournaments\Radar\ProviderUnavailable;
use App\Tournaments\Radar\SourceCatalog;
use App\Tournaments\Support\SafeHttp;
use App\Tournaments\TournamentHub;
use App\Tournaments\TournamentQuery;

$app = Application::create();
$db = tournaments_db();
if ((string) $db->pdo()->query('SELECT DATABASE()')->fetchColumn() !== $testDb) {
    fwrite(STDERR, "Připojení nemíří do testovací DB.\n");
    exit(1);
}

final class AssertionFailed extends RuntimeException
{
}

/** @var array<string, callable> $tests */
$tests = [];
function test(string $name, callable $fn): void
{
    $GLOBALS['tests'][$name] = $fn;
}
function ok(bool $c, string $m = 'očekávána pravda'): void
{
    if (!$c) {
        throw new AssertionFailed($m);
    }
}
function same(mixed $e, mixed $a, string $m = ''): void
{
    if ($e !== $a) {
        throw new AssertionFailed(($m !== '' ? $m . ': ' : '') . 'očekáváno ' . var_export($e, true) . ', dostal ' . var_export($a, true));
    }
}
function throws(callable $fn, string $class = Throwable::class): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if (!$e instanceof $class) {
            throw new AssertionFailed('Čekal jsem ' . $class . ', dostal ' . get_class($e) . ': ' . $e->getMessage());
        }

        return $e;
    }
    throw new AssertionFailed('Čekal jsem výjimku ' . $class . ', žádná nenastala.');
}

// ---------------------------------------------------------------- Prostředí

/** Čistá DB + nový hub s podvrženými službami. */
function fresh(): TournamentHub
{
    global $db, $app, $root, $testDb;
    $db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($db->fetchAll('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = ?', [$testDb]) as $r) {
        $db->pdo()->exec('DROP TABLE `' . str_replace('`', '', $r['t']) . '`');
    }
    $db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');
    (new CareerMigrator($db, $testDb, (string) $app->config('database')['database'], $root . '/database/tournaments/migrations', 'tournament_schema_migrations'))->migrate();
    (new SourceCatalog($db))->seed();
    $hub = new TournamentHub($db, db());
    TournamentHub::swap($hub);
    $hub->geocoder->setLookup(static fn (string $q): ?array => ['lat' => 49.1951, 'lng' => 16.6068, 'type' => 'place']);
    $GLOBALS['pushes'] = [];
    $hub->notifier->setSender(static function (int $uid, string $title, string $body, string $type, array $data): bool {
        $GLOBALS['pushes'][] = compact('uid', 'title', 'body', 'type', 'data');

        return true;
    });
    $GLOBALS['ai_calls'] = [];
    $GLOBALS['ai_reply'] = static fn (array $body): array => aiReply(['tournaments' => [], 'sources' => []]);
    $hub->ai->setTransport(static function (array $body): array {
        $GLOBALS['ai_calls'][] = $body;

        return ($GLOBALS['ai_reply'])($body);
    });
    SafeHttp::fake(static fn (string $url, array $o): array => ['status' => 404, 'body' => '', 'type' => 'text/html', 'headers' => []]);

    return $hub;
}

/** Odpověď Responses API s JSON výstupem. */
function aiReply(array $data, int $webCalls = 0): array
{
    $out = [];
    for ($i = 0; $i < $webCalls; $i++) {
        $out[] = ['type' => 'web_search_call', 'status' => 'completed'];
    }
    $out[] = ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE), 'annotations' => []]]];

    return ['status' => 'completed', 'output' => $out, 'usage' => ['input_tokens' => 1000, 'output_tokens' => 200, 'input_tokens_details' => ['cached_tokens' => 0]]];
}

/** Kompletní fakta turnaje (všechna pole schématu). */
function facts(array $over = []): array
{
    $base = array_fill_keys(array_keys(Facts::schema()['properties']), null);

    return array_merge($base, [
        'title' => 'Brněnský Steel Cup',
        'dart_type' => 'STEEL',
        'category' => 'open',
        'start_date' => gmdate('Y-m-d', time() + 20 * 86400),
        'start_time' => '14:00',
        'registration_time' => '13:00',
        'country_code' => 'CZ',
        'city' => 'Brno',
        'venue_name' => 'Pivnice U Terče',
        'street' => 'Masarykova 1',
        'availability' => 'open',
        'event_status' => 'scheduled',
        'source_url' => 'https://www.example-darts.cz/turnaje/steel-cup',
        'confidence' => 0.92,
    ], $over);
}

function ingest(TournamentHub $hub, array $facts, string $provider = 'website_import', int $trust = 70, ?string $url = null): array
{
    return $hub->pipeline->ingest($facts, new ImportContext($provider, 'website', $trust, 'provider'), $url ?? $facts['source_url']);
}

function count_rows(string $sql, array $p = []): int
{
    return (int) ($GLOBALS['db']->fetch($sql, $p)['c'] ?? 0);
}

// ---------------------------------------------------------------- Import, idempotence, deduplikace

test('opakovaný import stejného zdroje nevytvoří duplicitu', function (): void {
    $hub = fresh();
    $a = ingest($hub, facts());
    same('created', $a['outcome']);
    $b = ingest($hub, facts());
    same('unchanged', $b['outcome']);
    same($a['tournament_id'], $b['tournament_id']);
    same(1, count_rows('SELECT COUNT(*) c FROM tournaments'));
    same(1, count_rows('SELECT COUNT(*) c FROM tournament_source_links'));
});

test('doložený turnaj se publikuje, chybějící čas = čas upřesněn, registrace není začátek', function (): void {
    $hub = fresh();
    $r = ingest($hub, facts(['start_time' => null]));
    $t = $hub->repo->find((int) $r['tournament_id']);
    same('published', $t['status']);
    same(null, $t['start_time'], 'čas začátku zůstává prázdný');
    same('13:00:00', $t['registration_time']);
    $card = \App\Tournaments\TournamentPayload::card($t);
    same(true, $card['timeTbd']);
});

test('chybějící datum, místo nebo zdroj: žádná automatická publikace', function (): void {
    $hub = fresh();
    same('skipped', ingest($hub, facts(['start_date' => null]))['outcome'], 'bez data');
    $noCity = ingest($hub, facts(['city' => null, 'venue_name' => null, 'street' => null, 'source_url' => 'https://example-darts.cz/b']), url: 'https://example-darts.cz/b');
    same('review', $noCity['outcome'], 'bez místa');
    same('pending_review', $hub->repo->find((int) $noCity['tournament_id'])['status']);
    same('skipped', $hub->pipeline->ingest(facts(['source_url' => null]), new ImportContext('openai_web_search'), null)['outcome'], 'bez zdroje');
    same('skipped', ingest($hub, facts(['start_date' => gmdate('Y-m-d', time() - 3 * 86400), 'source_url' => 'https://example-darts.cz/old']))['outcome'], 'proběhlý');
    same('skipped', ingest($hub, facts(['start_date' => '2027-02-30', 'source_url' => 'https://example-darts.cz/bad']))['outcome'], 'neplatné datum = bez data');
});

test('stejný turnaj z jiného zdroje se sloučí, jiný typ šipek nebo čas ne', function (): void {
    $hub = fresh();
    $a = ingest($hub, facts());
    $b = ingest($hub, facts(['title' => 'Steel Cup Brno 2027', 'source_url' => 'https://facebook.com/events/123456789', 'confidence' => 0.8]), 'facebook_discovery', 30);
    same('merged', $b['outcome']);
    same($a['tournament_id'], $b['tournament_id']);
    same(2, count_rows('SELECT COUNT(*) c FROM tournament_source_links WHERE tournament_id = ?', [$a['tournament_id']]));
    $soft = ingest($hub, facts(['dart_type' => 'SOFT', 'source_url' => 'https://example-soft.cz/cup']));
    ok($soft['tournament_id'] !== $a['tournament_id'], 'SOFT verze je jiný turnaj');
    $evening = ingest($hub, facts(['start_time' => '19:00', 'title' => 'Brněnský Steel Cup večer', 'source_url' => 'https://example-darts.cz/evening']));
    ok($evening['tournament_id'] !== $a['tournament_id'], 'večerní turnaj je jiný');
    $score = Deduplicator::score(facts(['title' => 'Regional (Vraclav)', 'city' => 'Vraclav']), $hub->repo->find((int) $a['tournament_id']) + ['link_count' => 1]);
    ok($score['score'] < 0.85, 'jiné město se nesloučí');
});

test('změna data ze stejného zdroje: historie, stav aktualizováno, upozornění', function (): void {
    $hub = fresh();
    $id = (int) ingest($hub, facts())['tournament_id'];
    $eng = new Engagement($hub->db, new \App\Social\SocialPeople(db()), $hub->notifier);
    $eng->save(9, $id, true);
    $newDate = gmdate('Y-m-d', time() + 27 * 86400);
    $r = ingest($hub, facts(['start_date' => $newDate]));
    same('updated', $r['outcome']);
    $t = $hub->repo->find($id);
    same($newDate, $t['start_date']);
    same('updated', $t['status']);
    same(1, count_rows("SELECT COUNT(*) c FROM tournament_change_history WHERE tournament_id = ? AND field = 'start_date' AND state = 'applied'", [$id]));
    same(1, count_rows('SELECT COUNT(*) c FROM tournament_notifications WHERE user_id = 9 AND tournament_id = ?', [$id]));
});

test('zrušení turnaje: stav zrušeno a upozornění pro uložené', function (): void {
    $hub = fresh();
    $id = (int) ingest($hub, facts())['tournament_id'];
    (new Engagement($hub->db, new \App\Social\SocialPeople(db()), $hub->notifier))->attend(9, $id, 'going', 'private');
    ingest($hub, facts(['event_status' => 'cancelled']));
    same('cancelled', $hub->repo->find($id)['status']);
    $n = $hub->db->fetch('SELECT * FROM tournament_notifications WHERE user_id = 9 AND tournament_id = ? ORDER BY id DESC LIMIT 1', [$id]);
    ok($n !== null && str_contains((string) $n['body'] . $n['title'], 'zruš'), 'upozornění o zrušení');
    // Zrušený turnaj zůstává viditelný (s označením), aby hráči změnu viděli.
    ok($hub->repo->visible((string) $hub->repo->find($id)['uuid']) !== null);
});

test('rozpor zdrojů: méně důvěryhodný zdroj nepřepíše čas, vznikne konflikt', function (): void {
    $hub = fresh();
    $id = (int) ingest($hub, facts(), trust: 80)['tournament_id'];
    $r = ingest($hub, facts(['start_time' => '15:00', 'source_url' => 'https://facebook.com/events/987654321']), 'facebook_discovery', 30);
    same($id, $r['tournament_id']);
    same('14:00:00', $hub->repo->find($id)['start_time']);
    same(1, count_rows("SELECT COUNT(*) c FROM tournament_change_history WHERE tournament_id = ? AND field = 'start_time' AND state = 'conflict'", [$id]));
    // Admin konflikt přijme → hodnota se použije a pole zamkne.
    $c = $hub->db->fetch("SELECT id FROM tournament_change_history WHERE state = 'conflict'");
    (new RadarAdmin($hub))->conflict(1, (int) $c['id'], true);
    same('15:00:00', $hub->repo->find($id)['start_time']);
    // Rozdíl 2+ hodiny už není „stejná akce s jiným časem“: nový záznam a kandidát na duplicitu pro admina.
    $far = ingest($hub, facts(['start_time' => '18:00', 'source_url' => 'https://facebook.com/events/111222333']), 'facebook_discovery', 30);
    ok($far['tournament_id'] !== $id);
    same(1, count_rows("SELECT COUNT(*) c FROM tournament_duplicate_candidates WHERE status = 'open'"));
    ok(in_array('start_time', \App\Tournaments\TournamentRepository::locked($hub->repo->find($id)), true));
});

// ---------------------------------------------------------------- Claim a oprávnění

test('neoprávněná úprava: jen ověřený organizátor, zamčená pole import nepřepíše', function (): void {
    $hub = fresh();
    $id = (int) ingest($hub, facts())['tournament_id'];
    $claims = new Claims($hub);
    throws(fn () => $claims->edit(9, $hub->repo->find($id), ['start_time' => '15:00']), \App\Safety\Exceptions\ForbiddenException::class);
    throws(fn () => $claims->setStatus(9, $hub->repo->find($id), 'cancelled', null), \App\Safety\Exceptions\ForbiddenException::class);
    $claimId = $claims->request(9, $id, ['organization' => 'ŠK Terč Brno', 'contact' => 'info@terc.example', 'evidence' => 'web klubu']);
    throws(fn () => $claims->request(9, $id, ['organization' => 'X', 'contact' => 'y']), InvalidArgumentException::class);
    $claims->decide(1, $claimId, true, null);
    same(['start_time'], $claims->edit(9, $hub->repo->find($id), ['start_time' => '15:00']));
    ingest($hub, facts(['start_time' => '14:00']));
    same('15:00:00', $hub->repo->find($id)['start_time'], 'zamčený čas import nepřepíše');
    same('organizer_verified', $hub->repo->find($id)['verification_status']);
    throws(fn () => $claims->edit(55, $hub->repo->find($id), ['title' => 'Hack']), \App\Safety\Exceptions\ForbiddenException::class);
    same('/app/admin/tournaments', \App\Controllers\Web\TournamentAdminController::safeBack('https://evil.example/x'));
    same('/app/admin/tournaments', \App\Controllers\Web\TournamentAdminController::safeBack('//evil.example'));
    same('/app/admin/tournaments/t/5', \App\Controllers\Web\TournamentAdminController::safeBack('/app/admin/tournaments/t/5'));
});

// ---------------------------------------------------------------- Upozornění

test('duplicitní upozornění se neodešlou dvakrát', function (): void {
    $hub = fresh();
    $id = (int) ingest($hub, facts())['tournament_id'];
    (new Engagement($hub->db, new \App\Social\SocialPeople(db()), $hub->notifier))->save(9, $id, true);
    $hub->notifier->changed($id, ['cancelled']);
    $hub->notifier->changed($id, ['cancelled']);
    same(1, count_rows('SELECT COUNT(*) c FROM tournament_notifications WHERE user_id = 9 AND tournament_id = ?', [$id]));
    $hub->db->query('UPDATE tournament_notifications SET send_after = ?', [gmdate('Y-m-d H:i:s', time() - 60)]);
    $hub->notifier->flush();
    $hub->notifier->flush();
    same(1, count($GLOBALS['pushes']));
    ok(str_starts_with($GLOBALS['pushes'][0]['type'], 'tournament.'), 'typ push');
});

test('Tournament Radar: nový turnaj v okruhu upozorní, mimo okruh ne', function (): void {
    $hub = fresh();
    $prefs = new \App\Tournaments\Community\Preferences($hub->db);
    $prefs->save(9, ['enabled' => true, 'homeLat' => 49.19, 'homeLng' => 16.6, 'maxDistanceKm' => 25, 'dartType' => 'STEEL', 'notifyNew' => true]);
    $prefs->save(55, ['enabled' => true, 'homeLat' => 50.08, 'homeLng' => 14.43, 'maxDistanceKm' => 25, 'dartType' => 'STEEL', 'notifyNew' => true]);
    ingest($hub, facts());
    same(1, count_rows("SELECT COUNT(*) c FROM tournament_notifications WHERE user_id = 9 AND type = 'new'"));
    same(0, count_rows('SELECT COUNT(*) c FROM tournament_notifications WHERE user_id = 55'));
    $n = $hub->db->fetch('SELECT body FROM tournament_notifications WHERE user_id = 9');
    ok(str_contains((string) $n['body'], 'STEEL') && str_contains((string) $n['body'], '14:00'), 'text: ' . $n['body']);
});

// ---------------------------------------------------------------- CRON, fronta, rozpočet, výpadky

test('paralelní CRON: druhá instance se přeskočí, stejné okno se nespustí dvakrát', function (): void {
    $hub = fresh();
    $runner = $hub->runner();
    $other = new PDO('mysql:host=' . (getenv('TOURNAMENTS_DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('TOURNAMENTS_DB_PORT') ?: '3306') . ';dbname=' . $GLOBALS['testDb'], getenv('TOURNAMENTS_DB_USERNAME') ?: 'dartiqo_tournaments', getenv('TOURNAMENTS_DB_PASSWORD') ?: '');
    $lock = (new ReflectionMethod($runner, 'lockName'))->invoke($runner, 'find_duplicates');
    $other->query('SELECT GET_LOCK(' . $other->quote($lock) . ', 0)');
    same('skipped', $runner->run('find_duplicates', 'cron')['status']);
    $other->query('SELECT RELEASE_LOCK(' . $other->quote($lock) . ')');
    same('done', $runner->run('find_duplicates', 'cron', null, 'cron|find_duplicates|2027-01-01')['status']);
    same('duplicate', $runner->run('find_duplicates', 'cron', null, 'cron|find_duplicates|2027-01-01')['status']);
    $hub->settings->set('radar_paused', true, 1);
    same('skipped', $runner->run('find_duplicates', 'cron')['status'], 'pozastavený radar');
    same('done', $runner->run('find_duplicates', 'manual', 1)['status'], 'ruční běh i při pauze');
});

test('AI Discovery: kandidáti projdou pipeline, usage se účtuje podle skutečných tokenů', function (): void {
    $hub = fresh();
    $hub->providers->setEnabled('openai_web_search', true, 1);
    $hub->settings->set('queries_per_run', 2, 1);
    $GLOBALS['ai_reply'] = static fn (array $b): array => aiReply(['tournaments' => [facts()], 'sources' => [['name' => 'Terč Brno', 'url' => 'https://terc-brno.example.cz/turnaje', 'kind' => 'website']]], 2);
    $out = $hub->runner()->run('ai_discovery', 'manual', 1);
    same('done', $out['status'], json_encode($out));
    same(2, $out['result']['queries']);
    same(1, count_rows('SELECT COUNT(*) c FROM tournaments'));
    same(4, count_rows('SELECT COALESCE(SUM(web_search_calls),0) c FROM tournament_api_usage'));
    ok((float) $hub->meter->today()['cost'] > 0, 'cena se počítá');
    $body = $GLOBALS['ai_calls'][0];
    same('web_search', $body['tools'][0]['type']);
    ok(str_contains((string) $body['instructions'], 'NEDŮVĚRYHODNÁ DATA'), 'ochrana proti prompt injection');
    same(false, $body['store']);
    same(1, count_rows("SELECT COUNT(*) c FROM tournament_sources WHERE url LIKE '%terc-brno%' AND status = 'pending'"), 'nový zdroj čeká na ověření');
});

test('překročený rozpočet: žádné placené volání, discovery se zastaví', function (): void {
    $hub = fresh();
    $hub->providers->setEnabled('openai_web_search', true, 1);
    $hub->settings->set('queries_per_run', 2, 1);
    $hub->settings->set('daily_budget_usd', 0, 1);
    $out = $hub->runner()->run('ai_discovery', 'manual', 1);
    same('done', $out['status']);
    same(0, count($GLOBALS['ai_calls']), 'bez volání API');
    ok(str_contains((string) ($out['result']['note'] ?? ''), 'Pozastaveno'), 'poznámka o rozpočtu');
    $hub->settings->set('daily_budget_usd', 5, 1);
    $hub->settings->set('daily_web_search_limit', 0, 1);
    throws(fn () => $hub->meter->assertCanSpend(true), BudgetExceeded::class);
});

test('výpadek provideru: opakování s limitem, běh skončí bez pádu a zaloguje chybu', function (): void {
    $hub = fresh();
    $hub->providers->setEnabled('openai_web_search', true, 1);
    $hub->settings->set('queries_per_run', 1, 1);
    $GLOBALS['ai_reply'] = static fn (array $b): array => throw new ProviderUnavailable('OpenAI HTTP 503', false, 'openai');
    $out = $hub->runner()->run('ai_discovery', 'manual', 1);
    same('done', $out['status']);
    same(1, $out['result']['errors']);
    same(1, count_rows("SELECT COUNT(*) c FROM tournament_api_usage WHERE ok = 0"));
    same(1, count_rows("SELECT COUNT(*) c FROM tournament_import_logs WHERE outcome = 'failed'"));
});

test('nedostupný Facebook zdroj: položka fronty selže s backoffem, nic se nevymyslí', function (): void {
    $hub = fresh();
    SafeHttp::fake(static fn (string $url, array $o): array => str_contains($url, 'facebook.com')
        ? ['status' => 302, 'body' => '<html>Log in to Facebook</html>', 'type' => 'text/html', 'headers' => []]
        : ['status' => 404, 'body' => '', 'type' => 'text/html', 'headers' => []]);
    $hub->runner()->enqueue('fetch_url', ['url' => 'https://www.facebook.com/events/555', 'trust' => 30, 'text' => null, 'provider' => 'facebook_discovery'], 'fb-test');
    $res = $hub->runner()->run('process_queue', 'manual', 1);
    same('done', $res['status']);
    same(0, count_rows('SELECT COUNT(*) c FROM tournaments'), 'žádný turnaj');
    $item = $hub->db->fetch("SELECT * FROM tournament_discovery_jobs WHERE kind = 'item'");
    ok(in_array($item['status'], ['queued', 'failed', 'done'], true));
    ok($item['status'] !== 'queued' || $item['next_attempt_at'] !== null, 'opakování až po prodlevě');
});

test('SSRF: interní adresy se nestahují', function (): void {
    fresh();
    SafeHttp::fake(null);
    foreach (['http://127.0.0.1/admin', 'http://10.0.0.5/', 'http://169.254.169.254/latest/meta-data', 'http://localhost/', 'file:///etc/passwd', 'http://[::1]/', 'http://user:pw@example.com/', 'http://100.64.1.1/', 'https://example.com:22/'] as $u) {
        throws(fn () => SafeHttp::assertPublicUrl($u), Throwable::class);
    }
    ok(SafeHttp::isPublicIp('93.184.216.34'));
});

// ---------------------------------------------------------------- Turnaje.org (UŠO)

/** Stránka přehledu Turnaje ŽIVĚ ve stejné podobě jako na webu. @param list<array{0: string, 1: string, 2: string, 3: string}> $rows */
function torgPage(array $rows, ?int $next = null): string
{
    $html = '<table><tbody>';
    foreach ($rows as [$id, $head, $state, $place]) {
        $html .= '<tr><td><a href="/turnaje-zive/' . $id . '">' . $head . '</a></td><td>' . $state . '</td><td>' . $place . '</td><td>Novák Jan / 12</td><td></td></tr>';
    }
    $html .= '</tbody></table>';
    if ($next !== null) {
        $html .= '<a href="?page=' . $next . '&dateF=x&dateT=y&tname=&stateF=0&regionF=-1&name=">' . ($next + 1) . '</a>';
    }

    return $html;
}

function torgDay(int $days): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Prague')))->modify("+{$days} days")->format('d.m.Y');
}

test('turnaje.org: řádky přehledu → fakta, testovací a odehrané se přeskočí', function (): void {
    $rows = App\Tournaments\Radar\Providers\TurnajeOrgProvider::parse(torgPage([
        ['501', '31.12.2026 (DKO) - JC Žatec Mandl - 501 DO', 'Připravuje se', 'Ústecký kraj - Mandl - Žatec'],
        ['502', '30.12.2026 (SVYPO) - MO Pardubický kraj - dvojice - 501DO', 'Připravuje se', 'Pardubický kraj - Kulturní dům - Damníkov'],
        ['503', '16.12.2026 (DKO) - Lokálna liga Nováky - 501DO', 'Hraje se', 'Slovensko - Mcasino - Nováky'],
        ['504', '16.12.2026 (TAB6/5) - A Pracovní Varan - 501 DO', 'Připravuje se', 'Pracovní prostředí (pouze testování) - Hospoda - Pšov'],
        ['505', '15.12.2026 (DKO) - Liga &amp; přátelé', 'Odehráno', 'Vysočina - Bar - Jihlava'],
    ]));
    same(5, count($rows));
    $f = array_map([App\Tournaments\Radar\Providers\TurnajeOrgProvider::class, 'facts'], $rows);
    same('JC Žatec Mandl - 501 DO', $f[0]['title']);
    same('2026-12-31', $f[0]['start_date']);
    same(null, $f[0]['start_time'], 'přehled čas neuvádí → čas upřesněn');
    same('SOFT', $f[0]['dart_type']);
    same('Double K.O. (DKO)', $f[0]['game_format']);
    same(['Ústecký kraj', 'Mandl', 'Žatec', 'CZ'], [$f[0]['region'], $f[0]['venue_name'], $f[0]['city'], $f[0]['country_code']]);
    same('https://turnaje.org/turnaje-zive/501', $f[0]['source_url']);
    same('doubles', $f[1]['category']);
    same(['SK', null, 'Nováky', 'league_event'], [$f[2]['country_code'], $f[2]['region'], $f[2]['city'], $f[2]['category']]);
    same(null, $f[3], 'testovací prostředí');
    same(null, $f[4], 'odehráno');
});

test('turnaje.org: období od dneška, stránkování, muži a ženy zvlášť, opakovaný běh bez duplicit', function (): void {
    $hub = fresh();
    $urls = [];
    $a = torgDay(3);
    $b = torgDay(5);
    SafeHttp::fake(static function (string $url, array $o) use (&$urls, $a, $b): array {
        $urls[] = $url;
        if (!str_contains($url, '/turnaje-zive?')) {
            return ['status' => 404, 'body' => '', 'type' => 'text/plain', 'headers' => []];
        }
        $body = str_contains($url, 'page=1')
            ? torgPage([['702', "{$b} (DKO) - Open Libereckého kraje - jednotlivci", 'Připravuje se', 'Liberecký kraj - Pivnice - Rumburk']])
            : torgPage([
                ['700', "{$a} (DKO) - MO Pardubický kraj - jednotl. - 501DO muži", 'Připravuje se', 'Pardubický kraj - Kulturní dům - Damníkov'],
                ['701', "{$a} (DKO) - MO Pardubický kraj - jednotl. - 501DO ženy", 'Připravuje se', 'Pardubický kraj - Kulturní dům - Damníkov'],
            ], 1);

        return ['status' => 200, 'body' => $body, 'type' => 'text/html', 'headers' => [], 'url' => $url];
    });
    $hub->db->query("UPDATE tournament_sources SET status = 'active' WHERE url = 'https://turnaje.org/'");
    $src = $hub->db->fetch("SELECT * FROM tournament_sources WHERE url = 'https://turnaje.org/'");
    same('turnaje_org', $src['provider']);
    $r = $hub->jobs()->scanSource((int) $src['id'], null);
    same(3, $r['created'] + $r['review'], 'tři turnaje, muži a ženy se nesloučí');
    same(3, count_rows("SELECT COUNT(*) c FROM tournaments"));
    $today = (new DateTimeImmutable('now', new DateTimeZone('Europe/Prague')))->format('Y-m-d');
    $until = (new DateTimeImmutable('now', new DateTimeZone('Europe/Prague')))->modify('+60 days')->format('Y-m-d');
    $list = array_values(array_filter($urls, static fn (string $u): bool => str_contains($u, '/turnaje-zive?')));
    same(2, count($list), 'dvě stránky');
    ok(str_contains($list[0], 'dateF=' . $today) && str_contains($list[0], 'dateT=' . $until), 'období od dneška na 60 dní');
    ok(!array_filter($urls, static fn (string $u): bool => preg_match('#/turnaje-zive/\d#', $u) === 1), 'detaily (zakázané robots.txt) se nestahují');
    $hub->jobs()->scanSource((int) $src['id'], null);
    $hub->db->query("UPDATE tournament_sources SET content_hash = NULL");
    $hub->jobs()->scanSource((int) $src['id'], null);
    same(3, count_rows("SELECT COUNT(*) c FROM tournaments"), 'opakovaný běh bez duplicit');
    same(null, $hub->db->fetch('SELECT start_time FROM tournaments LIMIT 1')['start_time']);
});

test('turnaje.org: jen jeden zdroj; detail i další adresy webu se nepřidají ani neaktivují', function (): void {
    $hub = fresh();
    ok(!$hub->jobs()->addSource('UŠO detail', 'https://turnaje.org/turnaje-zive/138197', 'website', 'openai_web_search'));
    same(1, count_rows("SELECT COUNT(*) c FROM tournament_sources WHERE url LIKE '%turnaje.org%'"));
    $hub->db->query("INSERT INTO tournament_sources (name, url, url_hash, source_type, provider, country_code, trust, status, discovered_by) VALUES ('Detail', 'https://turnaje.org/turnaje-zive/1', ?, 'website', 'website_import', 'CZ', 45, 'pending', 'openai_web_search')", [App\Tournaments\Support\Text::urlHash('https://turnaje.org/turnaje-zive/1')]);
    $id = (int) $hub->db->fetch("SELECT id FROM tournament_sources WHERE url = 'https://turnaje.org/turnaje-zive/1'")['id'];
    $hub->jobs()->refreshSources(microtime(true) + 30, $id);
    same('blocked', $hub->db->fetch('SELECT status FROM tournament_sources WHERE id = ?', [$id])['status']);
});

test('termínovka ČŠO: steel turnaje ze všech stránek, bez duplicit, s prodlevou podle robots', function (): void {
    $hub = fresh();
    $day = static fn (int $d): string => (new DateTimeImmutable('now', new DateTimeZone('Europe/Prague')))->modify("+{$d} days")->format('Y-m-d');
    $row = static fn (string $date, string $title, string $place, string $level): string => '<tr><td class="views-field views-field-field-termin"><span property="dc:date" content="' . $date . 'T00:00:00+01:00">x</span></td>'
        . '<td class="views-field views-field-field-akce active"> ' . $title . ' </td><td class="views-field views-field-field-misto"> ' . $place . ' </td>'
        . '<td class="views-field views-field-field-kategorie views-align-center"> ' . $level . ' </td><td></td><td></td></tr>';
    $urls = [];
    SafeHttp::fake(static function (string $url, array $o) use (&$urls, $row, $day): array {
        $urls[] = $url;
        if (!str_contains($url, '/terminovka/')) {
            return ['status' => 404, 'body' => '', 'type' => 'text/plain', 'headers' => []];
        }
        $body = str_contains($url, 'page=1')
            ? '<table>' . $row($day(20), 'Mistrovství České republiky družstev', '', '') . '</table>'
            : '<table>' . $row($day(4), 'Český pohár 1.', 'Neratovice', 'II.') . $row($day(6), 'Open', 'Olomouc', 'IV. Open') . $row($day(6), 'Open Plzeň - OPIXE', 'Plzeň', 'IV. Open') . '</table><a href="/terminovka/aktualni?order=field_termin&amp;sort=asc&amp;page=1">2</a>';

        return ['status' => 200, 'body' => $body, 'type' => 'text/html', 'headers' => [], 'url' => $url];
    });
    $src = $hub->db->fetch("SELECT * FROM tournament_sources WHERE url = 'https://www.czechdarts.org/terminovka/aktualni'");
    same('cso_terminovka', $src['provider']);
    $hub->jobs()->refreshSources(microtime(true) + 30, (int) $src['id']);
    same('active', $hub->db->fetch('SELECT status FROM tournament_sources WHERE id = ?', [(int) $src['id']])['status']);
    $hub->jobs()->scanSource((int) $src['id'], null);
    same(4, count_rows('SELECT COUNT(*) c FROM tournaments'), 'čtyři akce, dva Openy ve stejný den zvlášť');
    same(4, count_rows("SELECT COUNT(*) c FROM tournaments WHERE dart_type = 'STEEL' AND start_time IS NULL"));
    same('cup', $hub->db->fetch("SELECT category FROM tournaments WHERE title = 'Český pohár 1.'")['category']);
    same(1, count_rows("SELECT COUNT(*) c FROM tournaments WHERE title = 'Open Olomouc'"), 'obecný název doplněný o místo');
    same(null, $hub->db->fetch("SELECT city FROM tournaments WHERE title LIKE 'Mistrovství%'")['city'], 'chybějící místo se nedomýšlí');
    $hub->db->query('UPDATE tournament_sources SET content_hash = NULL');
    $hub->jobs()->scanSource((int) $src['id'], null);
    same(4, count_rows('SELECT COUNT(*) c FROM tournaments'), 'opakovaný běh bez duplicit');
    ok(!$hub->jobs()->addSource('ČŠO termínovka', 'https://czechdarts.org/terminovka/aktualni?order=field_misto&sort=asc', 'calendar', 'openai_web_search'));
});

test('AI hledání: steel dotazy v každém kraji a mají přednost', function (): void {
    $hub = fresh();
    same(14, count_rows("SELECT COUNT(DISTINCT region) c FROM tournament_search_queries WHERE channel = 'web' AND country_code = 'CZ' AND dart_type = 'STEEL' AND region IS NOT NULL AND city IS NULL"), 'všech 14 krajů');
    same(14, count_rows("SELECT COUNT(DISTINCT region) c FROM tournament_search_queries WHERE channel = 'facebook' AND country_code = 'CZ' AND dart_type = 'STEEL' AND city IS NULL AND region IS NOT NULL"), 'Facebook v každém kraji');
    $next = $hub->planner->next('web', 8);
    same(8, count(array_filter($next, static fn (array $q): bool => $q['dart_type'] === 'STEEL')));
});

test('úsporný režim: bez nastavení žádné placené hledání ani AI ověřování', function (): void {
    $hub = fresh();
    $hub->providers->setEnabled('openai_web_search', true, 1);
    $hub->providers->setEnabled('facebook_discovery', true, 1);
    $GLOBALS['ai_reply'] = static fn (array $body): array => aiReply(['tournaments' => [], 'sources' => []], 3);
    $hub->runner()->run('ai_discovery', 'manual', 1);
    $hub->runner()->run('facebook_discovery', 'manual', 1);
    ingest($hub, facts(['source_url' => 'https://www.facebook.com/events/42']), 'facebook_discovery', 60);
    $hub->runner()->run('verification', 'manual', 1);
    same(0, count($GLOBALS['ai_calls']), 'žádné volání OpenAI');
});

// ---------------------------------------------------------------- Hledání, sdílení, admin

test('vyhledávání: okruh, typ, víkend, mapa (bbox) a testovací data skrytá', function (): void {
    $hub = fresh();
    ingest($hub, facts());
    ingest($hub, facts(['title' => 'Pražský Soft Open', 'dart_type' => 'SOFT', 'city' => 'Praha', 'venue_name' => 'Soft Bar', 'source_url' => 'https://example-soft.cz/praha']));
    $hub->db->query("UPDATE tournaments SET lat = 50.08, lng = 14.43 WHERE city = 'Praha'");
    $hub->pipeline->ingest(facts(['title' => 'Testovací turnaj', 'source_url' => 'https://example-test.cz/x', 'city' => 'Ostrava']), new ImportContext('manual_import', 'manual', 90, 'manual_admin', null, null, null, 1, true), 'https://example-test.cz/x');
    $q = new TournamentQuery($hub->db);
    same(2, $q->search(TournamentQuery::filters([]))['total'], 'testovací turnaj skrytý');
    same(1, $q->search(TournamentQuery::filters(['lat' => '49.2', 'lng' => '16.6', 'radius' => '25']))['total']);
    same(1, $q->search(TournamentQuery::filters(['type' => 'SOFT']))['total']);
    same(2, $q->search(TournamentQuery::filters(['bbox' => '48,12,51,19']))['total']);
    same(0, $q->search(TournamentQuery::filters(['bbox' => '48,17,49,19']))['total']);
    $test = $hub->db->fetch("SELECT uuid FROM tournaments WHERE is_test = 1");
    same(null, $hub->repo->visible((string) $test['uuid']), 'detail testovacího turnaje není veřejný');
});

test('sdílení: karta zprávy a příspěvek berou údaje ze serveru, skrytý turnaj nejde sdílet', function (): void {
    $hub = fresh();
    $id = (int) ingest($hub, facts())['tournament_id'];
    $uuid = (string) $hub->repo->find($id)['uuid'];
    $card = new \App\Social\Messages\Cards\TournamentCard();
    $v = $card->validate(9, 55, ['tournament' => $uuid, 'title' => 'podvržený název']);
    same('Brněnský Steel Cup', $v['data']['tournament']['title']);
    same('STEEL', $v['data']['tournament']['dartType']);
    $hub->repo->setStatus($id, 'pending_review');
    throws(fn () => $card->validate(9, 55, ['tournament' => $uuid]), InvalidArgumentException::class);
    throws(fn () => \App\Social\Types\SocialPostTypes::get('tournament')->validate(['tournament' => 'not-a-uuid'], ''), InvalidArgumentException::class);
});

test('admin: sloučení duplicit přesune zdroje i hráče, publikace vyžaduje datum a místo', function (): void {
    $hub = fresh();
    $a = (int) ingest($hub, facts())['tournament_id'];
    $b = (int) ingest($hub, facts(['title' => 'Steel Cup', 'city' => 'Brno', 'venue_name' => null, 'start_time' => null, 'source_url' => 'https://example-other.cz/cup', 'confidence' => 0.5]), trust: 30)['tournament_id'];
    $eng = new Engagement($hub->db, new \App\Social\SocialPeople(db()), $hub->notifier);
    $eng->save(55, $b, true);
    $admin = new RadarAdmin($hub);
    if ($a !== $b) {
        $admin->merge(1, $a, $b);
        same('rejected', $hub->repo->find($b)['status']);
        same(1, count_rows('SELECT COUNT(*) c FROM tournament_favorites WHERE user_id = 55 AND tournament_id = ?', [$a]));
        same(2, count_rows('SELECT COUNT(*) c FROM tournament_source_links WHERE tournament_id = ?', [$a]));
        throws(fn () => $admin->merge(1, $a, $b), InvalidArgumentException::class);
    }
    $x = (int) ingest($hub, facts(['city' => null, 'venue_name' => null, 'street' => null, 'title' => 'Turnaj bez místa', 'source_url' => 'https://example-x.cz/1']))['tournament_id'];
    throws(fn () => $admin->setStatus(1, $x, 'published', null), InvalidArgumentException::class);
    throws(fn () => $admin->providerConfig(1, 'apify', '{"api_token":"secret"}'), InvalidArgumentException::class);
    $csv = RadarAdmin::csv([['title' => '=HYPERLINK("http://x")', 'uuid' => 'u']]);
    ok(str_contains($csv, "'=HYPERLINK"), 'CSV injection neutralizovaná');
    ok(count_rows('SELECT COUNT(*) c FROM tournament_audit_logs') >= 1, 'audit');
});

test('údržba: proběhlé turnaje se archivují, upomínky se nezdvojí', function (): void {
    $hub = fresh();
    $id = (int) ingest($hub, facts(['start_date' => gmdate('Y-m-d', time() + 86400)]))['tournament_id'];
    (new Engagement($hub->db, new \App\Social\SocialPeople(db()), $hub->notifier))->attend(9, $id, 'going', 'private');
    $hub->notifier->reminders();
    $hub->notifier->reminders();
    same(1, count_rows("SELECT COUNT(*) c FROM tournament_notifications WHERE user_id = 9 AND type = 'reminder'"));
    $hub->db->query('UPDATE tournaments SET start_date = ? WHERE id = ?', [gmdate('Y-m-d', time() - 10 * 86400), $id]);
    $hub->runner()->run('maintenance', 'manual', 1);
    same('archived', $hub->repo->find($id)['status']);
});

test('Finder: AI je ve výchozím stavu vypnutá a zapíná ji jen nastavení', function (): void {
    $hub = fresh();
    $hub->providers->setEnabled('openai_web_search', true, 1);
    $finder = new \App\Tournaments\Community\Finder($hub);
    $r = $finder->find(5, 'steel turnaj tento víkend', [], true);
    same('rules', $r['interpretation']);
    same(false, $r['web']['ran']);
    same(0, count($GLOBALS['ai_calls']), 'bez zapnutí se GPT nevolá');
    $hub->settings->set('finder_ai_enabled', true, 1);
    $finder->find(5, 'steel turnaj tento víkend', [], true);
    ok(count($GLOBALS['ai_calls']) > 0, 'po zapnutí se GPT volá');
});

test('plakáty: AI čtení je ve výchozím stavu vypnuté, migrace ho vypne i ve stávající DB', function (): void {
    global $root;
    $hub = fresh();
    ok(!$hub->providers->usable('poster_vision'), 'nová instalace');
    $hub->providers->setEnabled('poster_vision', true, 1);
    ok($hub->providers->usable('poster_vision'), 'admin ho umí zapnout');
    $hub->db->pdo()->exec((string) file_get_contents($root . '/database/tournaments/migrations/0002_poster_vision_off.sql'));
    ok(!$hub->providers->usable('poster_vision'), 'stávající instalace');
    ok($hub->providers->enabled('openai_web_search'), 'ostatní provideři beze změny');
});

// ---------------------------------------------------------------- Běh

$filter = $argv[1] ?? '';
$passed = 0;
$failed = 0;
foreach ($tests as $name => $fn) {
    if ($filter !== '' && !str_contains($name, $filter)) {
        continue;
    }
    try {
        $fn();
        $passed++;
        fwrite(STDOUT, "  ✓ {$name}\n");
    } catch (Throwable $e) {
        $failed++;
        fwrite(STDOUT, "  ✗ {$name}\n    " . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n");
    }
}
SafeHttp::fake(null);
fwrite(STDOUT, "\n{$passed} prošlo, {$failed} selhalo\n");
exit($failed > 0 ? 1 : 0);
