<?php

declare(strict_types=1);

/** Denní plán úloh, sběr z dartscores, potvrzení listin a chod sezóny. Všechna data jsou smyšlená, síť se nevolá. */

use App\Fantasy\Data\CalendarFileProvider;
use App\Fantasy\Data\FixtureProvider;
use App\Fantasy\Data\SeasonCalendarImporter;
use App\Fantasy\Support\Clock;

/** Karta zápasu ve tvaru stránky dartscores; $score null = teprve se bude hrát. @param array{0: int, 1: int}|null $score */
function ds_card(int $id, string $a, string $b, ?array $score, string $day, string $time = '', string $round = 'Last 64'): string
{
    $links = '<a class="darts-player-name-link" href="/players/a">' . $a . '</a><a class="darts-player-name-link" href="/players/b">' . $b . '</a>';
    if ($score === null) {
        return '<article class="darts-match-card"><div class="darts-match-context"> <strong>' . $day . '</strong> <span>' . $time . ' UK</span> </div><span class="darts-status upcoming">UPCOMING</span>' . $links . '</article>';
    }
    $st = json_encode(['match_id' => $id, 'stats' => ['average_home' => '95.50', 'average_away' => '90.10', 'home_180s' => '2', 'away_180s' => '1', 'home_checkout_100_plus' => '0', 'away_checkout_100_plus' => '0',
        'home_high_checkout' => '84', 'away_high_checkout' => '60', 'home_checkout_accuracy' => '40%', 'away_checkout_accuracy' => '30%']]);

    return '<span class="round-divider-label">' . $round . '</span><article class="darts-match-card is-final"><div class="darts-match-context"> <strong>' . $day . '</strong> </div><span class="darts-status final">RESULT</span>' . $links
        . '<div class="darts-score" aria-label="' . "$a $score[0], $b $score[1]" . '"></div><details data-match-share="' . htmlspecialchars((string) $st, ENT_QUOTES) . '"></details><details data-match-visits-id="' . $id . '"></details></article>';
}

