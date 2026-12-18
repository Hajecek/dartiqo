<?php

declare(strict_types=1);

namespace App\Fantasy\Progression;

use App\Core\Database;
use App\Fantasy\Club\ManagerXp;

/**
 * Trophy Cabinet, Manager XP za kola a Hall of Fame (fáze 9).
 *
 * Trofeje i XP vznikají jen z finálních (ověřených) bodů po uzavření kola a jsou idempotentní:
 * opakované vyhodnocení nic nezdvojí a oprava výsledku trofej i XP přesune (storno + nový zápis).
 * Trofeje a XP jsou čistě kosmetické – nemění rozpočet, ceny ani pořadí.
 */
final class TrophyEngine
{
    /** XP za kolo: účast s platnou sestavou a umístění (percentil kola). */
    public const XP_PLAYED = 50;
    /** @var list<array{pct: int, xp: int}> */
    public const XP_RESULT = [['pct' => 1, 'xp' => 300], ['pct' => 10, 'xp' => 150], ['pct' => 25, 'xp' => 75]];

    public function __construct(private readonly Database $db, private readonly ManagerXp $xp)
    {
    }

    // ───────────────────────── Kolo ─────────────────────────

    /** Po uzavření (nebo opravě) kola: XP, trofeje kola, případně měsíce. @return array<string, int> */
    public function gameweek(int $gwId): array
    {
        $gw = $this->db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ?', [$gwId]);
        if ($gw === null || $gw['status'] !== 'COMPLETED') {
            return ['skipped' => 1];
        }
        if ($gw['competition'] !== 'MAIN') {
            return $this->special($gw);
        }
        $seasonId = (int) $gw['season_id'];
        $rows = $this->db->fetchAll(
            "SELECT p.club_season_id, p.gameweek_rank, p.total_points, l.id lineup_id, cs.club_id FROM fantasy_club_gameweek_points p
             JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id AND l.is_valid = 1 JOIN fantasy_club_seasons cs ON cs.id = p.club_season_id
             WHERE p.gameweek_id = ? AND p.status = 'FINAL'", [$gwId]
        );
        $n = count($rows);
        $xpChanges = 0;
        // XP: účast a umístění (kluby, které ze sestavy vypadly – oprava – XP ztratí)
        $holders = array_column($rows, null, 'club_id');
        foreach ($this->db->fetchAll("SELECT DISTINCT club_id FROM fantasy_xp_transactions WHERE LEFT(idempotency_key, ?) = ?", [mb_strlen('gw:' . $gwId . ':'), 'gw:' . $gwId . ':']) as $old) {
            $holders[(int) $old['club_id']] ??= null;
        }
        foreach ($holders as $clubId => $r) {
            $played = $r === null ? 0 : self::XP_PLAYED;
            $result = 0;
            if ($r !== null && $r['gameweek_rank'] !== null) {
                foreach (self::XP_RESULT as $band) {
                    if ((int) $r['gameweek_rank'] <= (int) ceil($n * $band['pct'] / 100)) {
                        $result = $band['xp'];
                        break;
                    }
                }
            }
            $xpChanges += XpLedger::reconcile($this->db, $this->xp, (int) $clubId, 'gw:' . $gwId . ':played', $played, 'GAMEWEEK_PLAYED', 'gameweek', $gwId);
            $xpChanges += XpLedger::reconcile($this->db, $this->xp, (int) $clubId, 'gw:' . $gwId . ':result', $result, 'GAMEWEEK_RESULT', 'gameweek', $gwId);
        }
        $scope = 'gw:' . $gwId;
        $name = (string) $gw['name'];
        $winners = array_values(array_map(static fn (array $r): int => (int) $r['club_id'], array_filter($rows, static fn (array $r): bool => (int) $r['gameweek_rank'] === 1)));
        $changes = $this->reconcile($seasonId, 'GAMEWEEK_CHAMPION', $scope, $winners, 'Gameweek Champion – ' . $name);
        $stats = $this->lineupStats($gwId, $rows);
        $max = max([0.0, ...array_column($stats, 'maximums')]);
        $changes += $this->reconcile($seasonId, 'MAXIMUM_KING', $scope, $max > 0 ? array_keys(array_filter($stats, static fn (array $s): bool => $s['maximums'] === $max)) : [], 'Maximum King – ' . $name);
        $changes += $this->reconcile($seasonId, 'GIANT_KILLER', $scope, array_keys(array_filter($stats, static fn (array $s): bool => $s['giant_kill'])), 'Giant Killer – ' . $name);
        $changes += $this->reconcile($seasonId, 'MASTER_TACTICIAN', $scope, array_keys(array_filter($stats, static fn (array $s): bool => $s['tactician'])), 'Master Tactician – ' . $name);
        $changes += $this->reconcile($seasonId, 'PERFECT_TEAM', $scope, array_keys(array_filter($stats, static fn (array $s): bool => $s['perfect'])), 'Perfect Team – ' . $name);
        $changes += $this->month($seasonId, (string) $gw['month_key']);

        return ['clubs' => $n, 'xp_changes' => $xpChanges, 'trophy_changes' => $changes];
    }

