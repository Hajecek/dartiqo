<?php

declare(strict_types=1);

namespace App\Fantasy\Community;

use App\Core\Database;
use App\Fantasy\Progression\TrophyEngine;

/**
 * Fantasy Divisions (fáze 9): pyramida skupin po max. 20 klubech. Úroveň 1 má 1 skupinu, úroveň 2 tři, úroveň 3 devět…
 * Pořadí ve skupině = body sezóny (stejné jako hlavní žebříček). Na konci sezóny vítěz skupiny postupuje a poslední 3 sestupují
 * – projeví se při zařazení do další sezóny. Nové kluby začínají v nejnižší úrovni s volným místem (první sezóna:
 * pyramida se plní podle pořadí vstupu). Divize nic nepřidávají do rozpočtu – jen soutěž a trofej za postup.
 */
final class Divisions
{
    public const GROUP_SIZE = 20;
    /** Úroveň t má 3^(t−1) skupin: každá skupina pošle dolů 3 kluby, takže z každé skupiny o úroveň níž postupuje 1. */
    public const PROMOTE = 1;
    public const RELEGATE = 3;
    public const GROUPS_PER_TIER = 3;

    public function __construct(private readonly Database $db)
    {
    }

    /** Zařadí kluby sezóny, které ještě v divizi nejsou (idempotentní; volá se při otevření kola). @return int nově zařazených */
    public function assign(int $seasonId): int
    {
        $unassigned = $this->db->fetchAll(
            "SELECT cs.club_id FROM fantasy_club_seasons cs JOIN fantasy_clubs c ON c.id = cs.club_id AND c.status = 'ACTIVE'
             LEFT JOIN fantasy_division_members dm ON dm.season_id = cs.season_id AND dm.club_id = cs.club_id
             WHERE cs.season_id = ? AND cs.status = 'ACTIVE' AND dm.id IS NULL ORDER BY cs.joined_at, cs.id", [$seasonId]
        );
        if ($unassigned === []) {
            return 0;
        }
        $prev = $this->db->fetch("SELECT id FROM fantasy_seasons WHERE id < ? ORDER BY id DESC LIMIT 1", [$seasonId]);
        // Cílová úroveň z minulé sezóny (postup −1, sestup +1); ostatní v pořadí vstupu
        $wanted = [];
        foreach ($unassigned as $u) {
            $clubId = (int) $u['club_id'];
            $last = $prev === null ? null : $this->db->fetch(
                'SELECT d.tier, dm.movement FROM fantasy_division_members dm JOIN fantasy_divisions d ON d.id = dm.division_id WHERE dm.season_id = ? AND dm.club_id = ?', [(int) $prev['id'], $clubId]
            );
            $wanted[$clubId] = $last === null ? null : max(1, (int) $last['tier'] + match ($last['movement']) { 'PROMOTED' => -1, 'RELEGATED' => 1, default => 0 });
        }
        // Nejdřív kluby s historií (podle úrovně), pak nové
        uksort($wanted, static fn (int $a, int $b): int => [$wanted[$a] === null ? 1 : 0, $wanted[$a] ?? 0] <=> [$wanted[$b] === null ? 1 : 0, $wanted[$b] ?? 0]);
        $n = 0;
        foreach ($wanted as $clubId => $tier) {
            $division = $this->freeGroup($seasonId, $tier ?? 1);
            $n += $this->db->query('INSERT IGNORE INTO fantasy_division_members (division_id, season_id, club_id) VALUES (?, ?, ?)', [$division, $seasonId, $clubId])->rowCount();
        }

        return $n;
    }

    /** Skupina s volným místem na úrovni ≥ $tier (plná úroveň → nižší); chybějící skupiny se založí. */
    private function freeGroup(int $seasonId, int $tier): int
    {
        for ($t = max(1, $tier); ; $t++) {
            $groups = self::GROUPS_PER_TIER ** ($t - 1);
            for ($g = 1; $g <= $groups; $g++) {
                $d = $this->db->fetch('SELECT id FROM fantasy_divisions WHERE season_id = ? AND tier = ? AND group_no = ?', [$seasonId, $t, $g]);
                $id = $d === null
                    ? $this->db->insert('fantasy_divisions', ['season_id' => $seasonId, 'tier' => $t, 'group_no' => $g, 'name' => self::name($t, $g, $groups)])
                    : (int) $d['id'];
                if ((int) $this->db->fetch('SELECT COUNT(*) c FROM fantasy_division_members WHERE division_id = ?', [$id])['c'] < self::GROUP_SIZE) {
                    return $id;
                }
            }
        }
    }

    public static function name(int $tier, int $group, int $groups): string
    {
        $base = match ($tier) { 1 => 'Premier Division', 2 => 'Championship', 3 => 'League One', 4 => 'League Two', default => 'Division ' . $tier };

        return $groups > 1 ? $base . ' ' . chr(64 + min(26, $group)) . ($group > 26 ? (string) $group : '') : $base;
    }

