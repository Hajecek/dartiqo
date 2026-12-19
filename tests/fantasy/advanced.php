<?php

declare(strict_types=1);

/**
 * Fáze 9: mise, Manager XP, trofeje, Hall of Fame, Head-to-Head, divize, Premier League Fantasy, Scout.
 * Všechno kosmetické nebo samostatné – žádný vliv na rozpočet a ceny hlavní hry.
 */

use App\Fantasy\Club\ManagerXp;
use App\Fantasy\Community\HeadToHead;
use App\Fantasy\Progression\MissionEngine;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;

/** Nahradí mise kola známými šablonami (výběr je jinak deterministický, ale náhodně vypadající). */
function adv_missions(int $gw, array $codes): void
{
    $db = fantasy_db();
    $g = $db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ?', [$gw]);
    $db->query('DELETE FROM fantasy_missions WHERE gameweek_id = ?', [$gw]);
    foreach ($codes as $c) {
        $t = MissionEngine::TEMPLATES[$c];
        $db->insert('fantasy_missions', ['season_id' => (int) $g['season_id'], 'gameweek_id' => $gw, 'code' => $c, 'name' => $t['name'], 'description' => $t['description'],
            'criteria_json' => Text::json($t['criteria']), 'reward_points' => $t['points'], 'reward_xp' => $t['xp']]);
    }
}

function adv_xp(int $clubId, ?string $reason = null): int
{
    return (int) fantasy_db()->fetch('SELECT COALESCE(SUM(amount), 0) x FROM fantasy_xp_transactions WHERE club_id = ?' . ($reason === null ? '' : ' AND reason_code LIKE ?'),
        $reason === null ? [$clubId] : [$clubId, $reason . '%'])['x'];
}

function adv_trophies(string $code): array
{
    return array_map('intval', array_column(fantasy_db()->fetchAll('SELECT club_id FROM fantasy_trophies WHERE trophy_code = ? ORDER BY club_id', [$code]), 'club_id'));
}

test('mise: 3 stejné pro všechny při otevření, body jako krok 9 v součtu kola, XP po uzavření jednou, oprava výsledku XP vrátí', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    $t = $w['tournaments'][0];
    $p = $w['p'];
    game_open($gw);
    same(MissionEngine::PER_GAMEWEEK, count(f()->missions()->forGameweek($gw)), 'mise vznikly při otevření');
    $g = f()->gameweeks()->find($gw);
    same(0, f()->missions()->createFor($g), 'opakované vytvoření nic nepřidá');
    adv_missions($gw, ['CAPTAIN_DOUBLE', 'STEADY_HAND', 'UNDERDOG_HERO']);
    $a = game_club(731);
    $b = game_club(732);
    game_team($a, $w, 0);
    game_team($b, $w, 1);
    game_lock($gw);
    // Kapitán A (Superstar 0) vyhraje 2 zápasy; Underdog 1 (u B) získá přes 10 bodů
    game_match($t, $p['SUPERSTAR'][0], $p['ELITE'][2], 6, 3, 'LAST_32');
    $final = game_match($t, $p['SUPERSTAR'][0], $p['CHALLENGER'][2], 6, 2, 'FINAL');
    game_match($t, $p['UNDERDOG'][1], $p['CONTENDER'][2], 6, 1, 'LAST_64');
    game_finish($gw);
    $row = static fn (array $cs): array => fantasy_db()->fetch('SELECT * FROM fantasy_club_gameweek_points WHERE club_season_id = ?', [(int) $cs['id']]);
    same(7.0, (float) $row($a)['mission_points'], 'Kapitánská dvojka 5 + Klidná ruka 2');
    same(8.0, (float) $row($b)['mission_points'], 'Klidná ruka 2 + Hrdina zdola 6');
    same(round((float) $row($a)['players_points'] + 7.0, 2), (float) $row($a)['total_points']);
    $clubA = (int) $a['club_id'];
    same(125, adv_xp($clubA, 'MISSION'), 'XP misí: 75 + 50');
    $missions = f()->missions()->forGameweek($gw, (int) $a['id']);
    same(['COMPLETED', 'COMPLETED', 'FAILED'], array_column($missions, 'status'));
    // Opakovaný přepočet nic nezdvojí
    f()->gameweeks()->score($gw);
    same(125, adv_xp($clubA, 'MISSION'));
    // Oprava: finále ve skutečnosti vyhrál soupeř → kapitán má 1 výhru, mise propadne, XP se vrátí storno zápisem
    fantasy_db()->query("UPDATE pro_matches SET winner = 'PLAYER_B', legs_a = 2, legs_b = 6, revision = 2 WHERE id = ?", [$final]);
    fantasy_db()->query('UPDATE pro_match_statistics SET legs_won = IF(player_id = ?, 2, 6) WHERE match_id = ?', [$p['SUPERSTAR'][0], $final]);
    f()->gameweeks()->score($gw);
    same(2.0, (float) $row($a)['mission_points']);
    same(50, adv_xp($clubA, 'MISSION'), 'storno XP za propadlou misi');
    ok((int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_xp_transactions WHERE club_id = ? AND amount < 0", [$clubA])['c'] > 0, 'storno je dohledatelný zápis');
});

test('trofeje a XP: Gameweek Champion, XP za účast/umístění, oprava trofej přesune, XP nemění rozpočet, kosmetika jen odemčená', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    $t = $w['tournaments'][0];
    $p = $w['p'];
    game_open($gw);
    adv_missions($gw, []);
    $a = game_club(741);
    $b = game_club(742);
    game_team($a, $w, 0);
    game_team($b, $w, 1);
    game_lock($gw);
    game_match($t, $p['SUPERSTAR'][0], $p['SUPERSTAR'][1], 6, 3, 'FINAL');
    game_finish($gw);
    $clubA = (int) $a['club_id'];
    $clubB = (int) $b['club_id'];
    same([$clubA], adv_trophies('GAMEWEEK_CHAMPION'));
    // A: založení 50 + účast 50 + TOP 1 % 300 + Gameweek Champion 500 + Monthly Champion 1500 (jediné kolo měsíce);
    // B: založení 50 + účast 50 (2. z 2 = mimo pásma)
    same([$clubA], adv_trophies('MONTHLY_CHAMPION'));
    same(2400, adv_xp($clubA));
    same(100, adv_xp($clubB));
    same(2, f()->trophies()->cabinet($clubA)['total'], 'Gameweek + Monthly Champion');
    // Oprava (bodová korekce admina) → vítězem kola je B: trofej i XP se přesunou
    fantasy_db()->insert('fantasy_score_adjustments', ['club_season_id' => (int) $b['id'], 'gameweek_id' => $gw, 'points' => 500, 'reason' => 'Test korekce']);
    f()->gameweeks()->score($gw);
    same([$clubB], adv_trophies('GAMEWEEK_CHAMPION'));
    same([$clubB], adv_trophies('MONTHLY_CHAMPION'));
    same(100, adv_xp($clubA), 'A přišel o umístění i trofeje');
    same(2400, adv_xp($clubB));
    // XP nic nedává do rozpočtu
    $before = f()->clubs->payload(club_row(741), cs_fresh($a), f()->seasons->current())['season']['finance'];
    f()->xp()->grant($clubA, 200_000, 'TEST', 'test:legend');
    same(6, (int) club_row(741)['manager_level'], 'Legend');
    same($before, f()->clubs->payload(club_row(741), cs_fresh($a), f()->seasons->current())['season']['finance'], 'rozpočet beze změny');
    // Kosmetika: odemčená úrovní, zamčená nejde
    throws(fn () => f()->xp()->select($clubB, ['title' => 'legend']), FantasyException::class, 'COSMETIC_LOCKED');
    throws(fn () => f()->xp()->select($clubB, ['frame' => 'professional']), FantasyException::class, 'COSMETIC_LOCKED');
    same('legend', f()->xp()->select($clubA, ['title' => 'legend', 'frame' => 'frame_gold'])['title']['code']);
    same('frame_gold', f()->clubs->payload(club_row(741), null, null)['cosmetics']['frame']['code']);
    same(null, f()->xp()->select($clubA, ['title' => null])['title']);
});

