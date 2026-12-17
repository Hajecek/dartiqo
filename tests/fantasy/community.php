<?php

declare(strict_types=1);

/**
 * Testy komunity (fáze 6): ligy, pozvánky, pořadí lig, notifikace, sdílení, soukromí a porovnání s přáteli.
 * Načítá je tests/fantasy/run.php. Komunita Dartiqo (přátelé, blokace, push) je podvržená (FakeCommunity).
 */

use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Social\Types\FantasyType;

function club_row(int $uid): array
{
    return fantasy_db()->fetch('SELECT * FROM fantasy_clubs WHERE user_id = ?', [$uid]);
}

function sid(): int
{
    return (int) f()->seasons->current()['id'];
}

/** Notifikace uživatele podle typu. @return list<array<string, mixed>> */
function notes(int $uid, ?string $type = null): array
{
    return fantasy_db()->fetchAll('SELECT * FROM fantasy_notifications WHERE user_id = ?' . ($type === null ? '' : ' AND type = ?') . ' ORDER BY id', $type === null ? [$uid] : [$uid, $type]);
}

test('liga: založení s kódem bez zaměnitelných znaků, vstup kódem, plná liga, limity a ochrana proti hádání', function (): void {
    $w = game_world();
    game_open($w['gws'][0]);
    game_club(801);
    game_club(802);
    game_club(803);
    $l = f()->leagues();
    throws(fn () => $l->create(club_row(801), sid(), ['name' => 'X']), FantasyException::class, 'INVALID_NAME');
    throws(fn () => $l->create(club_row(801), sid(), ['name' => 'Hospoda', 'visibility' => 'SECRET']), FantasyException::class, 'INVALID_VISIBILITY');
    throws(fn () => $l->create(club_row(801), sid(), ['name' => 'Hospoda', 'logo' => 'golden_crown']), FantasyException::class, 'INVALID_EMBLEM');
    $league = $l->create(club_row(801), sid(), ['name' => 'Hospoda U Terče', 'description' => 'Čtvrteční parta', 'logo' => 'crown']);
    same('OWNER', $league['my_role']);
    same(1, $league['start_gameweek_sequence'], 'první nezamčené kolo');
    ok(preg_match('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{8}$/', (string) $league['invite_code']) === 1, 'kód bez O/0/I/1');
    $code = (string) $league['invite_code'];
    // Kód s malými písmeny a pomlčkou projde
    $joined = $l->joinByCode(club_row(802), sid(), strtolower(substr($code, 0, 4)) . '-' . substr($code, 4));
    same(2, $joined['members']);
    same('MEMBER', $joined['my_role']);
    same(null, $joined['invite_code'], 'soukromá liga: kód vidí jen správce');
    throws(fn () => $l->joinByCode(club_row(802), sid(), $code), FantasyException::class, 'ALREADY_MEMBER');
    throws(fn () => $l->joinByCode(club_row(803), sid(), 'ZZZZZZZZ'), FantasyException::class, 'INVALID_CODE');
    // Plná liga
    fantasy_db()->query('UPDATE fantasy_leagues SET max_members = 2 WHERE id = ?', [$league['id']]);
    throws(fn () => $l->joinByCode(club_row(803), sid(), $code), FantasyException::class, 'LEAGUE_FULL');
    // Limit založených lig
    f()->settings->set('league_max_owned', '1', null);
    throws(fn () => f()->leagues()->create(club_row(801), sid(), ['name' => 'Druhá liga']), FantasyException::class, 'LEAGUE_LIMIT');
    // Hádání kódů: po vyčerpání pokusů 429
    // 803 už dvakrát zkoušel (neplatný kód, plná liga) → třetí pokus projde, čtvrtý je přes limit
    f()->settings->set('league_join_attempts_per_10min', '3', null);
    throws(fn () => f()->leagues()->joinByCode(club_row(803), sid(), 'AAAAAAAA'), FantasyException::class, 'INVALID_CODE');
    $e = throws(fn () => f()->leagues()->joinByCode(club_row(803), sid(), $code), FantasyException::class, 'RATE_LIMITED');
    same(429, $e->status);
    // Pořadí lig se přepočítá přes frontu
    ok(fantasy_db()->fetch("SELECT id FROM fantasy_sync_jobs WHERE job_type = 'update_leaderboards'") !== null);
});

