<?php

declare(strict_types=1);

/**
 * Testy Admin Fantasy Control Center (fáze 7): sezóny, kola, bodovací pravidla, opravy výsledků, ceny, listiny, audit.
 * Načítá je tests/fantasy/run.php. Hráči i turnaje jsou SMYŠLENÍ (zdroj test_fixture).
 */

use App\Fantasy\Admin\GameAdmin;
use App\Fantasy\Support\FantasyException;

const ADMIN_ID = 9001;

function ga(): GameAdmin
{
    return new GameAdmin(f());
}

/** @return list<array<string, mixed>> */
function audits(string $action): array
{
    return fantasy_db()->fetchAll('SELECT * FROM fantasy_audit_logs WHERE action = ? ORDER BY id', [$action]);
}

function rules_json(string $profile = 'BASIC', array $override = []): string
{
    $r = (array) json_decode((string) fantasy_db()->fetch("SELECT rules_json FROM fantasy_scoring_rules WHERE profile = ? AND status = 'ACTIVE'", [$profile])['rules_json'], true);

    return (string) json_encode(array_replace_recursive($r, $override));
}

test('admin bodování: nová verze je koncept, aktivace s důvodem; otevřené kolo drží snímek pravidel', function (): void {
    $w = game_world(3, 2);
    game_open($w['gws'][0]);
    $before = fantasy_db()->fetch('SELECT rules_hash, scoring_rule_id FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [$w['gws'][0]]);
    throws(fn () => ga()->createRuleVersion(ADMIN_ID, 'BASIC', '{nope', ''), FantasyException::class, 'INVALID_JSON');
    throws(fn () => ga()->createRuleVersion(ADMIN_ID, 'BASIC', '{"events":{"MATCH_WIN":10}}', ''), FantasyException::class, 'INVALID_RULES');
    throws(fn () => ga()->createRuleVersion(ADMIN_ID, 'BASIC', rules_json('BASIC', ['events' => ['MATCH_WIN' => 500]]), ''), FantasyException::class, 'INVALID_RULES');
    throws(fn () => ga()->createRuleVersion(ADMIN_ID, 'BASIC', rules_json('BASIC', ['major_multiplier' => 9]), ''), FantasyException::class, 'INVALID_RULES');
    $id = ga()->createRuleVersion(ADMIN_ID, 'BASIC', rules_json('BASIC', ['events' => ['MATCH_WIN' => 12]]), 'Víc za výhru');
    $row = fantasy_db()->fetch('SELECT * FROM fantasy_scoring_rules WHERE id = ?', [$id]);
    same('DRAFT', $row['status']);
    same(2, (int) $row['version']);
    same(1, (int) fantasy_db()->fetch("SELECT version FROM fantasy_scoring_rules WHERE profile = 'BASIC' AND status = 'ACTIVE'")['version'], 'koncept nic nemění');
    throws(fn () => ga()->activateRule(ADMIN_ID, $id, 'x'), FantasyException::class, 'REASON_REQUIRED');
    ga()->activateRule(ADMIN_ID, $id, 'Vyváženost bodování');
    same('ACTIVE', fantasy_db()->fetch('SELECT status FROM fantasy_scoring_rules WHERE id = ?', [$id])['status']);
    same(1, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_scoring_rules WHERE profile = 'BASIC' AND status = 'ACTIVE'")['c']);
    same(1, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_scoring_rules WHERE profile = 'BASIC' AND status = 'RETIRED'")['c']);
    $after = fantasy_db()->fetch('SELECT rules_hash, scoring_rule_id FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [$w['gws'][0]]);
    same($before, $after, 'otevřené kolo si drží zafixovaný snímek');
    throws(fn () => ga()->activateRule(ADMIN_ID, $id, 'Znovu aktivovat'), FantasyException::class, 'NOT_DRAFT');
    throws(fn () => ga()->deleteRuleDraft(ADMIN_ID, $id), FantasyException::class, 'NOT_DRAFT');
    // Kolo otevřené později dostane novou verzi
    game_open($w['gws'][1]);
    same($id, (int) fantasy_db()->fetch('SELECT scoring_rule_id FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [$w['gws'][1]])['scoring_rule_id']);
    same(1, count(audits('scoring_rule.activate')));
    same('Vyváženost bodování', audits('scoring_rule.activate')[0]['reason']);
});

test('admin kola: založení z volných turnajů, úprava jen před otevřením, pozastavení s důvodem do auditu', function (): void {
    $w = game_world(3, 1);
    $sid = $w['season_id'];
    throws(fn () => ga()->createGameweek(ADMIN_ID, $sid, 'GW X', [$w['tournaments'][0]], 'BASIC'), FantasyException::class, 'TOURNAMENT_TAKEN');
    $t = fixture_tournament('2099:admin_extra', 'Admin Extra Open', '2099-04-20');
    fantasy_db()->query("UPDATE pro_tournaments SET verification_status = 'VERIFIED', fantasy_eligible = 1 WHERE id = ?", [(int) $t['id']]);
    $early = fixture_tournament('2099:admin_early', 'Admin Early Open', '2099-01-05');
    fantasy_db()->query('UPDATE pro_tournaments SET fantasy_eligible = 1 WHERE id = ?', [(int) $early['id']]);
    throws(fn () => ga()->createGameweek(ADMIN_ID, $sid, 'GW Early', [(int) $early['id']], 'BASIC'), FantasyException::class, 'OUT_OF_ORDER');
    throws(fn () => ga()->createGameweek(ADMIN_ID, $sid, 'GW', [], 'BASIC'), FantasyException::class, 'INVALID_GAMEWEEK');
    $gw2 = ga()->createGameweek(ADMIN_ID, $sid, 'GW 2 Admin', [(int) $t['id']], 'BASIC');
    same(2, (int) fantasy_db()->fetch('SELECT sequence FROM fantasy_gameweeks WHERE id = ?', [$gw2])['sequence']);
    ga()->updateGameweek(ADMIN_ID, $gw2, 'GW 2 Přejmenované', 'ADVANCED');
    same('ADVANCED', fantasy_db()->fetch('SELECT scoring_profile FROM fantasy_gameweeks WHERE id = ?', [$gw2])['scoring_profile']);

    $gw = $w['gws'][0];
    ga()->gameweekAction(ADMIN_ID, $gw, 'publish', '');
    ga()->gameweekAction(ADMIN_ID, $gw, 'open', '');
    throws(fn () => ga()->updateGameweek(ADMIN_ID, $gw, 'Nový název', 'BASIC'), FantasyException::class, 'GAMEWEEK_LOCKED');
    throws(fn () => ga()->gameweekAction(ADMIN_ID, $gw, 'SUSPENDED', ''), FantasyException::class, 'REASON_REQUIRED');
    ga()->gameweekAction(ADMIN_ID, $gw, 'SUSPENDED', 'Výpadek dat PDC');
    same('SUSPENDED', f()->gameweeks()->find($gw)['status']);
    ga()->gameweekAction(ADMIN_ID, $gw, 'OPEN', 'Data obnovena');
    same('OPEN', f()->gameweeks()->find($gw)['status']);
    $d = ga()->gameweek($gw);
    ok($d['rules'] !== null && $d['rules']['hash'] !== '', 'detail ukazuje zafixovaná pravidla');
    ok(audits('gameweek.create') !== []);
    ok(audits('gameweek.update') !== []);
});

test('admin výsledky: oprava = nová revize, ruční ověření se zdrojem, audit a bezpečný přepočet bodů', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    $cs = game_club(901);
    game_open($gw);
    game_team($cs, $w);
    game_lock($gw);
    $mine = $w['p']['SUPERSTAR'][0];
    $m = game_match($w['tournaments'][0], $mine, $w['p']['UNDERDOG'][1], 6, 3);
    game_finish($gw);
    $pointsBefore = (float) fantasy_db()->fetch('SELECT total_points FROM fantasy_club_gameweek_points WHERE gameweek_id = ? AND club_season_id = ?', [$gw, (int) $cs['id']])['total_points'];

    throws(fn () => ga()->correctMatch(ADMIN_ID, $m, ['legs_a' => 6, 'legs_b' => 3, 'winner' => 'PLAYER_A'], ''), FantasyException::class, 'REASON_REQUIRED');
    throws(fn () => ga()->correctMatch(ADMIN_ID, $m, ['legs_a' => 2, 'legs_b' => 6, 'winner' => 'PLAYER_A'], 'https://pdc.tv/x'), FantasyException::class, 'INVALID_RESULT');
    throws(fn () => ga()->correctMatch(ADMIN_ID, $m, ['legs_a' => 6, 'winner' => 'PLAYER_A'], 'https://pdc.tv/x'), FantasyException::class, 'INVALID_RESULT');
    ga()->correctMatch(ADMIN_ID, $m, ['legs_a' => 4, 'legs_b' => 6, 'winner' => 'PLAYER_B', 'result_type' => 'PLAYED'], 'https://www.pdc.tv/results oprava');
    $row = fantasy_db()->fetch('SELECT * FROM pro_matches WHERE id = ?', [$m]);
    same(2, (int) $row['revision']);
    same('PLAYER_B', $row['winner']);
    same('ADMIN', $row['verification_method']);
    $rev = fantasy_db()->fetch("SELECT * FROM pro_data_revisions WHERE entity_type = 'MATCH' AND entity_id = ? AND change_kind = 'CORRECTION'", [$m]);
    same(6, (int) json_decode((string) $rev['before_json'], true)['legs_a'], 'původní výsledek zůstává v revizi');
    ok(fantasy_db()->fetch("SELECT 1 FROM fantasy_sync_jobs WHERE job_type = 'calculate_fantasy_points' AND status = 'QUEUED'") !== null, 'přepočet ve frontě');
    same(1, count(audits('match.correct')));

    throws(fn () => ga()->rescore(ADMIN_ID, $gw, ''), FantasyException::class, 'REASON_REQUIRED');
    $r = ga()->rescore(ADMIN_ID, $gw, 'Oprava výsledku zápasu');
    ok($r['final'], 'uzavřené kolo s ověřenými daty = finální body');
    $pointsAfter = (float) fantasy_db()->fetch('SELECT total_points FROM fantasy_club_gameweek_points WHERE gameweek_id = ? AND club_season_id = ?', [$gw, (int) $cs['id']])['total_points'];
    ok($pointsAfter < $pointsBefore, 'kapitán teď prohrál → méně bodů (' . $pointsBefore . ' → ' . $pointsAfter . ')');
    $a = audits('gameweek.rescore')[0];
    ok((float) json_decode((string) $a['after_json'], true)['points_sum'] < (float) json_decode((string) $a['before_json'], true)['points_sum']);
    // Idempotence: druhý přepočet nic nezmění
    ga()->rescore(ADMIN_ID, $gw, 'Kontrolní přepočet');
    same($pointsAfter, (float) fantasy_db()->fetch('SELECT total_points FROM fantasy_club_gameweek_points WHERE gameweek_id = ? AND club_season_id = ?', [$gw, (int) $cs['id']])['total_points']);
});

test('admin ceny a listiny: ruční cena s důvodem jen pro další kola; schválení listiny ověří záznamy', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    game_open($gw);
    $p = $w['p']['ELITE'][0];
    $snap = (int) fantasy_db()->fetch('SELECT price FROM fantasy_gameweek_players WHERE gameweek_id = ? AND player_id = ?', [$gw, $p])['price'];
    throws(fn () => ga()->setPrice(ADMIN_ID, $p, 20, ''), FantasyException::class, 'REASON_REQUIRED');
    throws(fn () => ga()->setPrice(ADMIN_ID, $p, 55, 'Moc drahý hráč'), FantasyException::class, 'PRICE_OUT_OF_RANGE');
    same(20_250_000, ga()->setPrice(ADMIN_ID, $p, 20.3, 'Oprava po zranění'), 'zaokrouhlení na krok £0,25M');
    same(20_250_000, (int) fantasy_db()->fetch('SELECT price FROM fantasy_player_prices WHERE player_id = ? AND season_id = ?', [$p, $w['season_id']])['price']);
    same($snap, (int) fantasy_db()->fetch('SELECT price FROM fantasy_gameweek_players WHERE gameweek_id = ? AND player_id = ?', [$gw, $p])['price'], 'otevřené kolo nakupuje za svůj snímek');
    same('ADMIN', fantasy_db()->fetch('SELECT kind FROM fantasy_player_price_history WHERE player_id = ? ORDER BY id DESC LIMIT 1', [$p])['kind']);
    same(1, count(audits('price.set')));
    $detail = ga()->player($p);
    same(20_250_000, (int) $detail['player']['price']);

    $t = $w['tournaments'][0];
    fantasy_db()->query("UPDATE pro_tournament_entries SET verification_status = 'PROVISIONAL' WHERE tournament_id = ? LIMIT 3", [$t]);
    throws(fn () => ga()->approveEntryList(ADMIN_ID, $t, 'x'), FantasyException::class, 'REASON_REQUIRED');
    same(3, ga()->approveEntryList(ADMIN_ID, $t, 'https://www.pdc.tv/entry-list'));
    same(0, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM pro_tournament_entries WHERE tournament_id = ? AND verification_status <> 'VERIFIED'", [$t])['c']);
    same(3, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM pro_data_revisions WHERE entity_type = 'ENTRY' AND change_kind = 'VERIFY'")['c']);
});

test('admin přehled, sezóny, ligy, karty a audit s filtry', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    $cs = game_club(911);
    game_club(912);
    game_open($gw);
    game_team($cs, $w);
    $d = ga()->dashboard();
    same(2, $d['managers']);
    same(2, $d['club_seasons']);
    same((int) $gw, (int) $d['current']['id']);
    same(1, (int) ($d['gameweeks']['OPEN'] ?? 0));
    same(5, count($d['popular']));
    same(50.0, (float) $d['popular'][0]['pct']);
    same(2, array_sum(array_column($d['budget_distribution'], 'count')));

    throws(fn () => ga()->createSeason(ADMIN_ID, '2100', 'X', 2100, '', ''), FantasyException::class, 'INVALID_SEASON');
    $s = ga()->createSeason(ADMIN_ID, 'adm100', 'Sezóna 2100', 2100, '2100-01-01', '2100-12-31');
    same('ADM100', $s['code']);
    same('DRAFT', $s['status']);
    throws(fn () => ga()->seasonStatus(ADMIN_ID, (int) $s['id'], 'UPCOMING', ''), FantasyException::class, 'REASON_REQUIRED');
    ga()->seasonStatus(ADMIN_ID, (int) $s['id'], 'UPCOMING', 'Kalendář připraven');

    $league = f()->leagues()->create(club_row(911), $w['season_id'], ['name' => 'Testovací liga']);
    ga()->archiveLeague(ADMIN_ID, (int) $league['id'], 'Nevhodný název');
    same('ARCHIVED', fantasy_db()->fetch('SELECT status FROM fantasy_leagues WHERE id = ?', [(int) $league['id']])['status']);

    ga()->toggleChip(ADMIN_ID, 'ALL_IN', false, 'Balanc karet');
    same(0, (int) fantasy_db()->fetch("SELECT is_active FROM fantasy_chips WHERE code = 'ALL_IN'")['is_active']);
    ga()->toggleChip(ADMIN_ID, 'ALL_IN', true, 'Balanc karet hotový');

    $a = ga()->audit(['actor' => 'ADMIN', 'action' => 'chip.']);
    same(2, $a['total']);
    same('chip.enable', $a['rows'][0]['action'], 'nejnovější první');
    same(1, ga()->audit(['entity' => 'league', 'entity_id' => (int) $league['id'], 'actor' => 'ADMIN'])['total']);
    ok(ga()->clubs('Club 911')['clubs'] !== []);
    ok(ga()->club((int) club_row(911)['id'])['squad'] !== []);
    ok(ga()->gameRules()['chips'] !== []);
    ok(ga()->matches(0, '')['matches'] === []);
    same(2, count(ga()->scoringRules()['rules']));
});
