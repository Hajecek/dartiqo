<?php

declare(strict_types=1);

/**
 * Testy herní části (fáze 3–4): kola, sestavy, přestupy, rotace, karty, bodování, odměny, ceny, žebříčky.
 * Načítá je tests/fantasy/run.php. Hráči i turnaje jsou SMYŠLENÍ (zdroj test_fixture).
 */

use App\Fantasy\Scoring\PriceEngine;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;

const GW_PRICES = ['SUPERSTAR' => 28_000_000, 'ELITE' => 19_000_000, 'CHALLENGER' => 13_000_000, 'CONTENDER' => 7_000_000, 'UNDERDOG' => 4_000_000];

/**
 * Aktivní sezóna 2099 s $per smyšlenými hráči v každé kategorii a $gameweeks koly (jedno kolo = jeden turnaj,
 * ověřený termín, ověřená potvrzená listina všech hráčů s cenou). Odměny už od 1 manažera.
 *
 * @return array{season_id: int, gws: list<int>, tournaments: list<int>, p: array<string, list<int>>}
 */
/** CLASSIC = povinné kategorie, role a rotace; Tactical Five testuje tactical.php. */
function game_world(int $per = 3, int $gameweeks = 1, string $mode = 'CLASSIC'): array
{
    $season = seed_world();
    $db = fantasy_db();
    $sid = (int) $season['id'];
    $db->query('DELETE FROM fantasy_player_prices WHERE season_id = ?', [$sid]);
    $players = [];
    foreach (GW_PRICES as $cat => $price) {
        for ($i = 1; $i <= $per; $i++) {
            $slug = strtolower($cat) . '-' . $i;
            $pid = $db->insert('pro_players', ['slug' => 'gw-' . $slug, 'first_name' => ucfirst(strtolower($cat)), 'last_name' => (string) $i, 'display_name' => ucfirst(strtolower($cat)) . ' ' . $i, 'country_code' => 'ENG']);
            $db->insert('fantasy_player_prices', ['season_id' => $sid, 'player_id' => $pid, 'price' => $price + ($per - $i) * 250_000, 'category_code' => $cat]);
            $players[$cat][] = $pid;
        }
    }
    $rules = (array) json_decode((string) $season['rules_json'], true);
    $rules['min_managers_for_rewards'] = 1;
    $rules['game_mode'] = $mode;
    $rules['rotation']['enabled'] = $mode === 'CLASSIC';
    $db->query("UPDATE fantasy_seasons SET status = 'ACTIVE', rules_json = ? WHERE id = ?", [Text::json($rules), $sid]);
    $src = (int) $db->fetch("SELECT id FROM pro_data_sources WHERE code = 'openai_web_search'")['id'];
    $gws = $tournaments = [];
    for ($g = 1; $g <= $gameweeks; $g++) {
        $date = sprintf('2099-03-%02d', 8 + $g * 4);
        $t = fixture_tournament('2099:gw_open_' . $g, 'GW Open ' . $g, $date);
        $db->query("UPDATE pro_tournaments SET status = 'SCHEDULED', verification_status = 'VERIFIED', fantasy_eligible = 1, first_match_at = ?, timezone = 'Europe/London' WHERE id = ?", [$date . ' 12:00:00', (int) $t['id']]);
        foreach ($db->fetchAll('SELECT player_id FROM fantasy_player_prices WHERE season_id = ?', [$sid]) as $p) {
            $db->insert('pro_tournament_entries', ['tournament_id' => (int) $t['id'], 'player_id' => (int) $p['player_id'], 'status' => 'CONFIRMED', 'source_id' => $src, 'verification_status' => 'VERIFIED']);
        }
        $gw = $db->insert('fantasy_gameweeks', ['season_id' => $sid, 'sequence' => $g, 'name' => 'GW ' . $g, 'status' => 'DRAFT']);
        $db->insert('fantasy_gameweek_tournaments', ['gameweek_id' => $gw, 'tournament_id' => (int) $t['id'], 'is_major' => 0]);
        $gws[] = $gw;
        $tournaments[] = (int) $t['id'];
    }

    return ['season_id' => $sid, 'gws' => $gws, 'tournaments' => $tournaments, 'p' => $players];
}

/** Klub uživatele $uid v aktivní sezóně. @return array<string, mixed> řádek club_seasons */
function game_club(int $uid, string $country = 'CZE'): array
{
    $f = f();
    $club = $f->clubs->create($uid, ['name' => 'Club ' . $uid, 'emblem' => 'bullseye'], $country);

    return $f->clubs->clubSeason((int) $club['id'], (int) $f->seasons->current()['id']);
}

function cs_fresh(array $cs): array
{
    return fantasy_db()->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ?', [(int) $cs['id']]);
}

/** Sestaví první tým: index $i v každé kategorii. */
function game_team(array $cs, array $w, int $i = 0, ?string $role = null): array
{
    $in = array_map(static fn (string $c): array => ['in' => $w['p'][$c][$i]], array_keys(GW_PRICES));
    $input = ['transfers' => $in, 'captain' => $w['p']['SUPERSTAR'][$i], 'vice_captain' => $w['p']['ELITE'][$i]];
    if ($role !== null) {
        $input['roles'] = [$w['p']['ELITE'][$i] => $role];
    }

    return f()->teams->confirm(cs_fresh($cs), $input, 'init-' . $cs['id'] . '-' . bin2hex(random_bytes(4)), (int) $cs['user_id']);
}