test('liga: veřejná bez kódu, soukromá skrytá cizím, úprava jen správcem, odchod správce předá ligu, prázdná se archivuje', function (): void {
    $w = game_world();
    game_open($w['gws'][0]);
    foreach ([811, 812, 813] as $u) {
        game_club($u);
    }
    $l = f()->leagues();
    $pub = $l->create(club_row(811), sid(), ['name' => 'Open Darts', 'visibility' => 'PUBLIC']);
    $priv = $l->create(club_row(811), sid(), ['name' => 'Tajná liga']);
    same(['Open Darts'], array_column($l->publicList(sid(), ''), 'name'));
    same([], $l->publicList(sid(), 'tajna'));
    same(['Open Darts'], array_column($l->publicList(sid(), 'open'), 'name'), 'hledání bez ohledu na velikost písmen');
    $j = $l->joinPublic(club_row(812), $pub['id']);
    ok($j['invite_code'] !== null, 'veřejná liga: kód vidí i členové');
    throws(fn () => $l->joinPublic(club_row(812), $priv['id']), FantasyException::class, 'NOT_FOUND');
    throws(fn () => $l->detail($priv['id'], club_row(813)), FantasyException::class, 'NOT_FOUND');
    throws(fn () => $l->update($pub['id'], club_row(812), ['name' => 'Moje']), FantasyException::class, 'LEAGUE_FORBIDDEN');
    same('Open Darts 2027', $l->update($pub['id'], club_row(811), ['name' => 'Open Darts 2027'])['name']);
    // Odchod správce → liga přejde na dalšího člena
    $l->leave($pub['id'], club_row(811));
    $d = $l->detail($pub['id'], club_row(812));
    same('OWNER', $d['my_role']);
    same((int) club_row(812)['id'], (int) fantasy_db()->fetch('SELECT owner_club_id FROM fantasy_leagues WHERE id = ?', [$pub['id']])['owner_club_id']);
    // Poslední člen odejde → archiv
    $l->leave($priv['id'], club_row(811));
    same('ARCHIVED', fantasy_db()->fetch('SELECT status FROM fantasy_leagues WHERE id = ?', [$priv['id']])['status']);
    // Vyřazený člen se kódem nevrátí
    $l->joinPublic(club_row(813), $pub['id']);
    $l->removeMember($pub['id'], club_row(812), (int) club_row(813)['id']);
    throws(fn () => $l->joinByCode(club_row(813), sid(), (string) $d['invite_code']), FantasyException::class, 'REMOVED_FROM_LEAGUE');
    throws(fn () => $l->removeMember($pub['id'], club_row(812), (int) club_row(812)['id']), FantasyException::class, 'CANNOT_REMOVE');
});

