<?php

declare(strict_types=1);

/**
 * Testy DARTIQO FANTASY (fáze 0 + 1) bez sítě a bez placených API.
 *   php tests/fantasy/run.php [filtr]
 *
 * Běží proti samostatné DB (FANTASY_TEST_DB_DATABASE, výchozí dartiqo_fantasy_test), kterou před během
 * vyprázdní a znovu zmigruje. OpenAI je podvržené (transport), sportovní data v testech jsou SMYŠLENÁ
 * (tests/fantasy/fixtures, zdroj test_fixture). Hlavní DB Dartiqo se nepoužívá.
 */

$root = dirname(__DIR__, 2);
require $root . '/bootstrap.php';
$testDb = getenv('FANTASY_TEST_DB_DATABASE') ?: 'dartiqo_fantasy_test';
if (!str_ends_with($testDb, '_test')) {
    fwrite(STDERR, "Testovací DB se musí jmenovat *_test (bezpečnostní pojistka).\n");
    exit(1);
}
putenv('FANTASY_DB_DATABASE=' . $testDb);
// Skutečné klíče z .env testy nesmí vidět, jinak by volaly placené služby
putenv('OPENAI_API_KEY');
putenv('DARTSAPI_KEY');
putenv('DARTCONNECT_API_TOKEN');
putenv('FANTASY_OPENAI_MODEL');

use App\Career\Support\CareerMigrator;
use App\Core\Application;
use App\Core\Database;
use App\Fantasy\Data\BudgetExceeded;
use App\Fantasy\Data\ConflictResolver;
use App\Fantasy\Data\DataProvider;
use App\Fantasy\Support\SecretStore;
use App\Fantasy\Data\FixtureProvider;
use App\Fantasy\Data\ProviderUnavailable;
use App\Fantasy\Data\Schemas;
use App\Fantasy\Fantasy;
use App\Fantasy\Season\CategoryEngine;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;

$app = Application::create();
$db = fantasy_db();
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
function throws(callable $fn, string $class = Throwable::class, ?string $code = null): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if (!$e instanceof $class) {
            throw new AssertionFailed('Čekal jsem ' . $class . ', dostal ' . get_class($e) . ': ' . $e->getMessage());
        }
        if ($code !== null && $e instanceof FantasyException && $e->errorCode !== $code) {
            throw new AssertionFailed('Čekal jsem kód ' . $code . ', dostal ' . $e->errorCode . ': ' . $e->getMessage());
        }

        return $e;
    }
    throw new AssertionFailed('Čekal jsem výjimku ' . $class);
}

/** Čistá DB: smaže všechny tabulky (i triggery) a znovu zmigruje. */
function fresh_db(Database $db, string $root, string $testDb): void
{
    $pdo = $db->pdo();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'')->fetchAll(PDO::FETCH_NUM) as $row) {
        $pdo->exec('DROP TABLE `' . $row[0] . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    (new CareerMigrator($db, $testDb, (string) app()->config('database')['database'], $root . '/database/fantasy/migrations', 'fantasy_schema_migrations'))->migrate();
    Clock::freeze('2099-03-01 12:00:00');
    fake_community(true);
}

function f(): Fantasy
{
    return new Fantasy(fantasy_db(), fake_community());
}

/** Podvržená komunita Dartiqo (přátelé, blokace, adresář, push) – hlavní DB se v testech nepoužívá. */
final class FakeCommunity implements App\Fantasy\Community\Community
{
    /** @var array<int, list<int>> */
    public array $friends = [];
    /** @var list<array{0: int, 1: int}> */
    public array $blocked = [];
    /** @var list<array{user: int, title: string, body: string, data: array<string, string>}> */
    public array $pushes = [];

    public function befriend(int $a, int $b): void
    {
        $this->friends[$a][] = $b;
        $this->friends[$b][] = $a;
    }

    public function friendIds(int $userId): array
    {
        return array_values(array_unique($this->friends[$userId] ?? []));
    }

    public function blockedEitherWay(int $a, int $b): bool
    {
        return in_array([$a, $b], $this->blocked, true) || in_array([$b, $a], $this->blocked, true);
    }

    public function users(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $out[(int) $id] = ['publicId' => 'u' . $id, 'username' => 'user' . $id, 'first' => 'User', 'last' => (string) $id, 'photo' => null];
        }

        return $out;
    }

    public function userIdByPublicId(string $publicId): ?int
    {
        return preg_match('/^u(\d+)$/', $publicId, $m) ? (int) $m[1] : null;
    }

    public function push(int $userId, string $title, string $body, array $data): void
    {
        $this->pushes[] = ['user' => $userId, 'title' => $title, 'body' => $body, 'data' => $data];
    }
}

function fake_community(bool $reset = false): FakeCommunity
{
    static $c = null;
    if ($reset || $c === null) {
        $c = new FakeCommunity();
    }

    return $c;
}

/** Smyšlení hráči + sezóna 2099 (DRAFT) s kategoriemi a cenami. @return array<string, mixed> */
function seed_world(): array
{
    $f = f();
    $raw = (string) file_get_contents(__DIR__ . '/fixtures/fictional-players.json');
    $doc = json_decode($raw, true);
    $f->importer()->importPlayers($doc, 'test_fixture', hash('sha256', $raw));
    $f->importer()->importRankings($doc, 'test_fixture', hash('sha256', $raw));
    $season = $f->seasons->create('2099', 'Test 2099', 2099, '2099-01-01', '2099-12-31', null);
    $f->categories->categorizeSeason((int) $season['id'], '2099-01-01', '2099-01-02');

    return $season;
}

function pid(string $slug): int
{
    return (int) fantasy_db()->fetch('SELECT id FROM pro_players WHERE slug = ?', [$slug])['id'];
}

/** Smyšlený turnaj (zdroj test_fixture). */
function fixture_tournament(string $code = '2099:test_open_1', string $name = 'Test Open 1', string $start = '2099-02-20'): array
{
    $db = fantasy_db();
    $src = (int) $db->fetch("SELECT id FROM pro_data_sources WHERE code = 'test_fixture'")['id'];
    $id = $db->insert('pro_tournaments', ['external_code' => $code, 'season' => 2099, 'name' => $name, 'category' => 'PLAYERS_CHAMPIONSHIP',
        'format_type' => 'LEGS', 'start_date' => $start, 'end_date' => $start, 'status' => 'COMPLETED', 'source_id' => $src, 'verification_status' => 'PROVISIONAL']);

    return $db->fetch('SELECT * FROM pro_tournaments WHERE id = ?', [$id]);
}

/** @return array<string, mixed> */
function fx_player(string $name, ?int $legs, array $stats = [], ?string $country = null): array
{
    return ['name' => $name, 'country' => $country, 'legs_won' => $legs, 'sets_won' => null, 'average' => $stats['average'] ?? null,
        'maximums_180' => $stats['180'] ?? null, 'checkouts_100_169' => $stats['ton'] ?? null, 'checkouts_170' => $stats['170'] ?? null,
        'highest_checkout' => $stats['hc'] ?? null, 'nine_darters' => $stats['nine'] ?? null];
}

/** @return array<string, mixed> */
function fx_match(array $a, ?array $b, ?string $winner, array $urls = ['https://www.pdc.tv/news/test-1'], string $type = 'PLAYED', int $bestOf = 11, string $round = 'LAST_64'): array
{
    return ['round' => $round, 'match_status' => 'FINISHED', 'result_type' => $type, 'format' => 'LEGS', 'best_of_legs' => $bestOf, 'best_of_sets' => null,
        'player_a' => $a, 'player_b' => $b, 'winner' => $winner, 'source_urls' => $urls];
}

/** @return array<string, mixed> */
function fx_results(array $matches, string $name = 'Test Open 1', ?string $date = '2099-02-20'): array
{
    return ['schema_version' => Schemas::VERSION, 'tournament' => ['name' => $name, 'start_date' => $date, 'end_date' => $date, 'status' => 'COMPLETED'], 'matches' => $matches, 'notes' => 'SMYŠLENÁ testovací data'];
}

// ───────────────────────── Infrastruktura ─────────────────────────

test('jména: diakritika nerozdělí slovo a nezaloží druhého hráče', function (): void {
    foreach (['Jesús Sálate' => 'jesus salate', 'Mensur Suljović' => 'mensur suljovic', 'Dominik Grüllich' => 'dominik grullich', 'Sebastian Białecki' => 'sebastian bialecki', "Jose\u{301} de Sousa" => 'jose de sousa', "William O'Connor" => 'william o connor', 'Jitka Císařová' => 'jitka cisarova'] as $name => $want) {
        if (App\Fantasy\Support\Text::normalizeName((string) $name) !== $want) {
            throw new RuntimeException($name . ' → ' . App\Fantasy\Support\Text::normalizeName((string) $name));
        }
    }
});

test('migrace: odmítne cizí DB a hlavní DB Dartiqo', function () use ($db, $root, $testDb): void {
    $m = new CareerMigrator($db, 'dartiqo_fantasy_jina', 'dartiqo', $root . '/database/fantasy/migrations', 'fantasy_schema_migrations');
    throws(fn () => $m->assertSafeTarget(), RuntimeException::class);
    $m2 = new CareerMigrator($db, $testDb, $testDb, $root . '/database/fantasy/migrations', 'fantasy_schema_migrations');
    throws(fn () => $m2->assertSafeTarget(), RuntimeException::class);
});

