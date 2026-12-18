<?php

declare(strict_types=1);

namespace App\Fantasy\Progression;

use App\Core\Database;
use App\Fantasy\Club\ManagerXp;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\Text;

/**
 * Gameweek Missions (fáze 9). Mise kola vznikají při otevření kola (pak se nemění – stejná pro všechny),
 * vyhodnocují se v kroku 9 bodování („Týmové mise“) z ověřených dat a jejich body se přičtou k sestavě.
 * XP za splněnou misi se připíše až při uzavření kola (finální data); oprava výsledku misi přepočítá.
 * Mise jen čtou snapshot sestavy – nic nekupují a nemění rozpočet.
 */
final class MissionEngine
{
    public const PER_GAMEWEEK = 3;

    /**
     * Šablony misí. criteria.type: captain_match_wins, category_points, all_played, event_count, team_points,
     * no_paid_transfers, tournament_winner. profile ADVANCED = jen kola se statistikami.
     *
     * @var array<string, array{name: string, description: string, criteria: array<string, mixed>, points: float, xp: int, profile: string}>
     */
    public const TEMPLATES = [
        'CAPTAIN_DOUBLE' => ['name' => 'Kapitánská dvojka', 'description' => 'Tvůj kapitán vyhraje v kole aspoň 2 zápasy.', 'criteria' => ['type' => 'captain_match_wins', 'min' => 2], 'points' => 5.0, 'xp' => 75, 'profile' => 'BASIC'],
        'UNDERDOG_HERO' => ['name' => 'Hrdina zdola', 'description' => 'Hráč z kategorie Underdog získá aspoň 10 bodů.', 'criteria' => ['type' => 'category_points', 'category' => 'UNDERDOG', 'min' => 10], 'points' => 6.0, 'xp' => 100, 'profile' => 'BASIC'],
        'FULL_HOUSE' => ['name' => 'Plný dům', 'description' => 'Všech pět hráčů sestavy v kole nastoupí.', 'criteria' => ['type' => 'all_played'], 'points' => 3.0, 'xp' => 50, 'profile' => 'BASIC'],
        'CHAMPION_PICK' => ['name' => 'Na vítěze', 'description' => 'Vítěz turnaje kola je v tvé sestavě.', 'criteria' => ['type' => 'tournament_winner'], 'points' => 5.0, 'xp' => 100, 'profile' => 'BASIC'],
        'STEADY_HAND' => ['name' => 'Klidná ruka', 'description' => 'Kolo bez placeného přestupu.', 'criteria' => ['type' => 'no_paid_transfers'], 'points' => 2.0, 'xp' => 50, 'profile' => 'BASIC'],
        'BIG_ROUND' => ['name' => 'Velké kolo', 'description' => 'Hráči sestavy získají dohromady aspoň 250 bodů.', 'criteria' => ['type' => 'team_points', 'min' => 250], 'points' => 4.0, 'xp' => 75, 'profile' => 'BASIC'],
        'MAXIMUM_PARTY' => ['name' => 'Maximum párty', 'description' => 'Hráči sestavy hodí dohromady aspoň 8× 180.', 'criteria' => ['type' => 'event_count', 'event' => 'MAXIMUM_180', 'min' => 8], 'points' => 5.0, 'xp' => 100, 'profile' => 'ADVANCED'],
        'BIG_FISH' => ['name' => 'Big Fish', 'description' => 'Hráč sestavy zavře checkout 170.', 'criteria' => ['type' => 'event_count', 'event' => 'CHECKOUT_170', 'min' => 1], 'points' => 6.0, 'xp' => 150, 'profile' => 'ADVANCED'],
    ];