/** Výsledek zápasu (ověřený) se statistikami hráčů. */
function game_match(int $tournamentId, int $a, int $b, int $legsA, int $legsB, string $round = 'LAST_32', array $statsA = [], array $statsB = [], int $bestOf = 11, string $type = 'PLAYED'): int
{
    $db = fantasy_db();
    $src = (int) $db->fetch("SELECT id FROM pro_data_sources WHERE code = 'openai_web_search'")['id'];
    $id = $db->insert('pro_matches', ['tournament_id' => $tournamentId, 'match_key' => hash('sha256', $tournamentId . $a . $b . $round . random_bytes(4)), 'round_code' => $round,
        'player_a_id' => $a, 'player_b_id' => $b, 'status' => 'FINISHED', 'result_type' => $type, 'format' => 'LEGS', 'best_of_legs' => $bestOf,
        'legs_a' => $type === 'PLAYED' ? $legsA : null, 'legs_b' => $type === 'PLAYED' ? $legsB : null, 'winner' => $legsA > $legsB || $type !== 'PLAYED' ? 'PLAYER_A' : 'PLAYER_B',
        'verification_status' => 'VERIFIED', 'verification_method' => 'CORROBORATED', 'revision' => 1, 'source_id' => $src, 'finished_at' => '2099-03-12 20:00:00']);
    if ($type === 'PLAYED') {
        foreach ([[$a, $legsA, $statsA], [$b, $legsB, $statsB]] as [$p, $legs, $s]) {
            $db->insert('pro_match_statistics', ['match_id' => $id, 'player_id' => $p, 'legs_won' => $legs, 'average' => $s['avg'] ?? null, 'maximums_180' => $s['180'] ?? null,
                'checkouts_100_169' => $s['ton'] ?? null, 'checkouts_170' => $s['170'] ?? null, 'nine_darters' => $s['nine'] ?? null, 'source_id' => $src, 'verification_status' => 'VERIFIED']);
        }
    }

    return $id;
}

/** Proveď celé kolo: publikace, otevření, (sestavy) → uzávěrka. */
function game_open(int $gw): void
{
    f()->gameweeks()->publish($gw);
    f()->gameweeks()->open($gw);
}

function game_lock(int $gw): void
{
    $deadline = (string) fantasy_db()->fetch('SELECT deadline_at FROM fantasy_gameweeks WHERE id = ?', [$gw])['deadline_at'];
    Clock::freeze((new DateTimeImmutable($deadline, new DateTimeZone('UTC')))->modify('+1 minute')->format('Y-m-d H:i:s'));
    f()->gameweeks()->tick();
}

/** Po turnaji: IN_PROGRESS → VERIFYING → COMPLETED. */
function game_finish(int $gw): array
{
    $db = fantasy_db();
    $g = $db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ?', [$gw]);
    $db->query("UPDATE pro_tournaments t JOIN fantasy_gameweek_tournaments gt ON gt.tournament_id = t.id SET t.status = 'COMPLETED' WHERE gt.gameweek_id = ?", [$gw]);
    Clock::freeze((new DateTimeImmutable((string) $g['ends_at'], new DateTimeZone('UTC')))->modify('+1 minute')->format('Y-m-d H:i:s'));
    f()->gameweeks()->tick();
    f()->gameweeks()->tick();

    return f()->gameweeks()->settle($gw);
}