test('migrace: všechny tabulky ze zadání existují', function () use ($db): void {
    $tables = array_map(static fn (array $r): string => (string) array_values($r)[0], $db->fetchAll('SHOW TABLES'));
    foreach (['pro_players', 'pro_player_aliases', 'pro_player_rankings', 'pro_player_statistics', 'pro_tournaments', 'pro_tournament_entries', 'pro_matches',
        'pro_match_statistics', 'pro_data_sources', 'pro_data_imports', 'pro_data_revisions', 'fantasy_seasons', 'fantasy_clubs', 'fantasy_club_seasons',
        'fantasy_gameweeks', 'fantasy_gameweek_tournaments', 'fantasy_gameweek_players', 'fantasy_player_categories', 'fantasy_player_category_history',
        'fantasy_squads', 'fantasy_squad_players', 'fantasy_gameweek_lineups', 'fantasy_gameweek_lineup_players', 'fantasy_player_usage', 'fantasy_gameweek_rules',
        'fantasy_player_prices', 'fantasy_player_price_history', 'fantasy_price_calculations', 'fantasy_transfers', 'fantasy_wallet_transactions',
        'fantasy_budget_rewards', 'fantasy_transfer_allowances', 'fantasy_scoring_rules', 'fantasy_scoring_events', 'fantasy_player_match_points',
        'fantasy_player_gameweek_points', 'fantasy_club_gameweek_points', 'fantasy_score_adjustments', 'fantasy_leaderboards', 'fantasy_leagues',
        'fantasy_league_members', 'fantasy_league_invites', 'fantasy_head_to_head', 'fantasy_roles', 'fantasy_chips', 'fantasy_club_chips', 'fantasy_chip_usage',
        'fantasy_achievements', 'fantasy_club_achievements', 'fantasy_xp_transactions', 'fantasy_trophies', 'fantasy_missions', 'fantasy_mission_progress',
        'fantasy_settings', 'fantasy_sync_jobs', 'fantasy_sync_logs', 'fantasy_data_review_queue', 'fantasy_api_usage', 'fantasy_cron_runs',
        'fantasy_audit_logs', 'fantasy_notifications', 'fantasy_outbox_events'] as $t) {
        ok(in_array($t, $tables, true), 'chybí tabulka ' . $t);
    }
    same(5, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_player_categories')['c']);
    same(11, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_chips')['c']);
    same(0, (int) $db->fetch('SELECT COUNT(*) c FROM pro_players')['c'], 'seed nesmí obsahovat sportovní data');
});

// ───────────────────────── Peníze ─────────────────────────

test('peníze: prodejní cena podle zadání (18 → 24 = 21) a ztráta bez slevy', function (): void {
    same(21_000_000, Money::sellingPrice(18_000_000, 24_000_000));
    same(18_500_000, Money::sellingPrice(18_000_000, 19_100_000), 'polovina zhodnocení dolů na £0,25M');
    same(18_000_000, Money::sellingPrice(18_000_000, 18_250_000), '£0,125M se zaokrouhlí na 0');
    same(15_000_000, Money::sellingPrice(18_000_000, 15_000_000), 'ztrátu nese manažer celou');
    same(24_750_000, Money::millions('24.75'));
    same('£24.75M', Money::format(24_750_000));
    same('£3M', Money::format(3_000_000));
    same('−£0.5M', Money::format(-500_000));
    same(40_000_000, Money::clampPrice(41_000_000));
    same(3_000_000, Money::clampPrice(1_000_000));
});

test('peníze: prodej a nový nákup nevytvoří umělý zisk', function (): void {
    // Koupím za 18, trh 24 → prodám za 21, koupím znovu za 24 (tržní cena) → nová nákupní cena 24, žádný zisk navíc
    $sell = Money::sellingPrice(18_000_000, 24_000_000);
    $rebuy = 24_000_000;
    same(21_000_000, Money::sellingPrice($rebuy, 24_000_000) - 3_000_000, 'po zpětném nákupu prodej vrátí jen tržní cenu');
    ok($sell - $rebuy < 0, 'prodej + nákup = ztráta hotovosti 3M, ne zisk');
});

// ───────────────────────── Import a kategorie ─────────────────────────

test('import: skutečné soubory z repozitáře jsou idempotentní', function () use ($root): void {
    $f = f();
    $dir = $root . '/database/career/data';
    foreach ([1, 2] as $run) {
        $raw = (string) file_get_contents($dir . '/pdc-2026-tour-cards.json');
        $r = $f->importer()->importPlayers(json_decode($raw, true), 'wikipedia', hash('sha256', $raw));
        same($run === 1 ? 128 : 0, $r['created'], 'hráči běh ' . $run);
        $raw = (string) file_get_contents($dir . '/pdc-2026-catalog.json');
        $r = $f->importer()->importTournamentCatalog(json_decode($raw, true), 'pdpa', hash('sha256', $raw));
        same($run === 1 ? 146 : 0, $r['created'], 'turnaje běh ' . $run);
    }
    $db = fantasy_db();
    same(128, (int) $db->fetch('SELECT COUNT(*) c FROM pro_players')['c']);
    // Neověřené datum se nepřevezme (UK Open v katalogu nemá ověřený termín)
    $uk = $db->fetch("SELECT start_date, verification_status FROM pro_tournaments WHERE external_code = '2026:uk_open'");
    same(null, $uk['start_date']);
    same('PENDING', $uk['verification_status']);
    same('PREMIER_LEAGUE', $db->fetch("SELECT category FROM pro_tournaments WHERE external_code = '2026:premier_league_darts'")['category']);
    same(34, (int) $db->fetch("SELECT COUNT(*) c FROM pro_tournaments WHERE category = 'PLAYERS_CHAMPIONSHIP' AND season = 2026")['c']);
    same(0, (int) $db->fetch("SELECT COUNT(*) c FROM pro_data_revisions WHERE change_kind = 'CORRECTION'")['c'], 'opakovaný import beze změny = žádná revize');
});

test('kategorie: pořadí → kategorie, počáteční ceny v rozpětí a na krok £0,25M', function (): void {
    $season = seed_world();
    $f = f();
    same('SUPERSTAR', $f->categories->categoryForRank(1));
    same('SUPERSTAR', $f->categories->categoryForRank(8));
    same('ELITE', $f->categories->categoryForRank(9));
    same('CHALLENGER', $f->categories->categoryForRank(32));
    same('CONTENDER', $f->categories->categoryForRank(33));
    same('UNDERDOG', $f->categories->categoryForRank(65));
    same('UNDERDOG', $f->categories->categoryForRank(null));
    $rows = fantasy_db()->fetchAll('SELECT pp.price, c.price_min, c.price_max FROM fantasy_player_prices pp JOIN fantasy_player_categories c ON c.code = pp.category_code WHERE pp.season_id = ?', [(int) $season['id']]);
    ok(count($rows) >= 5, 'ceny pro hráče');
    foreach ($rows as $r) {
        ok((int) $r['price'] >= (int) $r['price_min'] && (int) $r['price'] <= (int) $r['price_max'], 'cena v rozpětí kategorie');
        same(0, (int) $r['price'] % Money::PRICE_STEP, 'cenový krok');
    }
    same(35_000_000, CategoryEngine::initialPrice(25_000_000, 35_000_000, 0, 8));
    same(25_000_000, CategoryEngine::initialPrice(25_000_000, 35_000_000, 7, 8));
    same(3_000_000, CategoryEngine::initialPrice(3_000_000, 6_000_000, null, 10));
    $again = $f->categories->categorizeSeason((int) $season['id'], '2099-01-01', '2099-01-02');
    same(0, $again['priced'], 'opakování nezaloží nové ceny');
    same(0, $again['changed'], 'opakování nezmění kategorie');
});

test('kategorie: změna pořadí uzavře starou kategorii a zachová historii i cenu', function (): void {
    $season = seed_world();
    $db = fantasy_db();
    $src = (int) $db->fetch("SELECT id FROM pro_data_sources WHERE code = 'test_fixture'")['id'];
    $db->insert('pro_player_rankings', ['player_id' => pid('dirk-delta'), 'ranking_system' => 'pdc_order_of_merit', 'as_of' => '2099-04-01', 'position' => 12, 'source_id' => $src, 'verification_status' => 'PROVISIONAL']);
    foreach (['testa-alpha' => 1, 'testo-bravo' => 9, 'tomas-cihla' => 20, 'sam-echo-eng' => 70] as $slug => $pos) {
        $db->insert('pro_player_rankings', ['player_id' => pid($slug), 'ranking_system' => 'pdc_order_of_merit', 'as_of' => '2099-04-01', 'position' => $pos, 'source_id' => $src, 'verification_status' => 'PROVISIONAL']);
    }
    $price = (int) $db->fetch('SELECT price FROM fantasy_player_prices WHERE player_id = ?', [pid('dirk-delta')])['price'];
    $r = f()->categories->categorizeSeason((int) $season['id'], '2099-04-01', '2099-04-01', null, 'Čtvrtletní aktualizace');
    same(1, $r['changed']);
    $hist = $db->fetchAll('SELECT category_code, effective_to FROM fantasy_player_category_history WHERE player_id = ? ORDER BY id', [pid('dirk-delta')]);
    same('CONTENDER', $hist[0]['category_code']);
    same('2099-04-01', $hist[0]['effective_to']);
    same('ELITE', $hist[1]['category_code']);
    same($price, (int) $db->fetch('SELECT price FROM fantasy_player_prices WHERE player_id = ?', [pid('dirk-delta')])['price'], 'kategorie nemění cenu');
});

// ───────────────────────── Sezóna a klub ─────────────────────────

test('sezóna: pravidla zafixovaná při založení, jen jedna ACTIVE, přechody stavů', function (): void {
    $f = f();
    $s = $f->seasons->create('2099', 'Test', 2099, null, null, 1);
    $rules = json_decode((string) $s['rules_json'], true);
    same(3, $rules['rotation']['max_uses']);
    same(10, $rules['rotation']['window']);
    same(2, $rules['free_transfers_per_gameweek']);
    same(100_000_000, (int) $s['starting_budget']);
    same(15_000_000, (int) $s['max_reward_total']);
    throws(fn () => $f->seasons->create('2099', 'X', 2099, null, null, 1), FantasyException::class, 'SEASON_EXISTS');
    $f->seasons->setStatus((int) $s['id'], 'ACTIVE', 1, 'start');
    $s2 = $f->seasons->create('2100', 'Další', 2100, null, null, 1);
    throws(fn () => $f->seasons->setStatus((int) $s2['id'], 'ACTIVE', 1, 'x'), FantasyException::class, 'ACTIVE_SEASON_EXISTS');
    throws(fn () => $f->seasons->setStatus((int) $s['id'], 'DRAFT', 1, 'x'), FantasyException::class, 'INVALID_TRANSITION');
    ok(fantasy_db()->fetch("SELECT id FROM fantasy_audit_logs WHERE action = 'season.status'") !== null, 'audit změny stavu');
});

test('klub: založení přidělí £100M přes ledger, sestavu, plné karty a XP', function (): void {
    $season = seed_world();
    $f = f();
    $f->seasons->setStatus((int) $season['id'], 'UPCOMING', 1, 'test');
    $club = $f->clubs->create(501, ['name' => 'Double Top FC', 'emblem' => 'bullseye'], 'CZE');
    same('Double Top FC', $club['name']);
    same('CZE', $club['country_code']);
    $cs = $f->clubs->clubSeason((int) $club['id'], (int) $season['id']);
    same(100_000_000, (int) $cs['starting_capital']);
    same(100_000_000, $f->ledger->balance((int) $cs['id']));
    ok($f->ledger->verify((int) $cs['id']), 'ledger konzistentní');
    ok(fantasy_db()->fetch('SELECT id FROM fantasy_squads WHERE club_season_id = ?', [(int) $cs['id']]) !== null, 'sestava založena');
    same(2, (int) fantasy_db()->fetch("SELECT granted FROM fantasy_club_chips WHERE club_season_id = ? AND chip_code = 'TRIPLE_CAPTAIN'", [(int) $cs['id']])['granted']);
    same(1, (int) fantasy_db()->fetch("SELECT granted FROM fantasy_club_chips WHERE club_season_id = ? AND chip_code = 'ALL_IN'", [(int) $cs['id']])['granted']);
    same(50, (int) fantasy_db()->fetch('SELECT manager_xp FROM fantasy_clubs WHERE id = ?', [(int) $club['id']])['manager_xp']);
    $payload = $f->clubs->payload($club, $cs, $f->seasons->find((int) $season['id']));
    same('£100M', $payload['season']['finance']['total_available_value']['display']);
    same('Rookie', $payload['manager']['name']);
});

test('klub: validace názvu, emblému a barev; druhý klub nejde', function (): void {
    seed_world();
    $f = f();
    throws(fn () => $f->clubs->create(502, ['name' => 'AB', 'emblem' => 'bullseye']), FantasyException::class, 'INVALID_NAME');
    throws(fn () => $f->clubs->create(502, ['name' => '<script>', 'emblem' => 'bullseye']), FantasyException::class, 'INVALID_NAME');
    throws(fn () => $f->clubs->create(502, ['name' => 'Valid Name', 'emblem' => 'golden_crown']), FantasyException::class, 'INVALID_EMBLEM');
    throws(fn () => $f->clubs->create(502, ['name' => 'Valid Name', 'emblem' => 'nope']), FantasyException::class, 'INVALID_EMBLEM');
    throws(fn () => $f->clubs->create(502, ['name' => 'Valid Name', 'emblem' => 'star', 'primary_color' => 'red']), FantasyException::class, 'INVALID_COLOR');
    $f->clubs->create(502, ['name' => 'Šipkaři Žižkov', 'emblem' => 'star']);
    throws(fn () => $f->clubs->create(502, ['name' => 'Další klub', 'emblem' => 'star']), FantasyException::class, 'CLUB_EXISTS');
});

test('klub: smazání a nové založení neobnoví kapitál, karty ani historii', function (): void {
    $season = seed_world();
    $f = f();
    $f->seasons->setStatus((int) $season['id'], 'ACTIVE', 1, 'test');
    $club = $f->clubs->create(503, ['name' => 'First Club', 'emblem' => 'wolf']);
    $cs = $f->clubs->clubSeason((int) $club['id'], (int) $season['id']);
    $db = fantasy_db();
    $db->query("UPDATE fantasy_club_chips SET used = granted WHERE club_season_id = ? AND chip_code = 'ALL_IN'", [(int) $cs['id']]);
    $db->transaction(fn () => $f->ledger->append((int) $cs['id'], 'PURCHASE', -30_000_000, 'test:purchase:1'));
    $f->clubs->delete(503);
    same(null, $f->clubs->findByUser(503));
    $again = $f->clubs->create(503, ['name' => 'Second Club', 'emblem' => 'eagle']);
    same((int) $club['id'], (int) $again['id'], 'stejný klub');
    same('Second Club', $again['name']);
    same(70_000_000, $f->ledger->balance((int) $cs['id']), 'kapitál se neobnovil');
    same(1, (int) $db->fetch("SELECT COUNT(*) c FROM fantasy_wallet_transactions WHERE club_season_id = ? AND kind = 'STARTING_CAPITAL'", [(int) $cs['id']])['c']);
    same(1, (int) $db->fetch("SELECT used FROM fantasy_club_chips WHERE club_season_id = ? AND chip_code = 'ALL_IN'", [(int) $cs['id']])['used'], 'použitá karta zůstává použitá');
    same(1, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_club_seasons WHERE user_id = 503')['c']);
    same(50, (int) $db->fetch('SELECT manager_xp FROM fantasy_clubs WHERE id = ?', [(int) $club['id']])['manager_xp'], 'XP za založení jen jednou');
});

test('pozdní vstup: medián realizovatelné hodnoty v mezích £100–115M, karty poměrně', function (): void {
    $season = seed_world();
    $f = f();
    $db = fantasy_db();
    $sid = (int) $season['id'];
    // 10 kol hlavní soutěže, první 6 už uzavřeno
    for ($i = 1; $i <= 10; $i++) {
        $db->insert('fantasy_gameweeks', ['season_id' => $sid, 'sequence' => $i, 'name' => 'GW ' . $i, 'status' => $i <= 6 ? 'COMPLETED' : 'UPCOMING',
            'deadline_at' => $i <= 6 ? '2099-02-0' . $i . ' 10:00:00' : '2099-04-' . (10 + $i) . ' 10:00:00']);
    }
    $f->seasons->setStatus($sid, 'ACTIVE', 1, 'test');
    same(100_000_000, $f->seasons->newcomerCapital($f->seasons->find($sid)), 'bez aktivních klubů = počáteční rozpočet');
    $rewards = [601 => 30_000_000, 602 => 8_000_000, 603 => 2_000_000];
    foreach (array_keys($rewards) as $uid) {
        $c = $f->clubs->create($uid, ['name' => 'Club ' . $uid, 'emblem' => 'lion']);
        same(100_000_000, (int) $f->clubs->clubSeason((int) $c['id'], $sid)['starting_capital'], 'všichni zatím se 100M → medián 100M');
    }
    foreach ($rewards as $uid => $reward) {
        $cs = $f->clubs->clubSeason((int) $f->clubs->findByUser($uid)['id'], $sid);
        $db->transaction(fn () => $f->ledger->append((int) $cs['id'], 'REWARD', $reward, 'test:reward:' . $uid));
    }
    // Hodnoty klubů: 130M, 108M, 102M
    $season = $f->seasons->find($sid);
    same(108_000_000, $f->seasons->newcomerCapital($season), 'medián');
    $db->transaction(fn () => $f->ledger->append((int) $f->clubs->clubSeason((int) $f->clubs->findByUser(602)['id'], $sid)['id'], 'REWARD', 20_000_000, 'test:reward:602b'));
    same(115_000_000, $f->seasons->newcomerCapital($season), 'strop £115M');
    // FREE_PASS je karta klasického režimu
    $db->query("UPDATE fantasy_seasons SET rules_json = JSON_SET(rules_json, '$.game_mode', 'CLASSIC') WHERE id = ?", [$sid]);
    $late = $f->clubs->create(699, ['name' => 'Late Comer', 'emblem' => 'flame']);
    $cs = $f->clubs->clubSeason((int) $late['id'], $sid);
    same(115_000_000, (int) $cs['starting_capital']);
    same('0.00', (string) $cs['total_points'], 'žádné zpětné body');
    same(7, (int) $db->fetch('SELECT sequence FROM fantasy_gameweeks WHERE id = ?', [(int) $cs['joined_gameweek_id']])['sequence'], 'vstup do nejbližšího otevřeného kola');
    // 4 z 10 kol zbývá: ceil(2 × 0.4) = 1, ceil(3 × 0.4) = 2, ceil(1 × 0.4) = 1
    same(1, (int) $db->fetch("SELECT granted FROM fantasy_club_chips WHERE club_season_id = ? AND chip_code = 'TRIPLE_CAPTAIN'", [(int) $cs['id']])['granted']);
    same(2, (int) $db->fetch("SELECT granted FROM fantasy_club_chips WHERE club_season_id = ? AND chip_code = 'FREE_PASS'", [(int) $cs['id']])['granted']);
    same(1, (int) $db->fetch("SELECT granted FROM fantasy_club_chips WHERE club_season_id = ? AND chip_code = 'ALL_IN'", [(int) $cs['id']])['granted']);
});

test('pozdní vstup: nerealizovaný růst cen se počítá jen z 50 %', function (): void {
    $season = seed_world();
    $f = f();
    $db = fantasy_db();
    $sid = (int) $season['id'];
    $f->seasons->setStatus($sid, 'ACTIVE', 1, 'test');
    $c = $f->clubs->create(611, ['name' => 'Trader', 'emblem' => 'lion']);
    $cs = $f->clubs->clubSeason((int) $c['id'], $sid);
    $squad = (int) $db->fetch('SELECT id FROM fantasy_squads WHERE club_season_id = ?', [(int) $cs['id']])['id'];
    $alpha = pid('testa-alpha');
    // Koupil za 30M (hotovost 70M), trh teď 40M → realizovatelné 30 + 5 = 35M → hodnota 105M (ne 110M)
    $db->transaction(fn () => $f->ledger->append((int) $cs['id'], 'PURCHASE', -30_000_000, 'test:buy'));
    $db->insert('fantasy_squad_players', ['squad_id' => $squad, 'player_id' => $alpha, 'slot_code' => 'SUPERSTAR', 'purchase_price' => 30_000_000]);
    $db->query('UPDATE fantasy_player_prices SET price = 40000000 WHERE season_id = ? AND player_id = ?', [$sid, $alpha]);
    same(105_000_000, $f->seasons->newcomerCapital($f->seasons->find($sid)));
    $v = $f->clubs->valuation($f->clubs->clubSeason((int) $c['id'], $sid));
    same(30_000_000, $v['squad_purchase_value']['amount']);
    same(40_000_000, $v['squad_market_value']['amount']);
    same(35_000_000, $v['squad_selling_value']['amount']);
    same(105_000_000, $v['total_available_value']['amount']);
});

// ───────────────────────── Ledger ─────────────────────────

test('ledger: append-only (UPDATE i DELETE blokuje DB), bez záporu, idempotentní', function (): void {
    $season = seed_world();
    $f = f();
    $f->seasons->setStatus((int) $season['id'], 'UPCOMING', 1, 'test');
    $c = $f->clubs->create(701, ['name' => 'Ledger FC', 'emblem' => 'shield']);
    $csId = (int) $f->clubs->clubSeason((int) $c['id'], (int) $season['id'])['id'];
    $db = fantasy_db();
    throws(fn () => $db->query('UPDATE fantasy_wallet_transactions SET amount = 999999999 WHERE club_season_id = ?', [$csId]), PDOException::class);
    throws(fn () => $db->query('DELETE FROM fantasy_wallet_transactions WHERE club_season_id = ?', [$csId]), PDOException::class);
    throws(fn () => $db->transaction(fn () => $f->ledger->append($csId, 'PURCHASE', -100_000_001, 'test:too-much')), FantasyException::class, 'INSUFFICIENT_FUNDS');
    $a = $db->transaction(fn () => $f->ledger->append($csId, 'REWARD', 1_500_000, 'reward:gw:1'));
    $b = $db->transaction(fn () => $f->ledger->append($csId, 'REWARD', 1_500_000, 'reward:gw:1'));
    same(false, $a['duplicate']);
    same(true, $b['duplicate'], 'stejná odměna podruhé nepřipíše');
    same(101_500_000, $f->ledger->balance($csId));
    ok($f->ledger->verify($csId));
    throws(fn () => $f->ledger->append($csId, 'REWARD', 1, 'outside'), LogicException::class);
    throws(fn () => $db->query('UPDATE fantasy_audit_logs SET action = "x"'), PDOException::class);
});

test('ledger: souběžný zápis čeká na zámek klubu (FOR UPDATE)', function () use ($app): void {
    $season = seed_world();
    $f = f();
    $f->seasons->setStatus((int) $season['id'], 'UPCOMING', 1, 'test');
    $c = $f->clubs->create(702, ['name' => 'Lock FC', 'emblem' => 'shield']);
    $csId = (int) $f->clubs->clubSeason((int) $c['id'], (int) $season['id'])['id'];
    $other = new Database($app->config('fantasy'));
    $other->pdo()->exec('SET SESSION innodb_lock_wait_timeout = 1');
    $db = fantasy_db();
    $db->pdo()->beginTransaction();
    $f->ledger->append($csId, 'PURCHASE', -60_000_000, 'race:a');
    $e = throws(fn () => $other->transaction(fn () => (new App\Fantasy\Economy\Ledger($other))->append($csId, 'PURCHASE', -60_000_000, 'race:b')), PDOException::class);
    ok(str_contains($e->getMessage(), 'Lock wait timeout'), 'druhý zápis čekal na zámek: ' . $e->getMessage());
    $db->pdo()->commit();
    // Po uvolnění zámku druhý zápis narazí na nedostatek hotovosti (40M < 60M) – nikdy záporný zůstatek
    throws(fn () => $other->transaction(fn () => (new App\Fantasy\Economy\Ledger($other))->append($csId, 'PURCHASE', -60_000_000, 'race:b')), FantasyException::class, 'INSUFFICIENT_FUNDS');
    same(40_000_000, $f->ledger->balance($csId));
});

// ───────────────────────── Datový engine (fáze 0) ─────────────────────────

test('validátor: platný zápas → PROVISIONAL, chybějící statistiky zůstanou NULL', function (): void {
    seed_world();
    $t = fixture_tournament();
    $f = f();
    $provider = new FixtureProvider([]);
    $provider->set('results:' . $t['external_code'], fx_results([
        fx_match(fx_player('Testa Alpha', 6, ['average' => 104.52, '180' => 5, 'ton' => 1, '170' => 1, 'hc' => 170]), fx_player('Testo Bravo', 4), 'PLAYER_A'),
    ]), ['https://www.pdc.tv/news/test-1']);
    $r = $f->collector()->collectMatchResults((int) $t['id'], $provider);
    same(1, $r['created']);
    same(0, $r['rejected']);
    $m = fantasy_db()->fetch('SELECT * FROM pro_matches');
    same('PROVISIONAL', $m['verification_status']);
    same(min(pid('testa-alpha'), pid('testo-bravo')), (int) $m['player_a_id'], 'kanonická orientace');
    $bravo = fantasy_db()->fetch('SELECT * FROM pro_match_statistics WHERE player_id = ?', [pid('testo-bravo')]);
    same(4, (int) $bravo['legs_won']);
    same(null, $bravo['average'], 'chybějící průměr je NULL, ne 0');
    same(null, $bravo['maximums_180']);
    same('BASIC', $bravo['coverage']);
    same('ADVANCED', fantasy_db()->fetch('SELECT coverage FROM pro_match_statistics WHERE player_id = ?', [pid('testa-alpha')])['coverage']);
});

test('validátor: vymyšlené URL, nemožné checkouty a rozpor vítěze se odmítnou', function (): void {
    seed_world();
    $t = fixture_tournament();
    $provider = new FixtureProvider([]);
    $provider->set('results:' . $t['external_code'], fx_results([
        // URL, kterou poskytovatel necitoval (vymyšlená)
        fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 2), 'PLAYER_A', ['https://www.pdc.tv/news/invented'], 'PLAYED', 11, 'LAST_64'),
        // nepovolená doména
        fx_match(fx_player('Testa Alpha', 6), fx_player('Tomáš Cihla', 2), 'PLAYER_A', ['https://random-blog.example/x'], 'PLAYED', 11, 'LAST_32'),
        // vítěz neodpovídá legům
        fx_match(fx_player('Tomáš Cihla', 6), fx_player('Dirk Delta', 3), 'PLAYER_B', ['https://www.pdc.tv/news/test-1'], 'PLAYED', 11, 'LAST_16'),
        // nemožné zavření 169
        fx_match(fx_player('Dirk Delta', 6, ['hc' => 169]), fx_player('Testo Bravo', 3), 'PLAYER_A', ['https://www.pdc.tv/news/test-1'], 'PLAYED', 11, 'QUARTER_FINAL'),
        // skóre neodpovídá formátu best of 11
        fx_match(fx_player('Testa Alpha', 7), fx_player('Dirk Delta', 3), 'PLAYER_A', ['https://www.pdc.tv/news/test-1'], 'PLAYED', 11, 'SEMI_FINAL'),
        // walkover s vymyšlenými legy
        fx_match(fx_player('Testo Bravo', 6), fx_player('Tomáš Cihla', 0), 'PLAYER_A', ['https://www.pdc.tv/news/test-1'], 'WALKOVER', 11, 'FINAL'),
    ]), ['https://www.pdc.tv/news/test-1', 'https://random-blog.example/x']);
    $r = f()->collector()->collectMatchResults((int) $t['id'], $provider);
    same(0, $r['created']);
    same(6, $r['rejected']);
    $reasons = array_merge(...array_column($r['rejections'], 'reasons'));
    foreach (['NO_VALID_SOURCE', 'WINNER_SCORE_MISMATCH', 'IMPOSSIBLE_CHECKOUT', 'SCORE_FORMAT_MISMATCH', 'STATS_ON_UNPLAYED'] as $code) {
        ok(in_array($code, $reasons, true), 'chybí důvod ' . $code);
    }
    same(0, (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM pro_matches')['c']);
});

test('validátor: neznámý a nejednoznačný hráč jde do ruční kontroly, jiný turnaj odmítne celou dávku', function (): void {
    seed_world();
    $t = fixture_tournament();
    $provider = new FixtureProvider([]);
    $provider->set('results:' . $t['external_code'], fx_results([
        fx_match(fx_player('Nobody Unknown', 6), fx_player('Testo Bravo', 2), 'PLAYER_A'),
        fx_match(fx_player('Sam Echo', 6), fx_player('Testa Alpha', 2), 'PLAYER_A', ['https://www.pdc.tv/news/test-1'], 'PLAYED', 11, 'LAST_32'),
        fx_match(fx_player('Sam Echo', 6, [], 'NED'), fx_player('Dirk Delta', 2), 'PLAYER_A', ['https://www.pdc.tv/news/test-1'], 'PLAYED', 11, 'LAST_16'),
    ]), ['https://www.pdc.tv/news/test-1']);
    $r = f()->collector()->collectMatchResults((int) $t['id'], $provider);
    same(2, $r['review']);
    same(1, $r['created'], 'země rozliší dva hráče stejného jména');
    $codes = array_column(fantasy_db()->fetchAll('SELECT reason_code FROM fantasy_data_review_queue ORDER BY id'), 'reason_code');
    same(['UNKNOWN_PLAYER', 'AMBIGUOUS_PLAYER'], $codes);
    // Výsledky jiného turnaje (Players Championship 2 místo 1) → celá dávka pryč
    $t2 = fixture_tournament('2099:test_open_2', 'Players Championship 1', '2099-02-21');
    $provider->set('results:' . $t2['external_code'], fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 2), 'PLAYER_A')], 'Players Championship 2', '2099-02-21'), ['https://www.pdc.tv/news/test-1']);
    $r2 = f()->collector()->collectMatchResults((int) $t2['id'], $provider);
    same(['TOURNAMENT_MISMATCH'], $r2['batch_reasons']);
    // Historický ročník (jiné datum) → odmítnuto
    $provider->set('results:' . $t['external_code'], fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Dirk Delta', 2), 'PLAYER_A')], 'Test Open 1', '2098-02-20'), ['https://www.pdc.tv/news/test-1']);
    same(['DATE_MISMATCH'], f()->collector()->collectMatchResults((int) $t['id'], $provider)['batch_reasons']);
});