    /** Mise navíc pro Tactical Five. UNDERDOG_HERO tam neplatí: kategorie není povinná a hráče v ní nemusí mít každý. */
    public const TACTICAL_TEMPLATES = [
        'ALL_ROLES' => ['name' => 'Pět rolí', 'description' => 'Každá z pěti pozic získá aspoň 10 bodů.', 'criteria' => ['type' => 'all_positions', 'min' => 10], 'points' => 6.0, 'xp' => 100, 'profile' => 'BASIC'],
        'SPECIALISTS' => ['name' => 'Specialisté', 'description' => 'Specializace pozic přinese dohromady aspoň 40 bodů navíc.', 'criteria' => ['type' => 'specialization', 'min' => 40], 'points' => 5.0, 'xp' => 100, 'profile' => 'BASIC'],
        'WARRIOR_SPIRIT' => ['name' => 'Duch bojovníka', 'description' => 'Tvůj Warrior vyhraje v kole aspoň 2 zápasy.', 'criteria' => ['type' => 'position_match_wins', 'position' => 'WARRIOR', 'min' => 2], 'points' => 5.0, 'xp' => 75, 'profile' => 'BASIC'],
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /** Mise kola: deterministický výběr podle kola (stejný pro všechny), jen šablony pro profil kola. */
    public function createFor(array $gw): int
    {
        if (($gw['competition'] ?? 'MAIN') !== 'MAIN') {
            return 0;
        }
        // Mise se zakládají při otevření, kdy kolo už zná svůj režim
        $tactical = ($gw['lineup_template'] ?? '') === \App\Fantasy\Tactical\Positions::MODE;
        $templates = $tactical ? array_diff_key(self::TEMPLATES, ['UNDERDOG_HERO' => 1]) + self::TACTICAL_TEMPLATES : self::TEMPLATES;
        $profile = $tactical ? 'ADVANCED' : (string) $gw['scoring_profile'];
        $codes = array_keys(array_filter($templates, static fn (array $t): bool => $t['profile'] === 'BASIC' || $profile === 'ADVANCED'));
        usort($codes, static fn (string $a, string $b): int => strcmp(hash('sha256', $gw['id'] . ':' . $a), hash('sha256', $gw['id'] . ':' . $b)));
        $n = 0;
        foreach (array_slice($codes, 0, self::PER_GAMEWEEK) as $code) {
            $t = $templates[$code];
            $n += $this->db->query(
                'INSERT IGNORE INTO fantasy_missions (season_id, gameweek_id, code, name, description, criteria_json, reward_points, reward_xp) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [(int) $gw['season_id'], (int) $gw['id'], $code, $t['name'], $t['description'], Text::json($t['criteria']), $t['points'], $t['xp']]
            )->rowCount();
        }

        return $n;
    }

    /** Řádky aktivních misí kola (pro vyhodnocení). @return list<array<string, mixed>> */
    public function rows(int $gwId): array
    {
        return $this->db->fetchAll('SELECT * FROM fantasy_missions WHERE gameweek_id = ? AND is_active = 1 ORDER BY id', [$gwId]);
    }

    /** @return list<array<string, mixed>> */
    public function forGameweek(int $gwId, ?int $clubSeasonId = null): array
    {
        $out = [];
        foreach ($this->rows($gwId) as $m) {
            $p = $clubSeasonId === null ? null : $this->db->fetch('SELECT status, points_awarded, progress_json FROM fantasy_mission_progress WHERE mission_id = ? AND club_season_id = ?', [(int) $m['id'], $clubSeasonId]);
            $out[] = [
                'id' => (int) $m['id'], 'code' => (string) $m['code'], 'name' => (string) $m['name'], 'description' => (string) $m['description'],
                'reward_points' => (float) $m['reward_points'], 'reward_xp' => (int) $m['reward_xp'],
                'status' => $p['status'] ?? 'PENDING', 'points_awarded' => (float) ($p['points_awarded'] ?? 0),
                'progress' => $p === null ? null : json_decode((string) $p['progress_json'], true),
            ];
        }

        return $out;
    }

    /** Počty událostí hráčů kola (aktuální revize výsledků). @return array<int, array<string, float>> */
    public function eventCounts(int $gwId): array
    {
        $out = [];
        foreach ($this->db->fetchAll('SELECT player_id, event_type, SUM(quantity) q FROM fantasy_scoring_events WHERE gameweek_id = ? AND superseded = 0 GROUP BY player_id, event_type', [$gwId]) as $r) {
            $out[(int) $r['player_id']][(string) $r['event_type']] = (float) $r['q'];
        }

        return $out;
    }

    /**
     * Vyhodnocení misí jedné sestavy (krok 9). $players: [player_id => {category, points, played, deployed}].
     *
     * @param list<array<string, mixed>> $missions řádky fantasy_missions kola
     * @param array<int, array{category: string, points: float, played: bool, deployed: bool}> $players
     * @param array<int, array<string, float>> $counts
     */
    public function evaluate(array $missions, int $clubSeasonId, array $players, ?int $captain, int $paidTransfers, array $counts, bool $final): float
    {
        $total = 0.0;
        $deployed = array_filter($players, static fn (array $p): bool => $p['deployed']);
        $sumEvent = static function (string $event) use ($deployed, $counts): float {
            $s = 0.0;
            foreach (array_keys($deployed) as $pid) {
                $s += $counts[$pid][$event] ?? 0.0;
            }

            return $s;
        };
        foreach ($missions as $m) {
            $c = (array) json_decode((string) $m['criteria_json'], true);
            [$done, $value, $target] = match ($c['type'] ?? '') {
                'captain_match_wins' => (function () use ($captain, $counts, $c): array {
                    $v = $captain === null ? 0.0 : ($counts[$captain]['MATCH_WIN'] ?? 0.0) + ($counts[$captain]['WALKOVER_WIN'] ?? 0.0);

                    return [$v >= (float) $c['min'], $v, (float) $c['min']];
                })(),
                'category_points' => (function () use ($deployed, $c): array {
                    $v = 0.0;
                    foreach ($deployed as $p) {
                        if ($p['category'] === $c['category']) {
                            $v = max($v, $p['points']);
                        }
                    }

                    return [$v >= (float) $c['min'], $v, (float) $c['min']];
                })(),
                'all_positions' => (function () use ($deployed, $c): array {
                    $v = count(array_filter($deployed, static fn (array $p): bool => $p['points'] >= (float) $c['min']));

                    return [$v === 5, (float) $v, 5.0];
                })(),
                'specialization' => (function () use ($deployed, $c): array {
                    // Captain se nepočítá: jeho dvojnásobek není specializace na statistiku
                    $v = array_sum(array_map(static fn (array $p): float => ($p['position'] ?? null) === 'CAPTAIN' ? 0.0 : (float) ($p['specialization'] ?? 0), $deployed));

                    return [$v >= (float) $c['min'], round($v, 2), (float) $c['min']];
                })(),
                'position_match_wins' => (function () use ($deployed, $counts, $c): array {
                    $v = 0.0;
                    foreach ($deployed as $pid => $p) {
                        $v += ($p['position'] ?? null) === $c['position'] ? ($counts[$pid]['MATCH_WIN'] ?? 0.0) + ($counts[$pid]['WALKOVER_WIN'] ?? 0.0) : 0.0;
                    }

                    return [$v >= (float) $c['min'], $v, (float) $c['min']];
                })(),
                'all_played' => (function () use ($players): array {
                    $v = count(array_filter($players, static fn (array $p): bool => $p['deployed'] && $p['played']));

                    return [$v === count($players) && $v > 0, (float) $v, (float) count($players)];
                })(),
                'event_count' => (function () use ($sumEvent, $c): array {
                    $v = $sumEvent((string) $c['event']);

                    return [$v >= (float) $c['min'], $v, (float) $c['min']];
                })(),
                'team_points' => (function () use ($deployed, $c): array {
                    $v = array_sum(array_column($deployed, 'points'));

                    return [$v >= (float) $c['min'], round($v, 2), (float) $c['min']];
                })(),
                'no_paid_transfers' => [$paidTransfers === 0, (float) $paidTransfers, 0.0],
                'tournament_winner' => (function () use ($sumEvent): array {
                    $v = $sumEvent('TOURNAMENT_WIN');

                    return [$v >= 1, $v, 1.0];
                })(),
                default => [false, 0.0, 0.0],
            };
            $points = $done ? (float) $m['reward_points'] : 0.0;
            $total += $points;
            $this->db->query(
                'INSERT INTO fantasy_mission_progress (mission_id, club_season_id, progress_json, status, points_awarded, completed_at) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE progress_json = VALUES(progress_json), status = VALUES(status), points_awarded = VALUES(points_awarded), completed_at = VALUES(completed_at)',
                [(int) $m['id'], $clubSeasonId, Text::json(['value' => $value, 'target' => $target, 'final' => $final]),
                    $done ? 'COMPLETED' : ($final ? 'FAILED' : 'PENDING'), $points, $done ? Clock::nowSql() : null]
            );
        }

        return round($total, 2);
    }

    /**
     * XP za splněné mise po uzavření kola. Oprava výsledku: mise, která přestala být splněná, XP vrátí (storno),
     * znovu splněná ho připíše znovu (pořadové klíče, nic se nepřipíše dvakrát).
     */
    public function grantXp(int $gwId, ManagerXp $xp): int
    {
        $n = 0;
        foreach ($this->db->fetchAll(
            'SELECT mp.status, m.id mission_id, m.code, m.reward_xp, cs.club_id FROM fantasy_mission_progress mp JOIN fantasy_missions m ON m.id = mp.mission_id
             JOIN fantasy_club_seasons cs ON cs.id = mp.club_season_id WHERE m.gameweek_id = ?', [$gwId]
        ) as $r) {
            $n += XpLedger::reconcile($this->db, $xp, (int) $r['club_id'], 'mission:' . (int) $r['mission_id'], $r['status'] === 'COMPLETED' ? (int) $r['reward_xp'] : 0, 'MISSION', 'mission', (int) $r['mission_id']);
        }

        return $n;
    }
}
