<?php

declare(strict_types=1);

namespace App\Fantasy\Community;

use App\Core\Database;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;

/**
 * Obsah sdílených fantasy karet pro Dartiqo Social (sestava, výsledek kola, liga, trofej).
 * Vše skládá server z fantasy dat; klient pošle jen druh a id. Sdílí se jen vlastní data a jen na výslovný
 * pokyn uživatele (vytvořením příspěvku) – nic se nesdílí automaticky. Karta je snímek v čase sdílení.
 */
final class ShareCards
{
    public const KINDS = ['LINEUP', 'GAMEWEEK_RESULT', 'LEAGUE', 'TROPHY'];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array{kind?: mixed, gameweek_id?: mixed, league_id?: mixed, trophy_id?: mixed, include_code?: mixed} $ref
     * @return array<string, mixed>
     */
    public function snapshot(int $userId, array $ref): array
    {
        $kind = strtoupper((string) ($ref['kind'] ?? ''));
        if (!in_array($kind, self::KINDS, true)) {
            throw FantasyException::invalid('INVALID_SHARE', 'Neznámý druh fantasy karty.');
        }
        $club = $this->db->fetch("SELECT * FROM fantasy_clubs WHERE user_id = ? AND status = 'ACTIVE'", [$userId]) ?? throw FantasyException::notFound('Fantasy klub zatím nemáš.');
        $card = ['v' => 1, 'kind' => $kind, 'club' => self::club($club)];

        return $card + match ($kind) {
            'LINEUP' => $this->lineup($club, (int) ($ref['gameweek_id'] ?? 0)),
            'GAMEWEEK_RESULT' => $this->result($club, (int) ($ref['gameweek_id'] ?? 0)),
            'LEAGUE' => $this->league($club, (int) ($ref['league_id'] ?? 0), filter_var($ref['include_code'] ?? false, FILTER_VALIDATE_BOOL)),
            'TROPHY' => $this->trophy($club, (int) ($ref['trophy_id'] ?? 0)),
        };
    }

    /** Sestava: uzamčená pro dané kolo, jinak aktuální (rozpracovaná) sestava klubu. */
    private function lineup(array $club, int $gameweekId): array
    {
        if ($gameweekId > 0) {
            $gw = $this->gameweek($gameweekId);
            $l = self::lineupOf($this->db, (int) $club['id'], $gameweekId);
            if ($l['players'] === []) {
                throw FantasyException::notFound('Pro toto kolo nemáš uzamčenou sestavu.');
            }

            return ['gameweek' => $gw, 'locked' => true] + $l;
        }
        $players = $this->db->fetchAll(
            "SELECT sp.player_id, sp.slot_code, p.display_name, p.country_code, (s.captain_player_id = sp.player_id) is_captain, (s.vice_captain_player_id = sp.player_id) is_vice_captain, sp.role_code
             FROM fantasy_club_seasons cs JOIN fantasy_seasons se ON se.id = cs.season_id AND se.status IN ('UPCOMING', 'ACTIVE')
             JOIN fantasy_squads s ON s.club_season_id = cs.id JOIN fantasy_squad_players sp ON sp.squad_id = s.id JOIN pro_players p ON p.id = sp.player_id
             WHERE cs.club_id = ? ORDER BY FIELD(sp.slot_code, 'SUPERSTAR', 'ELITE', 'CHALLENGER', 'CONTENDER', 'UNDERDOG')", [(int) $club['id']]
        );
        if ($players === []) {
            throw FantasyException::notFound('Sestava je prázdná.');
        }

        return ['gameweek' => null, 'locked' => false, 'players' => array_map(static fn (array $p): array => [
            'name' => (string) $p['display_name'], 'country' => $p['country_code'], 'category' => (string) $p['slot_code'], 'role' => $p['role_code'],
            'captain' => (bool) $p['is_captain'], 'vice_captain' => (bool) $p['is_vice_captain'], 'points' => null,
        ], $players), 'total_points' => null, 'final' => false];
    }