test('pozvánky: jen přátelé bez blokace, bez duplicit, notifikace, přijetí i odmítnutí; odkaz s tokenem (jen hash v DB)', function (): void {
    $w = game_world();
    game_open($w['gws'][0]);
    foreach ([821, 822, 823, 824] as $u) {
        game_club($u);
    }
    $fc = fake_community();
    $fc->befriend(821, 822);
    $fc->befriend(821, 823);
    $fc->befriend(821, 825);
    $fc->blocked[] = [821, 823];
    $l = f()->leagues();
    $lg = $l->create(club_row(821), sid(), ['name' => 'Parta']);
    throws(fn () => $l->inviteUser($lg['id'], club_row(821), 824), FantasyException::class, 'NOT_A_FRIEND');
    throws(fn () => $l->inviteUser($lg['id'], club_row(821), 823), FantasyException::class, 'NOT_A_FRIEND', 'blokace');
    $i = $l->inviteUser($lg['id'], club_row(821), 822);
    same(true, $i['created']);
    same(false, $l->inviteUser($lg['id'], club_row(821), 822)['created'], 'opakované pozvání nic nezdvojí');
    same(1, count(notes(822, 'LEAGUE_INVITE')));
    // Pozvaný vidí soukromou ligu i pozvánku
    same(true, $l->detail($lg['id'], club_row(822))['invited']);
    same([$lg['id']], array_map(static fn (array $x): int => $x['league']['id'], $l->mine(822, club_row(822), null, sid())['invites']));
    $r = $l->respond($i['invite_id'], 822, club_row(822), true);
    same(true, $r['league']['is_member']);
    same('ACCEPTED', fantasy_db()->fetch('SELECT status FROM fantasy_league_invites WHERE id = ?', [$i['invite_id']])['status']);
    throws(fn () => $l->respond($i['invite_id'], 822, club_row(822), true), FantasyException::class, 'NOT_FOUND');
    // Kamarád bez klubu: pozvánka čeká, přijmout jde až s klubem
    $i2 = $l->inviteUser($lg['id'], club_row(821), 825);
    throws(fn () => $l->respond($i2['invite_id'], 825, null, true), FantasyException::class, 'CLUB_REQUIRED');
    same(true, $l->respond($i2['invite_id'], 825, null, false)['declined']);
    // Odkaz: soukromá liga jen správce; token v DB jen jako hash; nový odkaz zruší starý
    throws(fn () => $l->inviteLink($lg['id'], club_row(822)), FantasyException::class, 'LEAGUE_FORBIDDEN');
    $link = $l->inviteLink($lg['id'], club_row(821));
    same(null, fantasy_db()->fetch('SELECT id FROM fantasy_league_invites WHERE token_hash = ?', [$link['token']]));
    $link2 = $l->inviteLink($lg['id'], club_row(821));
    throws(fn () => $l->joinByToken(club_row(824), $link['token']), FantasyException::class, 'INVALID_INVITE');
    same(true, $l->joinByToken(club_row(824), $link2['token'])['is_member']);
    // Vypršený odkaz
    Clock::freeze('2099-04-01 12:00:00');
    $l->leave($lg['id'], club_row(824));
    throws(fn () => f()->leagues()->joinByToken(club_row(824), $link2['token']), FantasyException::class, 'INVALID_INVITE');
});