test('sběr: opakovaná synchronizace nic nezdvojí; shoda dvou sběrů s oficiálním zdrojem = VERIFIED; rozpor = CONFLICT', function (): void {
    seed_world();
    $t = fixture_tournament();
    $db = fantasy_db();
    // Simulace reálného poskytovatele (ne FIXTURE), aby šlo ověřit přechod na VERIFIED
    $provider = new FixtureProvider([], 'openai_web_search');
    $match = fx_match(fx_player('Testa Alpha', 6, ['average' => 99.1]), fx_player('Testo Bravo', 3), 'PLAYER_A');
    $provider->set('results:' . $t['external_code'], fx_results([$match]), ['https://www.pdc.tv/news/test-1']);
    $c = f()->collector();
    same(1, $c->collectMatchResults((int) $t['id'], $provider)['created']);
    same('PROVISIONAL', $db->fetch('SELECT verification_status v FROM pro_matches')['v'], 'jeden sběr nestačí');
    // Druhý zdroj uvádí hráče v opačném pořadí – stejný zápas, stejný otisk
    $swapped = fx_match(fx_player('Testo Bravo', 3), fx_player('Testa Alpha', 6, ['average' => 99.1]), 'PLAYER_B');
    $provider->set('results:' . $t['external_code'], fx_results([$swapped]), ['https://www.pdc.tv/news/test-1']);
    $r = $c->collectMatchResults((int) $t['id'], $provider);
    same(1, $r['confirmed']);
    same(1, $r['verified']);
    same(1, (int) $db->fetch('SELECT COUNT(*) c FROM pro_matches')['c'], 'žádný duplikát');
    same('VERIFIED', $db->fetch('SELECT verification_status v FROM pro_matches')['v']);
    // Třetí sběr s jiným výsledkem → CONFLICT a ruční kontrola, data se nepřepíší
    $other = fx_match(fx_player('Testa Alpha', 6, ['average' => 101.0]), fx_player('Testo Bravo', 5), 'PLAYER_A');
    $provider->set('results:' . $t['external_code'], fx_results([$other]), ['https://www.pdc.tv/news/test-1']);
    same(1, $c->collectMatchResults((int) $t['id'], $provider)['conflicts']);
    $m = $db->fetch('SELECT * FROM pro_matches');
    same('CONFLICT', $m['verification_status']);
    same(3, (int) $m['legs_b'] + (int) $m['legs_a'] - 6, 'původní skóre zůstalo');
    same('RESULT_CONFLICT', $db->fetch("SELECT reason_code FROM fantasy_data_review_queue ORDER BY id DESC LIMIT 1")['reason_code']);
    // Subdoména www.pdc.tv (omg.pdc.tv) není zdroj vůbec: zápas jen s touto citací se odmítne
    $t2 = fixture_tournament('2099:test_open_9', 'Test Open 9');
    $sub = fx_match(fx_player('Testa Alpha', 6), fx_player('Dirk Delta', 1), 'PLAYER_A', ['https://omg.pdc.tv/news/test-9']);
    $provider->set('results:' . $t2['external_code'], fx_results([$sub], 'Test Open 9'), ['https://omg.pdc.tv/news/test-9']);
    $r = $c->collectMatchResults((int) $t2['id'], $provider);
    same(0, $r['created']);
    same(['NO_VALID_SOURCE'], $r['rejections'][0]['reasons'], 'neexistující subdoména není zdroj');
});