test('CRON: denní a týdenní úlohy běží jednou v daný čas místního pásma a zmeškané se doženou', function (): void {
    seed_world();
    $db = fantasy_db();
    $t = fixture_tournament('2099:daily_open', 'Daily Open', '2099-07-10');
    $db->query("UPDATE pro_tournaments SET status = 'IN_PROGRESS', fantasy_eligible = 1, category = 'EUROPEAN_TOUR', end_date = '2099-07-12' WHERE id = ?", [$t['id']]);
    $count = static fn (string $type): int => (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_sync_jobs WHERE job_type = ?', [$type])['c'];
    $at = static function (string $utc) use ($db): void {
        Clock::freeze($utc);
        f()->scheduler()->tick();
        $db->query("UPDATE fantasy_sync_jobs SET status = 'SUCCEEDED' WHERE status = 'QUEUED'");
    };
    $at('2099-07-11 03:59:00'); // první spuštění dožene včerejší termín
    same(1, $count('sync_dartscores'));
    $at('2099-07-11 04:01:00'); // 6:01 v Praze (letní čas)
    same(2, $count('sync_dartscores'));
    $at('2099-07-11 20:00:00');
    same(2, $count('sync_dartscores'), 'podruhé týž den ne');
    $at('2099-07-12 09:30:00');
    same(3, $count('sync_dartscores'), 'server v šest ráno neběžel');
    // Po skončení se uzavření zkouší každý den, dokud turnaj není COMPLETED
    $at('2099-07-13 08:00:00');
    $at('2099-07-14 08:00:00');
    same(2, $count('verify_completed_tournament'));
    $db->query("UPDATE pro_tournaments SET status = 'COMPLETED' WHERE id = ?", [$t['id']]);
    $at('2099-07-15 08:00:00');
    same(2, $count('verify_completed_tournament'));
    same(2, $count('sync_pdc_rankings'), 'týdenní úloha: dohnané pondělí 6. 7. a pondělí 13. 7.');
    same(0, $count('sync_season_calendar'), 'v ročníku už nic nezačne, placený kalendář se neptá');
    Clock::freeze(null);
});

test('dartscores v CRONu: stáhne jen nové zápasy, los doplní účast a začátek; druhý zdroj výsledek ověří', function (): void {
    seed_world();
    $db = fantasy_db();
    Clock::freeze('2026-02-21 05:00:00');
    $t = fixture_tournament('2026:daily_open', 'Daily Open', '2026-02-20');
    $db->query("UPDATE pro_tournaments SET status = 'SCHEDULED', season = 2026, category = 'EUROPEAN_TOUR', end_date = '2026-02-22', fantasy_eligible = 1 WHERE id = ?", [$t['id']]);
    $tid = (int) $t['id'];
    $page = ds_card(11, 'Testa Alpha', 'Testo Bravo', [6, 3], 'Fri 20 Feb');
    $calls = [];
    $http = static function (string $url) use (&$page, &$calls): array {
        $calls[] = $url;

        return match (true) {
            str_contains($url, 'sitemap') => ['status' => 200, 'body' => '<urlset><url><loc>https://dartscores.co.uk/events/2026/daily-open</loc></url></urlset>'],
            str_ends_with($url, '/events/2026/daily-open') => ['status' => 200, 'body' => $page],
            str_contains($url, 'match-visits') => ['status' => 200, 'body' => '{"legs":[]}'],
            default => ['status' => 404, 'body' => ''],
        };
    };
    $r = f()->dartScores($http)->run($tid);
    same([true, 1, 1], [$r['published'], $r['new'], $r['results']['created']]);
    same('IN_PROGRESS', $db->fetch('SELECT status s FROM pro_tournaments WHERE id = ?', [$tid])['s']);
    ok($db->fetch("SELECT 1 FROM fantasy_sync_jobs WHERE job_type = 'calculate_fantasy_points' AND status = 'QUEUED'") !== null, 'body se přepočítají');
    same(null, $db->fetch("SELECT 1 FROM fantasy_sync_jobs WHERE job_type = 'sync_match_statistics'"), 'placené statistiky se nezařadí');
    $imports = (int) $db->fetch('SELECT COUNT(*) c FROM pro_data_imports')['c'];
    $calls = [];
    same(0, f()->dartScores($http)->run($tid)['new'], 'nic nového');
    same(2, count($calls), 'jen mapa webu a stránka turnaje, žádný zápas');
    same($imports, (int) $db->fetch('SELECT COUNT(*) c FROM pro_data_imports')['c'], 'ani záznam o importu');
    $page .= ds_card(12, 'Testo Bravo', 'Testa Alpha', [6, 5], 'Sat 21 Feb', '', 'Last 32');
    $calls = [];
    same(1, f()->dartScores($http)->run($tid)['new']);
    same(1, count(preg_grep('/match=/', $calls)), 'průběh legů jen u nového zápasu');

    // Darts API uvádí totéž skóre bez statistik: dvě různé feed skupiny výsledek potvrdí
    same(0, (int) $db->fetch("SELECT COUNT(*) c FROM pro_matches WHERE verification_status = 'VERIFIED'")['c']);
    $other = new FixtureProvider([], 'openai_web_search');
    $url = ['https://dartsorakel.com/match/11'];
    $other->set('results:2026:daily_open', fx_results([fx_match(fx_player('Testa Alpha', 6), fx_player('Testo Bravo', 3), 'PLAYER_A', $url)], 'Daily Open', '2026-02-20'), $url);
    f()->collector()->collectMatchResults($tid, $other);
    $m = $db->fetch("SELECT * FROM pro_matches WHERE external_ref = '11'");
    same(['VERIFIED', 'CORROBORATED'], [$m['verification_status'], $m['verification_method']]);
    same(2, (int) $db->fetch("SELECT maximums_180 n FROM pro_match_statistics WHERE match_id = ? AND player_id = ?", [$m['id'], $m['player_a_id']])['n'], 'statistiky zůstaly');
    // Jiné skóre se za potvrzení nepočítá
    $other->set('results:2026:daily_open', fx_results([fx_match(fx_player('Testo Bravo', 6), fx_player('Testa Alpha', 2), 'PLAYER_A', $url, 'PLAYED', 11, 'LAST_32')], 'Daily Open', '2026-02-20'), $url);
    f()->collector()->collectMatchResults($tid, $other);
    ok($db->fetch("SELECT verification_status v FROM pro_matches WHERE external_ref = '12'")['v'] !== 'VERIFIED');

    // Výpadek webu je dočasná chyba, chybějící stránka ne
    $x = throws(fn () => f()->dartScores(static fn (string $u): array => ['status' => 503, 'body' => ''])->run($tid), App\Fantasy\Data\ProviderUnavailable::class);
    same(true, $x->retryable);
    same(false, f()->dartScores(static fn (string $u): array => ['status' => 404, 'body' => ''])->run($tid)['published']);
    Clock::freeze(null);
});

test('startovní listina: los z dartscores, potvrzení jedním klikem a další sběr ho nezruší', function (): void {
    $w = game_world(2);
    $db = fantasy_db();
    Clock::freeze('2099-03-08 06:00:00');
    $tid = $w['tournaments'][0];
    $db->query("UPDATE pro_tournaments SET category = 'EUROPEAN_TOUR', first_match_at = NULL WHERE id = ?", [$tid]);
    $db->query('DELETE FROM pro_tournament_entries');
    f()->gameweeks()->publish($w['gws'][0]);
    same('2099-03-11 23:30:00', $db->fetch('SELECT deadline_at d FROM fantasy_gameweeks WHERE id = ?', [$w['gws'][0]])['d'], 'bez času prvního zápasu platí půlnoc');
    $day = (new DateTimeImmutable('2099-03-12'))->format('D j M');
    $page = ds_card(0, 'Testa Alpha', 'Testo Bravo', null, $day, '12:30') . ds_card(0, 'Elite 1', 'Elite 2', null, $day, '11:45');
    $http = static fn (string $u): array => str_contains($u, 'gw-open-1') ? ['status' => 200, 'body' => $page] : (str_contains($u, 'sitemap') ? ['status' => 200, 'body' => '<loc>https://dartscores.co.uk/events/2099/gw-open-1</loc>'] : ['status' => 404, 'body' => '']);
    f()->dartScores($http)->run($tid);
    same('2099-03-12 11:45:00', $db->fetch('SELECT first_match_at f FROM pro_tournaments WHERE id = ?', [$tid])['f']);
    same('2099-03-12 11:15:00', $db->fetch('SELECT deadline_at d FROM fantasy_gameweeks WHERE id = ?', [$w['gws'][0]])['d'], 'uzávěrka podle začátku prvního zápasu');
    $list = (new App\Fantasy\Data\EntryLists($db))->pending();
    ok(count($list) === 1 && $list[0]['listed'] >= 2 && str_contains(strtolower($list[0]['sources']), 'dartscores'));
    $n = ga()->approveEntryList(7, $tid, '');
    same($list[0]['pending'], $n);
    ok(str_contains(audits('entry_list.approve')[0]['reason'] ?? '', 'zdroj listiny'));
    same([], (new App\Fantasy\Data\EntryLists($db))->pending());
    // Tentýž údaj z dalšího sběru schválení nezruší
    $doc = ['code' => '2099:gw_open_1', 'url' => 'https://dartscores.co.uk/events/2099/gw-open-1', 'format' => 'LEGS', 'matches' => [], 'entrants' => ['Testa Alpha', 'Testo Bravo']];
    f()->collector()->collectEntryList($tid, new App\Fantasy\Data\DartScoresFileProvider($doc));
    same(0, (int) $db->fetch("SELECT COUNT(*) c FROM pro_tournament_entries WHERE tournament_id = ? AND (verification_status <> 'VERIFIED' OR status <> 'CONFIRMED')", [$tid])['c']);
    Clock::freeze(null);
});

test('Players Championship se otevře bez listiny pro držitele Tour Card; zmeškané kolo neblokuje další', function (): void {
    $w = game_world(3, 2);
    $db = fantasy_db();
    Clock::freeze('2099-03-01 06:00:00');
    $db->query('DELETE FROM pro_tournament_entries');
    foreach ($w['gws'] as $g) {
        f()->gameweeks()->publish($g);
    }
    ok(!f()->readiness()->check($w['gws'][0])['ready'], 'nikdo nemá Tour Card');
    $db->query("UPDATE pro_players SET has_tour_card = 1 WHERE slug LIKE 'gw-%'");
    same([true, []], array_values(array_intersect_key(f()->readiness()->check($w['gws'][0]), ['ready' => 1, 'reasons' => 1])));
    $db->query("UPDATE pro_tournaments SET verification_status = 'PROVISIONAL' WHERE id = ?", [$w['tournaments'][0]]);
    f()->gameweeks()->tick();
    same(['UPCOMING', 'UPCOMING'], array_column($db->fetchAll('SELECT status FROM fantasy_gameweeks ORDER BY sequence'), 'status'), 'bez ověřeného termínu se kolo neotevře a další čeká');
    Clock::freeze('2099-03-12 13:00:00');
    f()->gameweeks()->tick();
    same(['UPCOMING', 'OPEN'], array_column($db->fetchAll('SELECT status FROM fantasy_gameweeks ORDER BY sequence'), 'status'));
    ok($db->fetch("SELECT 1 FROM fantasy_admin_alerts WHERE code = 'GAMEWEEK_MISSED'") !== null);
    same('UNCONFIRMED', $db->fetch('SELECT entry_status s FROM fantasy_gameweek_players WHERE gameweek_id = ? LIMIT 1', [$w['gws'][1]])['s'], 'účast se nedomýšlí');
    Clock::freeze(null);
});

test('sezóna: příprava z kalendáře, kola, posun termínu, nový turnaj na konci a přechod na další ročník', function (): void {
    $season = seed_world();
    $db = fantasy_db();
    Clock::freeze('2098-12-19 10:00:00');
    $db->query("UPDATE fantasy_seasons SET status = 'DRAFT' WHERE id = ?", [$season['id']]);
    $pdc = 'https://www.pdc.tv/calendar';
    $second = 'https://dartsnews.com/calendar';
    $ev = static fn (string $n, string $c, ?string $s, ?string $e, array $src): array => ['name' => $n, 'category' => $c, 'start_date' => $s, 'end_date' => $e, 'city' => 'Testov', 'country' => 'ENG', 'timezone' => 'Europe/London',
        'series' => $c === 'PLAYERS_CHAMPIONSHIP' ? 'Players Championship' : null, 'sequence' => null, 'registration_deadline' => null, 'sources' => $src];
    $doc = ['season' => (int) $season['pro_season'], 'note' => '', 'tournaments' => [
        $ev('World Masters', 'MAJOR', '2099-01-27', '2099-01-31', [$pdc, $second]),
        $ev('Players Championship 1', 'PLAYERS_CHAMPIONSHIP', '2099-02-08', '2099-02-08', [$pdc, $second]),
        $ev('Players Championship 2', 'PLAYERS_CHAMPIONSHIP', '2099-02-09', '2099-02-09', [$pdc, $second]),
        $ev('Lone Open', 'EUROPEAN_TOUR', '2099-03-05', '2099-03-07', [$second]),
        $ev('World Darts Championship', 'MAJOR', null, null, [$pdc, $second]),
    ]];
    foreach ($doc['tournaments'] as $i => $_) {
        $doc['tournaments'][$i]['start_date'] = str_replace('2099', (string) $season['pro_season'], (string) $_['start_date']) ?: null;
        $doc['tournaments'][$i]['end_date'] = str_replace('2099', (string) $season['pro_season'], (string) $_['end_date']) ?: null;
    }
    $y = (string) $season['pro_season'];
    $old = f()->seasons->create('OLD', 'Předchozí', (int) $y - 1, ($y - 1) . '-01-28', $y . '-01-03', null);
    f()->seasons->setStatus((int) $old['id'], 'ACTIVE', null, 'test');
    $db->insert('fantasy_gameweeks', ['season_id' => $old['id'], 'sequence' => 1, 'name' => 'MS', 'status' => 'VERIFYING', 'ends_at' => $y . '-01-03 23:59:59']);
    $r = f()->planner()->prepare($doc);
    same([2, 2], [$r['created'], $r['published']], 'Masters a dvojice Players Championship; jeden zdroj ani neznámý termín kolo nezaloží');
    same('UPCOMING', f()->seasons->find((int) $season['id'])['status']);
    $r = f()->planner()->prepare($doc);
    same([0, 0], [$r['created'], $r['published']], 'opakování nic nezdvojí');
    // Posun termínu z obou zdrojů posune i uzávěrku
    $db->query("UPDATE pro_tournaments SET start_date = ?, end_date = ? WHERE name = 'World Masters'", [$y . '-01-28', $y . '-02-01']);
    f()->planner()->run();
    same($y . '-01-27 23:30:00', $db->fetch('SELECT deadline_at d FROM fantasy_gameweeks WHERE sequence = 1 AND season_id = ?', [$season['id']])['d']);
    // MS dostane termín: kolo přibude samo. Turnaj doprostřed sezóny jen ohlásí
    $db->query("UPDATE pro_tournaments SET start_date = ?, end_date = ?, verification_status = 'VERIFIED' WHERE name = 'World Darts Championship'", [$y . '-12-10', ($y + 1) . '-01-03']);
    f()->planner()->run();
    same('World Darts Championship', $db->fetch('SELECT name FROM fantasy_gameweeks WHERE season_id = ? ORDER BY sequence DESC LIMIT 1', [$season['id']])['name']);
    $db->query("UPDATE pro_tournaments SET verification_status = 'VERIFIED' WHERE name = 'Lone Open'");
    f()->planner()->run();
    same(3, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_gameweeks WHERE season_id = ?', [$season['id']])['c']);
    ok($db->fetch("SELECT 1 FROM fantasy_admin_alerts WHERE code = 'ROUND_MISSING'") !== null);
    same(($y + 1) . '-01-03', f()->seasons->find((int) $season['id'])['ends_on']);

    // Právě hrané MS patří k předchozímu ročníku, i když ho kalendář příštího roku uvádí
    $prev = fixture_tournament(($y - 1) . ':world_darts_championship', 'World Darts Championship', ($y - 1) . '-12-11');
    $db->query("UPDATE pro_tournaments SET season = ?, category = 'MAJOR' WHERE id = ?", [$y - 1, $prev['id']]);
    $dup = ['tournaments' => [$ev('World Championship', 'MAJOR', ($y - 1) . '-12-11', ($y) . '-01-03', [$pdc])]] + $doc;
    same([0, 1], array_values(array_intersect_key(f()->calendarImporter()->collect((int) $y, new CalendarFileProvider($dup)), ['created' => 1, 'kept' => 1])));

    // Přechod: nejdřív musí doběhnout aktivní ročník
    Clock::freeze($y . '-01-04 08:00:00');
    f()->planner()->run();
    same((int) $old['id'], (int) f()->seasons->current()['id'], 'kolo čeká na ověření');
    Clock::freeze($y . '-01-06 08:00:00');
    f()->planner()->run(); // po dvou dnech už prázdné kolo přechod nezdržuje
    same([(int) $season['id'], 'ACTIVE'], [(int) f()->seasons->current()['id'], f()->seasons->current()['status']]);
    same('FINISHED', f()->seasons->find((int) $old['id'])['status']);
    Clock::freeze(null);
});

test('kalendář 2027: 58 turnajů hlavní soutěže, každý termín ze dvou zdrojů, jen MS bez termínu', function (): void {
    $doc = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/database/fantasy/data/calendar-2027.json'), true, 512, JSON_THROW_ON_ERROR);
    $main = array_filter($doc['tournaments'], static fn (array $t): bool => in_array($t['category'], SeasonCalendarImporter::FANTASY_CATEGORIES, true));
    same([34, 15, 9], [count(array_filter($main, static fn (array $t): bool => $t['category'] === 'PLAYERS_CHAMPIONSHIP')), count(array_filter($main, static fn (array $t): bool => $t['category'] === 'EUROPEAN_TOUR')), count(array_filter($main, static fn (array $t): bool => $t['category'] === 'MAJOR'))]);
    same(['World Darts Championship'], array_values(array_column(array_filter($main, static fn (array $t): bool => $t['start_date'] === null), 'name')));
    foreach ($main as $t) {
        same(2, count(array_unique(array_map(static fn (string $u): ?string => f()->sources->feedGroupForUrl($u), $t['sources']))), $t['name']);
        ok(in_array($t['timezone'], DateTimeZone::listIdentifiers(), true), $t['timezone']);
    }
});