test('pořadí ligy: liga založená během sezóny počítá jen kola od svého startu; historie kol a cizí sestavy až po uzávěrce', function (): void {
    $w = game_world(3, 2);
    [$g1, $g2] = $w['gws'];
    game_open($g1);
    $a = game_club(831);
    $b = game_club(832);
    game_team($a, $w, 0);
    game_team($b, $w, 1);
    $l = f()->leagues();
    $early = $l->create(club_row(831), sid(), ['name' => 'Od začátku', 'visibility' => 'PUBLIC']);
    $l->joinPublic(club_row(832), $early['id']);
    // Před uzávěrkou cizí sestava není vidět
    throws(fn () => $l->memberLineup($early['id'], club_row(831), (int) club_row(832)['id'], $g1), FantasyException::class, 'BEFORE_DEADLINE');
    game_lock($g1);
    $lineup = $l->memberLineup($early['id'], club_row(831), (int) club_row(832)['id'], $g1);
    same(5, count($lineup['players']));
    // Liga založená po uzávěrce kola 1 začíná kolem 2; začít dřív nejde
    throws(fn () => $l->create(club_row(832), sid(), ['name' => 'Pozdní', 'start_gameweek_sequence' => 1]), FantasyException::class, 'START_IN_PAST');
    $late = $l->create(club_row(832), sid(), ['name' => 'Pozdní', 'visibility' => 'PUBLIC']);
    same(2, $late['start_gameweek_sequence']);
    $l->joinPublic(club_row(831), $late['id']);
    $p = $w['p'];
    game_match($w['tournaments'][0], $p['SUPERSTAR'][0], $p['SUPERSTAR'][1], 6, 2);
    game_finish($g1);
    game_open($g2);
    game_lock($g2);
    game_match($w['tournaments'][1], $p['SUPERSTAR'][1], $p['SUPERSTAR'][0], 6, 1);
    game_finish($g2);
    f()->leaderboards->rebuild(sid());
    $pts = static fn (int $cs, int $gw): float => (float) fantasy_db()->fetch('SELECT total_points FROM fantasy_club_gameweek_points WHERE club_season_id = ? AND gameweek_id = ?', [$cs, $gw])['total_points'];
    $byClub = static fn (array $d): array => array_column(array_map(static fn (array $e): array => ['id' => $e['club']['id'], 'p' => $e['points']], $d['standings']), 'p', 'id');
    $dEarly = $l->detail($early['id'], club_row(831));
    $dLate = $l->detail($late['id'], club_row(831));
    same(round($pts((int) $a['id'], $g1) + $pts((int) $a['id'], $g2), 2), $byClub($dEarly)[(int) club_row(831)['id']]);
    same($pts((int) $a['id'], $g2), $byClub($dLate)[(int) club_row(831)['id']], 'pozdní liga: jen kolo 2');
    ok($pts((int) $a['id'], $g1) > 0, 'v kole 1 klub A bodoval');
    same([2], array_column($dLate['history'], 'sequence'));
    same([2, 1], array_column($dEarly['history'], 'sequence'));
    same((int) club_row(832)['id'], $dLate['history'][0]['winner']['club_id'], 'v kole 2 vyhrál B');
    same(true, $dEarly['standings'][0]['rank'] === 1);
    // Skrytý profil skryje i sestavy (kromě vlastních)
    f()->profiles()->setVisibility(832, 'NOBODY');
    throws(fn () => $l->memberLineup($early['id'], club_row(831), (int) club_row(832)['id'], $g1), FantasyException::class, 'PRIVATE_PROFILE');
    same(5, count($l->memberLineup($early['id'], club_row(832), (int) club_row(832)['id'], $g1)['players']));
});

test('notifikace: otevření, 24 h, jediná notifikace 2 h před uzávěrkou podle stavu sestavy, odhlášený hráč; bez duplicit a vypínatelné', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    game_open($gw);
    $full = game_club(841);
    game_team($full, $w, 0);
    $partial = game_club(842);
    f()->teams->confirm(cs_fresh($partial), ['transfers' => [['in' => $w['p']['SUPERSTAR'][1]]], 'captain' => $w['p']['SUPERSTAR'][1]], 'partial-842', 842);
    $out = game_club(843);
    game_team($out, $w, 2);
    $quiet = game_club(844);
    game_team($quiet, $w, 0);
    f()->notifications()->setPreferences(844, ['GAMEWEEK_OPEN' => false, 'DEADLINE_24H' => false]);
    $sweep = static fn (): array => f()->notificationSweep()->run();
    $first = $sweep();
    same(4 - 1, $first['GAMEWEEK_OPEN'] ?? 0, 'vypnutý typ se nezapíše');
    same([], $sweep(), 'opakovaný běh nic nezdvojí');
    $deadline = new DateTimeImmutable((string) f()->gameweeks()->find($gw)['deadline_at'], new DateTimeZone('UTC'));
    Clock::freeze($deadline->modify('-20 hours')->format('Y-m-d H:i:s'));
    same(3, $sweep()['DEADLINE_24H'] ?? 0);
    // Hráč klubu 843 se odhlásí
    fantasy_db()->query("UPDATE fantasy_gameweek_players SET entry_status = 'WITHDRAWN' WHERE gameweek_id = ? AND player_id = ?", [$gw, $w['p']['ELITE'][2]]);
    Clock::freeze($deadline->modify('-90 minutes')->format('Y-m-d H:i:s'));
    $r = $sweep();
    same(1, $r['PLAYER_WITHDRAWN'] ?? 0);
    same(1, count(notes(842, 'LINEUP_INVALID')), 'neúplná sestava');
    same(1, count(notes(843, 'PLAYER_UNAVAILABLE')), 'odhlášený hráč v sestavě');
    same(1, count(notes(841, 'DEADLINE_2H')), 'bez problému jen připomínka');
    same(0, count(notes(842, 'DEADLINE_2H')) + count(notes(843, 'DEADLINE_2H')), 'jedna notifikace na klub');
    ok(str_contains((string) notes(843, 'PLAYER_WITHDRAWN')[0]['body'], 'zdarma'));
    same([], $sweep());
});

