<?php

declare(strict_types=1);

/** TACTICAL FIVE: pozice, výměny, matice bodů a její snímek, náhradní profil, karty, převod sestav, skills a optimizer. */

use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Tactical\LineupOptimizer;
use App\Fantasy\Tactical\MatchHistory;
use App\Fantasy\Tactical\PlayerIntelligence;
use App\Fantasy\Tactical\Positions;
use App\Fantasy\Tactical\PositionScoring;
use App\Fantasy\Tactical\SkillEngine;

const T5 = ['CAPTAIN' => 'SUPERSTAR', 'POWER' => 'ELITE', 'FINISHER' => 'CHALLENGER', 'SNIPER' => 'CONTENDER', 'WARRIOR' => 'UNDERDOG'];
const FULL = ['avg' => 90.0, '180' => 0, 'ton' => 0, '170' => 0, 'nine' => 0];

/** Pět hráčů (index $i každé cenové skupiny) na pozicích. @return array<string, int> pozice => hráč */
function t5_five(array $w, int $i = 0): array
{
    return array_map(static fn (string $cat): int => $w['p'][$cat][$i], T5);
}

/** @param array<string, int> $five */
function t5_team(array $cs, array $five): array
{
    return f()->teams->confirm(cs_fresh($cs), ['transfers' => array_map(static fn (string $pos, int $p): array => ['in' => $p, 'position' => $pos], array_keys($five), $five)], 't5-' . bin2hex(random_bytes(6)), (int) $cs['user_id']);
}

/** @return array<string, int> */
function t5_positions(array $cs): array
{
    return array_map('intval', array_column(fantasy_db()->fetchAll('SELECT sp.slot_code, sp.player_id FROM fantasy_squad_players sp JOIN fantasy_squads s ON s.id = sp.squad_id WHERE s.club_season_id = ? ORDER BY sp.position_id', [(int) $cs['id']]), 'player_id', 'slot_code'));
}

/** @return array<string, float> body pozic hráče v kole */
function t5_points(int $gw, int $player): array
{
    $out = [];
    foreach (fantasy_db()->fetchAll('SELECT position_id, points FROM fantasy_player_gameweek_position_points WHERE gameweek_id = ? AND player_id = ?', [$gw, $player]) as $r) {
        $out[Positions::code($r['position_id'])] = (float) $r['points'];
    }

    return $out;
}

/** Odehraná historie: každý hraje s každým, statistiky podle funkce hráče. */
function t5_history(array $players, callable $stats, int $rounds = 1): void
{
    for ($r = 0; $r < $rounds; $r++) {
        $t = fixture_tournament('2099:hist_' . $r, 'History ' . $r, '2099-01-' . sprintf('%02d', 5 + $r));
        fantasy_db()->query("UPDATE pro_tournaments SET verification_status = 'VERIFIED', status = 'COMPLETED' WHERE id = ?", [(int) $t['id']]);
        foreach ($players as $i => $a) {
            foreach (array_slice($players, $i + 1, null, true) as $j => $b) {
                game_match((int) $t['id'], $a, $b, 6, 3, 'LAST_32', $stats($i, $r), $stats($j, $r));
            }
        }
    }
    fantasy_db()->query("UPDATE pro_matches SET finished_at = '2099-02-01 20:00:00'");
}

test('tactical: referenční zápas ze zadání = 80 / 55 / 48 / 52 / 54, základ 40', function (): void {
    $s = PositionScoring::current(fantasy_db());
    $events = ['MATCH_WIN' => 1.0, 'LEG_WON' => 6.0, 'MAXIMUM_180' => 5.0, 'CHECKOUT_100_169' => 2.0, 'AVERAGE_105' => 1.0];
    same(['CAPTAIN' => 80.0, 'POWER' => 55.0, 'FINISHER' => 48.0, 'SNIPER' => 52.0, 'WARRIOR' => 54.0], array_map('array_sum', $s->points($events, 1.0)));
    same(40.0, $s->basePoints($events, 1.0));
    // Captain je přesně dvojnásobek základu u každé události (žádný další násobič)
    foreach ($s->snapshot['base'] as $e => $v) {
        same($v * 2, $s->snapshot['positions']['CAPTAIN'][$e], $e);
    }
});