    /**
     * Statistiky sestav pro trofeje kola: 180 nasazených hráčů, Underdog porazil Superstar, všechny role bodovaly,
     * všech pět hráčů vyhrálo zápas.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<int, array{maximums: float, giant_kill: bool, tactician: bool, perfect: bool}>
     */
    private function lineupStats(int $gwId, array $rows): array
    {
        $counts = (new MissionEngine($this->db))->eventCounts($gwId);
        $cat = array_column($this->db->fetchAll('SELECT player_id, category_code FROM fantasy_gameweek_players WHERE gameweek_id = ?', [$gwId]), 'category_code', 'player_id');
        // Kdo porazil Superstar (jen ověřené, odehrané zápasy kola)
        $beatSuperstar = [];
        foreach ($this->db->fetchAll(
            "SELECT m.player_a_id, m.player_b_id, m.winner FROM pro_matches m JOIN fantasy_gameweek_tournaments gt ON gt.tournament_id = m.tournament_id
             WHERE gt.gameweek_id = ? AND m.status = 'FINISHED' AND m.verification_status = 'VERIFIED' AND m.result_type IN ('PLAYED', 'RETIREMENT')", [$gwId]
        ) as $m) {
            [$w, $l] = $m['winner'] === 'PLAYER_A' ? [(int) $m['player_a_id'], (int) $m['player_b_id']] : [(int) $m['player_b_id'], (int) $m['player_a_id']];
            if (($cat[$l] ?? null) === 'SUPERSTAR') {
                $beatSuperstar[$w] = true;
            }
        }
        $out = [];
        foreach ($rows as $r) {
            $max = 0.0;
            $giant = false;
            $roles = 0;
            $rolesScored = 0;
            $wins = 0;
            $deployed = 0;
            foreach ($this->db->fetchAll('SELECT player_id, category_code, role_code, position_id, specialization_points, breakdown_json FROM fantasy_gameweek_lineup_players WHERE lineup_id = ?', [(int) $r['lineup_id']]) as $p) {
                if (str_contains((string) $p['breakdown_json'], 'benched')) {
                    continue;
                }
                $pid = (int) $p['player_id'];
                $deployed++;
                $max += $counts[$pid]['MAXIMUM_180'] ?? 0.0;
                $giant = $giant || ($p['category_code'] === 'UNDERDOG' && isset($beatSuperstar[$pid]));
                $wins += (($counts[$pid]['MATCH_WIN'] ?? 0) + ($counts[$pid]['WALKOVER_WIN'] ?? 0)) > 0 ? 1 : 0;
                if ($p['position_id'] !== null) {
                    // Tactical Five: všichni čtyři specialisté přinesli body nad základ
                    if ((int) $p['position_id'] !== \App\Fantasy\Tactical\Positions::IDS['CAPTAIN']) {
                        $roles++;
                        $rolesScored += (float) $p['specialization_points'] > 0 ? 1 : 0;
                    }
                } elseif ($p['role_code'] !== null) {
                    $roles++;
                    $rolesScored += (float) (json_decode((string) $p['breakdown_json'], true)['role_bonus'] ?? 0) > 0 ? 1 : 0;
                }
            }
            $out[(int) $r['club_id']] = ['maximums' => $max, 'giant_kill' => $giant, 'tactician' => $roles >= 2 && $rolesScored === $roles, 'perfect' => $deployed >= 5 && $wins === $deployed];
        }

        return $out;
    }

