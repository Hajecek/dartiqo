<?php

declare(strict_types=1);

use App\Career\CareerEngine;
use App\Career\Engine\DartAI;
use App\Career\Engine\MatchSimulator;
use App\Career\Support\DeterministicRandom;

/** Fáze 2–4: turnaje, zápasy, žebříčky, Tour Card, sezóny, finance, trénink. */
const USER_W = 900100;

function autoDecline(string $publicId): void
{
    $id = (int) row($publicId)['id'];
    career_db()->query('UPDATE career_settings SET settings = ? WHERE career_id = ?', [json_encode(['stop_on' => ['registration' => false]]), $id]);
}

/** Dokonalý hráč: míří podle checkout cesty a vždy trefí. */
function perfectDart(array $match): array
{
    $me = $match['players'][$match['user_slot']];
    $left = 3 - count($match['visit']);
    [$s, $m] = DartAI::target((int) $me['remaining'], $left);

    return ['seq' => $match['next_seq'], 'dartId' => sprintf('%08x-0000-4000-a000-%012x', random_int(0, 0xffffffff), random_int(0, 0xffffffffffff)), 'dart' => ['segment' => $s, 'multiplier' => $m]];
}

/** Dojede k zápasu uživatele v prvním turnaji, kam se přihlásí (ostatní odmítne). */
function toFirstMatch(int $user, string $id): array
{
    for ($i = 0; $i < 80; $i++) {
        $s = engine()->advance($user, $id, ['mode' => 'next_event'], null)['state'];
        $p = $s['pending_decision'];
        if ($p['type'] === 'round') {
            return $s;
        }
        $choice = $p['type'] === 'registration' ? 'register' : ($p['type'] === 'season_end' ? 'continue' : 'withdraw');
        engine()->decide($user, $id, $p['event_id'], ['choice' => $choice], null);
    }
    throw new AssertionFailed('Zápas uživatele nepřišel.');
}

test('simulátor: stejný seed = stejný zápas, silnější hráč vyhrává častěji', function (): void {
    $mk = fn (float $avg, float $co) => ['three_dart_average' => $avg, 'checkout_pct' => $co, 'consistency' => 60, 'pressure' => 55, 'deciding_leg' => 55, 'per_leg_180' => 0.25, 'form' => 50, 'fatigue' => 0];
    $sim = new MatchSimulator();
    $a = $sim->simulate($mk(95, 40), $mk(90, 37), ['legs_to_win' => 6, 'sets_to_win' => 1], DeterministicRandom::for(5, 'm'));
    $b = $sim->simulate($mk(95, 40), $mk(90, 37), ['legs_to_win' => 6, 'sets_to_win' => 1], DeterministicRandom::for(5, 'm'));
    same($a, $b);
    ok(max($a['p1_legs'], $a['p2_legs']) === 6, 'first to 6');
    $wins = 0;
    for ($i = 0; $i < 400; $i++) {
        $wins += $sim->simulate($mk(97, 41), $mk(88, 35), ['legs_to_win' => 6, 'sets_to_win' => 1], DeterministicRandom::for(9, (string) $i))['winner'] === 0 ? 1 : 0;
    }
    ok($wins > 280 && $wins < 395, 'favorit vyhrál ' . $wins . ' z 400');
    $sets = $sim->simulate($mk(95, 40), $mk(95, 40), ['legs_to_win' => 3, 'sets_to_win' => 4], DeterministicRandom::for(2, 's'));
    same(4, max($sets['p1_sets'], $sets['p2_sets']));
});