test('tactical: celé kolo – body uzamčené pozice, pásma průměru se nesčítají, opakovaný výpočet nic nezdvojí', function (): void {
    $w = game_world(3, 1, Positions::MODE);
    $gw = $w['gws'][0];
    game_open($gw);
    same(Positions::MODE, f()->gameweeks()->find($gw)['lineup_template']);
    $cs = game_club(901);
    $five = t5_five($w);
    $view = t5_team($cs, $five);
    same(true, $view['complete']);
    same(Positions::MODE, $view['mode']);
    same($five, t5_positions($cs));
    game_lock($gw);
    $lp = fantasy_db()->fetch('SELECT * FROM fantasy_gameweek_lineup_players WHERE player_id = ?', [$five['SNIPER']]);
    same([4, 1], [(int) $lp['position_id'], (int) $lp['position_scoring_version_id']]);
    same('SNP', json_decode((string) $lp['position_snapshot'], true)['short_code']);
    $hot = ['avg' => 106.20, '180' => 5, 'ton' => 2, '170' => 0, 'nine' => 0];
    foreach ($five as $pos => $p) {
        game_match($w['tournaments'][0], $p, $w['p'][T5[$pos]][2], 6, 4, 'LAST_32', $hot, ['avg' => 96.0] + FULL);
    }
    $r = game_finish($gw);
    same(['CAPTAIN' => 80.0, 'POWER' => 55.0, 'FINISHER' => 48.0, 'SNIPER' => 52.0, 'WARRIOR' => 54.0], t5_points($gw, $five['SNIPER']));
    // Prohra 4:6 s průměrem 96: jen Sniper má bod za pásmo 95
    same(['CAPTAIN' => 2.0, 'POWER' => 1.0, 'FINISHER' => 1.0, 'SNIPER' => 5.0, 'WARRIOR' => 5.0], t5_points($gw, $w['p']['CONTENDER'][2]));
    $pts = fantasy_db()->fetch('SELECT * FROM fantasy_club_gameweek_points WHERE gameweek_id = ?', [$gw]);
    same(80.0 + 55 + 48 + 52 + 54, (float) $pts['players_points']);
    $row = fantasy_db()->fetch('SELECT lp.* FROM fantasy_gameweek_lineup_players lp WHERE lp.player_id = ?', [$five['POWER']]);
    same([55.0, 40.0, 15.0], [(float) $row['points'], (float) $row['base_points'], (float) $row['specialization_points']]);
    same(40.0, (float) fantasy_db()->fetch('SELECT normalized_points v FROM fantasy_player_gameweek_points WHERE gameweek_id = ? AND player_id = ?', [$gw, $five['CAPTAIN']])['v'], 'cena a forma vidí základ, ne dvojnásobek');
    f()->scoring()->scorePlayers($gw);
    f()->scoring()->scoreLineups($gw, true);
    $mine = f()->catalog()->results($w['season_id'], $gw, cs_fresh($cs))['my_lineup'];
    $power = array_column($mine['players'], null, 'position')['POWER'];
    same([1, '6:4', true, 55.0, 'VERIFIED'], [count($power['matches']), $power['matches'][0]['score'], $power['matches'][0]['won'], $power['matches'][0]['points'], $power['matches'][0]['verification']]);
    same(289.0, (float) fantasy_db()->fetch('SELECT players_points v FROM fantasy_club_gameweek_points WHERE gameweek_id = ?', [$gw])['v']);
    // Uzamčenou pozici nejde změnit ani přímo v databázi
    throws(fn () => fantasy_db()->query('UPDATE fantasy_gameweek_lineup_players SET position_id = 1 WHERE player_id = ?', [$five['POWER']]), PDOException::class);
});

test('tactical: titul se započte jednou, remíza pásem 94,99/95/100/110 a zkrácený formát', function (): void {
    $s = PositionScoring::current(fantasy_db());
    $rules = $s->engineRules();
    $m = ['result_type' => 'PLAYED', 'format' => 'LEGS', 'best_of_legs' => 11, 'best_of_sets' => null];
    $band = static function (float $avg) use ($rules, $m): array {
        $e = App\Fantasy\Scoring\ScoringEngine::matchEvents($rules, $m, ['legs_won' => 6, 'maximums_180' => 0, 'checkouts_100_169' => 0, 'checkouts_170' => 0, 'nine_darters' => 0, 'average' => $avg], true, true, []);

        return array_values(array_filter(array_keys($e), static fn (string $k): bool => str_starts_with($k, 'AVERAGE')));
    };
    same([[], ['AVERAGE_95'], ['AVERAGE_100'], ['AVERAGE_105'], ['AVERAGE_110']], array_map($band, [94.99, 95.0, 104.99, 106.42, 110.0]));
    same(1.5, App\Fantasy\Scoring\ScoringEngine::normalization($rules, ['best_of_legs' => 7] + $m));
    same(60.0, $s->points(['TOURNAMENT_WIN' => 1.0], 1.5)['CAPTAIN']['TOURNAMENT_WIN'], 'titul se nenormalizuje');
});