test('konec sezóny: Season Champion, Hall of Fame se soukromím, opakované ukončení nic nezdvojí', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    $t = $w['tournaments'][0];
    $p = $w['p'];
    game_open($gw);
    adv_missions($gw, []);
    $a = game_club(751);
    $b = game_club(752);
    game_team($a, $w, 0);
    game_team($b, $w, 1);
    game_lock($gw);
    game_match($t, $p['SUPERSTAR'][0], $p['SUPERSTAR'][1], 6, 3, 'FINAL');
    game_finish($gw);
    $sid = $w['season_id'];
    throws(fn () => ga()->finishSeason(ADMIN_ID, $sid), FantasyException::class, 'SEASON_NOT_FINISHED');
    ga()->seasonStatus(ADMIN_ID, $sid, 'FINISHED', 'Konec testovací sezóny');
    same([(int) $a['club_id']], adv_trophies('SEASON_CHAMPION'));
    $hof = f()->trophies()->hallOfFame();
    same('Club 751', $hof['seasons'][0]['champions'][0]['name']);
    same('BEST_GAMEWEEK', $hof['records'][0]['code']);
    // Skrytý profil = v síni slávy anonymně
    f()->profiles()->setVisibility(751, 'NOBODY');
    $hof = f()->trophies()->hallOfFame();
    same('Soukromý klub', $hof['seasons'][0]['champions'][0]['name']);
    same(null, $hof['seasons'][0]['champions'][0]['club_id']);
    $count = (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_trophies')['c'];
    $xp = adv_xp((int) $a['club_id']);
    ga()->finishSeason(ADMIN_ID, $sid);
    same($count, (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_trophies')['c']);
    same($xp, adv_xp((int) $a['club_id']));
});

test('Head-to-Head: rozpis při uzávěrce (lichý počet = volno), 3/1/0 z bodů kola, oprava se promítne, kruhový systém', function (): void {
    // Každý s každým: 6 klubů = 5 kol, každá dvojice přesně jednou
    $seen = [];
    for ($r = 0; $r < 5; $r++) {
        foreach (HeadToHead::pairings([1, 2, 3, 4, 5, 6], $r) as [$x, $y]) {
            $seen[min($x, $y) . '-' . max($x, $y)] = ($seen[min($x, $y) . '-' . max($x, $y)] ?? 0) + 1;
        }
    }
    same(15, count($seen));
    same([1], array_values(array_unique($seen)));
    $w = game_world();
    $gw = $w['gws'][0];
    $t = $w['tournaments'][0];
    $p = $w['p'];
    $a = game_club(761);
    $b = game_club(762);
    $c = game_club(763);
    throws(fn () => f()->leagues()->create(club_row(761), sid(), ['name' => 'Bad Type', 'type' => 'KNOCKOUT']), FantasyException::class, 'INVALID_TYPE');
    $league = f()->leagues()->create(club_row(761), sid(), ['name' => 'H2H Liga', 'type' => 'HEAD_TO_HEAD']);
    same('HEAD_TO_HEAD', $league['type']);
    same(HeadToHead::MAX_MEMBERS, $league['max_members']);
    f()->leagues()->joinByCode(club_row(762), sid(), (string) $league['invite_code']);
    f()->leagues()->joinByCode(club_row(763), sid(), (string) $league['invite_code']);
    game_open($gw);
    adv_missions($gw, []);
    game_team($a, $w, 0);
    game_team($b, $w, 1);
    game_team($c, $w, 2);
    game_lock($gw);
    $fixtures = f()->headToHead()->fixtures($league['id']);
    same(2, count($fixtures));
    same(1, count(array_filter($fixtures, static fn (array $f): bool => $f['bye'])), 'lichý počet = jedno volno');
    game_match($t, $p['SUPERSTAR'][0], $p['SUPERSTAR'][1], 6, 3, 'FINAL');
    game_match($t, $p['SUPERSTAR'][2], $p['ELITE'][1], 6, 0, 'LAST_32');
    game_finish($gw);
    $table = f()->headToHead()->standings($league['id']);
    same(3, count($table));
    $played = array_values(array_filter($table, static fn (array $r): bool => $r['played'] === 1));
    same(2, count($played), 'zápas hrají dva kluby, třetí má volno');
    same(3, $played[0]['points']);
    same(0, $played[1]['points']);
    $detail = f()->leagues()->detail($league['id'], club_row(761));
    ok($detail['head_to_head'] !== null && count($detail['head_to_head']['standings']) === 3, 'H2H v detailu ligy');
    // Oprava: poražený dostane korekci → výsledek se otočí bez zásahu do rozpisu
    $loserClub = (int) $played[1]['club']['id'];
    $loserCs = (int) fantasy_db()->fetch('SELECT id FROM fantasy_club_seasons WHERE club_id = ?', [$loserClub])['id'];
    fantasy_db()->insert('fantasy_score_adjustments', ['club_season_id' => $loserCs, 'gameweek_id' => $gw, 'points' => 1000, 'reason' => 'Test korekce']);
    f()->gameweeks()->score($gw);
    $table = f()->headToHead()->standings($league['id']);
    same($loserClub, $table[0]['club']['id']);
    same(3, $table[0]['points']);
    // Konec sezóny: trofej vítězi H2H ligy
    ga()->seasonStatus(ADMIN_ID, $w['season_id'], 'FINISHED', 'Konec testovací sezóny');
    same([$loserClub], adv_trophies('H2H_CHAMPION'));
});

test('divize: pyramida po 20 při otevření kola, idempotentní zařazení, na konci sezóny 1 postup a 3 sestupy', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    for ($u = 800; $u < 825; $u++) {
        game_club($u);
    }
    game_open($gw);
    $db = fantasy_db();
    $tiers = $db->fetchAll('SELECT d.tier, d.group_no, COUNT(m.id) n FROM fantasy_divisions d JOIN fantasy_division_members m ON m.division_id = d.id GROUP BY d.id ORDER BY d.tier, d.group_no');
    same([[1, 1, 20], [2, 1, 5]], array_map(static fn (array $r): array => [(int) $r['tier'], (int) $r['group_no'], (int) $r['n']], $tiers));
    same(0, f()->divisions()->assign(sid()), 'podruhé nikoho nepřidá');
    $mine = f()->divisions()->forClub(sid(), (int) club_row(800)['id']);
    same('Premier Division', $mine['name']);
    same(3, $mine['relegation_places']);
    same('Championship A', f()->divisions()->forClub(sid(), (int) club_row(824)['id'])['name']);
    // Pozdní klub jde do volné skupiny
    game_club(830);
    same(1, f()->divisions()->assign(sid()));
    $sid = sid();
    $db->query("UPDATE fantasy_seasons SET status = 'FINISHED' WHERE id = ?", [$sid]);
    $r = f()->divisions()->finish($sid, f()->trophies());
    same(['promoted' => 1, 'relegated' => 3], $r);
    same(1, count(adv_trophies('DIVISION_PROMOTED')));
    same(3, (int) $db->fetch("SELECT COUNT(*) c FROM fantasy_division_members WHERE movement = 'RELEGATED'")['c']);
});

test('Premier League Fantasy: samostatná řada kol, 3 hráči + kapitán ×2, uzávěrka na serveru, bez cen a odměn hlavní hry', function (): void {
    $w = game_world();
    $p = $w['p'];
    $db = fantasy_db();
    $src = (int) $db->fetch("SELECT id FROM pro_data_sources WHERE code = 'openai_web_search'")['id'];
    $pl = fixture_tournament('2099:pl_night_1', 'Premier League Night 1', '2099-03-05');
    $db->query("UPDATE pro_tournaments SET category = 'PREMIER_LEAGUE', status = 'SCHEDULED', verification_status = 'VERIFIED', first_match_at = '2099-03-05 19:00:00', timezone = 'Europe/London' WHERE id = ?", [(int) $pl['id']]);
    $night = [$p['SUPERSTAR'][0], $p['SUPERSTAR'][1], $p['SUPERSTAR'][2], $p['ELITE'][0]];
    foreach ($night as $pid) {
        $db->insert('pro_tournament_entries', ['tournament_id' => (int) $pl['id'], 'player_id' => $pid, 'status' => 'CONFIRMED', 'source_id' => $src, 'verification_status' => 'VERIFIED']);
    }
    // Do Premier League Fantasy patří jen večer Premier League
    $other = fixture_tournament('2099:other_x', 'Other X', '2099-03-06');
    $db->query("UPDATE pro_tournaments SET verification_status = 'VERIFIED', fantasy_eligible = 1 WHERE id = ?", [(int) $other['id']]);
    throws(fn () => ga()->createGameweek(ADMIN_ID, sid(), 'PL špatně', [(int) $other['id']], 'BASIC', 'PREMIER_LEAGUE'), FantasyException::class, 'TOURNAMENT_NOT_ELIGIBLE');
    $gw = ga()->createGameweek(ADMIN_ID, sid(), 'PL Night 1', [(int) $pl['id']], 'BASIC', 'PREMIER_LEAGUE');
    $g = f()->gameweeks()->find($gw);
    same('SPECIAL', $g['competition']);
    same(1001, (int) $g['sequence'], 'vlastní řada mimo okno rotace');
    // Další hlavní kolo pokračuje řadou hlavní soutěže
    $next = fixture_tournament('2099:gw_open_9', 'GW Open 9', '2099-04-20');
    $db->query("UPDATE pro_tournaments SET verification_status = 'VERIFIED', fantasy_eligible = 1 WHERE id = ?", [(int) $next['id']]);
    same(2, (int) f()->gameweeks()->find(ga()->createGameweek(ADMIN_ID, sid(), 'GW 2', [(int) $next['id']], 'BASIC'))['sequence']);
    game_open($gw);
    same('OPEN', f()->gameweeks()->find($gw)['status']);
    same(0, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_missions WHERE gameweek_id = ?', [$gw])['c'], 'mise jen v hlavní hře');
    $a = game_club(771);
    $b = game_club(772);
    $pl = f()->premierLeague();
    same(4, count($pl->gameweekView(f()->gameweeks()->find($gw), null)['players']));
    throws(fn () => $pl->enter(club_row(771), $gw, ['picks' => [$night[0], $night[1]], 'captain' => $night[0]]), FantasyException::class, 'INVALID_PICKS');
    throws(fn () => $pl->enter(club_row(771), $gw, ['picks' => [$night[0], $night[0], $night[1]], 'captain' => $night[0]]), FantasyException::class, 'INVALID_PICKS');
    throws(fn () => $pl->enter(club_row(771), $gw, ['picks' => [$night[0], $night[1], $night[2]], 'captain' => $night[3]]), FantasyException::class, 'CAPTAIN_NOT_PICKED');
    throws(fn () => $pl->enter(club_row(771), $gw, ['picks' => [$night[0], $night[1], $p['UNDERDOG'][0]], 'captain' => $night[0]]), FantasyException::class, 'PLAYER_NOT_AVAILABLE');
    $pl->enter(club_row(771), $gw, ['picks' => [$night[0], $night[1], $night[3]], 'captain' => $night[1]]);
    $view = $pl->enter(club_row(771), $gw, ['picks' => [$night[0], $night[1], $night[3]], 'captain' => $night[0]]);
    same($night[0], $view['entry']['captain'], 'před uzávěrkou jde výběr přepsat');
    $pl->enter(club_row(772), $gw, ['picks' => [$night[1], $night[2], $night[3]], 'captain' => $night[1]]);
    game_lock($gw);
    same('LOCKED', f()->gameweeks()->find($gw)['status']);
    throws(fn () => $pl->enter(club_row(771), $gw, ['picks' => [$night[0], $night[1], $night[2]], 'captain' => $night[0]]), FantasyException::class, 'DEADLINE_PASSED');
    same(0, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_gameweek_lineups WHERE gameweek_id = ?', [$gw])['c'], 'žádné sestavy hlavní hry');
    game_match((int) $db->fetch('SELECT tournament_id FROM fantasy_gameweek_tournaments WHERE gameweek_id = ?', [$gw])['tournament_id'], $night[0], $night[1], 6, 3, 'LEAGUE_NIGHT_FINAL');
    $settle = game_finish($gw);
    same(null, $settle['rewards']);
    same(null, $settle['prices']);
    $pts = static fn (int $pid): float => (float) ($db->fetch('SELECT normalized_points FROM fantasy_player_gameweek_points WHERE gameweek_id = ? AND player_id = ?', [$gw, $pid])['normalized_points'] ?? 0);
    $entryA = $db->fetch('SELECT * FROM fantasy_special_entries WHERE gameweek_id = ? AND club_id = ?', [$gw, (int) $a['club_id']]);
    same('SCORED', $entryA['status']);
    same(round($pts($night[0]) * 2 + $pts($night[1]) + $pts($night[3]), 2), (float) $entryA['points'], 'kapitán ×2');
    same(1, (int) $entryA['gameweek_rank']);
    same([(int) $a['club_id']], adv_trophies('PL_NIGHT_CHAMPION'));
    same(0, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_player_price_history WHERE gameweek_id = ?', [$gw])['c'], 'ceny hlavní hry beze změny');
    same(0, (int) $db->fetch("SELECT COUNT(*) c FROM fantasy_wallet_transactions WHERE kind = 'REWARD'")['c'], 'žádné rozpočtové odměny');
    $standings = $pl->standings(sid(), (int) $a['club_id']);
    same(2, count($standings));
    ok($standings[0]['is_me']);
    same(1, $standings[0]['wins']);
    unset($b);
});

test('Scout: indikátory počítá server z ověřených dat, rotace jen pro vlastní klub, Doubtful jen se zveřejněnou listinou', function (): void {
    $w = game_world(3, 2);
    [$gw1, $gw2] = $w['gws'];
    $t = $w['tournaments'][0];
    $p = $w['p'];
    $db = fantasy_db();
    // Rotace: max. 1 nasazení v okně → po kole 1 jsou hráči klubu A zamčení
    $rules = (array) json_decode((string) $db->fetch('SELECT rules_json FROM fantasy_seasons WHERE id = ?', [sid()])['rules_json'], true);
    $rules['rotation'] = ['max_uses' => 1, 'window' => 10];
    $db->query('UPDATE fantasy_seasons SET rules_json = ? WHERE id = ?', [Text::json($rules), sid()]);
    game_open($gw1);
    $a = game_club(781);
    game_team($a, $w, 0);
    game_lock($gw1);
    game_match($t, $p['UNDERDOG'][2], $p['SUPERSTAR'][2], 6, 2, 'FINAL', ['avg' => 101.5, '180' => 4], ['avg' => 95.0]);
    game_match($t, $p['SUPERSTAR'][0], $p['ELITE'][1], 6, 4, 'LAST_32');
    game_finish($gw1);
    f()->gameweeks()->publish($gw2);
    $db->query("UPDATE pro_tournament_entries SET status = 'WITHDRAWN' WHERE tournament_id = ? AND player_id = ?", [$w['tournaments'][1], $p['ELITE'][2]]);
    $list = f()->scout()->list(sid(), ['per_page' => 50], cs_fresh($a));
    same(15, $list['total']);
    $by = array_column($list['items'], null, 'id');
    ok(in_array('ROTATION_LOCKED', $by[$p['SUPERSTAR'][0]]['indicators'], true), 'vlastní hráč po nasazení zamčený');
    same(0, $by[$p['SUPERSTAR'][0]]['rotation']['remaining']);
    ok(in_array('DOUBTFUL', $by[$p['ELITE'][2]]['indicators'], true), 'odhlášený hráč = Doubtful');
    ok(!in_array('DOUBTFUL', $by[$p['ELITE'][1]]['indicators'], true));
    ok(in_array('MOST_SELECTED', $by[$p['SUPERSTAR'][0]]['indicators'], true), 'v jediné sestavě = 100 % vlastnictví');
    same(100.0, $by[$p['SUPERSTAR'][0]]['ownership_pct']);
    ok(in_array('DIFFERENTIAL', $by[$p['UNDERDOG'][2]]['indicators'], true), 'nikým nevlastněný bodový hráč');
    same('CONFIRMED', $by[$p['UNDERDOG'][2]]['next_gameweek_entry']);
    same('Superstar 3', $by[$p['UNDERDOG'][2]]['last_results'][0]['opponent']);
    same(true, $by[$p['UNDERDOG'][2]]['last_results'][0]['won']);
    // Bez klubu žádná rotace (cizí rotace se neukazuje)
    $anon = f()->scout()->list(sid(), ['indicator' => 'ROTATION_LOCKED'], null);
    same(0, $anon['total']);
    $filtered = f()->scout()->list(sid(), ['indicator' => 'DOUBTFUL'], null);
    same([$p['ELITE'][2]], array_column($filtered['items'], 'id'));
    $detail = f()->scout()->detail(sid(), $p['UNDERDOG'][2], null, f()->market);
    same(1, $detail['stats']['matches']);
    same(100.0, $detail['stats']['win_rate']);
    same(101.5, $detail['stats']['average']);
    same('MATCH_WINNER', $detail['recommended_role']['code'], 'málo ověřených statistik');
    ok(count($detail['points_history']) === 1);
    throws(fn () => f()->scout()->detail(sid(), 999999, null, f()->market), FantasyException::class);
    unset($gw2);
});

test('dartscores: chybějící zavření zůstane null, úplný průběh legů ho dopočítá, neúplný ne', function (): void {
    $card = static fn (array $st, string $label): string => '<span class="round-divider-label">Last 128</span><article class="darts-match-card is-final"><div class="darts-match-context"> <strong>Tue 7 Jul</strong> </div>'
        . '<span class="darts-status final">RESULT</span><div class="darts-score" aria-label="' . $label . '"></div><details data-match-share="' . htmlspecialchars((string) json_encode(['match_id' => 7, 'stats' => $st]), ENT_QUOTES) . '"></details><details data-match-visits-id="7"></details></article>';
    $st = ['average_home' => '95.50', 'average_away' => '90.10', 'home_180s' => '2', 'away_180s' => '0', 'home_checkout_100_plus' => '0', 'away_checkout_100_plus' => '0', 'home_high_checkout' => '121', 'away_high_checkout' => '0',
        'home_checkout_accuracy' => '40%', 'away_checkout_accuracy' => '50% (visits)'];
    $page = App\Fantasy\Data\DartScoresPage::class;
    $m = $page::matches($card($st, 'Michael Smith-ENG 1, Dirk van Duijvenbode 1'), 2026)[0];
    same([7, 'LAST_128', '2026-07-07', ['Michael Smith', 'Dirk van Duijvenbode'], [1, 1]], [$m['id'], $m['round'], $m['date'], $m['players'], $m['score']]);
    same([null, null, 121, 40.0], [$m['stats'][0]['co100'], $m['stats'][0]['co170'], $m['stats'][0]['hi'], $m['stats'][0]['pct']], 'zavření 121 a nula zavření 100+ si odporují');
    same([null, null, null, null], [$m['stats'][1]['co100'], $m['stats'][1]['co170'], $m['stats'][1]['hi'], $m['stats'][1]['pct']], 'nula u vyhraného legu není údaj');
    ok(!$page::isComplete($m));
    $leg = static function (string $winner, array $scores): array {
        $left = ['home' => 501, 'away' => 501];
        $visits = [];
        foreach ($scores as [$side, $score, $darts]) {
            $left[$side] -= $score;
            $visits[] = ['side' => $side, 'score' => $score, 'darts' => $darts, 'home_remaining' => $left['home'], 'away_remaining' => $left['away'], 'checkout' => $left[$side] === 0];
        }

        return ['winner' => $winner, 'complete' => true, 'visits' => $visits];
    };
    $legs = [$leg('home', [['home', 180, 3], ['away', 60, 3], ['home', 180, 3], ['away', 60, 3], ['home', 141, 3]]), $leg('away', [['away', 180, 3], ['home', 100, 3], ['away', 151, 3], ['home', 60, 3], ['away', 170, 3]])];
    $full = $page::withVisits($m, ['legs' => $legs], false);
    same([1, 0, 141, 1], [$full['stats'][0]['co100'], $full['stats'][0]['co170'], $full['stats'][0]['hi'], $full['stats'][0]['nine']]);
    same([0, 1, 170, 1], [$full['stats'][1]['co100'], $full['stats'][1]['co170'], $full['stats'][1]['hi'], $full['stats'][1]['nine']]);
    same([132.2, 124.2, null], [$full['stats'][0]['avg'], $full['stats'][1]['avg'], $full['stats'][0]['pct']], 'průměr z úplného záznamu, úspěšnost z cizího zápasu se nepřebírá');
    $extra = $page::withVisits($m, ['legs' => [...$legs, $legs[0]]], false);
    same([true, $m['stats']], [$extra['partial'], $extra['stats']], 'legy nedávají výsledek zápasu');
    // Poslední leg chybí celý: vítěz mohl zavřít cokoli, poražený už ne
    $won = ['score' => [1, 2]] + $m;
    $cut = $page::withVisits($won, ['legs' => $legs], false);
    same([true, 141, 1, null, 170, null, null], [$cut['partial'], $cut['stats'][0]['hi'], $cut['stats'][0]['co100'], $cut['stats'][0]['180'], $cut['stats'][1]['hi'], $cut['stats'][1]['180'], $cut['stats'][1]['co100']]);
    // Chybí jen poslední návštěva: zbývalo 41, výš než předchozích 170 to být nemůže
    $end = $leg('away', [['away', 180, 3], ['home', 100, 3], ['away', 180, 3], ['home', 60, 3], ['away', 100, 3], ['home', 60, 3]]);
    $cut = $page::withVisits($won, ['legs' => [...$legs, $end]], false);
    same([170, 1, 0, 3], [$cut['stats'][1]['hi'], $cut['stats'][1]['co170'], $cut['stats'][1]['co100'], $cut['stats'][1]['180']]);
    unset($legs[1]['visits'][2]);
    same($m['stats'], $page::withVisits($m, ['legs' => $legs], false)['stats'], 'chybí návštěva');
    $low = $page::matches($card(['home_high_checkout' => '84', 'away_high_checkout' => '0'] + $st, 'A B 6, C D 0'), 2026)[0];
    same([0, 0, 0, 0], [$low['stats'][0]['co100'], $low['stats'][0]['co170'], $low['stats'][1]['co100'], $low['stats'][1]['co170']], 'nižší zavření a žádný leg = jistá nula');
    ok($page::isComplete($low));

    // Na sety může mít zavření i hráč, který žádný set nezískal
    $set = static fn (int $n, array $l): array => ['set' => $n] + $l;
    $html = $card(['home_high_checkout' => '89', 'away_high_checkout' => '0'] + $st, 'A B 1, C D 0');
    same([null, null, null], [$page::matches($html, 2026, true)[0]['stats'][1]['hi'], $page::matches($html, 2026, true)[0]['stats'][1]['co100'], $page::matches($html, 2026, true)[0]['stats'][1]['co170']]);
    $home = $leg('home', [['home', 180, 3], ['away', 60, 3], ['home', 180, 3], ['away', 60, 3], ['home', 69, 3], ['away', 60, 3], ['home', 72, 2]]);
    $away = $leg('away', [['away', 180, 3], ['home', 100, 3], ['away', 180, 3], ['home', 60, 3], ['away', 69, 3], ['home', 60, 3], ['away', 72, 3]]);
    $m = $page::withVisits($page::matches($html, 2026, true)[0], ['legs' => [$set(1, $away), $set(1, $home), $set(1, $home), $set(1, $home)]], true);
    same([3, 1], [$m['stats'][0]['legs'], $m['stats'][1]['legs']], 'legy v setech');
    same([72, 0, 3, 3], [$m['stats'][1]['hi'], $m['stats'][1]['co100'], $m['stats'][1]['180'] + 1, $m['stats'][0]['180'] / 2]);
    ok($m['stats'][0]['avg'] !== 95.5, 'průměr ze záznamu nahradí stránku');
    // 72 jednou šipkou zavřít nejde: počty šipek jsou špatně, průměr zůstane ze stránky, zavření platí
    $home['visits'][6]['darts'] = 1;
    $m = $page::withVisits($page::matches($html, 2026, true)[0], ['legs' => [$set(1, $home), $set(1, $home), $set(1, $home)]], true);
    same([95.5, 72], [$m['stats'][0]['avg'], $m['stats'][0]['hi']]);
});

test('dartsový web nahradí neověřený výsledek z Wikipedie, převezme kolo a ověřený nezmění', function (): void {
    seed_world();
    $db = fantasy_db();
    $db->query("UPDATE pro_data_sources SET search_enabled = 1 WHERE code = 'wikipedia'");
    f()->sources->reload();
    $t = fixture_tournament('2026:site_open', 'Site Open', '2026-02-20');
    $doc = json_decode((string) file_get_contents(__DIR__ . '/fixtures/fictional-players.json'), true);
    [$a, $b] = array_map(static fn (array $p): string => $p['first_name'] . ' ' . $p['last_name'], array_slice($doc['players'], 0, 2));
    $collector = new App\Fantasy\Data\FantasyDataCollector($db, f()->validator(), f()->settings, null, null);
    $wiki = ['url' => 'https://en.wikipedia.org/wiki/Test', 'matches' => [['a' => 'a', 'b' => 'b', 'round' => 'ROUND_2', 'date' => '2026-02-20', 'format' => 'LEGS', 'best_of' => 11, 'score' => [6, 3], 'avg' => [98.5, 91.2]]]];
    $collector->collectMatchResults((int) $t['id'], new App\Fantasy\Data\ResultsFileProvider($wiki, ['a' => $doc['players'][0], 'b' => $doc['players'][1]]));
    $stat = static fn (float $avg): array => ['avg' => $avg, '180' => 2, 'co100' => 1, 'co170' => 0, 'hi' => 121, 'pct' => 40.0, 'nine' => null];
    $page = static fn (array $score): App\Fantasy\Data\DartScoresFileProvider => new App\Fantasy\Data\DartScoresFileProvider(['url' => 'https://dartscores.co.uk/events/2026/site-open', 'format' => 'LEGS',
        'matches' => [['id' => 5, 'round' => 'LAST_64', 'date' => '2026-02-20', 'players' => [$a, $b], 'score' => $score, 'stats' => [$stat(97.1), $stat(90.0)]]]]);
    $s = $collector->collectMatchResults((int) $t['id'], $page([6, 4]));
    same([0, 1, 0, 0], [$s['created'], $s['confirmed'], $s['conflicts'], $s['rejected']], 'jiné skóre z Wikipedie není rozpor ani druhý zápas');
    $row = static fn (): array => fantasy_db()->fetchAll('SELECT m.*, d.code FROM pro_matches m JOIN pro_data_sources d ON d.id = m.source_id');
    $m = $row();
    same([1, 'ROUND_2', 'dartscores', 'PROVISIONAL', 10], [count($m), $m[0]['round_code'], $m[0]['code'], $m[0]['verification_status'], $m[0]['legs_a'] + $m[0]['legs_b']]);
    same(11, (int) $m[0]['best_of_legs'], 'délka zápasu z výsledku');
    same(2, (int) $db->fetch('SELECT MIN(maximums_180) m FROM pro_match_statistics')['m']);
    $db->query("UPDATE pro_matches SET verification_status = 'VERIFIED'");
    $db->query("UPDATE pro_matches SET verification_status = 'VERIFIED', content_hash = REPEAT('a', 64)");
    $db->query('UPDATE pro_match_statistics SET maximums_180 = NULL');
    same([1, 0], array_values(array_intersect_key($collector->collectMatchResults((int) $t['id'], $page([6, 4])), ['confirmed' => 1, 'kept' => 1])));
    same([2, 'VERIFIED'], [(int) $db->fetch('SELECT MIN(maximums_180) m FROM pro_match_statistics')['m'], $row()[0]['verification_status']], 'ověřený zápas s jiným otiskem: doplní se jen statistiky');
    $collector->collectMatchResults((int) $t['id'], $page([6, 1]));
    $m = $row();
    same([1, 'VERIFIED', 10], [count($m), $m[0]['verification_status'], $m[0]['legs_a'] + $m[0]['legs_b']], 'ověřený výsledek zůstává');
});

test('sloučení zdvojeného hráče: jméno přejde, zápas se uvolní pro import, hráč v něčím týmu se nesloučí', function (): void {
    $w = game_world(3);
    $db = fantasy_db();
    $t = fixture_tournament('2099:merge_open', 'Merge Open', '2099-03-11');
    [$keep, $drop, $other] = [$w['p']['ELITE'][0], $w['p']['ELITE'][1], $w['p']['ELITE'][2]];
    [$keepSlug, $dropSlug] = ['gw-elite-1', 'gw-elite-2'];
    (new App\Fantasy\Pro\PlayerMatcher($db))->addAlias($drop, 'Elita Druhá');
    $id = game_match((int) $t['id'], $drop, $other, 6, 2);
    $merger = new App\Fantasy\Pro\PlayerMerger($db);
    throws(fn () => $merger->merge($dropSlug, $keepSlug, 2099), RuntimeException::class);
    same(1, count($db->fetchAll('SELECT 1 FROM pro_matches WHERE id = ?', [$id])), 'ověřený zápas se nesmaže');
    $db->query("UPDATE pro_matches SET verification_status = 'PROVISIONAL' WHERE id = ?", [$id]);
    throws(fn () => $merger->merge($dropSlug, $keepSlug, 2098), RuntimeException::class);
    same(true, $merger->merge($dropSlug, $keepSlug, 2099));
    same([0, 0], [count($db->fetchAll('SELECT 1 FROM pro_matches WHERE id = ?', [$id])), count($db->fetchAll('SELECT 1 FROM pro_players WHERE id = ?', [$drop]))]);
    same($keep, (new App\Fantasy\Pro\PlayerMatcher($db))->match('Elita Druhá')['player_id']);
    same(false, $merger->merge($dropSlug, $keepSlug, 2099), 'opakování nic nedělá');
});

test('zápasy kola: od prvního kola se statistikami obou hráčů, předkola zvlášť, chybějící údaj je null', function (): void {
    $w = game_world(3);
    $db = fantasy_db();
    $gw = (int) $db->fetch('SELECT id FROM fantasy_gameweeks WHERE season_id = ? ORDER BY sequence LIMIT 1', [$w['season_id']])['id'];
    $tid = (int) $db->fetch('SELECT tournament_id id FROM fantasy_gameweek_tournaments WHERE gameweek_id = ? LIMIT 1', [$gw])['id'];
    $db->query('DELETE FROM pro_match_statistics WHERE match_id IN (SELECT id FROM pro_matches WHERE tournament_id = ?)', [$tid]);
    $db->query('DELETE FROM pro_matches WHERE tournament_id = ?', [$tid]);
    [$a, $b, $c] = $w['p']['ELITE'];
    $final = game_match($tid, $a, $b, 6, 4, 'FINAL', ['avg' => 101.25, '180' => 3, 'ton' => 2, '170' => 1], ['avg' => 95.0]);
    $first = game_match($tid, $a, $c, 6, 1, 'ROUND_1');
    $pre = game_match($tid, $c, $b, 6, 5, 'LAST_16');
    foreach ([[$final, '2099-03-14'], [$first, '2099-03-13'], [$pre, '2099-03-12']] as [$id, $day]) {
        $db->query('UPDATE pro_matches SET finished_at = ? WHERE id = ?', [$day . ' 20:00:00', $id]);
    }
    $r = f()->catalog()->matches((int) $w['season_id'], $gw);
    same(['PRELIM_1', 'ROUND_1', 'FINAL'], array_column($r['tournaments'][0]['rounds'], 'code'));
    $m = $r['tournaments'][0]['rounds'][2]['matches'][0];
    same(['A', '2099-03-14', 6, 101.25, 3, 3], [$m['winner'], $m['date'], $m['a']['score'], $m['a']['average'], $m['a']['maximums_180'], $m['a']['checkouts_100_plus']]);
    same([4, null, null], [$m['b']['score'], $m['b']['maximums_180'], $m['b']['checkouts_100_plus']]);
    same(3, count($r['players']));
    throws(fn () => f()->catalog()->matches((int) $w['season_id'], 999999), App\Fantasy\Support\FantasyException::class);
});

test('import odehraného ročníku: sezóna ACTIVE, kola z výsledků, body předběžné, bez sestav a odměn, opakování nic nezdvojí', function (): void {
    $w = game_world(3, 1, 'TACTICAL_FIVE');
    $db = fantasy_db();
    $p = $w['p'];
    // Vlastní kolo testovacího světa zrušit, ročník se zakládá jen z výsledků
    $db->query('DELETE FROM fantasy_gameweeks WHERE season_id = ?', [$w['season_id']]);
    $db->query('DELETE FROM pro_tournament_entries');
    $db->query("UPDATE fantasy_seasons SET status = 'DRAFT' WHERE id = ?", [$w['season_id']]);
    $mk = static function (string $code, string $start, string $end, string $category): int {
        $t = fixture_tournament('2099:' . $code, $code, $start);
        fantasy_db()->query("UPDATE pro_tournaments SET end_date = ?, category = ?, status = 'SCHEDULED', fantasy_eligible = NULL WHERE id = ?", [$end, $category, (int) $t['id']]);

        return (int) $t['id'];
    };
    $past = $mk('past_open', '2099-03-11', '2099-03-12', 'EUROPEAN_TOUR');
    $now = $mk('running_major', '2099-04-01', '2099-04-20', 'MAJOR');
    $mk('future_open', '2099-06-01', '2099-06-02', 'EUROPEAN_TOUR');
    $stats = ['avg' => 95.0];
    foreach ([['SUPERSTAR', 'ELITE'], ['CHALLENGER', 'CONTENDER'], ['UNDERDOG', 'SUPERSTAR'], ['ELITE', 'UNDERDOG']] as $i => [$a, $b]) {
        game_match($past, $p[$a][intdiv($i, 2)], $p[$b][1 + intdiv($i, 2)], 6, 3, 'LAST_16', $stats, $stats);
    }
    game_match($past, $p['CHALLENGER'][1], $p['ELITE'][2], 6, 1, 'LAST_16', $stats, $stats);
    game_match($past, $p['SUPERSTAR'][0], $p['CHALLENGER'][2], 6, 4, 'SEMI_FINAL', $stats, $stats);
    game_match($past, $p['SUPERSTAR'][0], $p['CHALLENGER'][0], 6, 2, 'FINAL', $stats, $stats);
    game_match($now, $p['SUPERSTAR'][0], $p['ELITE'][0], 6, 5, 'LAST_64', $stats, $stats);
    $db->query("UPDATE pro_matches SET verification_status = 'PROVISIONAL'");
    Clock::freeze('2099-04-05 10:00:00');
    $run = static fn (): array => (new App\Fantasy\Data\PastSeasonImporter(f()))->import(2099);
    $r = $run();
    $gws = $db->fetchAll('SELECT * FROM fantasy_gameweeks WHERE season_id = ? ORDER BY sequence', [$w['season_id']]);
    same('ACTIVE', f()->seasons->current()['status']);
    same(['past_open' => 'COMPLETED', 'GW Open 1' => 'DRAFT', 'running_major' => 'IN_PROGRESS', 'future_open' => 'DRAFT'], array_column($gws, 'status', 'name'), 'kolo bez výsledků ani budoucí kolo se neimportuje');
    $gws = [$gws[0], $gws[2]];
    same('PROVISIONAL', $gws[0]['data_verification'], 'import nic neověřuje');
    ok($gws[0]['rewards_at'] === null && $gws[0]['prices_at'] === null, 'bez odměn a změn cen');
    same(0, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_gameweek_lineups')['c']);
    same(5, count($db->fetchAll('SELECT 1 FROM fantasy_player_gameweek_position_points WHERE gameweek_id = ? AND player_id = ?', [(int) $gws[0]['id'], $p['SUPERSTAR'][0]])));
    $status = static fn (int $gw, int $player): string => (string) fantasy_db()->fetch('SELECT entry_status s FROM fantasy_gameweek_players WHERE gameweek_id = ? AND player_id = ?', [$gw, $player])['s'];
    same('CONFIRMED', $status((int) $gws[0]['id'], $p['SUPERSTAR'][0]));
    same('NOT_PARTICIPATING', $status((int) $gws[0]['id'], $p['CONTENDER'][0]), 'v úplném pavouku chybí');
    same('UNCONFIRMED', $status((int) $gws[1]['id'], $p['CONTENDER'][0]), 'běžící turnaj: neznámé se nedomýšlí');
    $count = static fn (): array => array_map(static fn (string $t): int => (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM $t")['c'], ['fantasy_gameweeks', 'pro_tournament_entries', 'fantasy_player_gameweek_points', 'fantasy_player_prices']);
    $before = $count();
    $again = $run();
    same($before, $count(), 'opakování nic nezdvojí');
    same([0, 2], [$again['imported'], $again['rescored']]);
    ok($r['imported'] === 2 && Clock::now()->format('Y-m-d') === '2099-04-05', 'čas se po výpočtu vrátil');
    // Zápas doplněný později potvrdí účast i v už importovaném kole
    game_match($past, $p['CONTENDER'][0], $p['ELITE'][0], 6, 2, 'LAST_32', $stats, $stats);
    $db->query("UPDATE pro_matches SET verification_status = 'PROVISIONAL'");
    $run();
    same('CONFIRMED', $status((int) $gws[0]['id'], $p['CONTENDER'][0]), 'doplněný zápas opraví účast');
    ok(Clock::now()->format('Y-m-d') === '2099-04-05', 'čas se vrátil i po přepočtu');
});

test('los na stránce dartscores: hraje i ten, kdo první zápas teprve čeká', function (): void {
    $link = static fn (string $n): string => '<a class="darts-player-name-link" href="/players/x">' . $n . '</a>';
    $html = '<article class="darts-match-card has-fixture-form"><span class="darts-status upcoming">' . $link('Nathan Aspinall') . $link('William O&#039;Connor') . '</article>'
        . '<article class="darts-match-card">' . $link('Nathan Aspinall') . '<span>TBC</span></article>' . $link('Mimo Los');
    $names = App\Fantasy\Data\DartScoresPage::entrants($html);
    same(['Nathan Aspinall', "William O'Connor"], $names);
    $list = static fn (array $e): string => (new App\Fantasy\Data\DartScoresFileProvider(['code' => '2099:world_darts_championship', 'url' => 'https://dartscores.co.uk/x', 'entrants' => $e]))->entryList(['name' => 'X'])['data']['list_status'];
    same(['PROVISIONAL', 'FINAL'], [$list($names), $list(array_map('strval', range(1, 128)))], 'uzavřený je jen celý los');
});