test('notifikace: push s denním stropem a max. stářím, přečtené se nepošlou, seznam a nepřečtené', function (): void {
    $n = f()->notifications();
    f()->settings->set('notification_daily_push_cap', '2', null);
    foreach (['a', 'b', 'c'] as $k) {
        same(true, $n->notify(851, 'GAMEWEEK_OPEN', 'T ' . $k, 'B ' . $k, ['gameweek_id' => 7], 'k:' . $k));
    }
    same(false, $n->notify(851, 'GAMEWEEK_OPEN', 'T a', 'B a', [], 'k:a'), 'dedupe');
    $n->notify(852, 'TROPHY', 'Trofej', 'Gratulace', [], 't:1');
    $n->markRead(852, null);
    $r = f()->notifications()->dispatch();
    same(['sent' => 2, 'skipped' => 2], $r);
    $fc = fake_community();
    same([851, 851], array_column($fc->pushes, 'user'));
    same('GAMEWEEK_OPEN', $fc->pushes[0]['data']['kind']);
    same('7', $fc->pushes[0]['data']['fantasy_gameweek_id']);
    // Stará notifikace se jako push už nepošle
    $n->notify(853, 'TROPHY', 'Trofej', 'Gratulace', [], 't:2');
    Clock::freeze('2099-03-02 12:00:00');
    same(['sent' => 0, 'skipped' => 1], f()->notifications()->dispatch());
    $list = f()->notifications()->list(851);
    same(3, count($list['notifications']));
    same(3, $list['unread']);
    f()->notifications()->markRead(851, [(int) $list['notifications'][0]['id']]);
    same(2, f()->notifications()->unread(851));
    throws(fn () => $n->setPreferences(851, ['SPAM' => false]), FantasyException::class, 'UNKNOWN_NOTIFICATION_TYPE');
});

test('notifikace po kole: výsledek s odměnou (jinak samostatná odměna), souhrn změn cen, trofej', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    game_open($gw);
    $a = game_club(861);
    game_team($a, $w, 0);
    $b = game_club(862);
    game_team($b, $w, 1);
    f()->notifications()->setPreferences(862, ['GAMEWEEK_RESULT' => false]);
    game_lock($gw);
    game_match($w['tournaments'][0], $w['p']['SUPERSTAR'][0], $w['p']['SUPERSTAR'][1], 6, 3);
    game_finish($gw);
    $sid = sid();
    foreach ([['ELITE', 500_000], ['UNDERDOG', -250_000]] as [$cat, $chg]) {
        fantasy_db()->insert('fantasy_player_price_history', ['season_id' => $sid, 'player_id' => $w['p'][$cat][0], 'gameweek_id' => $gw, 'old_price' => 10_000_000, 'new_price' => 10_000_000 + $chg, 'change_amount' => $chg, 'kind' => 'ENGINE']);
    }
    fantasy_db()->insert('fantasy_trophies', ['club_id' => (int) club_row(861)['id'], 'season_id' => $sid, 'trophy_code' => 'GW_WINNER', 'scope_key' => (string) $gw, 'title' => 'Vítěz kola', 'awarded_at' => Clock::nowSql()]);
    f()->notificationSweep()->run();
    $res = notes(861, 'GAMEWEEK_RESULT');
    same(1, count($res));
    $reward = fantasy_db()->fetch("SELECT granted_amount FROM fantasy_budget_rewards WHERE club_season_id = ? AND status = 'GRANTED'", [(int) $a['id']]);
    if ($reward !== null) {
        ok(str_contains((string) $res[0]['body'], 'Odměna'), 'výsledek nese odměnu');
    }
    same(0, count(notes(862, 'GAMEWEEK_RESULT')));
    $rb = fantasy_db()->fetch("SELECT granted_amount FROM fantasy_budget_rewards WHERE club_season_id = ? AND status = 'GRANTED'", [(int) $b['id']]);
    same($rb !== null && (int) $rb['granted_amount'] > 0 ? 1 : 0, count(notes(862, 'REWARD')), 'odměna samostatně jen s vypnutým výsledkem');
    $price = notes(861, 'PRICE_CHANGE');
    same(1, count($price), 'jedna souhrnná notifikace');
    ok(str_contains((string) $price[0]['body'], '+£0.5M') && str_contains((string) $price[0]['body'], '−£0.25M'), (string) $price[0]['body']);
    same(0, count(notes(862, 'PRICE_CHANGE')), 'klub B ty hráče nemá');
    same(1, count(notes(861, 'TROPHY')));
});

