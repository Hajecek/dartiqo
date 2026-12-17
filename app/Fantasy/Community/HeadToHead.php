<?php

declare(strict_types=1);

namespace App\Fantasy\Community;

use App\Core\Database;

/**
 * Head-to-Head ligy (fáze 9): každé kolo hraje klub proti jednomu soupeři z ligy, kdo má víc bodů kola, vyhrává
 * (výhra 3, remíza 1, prohra 0). Rozpis vzniká při uzávěrce kola z členů v tu chvíli (kruhový systém, každý s každým),
 * takže po uzávěrce nejde soupeře měnit. Výsledky se počítají z finálních bodů kola – oprava výsledku se promítne sama.
 * Lichý počet členů: jeden klub má v kole volno (bez zápasu).
 */
final class HeadToHead
{
    public const MAX_MEMBERS = 20;
    public const WIN = 3;
    public const DRAW = 1;

    public function __construct(private readonly Database $db)
    {
    }

    /** Rozpis všech H2H lig pro kolo (idempotentní). @return int počet nových zápasů */
    public function scheduleGameweek(array $gw): int
    {
        if (($gw['competition'] ?? 'MAIN') !== 'MAIN') {
            return 0;
        }
        $seasonId = (int) $gw['season_id'];
        $n = 0;
        foreach ($this->db->fetchAll(
            "SELECT * FROM fantasy_leagues WHERE season_id = ? AND type = 'HEAD_TO_HEAD' AND status = 'ACTIVE' AND start_gameweek_sequence <= ?", [$seasonId, (int) $gw['sequence']]
        ) as $league) {
            if ($this->db->fetch('SELECT 1 FROM fantasy_head_to_head WHERE league_id = ? AND gameweek_id = ? LIMIT 1', [(int) $league['id'], (int) $gw['id']]) !== null) {
                continue;
            }
            $clubs = array_map('intval', array_column($this->db->fetchAll(
                "SELECT m.club_id FROM fantasy_league_members m JOIN fantasy_club_seasons cs ON cs.club_id = m.club_id AND cs.season_id = ? AND cs.status = 'ACTIVE'
                 WHERE m.league_id = ? AND m.status = 'ACTIVE' ORDER BY m.club_id", [$seasonId, (int) $league['id']]
            ), 'club_id'));
            if (count($clubs) < 2) {
                continue;
            }
            // Pořadí kola v lize: kolik hlavních kol (mimo zrušená) od startu ligy už bylo
            $round = (int) $this->db->fetch(
                "SELECT COUNT(*) c FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status <> 'CANCELLED' AND sequence >= ? AND sequence < ?",
                [$seasonId, (int) $league['start_gameweek_sequence'], (int) $gw['sequence']]
            )['c'];
            foreach (self::pairings($clubs, $round) as [$home, $away]) {
                $n += $this->db->query('INSERT IGNORE INTO fantasy_head_to_head (league_id, gameweek_id, home_club_id, away_club_id) VALUES (?, ?, ?, ?)',
                    [(int) $league['id'], (int) $gw['id'], $home, $away])->rowCount();
            }
        }

        return $n;
    }

    /**
     * Kruhový systém (circle method): v kole $round se každý klub potká s jiným soupeřem; po n−1 kolech se cyklus opakuje.
     *
     * @param list<int> $clubs
     * @return list<array{0: int, 1: int|null}>
     */
    public static function pairings(array $clubs, int $round): array
    {
        $list = $clubs;
        if (count($list) % 2 === 1) {
            $list[] = null;
        }
        $n = count($list);
        $fixed = array_shift($list);
        $r = $round % ($n - 1);
        $rot = array_merge(array_slice($list, $n - 1 - $r), array_slice($list, 0, $n - 1 - $r));
        $all = array_merge([$fixed], $rot);
        $out = [];
        for ($i = 0; $i < $n / 2; $i++) {
            $a = $all[$i];
            $b = $all[$n - 1 - $i];
            if ($a === null) {
                [$a, $b] = [$b, null];
            }
            // Střídání domácí/hosté podle kola
            $out[] = $b !== null && ($round + $i) % 2 === 1 ? [$b, $a] : [$a, $b];
        }

        return $out;
    }

