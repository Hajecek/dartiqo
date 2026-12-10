<?php

declare(strict_types=1);

use App\Career\CareerEngine;
use App\Career\Engine\DartAI;
use App\Career\Engine\MatchSimulator;
use App\Career\Engine\SeasonEngine;
use App\Career\Support\DeterministicRandom;
use App\Career\Support\GameDate;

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

test('model návštěv: průměr, checkout a 180 odpovídají atributům hráče', function (): void {
    $mk = fn (float $avg, float $co, float $p) => ['three_dart_average' => $avg, 'checkout_pct' => $co, 'consistency' => 60, 'pressure' => 55, 'deciding_leg' => 55, 'per_leg_180' => $p, 'form' => 50, 'fatigue' => 0];
    $sim = new \App\Career\Engine\VisitSimulator();
    same($sim->simulate($mk(95, 40, .3), $mk(90, 37, .2), ['legs_to_win' => 6, 'sets_to_win' => 1], DeterministicRandom::for(5, 'v')), $sim->simulate($mk(95, 40, .3), $mk(90, 37, .2), ['legs_to_win' => 6, 'sets_to_win' => 1], DeterministicRandom::for(5, 'v')));
    foreach ([[70, 28], [95, 40]] as [$avg, $co]) {
        $sum = 0.0; $hit = 0; $att = 0;
        for ($i = 0; $i < 60; $i++) {
            $r = $sim->simulate($mk($avg, $co, .25), $mk($avg, $co, .25), ['legs_to_win' => 6, 'sets_to_win' => 1], DeterministicRandom::for(3, (string) $avg, (string) $i));
            $sum += $r['stats'][0]['average'];
            $hit += $r['stats'][0]['checkout_hits'];
            $att += $r['stats'][0]['checkout_attempts'];
        }
        ok(abs($sum / 60 - $avg) < 2.5, 'průměr ' . round($sum / 60, 1) . ' u hráče s ' . $avg);
        ok(abs($hit / $att * 100 - $co) < 5, 'checkout ' . round($hit / $att * 100, 1) . ' % u hráče s ' . $co);
    }
    $sets = $sim->simulate($mk(95, 40, .3), $mk(95, 40, .3), ['legs_to_win' => 3, 'sets_to_win' => 4], DeterministicRandom::for(2, 's'));
    same(4, max($sets['p1_sets'], $sets['p2_sets']));
    same($sets['p1_legs'] + $sets['p2_legs'], count($sets['timeline']));
});

test('obtížnost: měřítko síly podle úrovně hráče', function (): void {
    $f = new \App\Career\Engine\PlayerProfileFactory();
    ok(abs($f->strengthScale(55, 'normal') - 0.515) < 0.001, 'normal 55 = ' . $f->strengthScale(55, 'normal'));
    same(1.0, $f->strengthScale(55, 'legend'));
    same(0.15, $f->strengthScale(30, 'easy'));
    ok($f->strengthScale(42, 'easy') < $f->strengthScale(42, 'normal'), 'snadná slabší než normální i pro začátečníka');
    same(1.0, $f->strengthScale(100, 'hard'));
    $real = $f->derive(100, 106, 42, 0.35, DeterministicRandom::for(1, 'x'), 'pdc_stats');
    $top = $f->scale($real, 0.515);
    ok(abs($top['three_dart_average'] - 61.2) < 0.1, 'top ' . $top['three_dart_average']);
    same(100.0, (float) $top['source_snapshot']['real']['three_dart_average']);
    ok($f->scale($f->derive(90, 95, 38, 0.25, DeterministicRandom::for(1, 'y'), 'pdc_stats'), 0.515)['three_dart_average'] < $top['three_dart_average'], 'pořadí zachované');
    ok($top['pressure'] < $real['pressure'] - 20 && $top['consistency'] < $real['consistency'] - 20, 'mentální složky přepočtené: ' . $top['pressure'] . '/' . $top['consistency']);
    $low = $f->scale($f->derive(40, 42, 6, 0.0, DeterministicRandom::for(1, 'z'), 'generated'), 0.15);
    ok($low['checkout_pct'] >= 5 && $low['per_leg_180'] >= 0, 'nezáporné');
    same($real, $f->scale($real, 1.0));
});

test('obtížnost: nová kariéra má soupeře přepočtené, legenda skutečné', function (): void {
    $custom = ['ability_mode' => 'custom', 'custom' => ['three_dart_average' => 55, 'first9_average' => 60, 'checkout_pct' => 25]];
    $maxPdc = fn (int $cid): float => (float) career_db()->fetch('SELECT MAX(a.three_dart_average) AS m FROM career_player_attributes a JOIN career_players p ON p.id = a.career_player_id WHERE a.career_id = ? AND p.pdc_player_id IS NOT NULL', [$cid])['m'];
    $c = row(newCareer(900200, $custom + ['difficulty' => 'normal'])['id']);
    ok(abs((float) $c['strength_scale'] - 0.515) < 0.001, 'k = ' . $c['strength_scale']);
    ok($maxPdc((int) $c['id']) < 70, 'nejsilnější PDC ' . $maxPdc((int) $c['id']));
    same(55.0, (float) career_db()->fetch('SELECT a.three_dart_average AS a FROM career_player_attributes a JOIN career_players p ON p.id = a.career_player_id WHERE a.career_id = ? AND p.is_user = 1', [(int) $c['id']])['a']);
    $gen = new \App\Career\Engine\WorldGenerator(career_db(), new \App\Career\Engine\PlayerProfileFactory());
    $gen->generate((int) $c['id'], 7, 1, 'talent', 2027, 'test-talent', (float) $c['strength_scale']);
    $talent = career_db()->fetch('SELECT a.source_snapshot FROM career_player_attributes a WHERE a.career_id = ? ORDER BY a.career_player_id DESC LIMIT 1', [(int) $c['id']]);
    ok(isset(json_decode($talent['source_snapshot'], true)['real']), 'talent má skutečné hodnoty');
    $oppId = (int) career_db()->fetch('SELECT p.id FROM career_players p WHERE p.career_id = ? AND p.pdc_player_id IS NOT NULL ORDER BY p.id LIMIT 1', [(int) $c['id']])['id'];
    $detail = engine()->queries->player(900200, $c['public_id'], $oppId);
    ok($detail['attributes']['real']['three_dart_average'] > $detail['attributes']['three_dart_average'], 'profil ukazuje skutečný průměr');
    $genId = (int) career_db()->fetch('SELECT p.id FROM career_players p WHERE p.career_id = ? AND p.pdc_player_id IS NULL AND p.is_user = 0 ORDER BY p.id LIMIT 1', [(int) $c['id']])['id'];
    same(null, engine()->queries->player(900200, $c['public_id'], $genId)['attributes']['real'], 'fiktivní hráč nemá skutečnost PDC');
    $l = row(newCareer(900201, $custom + ['difficulty' => 'legend'])['id']);
    same(1.0, (float) $l['strength_scale']);
    ok($maxPdc((int) $l['id']) > $maxPdc((int) $c['id']) + 15, 'legenda ' . $maxPdc((int) $l['id']));
});