test('herní kolo: DRAFT → UPCOMING → OPEN, uzávěrka 30 min před prvním zápasem, snapshot cen a pravidel', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    $e = f()->gameweeks();
    throws(fn () => $e->open($gw), FantasyException::class, 'INVALID_TRANSITION');
    $g = $e->publish($gw);
    same('UPCOMING', $g['status']);
    same('2099-03-12 11:30:00', $g['deadline_at'], 'první zápas 12:00 UTC − 30 min');
    same('2099-03', $g['month_key']);
    $g = $e->open($gw);
    same('OPEN', $g['status']);
    same(15, (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_gameweek_players WHERE gameweek_id = ?', [$gw])['c']);
    same(15, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_gameweek_players WHERE gameweek_id = ? AND entry_status = 'CONFIRMED'", [$gw])['c']);
    $rules = json_decode((string) fantasy_db()->fetch('SELECT rules_json FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [$gw])['rules_json'], true);
    same(['enabled' => true, 'max_uses' => 3, 'window' => 10], $rules['rotation']);
    // Cena po otevření se v kole nemění (nákup za snapshot)
    fantasy_db()->query('UPDATE fantasy_player_prices SET price = price + 1000000 WHERE season_id = ?', [$w['season_id']]);
    same(28_500_000, (int) fantasy_db()->fetch('SELECT price FROM fantasy_gameweek_players WHERE gameweek_id = ? AND player_id = ?', [$gw, $w['p']['SUPERSTAR'][0]])['price']);
    // Neověřený termín → publikace odmítnuta (termíny se nedomýšlejí)
    $w2 = fantasy_db()->insert('fantasy_gameweeks', ['season_id' => $w['season_id'], 'sequence' => 9, 'name' => 'GW 9', 'status' => 'DRAFT']);
    $t = fixture_tournament('2099:x', 'X Open', '2099-05-01');
    fantasy_db()->insert('fantasy_gameweek_tournaments', ['gameweek_id' => $w2, 'tournament_id' => (int) $t['id'], 'is_major' => 0]);
    throws(fn () => $e->publish($w2), FantasyException::class, 'DATES_NOT_VERIFIED');
});

test('team builder: první tým přes ledger, jedna kategorie = jeden slot, kapitán povinný, role podle profilu, idempotence', function (): void {
    $w = game_world();
    game_open($w['gws'][0]);
    $cs = game_club(701);
    $t = f()->teams;
    $p = $w['p'];
    $bad = ['transfers' => [['in' => $p['SUPERSTAR'][0]], ['in' => $p['SUPERSTAR'][1]]]];
    same('SLOT_TAKEN', $t->preview(cs_fresh($cs), $bad)['errors'][0]['code']);
    $noCap = ['transfers' => array_map(static fn (string $c): array => ['in' => $p[$c][0]], array_keys(GW_PRICES))];
    same('CAPTAIN_REQUIRED', $t->preview(cs_fresh($cs), $noCap)['errors'][0]['code']);
    same('ROLE_NOT_AVAILABLE', $t->preview(cs_fresh($cs), $noCap + ['captain' => $p['SUPERSTAR'][0], 'roles' => [$p['ELITE'][0] => 'FINISHER']])['errors'][0]['code'], 'ADVANCED role v BASIC kole');
    $view = game_team($cs, $w, 0, 'MATCH_WINNER');
    same(true, $view['complete']);
    $cost = array_sum(array_map(static fn (string $c): int => GW_PRICES[$c] + 500_000, array_keys(GW_PRICES)));
    same(100_000_000 - $cost, f()->ledger->balance((int) $cs['id']));
    ok(f()->ledger->verify((int) $cs['id']));
    same('MATCH_WINNER', fantasy_db()->fetch('SELECT role_code FROM fantasy_squad_players WHERE player_id = ?', [$p['ELITE'][0]])['role_code']);
    // Stejný Idempotency-Key podruhé nic nezmění
    $key = 'same-key-' . $cs['id'];
    $t->confirm(cs_fresh($cs), ['captain' => $p['CHALLENGER'][0]], $key, 701);
    $again = $t->confirm(cs_fresh($cs), ['captain' => $p['CHALLENGER'][0]], $key, 701);
    same(true, $again['duplicate']);
    same(5, count($view['players']));
    // Dokud klub nemá uzamčenou sestavu, změny jsou volné (INITIAL) a bez penalizace
    $r = $t->confirm(cs_fresh($cs), ['transfers' => [['out' => $p['UNDERDOG'][0], 'in' => $p['UNDERDOG'][1]]]], 'swap-initial-' . $cs['id'], 701);
    same(0.0, $r['penalty']);
    same('INITIAL', fantasy_db()->fetch('SELECT kind FROM fantasy_transfers ORDER BY id DESC LIMIT 1')['kind']);
});

test('uzávěrka: server zamkne sestavy, rezervuje rotaci, po uzávěrce nejde nic změnit; neúplná sestava kolo vynechá', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    game_open($gw);
    $a = game_club(711);
    game_team($a, $w);
    $b = game_club(712);
    f()->teams->confirm(cs_fresh($b), ['transfers' => [['in' => $w['p']['SUPERSTAR'][1]]]], 'partial-712-x', 712);
    game_lock($gw);
    same('LOCKED', f()->gameweeks()->find($gw)['status']);
    $l = fantasy_db()->fetch('SELECT * FROM fantasy_gameweek_lineups WHERE club_season_id = ?', [(int) $a['id']]);
    same($w['p']['SUPERSTAR'][0], (int) $l['captain_player_id']);
    same(5, (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_gameweek_lineup_players WHERE lineup_id = ?', [(int) $l['id']])['c']);
    same(5, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_player_usage WHERE gameweek_id = ? AND status = 'RESERVED'", [$gw])['c']);
    same(null, fantasy_db()->fetch('SELECT id FROM fantasy_gameweek_lineups WHERE club_season_id = ?', [(int) $b['id']]), 'neúplná sestava se neuzamkne');
    throws(fn () => f()->teams->confirm(cs_fresh($a), ['captain' => $w['p']['ELITE'][0]], 'late-change-711', 711), FantasyException::class, 'DEADLINE_PASSED');
    same(false, f()->teams->view(cs_fresh($a))['editable']);
});

test('bodování: události, kapitán ×2, role, kategorie, normalizace délky, výhra bez hry bez legů; FINAL jen z ověřených dat', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    $t = $w['tournaments'][0];
    $p = $w['p'];
    game_open($gw);
    $a = game_club(721);
    game_team($a, $w, 0, 'MATCH_WINNER');
    game_lock($gw);
    // Superstar 0 (kapitán) vyhraje finále 6:3 nad Elite 1; Elite 0 (Match Winner) vyhraje 6:2 v delším zápase (bo 21)
    game_match($t, $p['SUPERSTAR'][0], $p['ELITE'][1], 6, 3, 'FINAL');
    game_match($t, $p['ELITE'][0], $p['CHALLENGER'][1], 11, 4, 'LAST_32', [], [], 21);
    // Walkover: Underdog 0 postupuje bez hry → žádné legy ani statistiky
    game_match($t, $p['UNDERDOG'][0], $p['CONTENDER'][1], 0, 0, 'LAST_64', [], [], 11, 'WALKOVER');
    $settle = game_finish($gw);
    $pts = static fn (int $pid): array => json_decode((string) fantasy_db()->fetch('SELECT breakdown_json FROM fantasy_gameweek_lineup_players WHERE player_id = ?', [$pid])['breakdown_json'], true);
    // 10 výhra + 6 legů + 30 turnaj = 46, Superstar ×1, kapitán ×2
    same(92.0, (float) $pts($p['SUPERSTAR'][0])['total']);
    // 10 + 11 legů × (11/21 → 0,5238) = 15.76; Match Winner +5; Elite ×1,15
    // Zaokrouhlení: body události na 2 místa, pak každý krok součtu hráče
    same(round((10 + round(11 * 11 / 21, 2) + 5) * 1.15, 2), (float) $pts($p['ELITE'][0])['total']);
    same(0.0, (float) $pts($p['UNDERDOG'][0])['total'], 'walkover = 0 bodů a žádné legy');
    same(0, (int) fantasy_db()->fetch('SELECT matches_played m FROM fantasy_player_gameweek_points WHERE player_id = ?', [$p['UNDERDOG'][0]])['m']);
    $club = fantasy_db()->fetch('SELECT * FROM fantasy_club_gameweek_points WHERE club_season_id = ?', [(int) $a['id']]);
    same('FINAL', $club['status']);
    same(1, (int) $club['gameweek_rank']);
    // Rotace: nastoupil = CONSUMED, walkover / nenastoupil = RELEASED
    same('CONSUMED', fantasy_db()->fetch('SELECT status FROM fantasy_player_usage WHERE player_id = ?', [$p['SUPERSTAR'][0]])['status']);
    same('RELEASED', fantasy_db()->fetch('SELECT status FROM fantasy_player_usage WHERE player_id = ?', [$p['UNDERDOG'][0]])['status']);
    same('COMPLETED', f()->gameweeks()->find($gw)['status']);
    // Opakovaný přepočet nic nezdvojí
    $events = (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_scoring_events')['c'];
    f()->gameweeks()->score($gw);
    same($events, (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_scoring_events')['c']);
    same((string) $club['total_points'], (string) fantasy_db()->fetch('SELECT total_points FROM fantasy_club_gameweek_points WHERE club_season_id = ?', [(int) $a['id']])['total_points']);
    // Odměna TOP 1 % (jediný manažer) = £1,5M, ledger jednou
    same(1, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_wallet_transactions WHERE kind = 'REWARD'")['c']);
    same(1_500_000, (int) cs_fresh($a)['rewards_total']);
    same($settle['rewards']['granted'], 1);
    same((float) $club['total_points'], (float) cs_fresh($a)['total_points'], 'žebříček sezóny');
});

test('bodování: neúplné statistiky se v kole nepočítají nikomu (jednotné pokrytí), ADVANCED pásma průměru se nesčítají', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    $t = $w['tournaments'][0];
    $p = $w['p'];
    fantasy_db()->query("UPDATE fantasy_gameweeks SET scoring_profile = 'ADVANCED' WHERE id = ?", [$gw]);
    game_open($gw);
    $a = game_club(731);
    game_team($a, $w);
    game_lock($gw);
    game_match($t, $p['SUPERSTAR'][0], $p['ELITE'][1], 6, 2, 'LAST_32', ['avg' => 111.2, '180' => 3, 'ton' => 1, '170' => 1], ['avg' => 95.0, '180' => 1, 'ton' => 0, '170' => 0]);
    // Druhý zápas bez 180 → 180 se nepočítá v celém kole
    game_match($t, $p['ELITE'][0], $p['CHALLENGER'][1], 6, 4, 'LAST_32', ['avg' => 101.0, 'ton' => 0, '170' => 0], ['avg' => 99.0, 'ton' => 2, '170' => 0]);
    game_finish($gw);
    $b = json_decode((string) fantasy_db()->fetch('SELECT breakdown_json FROM fantasy_player_gameweek_points WHERE player_id = ?', [$p['SUPERSTAR'][0]])['breakdown_json'], true);
    ok(in_array('MAXIMUM_180', $b['disabled'], true), '180 vypnuté pro všechny');
    ok(!isset($b['events']['MAXIMUM_180']));
    same(12.0, (float) $b['events']['AVERAGE_110'], 'jen nejvyšší pásmo');
    ok(!isset($b['events']['AVERAGE_100']) && !isset($b['events']['AVERAGE_105']));
    same(8.0, (float) $b['events']['CHECKOUT_170']);
});

test('přestupy: 2 zdarma, další penalizace, prodej za 50 % zhodnocení, povinná výměna jen jednou a jen za neplatného hráče', function (): void {
    $w = game_world(3, 2);
    [$gw1, $gw2] = $w['gws'];
    $p = $w['p'];
    game_open($gw1);
    $a = game_club(741);
    game_team($a, $w);
    game_lock($gw1);
    game_match($w['tournaments'][0], $p['SUPERSTAR'][0], $p['SUPERSTAR'][2], 6, 2, 'FINAL');
    game_finish($gw1);
    // Cena Superstar 0 vzrostla o £2M → prodejní cena = nákup + £1M
    fantasy_db()->query('UPDATE fantasy_player_prices SET price = 30500000 WHERE player_id = ?', [$p['SUPERSTAR'][0]]);
    // Contender 0 se z kola 2 odhlásil
    fantasy_db()->query("UPDATE pro_tournament_entries SET status = 'WITHDRAWN' WHERE tournament_id = ? AND player_id = ?", [$w['tournaments'][1], $p['CONTENDER'][0]]);
    Clock::freeze('2099-03-13 12:00:00');
    game_open($gw2);
    $view = f()->teams->view(cs_fresh($a));
    same('WITHDRAWN', $view['players'][3]['mandatory_transfer']);
    same(['amount' => 29_500_000, 'display' => '£29.5M'], $view['players'][0]['selling_price']);
    $plan = f()->teams->preview(cs_fresh($a), ['transfers' => [
        ['out' => $p['CONTENDER'][0], 'in' => $p['CONTENDER'][1]],
        ['out' => $p['SUPERSTAR'][0], 'in' => $p['SUPERSTAR'][1]],
        ['out' => $p['ELITE'][0], 'in' => $p['ELITE'][1]],
        ['out' => $p['CHALLENGER'][0], 'in' => $p['CHALLENGER'][1]],
    ], 'captain' => $p['SUPERSTAR'][1]]);
    same([], $plan['errors']);
    same(['initial' => 0, 'mandatory' => 1, 'free' => 2, 'paid' => 1], $plan['counts']);
    same(4.0, $plan['penalty']);
    same('CATEGORY_MISMATCH', f()->teams->preview(cs_fresh($a), ['transfers' => [['out' => $p['UNDERDOG'][0], 'in' => $p['ELITE'][2]]]])['errors'][0]['code']);
    same('SWAP_REQUIRED', f()->teams->preview(cs_fresh($a), ['transfers' => [['out' => $p['UNDERDOG'][0]]]])['errors'][0]['code']);
    same('PLAYER_NOT_AVAILABLE', f()->teams->preview(cs_fresh($a), ['transfers' => [['out' => $p['CONTENDER'][0], 'in' => $p['CONTENDER'][0]]]])['errors'][0]['code'], 'odhlášený hráč nejde koupit');
    f()->teams->confirm(cs_fresh($a), ['transfers' => [
        ['out' => $p['CONTENDER'][0], 'in' => $p['CONTENDER'][1]],
        ['out' => $p['SUPERSTAR'][0], 'in' => $p['SUPERSTAR'][1]],
        ['out' => $p['ELITE'][0], 'in' => $p['ELITE'][1]],
        ['out' => $p['CHALLENGER'][0], 'in' => $p['CHALLENGER'][1]],
    ], 'captain' => $p['SUPERSTAR'][1]], 'gw2-transfers-741', 741);
    $sold = fantasy_db()->fetch('SELECT * FROM fantasy_transfers WHERE sold_player_id = ? AND gameweek_id = ?', [$p['SUPERSTAR'][0], $gw2]);
    same(29_500_000, (int) $sold['sold_price']);
    same(1_000_000, (int) $sold['realized_profit']);
    same('MANDATORY', fantasy_db()->fetch('SELECT kind FROM fantasy_transfers WHERE sold_player_id = ? AND gameweek_id = ?', [$p['CONTENDER'][0], $gw2])['kind']);
    same('USED', fantasy_db()->fetch('SELECT status FROM fantasy_mandatory_transfer_rights WHERE player_id = ?', [$p['CONTENDER'][0]])['status']);
    ok(f()->ledger->verify((int) $a['id']));
    ok(f()->ledger->balance((int) $a['id']) >= 0);
    $view = f()->teams->view(cs_fresh($a));
    same(['free_left' => 0, 'paid' => 1, 'penalty_total' => 4.0], array_intersect_key($view['transfers'], ['free_left' => 1, 'paid' => 1, 'penalty_total' => 1]));
    // Prodej a zpětný nákup nevytvoří zisk ani nesmaže rotaci
    $usage = (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_player_usage WHERE player_id = ?', [$p['SUPERSTAR'][0]])['c'];
    f()->teams->confirm(cs_fresh($a), ['transfers' => [['out' => $p['SUPERSTAR'][1], 'in' => $p['SUPERSTAR'][0]]], 'captain' => $p['SUPERSTAR'][0]], 'buyback-741', 741);
    same($usage, (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_player_usage WHERE player_id = ?', [$p['SUPERSTAR'][0]])['c']);
    same(30_500_000, (int) fantasy_db()->fetch('SELECT purchase_price FROM fantasy_squad_players WHERE player_id = ?', [$p['SUPERSTAR'][0]])['purchase_price'], 'zpětný nákup za snapshot kola 2 (bez slevy)');
    ok(f()->ledger->verify((int) $a['id']));
});

test('rotace: max 3 nasazení v 10 kolech na klub (i po prodeji), blokace s datem uvolnění, Free Pass a nezbytné uvolnění', function (): void {
    $w = game_world(2, 1);
    $p = $w['p'];
    $sid = $w['season_id'];
    $cs = game_club(751);
    $club = (int) $cs['club_id'];
    $rule = ['max_uses' => 3, 'window' => 10];
    $db = fantasy_db();
    $gwIds = [];
    for ($s = 2; $s <= 5; $s++) {
        $gwIds[$s] = $db->insert('fantasy_gameweeks', ['season_id' => $sid, 'sequence' => 10 + $s, 'name' => 'R' . $s, 'status' => 'COMPLETED']);
    }
    foreach ([2 => 'CONSUMED', 3 => 'RELEASED', 4 => 'CONSUMED', 5 => 'CONSUMED'] as $s => $st) {
        $db->insert('fantasy_player_usage', ['season_id' => $sid, 'club_id' => $club, 'player_id' => $p['SUPERSTAR'][0], 'gameweek_id' => $gwIds[$s], 'gameweek_sequence' => 10 + $s, 'status' => $st]);
    }
    $r = f()->rotation->status($sid, $club, $p['SUPERSTAR'][0], 16, $rule);
    same(true, $r['blocked']);
    same(3, $r['used'], 'RELEASED se nepočítá');
    same(22, $r['available_from_sequence'], 'nejstarší počítané nasazení (12) + okno 10');
    same(false, f()->rotation->status($sid, $club, $p['SUPERSTAR'][0], 22, $rule)['blocked']);
    same(false, f()->rotation->status($sid, $club + 1, $p['SUPERSTAR'][0], 16, $rule)['blocked'], 'limit je na klub');
    // Kolo 16: nákup blokovaného hráče odmítnut, druhý Superstar ne
    $db->query('UPDATE fantasy_gameweeks SET sequence = 16 WHERE id = ?', [$w['gws'][0]]);
    game_open($w['gws'][0]);
    $base = ['transfers' => [['in' => $p['SUPERSTAR'][0]]]];
    same('ROTATION_LOCKED', f()->teams->preview(cs_fresh($cs), $base)['errors'][0]['code']);
    // Free Pass: obejde rotaci jednoho hráče
    $db->query("INSERT INTO fantasy_club_chips (club_season_id, chip_code, granted) VALUES (?, 'FREE_PASS', 3) ON DUPLICATE KEY UPDATE granted = 3", [(int) $cs['id']]);
    f()->teams->activateChip(cs_fresh($cs), ['chip' => 'FREE_PASS', 'target_player_id' => $p['SUPERSTAR'][0]], 751);
    same([], f()->teams->preview(cs_fresh($cs), $base)['errors']);
    f()->teams->deactivateChip(cs_fresh($cs), 751);
    // Nezbytné uvolnění: všichni Superstar účastníci kola blokovaní → nákup povolen (zapíše se EXEMPT)
    foreach ([2, 4, 5] as $s) {
        $db->insert('fantasy_player_usage', ['season_id' => $sid, 'club_id' => $club, 'player_id' => $p['SUPERSTAR'][1], 'gameweek_id' => $gwIds[$s], 'gameweek_sequence' => 10 + $s, 'status' => 'CONSUMED']);
    }
    same([], f()->teams->preview(cs_fresh($cs), $base)['errors'], 'žádný Superstar bez blokace → uvolnění');
    game_team($cs, $w);
    game_lock($w['gws'][0]);
    same('ROTATION_RELIEF', $db->fetch('SELECT exemption_reason FROM fantasy_player_usage WHERE gameweek_id = ? AND player_id = ?', [$w['gws'][0], $p['SUPERSTAR'][0]])['exemption_reason']);
});

test('karty: max jedna na kolo, zrušení jen před uzávěrkou, Triple Captain ×3, ADVANCED karta v BASIC kole nejde, Money Boost bez vlastnictví', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    $t = $w['tournaments'][0];
    $p = $w['p'];
    game_open($gw);
    $a = game_club(761);
    game_team($a, $w);
    $teams = f()->teams;
    throws(fn () => $teams->activateChip(cs_fresh($a), ['chip' => 'MAXIMUM_STORM'], 761), FantasyException::class, 'CHIP_NOT_AVAILABLE');
    $teams->activateChip(cs_fresh($a), ['chip' => 'TRIPLE_CAPTAIN'], 761);
    throws(fn () => $teams->activateChip(cs_fresh($a), ['chip' => 'ALL_IN'], 761), FantasyException::class, 'CHIP_ALREADY_ACTIVE');
    $teams->deactivateChip(cs_fresh($a), 761);
    $teams->activateChip(cs_fresh($a), ['chip' => 'TRIPLE_CAPTAIN'], 761);
    // Druhý klub: Money Boost s dočasným dražším Superstarem
    $b = game_club(762);
    game_team($b, $w, 2);
    $cashB = f()->ledger->balance((int) $b['id']);
    $teams->activateChip(cs_fresh($b), ['chip' => 'MONEY_BOOST', 'temporary' => ['SUPERSTAR' => $p['SUPERSTAR'][0]]], 762);
    game_lock($gw);
    throws(fn () => $teams->deactivateChip(cs_fresh($a), 761), FantasyException::class, 'DEADLINE_PASSED');
    same(1, (int) fantasy_db()->fetch("SELECT used FROM fantasy_club_chips WHERE club_season_id = ? AND chip_code = 'TRIPLE_CAPTAIN'", [(int) $a['id']])['used']);
    $temp = fantasy_db()->fetch('SELECT lp.* FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE l.club_season_id = ? AND lp.slot_code = ?', [(int) $b['id'], 'SUPERSTAR']);
    same($p['SUPERSTAR'][0], (int) $temp['player_id']);
    same(1, (int) $temp['is_temporary']);
    same($cashB, f()->ledger->balance((int) $b['id']), 'Money Boost nehýbe hotovostí');
    same($p['SUPERSTAR'][2], (int) fantasy_db()->fetch("SELECT player_id FROM fantasy_squad_players sp JOIN fantasy_squads s ON s.id = sp.squad_id WHERE s.club_season_id = ? AND sp.slot_code = 'SUPERSTAR'", [(int) $b['id']])['player_id'], 'vlastnictví beze změny');
    game_match($t, $p['SUPERSTAR'][0], $p['ELITE'][2], 6, 1, 'FINAL');
    game_finish($gw);
    $pa = json_decode((string) fantasy_db()->fetch('SELECT lp.breakdown_json FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE l.club_season_id = ? AND lp.player_id = ?', [(int) $a['id'], $p['SUPERSTAR'][0]])['breakdown_json'], true);
    same(3.0, (float) $pa['captain_factor']);
    same(138.0, (float) $pa['total'], '(10 + 6 + 30) × 3');
    $club = fantasy_db()->fetch('SELECT total_points, base_points_without_chips, mission_points FROM fantasy_club_gameweek_points WHERE club_season_id = ?', [(int) $a['id']]);
    // Mise kola (krok 9) nejsou karta – do tiebreaku bez karet patří
    same(92.0 + (float) $club['mission_points'], (float) $club['base_points_without_chips'], 'tiebreak bez karet');
});

test('zrušené kolo: sestavy VOID, nasazení uvolněná, karty vrácené; oprava výsledku po uzavření = revize, přepočet a oprava odměny', function (): void {
    $w = game_world(3, 2);
    [$gw1, $gw2] = $w['gws'];
    $p = $w['p'];
    game_open($gw1);
    $a = game_club(771);
    game_team($a, $w);
    $b = game_club(772);
    game_team($b, $w, 1);
    f()->teams->activateChip(cs_fresh($a), ['chip' => 'ALL_IN'], 771);
    game_lock($gw1);
    $m = game_match($w['tournaments'][0], $p['SUPERSTAR'][0], $p['SUPERSTAR'][1], 6, 5, 'FINAL');
    game_finish($gw1);
    same(1_500_000, (int) cs_fresh($a)['rewards_total']);
    // Oprava: finále ve skutečnosti vyhrál Superstar 1 (nová revize)
    fantasy_db()->query("UPDATE pro_matches SET winner = 'PLAYER_B', legs_a = 5, legs_b = 6, revision = 2 WHERE id = ?", [$m]);
    fantasy_db()->query('UPDATE pro_match_statistics SET legs_won = IF(player_id = ?, 5, 6) WHERE match_id = ?', [$p['SUPERSTAR'][0], $m]);
    f()->gameweeks()->score($gw1);
    ok((int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_scoring_events WHERE match_id = ? AND superseded = 1', [$m])['c'] > 0, 'staré události superseded');
    same(1_500_000, (int) cs_fresh($b)['rewards_total'], 'B je teď první');
    same(0, (int) cs_fresh($a)['rewards_total'], 'A je 2. ze 2 (mimo TOP 50 % = 1. místo): odměna stržena protizápisem');
    same(1, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_wallet_transactions WHERE club_season_id = ? AND kind = 'REWARD_CORRECTION'", [(int) $a['id']])['c']);
    ok(f()->ledger->verify((int) $a['id']) && f()->ledger->verify((int) $b['id']));
    // Kolo 2 zrušené po uzávěrce
    Clock::freeze('2099-03-13 12:00:00');
    game_open($gw2);
    f()->teams->activateChip(cs_fresh($b), ['chip' => 'TRIPLE_CAPTAIN'], 772);
    game_lock($gw2);
    f()->gameweeks()->adminStatus($gw2, 'CANCELLED', 1, 'Turnaj zrušen pořadatelem');
    same(2, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_gameweek_lineups WHERE gameweek_id = ? AND status = 'VOID'", [$gw2])['c']);
    same(0, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_player_usage WHERE gameweek_id = ? AND status <> 'RELEASED'", [$gw2])['c']);
    same(0, (int) fantasy_db()->fetch("SELECT used FROM fantasy_club_chips WHERE club_season_id = ? AND chip_code = 'TRIPLE_CAPTAIN'", [(int) $b['id']])['used']);
});

test('ceny: index z faktorů, tabulka změn, mez £3–40M a krok, historie s důvodem, jednou za kolo; chybějící data = neutrální', function (): void {
    same(0, PriceEngine::step(9.9));
    same(250_000, PriceEngine::step(10));
    same(-500_000, PriceEngine::step(-30));
    same(1_000_000, PriceEngine::step(100));
    $w = game_world();
    $gw = $w['gws'][0];
    $p = $w['p'];
    game_open($gw);
    $a = game_club(781);
    game_team($a, $w);
    game_lock($gw);
    // Underdog 0 vyhraje 3 ověřené zápasy (forma), ostatní nehrají
    foreach ([1, 2] as $i) {
        game_match($w['tournaments'][0], $p['UNDERDOG'][0], $p['UNDERDOG'][$i], 6, 0, 'LAST_' . (16 * $i));
    }
    game_match($w['tournaments'][0], $p['UNDERDOG'][0], $p['CONTENDER'][2], 6, 1, 'FINAL');
    $before = (int) fantasy_db()->fetch('SELECT price FROM fantasy_player_prices WHERE player_id = ?', [$p['UNDERDOG'][0]])['price'];
    $r = game_finish($gw)['prices'];
    $after = (int) fantasy_db()->fetch('SELECT price FROM fantasy_player_prices WHERE player_id = ?', [$p['UNDERDOG'][0]])['price'];
    ok($after > $before, 'forma zvedla cenu');
    same(0, $after % 250_000);
    $calc = fantasy_db()->fetch('SELECT * FROM fantasy_price_calculations WHERE player_id = ? AND after_gameweek_id = ?', [$p['UNDERDOG'][0], $gw]);
    same('APPLIED', $calc['status']);
    same('0.00', (string) $calc['demand_score'], 'málo manažerů = neutrální poptávka');
    same('0.00', (string) fantasy_db()->fetch('SELECT form_score FROM fantasy_price_calculations WHERE player_id = ?', [$p['ELITE'][2]])['form_score'], 'bez zápasů = neutrální forma');
    ok(fantasy_db()->fetch("SELECT reason FROM fantasy_player_price_history WHERE player_id = ? AND kind = 'ENGINE'", [$p['UNDERDOG'][0]]) !== null);
    same(true, f()->prices()->update($gw)['skipped'], 'jednou za kolo');
    ok($r['changed'] >= 1);
});

test('žebříčky: sezóna, kolo, měsíc, země; shoda = sdílené pořadí; stránkování a moje pozice', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    game_open($gw);
    $clubs = [];
    foreach ([791 => 'CZE', 792 => 'CZE', 793 => 'SVK'] as $uid => $c) {
        $clubs[$uid] = game_club($uid, $c);
        game_team($clubs[$uid], $w, $uid === 793 ? 1 : 0);
    }
    game_lock($gw);
    game_match($w['tournaments'][0], $w['p']['SUPERSTAR'][0], $w['p']['SUPERSTAR'][1], 6, 2, 'FINAL');
    game_finish($gw);
    $lb = f()->leaderboards->page($w['season_id'], 'SEASON', '', 1, 2, (int) $clubs[793]['id']);
    same(3, $lb['total']);
    same([1, 1], array_column($lb['entries'], 'rank'), 'stejné sestavy = sdílené 1. místo');
    same(3, $lb['me']['rank']);
    same(2, f()->leaderboards->page($w['season_id'], 'COUNTRY', 'CZE', 1, 10, null)['total']);
    same(3, f()->leaderboards->page($w['season_id'], 'MONTH', '2099-03', 1, 10, null)['total']);
    same(3, f()->leaderboards->page($w['season_id'], 'GAMEWEEK', (string) $gw, 1, 10, null)['total']);
});

test('API čtení: trh kola s rotací, výsledky s rozpadem bodů, historie klubu, nejbližší kolo', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    $cat = f()->catalog();
    same(null, $cat->next($w['season_id']), 'DRAFT kolo se neukazuje');
    game_open($gw);
    same($gw, $cat->next($w['season_id'])['id']);
    $a = game_club(801);
    game_team($a, $w);
    $m = $cat->players($w['season_id'], $gw, ['category' => 'superstar', 'sort' => 'price_asc'], cs_fresh($a));
    same(3, $m['total']);
    same('£28M', $m['players'][0]['price']['display']);
    same(3, $m['players'][0]['rotation']['max']);
    same(1, count($cat->list($w['season_id'])));
    game_lock($gw);
    game_match($w['tournaments'][0], $w['p']['SUPERSTAR'][0], $w['p']['SUPERSTAR'][1], 6, 2, 'FINAL');
    game_finish($gw);
    $r = $cat->results($w['season_id'], $gw, cs_fresh($a));
    same(1, $r['my_lineup']['rank']);
    same('TOP1', $r['my_lineup']['reward']['band']);
    same(5, count($r['my_lineup']['players']));
    ok($r['top_players'][0]['points'] > 0);
    $h = $cat->clubHistory((int) $a['id']);
    same(1, count($h));
    same('£1.5M', $h[0]['reward']['display']);
    same(null, $cat->results($w['season_id'], $gw, null)['my_lineup']);
});

test('návrh sestavy: jeden hráč z každé kategorie v rozpočtu, podle formy; nic nekupuje', function (): void {
    $w = game_world(3, 2);
    [$gw1, $gw2] = $w['gws'];
    $p = $w['p'];
    game_open($gw1);
    $a = game_club(811);
    game_team($a, $w, 2);
    game_lock($gw1);
    // Elite 1 hrál dobře → v dalším kole ho návrh upřednostní před dražším Elite 0
    game_match($w['tournaments'][0], $p['ELITE'][1], $p['ELITE'][2], 6, 0, 'FINAL');
    game_finish($gw1);
    Clock::freeze('2099-03-13 12:00:00');
    game_open($gw2);
    $cash = f()->ledger->balance((int) $a['id']);
    fantasy_db()->query("UPDATE pro_players SET photo_url = 'https://example.test/a.jpg', photo_credit = 'Autor', photo_license = 'CC BY 4.0' WHERE id = ?", [$p['ELITE'][1]]);
    $s = f()->teams->autopick(cs_fresh($a));
    same(5, count($s['players']));
    same(array_keys(GW_PRICES), array_column($s['players'], 'category'));
    same($p['ELITE'][1], $s['players'][1]['player_id']);
    same(['url' => 'https://example.test/a.jpg', 'credit' => 'Autor, CC BY 4.0'], $s['players'][1]['photo'], 'fotka vždy s autorem a licencí');
    same(null, $s['players'][0]['photo']);
    ok($s['cost']['amount'] <= $s['budget']['amount']);
    same($cash, f()->ledger->balance((int) $a['id']), 'návrh nehýbe penězi');
});