test('svět: turnaje se odehrají, pavouk sedí a prize money je jen jednou', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'tour_card']);
    autoDecline($c['id']);
    $t0 = microtime(true);
    engine()->advance(USER_W, $c['id'], ['mode' => 'until', 'until' => '2026-03-31'], null);
    $elapsed = microtime(true) - $t0;
    ok($elapsed < 40, 'tři měsíce simulace trvaly ' . round($elapsed, 1) . ' s');
    $id = (int) row($c['id'])['id'];
    $done = career_db()->fetchAll('SELECT * FROM career_tournaments WHERE career_id = ? AND status = \'completed\'', [$id]);
    ok(count($done) >= 5, 'odehraných turnajů: ' . count($done));
    foreach ($done as $t) {
        ok($t['winner_player_id'] !== null, 'turnaj ' . $t['name'] . ' má vítěze');
        same(0, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_matches WHERE career_tournament_id = ? AND status IN (\'scheduled\', \'in_progress\')', [(int) $t['id']])['n']);
        // Vítěz finále je vítěz turnaje, každý vítěz kola hraje další kolo
        $rounds = career_db()->fetchAll('SELECT * FROM career_tournament_rounds WHERE career_tournament_id = ? ORDER BY round_no', [(int) $t['id']]);
        for ($r = 0; $r < count($rounds) - 1; $r++) {
            $winners = array_map('intval', array_column(career_db()->fetchAll('SELECT winner_id FROM career_matches WHERE round_id = ?', [(int) $rounds[$r]['id']]), 'winner_id'));
            $next = career_db()->fetchAll('SELECT player1_id, player2_id FROM career_matches WHERE round_id = ?', [(int) $rounds[$r + 1]['id']]);
            $players = array_values(array_filter(array_merge(array_column($next, 'player1_id'), array_column($next, 'player2_id'))));
            sort($winners);
            $players = array_map('intval', $players);
            sort($players);
            same($winners, $players, 'postupující do kola ' . ($r + 2));
        }
    }
    same(0, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM (SELECT tx_key FROM career_ranking_transactions WHERE career_id = ? GROUP BY tx_key HAVING COUNT(*) > 1) d', [$id])['n']);
    $protour = career_db()->fetch('SELECT COUNT(*) AS n FROM career_rankings WHERE career_id = ? AND ranking_system = \'protour_order_of_merit\'', [$id]);
    ok((int) $protour['n'] > 50, 'ProTour Order of Merit má hráče');
    // Opakované zpracování nic nezdvojí
    $before = career_db()->fetch('SELECT COUNT(*) AS n, SUM(amount) AS s FROM career_ranking_transactions WHERE career_id = ?', [$id]);
    engine()->world->tournaments->start(row($c['id']), (int) $done[0]['id'], '2026-03-31');
    same($before, career_db()->fetch('SELECT COUNT(*) AS n, SUM(amount) AS s FROM career_ranking_transactions WHERE career_id = ?', [$id]));
    $tx = career_db()->fetch('SELECT * FROM career_ranking_transactions WHERE career_id = ? AND career_tournament_id IS NOT NULL LIMIT 1', [$id]);
    ok(!engine()->world->rankings->credit($id, (int) $tx['career_player_id'], (int) $tx['career_tournament_id'], $tx['ranking_system'], $tx['result_key'], 999.0, '2026-03-31', null, $tx['tx_key']), 'stejná transakce se nepřipíše podruhé');
});

test('zápas v aplikaci: šipky, AI, autosave, obnova, idempotence a undo', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'tour_card', 'ability_mode' => 'professional']);
    $s = toFirstMatch(USER_W, $c['id']);
    $p = $s['pending_decision'];
    $r = engine()->decide(USER_W, $c['id'], $p['event_id'], ['choice' => 'play'], null);
    same('in_match', $r['state']['career']['game_status']);
    $matchId = $r['result']['match'];
    throws(fn () => engine()->advance(USER_W, $c['id'], ['mode' => 'day'], null), 'decision_pending');
    $m = engine()->match(USER_W, $c['id'], $matchId)['match'];
    same('in_progress', $m['status']);
    ok($m['active_slot'] === $m['user_slot'], 'po zahájení je na tahu uživatel (AI případně už hodila)');
    throws(fn () => engine()->match(USER_B, $c['id'], $matchId), 'not_found');

    // Mimo pořadí → 409
    throws(fn () => engine()->dart(USER_W, $c['id'], $matchId, ['seq' => $m['next_seq'] + 5, 'dartId' => '11111111-1111-4111-a111-111111111111', 'dart' => ['segment' => 20, 'multiplier' => 3]]), 'dart_sequence');
    // Neplatná šipka → 422
    throws(fn () => engine()->dart(USER_W, $c['id'], $matchId, ['seq' => $m['next_seq'], 'dartId' => '11111111-1111-4111-a111-111111111111', 'dart' => ['segment' => 21, 'multiplier' => 3]]), 'validation');
    // Undo vlastní šipky
    $d = perfectDart($m);
    $after = engine()->dart(USER_W, $c['id'], $matchId, $d)['match'];
    same($m['next_seq'] + 1, $after['next_seq']);
    $undo = engine()->undoDart(USER_W, $c['id'], $matchId)['match'];
    same($m['next_seq'], $undo['next_seq']);
    same($m['players'], $undo['players']);
    // Idempotence: stejné dartId podruhé nic nepřičte
    $d = perfectDart($undo);
    $once = engine()->dart(USER_W, $c['id'], $matchId, $d);
    $twice = engine()->dart(USER_W, $c['id'], $matchId, $d);
    ok($twice['result']['replayed']);
    same($once['match']['next_seq'], $twice['match']['next_seq']);

    // Dohrát zápas dokonalými šipkami; mezitím ověřit obnovu přehráním šipek
    $m = $twice['match'];
    for ($i = 0; $i < 600 && $m['status'] === 'in_progress'; $i++) {
        if ($i === 20) {
            $saved = $m;
            engine()->world->matches->rebuild($matchId);
            $restored = engine()->match(USER_W, $c['id'], $matchId)['match'];
            same($saved['players'], $restored['players'], 'stav po obnově ze šipek');
            same($saved['next_seq'], $restored['next_seq']);
        }
        $m = engine()->dart(USER_W, $c['id'], $matchId, perfectDart($m))['match'];
    }
    same('completed', $m['status']);
    $user = engine()->world->tournaments->userPlayer((int) row($c['id'])['id']);
    same((int) $user['id'], $m['winner_id'], 'dokonalý hráč vyhrál');
    $state = engine()->state(USER_W, $c['id']);
    same('idle', $state['career']['game_status']);
    same(null, $state['active_match_id']);
    ok($m['result']['p1']['average'] !== null && $m['result']['p2']['average'] !== null);
    $stored = (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_match_darts WHERE match_id = ?', [$matchId])['n'];
    same(count($m['darts']), $stored);
    throws(fn () => engine()->dart(USER_W, $c['id'], $matchId, perfectDart(['players' => [['remaining' => 501], ['remaining' => 501]], 'user_slot' => 0, 'visit' => [], 'next_seq' => $stored])), 'not_in_match');
});