test('kalibrace: odhad na startu, po 3 dohraných zápasech se soupeři přepočtou podle skutečného průměru', function (): void {
    $maxPdc = fn (int $cid): float => (float) career_db()->fetch('SELECT MAX(a.three_dart_average) AS m FROM career_player_attributes a JOIN career_players p ON p.id = a.career_player_id WHERE a.career_id = ? AND p.pdc_player_id IS NOT NULL', [$cid])['m'];
    $userAvg = fn (int $cid): float => (float) career_db()->fetch('SELECT a.three_dart_average AS a FROM career_player_attributes a JOIN career_players p ON p.id = a.career_player_id WHERE a.career_id = ? AND p.is_user = 1', [$cid])['a'];
    $f = new \App\Career\Engine\PlayerProfileFactory();

    // Přímý přepočet na zadaný průměr odpovídá kariéře založené rovnou s tímto průměrem
    $c = row(newCareer(900210, ['ability_mode' => 'beginner', 'difficulty' => 'normal'])['id']);
    same('pending', $c['calibration']);
    $ref = row(newCareer(900211, ['ability_mode' => 'custom', 'custom' => ['three_dart_average' => 60, 'first9_average' => 64, 'checkout_pct' => 25], 'difficulty' => 'normal'])['id']);
    engine()->world->calibration->calibrate($c, 60.0, '2026-01-10');
    $c = row($c['public_id']);
    same('done', $c['calibration']);
    same($f->strengthScale(60, 'normal'), (float) $c['strength_scale']);
    same(60.0, $userAvg((int) $c['id']));
    ok(abs($maxPdc((int) $c['id']) - $maxPdc((int) $ref['id'])) < 1.5, 'po kalibraci ' . $maxPdc((int) $c['id']) . ' vs rovnou ' . $maxPdc((int) $ref['id']));
    ok(career_db()->fetch('SELECT 1 FROM career_news WHERE career_id = ? AND news_key = ?', [(int) $c['id'], 'calibration']) !== null, 'zpráva o kalibraci');
    // Podruhé už nic nepřepočítá
    $before = $maxPdc((int) $c['id']);
    engine()->world->calibration->calibrate($c, 90.0, '2026-01-11');
    same($before, $maxPdc((int) $c['id']));

    // Skutečné statistiky z Dartiqo a legenda se nekalibrují
    same(null, row(newCareer(900212, ['ability_mode' => 'beginner', 'difficulty' => 'legend'])['id'])['calibration']);

    // Celá cesta: tři dohrané zápasy v aplikaci spustí kalibraci podle hozených šipek
    $p = newCareer(900213, ['start_level' => 'tour_card', 'ability_mode' => 'beginner', 'difficulty' => 'normal']);
    $pid = (int) row($p['id'])['id'];
    $weak = $maxPdc($pid);
    for ($n = 0; $n < 3; $n++) {
        same('pending', row($p['id'])['calibration'], 'před ' . ($n + 1) . '. zápasem');
        $s = toFirstMatch(900213, $p['id']);
        $matchId = engine()->decide(900213, $p['id'], $s['pending_decision']['event_id'], ['choice' => 'play'], null)['result']['match'];
        $m = engine()->match(900213, $p['id'], $matchId)['match'];
        while ($m['status'] !== 'completed') {
            $m = engine()->dart(900213, $p['id'], $matchId, perfectDart($m))['match'];
        }
    }
    same('done', row($p['id'])['calibration']);
    ok($userAvg($pid) > 90, 'dokonalý hráč má průměr ' . $userAvg($pid));
    ok($maxPdc($pid) > $weak + 20, 'soupeři zesílili z ' . $weak . ' na ' . $maxPdc($pid));
});

test('úroveň: náhled statistik z Dartiqo před založením kariéry', function (): void {
    $p = engine()->abilityPreview(900220);
    same(0, $p['matches']);
    same(false, $p['usable']);
    same(\App\Career\Engine\PlayerProfileFactory::MIN_MATCHES, $p['needed']);
    same(null, $p['average']);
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
    $f = engine()->forecast(USER_W, $c['id'], $matchId)['forecast'];
    ok($f['win_probability'] >= 0 && $f['win_probability'] <= 1 && $f['resumed'], 'předpověď z rozehraného stavu');
    ok(abs(array_sum(array_column($f['outcomes'], 'probability')) - 1) < 0.01, 'pravděpodobnosti výsledků dají 1');
    $sim = engine()->decide(USER_W, $c['id'], $s['pending_decision']['event_id'], ['choice' => 'simulate'], null);
    same('idle', $sim['state']['career']['game_status']);
    $row = career_db()->fetch('SELECT status, mode, summary FROM career_matches WHERE id = ?', [$matchId]);
    same('completed', $row['status']);
    $summary = json_decode($row['summary'], true);
    ok($summary['resumed'] === true && $summary['model'] === 'visit-v1', 'simulace navázala na rozehrané skóre');
    $view = engine()->match(USER_W, $c['id'], $matchId)['match'];
    ok(count($view['simulation']['legs']) === $view['result']['p1']['legs'] + $view['result']['p2']['legs'], 'každý leg je v průběhu zápasu');
    ok($view['simulation']['p1']['darts'] + $view['simulation']['p2']['darts'] >= 9, 'statistiky zahrnují odehrané šipky');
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
    same('world_series', $tier('world_series_global', 'Bahrain Darts Masters', 'World Series of Darts'));
    same('world_series', $tier('world_series_global', 'Nordic Darts Masters', 'World Series of Darts'));
    same('major', $tier('premier_invitational', 'World Series of Darts Finals'));
    same('regional', $tier('affiliate', 'ANZ Premier League'));
    same('development', $tier('youth', 'World Youth Championship'));
    same('qschool', $tier('qualification', 'UK Q-School'));
    same('challenge', $tier('secondary_tour', 'Challenge Tour 3', 'Challenge Tour'));
    same('womens', $tier('women_tour', 'Women’s World Matchplay'));
});