test('sdílení: karty skládá server jen z vlastních dat; kód ligy jen se svolením a oprávněním; social typ odmítne cizí druh', function (): void {
    $w = game_world();
    $gw = $w['gws'][0];
    game_open($gw);
    $a = game_club(871);
    game_team($a, $w, 0);
    $b = game_club(872);
    game_team($b, $w, 1);
    $s = f()->shares();
    $card = $s->snapshot(871, ['kind' => 'lineup']);
    same(false, $card['locked']);
    same(['SUPERSTAR', 'ELITE', 'CHALLENGER', 'CONTENDER', 'UNDERDOG'], array_column($card['players'], 'category'));
    same(true, $card['players'][0]['captain']);
    throws(fn () => $s->snapshot(871, ['kind' => 'GAMEWEEK_RESULT', 'gameweek_id' => $gw]), FantasyException::class, 'NOT_FOUND');
    throws(fn () => $s->snapshot(871, ['kind' => 'SALARY']), FantasyException::class, 'INVALID_SHARE');
    throws(fn () => $s->snapshot(999, ['kind' => 'LINEUP']), FantasyException::class, 'NOT_FOUND');
    game_lock($gw);
    same(true, $s->snapshot(871, ['kind' => 'LINEUP', 'gameweek_id' => $gw])['locked']);
    game_match($w['tournaments'][0], $w['p']['SUPERSTAR'][0], $w['p']['SUPERSTAR'][1], 6, 3);
    game_finish($gw);
    $res = $s->snapshot(871, ['kind' => 'GAMEWEEK_RESULT', 'gameweek_id' => $gw]);
    same(true, $res['final']);
    same((float) fantasy_db()->fetch('SELECT total_points FROM fantasy_club_gameweek_points WHERE club_season_id = ?', [(int) $a['id']])['total_points'], $res['points']);
    same($w['p']['SUPERSTAR'][0] > 0, $res['best_player'] !== null);
    // Liga: kód jen se svolením a jen správce soukromé ligy
    $lg = f()->leagues()->create(club_row(871), sid(), ['name' => 'Sdílená']);
    f()->leagues()->joinByCode(club_row(872), sid(), (string) $lg['invite_code']);
    same(null, $s->snapshot(871, ['kind' => 'LEAGUE', 'league_id' => $lg['id']])['invite_code']);
    same($lg['invite_code'], $s->snapshot(871, ['kind' => 'LEAGUE', 'league_id' => $lg['id'], 'include_code' => true])['invite_code']);
    same(null, $s->snapshot(872, ['kind' => 'LEAGUE', 'league_id' => $lg['id'], 'include_code' => true])['invite_code'], 'člen soukromé ligy kód nesdílí');
    throws(fn () => $s->snapshot(873, ['kind' => 'LEAGUE', 'league_id' => $lg['id']]), FantasyException::class, 'NOT_FOUND');
    $t = fantasy_db()->insert('fantasy_trophies', ['club_id' => (int) club_row(872)['id'], 'season_id' => sid(), 'trophy_code' => 'X', 'title' => 'Cizí', 'awarded_at' => Clock::nowSql()]);
    throws(fn () => $s->snapshot(871, ['kind' => 'TROPHY', 'trophy_id' => $t]), FantasyException::class, 'NOT_FOUND');
    // Social typ: validace tvaru (obsah doplní server až při uložení)
    $type = new FantasyType();
    same(['fantasy' => ['kind' => 'LEAGUE', 'league_id' => 5, 'include_code' => false]], $type->validate(['fantasy' => ['kind' => 'league', 'league_id' => '5']], ''));
    throws(fn () => $type->validate(['fantasy' => ['kind' => 'WALLET']], ''), InvalidArgumentException::class);
    $row = ['payload' => json_encode(['fantasy' => $res])];
    $shown = $type->present($row, (new ReflectionClass(App\Social\Types\PresentContext::class))->newInstanceWithoutConstructor())['fantasy'];
    same($res['best_player']['name'], $shown['bestPlayer']['name'], 'social vrací camelCase');
    same($res['club']['primary_color'], $shown['club']['primaryColor']);
    throws(fn () => $type->validate(['fantasy' => ['kind' => 'LINEUP', 'gameweek_id' => -1]], ''), InvalidArgumentException::class);
});