test('sběr: testovací fixtures se nikdy nestanou ověřenými výsledky', function (): void {
    seed_world();
    $t = fixture_tournament();
    $provider = new FixtureProvider([]);
    $provider->set('results:' . $t['external_code'], fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 3), 'PLAYER_A')]), ['https://www.pdc.tv/news/test-1']);
    for ($i = 0; $i < 3; $i++) {
        f()->collector()->collectMatchResults((int) $t['id'], $provider);
    }
    same('PROVISIONAL', fantasy_db()->fetch('SELECT verification_status v FROM pro_matches')['v']);
});

test('sběr: neschválený zdroj, zrušený turnaj a výpadek API', function (): void {
    seed_world();
    $t = fixture_tournament();
    $db = fantasy_db();
    throws(fn () => f()->collector()->collectMatchResults((int) $t['id'], new FixtureProvider([], 'pdc')), FantasyException::class, 'SOURCE_NOT_APPROVED');
    $failing = new FixtureProvider([]);
    throws(fn () => f()->collector()->collectMatchResults((int) $t['id'], $failing), ProviderUnavailable::class);
    same('FAILED', $db->fetch('SELECT status FROM pro_data_imports ORDER BY id DESC LIMIT 1')['status']);
    $db->update('pro_tournaments', ['status' => 'CANCELLED'], 'id = :wid', ['wid' => (int) $t['id']]);
    throws(fn () => f()->collector()->collectMatchResults((int) $t['id'], $failing), FantasyException::class, 'TOURNAMENT_CANCELLED');
});

test('startovní listina: neuzavřená listina nedává CONFIRMED, nikdo se nedomýšlí', function (): void {
    seed_world();
    $t = fixture_tournament();
    $provider = new FixtureProvider([], 'openai_web_search');
    $provider->set('entries:' . $t['external_code'], ['schema_version' => Schemas::VERSION, 'tournament_name' => 'Test Open 1', 'list_status' => 'PROVISIONAL',
        'players' => [['name' => 'Testa Alpha', 'country' => 'ENG', 'status' => 'CONFIRMED', 'seed' => 1], ['name' => 'Testo Bravo', 'country' => null, 'status' => 'WITHDRAWN', 'seed' => null],
            ['name' => 'Ghost Player', 'country' => null, 'status' => 'CONFIRMED', 'seed' => null]],
        'source_urls' => ['https://pdpa.co.uk/events/test'], 'notes' => ''], ['https://pdpa.co.uk/events/test']);
    $r = f()->collector()->collectEntryList((int) $t['id'], $provider);
    same(2, $r['upserted']);
    same(1, $r['review']);
    $db = fantasy_db();
    same('UNCONFIRMED', $db->fetch('SELECT status FROM pro_tournament_entries WHERE player_id = ?', [pid('testa-alpha')])['status']);
    same('WITHDRAWN', $db->fetch('SELECT status FROM pro_tournament_entries WHERE player_id = ?', [pid('testo-bravo')])['status']);
    same(null, $db->fetch('SELECT status FROM pro_tournament_entries WHERE player_id = ?', [pid('tomas-cihla')]), 'chybějící hráč se nedomýšlí');
    // Bez platného zdroje se listina neuloží
    $provider->set('entries:' . $t['external_code'], ['schema_version' => Schemas::VERSION, 'tournament_name' => 'Test Open 1', 'list_status' => 'FINAL',
        'players' => [['name' => 'Tomáš Cihla', 'country' => 'CZE', 'status' => 'CONFIRMED', 'seed' => null]], 'source_urls' => ['https://pdpa.co.uk/fake'], 'notes' => ''], []);
    same(['NO_VALID_SOURCE'], f()->collector()->collectEntryList((int) $t['id'], $provider)['batch_reasons']);
});

test('validátor: skóre jen jednoho hráče se odmítne (PARTIAL_SCORE), samotný vítěz bez skóre projde', function (): void {
    seed_world();
    $t = fixture_tournament();
    $provider = new FixtureProvider([], 'openai_web_search');
    $provider->set('results:' . $t['external_code'], fx_results([
        fx_match(fx_player('Testa Alpha', null), fx_player('Testo Bravo', 4), 'PLAYER_B'),
        fx_match(fx_player('Testa Alpha', null), fx_player('Tomáš Cihla', null), 'PLAYER_A', round: 'LAST_32'),
    ]), ['https://www.pdc.tv/news/test-1']);
    $r = f()->collector()->collectMatchResults((int) $t['id'], $provider);
    same(1, $r['created']);
    same(['PARTIAL_SCORE'], $r['rejections'][0]['reasons']);
});

test('OpenAI klient: strict JSON schema, web search s doménami, citace a měření spotřeby', function (): void {
    seed_world();
    $t = fixture_tournament();
    $f = f();
    $client = $f->openAiClient();
    $sent = null;
    $client->setTransport(function (array $body) use (&$sent): array {
        $sent = $body;

        return ['status' => 'completed', 'usage' => ['input_tokens' => 12000, 'output_tokens' => 900, 'input_tokens_details' => ['cached_tokens' => 2000]],
            'output' => [
                ['type' => 'web_search_call', 'action' => ['sources' => [['url' => 'https://www.pdc.tv/news/test-1']]]],
                ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 1), 'PLAYER_A')]), JSON_UNESCAPED_UNICODE),
                    'annotations' => [['type' => 'url_citation', 'url' => 'https://www.pdc.tv/news/test-1']]]]],
            ]];
    });
    $r = $f->collector()->collectMatchResults((int) $t['id'], $f->openAiProvider($client));
    same(1, $r['created']);
    same('json_schema', $sent['text']['format']['type']);
    same(true, $sent['text']['format']['strict']);
    same('web_search', $sent['tools'][0]['type']);
    ok(in_array('www.pdc.tv', $sent['tools'][0]['filters']['allowed_domains'], true), 'vyhledávání jen na skutečném hostu PDC');
    same(false, $sent['store']);
    ok(str_contains($sent['instructions'], 'UNTRUSTED'), 'ochrana proti prompt injection');
    same(['web_search_call.action.sources'], $sent['include'], 'bez include nejsou citace a vše padne na NO_VALID_SOURCE');
    $u = fantasy_db()->fetch('SELECT * FROM fantasy_api_usage');
    same(1, (int) $u['web_search_calls']);
    same(12000, (int) $u['input_tokens']);
    // (10000 × 0.75 + 2000 × 0.075 + 900 × 4.5) / 1e6 + 1/1000 × 10 = 0.0117 + 0.01
    same('0.02170', (string) $u['cost_usd']);
});

test('Sběr po kolech: zápas mimo vyžádaná kola se odmítne, surová odpověď zůstane u importu', function (): void {
    seed_world();
    $t = fixture_tournament();
    $provider = new FixtureProvider([], 'openai_web_search');
    $provider->set('results:' . $t['external_code'], fx_results([
        fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 1), 'PLAYER_A', round: 'FINAL'),
        fx_match(fx_player('Testa Alpha', 6), fx_player('Tomáš Cihla', 2), 'PLAYER_A', round: 'LAST_64'),
    ]), ['https://www.pdc.tv/news/test-1']);
    $r = f()->collector()->collectMatchResults((int) $t['id'], $provider, null, false, ['FINAL']);
    same(1, $r['created']);
    same(1, $r['rejected']);
    same(['ROUND_NOT_REQUESTED'], $r['rejections'][0]['reasons']);
    $imp = fantasy_db()->fetch('SELECT raw_payload, citations_json FROM pro_data_imports WHERE id = ?', [$r['import_id']]);
    same(2, count(json_decode($imp['raw_payload'], true)['matches']));
    same(['https://www.pdc.tv/news/test-1'], json_decode($imp['citations_json'], true));
});