test('formáty: skupiny po koších, kruhový rozpis večerů, osmifinále ze skupin', function (): void {
    $S = App\Career\Engine\TournamentStages::class;
    $groups = $S::groups(range(1, 32), DeterministicRandom::for(7, 'g'));
    same(8, count($groups));
    foreach ($groups as $g => $members) {
        same($g + 1, $members[0]); // nasazení 1–8 v různých skupinách
        ok($members[1] >= 9 && $members[1] <= 16 && $members[3] >= 25);
    }
    // Za 7 večerů se ve čtvrtfinále potká každá dvojice právě jednou
    $met = [];
    for ($n = 1; $n <= 7; $n++) {
        foreach ($S::nightPairs(range(1, 8), $n) as [$a, $b]) {
            $met[min($a, $b) . '-' . max($a, $b)] = ($met[min($a, $b) . '-' . max($a, $b)] ?? 0) + 1;
        }
    }
    same(28, count($met));
    same([1], array_values(array_unique($met)));
    // Druhá polovina (večery 9–15) znovu každý s každým, večery 8 a 16 podle tabulky
    $met = [];
    for ($n = 9; $n <= 15; $n++) {
        foreach ($S::nightPairs(range(1, 8), $n) as [$a, $b]) {
            $met[min($a, $b) . '-' . max($a, $b)] = ($met[min($a, $b) . '-' . max($a, $b)] ?? 0) + 1;
        }
    }
    same(28, count($met));
    same([1], array_values(array_unique($met)));
    same([false, true, false, true], [$S::isStandingsNight(7, 16), $S::isStandingsNight(8, 16), $S::isStandingsNight(9, 16), $S::isStandingsNight(16, 16)]);
    $table = [15, 14, 13, 12, 11, 10, 9, 8];
    same([[15, 8], [12, 11], [14, 9], [13, 10]], $S::nightPairs(range(1, 8), 8, 16, $table));
    same([[15, 8], [12, 11], [14, 9], [13, 10]], $S::nightPairs(range(1, 8), 16, 16, $table));
    $ko = $S::knockoutFromGroups([[1, 2], [3, 4], [5, 6], [7, 8]]);
    same([[1, 4], [5, 8], [3, 2], [7, 6]], $ko);
    same('groups', $S::structureFor(['winner' => 1, 'group_third' => 1]));
    same('league', $S::structureFor(['winner' => 1, 'night_winner_bonus' => 1]));
    same('knockout', $S::structureFor(['winner' => 1, 'last_16' => 1]));
});

/** Vloží do kariéry turnaj (kopie existujícího řádku) a odehraje ho celý. */
function playFormat(string $publicId, string $name, array $prize, string $start, string $end, array $extra = []): int
{
    $career = row($publicId);
    $db = career_db();
    $copy = $db->fetch('SELECT * FROM career_tournaments WHERE career_id = ? AND tier = \'major\' LIMIT 1', [(int) $career['id']]);
    unset($copy['id']);
    $tid = $db->insert('career_tournaments', array_merge($copy, [
        'name' => $name, 'tier' => 'major', 'structure' => 'knockout', 'status' => 'scheduled', 'start_date' => $start, 'end_date' => $end,
        'prize_money' => json_encode($prize), 'prize_simulated' => 0, 'is_ranking' => 1, 'field_size' => null, 'winner_player_id' => null,
        'pdc_edition_id' => null, 'entrants' => null,
    ], $extra));
    $te = engine()->world->tournaments;
    $te->start($career, $tid, $start);
    for ($i = 0; $i < 100; $i++) {
        $r = $db->fetch('SELECT id, scheduled_date FROM career_tournament_rounds WHERE career_tournament_id = ? AND status <> \'completed\' ORDER BY round_no LIMIT 1', [$tid]);
        if ($r === null) {
            break;
        }
        same('resolved', $te->playRound(row($publicId), (int) $r['id'], (string) $r['scheduled_date']));
    }

    return $tid;
}

test('Grand Slam: skupiny, postup dvou nejlepších a výplaty za 3. a 4. místo', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'amateur']);
    $prize = ['winner' => 200000, 'runner_up' => 100000, 'semi_final' => 60000, 'quarter_final' => 35000, 'last_16' => 20000, 'group_second' => 12500, 'group_third' => 5000];
    $tid = playFormat($c['id'], 'Grand Slam of Darts', $prize, '2026-11-14', '2026-11-22');
    $db = career_db();
    $t = $db->fetch('SELECT * FROM career_tournaments WHERE id = ?', [$tid]);
    same('groups', $t['structure']);
    same('completed', $t['status']);
    same(7, (int) $db->fetch('SELECT COUNT(*) AS n FROM career_tournament_rounds WHERE career_tournament_id = ?', [$tid])['n']);
    $te = engine()->world->tournaments;
    $tables = $te->groupTables($tid);
    same(8, count($tables));
    foreach ($tables as $table) {
        same(4, count($table));
        same(6, array_sum(array_column($table, 'played')) / 2);
        same(12, array_sum(array_column($table, 'points')));
    }
    $counts = array_count_values($te->results($tid));
    $expected = ['group_second' => 8, 'group_third' => 8, 'last_16' => 8, 'quarter_final' => 4, 'semi_final' => 2, 'runner_up' => 1, 'winner' => 1];
    ksort($expected);
    ksort($counts);
    same($expected, $counts, 'rozdělení výsledků');
    // Osmifinále hrají přesně první dva z každé skupiny
    $advanced = [];
    foreach ($tables as $table) {
        $advanced[] = $table[0]['player_id'];
        $advanced[] = $table[1]['player_id'];
    }
    $r16 = $db->fetchAll('SELECT m.player1_id, m.player2_id FROM career_matches m JOIN career_tournament_rounds r ON r.id = m.round_id WHERE m.career_tournament_id = ? AND r.result_key = \'last_16\'', [$tid]);
    $inR16 = array_merge(array_column($r16, 'player1_id'), array_column($r16, 'player2_id'));
    sort($advanced);
    sort($inR16);
    same($advanced, array_map('intval', $inR16));
    $sum = (float) $db->fetch('SELECT SUM(amount) AS s FROM career_ranking_transactions WHERE career_tournament_id = ? AND ranking_system = \'pdc_order_of_merit\'', [$tid])['s'];
    same(8 * 12500 + 8 * 5000 + 8 * 20000 + 4 * 35000 + 2 * 60000 + 100000 + 200000, (int) $sum);
});

