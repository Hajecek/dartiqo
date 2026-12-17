<?php

declare(strict_types=1);

/**
 * Bezpečnostní testy herní ekonomiky (fáze 8, bod 29 zadání): dvojí body a odměny, počáteční kapitál,
 * ceny a rozpočet jen ze serveru, cizí tým, odměna za neplatnou sestavu a SOUBĚŽNÉ požadavky ze samostatných
 * procesů (tests/fantasy/worker.php) – zámky klubu, idempotence a atomické přechody kola.
 * Ostatní body (uzávěrka, rotace po prodeji, povinné přestupy, karty, audit administrace) pokrývá game.php a admin.php.
 */

use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;

/**
 * Spustí úlohy v samostatných PHP procesech, které začnou ve stejný okamžik.
 *
 * @param list<array<string, mixed>> $tasks
 * @return list<array{ok: bool, code: string|null}>
 */
function sec_parallel(array $tasks): array
{
    $start = microtime(true) + 1.5;
    $procs = [];
    foreach ($tasks as $t) {
        $t += ['clock' => Clock::nowSql(), 'start_at' => $start];
        $proc = proc_open([PHP_BINARY, __DIR__ . '/worker.php', base64_encode((string) json_encode($t))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null,
            ['FANTASY_TEST_DB_DATABASE' => (string) fantasy_db()->pdo()->query('SELECT DATABASE()')->fetchColumn()] + getenv());
        if (!is_resource($proc)) {
            throw new AssertionFailed('Nepodařilo se spustit pracovní proces.');
        }
        $procs[] = [$proc, $pipes];
    }
    $out = [];
    foreach ($procs as [$proc, $pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        $r = json_decode((string) $stdout, true);
        if (!is_array($r)) {
            throw new AssertionFailed('Pracovní proces nevrátil JSON: ' . trim($stdout . ' ' . $stderr));
        }
        $out[] = $r;
    }

    return $out;
}

function sec_rewards(int $csId): int
{
    return (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_wallet_transactions WHERE club_season_id = ? AND kind = 'REWARD'", [$csId])['c'];
}

/** Kolo 1 odehrané a uzavřené, kolo 2 otevřené: klub má sestavu po první uzávěrce (přestupy = výměny). */
function sec_second_round(array $w, array $cs): void
{
    [$gw1, $gw2] = $w['gws'];
    game_lock($gw1);
    game_match($w['tournaments'][0], $w['p']['SUPERSTAR'][0], $w['p']['SUPERSTAR'][1], 6, 3, 'FINAL', ['avg' => 99], ['avg' => 96]);
    game_finish($gw1);
    Clock::freeze('2099-03-13 12:00:00');
    game_open($gw2);
}

test('bezpečnost: opakované vyhodnocení, odměny i ceny kola – body ani rozpočet se nepřidělí dvakrát', function (): void {
    $w = game_world(3, 1);
    $gw = $w['gws'][0];
    game_open($gw);
    $a = game_club(901);
    game_team($a, $w);
    $b = game_club(902);
    game_team($b, $w, 1);
    game_lock($gw);
    game_match($w['tournaments'][0], $w['p']['SUPERSTAR'][0], $w['p']['SUPERSTAR'][1], 6, 2, 'FINAL', ['avg' => 101], ['avg' => 95]);
    game_finish($gw);
    $db = fantasy_db();
    $points = $db->fetchAll('SELECT club_season_id, total_points FROM fantasy_club_gameweek_points ORDER BY club_season_id');
    $rewards = [sec_rewards((int) $a['id']), sec_rewards((int) $b['id'])];
    $cash = [f()->ledger->balance((int) $a['id']), f()->ledger->balance((int) $b['id'])];
    $prices = $db->fetchAll('SELECT player_id, price FROM fantasy_player_prices ORDER BY player_id');
    // Opakované spuštění všech kroků (CRON znovu, ruční zásah, pád uprostřed)
    f()->gameweeks()->score($gw);
    f()->rewards()->grant($gw);
    same(true, f()->prices()->update($gw)['skipped']);
    throws(fn () => f()->gameweeks()->settle($gw), FantasyException::class, 'INVALID_TRANSITION');
    same($points, $db->fetchAll('SELECT club_season_id, total_points FROM fantasy_club_gameweek_points ORDER BY club_season_id'), 'body beze změny');
    same($rewards, [sec_rewards((int) $a['id']), sec_rewards((int) $b['id'])], 'odměny jen jednou');
    same($cash, [f()->ledger->balance((int) $a['id']), f()->ledger->balance((int) $b['id'])], 'hotovost beze změny');
    same($prices, $db->fetchAll('SELECT player_id, price FROM fantasy_player_prices ORDER BY player_id'), 'ceny se mění jednou za kolo');
    same(1, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_scoring_events WHERE superseded = 0 AND event_type = \'TOURNAMENT_WIN\'')['c'], 'událost jen jednou');
    // Účetní zápis se stejným klíčem se neprovede podruhé
    $dup = $db->transaction(fn (): array => f()->ledger->append((int) $a['id'], 'REWARD', 5_000_000, 'reward:gw:' . $gw . ':test-dup'));
    $again = $db->transaction(fn (): array => f()->ledger->append((int) $a['id'], 'REWARD', 5_000_000, 'reward:gw:' . $gw . ':test-dup'));
    same(false, $dup['duplicate']);
    same(true, $again['duplicate']);
    same($cash[0] + 5_000_000, f()->ledger->balance((int) $a['id']));
    ok(f()->ledger->verify((int) $a['id']) && f()->ledger->verify((int) $b['id']));
});

test('bezpečnost: počáteční kapitál jen jednou – druhý klub, opakovaný i souběžný vstup do sezóny', function (): void {
    game_world(3, 1);
    $cs = game_club(911);
    throws(fn () => f()->clubs->create(911, ['name' => 'Druhý klub', 'emblem' => 'bullseye'], 'CZE'), FantasyException::class, 'CLUB_EXISTS');
    $season = f()->seasons->current();
    same((int) $cs['id'], (int) f()->clubs->joinSeason((int) $cs['club_id'], $season)['id'], 'opakovaný vstup vrátí stejný klub v sezóně');
    $r = sec_parallel(array_fill(0, 4, ['op' => 'join', 'club_id' => (int) $cs['club_id'], 'season_id' => (int) $season['id']]));
    same(4, count(array_filter($r, static fn (array $x): bool => $x['ok'])), 'souběžný vstup je bezpečný a idempotentní');
    same(1, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_wallet_transactions WHERE club_season_id = ? AND kind = 'STARTING_CAPITAL'", [(int) $cs['id']])['c']);
    same(1, (int) fantasy_db()->fetch('SELECT COUNT(*) c FROM fantasy_club_seasons WHERE user_id = 911')['c']);
    same(100_000_000, f()->ledger->balance((int) $cs['id']));
});

test('bezpečnost: cenu, hotovost ani klub neurčuje klient; rozpočet nejde přečerpat; cizí hráče nejde prodat', function (): void {
    $w = game_world(3, 1);
    $p = $w['p'];
    $gw = $w['gws'][0];
    game_open($gw);
    $a = game_club(921);
    $b = game_club(922);
    game_team($b, $w, 1);
    // Podvržená pole se ignorují: nákup vždy za zveřejněný snapshot kola
    $forged = ['transfers' => array_map(static fn (string $c): array => ['in' => $p[$c][0], 'price' => 1, 'purchase_price' => 1, 'sold_price' => 999_000_000], array_keys(GW_PRICES)),
        'captain' => $p['SUPERSTAR'][0], 'cash' => 999_000_000, 'club_season_id' => (int) $b['id'], 'penalty' => -100, 'points' => 1000];
    f()->teams->confirm(cs_fresh($a), $forged, 'forged-921-aaaa', 921);
    $snapshot = 0;
    foreach (fantasy_db()->fetchAll('SELECT sp.player_id, sp.purchase_price, gp.price FROM fantasy_squad_players sp JOIN fantasy_squads s ON s.id = sp.squad_id
        JOIN fantasy_gameweek_players gp ON gp.player_id = sp.player_id AND gp.gameweek_id = ? WHERE s.club_season_id = ?', [$gw, (int) $a['id']]) as $r) {
        same((int) $r['price'], (int) $r['purchase_price'], 'nákup za snapshot');
        $snapshot += (int) $r['price'];
    }
    same(100_000_000 - $snapshot, f()->ledger->balance((int) $a['id']), 'hotovost spočítal server');
    same(5, count(f()->teams->view(cs_fresh($b))['players']), 'cizí klub beze změny');
    // Cizí hráče nejde prodat
    same('NOT_OWNED', f()->teams->preview(cs_fresh($a), ['transfers' => [['out' => $p['SUPERSTAR'][1], 'in' => $p['SUPERSTAR'][2]]]])['errors'][0]['code']);
    // Přečerpání: hráč dražší, než klub uvolní
    fantasy_db()->query('UPDATE fantasy_gameweek_players SET price = 99000000 WHERE gameweek_id = ? AND player_id = ?', [$gw, $p['SUPERSTAR'][2]]);
    $c = cs_fresh($a);
    $before = f()->ledger->balance((int) $c['id']);
    $plan = f()->teams->preview($c, ['transfers' => [['out' => $p['SUPERSTAR'][0], 'in' => $p['SUPERSTAR'][2]]], 'captain' => $p['SUPERSTAR'][2]]);
    same('INSUFFICIENT_FUNDS', $plan['errors'][0]['code'] ?? null);
    throws(fn () => f()->teams->confirm($c, ['transfers' => [['out' => $p['SUPERSTAR'][0], 'in' => $p['SUPERSTAR'][2]]], 'captain' => $p['SUPERSTAR'][2]], 'overspend-921', 921), FantasyException::class);
    same($before, f()->ledger->balance((int) $c['id']));
    ok($before >= 0);
    // Žádný zápis s kladným nákupem ani záporným zůstatkem
    same(0, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_wallet_transactions WHERE (kind = 'PURCHASE' AND amount > 0) OR balance_after < 0")['c']);
    ok(f()->ledger->verify((int) $a['id']));
});

test('bezpečnost: souběžné přestupy ze samostatných procesů se serializují, hotovost nikdy záporná, idempotence', function (): void {
    $w = game_world(4, 2);
    $p = $w['p'];
    game_open($w['gws'][0]);
    $a = game_club(931);
    game_team($a, $w);
    sec_second_round($w, $a);
    $csId = (int) $a['id'];
    // 5 procesů najednou mění 5 různých slotů: všechny projdou, 2 zdarma a 3 placené (penalizace se nesčítá jinak)
    $tasks = [];
    foreach (array_keys(GW_PRICES) as $i => $cat) {
        $tasks[] = ['op' => 'confirm', 'club_season_id' => $csId, 'user_id' => 931, 'key' => 'par-slot-' . $i . '-931', 'input' => ['transfers' => [['out' => $p[$cat][0], 'in' => $p[$cat][2]]]]
            + ($cat === 'SUPERSTAR' ? ['captain' => $p[$cat][2]] : []) + ($cat === 'ELITE' ? ['vice_captain' => $p[$cat][2]] : [])];
    }
    $r = sec_parallel($tasks);
    $okCount = count(array_filter($r, static fn (array $x): bool => $x['ok']));
    $db = fantasy_db();
    $gw2 = $w['gws'][1];
    $kinds = array_column($db->fetchAll('SELECT kind, COUNT(*) c FROM fantasy_transfers WHERE club_season_id = ? AND gameweek_id = ? GROUP BY kind', [$csId, $gw2]), 'c', 'kind');
    same($okCount, array_sum(array_map('intval', $kinds)), 'každý úspěšný požadavek = jeden přestup');
    ok((int) ($kinds['FREE'] ?? 0) <= 2, 'nejvýš 2 přestupy zdarma');
    $allow = $db->fetch('SELECT free_used, paid_used FROM fantasy_transfer_allowances WHERE club_season_id = ? AND gameweek_id = ?', [$csId, $gw2]);
    same((int) ($kinds['FREE'] ?? 0), (int) $allow['free_used']);
    same((int) ($kinds['PAID'] ?? 0), (int) $allow['paid_used']);
    $squad = $db->fetchAll('SELECT sp.player_id, sp.slot_code FROM fantasy_squad_players sp JOIN fantasy_squads s ON s.id = sp.squad_id WHERE s.club_season_id = ?', [$csId]);
    same(5, count($squad));
    same(5, count(array_unique(array_column($squad, 'slot_code'))), 'jeden hráč na slot');
    ok(f()->ledger->balance($csId) >= 0);
    ok(f()->ledger->verify($csId));
    // Stejný Idempotency-Key ze 4 procesů: přestup proběhne jednou
    $same = ['op' => 'confirm', 'club_season_id' => $csId, 'user_id' => 931, 'key' => 'par-same-key-931', 'input' => ['transfers' => [['out' => $p['UNDERDOG'][2], 'in' => $p['UNDERDOG'][3]]]]];
    $before = (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_transfers WHERE club_season_id = ?', [$csId])['c'];
    sec_parallel(array_fill(0, 4, $same));
    same($before + 1, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_transfers WHERE club_season_id = ?', [$csId])['c'], 'stejný klíč = jeden přestup');
    // Stejný hráč prodaný ze 4 procesů různými klíči: projde jen první, ostatní NOT_OWNED
    $race = [];
    foreach ([0, 1, 3] as $k => $in) {
        $race[] = ['op' => 'confirm', 'club_season_id' => $csId, 'user_id' => 931, 'key' => 'par-race-' . $k . '-931', 'input' => ['transfers' => [['out' => $p['CONTENDER'][2], 'in' => $p['CONTENDER'][$in]]]]];
    }
    $r = sec_parallel($race);
    same(1, count(array_filter($r, static fn (array $x): bool => $x['ok'])), 'stejného hráče jde prodat jen jednou');
    same(['NOT_OWNED', 'NOT_OWNED'], array_values(array_map(static fn (array $x): string => (string) $x['code'], array_filter($r, static fn (array $x): bool => !$x['ok']))));
    ok(f()->ledger->verify($csId));
    ok(f()->ledger->balance($csId) >= 0);
});

test('bezpečnost: souběžné uzavření kola – přechod je atomický, odměny jen jednou', function (): void {
    $w = game_world(3, 1);
    $gw = $w['gws'][0];
    game_open($gw);
    $clubs = [];
    foreach ([941, 942, 943] as $i => $uid) {
        $clubs[] = $c = game_club($uid);
        game_team($c, $w, $i);
    }
    game_lock($gw);
    game_match($w['tournaments'][0], $w['p']['SUPERSTAR'][0], $w['p']['SUPERSTAR'][1], 6, 4, 'FINAL', ['avg' => 100], ['avg' => 97]);
    $db = fantasy_db();
    $g = $db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ?', [$gw]);
    $db->query("UPDATE pro_tournaments SET status = 'COMPLETED' WHERE id = ?", [$w['tournaments'][0]]);
    Clock::freeze((new DateTimeImmutable((string) $g['ends_at'], new DateTimeZone('UTC')))->modify('+1 minute')->format('Y-m-d H:i:s'));
    f()->gameweeks()->tick();
    f()->gameweeks()->tick();
    same('VERIFYING', (string) $db->fetch('SELECT status FROM fantasy_gameweeks WHERE id = ?', [$gw])['status']);
    $r = sec_parallel(array_fill(0, 4, ['op' => 'settle', 'gameweek_id' => $gw]));
    same(1, count(array_filter($r, static fn (array $x): bool => $x['ok'])), 'uzavře jen jeden proces');
    foreach (array_filter($r, static fn (array $x): bool => !$x['ok']) as $x) {
        ok(in_array($x['code'], ['INVALID_TRANSITION', 'GAMEWEEK_CHANGED'], true), 'ostatní odmítnuti: ' . $x['code'] . ' ' . ($x['message'] ?? ''));
    }
    same('COMPLETED', (string) $db->fetch('SELECT status FROM fantasy_gameweeks WHERE id = ?', [$gw])['status']);
    foreach ($clubs as $c) {
        ok(sec_rewards((int) $c['id']) <= 1, 'nejvýš jedna odměna za kolo');
        ok(f()->ledger->verify((int) $c['id']));
    }
    same(1, (int) $db->fetch('SELECT COUNT(*) c FROM fantasy_price_calculations WHERE after_gameweek_id = ? AND player_id = ?', [$gw, $w['p']['SUPERSTAR'][0]])['c'], 'ceny přepočítané jednou');
});

test('bezpečnost: neúplná sestava nedostane body ani odměnu; souběžná aktivace karet = nejvýš jedna', function (): void {
    $w = game_world(3, 1);
    $p = $w['p'];
    $gw = $w['gws'][0];
    game_open($gw);
    $full = game_club(951);
    game_team($full, $w);
    $half = game_club(952);
    f()->teams->confirm(cs_fresh($half), ['transfers' => [['in' => $p['SUPERSTAR'][1]], ['in' => $p['ELITE'][1]]], 'captain' => $p['SUPERSTAR'][1]], 'half-952-aaaa', 952);
    // Dvě různé karty najednou: projde nejvýš jedna
    $r = sec_parallel([
        ['op' => 'chip', 'club_season_id' => (int) $full['id'], 'user_id' => 951, 'input' => ['chip' => 'TRIPLE_CAPTAIN']],
        ['op' => 'chip', 'club_season_id' => (int) $full['id'], 'user_id' => 951, 'input' => ['chip' => 'ALL_IN']],
        ['op' => 'chip', 'club_season_id' => (int) $full['id'], 'user_id' => 951, 'input' => ['chip' => 'GIANT_KILLER']],
    ]);
    same(1, count(array_filter($r, static fn (array $x): bool => $x['ok'])), 'jedna karta na kolo i při souběhu');
    same(1, (int) fantasy_db()->fetch("SELECT COUNT(*) c FROM fantasy_chip_usage WHERE club_season_id = ? AND status <> 'CANCELLED'", [(int) $full['id']])['c']);
    game_lock($gw);
    game_match($w['tournaments'][0], $p['SUPERSTAR'][1], $p['SUPERSTAR'][0], 6, 1, 'FINAL', ['avg' => 104], ['avg' => 95]);
    game_finish($gw);
    $db = fantasy_db();
    $halfLineup = $db->fetch('SELECT * FROM fantasy_gameweek_lineups WHERE club_season_id = ?', [(int) $half['id']]);
    ok($halfLineup === null || (int) $halfLineup['is_valid'] === 0, 'neúplná sestava není platná');
    same(0, sec_rewards((int) $half['id']), 'bez odměny');
    same(0, (int) $db->fetch("SELECT COUNT(*) c FROM fantasy_club_gameweek_points p JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id WHERE l.club_season_id = ? AND p.gameweek_rank IS NOT NULL", [(int) $half['id']])['c'], 'bez pořadí v kole');
    same(1, sec_rewards((int) $full['id']));
});