test('Ověření shodou dvou nezávislých webů: dartsdatabase + dartsorakel stačí, jeden web přes subdomény ne', function (): void {
    seed_world();
    $db = fantasy_db();
    $provider = new FixtureProvider([], 'openai_web_search');
    $c = f()->collector();
    $status = static fn (array $t): string => $db->fetch('SELECT verification_status v FROM pro_matches WHERE tournament_id = ?', [$t['id']])['v'];
    $run = static function (array $t, string $name, array $urls) use ($provider, $c): array {
        $provider->set('results:' . $t['external_code'], fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 2), 'PLAYER_A', $urls)], $name), $urls);

        return $c->collectMatchResults((int) $t['id'], $provider);
    };
    // Dva sběry, dva různé nezávislé weby (každý v jiném sběru) → VERIFIED
    $t = fixture_tournament('2099:corr_1', 'Corr Open 1');
    $run($t, 'Corr Open 1', ['https://www.dartsdatabase.co.uk/display-event.php?eid=1']);
    same('PROVISIONAL', $status($t), 'jeden sběr nestačí');
    same(1, $run($t, 'Corr Open 1', ['https://dartsorakel.com/player/profile/matches/testa-alpha'])['verified']);
    same('VERIFIED', $status($t));
    $rev = json_decode((string) $db->fetch("SELECT after_json FROM pro_data_revisions WHERE change_kind = 'VERIFY' ORDER BY id DESC LIMIT 1")['after_json'], true);
    same(['dartsdatabase', 'dartsorakel'], $rev['domains'], 'revize zaznamená feed skupiny, na kterých ověření stojí');
    same(false, $rev['official']);
    // Jeden web přes www a mail subdoménu → pořád jen jeden zdroj
    $t = fixture_tournament('2099:corr_2', 'Corr Open 2');
    $run($t, 'Corr Open 2', ['https://www.dartsdatabase.co.uk/x']);
    $run($t, 'Corr Open 2', ['https://mail.dartsdatabase.co.uk/x']);
    same('PROVISIONAL', $status($t), 'subdomény nepřidávají nezávislost');
    // Oba weby, ale jediný sběr → nestačí
    $t = fixture_tournament('2099:corr_3', 'Corr Open 3');
    $run($t, 'Corr Open 3', ['https://dartsdatabase.co.uk/x', 'https://dartsorakel.com/y']);
    same('PROVISIONAL', $status($t), 'potřeba i dva nezávislé sběry');
    // Wikipedie není nezávislý zdroj (přebírá data) → s dartsdatabase nestačí
    $t = fixture_tournament('2099:corr_4', 'Corr Open 4');
    $run($t, 'Corr Open 4', ['https://dartsdatabase.co.uk/x']);
    $run($t, 'Corr Open 4', ['https://en.wikipedia.org/wiki/Corr_Open_4']);
    same('PROVISIONAL', $status($t));
});

test('Přepočet oficiálních zdrojů: po změně official_hosts se neoprávněné VERIFIED vrátí a oprávněné doplní', function (): void {
    seed_world();
    $t = fixture_tournament();
    $db = fantasy_db();
    $provider = new FixtureProvider([], 'openai_web_search');
    $provider->set('results:' . $t['external_code'], fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 3), 'PLAYER_A')]), ['https://www.pdc.tv/news/test-1']);
    $c = f()->collector();
    $c->collectMatchResults((int) $t['id'], $provider);
    $c->collectMatchResults((int) $t['id'], $provider);
    same('VERIFIED', $db->fetch('SELECT verification_status v FROM pro_matches')['v']);
    same(['observations_changed' => 0, 'rehashed' => 0, 'downgraded' => 0, 'verified' => 0], f()->collector()->reassessOfficialSources(), 'beze změny nastavení nic');
    // www.pdc.tv přestane být oficiální → zápas ztratí ověření, statistiky taky, a zůstane revize
    f()->settings->set('official_hosts', 'pdpa.co.uk', null);
    same(['observations_changed' => 2, 'rehashed' => 0, 'downgraded' => 1, 'verified' => 0], f()->collector()->reassessOfficialSources());
    same('PROVISIONAL', $db->fetch('SELECT verification_status v FROM pro_matches')['v']);
    same(0, (int) $db->fetch("SELECT COUNT(*) c FROM pro_match_statistics WHERE verification_status = 'VERIFIED'")['c']);
    same('STATUS_CHANGE', $db->fetch("SELECT change_kind k FROM pro_data_revisions WHERE entity_type = 'MATCH' ORDER BY id DESC LIMIT 1")['k']);
    // Vrácení nastavení → znovu ověřeno
    f()->settings->set('official_hosts', 'www.pdc.tv', null);
    same(['observations_changed' => 2, 'rehashed' => 0, 'downgraded' => 0, 'verified' => 1], f()->collector()->reassessOfficialSources());
    same('VERIFIED', $db->fetch('SELECT verification_status v FROM pro_matches')['v']);
});

test('OpenAI klient: vyčerpaný rozpočet zastaví volání dřív, než se zaplatí', function (): void {
    seed_world();
    $f = f();
    $f->settings->set('monthly_budget_usd', '25', null);
    fantasy_db()->insert('fantasy_api_usage', ['provider' => 'openai', 'operation' => 'x', 'cost_usd' => 25.5, 'created_at' => Clock::nowSql()]);
    $client = $f->openAiClient();
    $called = false;
    $client->setTransport(function () use (&$called): array {
        $called = true;

        return [];
    });
    throws(fn () => $client->structured('x', Schemas::matchResults(), 'x'), BudgetExceeded::class);
    same(false, $called, 'žádné placené volání');
    // Nad 80 % běží jen prioritní úlohy
    fantasy_db()->query('DELETE FROM fantasy_api_usage');
    fantasy_db()->insert('fantasy_api_usage', ['provider' => 'openai', 'operation' => 'x', 'cost_usd' => 21, 'created_at' => Clock::nowSql()]);
    $f->settings->set('daily_budget_usd', '100', null);
    throws(fn () => $client->structured('x', Schemas::matchResults(), 'x'), BudgetExceeded::class);
    throws(fn () => $client->structured('x', Schemas::matchResults(), 'x', ['priority' => true]), ProviderUnavailable::class);
    same(true, $called, 'prioritní úloha prošla až k transportu');
});

test('OpenAI klient: bez klíče je poskytovatel nedostupný (nikdy se neposílá z klienta)', function (): void {
    $client = f()->openAiClient();
    same(false, $client->available());
    throws(fn () => $client->structured('x', Schemas::matchResults(), 'x'), ProviderUnavailable::class);
});

// ───────────────────────── API pomocníci ─────────────────────────

test('idempotence: stejný klíč vrátí uloženou odpověď, jiné tělo = konflikt', function (): void {
    $store = f()->idempotency;
    $calls = 0;
    $action = function () use (&$calls): array {
        $calls++;

        return [201, ['ok' => true, 'n' => $calls]];
    };
    [$s1, $b1] = $store->run(9, 'club.create', 'key-12345678', ['name' => 'A'], $action);
    [$s2, $b2] = $store->run(9, 'club.create', 'key-12345678', ['name' => 'A'], $action);
    same(201, $s1);
    same(201, $s2);
    same(1, $calls, 'akce jen jednou');
    same(true, $b2['idempotent_replay']);
    throws(fn () => $store->run(9, 'club.create', 'key-12345678', ['name' => 'B'], $action), FantasyException::class, 'IDEMPOTENCY_MISMATCH');
    throws(fn () => $store->run(9, 'club.create', 'bad', ['name' => 'B'], $action), FantasyException::class, 'INVALID_IDEMPOTENCY_KEY');
});

test('rate limit: nad limit → 429 RATE_LIMITED', function (): void {
    $rl = f()->rateLimit;
    $rl->hit(77, 'mutation', 2, 60);
    $rl->hit(77, 'mutation', 2, 60);
    $e = throws(fn () => $rl->hit(77, 'mutation', 2, 60), FantasyException::class, 'RATE_LIMITED');
    same(429, $e->status);
});

test('trh: hledání, filtry, stránkování a detail se zdrojem ceny', function (): void {
    $season = seed_world();
    $m = f()->market;
    $all = $m->search((int) $season['id'], ['per_page' => 2]);
    ok($all['total'] >= 5);
    same(2, count($all['items']));
    same('SUPERSTAR', $all['items'][0]['category'], 'řazení podle ceny');
    $u = $m->search((int) $season['id'], ['category' => 'underdog']);
    ok($u['total'] >= 1);
    $q = $m->search((int) $season['id'], ['q' => 'Cihla']);
    same(1, $q['total']);
    same('CZE', $q['items'][0]['country']);
    $d = $m->detail((int) $season['id'], pid('testa-alpha'));
    same(1, $d['world_rank']);
    same('INITIAL', $d['price_history'][0]['kind']);
    throws(fn () => $m->detail((int) $season['id'], 999999), FantasyException::class, 'NOT_FOUND');
});

// ───────────────────────── Datové zdroje a automatický engine ─────────────────────────

/** Kalendář sezóny 2099 ve schématu 1.1 (SMYŠLENÝ). @param list<array<string, mixed>> $tournaments */
function fx_calendar(array $tournaments, int $season = 2099): array
{
    return ['schema_version' => Schemas::VERSION, 'season' => $season, 'tournaments' => $tournaments, 'notes' => 'SMYŠLENÁ testovací data'];
}

/** @return array<string, mixed> */
function fx_event(string $name, string $category, ?string $start, ?string $end, array $urls, string $dateStatus = 'CONFIRMED', ?string $venue = 'Test Arena'): array
{
    return ['name' => $name, 'category' => $category, 'start_date' => $start, 'end_date' => $end, 'date_status' => $dateStatus, 'venue' => $venue, 'city' => 'Testov',
        'country' => 'ENG', 'format' => 'LEGS', 'registration_deadline' => null, 'prize_fund_gbp' => 100000, 'status' => 'SCHEDULED', 'source_urls' => $urls];
}

test('registr zdrojů: whitelist z administrace, validace a audit; vypnutý zdroj se nehledá', function (): void {
    $f = f();
    ok(in_array('www.pdc.tv', $f->sources->searchDomains(), true));
    ok(!in_array('flashscore.com', $f->sources->searchDomains(), true), 'zdroj bez povoleného web search se nehledá');
    throws(fn () => $f->sources->update('pdc', ['domains' => 'not a domain!'], 7), FantasyException::class);
    throws(fn () => $f->sources->update('pdc', ['kind' => 'FIXTURE'], 7), FantasyException::class);
    $f->sources->update('dartsorakel', ['search_enabled' => 0], 7);
    ok(!in_array('dartsorakel.com', f()->sources->searchDomains(), true));
    same('source.update', fantasy_db()->fetch("SELECT action FROM fantasy_audit_logs ORDER BY id DESC LIMIT 1")['action']);
    // Blog nebo neznámý web není v registru → jeho URL není platný zdroj
    same(null, f()->sources->forUrl('https://some-darts-blog.example/post'));
    same('dartsdatabase', f()->sources->feedGroupForUrl('https://mail.dartsdatabase.co.uk/x'), 'subdoména patří ke své doméně');
    same('pdc', f()->sources->feedGroupForUrl('https://pdc.tv/news/x'));
    same(null, f()->sources->forUrl('https://tv.pdc.tv/news/x'), 'www.pdc.tv nezahrnuje vymyšlené subdomény (tv.pdc.tv)');
    same(false, f()->sources->isSearchAllowedUrl('https://omg.pdc.tv/x'));
    same(null, f()->sources->feedGroupForUrl('https://en.wikipedia.org/wiki/X'), 'Wikipedie nepotvrzuje');
    $plan = f()->sources->plan('results');
    same(['dartsapi', 'pdc'], $plan['primary'], 'primární zdroje výsledků podle matice; DartConnect hledání zakazuje');
});

test('feed skupiny: Flashscore + Darts24 (stejný feed) neověří, Flashscore + Darts Orakel ano', function (): void {
    seed_world();
    $db = fantasy_db();
    foreach (['flashscore', 'darts24'] as $code) {
        f()->sources->update($code, ['search_enabled' => 1], null);
    }
    $provider = new FixtureProvider([], 'openai_web_search');
    $c = f()->collector();
    $run = static function (array $t, string $name, string $url) use ($provider, $c): array {
        $provider->set('results:' . $t['external_code'], fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 2), 'PLAYER_A', [$url])], $name), [$url]);

        return $c->collectMatchResults((int) $t['id'], $provider);
    };
    $t = fixture_tournament('2099:feed_1', 'Feed Open 1');
    $run($t, 'Feed Open 1', 'https://www.flashscore.com/match/abc');
    same(0, $run($t, 'Feed Open 1', 'https://www.darts24.com/match/abc')['verified'], 'dva weby jednoho feedu nejsou dva zdroje');
    $t = fixture_tournament('2099:feed_2', 'Feed Open 2');
    $run($t, 'Feed Open 2', 'https://www.flashscore.com/match/def');
    same(1, $run($t, 'Feed Open 2', 'https://dartsorakel.com/match/def')['verified']);
    $m = $db->fetch('SELECT verification_method, verified_at FROM pro_matches WHERE tournament_id = ?', [$t['id']]);
    same('CORROBORATED', $m['verification_method']);
    ok($m['verified_at'] !== null);
    same(2, (int) $db->fetch("SELECT COUNT(DISTINCT domain) c FROM pro_source_citations WHERE entity_type = 'MATCH'")['c'] >= 2 ? 2 : 0, 'citace uložené s doménou');
});