    /**
     * Zápasy ligy s výsledky. Výsledek jen z finálních bodů uzavřeného kola; neplatná sestava = 0 bodů.
     *
     * @return list<array<string, mixed>>
     */
    public function fixtures(int $leagueId, ?int $gameweekId = null): array
    {
        $sql = "SELECT f.*, g.sequence, g.name gw_name, g.status gw_status FROM fantasy_head_to_head f JOIN fantasy_gameweeks g ON g.id = f.gameweek_id
                WHERE f.league_id = ? AND g.status <> 'CANCELLED'" . ($gameweekId === null ? '' : ' AND f.gameweek_id = ?') . ' ORDER BY g.sequence DESC, f.id';
        $rows = $this->db->fetchAll($sql, $gameweekId === null ? [$leagueId] : [$leagueId, $gameweekId]);
        if ($rows === []) {
            return [];
        }
        $points = [];
        foreach ($this->db->fetchAll(
            "SELECT p.gameweek_id, cs.club_id, IF(l.is_valid = 1, p.total_points, 0) pts, p.status FROM fantasy_club_gameweek_points p
             JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id JOIN fantasy_club_seasons cs ON cs.id = p.club_season_id
             WHERE p.gameweek_id IN (" . implode(',', array_unique(array_map(static fn (array $r): int => (int) $r['gameweek_id'], $rows))) . ')'
        ) as $p) {
            $points[(int) $p['gameweek_id']][(int) $p['club_id']] = ['points' => (float) $p['pts'], 'final' => $p['status'] === 'FINAL'];
        }
        $names = [];
        $ids = array_values(array_filter(array_unique(array_merge(array_column($rows, 'home_club_id'), array_column($rows, 'away_club_id')))));
        foreach ($ids === [] ? [] : $this->db->fetchAll('SELECT id, name, emblem_code, primary_color, secondary_color, logo_path, profile_visibility FROM fantasy_clubs WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')') as $c) {
            $names[(int) $c['id']] = ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'emblem' => (string) $c['emblem_code'], 'primary_color' => (string) $c['primary_color'],
                'secondary_color' => (string) $c['secondary_color'], 'logo' => \App\Fantasy\Club\ClubLogos::url($c)];
        }
        $out = [];
        foreach ($rows as $r) {
            $gid = (int) $r['gameweek_id'];
            $home = (int) $r['home_club_id'];
            $away = $r['away_club_id'] === null ? null : (int) $r['away_club_id'];
            $done = $r['gw_status'] === 'COMPLETED';
            $hp = $points[$gid][$home]['points'] ?? 0.0;
            $ap = $away === null ? null : ($points[$gid][$away]['points'] ?? 0.0);
            $out[] = [
                'id' => (int) $r['id'], 'gameweek_id' => $gid, 'sequence' => (int) $r['sequence'], 'gameweek_name' => (string) $r['gw_name'],
                'home' => $names[$home] ?? null, 'away' => $away === null ? null : ($names[$away] ?? null), 'bye' => $away === null,
                'home_points' => isset($points[$gid]) ? $hp : null, 'away_points' => isset($points[$gid]) ? $ap : null,
                'final' => $done,
                'result' => !$done || $away === null ? null : ($hp > $ap ? 'HOME' : ($hp < $ap ? 'AWAY' : 'DRAW')),
            ];
        }

        return $out;
    }

    /** Tabulka H2H: body (3/1/0) ↓, body kol celkem ↓, výhry ↓. @return list<array<string, mixed>> */
    public function standings(int $leagueId): array
    {
        $table = [];
        $row = static fn (?array $club): array => ['club' => $club, 'played' => 0, 'won' => 0, 'drawn' => 0, 'lost' => 0, 'points' => 0, 'score_for' => 0.0, 'score_against' => 0.0];
        foreach ($this->db->fetchAll(
            "SELECT DISTINCT c.id, c.name, c.emblem_code, c.primary_color, c.secondary_color, c.logo_path, c.profile_visibility FROM fantasy_league_members m JOIN fantasy_clubs c ON c.id = m.club_id
             WHERE m.league_id = ? AND m.status = 'ACTIVE'", [$leagueId]
        ) as $c) {
            $table[(int) $c['id']] = $row(['id' => (int) $c['id'], 'name' => (string) $c['name'], 'emblem' => (string) $c['emblem_code'], 'primary_color' => (string) $c['primary_color'],
                'secondary_color' => (string) $c['secondary_color'], 'logo' => \App\Fantasy\Club\ClubLogos::url($c)]);
        }
        foreach ($this->fixtures($leagueId) as $f) {
            if ($f['result'] === null) {
                continue;
            }
            foreach ([['home', 'away', 'HOME'], ['away', 'home', 'AWAY']] as [$me, $them, $win]) {
                $id = (int) $f[$me]['id'];
                $table[$id] ??= $row($f[$me]);
                $t = &$table[$id];
                $t['played']++;
                $t['score_for'] += (float) $f[$me . '_points'];
                $t['score_against'] += (float) $f[$them . '_points'];
                if ($f['result'] === 'DRAW') {
                    $t['drawn']++;
                    $t['points'] += self::DRAW;
                } elseif ($f['result'] === $win) {
                    $t['won']++;
                    $t['points'] += self::WIN;
                } else {
                    $t['lost']++;
                }
                unset($t);
            }
        }
        $rows = array_values($table);
        usort($rows, static fn (array $a, array $b): int => [$b['points'], $b['score_for'], $b['won'], $a['club']['id'] ?? 0] <=> [$a['points'], $a['score_for'], $a['won'], $b['club']['id'] ?? 0]);
        foreach ($rows as $i => &$r) {
            $r['rank'] = $i + 1;
            $r['score_for'] = round($r['score_for'], 2);
            $r['score_against'] = round($r['score_against'], 2);
        }

        return $rows;
    }

    /** Vítězové H2H lig sezóny (pro trofej na konci sezóny). @return array<int, list<int>> league_id => club ids */
    public function champions(int $seasonId): array
    {
        $out = [];
        foreach ($this->db->fetchAll("SELECT id FROM fantasy_leagues WHERE season_id = ? AND type = 'HEAD_TO_HEAD' AND status = 'ACTIVE'", [$seasonId]) as $l) {
            $table = array_values(array_filter($this->standings((int) $l['id']), static fn (array $r): bool => $r['played'] > 0));
            if ($table !== []) {
                $out[(int) $l['id']] = [(int) $table[0]['club']['id']];
            }
        }

        return $out;
    }
}
