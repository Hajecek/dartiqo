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
putenv('OPENAI_API_KEY');
putenv('FANTASY_OPENAI_MODEL');

use App\Career\Support\CareerMigrator;
use App\Core\Application;
use App\Core\Database;
use App\Fantasy\Data\BudgetExceeded;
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
}

function f(): Fantasy
{
    return new Fantasy(fantasy_db());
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
    same(6, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_chips')['c']);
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
    // Subdoména oficiální domény (omg.pdc.tv) je povolený zdroj, ale ne oficiální: dva shodné sběry z ní nedají VERIFIED
    $t2 = fixture_tournament('2099:test_open_9', 'Test Open 9');
    $sub = fx_match(fx_player('Testa Alpha', 6), fx_player('Dirk Delta', 1), 'PLAYER_A', ['https://omg.pdc.tv/news/test-9']);
    $provider->set('results:' . $t2['external_code'], fx_results([$sub], 'Test Open 9'), ['https://omg.pdc.tv/news/test-9']);
    same(1, $c->collectMatchResults((int) $t2['id'], $provider)['created']);
    $r = $c->collectMatchResults((int) $t2['id'], $provider);
    same(1, $r['confirmed']);
    same(0, $r['verified']);
    same('PROVISIONAL', $db->fetch('SELECT verification_status v FROM pro_matches WHERE tournament_id = ?', [$t2['id']])['v'], 'neoficiální subdoména nestačí');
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
    same(['dartsdatabase.co.uk', 'dartsorakel.com'], $rev['domains'], 'revize zaznamená, na čem ověření stojí');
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
    same(['observations_changed' => 0, 'downgraded' => 0, 'verified' => 0], f()->collector()->reassessOfficialSources(), 'beze změny nastavení nic');
    // www.pdc.tv přestane být oficiální → zápas ztratí ověření, statistiky taky, a zůstane revize
    f()->settings->set('official_hosts', 'pdpa.co.uk', null);
    same(['observations_changed' => 2, 'downgraded' => 1, 'verified' => 0], f()->collector()->reassessOfficialSources());
    same('PROVISIONAL', $db->fetch('SELECT verification_status v FROM pro_matches')['v']);
    same(0, (int) $db->fetch("SELECT COUNT(*) c FROM pro_match_statistics WHERE verification_status = 'VERIFIED'")['c']);
    same('STATUS_CHANGE', $db->fetch("SELECT change_kind k FROM pro_data_revisions WHERE entity_type = 'MATCH' ORDER BY id DESC LIMIT 1")['k']);
    // Vrácení nastavení → znovu ověřeno
    f()->settings->set('official_hosts', 'www.pdc.tv', null);
    same(['observations_changed' => 2, 'downgraded' => 0, 'verified' => 1], f()->collector()->reassessOfficialSources());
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