test('resolver konfliktů: sekundární zdroj nepřepíše ověřený výsledek; oficiální oprava = revize a přepočet bodů', function (): void {
    same(ConflictResolver::PROGRESS, ConflictResolver::decide(['status' => 'IN_PROGRESS', 'verification_status' => 'PROVISIONAL'], ['qualifies' => false, 'official' => false], ['qualifies' => false, 'official' => false]));
    same(ConflictResolver::KEEP, ConflictResolver::decide(['status' => 'FINISHED', 'verification_status' => 'VERIFIED'], ['qualifies' => true, 'official' => true], ['qualifies' => true, 'official' => false]));
    seed_world();
    $db = fantasy_db();
    $t = fixture_tournament();
    $provider = new FixtureProvider([], 'openai_web_search');
    $c = f()->collector();
    $key = 'results:' . $t['external_code'];
    $provider->set($key, fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 3), 'PLAYER_A')]), ['https://www.pdc.tv/news/test-1']);
    $c->collectMatchResults((int) $t['id'], $provider);
    $c->collectMatchResults((int) $t['id'], $provider);
    same('VERIFIED', $db->fetch('SELECT verification_status v FROM pro_matches')['v']);
    // Sekundární web uvádí jiné skóre → ověřený údaj zůstane, jen kontrola
    $provider->set($key, fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 4), 'PLAYER_A', ['https://dartsdatabase.co.uk/x'])]), ['https://dartsdatabase.co.uk/x']);
    same(1, $c->collectMatchResults((int) $t['id'], $provider)['kept']);
    $m = $db->fetch('SELECT * FROM pro_matches');
    same('VERIFIED', $m['verification_status']);
    same(3, (int) $m['legs_b']);
    same('SECONDARY_DISAGREES', $db->fetch('SELECT reason_code FROM fantasy_data_review_queue ORDER BY id DESC LIMIT 1')['reason_code']);
    // Oficiální oprava: první sběr = rozpor, druhý shodný oficiální sběr = CORRECTION, nová revize, přepočet bodů ve frontě
    $provider->set($key, fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 5), 'PLAYER_A')]), ['https://www.pdc.tv/news/test-1']);
    same(1, $c->collectMatchResults((int) $t['id'], $provider)['conflicts']);
    same(1, $c->collectMatchResults((int) $t['id'], $provider)['corrected']);
    $m = $db->fetch('SELECT * FROM pro_matches');
    same(5, (int) $m['legs_b']);
    same('VERIFIED', $m['verification_status'], 'opravený výsledek je znovu ověřený');
    same(2, (int) $m['revision']);
    same(1, (int) $db->fetch("SELECT COUNT(*) c FROM pro_data_revisions WHERE change_kind = 'CORRECTION'")['c']);
    ok($db->fetch("SELECT 1 FROM fantasy_sync_jobs WHERE job_type = 'calculate_fantasy_points' AND status = 'QUEUED'") !== null, 'bezpečný přepočet bodů zařazen');
});

test('statistiky: rozšířený kontrakt (first 9, 140+, 100+, checkout %), NULL ≠ 0, missing_fields a pokrytí', function (): void {
    seed_world();
    $t = fixture_tournament();
    $provider = new FixtureProvider([], 'openai_web_search');
    $a = fx_player('Testa Alpha', 6, ['average' => 101.2, '180' => 0]) + ['first_nine_average' => 110.5, 'scores_140_plus' => 7, 'scores_100_plus' => 12, 'checkout_percentage' => 46.15];
    $provider->set('results:' . $t['external_code'], fx_results([fx_match($a, fx_player('Testo Bravo', 3), 'PLAYER_A') + ['external_id' => 'dc-123', 'scheduled_start' => '2099-02-20T13:00:00Z', 'finished_at' => '2099-02-20T13:40:00+01:00']]), ['https://www.pdc.tv/news/test-1']);
    $r = f()->collector()->collectMatchResults((int) $t['id'], $provider);
    same(1, $r['created']);
    $id = (int) fantasy_db()->fetch('SELECT id FROM pro_matches')['id'];
    $contract = f()->matchContract()->match($id);
    $pa = $contract['player_a']['name'] === 'Testa Alpha' ? $contract['player_a'] : $contract['player_b'];
    $pb = $contract['player_a']['name'] === 'Testa Alpha' ? $contract['player_b'] : $contract['player_a'];
    same(110.5, $pa['first_nine_average']);
    same(7, $pa['scores_140_plus']);
    same(46.15, $pa['checkout_percentage']);
    same(0, $pa['maximums_180'], 'uvedená nula zůstane nulou');
    same(null, $pb['maximums_180'], 'neuvedená hodnota zůstane NULL');
    ok(in_array('maximums_180', $pb['missing_fields'], true));
    ok(!in_array('sets_won', $pb['missing_fields'], true), 'sety v legovém zápase nechybí');
    same('dc-123', $contract['external_id']);
    same('2099-02-20 13:00:00', $contract['scheduled_at']);
    same('2099-02-20 12:40:00', $contract['finished_at'], 'čas v UTC');
    same('www.pdc.tv', $contract['sources'][0]['domain']);
    same(true, $contract['sources'][0]['official']);
    $cov = f()->collector()->statCoverage((int) $t['id']);
    same(1, $cov['matches']);
    same(100.0, $cov['fields']['legs_won']);
    same(50.0, $cov['fields']['first9_average'], 'pokrytí ukáže, co nejde bodovat u všech');
});

test('startovní listina: nové stavy, odhlášení jen jako změna, ověření z oficiální finální listiny', function (): void {
    seed_world();
    $t = fixture_tournament();
    $provider = new FixtureProvider([], 'openai_web_search');
    $doc = static fn (string $status, array $players): array => ['schema_version' => Schemas::VERSION, 'tournament_name' => 'Test Open 1', 'list_status' => $status,
        'players' => $players, 'source_urls' => ['https://www.pdc.tv/entries/test'], 'notes' => ''];
    $provider->set('entries:' . $t['external_code'], $doc('FINAL', [
        ['name' => 'Testa Alpha', 'country' => 'ENG', 'status' => 'CONFIRMED', 'seed' => 1, 'entry_route' => 'Tour Card'],
        ['name' => 'Testo Bravo', 'country' => 'NED', 'status' => 'NOT_QUALIFIED', 'seed' => null],
        ['name' => 'Tomáš Cihla', 'country' => 'CZE', 'status' => 'CONFIRMED', 'seed' => null],
    ]), ['https://www.pdc.tv/entries/test']);
    $c = f()->collector();
    same(3, $c->collectEntryList((int) $t['id'], $provider)['upserted']);
    $db = fantasy_db();
    $e = $db->fetch('SELECT * FROM pro_tournament_entries WHERE player_id = ?', [pid('testa-alpha')]);
    same('VERIFIED', $e['verification_status']);
    same('Tour Card', $e['entry_route']);
    ok($e['last_verified_at'] !== null);
    same('NOT_QUALIFIED', $db->fetch('SELECT status FROM pro_tournament_entries WHERE player_id = ?', [pid('testo-bravo')])['status']);
    // Odhlášení: zdroj hlásí jen změnu; ostatní hráči zůstanou
    $provider->set('withdrawals:' . $t['external_code'], $doc('FINAL', [['name' => 'Tomáš Cihla', 'country' => 'CZE', 'status' => 'WITHDRAWN', 'seed' => null]]), ['https://www.pdc.tv/entries/test']);
    same(1, $c->collectEntryList((int) $t['id'], $provider, null, false, true)['changed']);
    same('WITHDRAWN', $db->fetch('SELECT status FROM pro_tournament_entries WHERE player_id = ?', [pid('tomas-cihla')])['status']);
    same('CONFIRMED', $db->fetch('SELECT status FROM pro_tournament_entries WHERE player_id = ?', [pid('testa-alpha')])['status']);
    same(3, (int) $db->fetch('SELECT COUNT(*) c FROM pro_tournament_entries')['c']);
    ok((int) $db->fetch("SELECT COUNT(*) c FROM pro_source_citations WHERE entity_type = 'ENTRY'")['c'] >= 3);
});

test('kalendář: PDPA → kontrola PDC = VERIFIED, TBC bez data, mimo sezónu odmítnuto, změna termínu přes revizi', function (): void {
    seed_world();
    $db = fantasy_db();
    $fx = new FixtureProvider([], 'openai_web_search');
    $pdpa = ['https://pdpa.co.uk/tournament-calendar-2099'];
    $pdc = ['https://www.pdc.tv/calendar-2099'];
    $events = static fn (array $u, string $pc2 = '2099-03-02'): array => [
        fx_event('Test PC 1', 'PLAYERS_CHAMPIONSHIP', '2099-03-01', '2099-03-01', $u),
        fx_event('Test PC 2', 'PLAYERS_CHAMPIONSHIP', $pc2, $pc2, $u),
        fx_event('Test ET Open', 'EUROPEAN_TOUR', '2099-03-06', '2099-03-08', $u, venue: 'Halle'),
        fx_event('Test Masters', 'MAJOR', '2099-03-08', '2099-03-10', $u, venue: 'Big Hall'),
        fx_event('Test Mystery Cup', 'MAJOR', null, null, $u, 'TBC'),
        fx_event('Old Year Open', 'EUROPEAN_TOUR', '2097-05-01', '2097-05-02', $u),
        fx_event('Women Test', 'WOMEN', '2099-04-01', '2099-04-01', $u),
    ];
    $fx->set('calendar:2099@pdpa', fx_calendar($events($pdpa)), $pdpa);
    $fx->set('calendar:2099@pdc', fx_calendar($events($pdc)), $pdc);
    $r = f()->orchestrator($fx)->seasonCalendar(2099);
    same(['calendar:2099@pdpa', 'calendar:2099@pdc'], $fx->asked, 'nejdřív PDPA, potom kontrola proti PDC');
    same(6, $r['total']['created']);
    same(6, $r['total']['confirmed']);
    same(2, $r['total']['rejected'], 'termín mimo sezónu se odmítne (v obou bězích)');
    $pc1 = $db->fetch("SELECT * FROM pro_tournaments WHERE name = 'Test PC 1'");
    same('VERIFIED', $pc1['verification_status']);
    same('2099:test_pc_1', $pc1['external_code']);
    same(1, (int) $pc1['fantasy_eligible']);
    same(0, (int) $db->fetch("SELECT fantasy_eligible f FROM pro_tournaments WHERE name = 'Women Test'")['f']);
    $tbc = $db->fetch("SELECT * FROM pro_tournaments WHERE name = 'Test Mystery Cup'");
    same(null, $tbc['start_date'], 'TBC se nikdy nedomýšlí');
    same('PROVISIONAL', $tbc['verification_status']);
    // Návrh kol: PC 1 + PC 2 (po sobě, stejné místo) = jedno kolo; ET a Major se překrývají
    $p = f()->calendarImporter()->proposeGameweeks(2099);
    same(3, count($p['gameweeks']));
    same(['Test PC 1', 'Test PC 2'], array_column($p['gameweeks'][0]['tournaments'], 'name'));
    same('BASIC', $p['gameweeks'][0]['scoring_profile']);
    same(true, $p['gameweeks'][2]['is_major']);
    same([['a' => 'Test ET Open', 'b' => 'Test Masters']], $p['overlaps']);
    same(['Test Mystery Cup'], $p['missing_dates']);
    $season = $db->fetch("SELECT id FROM fantasy_seasons WHERE code = '2099'");
    same(['created' => 3, 'skipped' => 0], f()->calendarImporter()->applyProposal((int) $season['id'], 2099));
    same(['created' => 0, 'skipped' => 3], f()->calendarImporter()->applyProposal((int) $season['id'], 2099), 'idempotentní');
    same('DRAFT', $db->fetch('SELECT status FROM fantasy_gameweeks ORDER BY id LIMIT 1')['status']);
    // PDC přesune PC 2: první sběr = rozpor, druhý shodný = oprava, RESCHEDULED, revize a upozornění
    $fx->set('calendar:2099@pdc', fx_calendar($events($pdc, '2099-03-03')), $pdc);
    $fx->set('calendar:2099@pdpa', fx_calendar($events($pdpa, '2099-03-03')), $pdpa);
    f()->orchestrator($fx)->seasonCalendar(2099);
    $pc2 = $db->fetch("SELECT * FROM pro_tournaments WHERE name = 'Test PC 2'");
    same('2099-03-03', $pc2['start_date']);
    same('RESCHEDULED', $pc2['status']);
    same('VERIFIED', $pc2['verification_status']);
    ok($db->fetch("SELECT 1 FROM pro_data_revisions WHERE entity_type = 'TOURNAMENT' AND entity_id = ? AND change_kind = 'CORRECTION'", [$pc2['id']]) !== null);
    ok($db->fetch("SELECT 1 FROM fantasy_admin_alerts WHERE code = 'SCHEDULE_CHANGED'") !== null);
});