test('Premier League: večery, tabulka, play-off, výplaty za místa a bonusy za večery', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'amateur']);
    $prize = ['winner' => 350000, 'runner_up' => 170000, 'semi_final' => 110000, 'fifth' => 95000, 'sixth' => 90000, 'seventh' => 85000, 'eighth' => 80000, 'night_winner_bonus' => 10000];
    $db = career_db();
    $before = (float) $db->fetch('SELECT SUM(a.career_earnings) AS s FROM career_player_attributes a JOIN career_players p ON p.id = a.career_player_id WHERE p.career_id = ?', [(int) row($c['id'])['id']])['s'];
    $tid = playFormat($c['id'], 'Premier League Darts', $prize, '2026-02-05', '2026-05-28');
    $t = $db->fetch('SELECT * FROM career_tournaments WHERE id = ?', [$tid]);
    same('league', $t['structure']);
    same('completed', $t['status']);
    same(8, (int) $t['entrants']);
    same(16 * 3 + 2, (int) $db->fetch('SELECT COUNT(*) AS n FROM career_tournament_rounds WHERE career_tournament_id = ?', [$tid])['n']);
    same('2026-05-21', $db->fetch('SELECT scheduled_date FROM career_tournament_rounds WHERE career_tournament_id = ? AND stage = \'night\' AND stage_no = 16 LIMIT 1', [$tid])['scheduled_date']);
    $te = engine()->world->tournaments;
    same(16, array_sum($te->nightWins($tid)));
    $table = $te->leagueTable($tid);
    same(8, count($table));
    same(16 * 12, array_sum(array_column($table, 'points')));
    // Večery 8 a 16 se párují podle tabulky po předchozích večerech (1.–8., 4.–5., 2.–7., 3.–6.)
    $nightMatches = $db->fetchAll('SELECT m.*, r.result_key, r.stage_no FROM career_matches m JOIN career_tournament_rounds r ON r.id = m.round_id WHERE m.career_tournament_id = ? AND r.stage = \'night\' ORDER BY r.stage_no, m.slot', [$tid]);
    $seeds = App\Career\Engine\TournamentStages::leagueSeeds(array_values(array_filter($nightMatches, static fn (array $m): bool => (int) $m['stage_no'] === 1 && $m['result_key'] === 'night_qf')));
    foreach ([8, 16] as $night) {
        $played = array_values(array_filter($nightMatches, static fn (array $m): bool => (int) $m['stage_no'] < $night));
        $points = [];
        foreach ($played as $m) {
            $w = (int) $m['winner_id'];
            $l = $w === (int) $m['player1_id'] ? (int) $m['player2_id'] : (int) $m['player1_id'];
            if ($m['result_key'] === 'night_final') {
                $points[$w] = ($points[$w] ?? 0) + 5;
                $points[$l] = ($points[$l] ?? 0) + 3;
            } elseif ($m['result_key'] === 'night_sf') {
                $points[$l] = ($points[$l] ?? 0) + 2;
            }
        }
        $order = array_column(App\Career\Engine\TournamentStages::table($seeds, $points, $played), 'player_id');
        $qf = array_map(static fn (array $m): array => [(int) $m['player1_id'], (int) $m['player2_id']],
            array_values(array_filter($nightMatches, static fn (array $m): bool => (int) $m['stage_no'] === $night && $m['result_key'] === 'night_qf')));
        same([[$order[0], $order[7]], [$order[3], $order[4]], [$order[1], $order[6]], [$order[2], $order[5]]], $qf, 'večer ' . $night . ' podle tabulky');
    }
    $results = $te->results($tid);
    same(['fifth', 'sixth', 'seventh', 'eighth'], array_map(static fn (array $r): string => $results[$r['player_id']], array_slice($table, 4)));
    // Play-off hraje top 4 z tabulky
    $sf = $db->fetchAll('SELECT m.player1_id, m.player2_id FROM career_matches m JOIN career_tournament_rounds r ON r.id = m.round_id WHERE m.career_tournament_id = ? AND r.stage = \'playoff\' AND r.result_key = \'semi_final\' ORDER BY m.slot', [$tid]);
    same([$table[0]['player_id'], $table[3]['player_id']], [(int) $sf[0]['player1_id'], (int) $sf[0]['player2_id']]);
    $after = (float) $db->fetch('SELECT SUM(a.career_earnings) AS s FROM career_player_attributes a JOIN career_players p ON p.id = a.career_player_id WHERE p.career_id = ?', [(int) row($c['id'])['id']])['s'];
    same(1250000, (int) round($after - $before), 'celý fond včetně bonusů');
});

test('Premier League od 2027: rozpis deseti hráčů na večery 1–15', function (): void {
    $S = App\Career\Engine\TournamentStages::class;
    same(15, count($S::TEN_PLAYER_NIGHTS));
    $out = [];
    $met = [];
    $lastOut = [];
    foreach ($S::TEN_PLAYER_NIGHTS as $n => [$sitting, $pairs]) {
        $playing = array_merge(...$pairs);
        sort($playing);
        same(array_values(array_diff(range(0, 9), $sitting)), $playing, 'večer ' . ($n + 1) . ': hraje osm, dva vynechávají');
        foreach ($sitting as $p) {
            $out[$p] = ($out[$p] ?? 0) + 1;
            ok(!isset($lastOut[$p]) || $n - $lastOut[$p] >= 4, 'vynechání aspoň čtyři večery od sebe');
            $lastOut[$p] = $n;
        }
        foreach ($pairs as [$a, $b]) {
            $met[min($a, $b) . '-' . max($a, $b)] = ($met[min($a, $b) . '-' . max($a, $b)] ?? 0) + 1;
        }
    }
    same(array_fill(0, 10, 3), array_values(array_replace(array_fill(0, 10, 0), $out)), 'každý vynechá 3 večery');
    same(45, count($met), 'každá dvojice se potká');
    ok(max($met) <= 2, 'nejvýš dvakrát');
    same([[101, 109], [104, 107], [105, 110], [106, 108]], $S::tenPlayerNightPairs(range(101, 110), 1));
    $rows = [['player_id' => 1], ['player_id' => 2], ['player_id' => 3]];
    same([1, 3, 2], array_column($S::withEliminated($rows, [2]), 'player_id'));
});