    /** Tabulka skupiny: body sezóny, zóna postupu/sestupu. @return array<string, mixed>|null */
    public function forClub(int $seasonId, int $clubId): ?array
    {
        $m = $this->db->fetch('SELECT division_id FROM fantasy_division_members WHERE season_id = ? AND club_id = ?', [$seasonId, $clubId]);

        return $m === null ? null : $this->table((int) $m['division_id'], $clubId);
    }

    /** @return array<string, mixed> */
    public function table(int $divisionId, int $myClubId = 0): array
    {
        $d = $this->db->fetch('SELECT * FROM fantasy_divisions WHERE id = ?', [$divisionId]) ?? throw \App\Fantasy\Support\FantasyException::notFound('Divize neexistuje.');
        $rows = $this->db->fetchAll(
            "SELECT dm.club_id, dm.final_position, dm.movement, c.name, c.emblem_code, c.primary_color, c.secondary_color, c.logo_path, c.profile_visibility, c.manager_level,
                    COALESCE(lb.points, 0) points, lb.gameweeks_played
             FROM fantasy_division_members dm JOIN fantasy_clubs c ON c.id = dm.club_id
             LEFT JOIN fantasy_club_seasons cs ON cs.club_id = dm.club_id AND cs.season_id = dm.season_id
             LEFT JOIN fantasy_leaderboards lb ON lb.club_season_id = cs.id AND lb.season_id = dm.season_id AND lb.scope = 'SEASON' AND lb.scope_key = ''
             WHERE dm.division_id = ? ORDER BY points DESC, dm.club_id", [$divisionId]
        );
        $n = count($rows);
        $lowest = (int) $this->db->fetch('SELECT MAX(tier) t FROM fantasy_divisions WHERE season_id = ?', [(int) $d['season_id']])['t'];
        $out = [];
        foreach ($rows as $i => $r) {
            $pos = $i + 1;
            $out[] = [
                'position' => $pos, 'points' => (float) $r['points'], 'gameweeks_played' => (int) ($r['gameweeks_played'] ?? 0),
                'zone' => (int) $d['tier'] > 1 && $pos <= self::PROMOTE ? 'PROMOTION' : ((int) $d['tier'] < $lowest && $n > self::RELEGATE * 2 && $pos > $n - self::RELEGATE ? 'RELEGATION' : null),
                'movement' => $r['movement'], 'is_me' => (int) $r['club_id'] === $myClubId,
                'club' => ['id' => (int) $r['club_id'], 'name' => (string) $r['name'], 'emblem' => (string) $r['emblem_code'], 'primary_color' => (string) $r['primary_color'],
                    'secondary_color' => (string) $r['secondary_color'], 'manager_level' => (int) $r['manager_level'], 'logo' => \App\Fantasy\Club\ClubLogos::url(['id' => (int) $r['club_id']] + $r)],
            ];
        }

        return ['id' => (int) $d['id'], 'name' => (string) $d['name'], 'tier' => (int) $d['tier'], 'group' => (int) $d['group_no'], 'size' => self::GROUP_SIZE,
            'promotion_places' => (int) $d['tier'] > 1 ? self::PROMOTE : 0, 'relegation_places' => (int) $d['tier'] < $lowest ? self::RELEGATE : 0, 'standings' => $out];
    }

    /** Konec sezóny: konečné pořadí, postup/sestup a trofej za postup. @return array{promoted: int, relegated: int} */
    public function finish(int $seasonId, TrophyEngine $trophies): array
    {
        $promoted = $relegated = 0;
        $up = [];
        foreach ($this->db->fetchAll('SELECT id, tier FROM fantasy_divisions WHERE season_id = ?', [$seasonId]) as $d) {
            $t = $this->table((int) $d['id']);
            foreach ($t['standings'] as $r) {
                $move = $r['zone'] === 'PROMOTION' ? 'PROMOTED' : ($r['zone'] === 'RELEGATION' ? 'RELEGATED' : 'STAYED');
                $promoted += $move === 'PROMOTED' ? 1 : 0;
                $relegated += $move === 'RELEGATED' ? 1 : 0;
                if ($move === 'PROMOTED') {
                    $up[] = (int) $r['club']['id'];
                }
                $this->db->query('UPDATE fantasy_division_members SET final_position = ?, movement = ? WHERE season_id = ? AND club_id = ?', [$r['position'], $move, $seasonId, (int) $r['club']['id']]);
            }
        }
        $trophies->reconcile($seasonId, 'DIVISION_PROMOTED', 'division', $up, 'Postup do vyšší divize');

        return ['promoted' => $promoted, 'relegated' => $relegated];
    }
}