test('rozehraný zápas jde dosimulovat z aktuálního skóre', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'tour_card']);
    $s = toFirstMatch(USER_W, $c['id']);
    $r = engine()->decide(USER_W, $c['id'], $s['pending_decision']['event_id'], ['choice' => 'play'], null);
    $matchId = $r['result']['match'];
    $m = engine()->match(USER_W, $c['id'], $matchId)['match'];
    for ($i = 0; $i < 9; $i++) {
        $m = engine()->dart(USER_W, $c['id'], $matchId, perfectDart($m))['match'];
    }
    $sim = engine()->decide(USER_W, $c['id'], $s['pending_decision']['event_id'], ['choice' => 'simulate'], null);
    same('idle', $sim['state']['career']['game_status']);
    $row = career_db()->fetch('SELECT status, mode, summary FROM career_matches WHERE id = ?', [$matchId]);
    same('completed', $row['status']);
    ok(json_decode($row['summary'], true)['resumed_from'] !== null, 'simulace navázala na rozehrané skóre');
});

test('Q-School rozdá Tour Card a konec sezóny posune svět', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'qschool']);
    $id = (int) row($c['id'])['id'];
    // Q-School: přihlásit, zápasy simulovat
    for ($i = 0; $i < 60; $i++) {
        $s = engine()->advance(USER_W, $c['id'], ['mode' => 'next_event'], null)['state'];
        $p = $s['pending_decision'];
        $q = career_db()->fetch('SELECT status FROM career_tournaments WHERE career_id = ? AND tier = \'qschool\'', [$id]);
        if ($q['status'] === 'completed') {
            break;
        }
        $choice = match ($p['type']) { 'registration' => str_contains($p['title'], 'Qualifying') ? 'register' : 'decline', 'round' => 'simulate', default => 'continue' };
        engine()->decide(USER_W, $c['id'], $p['event_id'], ['choice' => $choice], null);
    }
    same('completed', career_db()->fetch('SELECT status FROM career_tournaments WHERE career_id = ? AND tier = \'qschool\'', [$id])['status']);
    $holders = (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_players WHERE career_id = ? AND tour_card_until >= 2026', [$id])['n'];
    ok($holders >= 8, 'držitelů karty po Q-School: ' . $holders);
    ok(career_db()->fetch('SELECT 1 FROM career_news WHERE career_id = ? AND type = \'tour_card\'', [$id]) !== null, 'zpráva o Tour Card');

    // Zbytek sezóny bez zastavování
    autoDecline($c['id']);
    for ($i = 0; $i < 400; $i++) {
        $s = engine()->state(USER_W, $c['id']);
        $p = $s['pending_decision'];
        if ($p !== null && $p['type'] === 'season_end') {
            break;
        }
        if ($p !== null) {
            engine()->decide(USER_W, $c['id'], $p['event_id'], ['choice' => $p['type'] === 'round' ? 'simulate' : 'decline'], null);
            continue;
        }
        engine()->advance(USER_W, $c['id'], ['mode' => 'next_event'], null);
    }
    same('season_end', $p['type']);
    $talentsBefore = (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_players WHERE career_id = ?', [$id])['n'];
    $n = engine()->decide(USER_W, $c['id'], $p['event_id'], ['choice' => 'continue'], null);
    same(2027, $n['state']['career']['current_season']);
    ok(career_db()->fetch('SELECT 1 FROM career_season_summaries WHERE career_id = ? AND season = 2026', [$id]) !== null, 'shrnutí sezóny');
    ok((int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_players WHERE career_id = ?', [$id])['n'] > $talentsBefore, 'noví talenti');
    $holders2027 = (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_players WHERE career_id = ? AND status = \'active\' AND tour_card_until >= 2027', [$id])['n'];
    ok($holders2027 > 20 && $holders2027 <= 160, 'držitelů karty pro 2027: ' . $holders2027);
    same(0, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_events WHERE career_id = ? AND status = \'pending\' AND game_date < ?', [$id, $n['state']['career']['current_game_date']])['n']);
});

test('trénink jednou denně, vybavení jednou, sponzor a finance', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'regional']);
    $before = engine()->state(USER_W, $c['id']);
    $t = engine()->train(USER_W, $c['id'], ['focus' => 'scoring', 'intensity' => 'normal'], null);
    ok($t['state']['player']['attributes']['three_dart_average'] > $before['player']['attributes']['three_dart_average'], 'trénink zlepšil průměr');
    ok($t['state']['player']['attributes']['fatigue'] > 0, 'trénink unaví');
    same($before['finance']['balance'] - 40, $t['state']['finance']['balance']);
    throws(fn () => engine()->train(USER_W, $c['id'], ['focus' => 'finishing'], null), 'already_trained');
    throws(fn () => engine()->train(USER_W, $c['id'], ['focus' => 'magic'], null), 'validation');
    engine()->buyEquipment(USER_W, $c['id'], ['item' => 'darts'], null);
    throws(fn () => engine()->buyEquipment(USER_W, $c['id'], ['item' => 'darts'], null), 'already_owned');
    throws(fn () => engine()->buyEquipment(USER_W, $c['id'], ['item' => 'coach'], null), 'insufficient_funds');
    $id = (int) row($c['id'])['id'];
    $sid = career_db()->insert('career_sponsors', ['career_id' => $id, 'name' => 'Test Sponsor', 'tier' => 'local', 'monthly_amount' => 100, 'status' => 'offered', 'offered_on' => '2026-01-01']);
    engine()->sponsor(USER_W, $c['id'], $sid, ['choice' => 'accept'], null);
    throws(fn () => engine()->sponsor(USER_W, $c['id'], $sid, ['choice' => 'accept'], null), 'not_available');
    autoDecline($c['id']);
    engine()->advance(USER_W, $c['id'], ['mode' => 'until', 'until' => '2026-02-02'], null);
    $f = engine()->queries->finance(USER_W, $c['id']);
    ok(($f['by_type']['sponsor'] ?? 0) >= 100, 'sponzor zaplatil');
    same(round(array_sum($f['by_type']), 2), round($f['balance'], 2), 'zůstatek = součet transakcí');
    throws(fn () => engine()->queries->finance(USER_A, $c['id']), 'not_found');
});