test('Premier League od 2027: 10 hráčů, vyřazení po 15. večeru, 16. večer osmička, finálový večer', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'amateur']);
    $prize = ['winner' => 350000, 'runner_up' => 170000, 'semi_final' => 110000, 'fifth' => 95000, 'sixth' => 90000, 'seventh' => 85000, 'eighth' => 80000, 'night_winner_bonus' => 10000];
    $db = career_db();
    $earned = (float) $db->fetch('SELECT SUM(a.career_earnings) AS s FROM career_player_attributes a JOIN career_players p ON p.id = a.career_player_id WHERE p.career_id = ?', [(int) row($c['id'])['id']])['s'];
    $tid = playFormat($c['id'], 'Premier League Darts', $prize, '2027-02-04', '2027-05-27', ['season' => 2027]);
    $t = $db->fetch('SELECT * FROM career_tournaments WHERE id = ?', [$tid]);
    same('league', $t['structure']);
    same('completed', $t['status']);
    same(10, (int) $t['entrants']);
    $seeds = array_map('intval', json_decode((string) $t['league_seeds'], true));
    same(10, count($seeds));
    same(16 * 3 + 2, (int) $db->fetch('SELECT COUNT(*) AS n FROM career_tournament_rounds WHERE career_tournament_id = ?', [$tid])['n']);
    same('Finálový večer: finále', $db->fetch('SELECT name FROM career_tournament_rounds WHERE career_tournament_id = ? AND result_key = \'runner_up\'', [$tid])['name']);
    $nightMatches = $db->fetchAll('SELECT m.*, r.result_key, r.stage_no FROM career_matches m JOIN career_tournament_rounds r ON r.id = m.round_id WHERE m.career_tournament_id = ? AND r.stage = \'night\' ORDER BY r.stage_no, m.slot', [$tid]);
    same(16 * 7, count($nightMatches));
    // Večery 1–15 podle rozpisu: osm hráčů, dva vynechávají
    $played = [];
    for ($night = 1; $night <= 15; $night++) {
        $qf = array_map(static fn (array $m): array => [(int) $m['player1_id'], (int) $m['player2_id']],
            array_values(array_filter($nightMatches, static fn (array $m): bool => (int) $m['stage_no'] === $night && $m['result_key'] === 'night_qf')));
        same(App\Career\Engine\TournamentStages::tenPlayerNightPairs($seeds, $night), $qf, 'večer ' . $night);
        foreach (array_merge(...$qf) as $p) {
            $played[$p] = ($played[$p] ?? 0) + 1;
        }
    }
    same(array_fill(0, 10, 12), array_values($played), 'každý hraje 12 z 15 večerů');
    // Po 15. večeru končí poslední dva; 16. večer hraje zbylá osmička podle tabulky
    $before = array_values(array_filter($nightMatches, static fn (array $m): bool => (int) $m['stage_no'] <= 15));
    $points = [];
    foreach ($before as $m) {
        $w = (int) $m['winner_id'];
        $l = $w === (int) $m['player1_id'] ? (int) $m['player2_id'] : (int) $m['player1_id'];
        if ($m['result_key'] === 'night_final') {
            $points[$w] = ($points[$w] ?? 0) + 5;
            $points[$l] = ($points[$l] ?? 0) + 3;
        } elseif ($m['result_key'] === 'night_sf') {
            $points[$l] = ($points[$l] ?? 0) + 2;
        }
    }
    $order = array_column(App\Career\Engine\TournamentStages::table($seeds, $points, $before), 'player_id');
    $qf16 = array_map(static fn (array $m): array => [(int) $m['player1_id'], (int) $m['player2_id']],
        array_values(array_filter($nightMatches, static fn (array $m): bool => (int) $m['stage_no'] === 16 && $m['result_key'] === 'night_qf')));
    same([[$order[0], $order[7]], [$order[3], $order[4]], [$order[1], $order[6]], [$order[2], $order[5]]], $qf16, '16. večer podle tabulky bez vyřazených');
    $te = engine()->world->tournaments;
    $table = $te->leagueTable($tid);
    same(10, count($table));
    same([$order[8], $order[9]], array_column(array_slice($table, 8), 'player_id'), 'vyřazení na posledních místech');
    same([false, true], [$table[7]['eliminated'], $table[8]['eliminated']]);
    same(16 * 12, array_sum(array_column($table, 'points')));
    $results = $te->results($tid);
    same(['fifth', 'sixth', 'seventh', 'eighth', 'ninth', 'tenth'], array_map(static fn (array $r): string => $results[$r['player_id']], array_slice($table, 4)));
    $sf = $db->fetchAll('SELECT m.player1_id, m.player2_id FROM career_matches m JOIN career_tournament_rounds r ON r.id = m.round_id WHERE m.career_tournament_id = ? AND r.stage = \'playoff\' AND r.result_key = \'semi_final\' ORDER BY m.slot', [$tid]);
    same([[$table[0]['player_id'], $table[3]['player_id']], [$table[1]['player_id'], $table[2]['player_id']]], array_map(static fn (array $m): array => [(int) $m['player1_id'], (int) $m['player2_id']], $sf));
    // 9. a 10. místo dostanou odhad z pravidla (£75k, £70k), oficiální částky zůstanou
    $stored = json_decode((string) $db->fetch('SELECT prize_money FROM career_tournaments WHERE id = ?', [$tid])['prize_money'], true);
    same([75000, 70000, 80000], [$stored['ninth'], $stored['tenth'], $stored['eighth']]);
    $after = (float) $db->fetch('SELECT SUM(a.career_earnings) AS s FROM career_player_attributes a JOIN career_players p ON p.id = a.career_player_id WHERE p.career_id = ?', [(int) row($c['id'])['id']])['s'];
    same(1250000 + 75000 + 70000, (int) round($after - $earned), 'fond s 16 bonusy za večery a 9.–10. místem');
});

test('kalendář: jen Premier League PDC je liga večerů, regionální ANZ Premier League ne', function (): void {
    $slot = new ReflectionMethod(App\Career\Engine\SeasonEngine::class, 'typicalSlot');
    $engine = (new ReflectionClass(App\Career\Engine\SeasonEngine::class))->newInstanceWithoutConstructor();
    [, $pl] = $slot->invoke($engine, ['name' => 'Premier League Darts', 'category' => 'premier_invitational', 'tier' => 'major'], 2026);
    [, $anz] = $slot->invoke($engine, ['name' => 'ANZ Premier League', 'category' => 'affiliate', 'tier' => 'regional'], 2026);
    same(113, $pl);
    same(1, $anz);
});

test('kvalifikace: Matchplay = top 16 OoM + 16 dalších z ProTour, uživatel postoupí přes ProTour', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'tour_card']);
    $career = row($c['id']);
    $db = career_db();
    $world = engine()->world;
    $user = $world->tournaments->userPlayer((int) $career['id']);
    $date = '2026-07-01';
    $t = ['id' => 0, 'name' => 'World Matchplay', 'tier' => 'major', 'season' => 2026, 'start_date' => $date];
    $q = $world->tournaments->qualification;
    $rule = $q->ruleFor($t);
    same('world_matchplay', $rule['rule_key']);
    same('european_tour_event', $q->ruleFor(['name' => 'German Darts Grand Prix', 'tier' => 'european', 'season' => 2026])['rule_key']);
    same(null, $q->ruleFor(['name' => 'Players Championship 4', 'tier' => 'protour', 'season' => 2026]));
    same('world_series_event', $q->ruleFor(['name' => 'Bahrain Darts Masters', 'tier' => 'world_series', 'season' => 2026])['rule_key']);

    // Bez ProTour výsledků uživatel nepostupuje a vidí svou pozici
    $before = $q->status((int) $career['id'], $t, (int) $user['id']);
    same(false, $before['qualified']);

    // Známé žebříčky: OoM hráči 0–19, ProTour hráči 10–39 (10–15 už postoupili přes OoM) a uživatel
    $cid = (int) $career['id'];
    $others = array_map('intval', array_column($db->fetchAll('SELECT id FROM career_players WHERE career_id = ? AND is_user = 0 ORDER BY id LIMIT 40', [$cid]), 'id'));
    $db->query('DELETE FROM career_ranking_transactions WHERE career_id = ?', [$cid]);
    foreach (array_slice($others, 0, 20) as $i => $pid) {
        $world->rankings->credit($cid, $pid, null, 'pdc_order_of_merit', 'test', 1000000 - $i * 1000, '2026-06-01', '2028-06-01', 'test-oom-' . $pid);
    }
    foreach (array_slice($others, 10, 30) as $i => $pid) {
        $world->rankings->credit($cid, $pid, null, 'protour_order_of_merit', 'test', 100000 - $i * 1000, '2026-06-01', '2027-06-01', 'test-pt-' . $pid);
    }
    $world->rankings->credit($cid, (int) $user['id'], null, 'protour_order_of_merit', 'test', 500000, '2026-06-01', '2027-06-01', 'test-pt-user');
    $sel = $q->select($cid, $t, $rule);
    same(32, count($sel['ids']));
    same(array_slice($others, 0, 16), array_slice($sel['ids'], 0, 16), 'prvních 16 je top 16 OoM');
    // ProTour: uživatel (1.), pak hráči 16–30 v pořadí ProTour (10–15 už mají místo z OoM)
    same(array_merge([(int) $user['id']], array_slice($others, 16, 15)), array_slice($sel['ids'], 16, 16), 'dalších 16 z ProTour bez již kvalifikovaných');
    ok(in_array((int) $user['id'], $sel['ids'], true));
    $after = $q->status((int) $career['id'], $t, (int) $user['id']);
    same(true, $after['qualified']);
    ok(str_contains($after['via'], 'ProTour'));
    same(1, $after['paths'][1]['position']);
});

