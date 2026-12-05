<?php

declare(strict_types=1);

use App\Career\CareerEngine;
use App\Career\Engine\SeasonEngine;
use App\Career\Import\PdcDataImporter;
use App\Career\Support\CareerDiagnostics;
use App\Career\Support\CareerMigrator;
use App\Career\Support\DeterministicRandom;

/** Testovací uživatelé existují jen jako čísla; kariérní DB žádné účty nevytváří. */
const USER_A = 900001;
const USER_B = 900002;

function engine(): CareerEngine
{
    return new CareerEngine(career_db(), db());
}

/** @param array<string, mixed> $override */
function newCareer(int $user, array $override = []): array
{
    return engine()->create($user, $override + [
        'first_name' => 'Testovací',
        'last_name' => 'Hráč',
        'country' => 'CZE',
        'age' => 24,
        'hand' => 'right',
        'start_season' => 2026,
        'difficulty' => 'normal',
        'career_type' => 'realistic',
        'start_level' => 'amateur',
        'ability_mode' => 'beginner',
    ]);
}

function row(string $publicId): array
{
    return career_db()->fetch('SELECT * FROM career_saves WHERE public_id = ?', [$publicId]);
}

/** Posouvá čas a všechny registrace odmítne, dokud nedojde na zadaný typ události. */
function advanceUntilType(int $user, string $id, string $type, string $choiceOnOthers = 'decline'): array
{
    for ($i = 0; $i < 200; $i++) {
        $state = engine()->state($user, $id);
        $pending = $state['pending_decision'];
        if ($pending !== null) {
            if ($pending['type'] === $type) {
                return $state;
            }
            $choice = match ($pending['type']) { 'tournament_start', 'round' => 'withdraw', 'season_end' => 'continue', default => $choiceOnOthers };
            engine()->decide($user, $id, $pending['event_id'], ['choice' => $choice], null);
            continue;
        }
        engine()->advance($user, $id, ['mode' => 'next_event'], null);
    }
    throw new AssertionFailed("Událost {$type} nepřišla.");
}

// ───────────── migrace a infrastruktura ─────────────

test('migrátor odmítne cizí DB a hlavní DB Dartiqo', function (): void {
    $dir = dirname(__DIR__, 2) . '/database/career/migrations';
    throws(fn () => (new CareerMigrator(career_db(), 'dartiqo', 'dartiqo', $dir))->assertSafeTarget());
    $current = (string) career_db()->pdo()->query('SELECT DATABASE()')->fetchColumn();
    throws(fn () => (new CareerMigrator(career_db(), $current, $current, $dir))->assertSafeTarget());
});