test('tactical: kdokoli na kteroukoli pozici, výměna zdarma včetně cyklické, duplicity a staré role odmítnuty', function (): void {
    $w = game_world(3, 2, Positions::MODE);
    game_open($w['gws'][0]);
    $cs = game_club(911);
    $t = f()->teams;
    $p = $w['p'];
    // Pět hráčů bez ohledu na kategorii (tři z jedné)
    $five = ['CAPTAIN' => $p['CHALLENGER'][0], 'POWER' => $p['CHALLENGER'][1], 'FINISHER' => $p['CHALLENGER'][2], 'SNIPER' => $p['UNDERDOG'][0], 'WARRIOR' => $p['CONTENDER'][0]];
    $code = static fn (array $input): ?string => $t->preview(cs_fresh($cs), $input)['errors'][0]['code'] ?? null;
    $in = array_map(static fn (string $pos, int $x): array => ['in' => $x, 'position' => $pos], array_keys($five), $five);
    same('POSITION_TAKEN', $code(['transfers' => [['in' => $p['ELITE'][0], 'position' => 'POWER'], ['in' => $p['ELITE'][1], 'position' => 'POWER']]]));
    same('INVALID_POSITION', $code(['transfers' => [['in' => $p['ELITE'][0], 'position' => 'GOALKEEPER']]]));
    same('DUPLICATE_PLAYER', $code(['transfers' => [['in' => $p['ELITE'][0]], ['in' => $p['ELITE'][0]]]]));
    foreach ([['captain' => $five['CAPTAIN']], ['vice_captain' => $five['POWER']], ['roles' => [$five['POWER'] => 'MATCH_WINNER']]] as $legacy) {
        same('NOT_IN_TACTICAL_FIVE', $code(['transfers' => $in] + $legacy));
    }
    t5_team($cs, $five);
    same($five, t5_positions($cs));
    $before = fantasy_db()->fetchAll('SELECT player_id, purchase_price FROM fantasy_squad_players ORDER BY player_id');
    $cash = f()->ledger->balance((int) $cs['id']);
    $version = (int) fantasy_db()->fetch('SELECT version FROM fantasy_squads WHERE club_season_id = ?', [(int) $cs['id']])['version'];
    // Cyklická výměna tří hráčů
    $cycle = [$five['CAPTAIN'] => 'POWER', $five['POWER'] => 'FINISHER', $five['FINISHER'] => 'CAPTAIN'];
    $v = $t->confirm(cs_fresh($cs), ['positions' => $cycle, 'expected_version' => $version], 'cycle-911-aaaa', 911);
    same(['CAPTAIN' => $five['FINISHER'], 'POWER' => $five['CAPTAIN'], 'FINISHER' => $five['POWER'], 'SNIPER' => $five['SNIPER'], 'WARRIOR' => $five['WARRIOR']], t5_positions($cs));
    same($before, fantasy_db()->fetchAll('SELECT player_id, purchase_price FROM fantasy_squad_players ORDER BY player_id'), 'nákupní ceny beze změny');
    same($cash, f()->ledger->balance((int) $cs['id']));
    same(5, (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_transfers')['c'], 'výměna není přestup');
    same(3, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_position_change_history WHERE reason = 'SWITCH'")['c']);
    same($five['FINISHER'], (int) fantasy_db()->fetch('SELECT captain_player_id c FROM fantasy_squads WHERE club_season_id = ?', [(int) $cs['id']])['c']);
    throws(fn () => $t->confirm(cs_fresh($cs), ['positions' => [$five['CAPTAIN'] => 'CAPTAIN', $five['FINISHER'] => 'POWER'], 'expected_version' => $version], 'stale-911-aaaa', 911), FantasyException::class);
    same('POSITION_TAKEN', $code(['positions' => [$five['CAPTAIN'] => 'SNIPER']]));
    same('NOT_OWNED', $code(['positions' => [$p['SUPERSTAR'][0] => 'SNIPER']]), 'cizí hráč');
    game_lock($w['gws'][0]);
    throws(fn () => $t->confirm(cs_fresh($cs), ['positions' => $cycle], 'late-911-aaaaa', 911), FantasyException::class);
    ok($v['complete']);
});

test('tactical: přestup převezme pozici, 2 zdarma, třetí −4; neaktivní manažer hraje s poslední sestavou', function (): void {
    $w = game_world(3, 2, Positions::MODE);
    [$g1, $g2] = $w['gws'];
    game_open($g1);
    $cs = game_club(921);
    $idle = game_club(922);
    $five = t5_five($w);
    t5_team($cs, $five);
    t5_team($idle, t5_five($w, 1));
    game_lock($g1);
    game_match($w['tournaments'][0], $five['CAPTAIN'], $five['POWER'], 6, 2, 'LAST_32', FULL, FULL);
    game_finish($g1);
    game_open($g2);
    $t = f()->teams;
    $swap = [];
    foreach (['POWER', 'FINISHER', 'SNIPER'] as $pos) {
        $swap[] = ['out' => $five[$pos], 'in' => $w['p'][T5[$pos]][2]];
    }
    $plan = $t->preview(cs_fresh($cs), ['transfers' => $swap]);
    same([], $plan['errors']);
    same(['FREE', 'FREE', 'PAID'], array_column($plan['transfers'], 'kind'));
    same(4.0, (float) $plan['penalty']);
    $t->confirm(cs_fresh($cs), ['transfers' => array_slice($swap, 0, 2)], 'swap-921-aaaaa', 921);
    same(['CAPTAIN' => $five['CAPTAIN'], 'POWER' => $w['p']['ELITE'][2], 'FINISHER' => $w['p']['CHALLENGER'][2], 'SNIPER' => $five['SNIPER'], 'WARRIOR' => $five['WARRIOR']], t5_positions($cs));
    game_lock($g2);
    $l = fantasy_db()->fetch('SELECT * FROM fantasy_gameweek_lineups WHERE gameweek_id = ? AND club_season_id = ?', [$g2, (int) $idle['id']]);
    same([1, 0.0], [(int) $l['is_valid'], (float) $l['transfer_penalty']], 'neaktivní manažer: stejná sestava, žádný placený přestup');
    same(array_values(t5_five($w, 1)), array_map('intval', array_column(fantasy_db()->fetchAll('SELECT player_id FROM fantasy_gameweek_lineup_players WHERE lineup_id = ? ORDER BY position_id', [(int) $l['id']]), 'player_id')));
});

test('tactical: rotace je vypnutá, hráče jde nasadit v každém kole; zapnutím v pravidlech začne blokovat', function (): void {
    $rot = new App\Fantasy\Team\RotationEngine(fantasy_db());
    $w = game_world(3, 1, Positions::MODE);
    $cs = game_club(931);
    $p = $w['p']['ELITE'][0];
    foreach ([1, 2, 3] as $seq) {
        $g = $seq === 1 ? $w['gws'][0] : fantasy_db()->insert('fantasy_gameweeks', ['season_id' => $w['season_id'], 'sequence' => $seq, 'name' => 'R' . $seq, 'status' => 'DRAFT']);
        $rot->reserve($w['season_id'], (int) $cs['club_id'], $p, $g, $seq);
    }
    same(false, $rot->status($w['season_id'], (int) $cs['club_id'], $p, 4, ['enabled' => false, 'max_uses' => 3, 'window' => 10])['blocked']);
    same(true, $rot->status($w['season_id'], (int) $cs['club_id'], $p, 4, ['enabled' => true, 'max_uses' => 3, 'window' => 10])['blocked']);
});

test('tactical: změna matice po otevření kola neovlivní otevřené kolo, aktivní verze je v DB neměnná', function (): void {
    $w = game_world(3, 1, Positions::MODE);
    $gw = $w['gws'][0];
    game_open($gw);
    $cs = game_club(941);
    $five = t5_five($w);
    t5_team($cs, $five);
    $db = fantasy_db();
    throws(fn () => $db->query("UPDATE fantasy_position_scoring_rules SET points = 99 WHERE event_code = 'MATCH_WIN'"), PDOException::class);
    $config = (string) $db->fetch('SELECT config_json FROM fantasy_position_scoring_versions WHERE id = 1')['config_json'];
    $v2 = $db->insert('fantasy_position_scoring_versions', ['version' => 2, 'name' => 'v2', 'status' => 'DRAFT', 'config_json' => $config]);
    $db->query("INSERT INTO fantasy_position_scoring_rules (version_id, scope, position_id, event_code, points) SELECT ?, scope, position_id, event_code, points * 3 FROM fantasy_position_scoring_rules WHERE version_id = 1", [$v2]);
    $db->query("UPDATE fantasy_position_scoring_versions SET status = 'ACTIVE', effective_from_sequence = 2 WHERE id = ?", [$v2]);
    same([1, 2], [PositionScoring::current($db, 1)->versionId(), PositionScoring::current($db, 2)->versionId()], 'účinnost od kola 2');
    $db->query('UPDATE fantasy_position_scoring_versions SET effective_from_sequence = NULL WHERE id = ?', [$v2]);
    game_lock($gw);
    game_match($w['tournaments'][0], $five['WARRIOR'], $w['p']['UNDERDOG'][2], 6, 0, 'LAST_32', FULL, FULL);
    game_finish($gw);
    same(30.0, t5_points($gw, $five['WARRIOR'])['WARRIOR'], '18 + 6×2 podle snímku verze 1');
});

test('tactical: chybějící 180 a checkouty → náhradní řádek jen pro Power a Finishera, karta se vrátí', function (): void {
    $w = game_world(3, 1, Positions::MODE);
    $gw = $w['gws'][0];
    $db = fantasy_db();
    $db->query('UPDATE fantasy_chips SET is_active = 1');
    game_open($gw);
    $cs = game_club(951);
    $five = t5_five($w);
    t5_team($cs, $five);
    f()->teams->activateChip(cs_fresh($cs), ['chip' => 'POWER_SURGE'], 951);
    game_lock($gw);
    foreach ($five as $pos => $p) {
        // Zdroj uvedl jen legy a průměr
        game_match($w['tournaments'][0], $p, $w['p'][T5[$pos]][2], 6, 0, 'LAST_32', ['avg' => 101.0], ['avg' => 80.0]);
    }
    game_finish($gw);
    $pts = t5_points($gw, $five['POWER']);
    same(['CAPTAIN' => 42.0, 'POWER' => 28.6, 'FINISHER' => 28.6, 'SNIPER' => 26.0, 'WARRIOR' => 35.0], $pts);
    same([2 => 1, 3 => 1], array_column($db->fetchAll('SELECT DISTINCT position_id, is_fallback FROM fantasy_player_gameweek_position_points WHERE gameweek_id = ? AND is_fallback = 1 ORDER BY position_id', [$gw]), 'is_fallback', 'position_id') + []);
    same('CANCELLED', $db->fetch('SELECT status FROM fantasy_chip_usage')['status']);
    same(0, (int) $db->fetch("SELECT used FROM fantasy_club_chips WHERE chip_code = 'POWER_SURGE'")['used']);
});

test('tactical: karty – každý účinek jednou, nejvýš jedna za kolo, klasické karty neplatí', function (): void {
    $expected = ['TRIPLE_CAPTAIN' => 40.0, 'POWER_SURGE' => 25.0, 'BIG_FISH' => 14.0, 'PERFECT_AIM' => 10.0, 'WARRIOR_MODE' => 15.0, 'ALL_IN' => 72.25];
    $w = game_world(3, 1, Positions::MODE);
    $gw = $w['gws'][0];
    $db = fantasy_db();
    $db->query('UPDATE fantasy_chips SET is_active = 1');
    game_open($gw);
    $five = t5_five($w);
    $clubs = [];
    foreach (array_keys($expected) as $i => $chip) {
        $cs = game_club(960 + $i);
        t5_team($cs, $five);
        f()->teams->activateChip(cs_fresh($cs), ['chip' => $chip], 960 + $i);
        $clubs[$chip] = (int) $cs['id'];
    }
    throws(fn () => f()->teams->activateChip($db->fetch('SELECT * FROM fantasy_club_seasons WHERE id = ?', [$clubs['BIG_FISH']]), ['chip' => 'ALL_IN'], 962), FantasyException::class);
    foreach (['GIANT_KILLER', 'FREE_PASS'] as $n => $classic) {
        $cs = game_club(980 + $n);
        t5_team($cs, $five);
        ok(!in_array($classic, array_column(f()->teams->chips(cs_fresh($cs)), 'code'), true));
        throws(fn () => f()->teams->activateChip(cs_fresh($cs), ['chip' => $classic], 980 + $n), FantasyException::class);
    }
    game_lock($gw);
    foreach ($five as $pos => $p) {
        game_match($w['tournaments'][0], $p, $w['p'][T5[$pos]][2], 6, 4, 'LAST_32', ['avg' => 106.20, '180' => 5, 'ton' => 2, '170' => 0, 'nine' => 0], FULL);
    }
    game_finish($gw);
    foreach ($expected as $chip => $extra) {
        same(289.0 + $extra, (float) $db->fetch('SELECT players_points v FROM fantasy_club_gameweek_points WHERE club_season_id = ?', [$clubs[$chip]])['v'], $chip);
    }
});

test('tactical: Wildcard bez penalizace a nejde vrátit po použití; Money Boost nepřidá trvalý kapitál ani duplicitu', function (): void {
    $w = game_world(3, 2, Positions::MODE);
    [$g1, $g2] = $w['gws'];
    $db = fantasy_db();
    $db->query('UPDATE fantasy_chips SET is_active = 1');
    game_open($g1);
    $cs = game_club(991);
    $mb = game_club(992);
    $five = t5_five($w);
    t5_team($cs, $five);
    t5_team($mb, $five);
    game_lock($g1);
    game_match($w['tournaments'][0], $five['CAPTAIN'], $five['POWER'], 6, 2, 'LAST_32', FULL, FULL);
    game_finish($g1);
    game_open($g2);
    $t = f()->teams;
    $t->activateChip(cs_fresh($cs), ['chip' => 'WILDCARD'], 991);
    $all = array_map(static fn (string $pos): array => ['out' => $five[$pos], 'in' => $w['p'][T5[$pos]][1]], array_keys($five));
    $v = $t->confirm(cs_fresh($cs), ['transfers' => $all], 'wild-991-aaaaa', 991);
    same(0.0, $v['penalty']);
    throws(fn () => $t->deactivateChip(cs_fresh($cs), 991), FantasyException::class);
    // Money Boost
    $cash = f()->ledger->balance((int) $mb['id']);
    throws(fn () => $t->activateChip(cs_fresh($mb), ['chip' => 'MONEY_BOOST', 'temporary' => ['WARRIOR' => $five['POWER']]], 992), FantasyException::class);
    $t->activateChip(cs_fresh($mb), ['chip' => 'MONEY_BOOST', 'temporary' => ['WARRIOR' => $w['p']['ELITE'][1]]], 992);
    same('MONEY_BOOST_ACTIVE', $t->preview(cs_fresh($mb), ['transfers' => [['out' => $five['POWER'], 'in' => $w['p']['ELITE'][2]]]])['errors'][0]['code']);
    // Výměna pozic po zapnutí: dočasný hráč nahrazuje stále téhož hráče
    $t->confirm(cs_fresh($mb), ['positions' => [$five['WARRIOR'] => 'SNIPER', $five['SNIPER'] => 'WARRIOR']], 'mbsw-992-aaaaa', 992);
    game_lock($g2);
    $row = $db->fetch('SELECT lp.* FROM fantasy_gameweek_lineup_players lp JOIN fantasy_gameweek_lineups l ON l.id = lp.lineup_id WHERE l.gameweek_id = ? AND l.club_season_id = ? AND lp.is_temporary = 1', [$g2, (int) $mb['id']]);
    same(['SNIPER', $w['p']['ELITE'][1]], [(string) $row['slot_code'], (int) $row['player_id']]);
    same($cash, f()->ledger->balance((int) $mb['id']));
    ok(in_array($five['WARRIOR'], array_values(t5_positions($mb)), true), 'původní hráč klubu zůstal');
});

test('tactical: převod sestav z kategorií zachová hráče, ceny i hotovost a čeká na potvrzení; historie se nepřepočítá', function (): void {
    $w = game_world(3, 2);
    [$g1, $g2] = $w['gws'];
    game_open($g1);
    $cs = game_club(1001);
    game_team($cs, $w);
    game_lock($g1);
    game_match($w['tournaments'][0], $w['p']['SUPERSTAR'][0], $w['p']['SUPERSTAR'][1], 6, 2);
    game_finish($g1);
    $db = fantasy_db();
    $classic = $db->fetch('SELECT total_points, breakdown_json FROM fantasy_club_gameweek_points WHERE gameweek_id = ?', [$g1]);
    $owned = $db->fetchAll('SELECT player_id, purchase_price FROM fantasy_squad_players ORDER BY player_id');
    $cash = f()->ledger->balance((int) $cs['id']);
    $rules = json_decode((string) $db->fetch('SELECT rules_json FROM fantasy_seasons WHERE id = ?', [$w['season_id']])['rules_json'], true);
    $db->query('UPDATE fantasy_seasons SET rules_json = ? WHERE id = ?', [json_encode(['game_mode' => Positions::MODE, 'rotation' => ['enabled' => false] + $rules['rotation']] + $rules), $w['season_id']]);
    game_open($g2);
    same($owned, $db->fetchAll('SELECT player_id, purchase_price FROM fantasy_squad_players ORDER BY player_id'));
    same($cash, f()->ledger->balance((int) $cs['id']));
    $pos = t5_positions($cs);
    same(Positions::codes(), array_keys($pos));
    same('PROPOSED', f()->teams->view(cs_fresh($cs))['positions_status']);
    same('CONFIRMED', f()->teams->confirm(cs_fresh($cs), [], 'confirm-1001-aaa', 1001)['positions_status']);
    f()->scoring()->scorePlayers($g1);
    f()->scoring()->scoreLineups($g1, true);
    same($classic, $db->fetch('SELECT total_points, breakdown_json FROM fantasy_club_gameweek_points WHERE gameweek_id = ?', [$g1]), 'odehrané kolo CLASSIC beze změny');
    game_lock($g2);
    same(1, (int) $db->fetch('SELECT is_valid v FROM fantasy_gameweek_lineups WHERE gameweek_id = ?', [$g2])['v']);
});

test('tactical: skills jen z ověřených dat – malý vzorek a chybějící statistiky = null, specialisté vyjdou podle statistik', function (): void {
    $w = game_world(3, 1, Positions::MODE);
    $players = array_merge(...array_values($w['p']));
    Clock::freeze('2099-03-01 12:00:00');
    $pi = new PlayerIntelligence(fantasy_db());
    $r = $pi->update($w['season_id'], null, []);
    same(0, $r['players'], 'bez zápasů žádné skills');
    // Hráč 0 = samé 180, hráč 1 = vysoké zavírání, hráč 2 = nejvyšší průměr
    t5_history($players, static fn (int $i, int $r): array => ['avg' => $i === 2 ? 104.0 : 88.0 + ($i % 4), '180' => $i === 0 ? 7 : $i % 3, 'ton' => $i === 1 ? 4 : $i % 2, '170' => 0, 'nine' => null]);
    $pi->update($w['season_id'], null, []);
    $s = array_column(fantasy_db()->fetchAll('SELECT * FROM fantasy_player_skills'), null, 'player_id');
    same(99, (int) $s[$players[0]]['power']);
    same(99, (int) $s[$players[1]]['finishing']);
    same(99, (int) $s[$players[2]]['accuracy']);
    $best = static fn (int $p): array => array_map('intval', array_column(fantasy_db()->fetchAll('SELECT position_id, fit FROM fantasy_player_position_fit WHERE player_id = ?', [$p]), 'fit', 'position_id'));
    foreach ([0 => 'POWER', 1 => 'FINISHER', 2 => 'SNIPER'] as $i => $pos) {
        $fit = $best($players[$i]);
        unset($fit[1]);
        same(Positions::IDS[$pos], array_search(max($fit), $fit, true), $pos);
    }
    same(round(0.25 * $s[$players[0]]['leadership'] + 0.15 * 99 + 0.15 * $s[$players[0]]['finishing'] + 0.2 * $s[$players[0]]['accuracy'] + 0.25 * $s[$players[0]]['winning']), (float) $s[$players[0]]['ovr']);
    // Stejná data = stejný výsledek
    $pi->update($w['season_id'], null, []);
    same(array_column($s, 'ovr', 'player_id'), array_column(fantasy_db()->fetchAll('SELECT * FROM fantasy_player_skills'), 'ovr', 'player_id'));
    // Budoucí zápas výpočet k dřívějšímu datu neovlivní
    $h = new MatchHistory(fantasy_db(), '2099-01-31 00:00:00', PositionScoring::current(fantasy_db()));
    same([], $h->players);
    // Bez 180 není Power ani OVR – nic se nedomýšlí
    fantasy_db()->query('UPDATE pro_match_statistics SET maximums_180 = NULL');
    $pi->update($w['season_id'], null, []);
    $x = fantasy_db()->fetch('SELECT * FROM fantasy_player_skills WHERE player_id = ?', [$players[0]]);
    same([null, null, 'LIMITED'], [$x['power'], $x['ovr'], $x['data_status']]);
    ok($x['accuracy'] !== null);
    same('1.00', number_format(array_sum(SkillEngine::OVR), 2));
});

test('tactical: optimizer projde všech 120 rozmístění a nejlepší pětice se vejde do rozpočtu', function (): void {
    $values = [];
    mt_srand(5);
    for ($p = 1; $p <= 9; $p++) {
        foreach (Positions::codes() as $c) {
            $values[$p][$c] = (float) mt_rand(1, 100);
        }
    }
    $m = ['values' => array_slice($values, 0, 5, true)];
    $best = -1.0;
    $n = 0;
    $perm = static function (array $left, array $map) use (&$perm, &$best, &$n, $m): void {
        if ($left === []) {
            $n++;
            $best = max($best, LineupOptimizer::total($m, $map));
        }
        foreach ($left as $i => $c) {
            $rest = $left;
            unset($rest[$i]);
            $perm($rest, $map + [count($map) + 1 => $c]);
        }
    };
    $perm(Positions::codes(), []);
    same(120, $n);
    same($best, LineupOptimizer::total($m, LineupOptimizer::assign($m)));
    $prices = [1 => 40, 2 => 35, 3 => 30, 4 => 25, 5 => 20, 6 => 10, 7 => 8, 8 => 5, 9 => 3];
    $team = LineupOptimizer::best(['values' => $values], $prices, 60);
    ok(array_sum(array_intersect_key($prices, array_flip($team))) <= 60);
    same(5, count(array_unique($team)));
    same(null, LineupOptimizer::best(['values' => $values], $prices, 45), 'nejlevnější pětice stojí 46');
});

test('tactical: trh podle pozice, odznaky jen z dat, optimizer, analýza a Smart Transfer respektují rozpočet', function (): void {
    $w = game_world(5, 1, Positions::MODE);
    $players = array_merge(...array_values($w['p']));
    t5_history($players, static fn (int $i, int $r): array => ['avg' => 86.0 + ($i * 7 % 17), '180' => $i % 5, 'ton' => $i % 3, '170' => 0, 'nine' => 0]);
    Clock::freeze('2099-03-01 12:00:00');
    $m = new App\Fantasy\Tactical\TacticalMarket(fantasy_db());
    game_open($w['gws'][0]);
    $r = $m->search($w['season_id'], ['position' => 'POWER', 'sort' => 'fit', 'per_page' => 100]);
    same(25, $r['total']);
    $fits = array_map(static fn (array $p): int => $p['tactical']['positions']['POWER']['fit'], $r['players']);
    $sorted = $fits;
    rsort($sorted);
    same($sorted, $fits);
    ok($r['players'][0]['tactical']['positions']['POWER']['expected_points'] !== null);
    same('INVALID_POSITION', (function () use ($m, $w): string {
        try {
            $m->search($w['season_id'], ['position' => 'X']);
        } catch (FantasyException $e) {
            return $e->errorCode;
        }

        return '';
    })());
    $cheap = $m->search($w['season_id'], ['position' => 'SNIPER', 'max_price' => 10_000_000, 'available' => 1]);
    foreach ($cheap['players'] as $p) {
        ok($p['price']['amount'] <= 10_000_000 && $p['entry_status'] === 'CONFIRMED');
    }
    $cs = game_club(1101);
    $auto = f()->teams->autopick(cs_fresh($cs));
    ok($auto['cost']['amount'] <= 100_000_000 && $auto['basis'] === 'EXPECTED');
    ok(isset($auto['players'][0]['tactical']['positions']['CAPTAIN']) && array_key_exists('country', $auto['players'][0]), 'návrh nese kartu hráče');
    // Sestava poskládaná z nejlevnějších a schválně naopak
    $five = array_combine(Positions::codes(), array_map(static fn (array $p): int => $p['player_id'], array_slice($m->search($w['season_id'], ['sort' => 'price_asc'])['players'], 0, 5)));
    t5_team($cs, $five);
    $view = f()->teams->view(cs_fresh($cs));
    $adv = new App\Fantasy\Tactical\TacticalAdvisor(fantasy_db());
    $o = $adv->optimize($view);
    ok($o['recommended_expected'] >= $o['current_expected']);
    same(5, count($o['recommended']));
    same($five, t5_positions($cs), 'návrh nic nezměnil');
    $a = $adv->analysis($view, cs_fresh($cs));
    ok($a['smart_transfers'] !== [] && isset($a['smart_transfers'][0]['in']['tactical']['positions']) && array_key_exists('photo', $a['smart_transfers'][0]['in']));
    foreach ($a['smart_transfers'] as $s) {
        $plan = f()->teams->preview(cs_fresh($cs), ['transfers' => [['out' => $s['out']['player_id'], 'in' => $s['in']['player_id']]]]);
        same([], $plan['errors']);
        same($s['cash_after']['amount'], $plan['cash_after']['amount'] ?? $plan['cash_after']);
    }
    foreach (['skills', 'fit', 'performance'] as $method) {
        same($five['POWER'], $m->$method($w['season_id'], $five['POWER'])['player_id']);
    }
    same(10, count($m->schedule($five['POWER'])['matches']));
});

test('tactical: cena podle výkonu na pozici vůči ostatním, průměrný index kolem nuly, Captain 2× cenu nezvedá', function (): void {
    $w = game_world(4, 3, Positions::MODE);
    $players = array_merge(...array_values($w['p']));
    $star = $w['p']['UNDERDOG'][3];
    foreach ($w['gws'] as $g => $gw) {
        game_open($gw);
        game_lock($gw);
        foreach (array_chunk($players, 2) as $i => [$a, $b]) {
            $s = static fn (int $p): array => ['avg' => 92.0 + ($p + $g) % 5, '180' => $p === $star ? 9 : ($p + $g) % 3, 'ton' => ($p + $g) % 2, '170' => 0, 'nine' => 0];
            game_match($w['tournaments'][$g], $a, $b, 6, 3 + $i % 3, 'LAST_32', $s($a), $s($b));
        }
        game_finish($gw);
    }
    $rows = array_column(fantasy_db()->fetchAll('SELECT * FROM fantasy_price_calculations WHERE after_gameweek_id = ?', [$w['gws'][2]]), null, 'player_id');
    same('v3', $rows[$star]['algorithm_version']);
    same(max(array_map('floatval', array_column($rows, 'fantasy_score'))), (float) $rows[$star]['fantasy_score'], 'nejlepší Power na trhu');
    same('POWER', json_decode((string) $rows[$star]['inputs_json'], true)['best_position']);
    ok(abs(array_sum(array_map('floatval', array_column($rows, 'fantasy_score'))) / count($rows)) < 3.0, 'faktor pozice vycentrovaný');
    foreach ($rows as $r) {
        ok(abs((int) $r['new_price'] - (int) $r['old_price']) <= 1_000_000 && (int) $r['new_price'] >= 3_000_000);
    }
});

test('tactical admin: koncept matice, simulace, aktivace od kola, audit a neměnnost', function (): void {
    $a = new \App\Fantasy\Admin\TacticalAdmin(f());
    $w = game_world(3, 3, Positions::MODE);
    game_open($w['gws'][0]);
    $five = t5_five($w);
    $cs = game_club(931);
    t5_team($cs, $five);
    game_lock($w['gws'][0]);
    foreach ($five as $pos => $p) {
        game_match($w['tournaments'][0], $p, $w['p'][T5[$pos]][2], 6, 4, 'LAST_32', ['avg' => 106.2, '180' => 5, 'ton' => 2, '170' => 0, 'nine' => 0], FULL);
    }
    game_finish($w['gws'][0]);
    throws(fn () => $a->createVersion(ADMIN_ID, 1, 'Chyba', ['positions' => ['WARRIOR' => ['MATCH_WIN' => '999']]], null, ''), FantasyException::class, 'INVALID_POINTS');
    $id = $a->createVersion(ADMIN_ID, 1, 'Slabší Warrior', ['positions' => ['WARRIOR' => ['MATCH_WIN' => '15,5']]], 3, 'Zkouška');
    $sim = $a->simulate($id);
    same([54.0, 51.5], [$sim['positions']['WARRIOR']['now'], $sim['positions']['WARRIOR']['new']]);
    same([80.0, 80.0], [$sim['positions']['CAPTAIN']['now'], $sim['positions']['CAPTAIN']['new']]);
    same([289.0, 286.5], [$sim['team']['now'], $sim['team']['new']]);
    throws(fn () => $a->activateVersion(ADMIN_ID, $id, ''), FantasyException::class, 'REASON_REQUIRED');
    $a->activateVersion(ADMIN_ID, $id, 'Vyvážení Warriora');
    same([1, 2], [PositionScoring::current(fantasy_db(), 2)->snapshot['version'], PositionScoring::current(fantasy_db(), 3)->snapshot['version']], 'platí až od třetího kola');
    throws(fn () => $a->deleteDraft(ADMIN_ID, $id), FantasyException::class, 'NOT_DRAFT');
    throws(fn () => fantasy_db()->query('UPDATE fantasy_position_scoring_rules SET points = 1 WHERE version_id = ?', [$id]), PDOException::class);
    same(['from' => 18.0, 'to' => 15.5], $a->scoring()['versions'][0]['changes']['WARRIOR · MATCH_WIN']);
    same(1, count(audits('position_scoring.activate')));
    throws(fn () => $a->updatePosition(ADMIN_ID, 'POWER', ['name' => 'Power', 'short_code' => 'PWR', 'icon' => 'bolt', 'color' => 'red;x', 'tagline' => 'a', 'description' => 'b'], 'Změna barvy'), FantasyException::class, 'INVALID_COLOR');
    $r = $a->recalculate(ADMIN_ID, 'Ruční přepočet');
    ok($r['players'] > 0);
    same(5, count($a->balance()['positions']));
    $a->intelligence();
    $a->skills('');
});

test('tactical statistiky: speciální žebříčky, nejlepší volba a karta nově zapnutá klubům v sezóně', function (): void {
    $w = game_world(3, 2, Positions::MODE);
    game_open($w['gws'][0]);
    $five = t5_five($w);
    $cs = game_club(932);
    t5_team($cs, $five);
    same(0, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_club_chips WHERE chip_code IN ('POWER_SURGE', 'FREE_PASS', 'GIANT_KILLER')")['c'], 'klasické ani vypnuté karty se nerozdávají');
    ga()->toggleChip(ADMIN_ID, 'POWER_SURGE', true, 'Zapnutí po simulaci');
    same(1, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_club_chips WHERE club_season_id = ? AND chip_code = 'POWER_SURGE'", [(int) $cs['id']])['c']);
    game_lock($w['gws'][0]);
    foreach ($five as $pos => $p) {
        game_match($w['tournaments'][0], $p, $w['p'][T5[$pos]][2], 6, 4, 'LAST_32', ['avg' => 106.2, '180' => 5, 'ton' => 2, '170' => 0, 'nine' => 0], FULL);
    }
    game_finish($w['gws'][0]);
    f()->leaderboards->rebuild($w['season_id']);
    $m = (new \App\Fantasy\Tactical\TacticalStats(fantasy_db()))->manager((int) $cs['id']);
    same([80.0, 55.0, 48.0, 52.0, 54.0], array_column($m['positions'], 'points'));
    same(49.0, $m['specialization_points']);
    same('POWER', $m['best_pick']['position']);
    same(6, count($m['boards']));
    same(49.0, f()->leaderboards->page($w['season_id'], 'POSITION', 'MASTERMIND', 1, 10, (int) $cs['id'])['me']['points']);
    same(1, f()->leaderboards->page($w['season_id'], 'SEASON', '', 1, 10, null)['total']);
});
