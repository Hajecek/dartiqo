<?php

declare(strict_types=1);

namespace App\Fantasy\Special;

use App\Core\Database;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;

/**
 * Samostatná Premier League Fantasy (fáze 9): kola s competition = SPECIAL a special_code = PREMIER_LEAGUE
 * (jeden ligový večer Premier League Darts). Manažer vybere 3 hráče z potvrzené listiny večera a kapitána (×2).
 * Bez rozpočtu, přestupů, rotace a odměn – nic se nepřenáší do hlavní ekonomiky ani žebříčku.
 * Body = normalizované body hráčů z ověřených zápasů večera (stejný bodovací profil jako hlavní hra).
 * Kola zakládá admin jen z ověřeného kalendáře; nic se nedomýšlí.
 */
final class PremierLeagueFantasy
{
    public const CODE = 'PREMIER_LEAGUE';
    public const PICKS = 3;
    public const CAPTAIN_FACTOR = 2.0;
    /** Kola samostatných soutěží mají vlastní řadu pořadí (nemíchají se do okna rotace hlavní hry). */
    public const SEQUENCE_BASE = 1000;

    public function __construct(private readonly Database $db)
    {
    }

    /** Připravenost: ověřený termín (řeší publish) a ověřená listina aspoň 4 hráčů. @return array{ready: bool, reasons: list<string>} */
    public function readiness(int $gwId): array
    {
        $n = (int) $this->db->fetch(
            "SELECT COUNT(DISTINCT e.player_id) c FROM pro_tournament_entries e JOIN fantasy_gameweek_tournaments gt ON gt.tournament_id = e.tournament_id
             WHERE gt.gameweek_id = ? AND e.status = 'CONFIRMED' AND e.verification_status = 'VERIFIED'", [$gwId]
        )['c'];

        return $n >= 4 ? ['ready' => true, 'reasons' => []] : ['ready' => false, 'reasons' => ['Ověřená listina večera má ' . $n . ' hráčů (potřeba aspoň 4).']];
    }

    /** Aktuální a nadcházející kola + moje přihláška. @return array<string, mixed> */
    public function overview(int $seasonId, ?int $clubId): array
    {
        $gws = $this->db->fetchAll(
            "SELECT * FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'SPECIAL' AND special_code = ? AND status NOT IN ('DRAFT', 'CANCELLED') ORDER BY sequence DESC LIMIT 30",
            [$seasonId, self::CODE]
        );
        $out = [];
        foreach ($gws as $g) {
            $out[] = $this->gameweekView($g, $clubId);
        }

        return ['code' => self::CODE, 'name' => 'Premier League Fantasy', 'rules' => ['picks' => self::PICKS, 'captain_factor' => self::CAPTAIN_FACTOR],
            'gameweeks' => $out, 'standings' => $this->standings($seasonId, $clubId)];
    }

    /** @return array<string, mixed> */
    public function gameweekView(array $g, ?int $clubId): array
    {
        $gid = (int) $g['id'];
        $players = $this->db->fetchAll(
            "SELECT gp.player_id, gp.category_code, gp.entry_status, p.display_name, p.country_code, pg.normalized_points
             FROM fantasy_gameweek_players gp JOIN pro_players p ON p.id = gp.player_id
             LEFT JOIN fantasy_player_gameweek_points pg ON pg.gameweek_id = gp.gameweek_id AND pg.player_id = gp.player_id
             WHERE gp.gameweek_id = ? AND gp.entry_status = 'CONFIRMED' ORDER BY p.display_name", [$gid]
        );
        $entry = $clubId === null ? null : $this->db->fetch('SELECT * FROM fantasy_special_entries WHERE gameweek_id = ? AND club_id = ?', [$gid, $clubId]);

        return [
            'id' => $gid, 'name' => (string) $g['name'], 'status' => (string) $g['status'], 'deadline_at' => $g['deadline_at'], 'starts_at' => $g['starts_at'],
            'editable' => $g['status'] === 'OPEN' && $g['deadline_at'] !== null && (string) $g['deadline_at'] > Clock::nowSql(),
            'players' => array_map(static fn (array $p): array => ['id' => (int) $p['player_id'], 'name' => (string) $p['display_name'], 'country' => $p['country_code'],
                'category' => (string) $p['category_code'], 'points' => $p['normalized_points'] === null ? null : (float) $p['normalized_points']], $players),
            'entry' => $entry === null ? null : [
                'picks' => array_map('intval', (array) json_decode((string) $entry['picks_json'], true)), 'captain' => (int) $entry['captain_player_id'],
                'points' => $entry['points'] === null ? null : (float) $entry['points'], 'rank' => $entry['gameweek_rank'] === null ? null : (int) $entry['gameweek_rank'],
                'status' => (string) $entry['status'], 'breakdown' => json_decode((string) $entry['breakdown_json'], true),
            ],
            'entries' => (int) $this->db->fetch("SELECT COUNT(*) c FROM fantasy_special_entries WHERE gameweek_id = ? AND status <> 'VOID'", [$gid])['c'],
        ];
    }