    /** Měsíc: trofej, až jsou všechna kola měsíce uzavřená (vítěz měsíčního žebříčku). */
    private function month(int $seasonId, string $monthKey): int
    {
        if ($monthKey === '') {
            return 0;
        }
        $open = $this->db->fetch(
            "SELECT 1 FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND month_key = ? AND status NOT IN ('COMPLETED', 'CANCELLED') LIMIT 1", [$seasonId, $monthKey]
        );
        if ($open !== null) {
            return 0;
        }
        $winners = array_map(static fn (array $r): int => (int) $r['club_id'], $this->db->fetchAll(
            "SELECT cs.club_id FROM fantasy_leaderboards lb JOIN fantasy_club_seasons cs ON cs.id = lb.club_season_id
             WHERE lb.season_id = ? AND lb.scope = 'MONTH' AND lb.scope_key = ? AND lb.leaderboard_rank = 1", [$seasonId, $monthKey]
        ));

        return $this->reconcile($seasonId, 'MONTHLY_CHAMPION', 'month:' . $monthKey, $winners, 'Monthly Champion – ' . $monthKey);
    }

    /** Samostatná soutěž (Premier League Fantasy): vítěz kola. */
    private function special(array $gw): array
    {
        $rows = $this->db->fetchAll("SELECT club_id, gameweek_rank FROM fantasy_special_entries WHERE gameweek_id = ? AND status = 'SCORED'", [(int) $gw['id']]);
        $winners = array_values(array_map(static fn (array $r): int => (int) $r['club_id'], array_filter($rows, static fn (array $r): bool => (int) $r['gameweek_rank'] === 1)));
        $xp = 0;
        foreach ($rows as $r) {
            $xp += XpLedger::reconcile($this->db, $this->xp, (int) $r['club_id'], 'special:' . (int) $gw['id'] . ':played', 25, 'SPECIAL_PLAYED', 'gameweek', (int) $gw['id']);
        }

        return ['clubs' => count($rows), 'xp_changes' => $xp,
            'trophy_changes' => $this->reconcile((int) $gw['season_id'], 'PL_NIGHT_CHAMPION', 'gw:' . (int) $gw['id'], $winners, 'Thursday Night King – ' . $gw['name'])];
    }

    // ───────────────────────── Sezóna ─────────────────────────

    /** Konec sezóny: Season Champion a Financial Master. @return array<string, int> */
    public function season(int $seasonId): array
    {
        $champions = array_map(static fn (array $r): int => (int) $r['club_id'], $this->db->fetchAll(
            "SELECT cs.club_id FROM fantasy_leaderboards lb JOIN fantasy_club_seasons cs ON cs.id = lb.club_season_id
             WHERE lb.season_id = ? AND lb.scope = 'SEASON' AND lb.scope_key = '' AND lb.leaderboard_rank = 1", [$seasonId]
        ));
        $season = $this->db->fetch('SELECT name FROM fantasy_seasons WHERE id = ?', [$seasonId]);
        $n = $this->reconcile($seasonId, 'SEASON_CHAMPION', '', $champions, 'Season Champion – ' . ($season['name'] ?? ''));
        $profits = $this->db->fetchAll(
            "SELECT cs.club_id, SUM(t.realized_profit) p FROM fantasy_transfers t JOIN fantasy_club_seasons cs ON cs.id = t.club_season_id
             WHERE cs.season_id = ? AND t.status = 'CONFIRMED' AND cs.status = 'ACTIVE' GROUP BY cs.club_id HAVING p > 0 ORDER BY p DESC", [$seasonId]
        );
        $best = $profits === [] ? null : (int) $profits[0]['p'];
        $n += $this->reconcile($seasonId, 'FINANCIAL_MASTER', '', $best === null ? [] : array_map(static fn (array $r): int => (int) $r['club_id'], array_filter($profits, static fn (array $r): bool => (int) $r['p'] === $best)),
            'Financial Master – ' . ($season['name'] ?? ''));

        return ['champions' => count($champions), 'trophy_changes' => $n];
    }

    // ───────────────────────── Udělení / odebrání ─────────────────────────