    private function result(array $club, int $gameweekId): array
    {
        $gw = $this->gameweek($gameweekId);
        $p = $this->db->fetch(
            'SELECT p.*, (SELECT COUNT(*) FROM fantasy_club_gameweek_points x WHERE x.gameweek_id = p.gameweek_id) participants, r.granted_amount
             FROM fantasy_club_gameweek_points p JOIN fantasy_club_seasons cs ON cs.id = p.club_season_id
             LEFT JOIN fantasy_budget_rewards r ON r.club_season_id = p.club_season_id AND r.gameweek_id = p.gameweek_id AND r.status = \'GRANTED\'
             WHERE p.gameweek_id = ? AND cs.club_id = ?', [$gameweekId, (int) $club['id']]
        ) ?? throw FantasyException::notFound('Za toto kolo ještě nemáš body.');
        $l = self::lineupOf($this->db, (int) $club['id'], $gameweekId);
        $best = null;
        foreach ($l['players'] as $pl) {
            if ($pl['points'] !== null && ($best === null || $pl['points'] > $best['points'])) {
                $best = $pl;
            }
        }

        return ['gameweek' => $gw, 'points' => (float) $p['total_points'], 'final' => $p['status'] === 'FINAL',
            'rank' => $p['gameweek_rank'] === null ? null : (int) $p['gameweek_rank'], 'participants' => (int) $p['participants'],
            'reward' => $p['granted_amount'] === null ? null : Money::payload((int) $p['granted_amount']),
            'best_player' => $best === null ? null : ['name' => $best['name'], 'category' => $best['category'], 'points' => $best['points'], 'captain' => $best['captain']],
            'players' => $l['players']];
    }