    /**
     * Uložení výběru (před uzávěrkou; server ověří listinu a kapitána). Opakované uložení výběr přepíše.
     *
     * @param array<string, mixed> $club řádek fantasy_clubs
     * @param array{picks?: mixed, captain?: mixed} $input
     * @return array<string, mixed>
     */
    public function enter(array $club, int $gwId, array $input): array
    {
        $picks = array_values(array_unique(array_map('intval', is_array($input['picks'] ?? null) ? $input['picks'] : [])));
        $captain = (int) ($input['captain'] ?? 0);
        if (count($picks) !== self::PICKS) {
            throw FantasyException::invalid('INVALID_PICKS', 'Vyber přesně ' . self::PICKS . ' různé hráče.');
        }
        if (!in_array($captain, $picks, true)) {
            throw FantasyException::invalid('CAPTAIN_NOT_PICKED', 'Kapitán musí být jeden z vybraných hráčů.');
        }

        return $this->db->transaction(function () use ($club, $gwId, $picks, $captain): array {
            $gw = $this->db->fetch("SELECT * FROM fantasy_gameweeks WHERE id = ? AND competition = 'SPECIAL' AND special_code = ? FOR UPDATE", [$gwId, self::CODE])
                ?? throw FantasyException::notFound('Kolo Premier League Fantasy neexistuje.');
            if ($gw['status'] !== 'OPEN' || $gw['deadline_at'] === null || (string) $gw['deadline_at'] <= Clock::nowSql()) {
                throw FantasyException::conflict('DEADLINE_PASSED', 'Výběr na tento večer už nejde měnit.');
            }
            $cs = $this->db->fetch("SELECT id FROM fantasy_club_seasons WHERE club_id = ? AND season_id = ? AND status = 'ACTIVE'", [(int) $club['id'], (int) $gw['season_id']]);
            if ($cs === null) {
                throw FantasyException::conflict('CLUB_INACTIVE', 'Klub v této sezóně nehraje.');
            }
            $in = implode(',', array_fill(0, count($picks), '?'));
            $ok = (int) $this->db->fetch("SELECT COUNT(*) c FROM fantasy_gameweek_players WHERE gameweek_id = ? AND entry_status = 'CONFIRMED' AND player_id IN ($in)", [$gwId, ...$picks])['c'];
            if ($ok !== count($picks)) {
                throw FantasyException::invalid('PLAYER_NOT_AVAILABLE', 'Vybírat jde jen hráče z potvrzené listiny večera.');
            }
            $this->db->query(
                "INSERT INTO fantasy_special_entries (gameweek_id, club_id, user_id, picks_json, captain_player_id, status) VALUES (?, ?, ?, ?, ?, 'ACTIVE')
                 ON DUPLICATE KEY UPDATE picks_json = VALUES(picks_json), captain_player_id = VALUES(captain_player_id), status = 'ACTIVE'",
                [$gwId, (int) $club['id'], (int) $club['user_id'], Text::json($picks), $captain]
            );

            return $this->gameweekView($gw, (int) $club['id']);
        });
    }

    /** Uzávěrka: výběry se zamknou (po ní je server odmítne). */
    public function lock(int $gwId): int
    {
        return $this->db->query("UPDATE fantasy_special_entries SET status = 'LOCKED' WHERE gameweek_id = ? AND status = 'ACTIVE'", [$gwId])->rowCount();
    }