    /**
     * Trofej (kód + rozsah) mají přesně kluby $clubIds: chybějícím se udělí (+XP úspěchu), ostatním odebere (storno XP).
     *
     * @param list<int> $clubIds
     */
    public function reconcile(int $seasonId, string $code, string $scope, array $clubIds, string $title): int
    {
        $xpFor = (int) ($this->db->fetch('SELECT xp FROM fantasy_achievements WHERE code = ?', [$code])['xp'] ?? 0);
        $want = array_fill_keys(array_unique($clubIds), true);
        $have = [];
        foreach ($this->db->fetchAll('SELECT id, club_id FROM fantasy_trophies WHERE season_id = ? AND trophy_code = ? AND scope_key = ?', [$seasonId, $code, $scope]) as $t) {
            $have[(int) $t['club_id']] = (int) $t['id'];
        }
        $changes = 0;
        foreach ($have as $clubId => $id) {
            if (!isset($want[$clubId])) {
                $this->db->query('DELETE FROM fantasy_trophies WHERE id = ?', [$id]);
                if ($this->db->fetch('SELECT 1 FROM fantasy_trophies WHERE club_id = ? AND season_id = ? AND trophy_code = ? LIMIT 1', [$clubId, $seasonId, $code]) === null) {
                    $this->db->query('DELETE FROM fantasy_club_achievements WHERE club_id = ? AND achievement_code = ? AND season_id = ?', [$clubId, $code, $seasonId]);
                }
                $changes++;
            }
        }
        foreach (array_keys($want) as $clubId) {
            if (!isset($have[$clubId])) {
                $this->db->query('INSERT IGNORE INTO fantasy_trophies (club_id, season_id, trophy_code, scope_key, title) VALUES (?, ?, ?, ?, ?)', [$clubId, $seasonId, $code, $scope, mb_substr($title, 0, 120)]);
                $this->db->query('INSERT IGNORE INTO fantasy_club_achievements (club_id, achievement_code, season_id) VALUES (?, ?, ?)', [$clubId, $code, $seasonId]);
                $changes++;
            }
        }
        foreach (array_keys($want + $have) as $clubId) {
            XpLedger::reconcile($this->db, $this->xp, $clubId, 'trophy:' . $code . ':' . $seasonId . ':' . $scope, isset($want[$clubId]) ? $xpFor : 0, 'TROPHY_' . $code, 'trophy', null);
        }

        return $changes;
    }

    // ───────────────────────── Čtení ─────────────────────────

    /** Trophy Cabinet klubu: všechny trofeje + souhrn podle typu. @return array<string, mixed> */
    public function cabinet(int $clubId): array
    {
        $catalog = [];
        foreach ($this->db->fetchAll('SELECT code, name, description, category, xp FROM fantasy_achievements WHERE is_active = 1 ORDER BY category, xp') as $a) {
            $catalog[(string) $a['code']] = ['code' => (string) $a['code'], 'name' => (string) $a['name'], 'description' => (string) $a['description'], 'category' => (string) $a['category'], 'xp' => (int) $a['xp'], 'count' => 0, 'last_awarded_at' => null];
        }
        $items = [];
        foreach ($this->db->fetchAll('SELECT t.*, s.name season_name FROM fantasy_trophies t JOIN fantasy_seasons s ON s.id = t.season_id WHERE t.club_id = ? ORDER BY t.awarded_at DESC, t.id DESC', [$clubId]) as $t) {
            $code = (string) $t['trophy_code'];
            if (isset($catalog[$code])) {
                $catalog[$code]['count']++;
                $catalog[$code]['last_awarded_at'] ??= (string) $t['awarded_at'];
            }
            $items[] = ['id' => (int) $t['id'], 'code' => $code, 'title' => (string) $t['title'], 'season' => (string) $t['season_name'], 'scope' => (string) $t['scope_key'], 'awarded_at' => (string) $t['awarded_at']];
        }
        $achieved = array_column($this->db->fetchAll('SELECT DISTINCT achievement_code FROM fantasy_club_achievements WHERE club_id = ?', [$clubId]), 'achievement_code');
        foreach ($catalog as $code => $c) {
            $catalog[$code]['earned'] = $c['count'] > 0 || in_array($code, $achieved, true);
        }

        return ['total' => count($items), 'types' => array_values($catalog), 'items' => $items];
    }