    private function league(array $club, int $leagueId, bool $includeCode): array
    {
        $lg = $this->db->fetch(
            "SELECT lg.*, m.role FROM fantasy_leagues lg JOIN fantasy_league_members m ON m.league_id = lg.id AND m.club_id = ? AND m.status = 'ACTIVE' WHERE lg.id = ? AND lg.status = 'ACTIVE'",
            [(int) $club['id'], $leagueId]
        ) ?? throw FantasyException::notFound('V této lize nejsi.');
        $top = $this->db->fetchAll(
            "SELECT lb.leaderboard_rank, lb.points, c.id, c.name, c.emblem_code, c.primary_color FROM fantasy_leaderboards lb
             JOIN fantasy_club_seasons cs ON cs.id = lb.club_season_id JOIN fantasy_clubs c ON c.id = cs.club_id
             WHERE lb.season_id = ? AND lb.scope = 'LEAGUE' AND lb.scope_key = ? ORDER BY lb.leaderboard_rank, lb.id LIMIT 5", [(int) $lg['season_id'], (string) $leagueId]
        );
        $members = (int) $this->db->fetch("SELECT COUNT(*) c FROM fantasy_league_members WHERE league_id = ? AND status = 'ACTIVE'", [$leagueId])['c'];
        $mine = null;
        foreach ($top as $t) {
            if ((int) $t['id'] === (int) $club['id']) {
                $mine = (int) $t['leaderboard_rank'];
            }
        }
        $mine ??= ($r = $this->db->fetch("SELECT lb.leaderboard_rank FROM fantasy_leaderboards lb JOIN fantasy_club_seasons cs ON cs.id = lb.club_season_id WHERE lb.season_id = ? AND lb.scope = 'LEAGUE' AND lb.scope_key = ? AND cs.club_id = ?",
            [(int) $lg['season_id'], (string) $leagueId, (int) $club['id']])) === null ? null : (int) $r['leaderboard_rank'];
        // Kód jen když o to uživatel požádá a smí ho sdílet (veřejná liga, nebo správce soukromé)
        $codeAllowed = $lg['visibility'] === 'PUBLIC' || in_array($lg['role'], ['OWNER', 'ADMIN'], true);

        return ['league' => LeagueService::summary($lg + ['members' => $members]), 'my_rank' => $mine,
            'top' => array_map(static fn (array $t): array => ['rank' => (int) $t['leaderboard_rank'], 'points' => (float) $t['points'],
                'club' => ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'emblem' => (string) $t['emblem_code'], 'primary_color' => (string) $t['primary_color']]], $top),
            'invite_code' => $includeCode && $codeAllowed ? (string) $lg['invite_code'] : null];
    }

    private function trophy(array $club, int $trophyId): array
    {
        $t = $this->db->fetch('SELECT * FROM fantasy_trophies WHERE id = ? AND club_id = ?', [$trophyId, (int) $club['id']]) ?? throw FantasyException::notFound('Trofej neexistuje.');

        return ['trophy' => ['id' => (int) $t['id'], 'code' => (string) $t['trophy_code'], 'title' => (string) $t['title'], 'awarded_at' => (string) $t['awarded_at']]];
    }

    /**
     * Uzamčená sestava klubu v kole s body hráčů (pokud už jsou).
     *
     * @return array{players: list<array<string, mixed>>, total_points: ?float, final: bool, chip: ?string}
     */
    public static function lineupOf(Database $db, int $clubId, int $gameweekId): array
    {
        $l = $db->fetch(
            "SELECT l.*, p.total_points, p.status points_status FROM fantasy_gameweek_lineups l JOIN fantasy_club_seasons cs ON cs.id = l.club_season_id
             LEFT JOIN fantasy_club_gameweek_points p ON p.lineup_id = l.id
             WHERE cs.club_id = ? AND l.gameweek_id = ? AND l.status <> 'VOID'", [$clubId, $gameweekId]
        );
        if ($l === null) {
            return ['players' => [], 'total_points' => null, 'final' => false, 'chip' => null];
        }
        $players = $db->fetchAll(
            "SELECT lp.*, p.display_name, p.country_code FROM fantasy_gameweek_lineup_players lp JOIN pro_players p ON p.id = lp.player_id
             WHERE lp.lineup_id = ? ORDER BY FIELD(lp.slot_code, 'CAPTAIN', 'POWER', 'FINISHER', 'SNIPER', 'WARRIOR', 'SUPERSTAR', 'ELITE', 'CHALLENGER', 'CONTENDER', 'UNDERDOG'), lp.id", [(int) $l['id']]
        );

        return ['players' => array_map(static fn (array $p): array => [
            'name' => (string) $p['display_name'], 'country' => $p['country_code'], 'category' => (string) $p['slot_code'], 'role' => $p['role_code'],
            'captain' => (int) $l['effective_captain_player_id'] === (int) $p['player_id'] || (bool) $p['is_captain'], 'vice_captain' => (bool) $p['is_vice_captain'],
            'points' => ($p['points'] ?? null) === null ? null : (float) $p['points'],
        ], $players), 'total_points' => $l['total_points'] === null ? null : (float) $l['total_points'], 'final' => $l['points_status'] === 'FINAL', 'chip' => $l['chip_code']];
    }

    /** @return array<string, mixed> */
    private function gameweek(int $id): array
    {
        $g = $this->db->fetch('SELECT id, sequence, name, status FROM fantasy_gameweeks WHERE id = ?', [$id]) ?? throw FantasyException::notFound('Kolo neexistuje.');

        return ['id' => (int) $g['id'], 'sequence' => (int) $g['sequence'], 'name' => (string) $g['name'], 'status' => (string) $g['status']];
    }

    /** @param array<string, mixed> $c */
    public static function club(array $c): array
    {
        return ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'emblem' => (string) $c['emblem_code'], 'primary_color' => (string) $c['primary_color'],
            'secondary_color' => (string) $c['secondary_color'], 'manager_level' => (int) $c['manager_level'], 'logo' => \App\Fantasy\Club\ClubLogos::url($c)];
    }
}