    /** Body výběrů z bodů hráčů večera; pořadí jen z finálních dat. @return array{entries: int, final: bool} */
    public function score(int $gwId, bool $final): array
    {
        $gw = $this->db->fetch('SELECT tournament_multiplier FROM fantasy_gameweeks WHERE id = ?', [$gwId]);
        $T = (float) ($gw['tournament_multiplier'] ?? 1);
        $pts = array_map('floatval', array_column($this->db->fetchAll('SELECT player_id, normalized_points FROM fantasy_player_gameweek_points WHERE gameweek_id = ?', [$gwId]), 'normalized_points', 'player_id'));
        $entries = $this->db->fetchAll("SELECT * FROM fantasy_special_entries WHERE gameweek_id = ? AND status IN ('LOCKED', 'SCORED')", [$gwId]);
        foreach ($entries as $e) {
            $breakdown = [];
            $sum = 0.0;
            foreach ((array) json_decode((string) $e['picks_json'], true) as $pid) {
                $pid = (int) $pid;
                $factor = $pid === (int) $e['captain_player_id'] ? self::CAPTAIN_FACTOR : 1.0;
                $p = round(($pts[$pid] ?? 0.0) * $factor * $T, 2);
                $breakdown[] = ['player_id' => $pid, 'base' => $pts[$pid] ?? 0.0, 'captain' => $factor > 1, 'points' => $p];
                $sum += $p;
            }
            $this->db->query('UPDATE fantasy_special_entries SET points = ?, breakdown_json = ?, status = ? WHERE id = ?',
                [round($sum, 2), Text::json(['players' => $breakdown, 'tournament_multiplier' => $T]), $final ? 'SCORED' : 'LOCKED', (int) $e['id']]);
        }
        // Pořadí (sdílené při shodě)
        $rank = 0;
        $prev = null;
        foreach ($this->db->fetchAll("SELECT id, points FROM fantasy_special_entries WHERE gameweek_id = ? AND status IN ('LOCKED', 'SCORED') ORDER BY points DESC, id", [$gwId]) as $i => $r) {
            if ($r['points'] !== $prev) {
                $rank = $i + 1;
                $prev = $r['points'];
            }
            $this->db->query('UPDATE fantasy_special_entries SET gameweek_rank = ? WHERE id = ?', [$rank, (int) $r['id']]);
        }

        return ['entries' => count($entries), 'final' => $final];
    }

    /** Zrušené kolo: výběry propadnou. */
    public function void(int $gwId): void
    {
        $this->db->query("UPDATE fantasy_special_entries SET status = 'VOID', gameweek_rank = NULL WHERE gameweek_id = ?", [$gwId]);
    }

    /** Sezónní tabulka Premier League Fantasy (jen finální večery). @return list<array<string, mixed>> */
    public function standings(int $seasonId, ?int $myClubId = null, int $limit = 50): array
    {
        $rows = $this->db->fetchAll(
            "SELECT e.club_id, SUM(e.points) pts, COUNT(*) nights, SUM(e.gameweek_rank = 1) wins, c.name, c.emblem_code, c.primary_color, c.secondary_color, c.logo_path, c.profile_visibility
             FROM fantasy_special_entries e JOIN fantasy_gameweeks g ON g.id = e.gameweek_id AND g.season_id = ? AND g.special_code = ? AND g.status = 'COMPLETED'
             JOIN fantasy_clubs c ON c.id = e.club_id AND c.status = 'ACTIVE'
             WHERE e.status = 'SCORED' GROUP BY e.club_id ORDER BY pts DESC, wins DESC, e.club_id LIMIT " . max(1, min(200, $limit)), [$seasonId, self::CODE]
        );
        $out = [];
        foreach ($rows as $i => $r) {
            $out[] = ['rank' => $i + 1, 'points' => round((float) $r['pts'], 2), 'nights' => (int) $r['nights'], 'wins' => (int) $r['wins'], 'is_me' => (int) $r['club_id'] === $myClubId,
                'club' => ['id' => (int) $r['club_id'], 'name' => (string) $r['name'], 'emblem' => (string) $r['emblem_code'], 'primary_color' => (string) $r['primary_color'],
                    'secondary_color' => (string) $r['secondary_color'], 'logo' => \App\Fantasy\Club\ClubLogos::url(['id' => (int) $r['club_id']] + $r)]];
        }

        return $out;
    }
}