test('žebříčky: European Tour a Players Championship jsou sezónní, ProTour klouzavý rok', function (): void {
    $r = engine()->world->rankings;
    same('2027-01-20', $r->expiresOn('european_tour_order_of_merit', '2026-05-10', 2026));
    same('2027-01-20', $r->expiresOn('players_championship_order_of_merit', '2026-05-10', 2026));
    same('2027-05-09', $r->expiresOn('protour_order_of_merit', '2026-05-10', 2026), 'ProTour: 52 týdnů');
    same('2028-05-07', $r->expiresOn('pdc_order_of_merit', '2026-05-10', 2026), 'světový žebříček: 104 týdnů');
    $systems = $r->systemsFor(['tier' => 'european', 'is_ranking' => 1]);
    sort($systems);
    same(['european_tour_order_of_merit', 'pdc_order_of_merit', 'protour_order_of_merit'], $systems);
    $pc = $r->systemsFor(['tier' => 'protour', 'is_ranking' => 1]);
    sort($pc);
    same(['pdc_order_of_merit', 'players_championship_order_of_merit', 'protour_order_of_merit'], $pc);
});

test('kvalifikace: European Tour = 16 OoM + 16 ProTour + 16 losovaných držitelů Tour Card', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'tour_card']);
    $cid = (int) row($c['id'])['id'];
    $db = career_db();
    $world = engine()->world;
    $db->query('UPDATE career_players SET tour_card_until = 2027 WHERE career_id = ? AND is_user = 0 ORDER BY id LIMIT 80', [$cid]);
    $others = array_map('intval', array_column($db->fetchAll('SELECT id FROM career_players WHERE career_id = ? AND is_user = 0 ORDER BY id LIMIT 80', [$cid]), 'id'));
    $db->query('DELETE FROM career_ranking_transactions WHERE career_id = ?', [$cid]);
    foreach (array_slice($others, 0, 20) as $i => $pid) {
        $world->rankings->credit($cid, $pid, null, 'pdc_order_of_merit', 'test', 900000 - $i * 1000, '2026-01-01', '2028-01-01', 'et-oom-' . $pid);
        $world->rankings->credit($cid, $pid, null, 'protour_order_of_merit', 'test', 90000 - $i * 1000, '2026-01-01', '2027-01-01', 'et-pt-' . $pid);
    }
    $t = ['id' => 99, 'name' => 'Czech Darts Open', 'tier' => 'european', 'season' => 2026, 'start_date' => '2026-09-04'];
    $q = $world->tournaments->qualification;
    $sel = $q->select($cid, $t, $q->ruleFor($t));
    same(48, count($sel['ids']));
    same(array_slice($others, 0, 16), array_slice($sel['ids'], 0, 16));
    same(array_slice($others, 16, 4), array_slice($sel['ids'], 16, 4), 'ProTour bere jen ty, kdo nepostoupili z OoM');
    same($sel['ids'], $q->select($cid, $t, $q->ruleFor($t))['ids'], 'los je deterministický');
});

test('Women\'s Series se nehraje: nejde se přihlásit, ve staré hře se přihláška vyřeší sama a startovné se vrátí', function (): void {
    same(false, \App\Career\Engine\SeasonEngine::eligible(['tier' => 'womens', 'entry_requirement' => 'no_tour_card'], ['tour_card_until' => null], 'regional', 2026));
    $c = newCareer(USER_W, ['start_level' => 'regional']);
    $id = (int) row($c['id'])['id'];
    same(0, (int) career_db()->fetch('SELECT COUNT(*) AS n FROM career_tournaments WHERE career_id = ? AND tier = \'womens\'', [$id])['n'], 'nový kalendář je bez Women\'s Series');

    // První přihláška: zaplatit startovné, pak z turnaje udělat Women's Series jako ve staré uložené hře
    $p = advanceUntilType(USER_W, $c['id'], 'registration')['pending_decision'];
    $a = (int) career_db()->fetch('SELECT career_tournament_id FROM career_events WHERE id = ?', [$p['event_id']])['career_tournament_id'];
    engine()->decide(USER_W, $c['id'], $p['event_id'], ['choice' => 'register'], null);
    $fee = career_db()->fetch('SELECT amount FROM career_financial_transactions WHERE career_id = ? AND tx_key = ?', [$id, 'fee:' . $a]);
    ok($fee !== null && (float) $fee['amount'] < 0, 'startovné zaplaceno');
    // Další čekající přihláška patří jinému turnaji, který se ve staré hře stane Women's Series
    $later = career_db()->fetch('SELECT id, career_tournament_id FROM career_events WHERE career_id = ? AND type = \'registration\' AND status = \'pending\' AND career_tournament_id <> ? ORDER BY game_date, id LIMIT 1', [$id, $a]);
    career_db()->query('UPDATE career_tournaments SET tier = \'womens\' WHERE id IN (?, ?)', [$a, (int) $later['career_tournament_id']]);

    for ($i = 0; $i < 200; $i++) {
        $done = career_db()->fetch('SELECT status FROM career_events WHERE id = ?', [(int) $later['id']])['status'] === 'resolved'
            && career_db()->fetch('SELECT status FROM career_tournaments WHERE id = ?', [$a])['status'] !== 'scheduled';
        if ($done) {
            break;
        }
        $s = engine()->state(USER_W, $c['id']);
        $q = $s['pending_decision'];
        if ($q !== null) {
            $tid = (int) (career_db()->fetch('SELECT career_tournament_id FROM career_events WHERE id = ?', [$q['event_id']])['career_tournament_id'] ?? 0);
            ok($tid !== (int) $later['career_tournament_id'], 'přihláška na Women\'s Series se nezobrazí');
            engine()->decide(USER_W, $c['id'], $q['event_id'], ['choice' => match ($q['type']) { 'registration' => 'decline', 'season_end' => 'continue', default => 'withdraw' }], null);
            continue;
        }
        engine()->advance(USER_W, $c['id'], ['mode' => 'next_event'], null);
    }
    same('cancelled', career_db()->fetch('SELECT status FROM career_tournaments WHERE id = ?', [$a])['status']);
    $refund = career_db()->fetch('SELECT amount FROM career_financial_transactions WHERE career_id = ? AND tx_key = ?', [$id, 'fee-refund:' . $a]);
    ok($refund !== null, 'startovné za zrušený turnaj se vrátilo');
    same(-(float) $fee['amount'], (float) $refund['amount']);
    same('declined', career_db()->fetch('SELECT e.status FROM career_tournament_entries e WHERE e.career_tournament_id = ?', [(int) $later['career_tournament_id']])['status']);
    same(['auto' => 'not_played'], json_decode((string) career_db()->fetch('SELECT resolution FROM career_events WHERE id = ?', [(int) $later['id']])['resolution'], true));
});