test('žebříčky: snímek, ověření dvěma sběry, neznámý hráč do kontroly (nikdy se nezaloží sám)', function (): void {
    seed_world();
    $db = fantasy_db();
    $fx = new FixtureProvider([], 'openai_web_search');
    $doc = ['schema_version' => Schemas::VERSION, 'ranking_system' => 'pdc_order_of_merit', 'as_of' => '2026-12-15', 'complete' => true,
        'entries' => [['position' => 1, 'name' => 'Testo Bravo', 'country' => 'NED', 'prize_money_gbp' => 2000], ['position' => 2, 'name' => 'Testa Alpha', 'country' => 'ENG', 'prize_money_gbp' => 1500],
            ['position' => 3, 'name' => 'Ghost Player', 'country' => 'ENG', 'prize_money_gbp' => 900]],
        'source_urls' => ['https://www.pdc.tv/order-of-merit'], 'notes' => ''];
    $fx->set('rankings:pdc_order_of_merit', $doc, ['https://www.pdc.tv/order-of-merit']);
    $r1 = f()->orchestrator($fx)->rankings('pdc_order_of_merit');
    same(2, $r1['total']['stored']);
    same(1, $r1['total']['review']);
    same('PROVISIONAL', $db->fetch("SELECT verification_status v FROM pro_player_rankings WHERE as_of = '2026-12-15' LIMIT 1")['v']);
    f()->orchestrator($fx)->rankings('pdc_order_of_merit');
    same(1, (int) $db->fetch("SELECT position FROM pro_player_rankings WHERE as_of = '2026-12-15' AND player_id = ?", [pid('testo-bravo')])['position']);
    same('VERIFIED', $db->fetch("SELECT verification_status v FROM pro_player_rankings WHERE as_of = '2026-12-15' AND player_id = ?", [pid('testo-bravo')])['v']);
    same(2, (int) $db->fetch("SELECT COUNT(*) c FROM pro_ranking_snapshots")['c']);
    same(null, $db->fetch("SELECT id FROM pro_players WHERE slug = 'ghost-player'"), 'GPT nezakládá hráče');
    same('UNKNOWN_PLAYER', $db->fetch("SELECT reason_code FROM fantasy_data_review_queue WHERE entity_type = 'PLAYER' LIMIT 1")['reason_code']);
    // Neověřený sběr s jiným pořadím nepřepíše ověřené pořadí
    $doc['entries'][0]['position'] = 5;
    $fx->set('rankings:pdc_order_of_merit', $doc, ['https://www.pdc.tv/order-of-merit']);
    f()->orchestrator($fx)->rankings('pdc_order_of_merit');
    same(1, (int) $db->fetch("SELECT position FROM pro_player_rankings WHERE as_of = '2026-12-15' AND player_id = ?", [pid('testo-bravo')])['position']);
});

test('orchestrátor: primární zdroje první, sekundární jen jako fallback nebo nezávislé potvrzení', function (): void {
    seed_world();
    $t = fixture_tournament();
    $f = f();
    $plan = $f->sources->plan('results');
    // Darts API se volá přímo, web search na jeho stránkách nehledá
    $primary = 'results:' . $t['external_code'] . '@' . implode('+', array_values(array_diff($plan['primary'], ['dartsapi'])));
    $secondary = 'results:' . $t['external_code'] . '@' . implode('+', $plan['secondary']);
    $fx = new FixtureProvider([], 'openai_web_search');
    $fx->fail($primary, new ProviderUnavailable('Primární web nedostupný', true));
    $url = ['https://dartsdatabase.co.uk/x'];
    $fx->set($secondary, fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 2), 'PLAYER_A', $url)]), $url);
    $r = $f->orchestrator($fx)->results((int) $t['id']);
    same([$primary, $secondary], $fx->asked);
    same(false, $r['runs'][0]['ok']);
    same(1, $r['total']['created']);
    same('OK', f()->sources->byCode('dartsdatabase')['availability'], 'zdroj s použitelnými daty');
    $fx3 = new FixtureProvider([], 'openai_web_search');
    $fx3->set('results:' . $t['external_code'], fx_results([]), ['https://www.pdc.tv/x']);
    f()->orchestrator($fx3)->results((int) $t['id']);
    same(1, (int) f()->sources->byCode('pdc')['failure_count'], 'citovaný zdroj bez dat se počítá jako neúspěch');
    fantasy_db()->query("UPDATE pro_data_sources SET availability = 'DOWN', last_success_at = NULL WHERE code = 'pdc'");
    f()->sources->recordResult('pdc', false, 'x');
    same([], f()->sources->awake(['pdc'], 12), 'zdroj bez dat se 12 h vynechá');
    same(['pdc'], f()->sources->awake(['pdc'], 0));
    fantasy_db()->query("UPDATE pro_data_sources SET availability = 'OK', last_failure_at = NULL WHERE code = 'pdc'");
    // Primární úspěch → sekundární se nevolá; corroborate → volá se i tak
    $pdcUrl = ['https://www.pdc.tv/x'];
    $fx2 = new FixtureProvider([], 'openai_web_search');
    $fx2->set('results:' . $t['external_code'], fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 2), 'PLAYER_A', $pdcUrl)]), $pdcUrl);
    f()->orchestrator($fx2)->results((int) $t['id']);
    same(1, count($fx2->asked));
    f()->orchestrator($fx2)->results((int) $t['id'], null, false, [], DataProvider::MODE_RESULTS, true);
    same(3, count($fx2->asked));
    // Žádný povolený zdroj → chyba, ne tichý úspěch
    foreach (array_merge($plan['primary'], $plan['secondary']) as $code) {
        f()->sources->update($code, ['search_enabled' => 0], null);
    }
    throws(fn () => f()->orchestrator($fx2)->results((int) $t['id']), ProviderUnavailable::class);
});

test('CRON: plánovač podle kalendáře, deduplikace, runner (úspěch, rozpočet, opakování, DEAD, další fáze)', function (): void {
    seed_world();
    $db = fantasy_db();
    Clock::freeze('2099-02-20 12:00:00');
    $t = fixture_tournament();
    $db->query("UPDATE pro_tournaments SET status = 'IN_PROGRESS', fantasy_eligible = 1 WHERE id = ?", [$t['id']]);
    $f = f();
    $tick = $f->scheduler()->tick();
    ok(in_array('sync_dartscores t:' . $t['id'], $tick['jobs'], true), 'běžící turnaj → denní sběr z dartscores');
    ok(!preg_grep('/^(sync_active_matches|sync_tournament_draws|sync_match_statistics|sync_entry_lists)/', $tick['jobs']), 'placený průběžný sběr je vypnutý');
    same(0, f()->scheduler()->tick()['enqueued'], 'interval neuplynul → nic nového');
    // Ruční placený sběr jde zařadit dál
    $db->query("UPDATE fantasy_sync_schedule SET enabled = 1 WHERE job_type = 'sync_match_statistics'");
    $fx = new FixtureProvider([], 'openai_web_search');
    $fx->set('results:' . $t['external_code'], fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 2), 'PLAYER_A')]), ['https://www.pdc.tv/news/test-1']);
    $job = f()->queue->enqueue('sync_active_matches', 't:' . $t['id'], ['tournament_id' => (int) $t['id']])['id'];
    same('SUCCEEDED', f()->runner($fx)->runNow($job));
    same(1, (int) $db->fetch('SELECT COUNT(*) c FROM pro_matches')['c']);
    ok($db->fetch("SELECT 1 FROM fantasy_sync_jobs WHERE job_type = 'sync_match_statistics' AND status = 'QUEUED'") !== null, 'dokončený zápas → událost statistik');
    same('SUCCEEDED', $db->fetch("SELECT last_status s FROM fantasy_sync_schedule WHERE job_type = 'sync_active_matches'")['s']);
    // Rozpočet: úloha se přeskočí, data označí jako neaktuální, admin dostane upozornění
    $fx->fail('results:' . $t['external_code'], new BudgetExceeded('Denní rozpočet vyčerpán.'));
    $j2 = f()->queue->enqueue('sync_active_matches', 'manual', ['tournament_id' => (int) $t['id']])['id'];
    same('SKIPPED', f()->runner($fx)->runNow($j2));
    same(1, (int) $db->fetch('SELECT data_stale s FROM pro_tournaments WHERE id = ?', [$t['id']])['s']);
    ok($db->fetch("SELECT 1 FROM fantasy_admin_alerts WHERE code = 'BUDGET_EXCEEDED'") !== null);
    // Dočasná chyba → znovu později s odstupem; trvalá → DEAD
    $fx->fail('results:' . $t['external_code'], new ProviderUnavailable('HTTP 503', true));
    $j3 = f()->queue->enqueue('sync_active_matches', 'retry', ['tournament_id' => (int) $t['id']])['id'];
    same('FAILED', f()->runner($fx)->runNow($j3));
    $row = $db->fetch('SELECT status, run_after FROM fantasy_sync_jobs WHERE id = ?', [$j3]);
    same('QUEUED', $row['status']);
    same('2099-02-20 12:05:00', $row['run_after']);
    $fx->fail('results:' . $t['external_code'], new ProviderUnavailable('Chybí licence', false));
    $j4 = f()->queue->enqueue('sync_active_matches', 'dead', ['tournament_id' => (int) $t['id']])['id'];
    same('DEAD', f()->runner($fx)->runNow($j4));
    ok($db->fetch("SELECT 1 FROM fantasy_admin_alerts WHERE code = 'JOB_DEAD'") !== null);
    // Bodování (fáze 4) běží; turnaj bez kola nic nespočítá
    $j5 = f()->queue->enqueue('calculate_fantasy_points', 'x', ['tournament_id' => (int) $t['id']])['id'];
    same('SUCCEEDED', f()->runner($fx)->runNow($j5));
    // Neznámý typ úlohy se nepředstírá
    $j6 = f()->queue->enqueue('unknown_future_job', 'x', [])['id'];
    same('SKIPPED', f()->runner($fx)->runNow($j6));
    // Pozastavená automatizace
    f()->settings->set('automation_paused', '1', null);
    same(true, f()->scheduler()->tick()['paused']);
    same(true, f()->runner($fx)->run()['paused']);
    Clock::freeze(null);
});

test('připravenost kola: bez ověřené listiny a termínu se kolo neotevře', function (): void {
    $season = seed_world();
    $db = fantasy_db();
    $t = fixture_tournament();
    $db->query("UPDATE pro_tournaments SET fantasy_eligible = 1, status = 'SCHEDULED', category = 'EUROPEAN_TOUR' WHERE id = ?", [$t['id']]);
    $gw = $db->insert('fantasy_gameweeks', ['season_id' => $season['id'], 'sequence' => 1, 'name' => 'GW1', 'status' => 'DRAFT']);
    $db->insert('fantasy_gameweek_tournaments', ['gameweek_id' => $gw, 'tournament_id' => $t['id'], 'is_major' => 0]);
    $r = f()->readiness()->check($gw);
    same(false, $r['ready']);
    ok(in_array('Test Open 1: startovní listina není zveřejněná.', $r['reasons'], true));
    ok(in_array('Test Open 1: termín není ověřený.', $r['reasons'], true));
    $src = (int) $db->fetch("SELECT id FROM pro_data_sources WHERE code = 'openai_web_search'")['id'];
    foreach ($db->fetchAll('SELECT player_id FROM fantasy_player_prices WHERE season_id = ?', [$season['id']]) as $p) {
        $db->insert('pro_tournament_entries', ['tournament_id' => $t['id'], 'player_id' => $p['player_id'], 'status' => 'CONFIRMED', 'source_id' => $src, 'verification_status' => 'PROVISIONAL']);
    }
    $r = f()->readiness()->check($gw);
    ok((bool) array_filter($r['reasons'], static fn (string $x): bool => str_contains($x, 'není ověřená')), 'neověřená listina blokuje');
    $db->query("UPDATE pro_tournament_entries SET verification_status = 'VERIFIED'");
    $db->query("UPDATE pro_tournaments SET verification_status = 'VERIFIED' WHERE id = ?", [$t['id']]);
    $r = f()->readiness()->check($gw);
    ok(!array_filter($r['reasons'], static fn (string $x): bool => str_contains($x, 'listina') || str_contains($x, 'termín')), 'listina a termín v pořádku');
    ok($r['eligible_players'] > 0);
});

test('tajné klíče: AES-256-GCM jen na serveru, admin vidí jen konec, bez FANTASY_SECRETS_KEY nejde uložit', function (): void {
    $db = fantasy_db();
    putenv('FANTASY_SECRETS_KEY');
    $s = new SecretStore($db);
    throws(fn () => $s->set('openai_api_key', 'sk-test-abcd1234', 1), FantasyException::class, 'SECRETS_KEY_MISSING');
    putenv('FANTASY_SECRETS_KEY=' . str_repeat('ab', 32));
    $s->set('openai_api_key', 'sk-test-abcd1234', 1);
    same('sk-test-abcd1234', $s->get('openai_api_key'));
    $row = $db->fetch("SELECT * FROM fantasy_secrets WHERE name = 'openai_api_key'");
    ok(!str_contains((string) $row['ciphertext'], 'abcd1234'), 'v DB jen šifra');
    same(['set' => true, 'origin' => 'administrace', 'hint' => '…1234'], array_intersect_key($s->status('openai_api_key'), ['set' => 1, 'origin' => 1, 'hint' => 1]));
    // Jiný klíč serveru → hodnota nejde dešifrovat (a nespadne)
    putenv('FANTASY_SECRETS_KEY=' . str_repeat('cd', 32));
    same(null, $s->get('openai_api_key'));
    putenv('FANTASY_SECRETS_KEY');
    throws(fn () => $s->set('unknown', 'x', 1), InvalidArgumentException::class);
});