test('soukromí a přátelé: FRIENDS = přátelé a spoluhráči z ligy, NOBODY = jen majitel, blokace vždy; porovnání s přáteli', function (): void {
    $w = game_world();
    game_open($w['gws'][0]);
    foreach ([881, 882, 883, 884] as $u) {
        game_club($u);
    }
    game_team(fantasy_db()->fetch('SELECT * FROM fantasy_club_seasons WHERE club_id = ?', [(int) club_row(882)['id']]), $w, 0);
    $fc = fake_community();
    $fc->befriend(881, 882);
    $fc->befriend(881, 883);
    $fc->befriend(881, 885);
    $p = f()->profiles();
    $c884 = (int) club_row(884)['id'];
    same('FRIENDS', club_row(881)['profile_visibility'], 'výchozí');
    throws(fn () => $p->byClub(884, (int) club_row(881)['id'], sid()), FantasyException::class, 'PRIVATE_PROFILE');
    same('Club 881', $p->byClub(882, (int) club_row(881)['id'], sid())['name']);
    // Spoluhráč z ligy vidí profil i bez přátelství
    $lg = f()->leagues()->create(club_row(881), sid(), ['name' => 'Spolu', 'visibility' => 'PUBLIC']);
    f()->leagues()->joinPublic(club_row(884), $lg['id']);
    same('Club 881', $p->byClub(884, (int) club_row(881)['id'], sid())['name']);
    $p->setVisibility(881, 'nobody');
    throws(fn () => $p->byClub(882, (int) club_row(881)['id'], sid()), FantasyException::class, 'PRIVATE_PROFILE');
    same(null, $p->byUser(882, 881, sid()));
    ok($p->byUser(881, 881, sid()) !== null, 'majitel vždy');
    $p->setVisibility(884, 'EVERYONE');
    $fc->blocked[] = [883, 884];
    throws(fn () => $p->byClub(883, $c884, sid()), FantasyException::class, 'PRIVATE_PROFILE');
    ok(!array_key_exists('cash', $p->byClub(882, $c884, sid())), 'žádná ekonomika na profilu');
    throws(fn () => $p->setVisibility(881, 'ALL'), FantasyException::class, 'INVALID_VISIBILITY');
    // Porovnání s přáteli (882 vidí 881 jen když ho neskrývá)
    $p->setVisibility(881, 'FRIENDS');
    $cmp = $p->friends(881, sid());
    same([881, 882, 883], array_map(static fn (array $e): int => (int) substr((string) $e['user']['publicId'], 1), $cmp['entries']) === [881, 882, 883] ? [881, 882, 883] : array_map(static fn (array $e): int => (int) substr((string) $e['user']['publicId'], 1), $cmp['entries']) , 'všichni zatím 0 b. → podle názvu');
    same(['u885'], array_map(static fn (array $x): string => $x['user']['publicId'], $cmp['without_club']));
    $p->setVisibility(883, 'NOBODY');
    same(2, count($p->friends(881, sid())['entries']));
});