test('odstoupení před startem turnaje vrátí startovné', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'regional']);
    $id = (int) row($c['id'])['id'];
    $p = advanceUntilType(USER_W, $c['id'], 'registration')['pending_decision'];
    $tid = (int) career_db()->fetch('SELECT career_tournament_id FROM career_events WHERE id = ?', [$p['event_id']])['career_tournament_id'];
    engine()->decide(USER_W, $c['id'], $p['event_id'], ['choice' => 'register'], null);
    // Starší uložené hry čekají na rozhodnutí při startu turnaje
    $start = career_db()->fetch('SELECT id FROM career_events WHERE career_id = ? AND type = \'tournament_start\' AND career_tournament_id = ?', [$id, $tid]);
    career_db()->query('UPDATE career_events SET status = \'awaiting_user\', requires_decision = 1 WHERE id = ?', [(int) $start['id']]);
    career_db()->query('UPDATE career_saves SET active_event_id = ?, game_status = \'awaiting_decision\' WHERE id = ?', [(int) $start['id'], $id]);
    engine()->decide(USER_W, $c['id'], (int) $start['id'], ['choice' => 'withdraw'], null);
    $paid = (float) career_db()->fetch('SELECT amount FROM career_financial_transactions WHERE career_id = ? AND tx_key = ?', [$id, 'fee:' . $tid])['amount'];
    same(-$paid, (float) career_db()->fetch('SELECT amount FROM career_financial_transactions WHERE career_id = ? AND tx_key = ?', [$id, 'fee-refund:' . $tid])['amount']);
});

test('program: u nadcházejících turnajů je vidět, jestli na ně hráč smí', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'tour_card']);
    $id = (int) row($c['id'])['id'];
    $seen = [];
    foreach (engine()->state(USER_W, $c['id'])['upcoming_events'] as $e) {
        if ($e['tournament_id'] === null) {
            same(null, $e['access']);
            continue;
        }
        $tier = career_db()->fetch('SELECT tier FROM career_tournaments WHERE id = ?', [$e['tournament_id']])['tier'];
        $expected = match ($tier) { 'major' => 'invitation', 'protour', 'european', 'regional' => 'open', default => 'none' };
        same($expected, $e['access'], $e['title'] . ' (' . $tier . ')');
        $seen[$e['access']] = true;
    }
    ok(isset($seen['none']), 'hráč s Tour Card má v programu i turnaj, kam nesmí: ' . implode(', ', array_keys($seen)));
});

test('žebříčky: prize money se obhajuje u stejného turnaje o 2 roky (ProTour o rok) později, jinak platí do výročí', function (): void {
    $c = newCareer(USER_W, ['start_level' => 'tour_card']);
    $cid = (int) row($c['id'])['id'];
    $db = career_db();
    $r = engine()->world->rankings;
    $pid = (int) $db->fetch('SELECT id FROM career_players WHERE career_id = ? AND is_user = 0 ORDER BY id LIMIT 1', [$cid])['id'];
    $add = function (string $name, int $season, string $start, string $status = 'completed') use ($db, $cid): int {
        return $db->insert('career_tournaments', [
            'career_id' => $cid, 'season' => $season, 'name' => $name, 'category' => 'test', 'tier' => 'protour',
            'start_date' => $start, 'end_date' => GameDate::addDays($start, 1), 'is_ranking' => 1, 'is_simulated' => 1, 'status' => $status,
        ]);
    };
    $credit = function (int $tid, string $key, float $amount, string $date) use ($r, $cid, $pid): void {
        foreach (['pdc_order_of_merit', 'protour_order_of_merit'] as $system) {
            $r->credit($cid, $pid, $tid, $system, 'W', $amount, $date, $r->expiresOn($system, $date, 2026), 'def:' . $key . ':' . $system);
        }
    };
    $expires = fn (int $tid, string $system): ?string => $db->fetch('SELECT expires_on FROM career_ranking_transactions WHERE career_tournament_id = ? AND ranking_system = ?', [$tid, $system])['expires_on'] ?? null;

    // Stejný turnaj se hraje každý rok, v roce 2028 o pár dní dřív než k výročí
    $open26 = $add('Defence Open 2026', 2026, '2026-05-10');
    $open27 = $add('Defence Open 2027', 2027, '2027-05-08', 'scheduled');
    $open28 = $add('Defence Open 2028', 2028, '2028-05-06', 'scheduled');
    $credit($open26, 'open', 50000, '2026-05-11');
    // Turnaj, který z kalendáře vypadl, a turnaj, který se o půl roku přesunul
    $lapsed = $add('Lapsed Cup 2026', 2026, '2026-06-01');
    $credit($lapsed, 'lapsed', 7000, '2026-06-02');
    $moved = $add('Moved Masters 2026', 2026, '2026-03-01');
    $add('Moved Masters 2028', 2028, '2028-09-20', 'scheduled');
    $credit($moved, 'moved', 3000, '2026-03-02');
    // Zrušený turnaj o dva roky později se neobhajuje
    $cancelled = $add('Cancelled Classic 2026', 2026, '2026-07-01');
    $add('Cancelled Classic 2028', 2028, '2028-07-01', 'cancelled');
    $credit($cancelled, 'cancelled', 1000, '2026-07-02');

    ok($r->alignToCorrespondingEvents($cid) >= 2);
    same('2028-05-07', $expires($open26, 'pdc_order_of_merit'), 'OoM: odpadne s koncem stejného turnaje o 2 roky později');
    same('2027-05-09', $expires($open26, 'protour_order_of_merit'), 'ProTour: odpadne s koncem stejného turnaje o rok později');
    same('2028-05-30', $expires($lapsed, 'pdc_order_of_merit'), 'turnaj mimo kalendář: 104 týdnů od výhry');
    same('2028-02-28', $expires($moved, 'pdc_order_of_merit'), 'přesunutý turnaj: 104 týdnů od výhry');
    same('2028-06-29', $expires($cancelled, 'pdc_order_of_merit'), 'zrušený turnaj: 104 týdnů od výhry');
    same(0, $r->alignToCorrespondingEvents($cid), 'opakované zarovnání nic nemění');

    $amount = function (string $date) use ($r, $cid, $pid): float {
        foreach ($r->standings($cid, 'pdc_order_of_merit', $date) as $s) {
            if ($s['player_id'] === $pid) {
                return $s['amount'];
            }
        }

        return 0.0;
    };
    same($amount('2028-05-05'), $amount('2028-05-06'), 'během turnaje (nasazení, los) peníze ještě platí');
    same(50000.0, $amount('2028-05-06') - $amount('2028-05-07'), 'po skončení turnaje se odečtou');
    same([$pid => 50000.0], array_intersect_key($r->defending($cid, $open28), [$pid => true]), 'hráč u turnaje obhajuje částku z ročníku 2026');

    // Uživatel vidí, co u turnaje obhajuje (detail turnaje, kalendář)
    $uid = (int) $db->fetch('SELECT id FROM career_players WHERE career_id = ? AND is_user = 1', [$cid])['id'];
    $r->credit($cid, $uid, $open26, 'pdc_order_of_merit', 'runner_up', 20000, '2026-05-11', '2028-05-10', 'def:user');
    $r->credit($cid, $uid, $lapsed, 'pdc_order_of_merit', 'winner', 7000, '2026-06-02', '2028-06-02', 'def:user-lapsed');
    $r->alignToCorrespondingEvents($cid);
    same([$open28 => ['amount' => 20000.0, 'result' => 'runner_up', 'season' => 2026, 'tournament_id' => $open26]], $r->defendingFor($cid, $uid), 'turnaj mimo kalendář se neobhajuje');
    same(20000.0, engine()->queries->tournament(USER_W, $c['id'], $open28)['tournament']['defending']['amount']);
    same(null, engine()->queries->tournament(USER_W, $c['id'], $open26)['tournament']['defending']);
    // ProTour Order of Merit: obhajoba o rok později
    $r->credit($cid, $uid, $open26, 'protour_order_of_merit', 'runner_up', 20000, '2026-05-11', '2027-05-11', 'def:user-pt');
    $r->alignToCorrespondingEvents($cid);
    $t27 = engine()->queries->tournament(USER_W, $c['id'], $open27)['tournament'];
    same(20000.0, $t27['defending_protour']['amount']);
    same(null, $t27['defending'], 'v OoM se ročník 2026 obhajuje až v roce 2028');
    same(null, engine()->queries->tournament(USER_W, $c['id'], $open28)['tournament']['defending_protour']);
    $cal = engine()->calendar(USER_W, $c['id']);
    ok($cal !== [] && array_key_exists('defending', $cal[0]) && array_key_exists('defending_protour', $cal[0]), 'kalendář posílá obhajobu');
    // Detail ukáže, kam hráč spadne, když nic neobhájí; po skončení kolik získal
    $d28 = engine()->queries->tournament(USER_W, $c['id'], $open28)['tournament']['defending'];
    ok(is_array($d28['projection']) && $d28['earned'] === null, 'před turnajem je odhad pořadí');
    $proj = $r->defenceProjection($cid, $uid, 'pdc_order_of_merit', '2028-05-01', '2028-05-07');
    same(20000.0, $proj['amount_now'] - $proj['amount_after'], 'odhad odečte obhajované peníze');
    ok($proj['position_now'] !== null && $proj['position_after'] === null || $proj['position_after'] >= $proj['position_now'], 'po odečtení hráč nestoupne');
    $db->query("UPDATE career_tournaments SET status = 'completed' WHERE id = ?", [$open27]);
    $r->credit($cid, $uid, $open27, 'protour_order_of_merit', 'semi_final', 6000, '2027-05-09', null, 'def:user-pt27');
    $done = engine()->queries->tournament(USER_W, $c['id'], $open27)['tournament']['defending_protour'];
    same(6000.0, $done['earned'], 'po skončení: kolik u turnaje získal');
    same(null, $done['projection']);
});