test('cache a deduplikace: stejný dotaz v okně TTL se nezaplatí podruhé', function (): void {
    seed_world();
    $t = fixture_tournament();
    $f = f();
    $client = $f->openAiClient();
    $calls = 0;
    $client->setTransport(function (array $body) use (&$calls): array {
        $calls++;
        ok($body['tools'][0]['user_location']['country'] === 'GB', 'poloha web searche GB');

        return ['status' => 'completed', 'usage' => ['input_tokens' => 1000, 'output_tokens' => 100],
            'output' => [['type' => 'web_search_call', 'action' => ['sources' => [['url' => 'https://www.pdc.tv/news/test-1']]]],
                ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(fx_results([]), JSON_UNESCAPED_UNICODE), 'annotations' => []]]]]];
    });
    $p = $f->openAiProvider($client)->withSources(['pdc']);
    $p->matchResults($t);
    $p->matchResults($t);
    same(1, $calls);
    same(1, (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_api_usage')['c']);
    same(1, (int) fantasy_db()->fetch('SELECT hits FROM fantasy_data_cache')['hits']);
    // Jiný rozsah zdrojů = jiný dotaz
    $f->openAiProvider($client)->withSources(['pdpa'])->matchResults($t);
    same(2, $calls);
});

/** Podvržené Darts API: $routes = cesta => [stav, data]. @param array<string, array{0: int, 1: mixed}> $routes */
function darts_api(array $routes, ?array &$calls = null): \App\Fantasy\Data\DartsApiProvider
{
    $calls = [];
    putenv('DARTSAPI_KEY=test-klic');

    return new \App\Fantasy\Data\DartsApiProvider(f()->sources, f()->secrets, static function (string $path, array $query, string $key) use ($routes, &$calls): array {
        $calls[] = $path;
        same('test-klic', $key);
        [$status, $data] = $routes[$path] ?? [404, null];

        return ['status' => $status, 'body' => (string) json_encode($status === 200 ? ['data' => $data, 'meta' => ['next_cursor' => null]] : ['error' => ['message' => 'x']])];
    });
}

test('Darts API: výsledek se statistikami, jiný turnaj přeskočí, bez klíče nedostupné, limit a placený plán', function (): void {
    putenv('DARTSAPI_KEY');
    seed_world();
    same(false, (new \App\Fantasy\Data\DartsApiProvider(f()->sources, f()->secrets))->available());
    $t = fixture_tournament('2026:test_open_1', 'PDC Test Darts Open 1', '2026-02-20');
    $doc = json_decode((string) file_get_contents(__DIR__ . '/fixtures/fictional-players.json'), true);
    [$a, $b] = array_map(static fn (array $p): string => $p['first_name'] . ' ' . $p['last_name'], array_slice($doc['players'], 0, 2));
    $match = ['match_id' => 'mt_1', 'played_on' => '2026-02-20', 'round' => 'last_64', 'winner' => ['player_id' => 'pl_1', 'name' => $a, 'score' => 6], 'loser' => ['player_id' => 'pl_2', 'name' => $b, 'score' => 3],
        'result_status' => 'final', 'event' => ['name' => 'Test Open 1', 'date' => '2026-02-20']];
    $stat = static fn (string $id, float $avg, int $high): array => ['player_id' => $id, 'statistics' => ['scoring' => ['three_dart_avg' => $avg, 'first_9_avg' => 101.5], 'big_scores' => ['count_180' => 4],
        'finishing' => ['checkout_pct' => 40.0, 'highest_checkout' => $high]]];
    $routes = ['/v1/results' => [200, [$match, ['match_id' => 'mt_2', 'event' => ['name' => 'Test Open 2', 'date' => '2026-02-20']] + $match]],
        '/v1/matches/mt_1/statistics' => [200, ['players' => [$stat('pl_1', 98.5, 121), $stat('pl_2', 91.2, 60)]]]];

    // Výsledek z Wikipedie (jen průměr, jiný název kola) už v databázi je
    $collector = new \App\Fantasy\Data\FantasyDataCollector(fantasy_db(), f()->validator(), f()->settings, null, null);
    // Wikipedie je pro hledání vypnutá; tady jde o soužití dřívějších záznamů s jiným zdrojem
    fantasy_db()->query("UPDATE pro_data_sources SET search_enabled = 1 WHERE code = 'wikipedia'");
    f()->sources->reload();
    $file = ['url' => 'https://en.wikipedia.org/wiki/Test', 'matches' => [['a' => 'a', 'b' => 'b', 'round' => 'ROUND_2', 'date' => '2026-02-20', 'format' => 'LEGS', 'best_of' => 11, 'score' => [6, 3], 'avg' => [98.5, 91.2]]]];
    $s = $collector->collectMatchResults((int) $t['id'], new \App\Fantasy\Data\ResultsFileProvider($file, ['a' => $doc['players'][0], 'b' => $doc['players'][1]]));
    same([1, []], [$s['created'], $s['rejections']]);

    $s = $collector->collectMatchResults((int) $t['id'], darts_api($routes, $calls));
    same([0, 1, 0, 0], [$s['created'], $s['confirmed'], $s['conflicts'], $s['rejected']], 'doplnění není rozpor ani druhý zápas');
    same(['/v1/results', '/v1/matches/mt_1/statistics'], $calls);
    $m = fantasy_db()->fetchAll('SELECT m.*, d.code FROM pro_matches m JOIN pro_data_sources d ON d.id = m.source_id');
    same([1, 'ROUND_2', 'dartsapi', 'PROVISIONAL'], [count($m), $m[0]['round_code'], $m[0]['code'], $m[0]['verification_status']]);
    $high = fantasy_db()->fetch('SELECT * FROM pro_match_statistics WHERE highest_checkout = 121');
    same([4, null, 0], [(int) $high['maximums_180'], $high['checkouts_100_169'], (int) $high['checkouts_170']], 'počet zavření 100+ API neuvádí a nedomýšlí se');
    same(0, (int) fantasy_db()->fetch('SELECT checkouts_100_169 c FROM pro_match_statistics WHERE highest_checkout = 60')['c']);
    // Opakování Wikipedie podrobnější záznam nepřepíše
    same(1, $collector->collectMatchResults((int) $t['id'], new \App\Fantasy\Data\ResultsFileProvider($file, ['a' => $doc['players'][0], 'b' => $doc['players'][1]]))['confirmed']);
    same(4, (int) fantasy_db()->fetch('SELECT MAX(maximums_180) m FROM pro_match_statistics')['m']);

    // Plán bez statistik: výsledek zůstane, statistiky jsou prázdné
    $r = darts_api(['/v1/matches/mt_1/statistics' => [402, null]] + $routes)->matchResults($t);
    same([1, null], [count($r['data']['matches']), $r['data']['matches'][0]['player_a']['average']]);
    same(true, throws(fn () => darts_api(['/v1/results' => [429, null]])->matchResults($t), ProviderUnavailable::class)->retryable);
    same(false, throws(fn () => darts_api(['/v1/results' => [401, null]])->matchResults($t), ProviderUnavailable::class)->retryable);
    $r = darts_api(['/v1/order-of-merit' => [200, ['date' => '2026-12-17', 'table' => [['position' => 1, 'name' => $a, 'country_code' => 'gb-eng', 'prize_money_gbp' => 5000]]]]])->rankings('pdc_order_of_merit');
    same(['2026-12-17', 'ENG', 5000], [$r['data']['as_of'], $r['data']['entries'][0]['country'], $r['data']['entries'][0]['prize_money_gbp']]);
    putenv('DARTSAPI_KEY');
});

test('DartConnect API: bez licence a tokenu nedostupné, orchestrátor ho přeskočí', function (): void {
    $f = f();
    $api = new \App\Fantasy\Data\DartConnectApiProvider($f->sources, $f->secrets);
    same(false, $api->available());
    ok(str_contains((string) $api->unavailableReason(), 'licenc'));
    throws(fn () => $api->entryList(['id' => 1]), ProviderUnavailable::class);
});

test('administrace dat: licence hlídá automatizaci, ruční ověření s poznámkou, hráče zakládá admin, nastavení a audit', function (): void {
    seed_world();
    $f = f();
    $a = new \App\Fantasy\Admin\DataAdmin($f);
    throws(fn () => $a->updateSource(9, 'dartsorakel', ['license_status' => 'UNKNOWN', '__present_automation_allowed' => '1', 'automation_allowed' => '1']), FantasyException::class, 'LICENSE_NOT_ALLOWED');
    $a->updateSource(9, 'dartsorakel', ['license_status' => 'UNKNOWN', 'priority' => '41', '__present_search_enabled' => '1']);
    same(0, (int) f()->sources->byCode('dartsorakel')['search_enabled'], 'nezaškrtnuté = vypnuto');
    same(41, (int) f()->sources->byCode('dartsorakel')['priority']);
    // Ruční ověření vyžaduje poznámku se zdrojem a zapíše revizi s autorem
    $t = fixture_tournament();
    $fx = new FixtureProvider([], 'openai_web_search');
    $fx->set('results:' . $t['external_code'], fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 2), 'PLAYER_A')]), ['https://www.pdc.tv/news/test-1']);
    f()->collector()->collectMatchResults((int) $t['id'], $fx);
    $mid = (int) fantasy_db()->fetch('SELECT id FROM pro_matches')['id'];
    throws(fn () => $a->verifyMatch(9, $mid, ''), FantasyException::class, 'NOTE_REQUIRED');
    $a->verifyMatch(9, $mid, 'Ověřeno podle https://www.pdc.tv/news/test-1');
    $m = fantasy_db()->fetch('SELECT verification_status, verification_method FROM pro_matches WHERE id = ?', [$mid]);
    same(['verification_status' => 'VERIFIED', 'verification_method' => 'ADMIN'], $m);
    same('ADMIN', fantasy_db()->fetch("SELECT actor FROM pro_data_revisions WHERE entity_id = ? AND change_kind = 'VERIFY'", [$mid])['actor']);
    // Přepočet ověření nesahá na ruční ověření
    f()->collector()->reassessOfficialSources();
    same('VERIFIED', fantasy_db()->fetch('SELECT verification_status v FROM pro_matches WHERE id = ?', [$mid])['v']);
    // Neznámý hráč: založí ho admin z fronty
    $src = (int) fantasy_db()->fetch("SELECT id FROM pro_data_sources WHERE code = 'openai_web_search'")['id'];
    $rid = fantasy_db()->insert('fantasy_data_review_queue', ['entity_type' => 'PLAYER', 'reason_code' => 'UNKNOWN_PLAYER', 'reason' => 'x', 'payload_json' => json_encode(['name' => 'Nova Hráčka', 'country' => 'CZE']), 'source_id' => $src]);
    $pid = $a->createPlayer(9, $rid);
    same('Nova Hráčka', fantasy_db()->fetch('SELECT display_name FROM pro_players WHERE id = ?', [$pid])['display_name']);
    same('RESOLVED', fantasy_db()->fetch('SELECT status FROM fantasy_data_review_queue WHERE id = ?', [$rid])['status']);
    // Nastavení: jen datová část, herní přepínač game_open se tu nemění
    same(1, $a->saveSettings(9, ['daily_budget_usd' => '3', 'game_open' => '1', '__present_game_open' => '1']));
    same(3.0, f()->settings->float('daily_budget_usd'));
    same(false, f()->settings->bool('game_open'));
    ok(!array_key_exists('game_open', $a->settings()['schema']));
    same(1, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_audit_logs WHERE action = 'match.verify' AND actor_user_id = 9")['c']);
});

require __DIR__ . '/game.php';
require __DIR__ . '/community.php';
require __DIR__ . '/admin.php';
require __DIR__ . '/logo.php';
require __DIR__ . '/security.php';
require __DIR__ . '/simulation.php';
require __DIR__ . '/advanced.php';
require __DIR__ . '/tactical.php';
require __DIR__ . '/schedule.php';

// ───────────────────────── Běh ─────────────────────────

$filter = $argv[1] ?? '';
$passed = $failed = 0;
foreach ($tests as $name => $fn) {
    if ($filter !== '' && !str_contains($name, $filter)) {
        continue;
    }
    fresh_db($db, $root, $testDb);
    try {
        $fn();
        $passed++;
        fwrite(STDOUT, "✓ {$name}\n");
    } catch (Throwable $e) {
        $failed++;
        fwrite(STDOUT, "✗ {$name}\n    " . get_class($e) . ': ' . $e->getMessage() . "\n    " . basename($e->getFile()) . ':' . $e->getLine() . "\n");
        if ($db->pdo()->inTransaction()) {
            $db->pdo()->rollBack();
        }
    }
}
Clock::freeze(null);
fwrite(STDOUT, "\n{$passed} prošlo, {$failed} selhalo\n");
exit($failed > 0 ? 1 : 0);