    /** Hall of Fame: vítězové sezón a rekordy (jen veřejné profily ukazují jméno klubu). @return array<string, mixed> */
    public function hallOfFame(): array
    {
        // Soukromí: klub se skrytým profilem je v síni slávy anonymní (bez jména, loga a odkazu)
        $club = static fn (array $r): array => $r['profile_visibility'] === 'NOBODY'
            ? ['club_id' => null, 'name' => 'Soukromý klub', 'emblem' => (string) $r['emblem_code'], 'primary_color' => (string) $r['primary_color'],
                'secondary_color' => (string) $r['secondary_color'], 'country' => null, 'manager_level' => (int) $r['manager_level'], 'logo' => null]
            : ['club_id' => (int) $r['club_id'], 'name' => (string) $r['club_name'], 'emblem' => (string) $r['emblem_code'], 'primary_color' => (string) $r['primary_color'],
                'secondary_color' => (string) $r['secondary_color'], 'country' => $r['country_code'], 'manager_level' => (int) $r['manager_level'],
                'logo' => \App\Fantasy\Club\ClubLogos::url(['id' => (int) $r['club_id']] + $r)];
        $cols = 'c.id club_id, c.name club_name, c.emblem_code, c.primary_color, c.secondary_color, c.country_code, c.manager_level, c.logo_path, c.status, c.profile_visibility';
        $champions = [];
        foreach ($this->db->fetchAll(
            "SELECT s.id season_id, s.name season_name, t.trophy_code, t.awarded_at, $cols FROM fantasy_trophies t JOIN fantasy_seasons s ON s.id = t.season_id JOIN fantasy_clubs c ON c.id = t.club_id
             WHERE t.trophy_code IN ('SEASON_CHAMPION', 'FINANCIAL_MASTER') AND c.status = 'ACTIVE' ORDER BY s.id DESC, t.trophy_code DESC"
        ) as $r) {
            $champions[(int) $r['season_id']]['season'] = (string) $r['season_name'];
            $champions[(int) $r['season_id']][$r['trophy_code'] === 'SEASON_CHAMPION' ? 'champions' : 'financial_masters'][] = $club($r);
        }
        $records = [];
        $best = $this->db->fetch(
            "SELECT p.total_points, g.name gw_name, s.name season_name, $cols FROM fantasy_club_gameweek_points p JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id AND l.is_valid = 1
             JOIN fantasy_gameweeks g ON g.id = p.gameweek_id AND g.competition = 'MAIN' AND g.status = 'COMPLETED' JOIN fantasy_seasons s ON s.id = g.season_id
             JOIN fantasy_club_seasons cs ON cs.id = p.club_season_id JOIN fantasy_clubs c ON c.id = cs.club_id AND c.status = 'ACTIVE'
             WHERE p.status = 'FINAL' ORDER BY p.total_points DESC, p.id LIMIT 1"
        );
        if ($best !== null) {
            $records[] = ['code' => 'BEST_GAMEWEEK', 'name' => 'Nejlepší kolo', 'value' => (float) $best['total_points'], 'detail' => $best['gw_name'] . ' · ' . $best['season_name'], 'club' => $club($best)];
        }
        $most = $this->db->fetch("SELECT COUNT(*) n, $cols FROM fantasy_trophies t JOIN fantasy_clubs c ON c.id = t.club_id AND c.status = 'ACTIVE' GROUP BY c.id ORDER BY n DESC, c.id LIMIT 1");
        if ($most !== null) {
            $records[] = ['code' => 'MOST_TROPHIES', 'name' => 'Nejvíc trofejí', 'value' => (float) $most['n'], 'detail' => 'trofejí celkem', 'club' => $club($most)];
        }
        $xp = $this->db->fetch("SELECT c.manager_xp n, $cols FROM fantasy_clubs c WHERE c.status = 'ACTIVE' AND c.manager_xp > 0 ORDER BY c.manager_xp DESC, c.id LIMIT 1");
        if ($xp !== null) {
            $records[] = ['code' => 'TOP_XP', 'name' => 'Nejzkušenější manažer', 'value' => (float) $xp['n'], 'detail' => 'XP', 'club' => $club($xp)];
        }

        return ['seasons' => array_values($champions), 'records' => $records];
    }
}