test('migrace jsou idempotentní a evidované s checksumem', function (): void {
    $current = (string) career_db()->pdo()->query('SELECT DATABASE()')->fetchColumn();
    $ran = (new CareerMigrator(career_db(), $current, 'dartiqo', dirname(__DIR__, 2) . '/database/career/migrations'))->migrate();
    same([], $ran);
    ok((int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_schema_migrations')['n'] >= 2);
});

test('rozdělení migrace na příkazy ignoruje komentáře', function (): void {
    same(['CREATE TABLE a (x INT)', 'ALTER TABLE a ADD y INT'], CareerMigrator::statements("-- c\nCREATE TABLE a (x INT);\n-- d\nALTER TABLE a ADD y INT;\n"));
});

test('kariérní DB uživatel nemůže zapisovat do hlavní DB Dartiqo', function (): void {
    $e = throws(fn () => career_db()->query('INSERT INTO dartiqo.users (id) VALUES (1)'));
    ok(str_contains($e->getMessage(), 'denied'), 'čekám odepřený přístup, dostal: ' . $e->getMessage());
    throws(fn () => career_db()->fetch('SELECT id FROM dartiqo.users LIMIT 1'));
});

test('deterministická náhoda: stejný seed a klíč dávají stejné hodnoty', function (): void {
    $a = DeterministicRandom::for(42, 'x');
    $b = DeterministicRandom::for(42, 'x');
    $c = DeterministicRandom::for(43, 'x');
    $seqA = [$a->float(), $a->int(1, 100), $a->gaussian()];
    same($seqA, [$b->float(), $b->int(1, 100), $b->gaussian()]);
    ok($seqA[0] !== $c->float());
});

// ───────────── vytvoření kariéry ─────────────

test('vytvoření kariéry: virtuální datum, verze 1, hráč, kalendář a checkpoint', function (): void {
    $created = newCareer(USER_A);
    ok($created['created']);
    $state = $created['state'];
    same('2026-01-01', $state['career']['current_game_date']);
    same(2026, $state['career']['current_season']);
    same(1, $state['career']['state_version']);
    same('idle', $state['career']['game_status']);
    same('Testovací', $state['player']['first_name']);
    same(24, $state['player']['age']);
    same(false, $state['player']['tour_card']['holder']);
    same('preset', $state['player']['attributes']['source']);
    ok($state['season']['is_simulated'], 'bez referenčních dat má být kalendář simulovaný');
    ok($state['season']['tournaments'] > 50, 'kalendář má mít celý okruh');
    $r = row($created['id']);
    same(1, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_save_checkpoints WHERE career_id = ?', [(int) $r['id']])['n']);
    same(USER_A, (int) $r['user_id']);
});

test('validace průvodce odmítne chybné vstupy', function (): void {
    $e = throws(fn () => engine()->create(USER_A, ['first_name' => '', 'country' => 'cz', 'start_season' => 1999, 'ability_mode' => 'x']), 'validation');
    foreach (['first_name', 'last_name', 'country', 'start_season', 'ability_mode', 'age'] as $field) {
        ok(isset($e->context['fields'][$field]), "chybí chyba pole {$field}");
    }
    throws(fn () => newCareer(USER_A, ['first_name' => '<script>']), 'validation');
    throws(fn () => newCareer(USER_A, ['ability_mode' => 'custom', 'custom' => ['three_dart_average' => 500]]), 'validation');
});

test('vlastní schopnosti se propíší do atributů', function (): void {
    $c = newCareer(USER_A, ['ability_mode' => 'custom', 'custom' => ['three_dart_average' => 77.5, 'first9_average' => 82, 'checkout_pct' => 33]]);
    same(77.5, $c['state']['player']['attributes']['three_dart_average']);
    same('custom', $c['state']['player']['attributes']['source']);
});

test('statistiky Dartiqo: bez dostatku zápasů poctivě spadne na preset a poznamená to', function (): void {
    $c = newCareer(987654321, ['ability_mode' => 'dartiqo_stats']);
    $snapshot = $c['state']['player']['attributes']['source_snapshot'];
    same('insufficient_dartiqo_stats', $snapshot['fallback'] ?? null);
    same(0, $snapshot['dartiqo']['matches']);
});

test('opakované založení se stejným klíčem vrátí tutéž kariéru', function (): void {
    $key = 'create-' . bin2hex(random_bytes(6));
    $a = newCareer(USER_B, ['idempotency_key' => $key]);
    $b = newCareer(USER_B, ['idempotency_key' => $key]);
    ok($a['created'] && !$b['created']);
    same($a['id'], $b['id']);
});

test('uživatel může mít více nezávislých kariér', function (): void {
    $one = newCareer(USER_B, ['first_name' => 'První']);
    $two = newCareer(USER_B, ['first_name' => 'Druhá']);
    engine()->advance(USER_B, $one['id'], ['mode' => 'until', 'until' => '2026-01-03'], null);
    same('2026-01-03', engine()->state(USER_B, $one['id'])['career']['current_game_date']);
    same('2026-01-01', engine()->state(USER_B, $two['id'])['career']['current_game_date']);
    same(1, engine()->state(USER_B, $two['id'])['career']['state_version']);
    $ids = array_column(engine()->list(USER_B), 'id');
    ok(in_array($one['id'], $ids, true) && in_array($two['id'], $ids, true));
});

test('limit počtu kariér na uživatele', function (): void {
    for ($i = 0; $i < CareerEngine::MAX_CAREERS_PER_USER; $i++) {
        newCareer(900004);
    }
    throws(fn () => newCareer(900004), 'limit');
});

// ───────────── vlastnictví ─────────────

test('cizí kariéru nejde číst, posouvat, rozhodovat ani smazat', function (): void {
    $c = newCareer(USER_A);
    throws(fn () => engine()->state(USER_B, $c['id']), 'not_found');
    throws(fn () => engine()->advance(USER_B, $c['id'], ['mode' => 'day'], null), 'not_found');
    throws(fn () => engine()->decide(USER_B, $c['id'], 1, ['choice' => 'register'], null), 'not_found');
    throws(fn () => engine()->rename(USER_B, $c['id'], ['name' => 'Ukradeno'], null), 'not_found');
    throws(fn () => engine()->delete(USER_B, $c['id'], null), 'not_found');
    ok(!in_array($c['id'], array_column(engine()->list(USER_B), 'id'), true));
    same(1, engine()->state(USER_A, $c['id'])['career']['state_version'], 'cizí pokusy nesmí nic změnit');
    throws(fn () => engine()->state(USER_A, 'not-a-valid-id'), 'not_found');
});

// ───────────── virtuální čas ─────────────

test('kariéra se neposouvá s reálným časem (neaktivita)', function (): void {
    $c = newCareer(USER_A);
    $id = (int) row($c['id'])['id'];
    // Simulace roku nečinnosti: technické časy jdou do minulosti, herní stav musí zůstat.
    career_db()->query('UPDATE career_saves SET last_played_at = \'2020-01-01 00:00:00\', created_at = \'2020-01-01 00:00:00\' WHERE id = ?', [$id]);
    $state = engine()->state(USER_A, $c['id']);
    same('2026-01-01', $state['career']['current_game_date']);
    same(1, $state['career']['state_version']);
    same(0, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_events WHERE career_id = ? AND status <> \'pending\'', [$id])['n']);
});

test('posun o den zvýší datum a verzi a zapíše checkpoint', function (): void {
    $c = newCareer(USER_A);
    $r = engine()->advance(USER_A, $c['id'], ['mode' => 'day'], null);
    same('2026-01-02', $r['state']['career']['current_game_date']);
    same(2, $r['state_version']);
    same(1, $r['result']['days']);
    same(2, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_save_checkpoints WHERE career_id = ?', [(int) row($c['id'])['id']])['n']);
});

test('pokračovat se zastaví na první události vyžadující rozhodnutí', function (): void {
    $c = newCareer(USER_A);
    $r = engine()->advance(USER_A, $c['id'], ['mode' => 'next_event'], null);
    $pending = $r['state']['pending_decision'];
    ok($pending !== null, 'čekám rozhodnutí');
    same('registration', $pending['type']);
    same('awaiting_decision', $r['state']['career']['game_status']);
    same($pending['date'], $r['state']['career']['current_game_date']);
    // Všechny dřívější události jsou zpracované, žádná nezůstala za aktuálním datem.
    same([], (new CareerDiagnostics(career_db()))->problems());
});

test('během čekajícího rozhodnutí čas stojí', function (): void {
    $c = newCareer(USER_A);
    engine()->advance(USER_A, $c['id'], ['mode' => 'next_event'], null);
    $before = engine()->state(USER_A, $c['id'])['career'];
    throws(fn () => engine()->advance(USER_A, $c['id'], ['mode' => 'day'], null), 'decision_pending');
    same($before, engine()->state(USER_A, $c['id'])['career']);
});

test('registrace, zápas v turnaji a odstoupení', function (): void {
    $c = newCareer(USER_A);
    $state = engine()->advance(USER_A, $c['id'], ['mode' => 'next_event'], null)['state'];
    $reg = $state['pending_decision'];
    $tournamentId = $reg['tournament']['id'];
    $r = engine()->decide(USER_A, $c['id'], $reg['event_id'], ['choice' => 'register'], null);
    same('idle', $r['state']['career']['game_status']);
    same([$tournamentId], array_column($r['state']['registrations'], 'id'));
    ok($r['state']['finance']['balance'] < 500, 'startovné se strhne ze zůstatku');

    // Ostatní registrace odmítat, dokud nepřijde zápas v přihlášeném turnaji
    for ($i = 0; $i < 50; $i++) {
        $s = engine()->advance(USER_A, $c['id'], ['mode' => 'next_event'], null)['state'];
        $p = $s['pending_decision'];
        if ($p['type'] === 'round') {
            break;
        }
        engine()->decide(USER_A, $c['id'], $p['event_id'], ['choice' => 'decline'], null);
    }
    same('round', $p['type']);
    same($tournamentId, $p['tournament']['id']);
    ok($p['match'] !== null && $p['match']['opponent'] !== null, 'rozhodnutí ukazuje soupeře');
    same($p['tournament']['start_date'], $s['career']['current_game_date'], 'turnaj se neodehraje za zády uživatele');
    throws(fn () => engine()->decide(USER_A, $c['id'], $p['event_id'], ['choice' => 'nonsense'], null), 'validation');
    throws(fn () => engine()->advance(USER_A, $c['id'], ['mode' => 'day'], null), 'decision_pending');
    $done = engine()->decide(USER_A, $c['id'], $p['event_id'], ['choice' => 'withdraw'], null);
    same('idle', $done['state']['career']['game_status']);
    same('walkover', career_db()->fetch('SELECT status FROM career_matches WHERE id = ?', [$p['match']['id']])['status']);
    throws(fn () => engine()->decide(USER_A, $c['id'], $p['event_id'], ['choice' => 'withdraw'], null), 'not_awaiting');
});

test('nepřihlášené turnaje projdou bez zastavení a ve správném pořadí', function (): void {
    $c = newCareer(USER_A);
    $id = (int) row($c['id'])['id'];
    career_db()->query('UPDATE career_settings SET settings = ? WHERE career_id = ?', [json_encode(['stop_on' => ['registration' => false]]), $id]);
    $r = engine()->advance(USER_A, $c['id'], ['mode' => 'until', 'until' => '2026-06-30'], null);
    same('2026-06-30', $r['state']['career']['current_game_date']);
    $dates = array_column($r['result']['processed'], 'date');
    $sorted = $dates;
    sort($sorted);
    same($sorted, $dates, 'události mají jít chronologicky');
    ok(count($dates) > 10);
    same(0, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_events WHERE career_id = ? AND status = \'pending\' AND game_date <= \'2026-06-30\'', [$id])['n']);
});

test('posun k nejbližšímu turnaji skončí v den jeho začátku', function (): void {
    $c = newCareer(USER_A);
    $id = (int) row($c['id'])['id'];
    career_db()->query('UPDATE career_settings SET settings = ? WHERE career_id = ?', [json_encode(['stop_on' => ['registration' => false]]), $id]);
    $next = career_db()->fetch('SELECT MIN(start_date) AS d FROM career_tournaments WHERE career_id = ? AND start_date > \'2026-01-01\'', [$id])['d'];
    $r = engine()->advance(USER_A, $c['id'], ['mode' => 'next_tournament'], null);
    same($next, $r['state']['career']['current_game_date']);
});

test('neplatné posuny času se odmítnou', function (): void {
    $c = newCareer(USER_A);
    throws(fn () => engine()->advance(USER_A, $c['id'], ['mode' => 'until', 'until' => '2025-12-31'], null), 'validation');
    throws(fn () => engine()->advance(USER_A, $c['id'], ['mode' => 'until', 'until' => '2028-01-01'], null), 'validation');
    throws(fn () => engine()->advance(USER_A, $c['id'], ['mode' => 'week'], null), 'validation');
    throws(fn () => engine()->advance(USER_A, $c['id'], ['mode' => 'until', 'until' => '2026-02-30'], null), 'validation');
});

test('konec sezóny otevře další sezónu (kariéra nekončí rokem 2026)', function (): void {
    $c = newCareer(USER_A);
    $id = (int) row($c['id'])['id'];
    career_db()->query('UPDATE career_settings SET settings = ? WHERE career_id = ?', [json_encode(['stop_on' => ['registration' => false]]), $id]);
    engine()->advance(USER_A, $c['id'], ['mode' => 'until', 'until' => '2026-12-30'], null);
    $s = engine()->advance(USER_A, $c['id'], ['mode' => 'next_event'], null)['state'];
    same('season_end', $s['pending_decision']['type']);
    same('2026-12-31', $s['career']['current_game_date']);
    $n = engine()->decide(USER_A, $c['id'], $s['pending_decision']['event_id'], ['choice' => 'continue'], null);
    same(2027, $n['state']['career']['current_season']);
    same('2027-01-01', $n['state']['career']['current_game_date']);
    same(2027, $n['state']['season']['season']);
    same('completed', career_db()->fetch('SELECT status FROM career_seasons WHERE career_id = ? AND season = 2026', [$id])['status']);
});

test('vygenerovaný kalendář je deterministický a bez kolizí s majory', function (): void {
    $c = newCareer(USER_A);
    $id = (int) row($c['id'])['id'];
    $rows = career_db()->fetchAll('SELECT name, tier, start_date, end_date FROM career_tournaments WHERE career_id = ? ORDER BY start_date, name', [$id]);
    $majors = array_values(array_filter($rows, static fn ($r) => $r['tier'] === 'major'));
    foreach ($rows as $r) {
        if ($r['tier'] === 'major') {
            continue;
        }
        foreach ($majors as $m) {
            ok(!($r['start_date'] <= $m['end_date'] && $r['end_date'] >= $m['start_date']), "{$r['name']} koliduje s {$m['name']}");
        }
    }
    // Stejný seed → stejný kalendář
    $seed = (int) row($c['id'])['simulation_seed'];
    $other = newCareer(USER_A);
    $otherId = (int) row($other['id'])['id'];
    career_db()->query('DELETE FROM career_events WHERE career_id = ?', [$otherId]);
    career_db()->query('DELETE FROM career_tournaments WHERE career_id = ?', [$otherId]);
    career_db()->query('DELETE FROM career_seasons WHERE career_id = ?', [$otherId]);
    career_db()->query('UPDATE career_saves SET simulation_seed = ? WHERE id = ?', [$seed, $otherId]);
    $player = career_db()->fetch('SELECT * FROM career_players WHERE career_id = ? AND is_user = 1', [$otherId]);
    (new SeasonEngine(career_db()))->openSeason(row($other['id']), 2026, $player, '2026-01-01');
    $again = career_db()->fetchAll('SELECT name, tier, start_date, end_date FROM career_tournaments WHERE career_id = ? ORDER BY start_date, name', [$otherId]);
    same(array_map(fn ($r) => $r + ['city' => null], $rows), array_map(fn ($r) => $r + ['city' => null], $again));
});

// ───────────── autosave, souběh, idempotence ─────────────

test('stejný Idempotency-Key se zpracuje jen jednou', function (): void {
    $c = newCareer(USER_A);
    $first = engine()->advance(USER_A, $c['id'], ['mode' => 'day'], 'key-advance-0001');
    $second = engine()->advance(USER_A, $c['id'], ['mode' => 'day'], 'key-advance-0001');
    ok(!$first['replayed'] && $second['replayed']);
    same('2026-01-02', $second['state']['career']['current_game_date']);
    same(2, $second['state']['career']['state_version']);
    throws(fn () => engine()->advance(USER_A, $c['id'], ['mode' => 'until', 'until' => '2026-01-05'], 'key-advance-0001'), 'idempotency_mismatch');
});

test('zastaralá verze stavu (jiné zařízení) vrátí konflikt s aktuálním stavem', function (): void {
    $c = newCareer(USER_A);
    engine()->advance(USER_A, $c['id'], ['mode' => 'day', 'expected_version' => 1], null);
    $e = throws(fn () => engine()->advance(USER_A, $c['id'], ['mode' => 'day', 'expected_version' => 1], null), 'version_conflict');
    same(409, $e->status);
    same(2, $e->context['state']['career']['state_version']);
    same('2026-01-02', engine()->state(USER_A, $c['id'])['career']['current_game_date']);
});

test('chyba uprostřed operace nic neuloží (transakce)', function (): void {
    $c = newCareer(USER_A);
    $id = (int) row($c['id'])['id'];
    career_db()->query('DELETE FROM career_players WHERE career_id = ? AND is_user = 1', [$id]);
    $s = engine()->advance(USER_A, $c['id'], ['mode' => 'next_event'], null)['state'];
    throws(fn () => engine()->decide(USER_A, $c['id'], $s['pending_decision']['event_id'], ['choice' => 'register'], null), 'corrupt_save');
    $after = row($c['id']);
    same(2, (int) $after['state_version'], 'neúspěšné rozhodnutí nesmí zvednout verzi');
    same('awaiting_decision', $after['game_status']);
    ok(in_array('Chybí hráč uživatele.', array_column((new CareerDiagnostics(career_db()))->problems(), 'problem'), true));
});

test('uložená hra jde opustit a obnovit přesně v témže stavu', function (): void {
    $c = newCareer(USER_A);
    $mid = engine()->advance(USER_A, $c['id'], ['mode' => 'next_event'], null)['state'];
    // „Nové zařízení“: čistá instance enginu, jen z DB
    $restored = (new CareerEngine(career_db(), db()))->state(USER_A, $c['id']);
    same($mid['career'], $restored['career']);
    same($mid['pending_decision'], $restored['pending_decision']);
    same($mid['upcoming_events'], $restored['upcoming_events']);
});

test('přejmenování a smazání', function (): void {
    $c = newCareer(USER_A);
    same('Moje kariéra', engine()->rename(USER_A, $c['id'], ['name' => '  Moje   kariéra '], null)['state']['career']['name']);
    engine()->delete(USER_A, $c['id'], null);
    throws(fn () => engine()->state(USER_A, $c['id']), 'not_found');
    ok(!in_array($c['id'], array_column(engine()->list(USER_A), 'id'), true));
    same('deleted', row($c['id'])['status']);
});

// ───────────── import referenčních dat ─────────────

test('import: validní soubor, duplicitní opakování a označení zdroje', function (): void {
    $importer = new PdcDataImporter(career_db());
    $path = __DIR__ . '/fixtures/pdc-fixture.json';
    $dry = $importer->importFile($path, true);
    same('dry_run', $dry['status']);
    same(0, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM pdc_players')['n'], 'dry-run nic nezapíše');

    $r = $importer->importFile($path);
    same('completed', $r['status'], json_encode($r['errors']));
    same(3, $r['counts']['players']['inserted']);
    same(2, $r['counts']['editions']['inserted']);
    $p = career_db()->fetch('SELECT p.*, s.code FROM pdc_players p JOIN pdc_data_sources s ON s.id = p.source_id WHERE p.slug = \'fixture-player-three\'');
    same('test-fixture', $p['code']);
    same('incomplete', $p['verification_status']);
    same((int) $r['batch_id'], (int) $p['import_batch_id']);

    same('duplicate', $importer->importFile($path)['status']);
    same(3, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM pdc_players')['n']);
});

test('import: chybný soubor neuloží nic a zaloguje chyby', function (): void {
    $importer = new PdcDataImporter(career_db());
    $bad = json_encode([
        'schema' => 'dartiqo.pdc/1',
        'source' => ['code' => 'bad-source', 'name' => 'Bad'],
        'players' => [
            ['slug' => 'ok-player', 'first_name' => 'A', 'last_name' => 'B', 'country' => 'XXX'],
            ['slug' => 'ok-player', 'first_name' => 'A', 'last_name' => 'B'],
            ['slug' => 'Bad Slug', 'first_name' => '', 'last_name' => 'B', 'hand' => 'both'],
        ],
        'editions' => [['tournament' => 'missing', 'season' => 2026, 'name' => 'X', 'start_date' => '2026-02-02', 'end_date' => '2026-02-01']],
    ]);
    $r = $importer->import($bad, 'bad.json');
    same('failed', $r['status']);
    ok(count($r['errors']) >= 5, 'čekám víc chyb: ' . json_encode($r['errors']));
    same(0, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM pdc_players WHERE slug = \'ok-player\'')['n']);
    ok((int) career_db()->fetch('SELECT COUNT(*) AS n FROM pdc_import_errors WHERE batch_id = ?', [$r['batch_id']])['n'] >= 5);
    same('failed', $importer->import('{not json', 'broken.json')['status']);
});

test('kariéra se svět z importu zkopíruje, pozdější import ji nezmění', function (): void {
    // Kalendář 2027 je ve fixture → kariéra 2027 má referenční (nesimulovaný) kalendář
    $c = newCareer(USER_A, ['start_season' => 2027, 'start_level' => 'regional', 'difficulty' => 'legend']);
    $id = (int) row($c['id'])['id'];
    same(false, $c['state']['season']['is_simulated']);
    same('pdc_reference', $c['state']['season']['calendar_source']);
    same(2, $c['state']['season']['tournaments']);
    same(3, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_players WHERE career_id = ? AND origin = \'pdc_reference\'', [$id])['n']);
    $one = career_db()->fetch('SELECT p.*, a.three_dart_average, a.source FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id WHERE p.career_id = ? AND p.last_name = \'One\'', [$id]);
    same(92.5, (float) $one['three_dart_average']);
    same('pdc_stats', $one['source']);
    same(2027, (int) $one['tour_card_until']);
    same('generated_no_stats', career_db()->fetch('SELECT a.source FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id WHERE p.career_id = ? AND p.last_name = \'Three\'', [$id])['source']);

    // Q-School z fixture (kategorie q-school) je pro regionálního hráče přístupná, ProTour ne.
    $types = array_map(fn ($e) => $e['title'], $c['state']['upcoming_events']);
    ok(in_array('Registrace: Fixture Qualifier 2027', $types, true), json_encode($types));
    ok(!in_array('Registrace: Fixture Open 1', $types, true));

    // Aktualizace referenčních dat (jiný obsah) nesmí změnit rozehranou kariéru.
    $data = json_decode((string) file_get_contents(__DIR__ . '/fixtures/pdc-fixture.json'), true);
    $data['players'][0]['last_name'] = 'Renamed';
    $data['player_statistics'][0]['average'] = 70.0;
    $data['editions'][1]['start_date'] = '2027-03-01';
    $data['editions'][1]['end_date'] = '2027-03-01';
    $r = (new PdcDataImporter(career_db()))->import(json_encode($data), 'fixture-v2.json');
    same('completed', $r['status'], json_encode($r['errors']));
    // Řádek nese poslední dávku, proto se „aktualizují“ všichni hráči ze souboru; duplicity nevznikají.
    same(3, $r['counts']['players']['updated']);
    same(3, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM pdc_players')['n']);
    same('Renamed', career_db()->fetch('SELECT last_name FROM pdc_players WHERE slug = \'fixture-player-one\'')['last_name']);
    $after = career_db()->fetch('SELECT p.last_name, a.three_dart_average FROM career_players p JOIN career_player_attributes a ON a.career_player_id = p.id WHERE p.id = ?', [(int) $one['id']]);
    same('One', $after['last_name']);
    same(92.5, (float) $after['three_dart_average']);
    same('2027-02-15', career_db()->fetch('SELECT start_date FROM career_tournaments WHERE career_id = ? AND name = \'Fixture Open 1\'', [$id])['start_date']);
});

test('diagnostika najde osiřelou kariéru (uživatel v hlavní DB neexistuje)', function (): void {
    $c = newCareer(USER_A);
    $problems = (new CareerDiagnostics(career_db(), db()))->problems(1000);
    ok(in_array($c['id'], array_column(array_filter($problems, fn ($p) => str_contains($p['problem'], 'osiřelá')), 'career'), true));
});

test('kariéra nezapisuje do hlavní DB Dartiqo', function (): void {
    $before = db()->fetch('SELECT (SELECT COUNT(*) FROM users) AS u, (SELECT COUNT(*) FROM matches) AS m, (SELECT COALESCE(MAX(updated_at), \'\') FROM matches) AS mu');
    $c = newCareer(900003, ['ability_mode' => 'dartiqo_stats']);
    engine()->advance(900003, $c['id'], ['mode' => 'next_event'], null);
    $after = db()->fetch('SELECT (SELECT COUNT(*) FROM users) AS u, (SELECT COUNT(*) FROM matches) AS m, (SELECT COALESCE(MAX(updated_at), \'\') FROM matches) AS mu');
    same($before, $after);
});