test('kalendář: sezóna bez vlastních dat opakuje turnaje PDC z minula, takže se prize money obhajuje každý rok', function (): void {
    $db = career_db();
    $base = (int) ($db->fetch('SELECT MAX(season) AS s FROM pdc_tournament_editions')['s'] ?? 0);
    ok($base > 0, 'testovací data mají referenční sezónu');
    same('2028-05-04', SeasonEngine::sameWeekdayLater('2026-05-07', 2), 'čtvrtek zůstane čtvrtkem');
    same('2027-12-10', SeasonEngine::sameWeekdayLater('2026-12-11', 1));

    $c = newCareer(USER_W, ['start_level' => 'tour_card']);
    $cid = (int) row($c['id'])['id'];
    $career = $db->fetch('SELECT * FROM career_saves WHERE id = ?', [$cid]);
    $player = $db->fetch('SELECT * FROM career_players WHERE career_id = ? AND is_user = 1', [$cid]);
    $season = $base + 2;
    $seasons = new SeasonEngine($db);
    if ($db->fetch('SELECT 1 AS x FROM career_seasons WHERE career_id = ? AND season = ?', [$cid, $base]) === null) {
        same('pdc_reference', $seasons->openSeason($career, $base, $player, sprintf('%04d-01-01', $base))['source']);
    }
    $opened = $seasons->openSeason($career, $season, $player, sprintf('%04d-01-01', $season));
    same('pdc_repeated', $opened['source']);
    $now = $db->fetchAll('SELECT pdc_edition_id, name, start_date, prize_money, is_simulated, date_simulated FROM career_tournaments WHERE career_id = ? AND season = ?', [$cid, $season]);
    $then = array_column($db->fetchAll('SELECT pdc_edition_id, name, start_date FROM career_tournaments WHERE career_id = ? AND season = ?', [$cid, $base]), null, 'pdc_edition_id');
    ok(count($now) > 0);
    $matched = 0;
    foreach ($now as $t) {
        ok($t['pdc_edition_id'] !== null, 'každý turnaj je tentýž turnaj PDC: ' . $t['name']);
        same(0, (int) $t['is_simulated']);
        same(1, (int) $t['date_simulated'], 'termín je odhad');
        $old = $then[$t['pdc_edition_id']] ?? null;
        if ($old !== null) {
            same($old['name'], $t['name']);
            same(GameDate::of($old['start_date'])->format('N'), GameDate::of($t['start_date'])->format('N'), 'stejný den v týdnu: ' . $t['name']);
            $matched++;
        }
    }
    same(count($then), $matched, 'všechny turnaje referenční sezóny se opakují');
    ok($matched > 0);

    // Výhra v základní sezóně se obhajuje u téhož turnaje o dva roky později
    $r = engine()->world->rankings;
    $old = $db->fetch('SELECT id, start_date, end_date FROM career_tournaments WHERE career_id = ? AND season = ? AND pdc_edition_id IS NOT NULL ORDER BY start_date LIMIT 1', [$cid, $base]);
    $pid = (int) $db->fetch('SELECT id FROM career_players WHERE career_id = ? AND is_user = 0 ORDER BY id LIMIT 1', [$cid])['id'];
    $r->credit($cid, $pid, (int) $old['id'], 'pdc_order_of_merit', 'W', 15000, $old['end_date'], $r->expiresOn('pdc_order_of_merit', $old['end_date'], $base), 'rep:' . $old['id']);
    $r->alignToCorrespondingEvents($cid);
    $same = $db->fetch('SELECT t.id, t.end_date FROM career_tournaments t JOIN career_tournaments o ON o.pdc_edition_id = t.pdc_edition_id WHERE o.id = ? AND t.season = ?', [(int) $old['id'], $season]);
    same($same['end_date'], $db->fetch('SELECT expires_on FROM career_ranking_transactions WHERE tx_key = ?', ['rep:' . $old['id']])['expires_on']);
    same(15000.0, $r->defending($cid, (int) $same['id'])[$pid] ?? null);
});