test('obrazovky: žebříčky, hráči, profil s H2H, pavouk, zprávy', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'tour_card']);
    $s = toFirstMatch(USER_W, $c['id']);
    engine()->decide(USER_W, $c['id'], $s['pending_decision']['event_id'], ['choice' => 'simulate'], null);
    $opp = $s['pending_decision']['match']['opponent']['id'];
    $profile = engine()->queries->player(USER_W, $c['id'], $opp);
    same(1, $profile['head_to_head']['played']);
    $r = engine()->queries->rankings(USER_W, $c['id'], 'protour_order_of_merit');
    ok($r['total'] >= 0 && $r['page'] === 1);
    throws(fn () => engine()->queries->rankings(USER_W, $c['id'], 'nope'), 'validation');
    $players = engine()->queries->players(USER_W, $c['id'], '', 'tour_card');
    ok($players['total'] >= 1);
    $tid = $s['pending_decision']['tournament']['id'];
    $t = engine()->queries->tournament(USER_W, $c['id'], $tid);
    ok(count($t['rounds']) >= 1 && count($t['rounds'][0]['matches']) >= 1);
    throws(fn () => engine()->queries->tournament(USER_A, $c['id'], $tid), 'not_found');
    ok(engine()->queries->news(row($c['id'])) !== []);
});

test('katalog: úroveň turnaje podle kategorie, názvu a série', function (): void {
    $tier = [App\Career\Engine\SeasonEngine::class, 'tierFor'];
    same('european', $tier('pro_tour', 'Poland Darts Open', 'European Tour'));
    same('protour', $tier('pro_tour', 'Players Championship 7', 'Players Championship'));
    same('major', $tier('premier_ranked', 'Players Championship Finals'));
    same('major', $tier('premier_ranked', 'European Championship'));
    same('major', $tier('world_series_global', 'Bahrain Darts Masters', 'World Series of Darts'));
    same('regional', $tier('affiliate', 'ANZ Premier League'));
    same('development', $tier('youth', 'World Youth Championship'));
    same('qschool', $tier('qualification', 'UK Q-School'));
    same('challenge', $tier('secondary_tour', 'Challenge Tour 3', 'Challenge Tour'));
    same('womens', $tier('women_tour', 'Women’s World Matchplay'));
});
