<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\OnlineMatchException;
use App\Services\OnlineX01;
use App\Services\RankedLeagues;

/**
 * Pořadí v rankedu: liga, body a historie změn za sezónu.
 * Zápas se hraje jako běžné ranked online lobby, tady se jen hledá soupeř a počítají body.
 */
final class RankedRepository
{
    private const HISTORY = 20;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Pořadí hráče v sezóně. Kdo ještě nehrál, začíná v Bronzu III na nule.
     *
     * @return array{tier:int,division:int,points:int,peakTier:int,peakDivision:int,played:int,wins:int,losses:int,streak:int,shield:int}
     */
    public function standing(Database $db, int $userId, bool $lock = false): array
    {
        $row = $db->fetch(
            'SELECT tier, division, points, peak_tier, peak_division, played, wins, losses, streak, shield
             FROM ranked_standings WHERE user_id = :user AND season = :season' . ($lock ? ' FOR UPDATE' : ''),
            ['user' => $userId, 'season' => RankedLeagues::SEASON]
        );
        if ($row === null) {
            return RankedLeagues::fresh();
        }

        return [
            'tier' => (int) $row['tier'],
            'division' => (int) $row['division'],
            'points' => (int) $row['points'],
            'peakTier' => (int) $row['peak_tier'],
            'peakDivision' => (int) $row['peak_division'],
            'played' => (int) $row['played'],
            'wins' => (int) $row['wins'],
            'losses' => (int) $row['losses'],
            'streak' => (int) $row['streak'],
            'shield' => (int) $row['shield'],
        ];
    }

    /**
     * Liga, úroveň a body více hráčů najednou, pro lobby a seznam soupeřů. Kdo nehrál, je v Bronzu III, Legenda úroveň nemá.
     *
     * @param list<int> $userIds
     * @return array<int, array{tier:int,division:?int,points:int}> user id => liga, úroveň a body
     */
    public function ranks(Database $db, array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter($userIds, static fn (int $id): bool => $id > 0)));
        if ($userIds === []) {
            return [];
        }
        $params = ['season' => RankedLeagues::SEASON];
        $marks = [];
        foreach ($userIds as $index => $id) {
            $marks[] = ':u' . $index;
            $params['u' . $index] = $id;
        }
        $rows = $db->fetchAll(
            'SELECT user_id, tier, division, points FROM ranked_standings WHERE season = :season AND user_id IN (' . implode(', ', $marks) . ')',
            $params
        );
        $fresh = RankedLeagues::fresh();
        $ranks = array_fill_keys($userIds, ['tier' => $fresh['tier'], 'division' => $fresh['division'], 'points' => $fresh['points']]);
        foreach ($rows as $row) {
            $tier = RankedLeagues::clampTier((int) $row['tier']);
            $ranks[(int) $row['user_id']] = [
                'tier' => $tier,
                'division' => RankedLeagues::hasDivisions($tier) ? RankedLeagues::clampDivision($tier, (int) $row['division']) : null,
                'points' => max(0, (int) $row['points']),
            ];
        }

        return $ranks;
    }

    /**
     * Započítá dohraný ranked zápas oběma hráčům. Volá se uvnitř transakce zápasu.
     *
     * @param array<int, int> $userIds slot => user id
     * @param bool $voidWin Výhra se nezapočítá (soupeř odešel moc brzo). Poražený body ztratí i tak.
     * @param array<int, list<array<string, mixed>>> $bonuses slot => bonusy za výkon (RankedLeagues::bonuses)
     * @return array<int, array<string, mixed>> slot => změna pro klienta
     */
    public function settle(Database $db, int $matchId, array $userIds, int $winnerSlot, bool $voidWin = false, array $bonuses = []): array
    {
        $sorted = array_values($userIds);
        sort($sorted);
        $before = [];
        foreach ($sorted as $id) {
            $before[$id] = $this->standing($db, $id, true);
        }
        $changes = [];
        foreach ($userIds as $slot => $id) {
            $opponent = $userIds[1 - $slot] ?? 0;
            $won = $slot === $winnerSlot;
            $old = $before[$id];
            $result = $won && $voidWin
                ? RankedLeagues::void($old)
                : RankedLeagues::apply($old, $won, (int) ($before[$opponent]['tier'] ?? 0), $bonuses[$slot] ?? []);
            $new = $result['standing'];
            $db->query(
                'INSERT INTO ranked_standings
                    (user_id, season, tier, division, points, peak_tier, peak_division, played, wins, losses, streak, shield, updated_at)
                 VALUES (:user, :season, :tier, :division, :points, :peak, :peak_division, :played, :wins, :losses, :streak, :shield, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE
                    tier = VALUES(tier), division = VALUES(division), points = VALUES(points),
                    peak_tier = VALUES(peak_tier), peak_division = VALUES(peak_division),
                    played = VALUES(played), wins = VALUES(wins), losses = VALUES(losses),
                    streak = VALUES(streak), shield = VALUES(shield), updated_at = VALUES(updated_at)',
                [
                    'user' => $id,
                    'season' => RankedLeagues::SEASON,
                    'tier' => $new['tier'],
                    'division' => $new['division'],
                    'points' => $new['points'],
                    'peak' => $new['peakTier'],
                    'peak_division' => $new['peakDivision'],
                    'played' => $new['played'],
                    'wins' => $new['wins'],
                    'losses' => $new['losses'],
                    'streak' => $new['streak'],
                    'shield' => $new['shield'],
                ]
            );
            $db->insert('ranked_history', [
                'user_id' => $id,
                'season' => RankedLeagues::SEASON,
                'match_id' => $matchId,
                'opponent_user_id' => $opponent > 0 ? $opponent : null,
                'won' => $won ? 1 : 0,
                'delta' => $result['delta'],
                'base' => $result['base'],
                'bonuses' => $result['bonuses'] !== [] ? json_encode($result['bonuses'], JSON_THROW_ON_ERROR) : null,
                'tier_before' => $old['tier'],
                'division_before' => RankedLeagues::clampDivision($old['tier'], $old['division']),
                'points_before' => $old['points'],
                'tier_after' => $new['tier'],
                'division_after' => $new['division'],
                'points_after' => $new['points'],
                'event' => $result['event'],
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $changes[$slot] = [
                'delta' => $result['delta'],
                'base' => $result['base'],
                'bonuses' => $result['bonuses'],
                'event' => $result['event'],
                'won' => $won,
                'tierBefore' => $old['tier'],
                'divisionBefore' => RankedLeagues::hasDivisions($old['tier']) ? RankedLeagues::clampDivision($old['tier'], $old['division']) : null,
                'pointsBefore' => $old['points'],
                'tierAfter' => $new['tier'],
                'divisionAfter' => RankedLeagues::hasDivisions($new['tier']) ? $new['division'] : null,
                'pointsAfter' => $new['points'],
            ];
        }

        return $changes;
    }

    /**
     * Přehled pro obrazovku Ranked: liga, body, pozice, ligy a poslední zápasy.
     *
     * @return array<string, mixed>
     */
    public function overview(int $userId): array
    {
        $standing = $this->standing($this->db, $userId);
        $step = RankedLeagues::step($standing['tier'], $standing['division']);
        $ahead = $this->db->fetch(
            'SELECT
                SUM(step > :step OR (step = :step2 AND points > :points)) AS overall,
                SUM(tier = :tier AND (step > :step3 OR (step = :step4 AND points > :points2))) AS league,
                SUM(tier = :tier2) AS members
             FROM (
                SELECT tier, points, tier * 3 + (3 - division) AS step
                FROM ranked_standings WHERE season = :season AND played > 0
             ) ranked',
            [
                'step' => $step, 'step2' => $step, 'step3' => $step, 'step4' => $step,
                'tier' => $standing['tier'], 'tier2' => $standing['tier'],
                'points' => $standing['points'], 'points2' => $standing['points'],
                'season' => RankedLeagues::SEASON,
            ]
        );
        $counts = [];
        foreach ($this->db->fetchAll(
            'SELECT tier, COUNT(*) AS players FROM ranked_standings WHERE season = :season AND played > 0 GROUP BY tier',
            ['season' => RankedLeagues::SEASON]
        ) as $row) {
            $counts[(int) $row['tier']] = (int) $row['players'];
        }
        $leagues = RankedLeagues::catalog();
        foreach ($leagues as &$league) {
            $league['players'] = $counts[$league['tier']] ?? 0;
        }
        unset($league);

        $present = RankedLeagues::present($standing);
        $present['position'] = $standing['played'] > 0 ? (int) ($ahead['overall'] ?? 0) + 1 : null;
        $present['leaguePosition'] = $standing['played'] > 0 ? (int) ($ahead['league'] ?? 0) + 1 : null;
        $present['leaguePlayers'] = (int) ($ahead['members'] ?? 0);

        return [
            'season' => ['id' => RankedLeagues::SEASON, 'name' => RankedLeagues::SEASON_NAME],
            'standing' => $present,
            'leagues' => $leagues,
            'rules' => [
                'promoteAt' => RankedLeagues::PROMOTE_AT,
                'relegatedPoints' => RankedLeagues::RELEGATED_POINTS,
                'relegatedShare' => RankedLeagues::RELEGATED_SHARE,
                'promoteStep' => RankedLeagues::PROMOTE_STEP,
                'promoteGrowth' => RankedLeagues::PROMOTE_GROWTH,
                'shieldMatches' => RankedLeagues::SHIELD_MATCHES,
                'divisions' => RankedLeagues::DIVISIONS,
                'match' => OnlineX01::RANKED_RULES,
                'bonuses' => [
                    'per180' => RankedLeagues::BONUS_180,
                    'max180' => RankedLeagues::BONUS_180_MAX,
                    'checkoutMinAttempts' => RankedLeagues::CHECKOUT_MIN_ATTEMPTS,
                    'checkoutGood' => RankedLeagues::CHECKOUT_GOOD,
                    'checkoutGoodPoints' => RankedLeagues::CHECKOUT_GOOD_POINTS,
                    'checkoutPoor' => RankedLeagues::CHECKOUT_POOR,
                    'checkoutPoorPoints' => RankedLeagues::CHECKOUT_POOR_POINTS,
                    'lossMin' => RankedLeagues::LOSS_MIN,
                ],
            ],
            'history' => $this->history($userId),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function history(int $userId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT h.id, h.won, h.delta, h.base, h.bonuses, h.tier_before, h.division_before, h.points_before,
                    h.tier_after, h.division_after, h.points_after, h.event, h.created_at,
                    m.public_id AS match_public_id,
                    u.username, u.first_name, u.last_name
             FROM ranked_history h
             LEFT JOIN matches m ON m.id = h.match_id
             LEFT JOIN users u ON u.id = h.opponent_user_id
             WHERE h.user_id = :user AND h.season = :season
             ORDER BY h.id DESC
             LIMIT ' . self::HISTORY,
            ['user' => $userId, 'season' => RankedLeagues::SEASON]
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'matchId' => $row['match_public_id'] !== null ? (string) $row['match_public_id'] : null,
            'opponent' => $row['username'] !== null ? self::name($row) : null,
            'won' => (int) $row['won'] === 1,
            'delta' => (int) $row['delta'],
            'base' => $row['base'] !== null ? (int) $row['base'] : null,
            'bonuses' => self::bonusList($row['bonuses']),
            'tierBefore' => (int) $row['tier_before'],
            'divisionBefore' => RankedLeagues::hasDivisions((int) $row['tier_before']) ? (int) $row['division_before'] : null,
            'pointsBefore' => (int) $row['points_before'],
            'tierAfter' => (int) $row['tier_after'],
            'divisionAfter' => RankedLeagues::hasDivisions((int) $row['tier_after']) ? (int) $row['division_after'] : null,
            'pointsAfter' => (int) $row['points_after'],
            'event' => $row['event'] !== null ? (string) $row['event'] : null,
            'playedAt' => gmdate('c', (int) strtotime((string) $row['created_at'] . ' UTC')),
        ], $rows);
    }

    /**
     * Žebříček jedné ligy, nejvýš 50 hráčů. Nejdřív úroveň I, pak II a III.
     *
     * @return list<array<string, mixed>>
     */
    public function leaderboard(int $tier, int $viewerId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT s.user_id, s.division, s.points, s.wins, s.losses, s.streak,
                    u.public_id, u.username, u.first_name, u.last_name, u.avatar_path, u.profile_revision
             FROM ranked_standings s
             JOIN users u ON u.id = s.user_id
             WHERE s.season = :season AND s.tier = :tier AND s.played > 0
             ORDER BY s.division ASC, s.points DESC, s.wins DESC, s.updated_at ASC
             LIMIT 50',
            ['season' => RankedLeagues::SEASON, 'tier' => RankedLeagues::clampTier($tier)]
        );
        $tier = RankedLeagues::clampTier($tier);
        $list = [];
        foreach ($rows as $index => $row) {
            $list[] = [
                'position' => $index + 1,
                'id' => (string) $row['public_id'],
                'name' => self::name($row),
                'username' => (string) $row['username'],
                'photo' => $row['avatar_path'] !== null && $row['avatar_path'] !== ''
                    ? '/' . $row['avatar_path'] . '?v=' . (int) $row['profile_revision']
                    : null,
                'division' => RankedLeagues::hasDivisions($tier) ? (int) $row['division'] : null,
                'points' => (int) $row['points'],
                'wins' => (int) $row['wins'],
                'losses' => (int) $row['losses'],
                'streak' => (int) $row['streak'],
                'you' => (int) $row['user_id'] === $viewerId,
            ];
        }

        return $list;
    }

    /** Pořadí celkového žebříčku: liga, úroveň (I je nejvýš), body, výhry, kdo byl dřív. */
    private const OVERALL_ORDER = 's.tier DESC, s.division ASC, s.points DESC, s.wins DESC, s.updated_at ASC, s.user_id ASC';

    /**
     * Celkový žebříček sezóny přes všechny ligy, od Legendy po Bronz, po stránkách.
     * K tomu počty hráčů v ligách s pozicí, kde každá liga začíná, a pozice přihlášeného hráče.
     *
     * @return array<string, mixed>
     */
    public function overall(int $viewerId, int $offset, int $limit): array
    {
        $offset = max(0, $offset);
        $limit = max(1, min(100, $limit));
        $season = RankedLeagues::SEASON;

        $counts = [];
        foreach ($this->db->fetchAll(
            'SELECT tier, COUNT(*) AS players FROM ranked_standings WHERE season = :season AND played > 0 GROUP BY tier',
            ['season' => $season]
        ) as $row) {
            $counts[(int) $row['tier']] = (int) $row['players'];
        }
        $leagues = [];
        $start = 1;
        for ($tier = RankedLeagues::top(); $tier >= 0; $tier--) {
            $count = $counts[$tier] ?? 0;
            $leagues[] = ['tier' => $tier, 'name' => RankedLeagues::name($tier), 'players' => $count, 'start' => $start];
            $start += $count;
        }
        $total = $start - 1;

        $rows = $this->db->fetchAll(
            'SELECT s.user_id, s.tier, s.division, s.points, s.wins, s.losses, s.streak,
                    u.public_id, u.username, u.first_name, u.last_name, u.avatar_path, u.profile_revision
             FROM ranked_standings s
             JOIN users u ON u.id = s.user_id
             WHERE s.season = :season AND s.played > 0
             ORDER BY ' . self::OVERALL_ORDER . '
             LIMIT ' . $limit . ' OFFSET ' . $offset,
            ['season' => $season]
        );
        $players = [];
        foreach ($rows as $index => $row) {
            $tier = (int) $row['tier'];
            $players[] = [
                'position' => $offset + $index + 1,
                'id' => (string) $row['public_id'],
                'name' => self::name($row),
                'username' => (string) $row['username'],
                'photo' => $row['avatar_path'] !== null && $row['avatar_path'] !== ''
                    ? '/' . $row['avatar_path'] . '?v=' . (int) $row['profile_revision']
                    : null,
                'tier' => $tier,
                'division' => RankedLeagues::hasDivisions($tier) ? (int) $row['division'] : null,
                'points' => (int) $row['points'],
                'wins' => (int) $row['wins'],
                'losses' => (int) $row['losses'],
                'streak' => (int) $row['streak'],
                'you' => (int) $row['user_id'] === $viewerId,
            ];
        }

        // Pozice přihlášeného hráče ve stejném pořadí jako výpis.
        $me = $this->db->fetch(
            'SELECT tier, division, points, wins, updated_at FROM ranked_standings
             WHERE season = :season AND user_id = :user AND played > 0',
            ['season' => $season, 'user' => $viewerId]
        );
        $you = null;
        if (is_array($me)) {
            $ahead = $this->db->fetch(
                'SELECT COUNT(*) AS ahead FROM ranked_standings
                 WHERE season = :season AND played > 0 AND (
                    tier > :t1
                    OR (tier = :t2 AND division < :d1)
                    OR (tier = :t3 AND division = :d2 AND points > :p1)
                    OR (tier = :t4 AND division = :d3 AND points = :p2 AND wins > :w1)
                    OR (tier = :t5 AND division = :d4 AND points = :p3 AND wins = :w2 AND updated_at < :u1)
                    OR (tier = :t6 AND division = :d5 AND points = :p4 AND wins = :w3 AND updated_at = :u2 AND user_id < :id)
                 )',
                [
                    'season' => $season,
                    't1' => $me['tier'], 't2' => $me['tier'], 't3' => $me['tier'], 't4' => $me['tier'], 't5' => $me['tier'], 't6' => $me['tier'],
                    'd1' => $me['division'], 'd2' => $me['division'], 'd3' => $me['division'], 'd4' => $me['division'], 'd5' => $me['division'],
                    'p1' => $me['points'], 'p2' => $me['points'], 'p3' => $me['points'], 'p4' => $me['points'],
                    'w1' => $me['wins'], 'w2' => $me['wins'], 'w3' => $me['wins'],
                    'u1' => $me['updated_at'], 'u2' => $me['updated_at'],
                    'id' => $viewerId,
                ]
            );
            $you = (int) ($ahead['ahead'] ?? 0) + 1;
        }

        return [
            'season' => ['id' => $season, 'name' => RankedLeagues::SEASON_NAME],
            'total' => $total,
            'offset' => $offset,
            'leagues' => $leagues,
            'you' => $you,
            'players' => $players,
        ];
    }

    /**
     * Najde soupeře. Rozehraný ranked zápas vrátí, jinak se připojí k čekajícímu hráči
     * z blízké ligy, a když nikdo nečeká, založí vlastní ranked lobby a čeká na soupeře.
     * Klient volá frontu i během čekání: rozsah lig se s časem rozšiřuje
     * (RankedLeagues::SEARCH_STEPS) a čekající se spojí se starším čekajícím lobby.
     *
     * @param array<string, mixed> $user
     * @return array{match: array<string, mixed>, searching: bool}
     */
    public function queue(array $user): array
    {
        $online = new OnlineMatchRepository($this->db);
        $userId = (int) $user['id'];
        $current = $online->current($userId);
        $waiting = null;
        if (is_array($current) && ($current['kind'] ?? '') === 'ranked'
            && in_array($current['status'] ?? '', ['lobby', 'live'], true)) {
            $searching = $current['status'] === 'lobby' && count($current['players'] ?? []) < 2;
            if (!$searching) {
                return ['match' => $current, 'searching' => false];
            }
            // Hráč už čeká ve vlastním lobby. Zkusí se spojit se starším čekajícím, ať dva hledající nečekají každý zvlášť.
            $waiting = $this->db->fetch(
                'SELECT id, user_id, started_at FROM matches WHERE public_id = :id',
                ['id' => (string) $current['id']]
            );
            if ($waiting === null || (int) $waiting['user_id'] !== $userId) {
                return ['match' => $current, 'searching' => true];
            }
        } elseif (is_array($current) && ($current['status'] ?? '') === 'live') {
            throw new OnlineMatchException('Nejdřív dohraj rozehraný online zápas.', 409, 'busy', $current);
        }

        $standing = $this->standing($this->db, $userId);
        $step = RankedLeagues::step($standing['tier'], $standing['division']);
        $now = time();
        $myWait = $waiting === null ? 0 : self::waited((string) $waiting['started_at'], $now);

        $rows = $this->db->fetchAll(
            'SELECT m.id, m.public_id, m.started_at, COALESCE(s.tier, 0) AS tier, COALESCE(s.division, 3) AS division
             FROM matches m
             LEFT JOIN ranked_standings s ON s.user_id = m.user_id AND s.season = :season
             WHERE m.kind = \'online\' AND m.ranked = 1 AND m.state IS NOT NULL
               AND m.status = \'lobby\' AND m.visibility = \'public\' AND m.expires_at > :now
               AND m.user_id <> :viewer AND m.guest_user_id IS NULL AND m.id < :before
             ORDER BY m.id ASC
             LIMIT 30',
            [
                'season' => RankedLeagues::SEASON,
                'now' => gmdate('Y-m-d H:i:s', $now),
                'viewer' => $userId,
                // Čekající se připojuje jen ke staršímu lobby. Dva čekající se tak nepřetahují navzájem.
                'before' => $waiting === null ? PHP_INT_MAX : (int) $waiting['id'],
            ]
        );
        $candidates = [];
        foreach ($rows as $row) {
            $gap = abs((int) $row['tier'] - $standing['tier']);
            // Rozsah se rozšiřuje s čekáním. Platí delší čekání z obou, ať dlouho čekající dostane soupeře dřív.
            $range = max(RankedLeagues::searchRange($myWait), RankedLeagues::searchRange(self::waited((string) $row['started_at'], $now)));
            if ($gap > $range) {
                continue;
            }
            $row['distance'] = abs(RankedLeagues::step((int) $row['tier'], (int) $row['division']) - $step);
            $candidates[] = $row;
        }
        // Nejbližší úroveň první, při shodě ten, kdo čeká nejdéle.
        usort($candidates, static fn (array $a, array $b): int =>
            [$a['distance'], (int) $a['id']] <=> [$b['distance'], (int) $b['id']]);
        foreach ($candidates as $row) {
            try {
                return ['match' => $online->joinPublic($user, (string) $row['public_id']), 'searching' => false];
            } catch (OnlineMatchException $e) {
                // Někdo byl rychlejší nebo lobby mezitím zmizelo. Zkusí se další.
                if (!in_array($e->error, ['full', null], true)) {
                    throw $e;
                }
            }
        }

        if ($waiting !== null) {
            return ['match' => $online->current($userId) ?? $current, 'searching' => true];
        }

        return ['match' => $online->create($user, OnlineX01::lobby(['kind' => 'ranked'])), 'searching' => true];
    }

    /** Sekundy od založení lobby. */
    private static function waited(string $startedAt, int $now): int
    {
        $start = strtotime($startedAt . ' UTC');

        return $start === false ? 0 : max(0, $now - $start);
    }

    /**
     * Úvod ranked zápasu: vzájemné zápasy obou hráčů a jejich forma.
     * Vidí ho jen hráč, který v zápase sedí.
     *
     * @return array{mutual: array{played:int,wins:int,losses:int,draws:int}, recent: list<array<string, mixed>>, you: array<string, mixed>, opponent: array<string, mixed>}
     */
    public function versus(int $userId, string $publicId): array
    {
        $match = $this->db->fetch(
            "SELECT user_id, guest_user_id FROM matches WHERE public_id = :id AND kind = 'online' AND state IS NOT NULL",
            ['id' => $publicId]
        );
        if ($match === null) {
            throw new OnlineMatchException('Zápas neexistuje.', 404);
        }
        $host = (int) $match['user_id'];
        $guest = (int) ($match['guest_user_id'] ?? 0);
        if ($userId !== $host && $userId !== $guest) {
            throw new OnlineMatchException('Do tohoto zápasu nepatříš.', 403);
        }
        $opponentId = $userId === $host ? $guest : $host;
        if ($opponentId < 1) {
            throw new OnlineMatchException('Soupeř ještě není v zápase.', 409);
        }

        // Každý online zápas má u obou hráčů vlastní záznam se společným client_id.
        $rows = $this->db->fetchAll(
            "SELECT a.result, a.average AS mine, b.average AS theirs, a.ranked, COALESCE(a.finished_at, a.updated_at) AS played_at
             FROM matches a
             JOIN matches b ON b.client_id = a.client_id AND b.user_id = :opponent AND b.kind = 'online' AND b.state IS NULL
             WHERE a.user_id = :user AND a.kind = 'online' AND a.state IS NULL
               AND a.result IN ('won', 'lost', 'draw')
             ORDER BY a.id DESC",
            ['user' => $userId, 'opponent' => $opponentId]
        );
        $mutual = ['played' => count($rows), 'wins' => 0, 'losses' => 0, 'draws' => 0];
        foreach ($rows as $row) {
            match ((string) $row['result']) {
                'won' => $mutual['wins']++,
                'lost' => $mutual['losses']++,
                default => $mutual['draws']++,
            };
        }
        $recent = array_map(static fn (array $row): array => [
            'result' => (string) $row['result'],
            'ranked' => (int) $row['ranked'] === 1,
            'myAverage' => $row['mine'] !== null ? round((float) $row['mine'], 1) : null,
            'theirAverage' => $row['theirs'] !== null ? round((float) $row['theirs'], 1) : null,
            'playedAt' => gmdate('c', (int) strtotime((string) $row['played_at'] . ' UTC')),
        ], array_slice($rows, 0, 5));

        return [
            'mutual' => $mutual,
            'recent' => $recent,
            'you' => $this->form($userId),
            'opponent' => $this->form($opponentId),
        ];
    }

    /**
     * Forma hráče před zápasem: průměr z posledních zápasů a bilance v rankedu.
     *
     * @return array{average: ?float, played:int, wins:int, losses:int, streak:int}
     */
    private function form(int $userId): array
    {
        $average = $this->db->fetch(
            "SELECT AVG(average) AS average FROM (
                SELECT average FROM matches
                WHERE user_id = :user AND status = 'finished' AND is_solo = 0 AND average IS NOT NULL
                ORDER BY id DESC LIMIT 20
             ) recent",
            ['user' => $userId]
        );
        $standing = $this->standing($this->db, $userId);

        return [
            'average' => $average !== null && $average['average'] !== null ? round((float) $average['average'], 1) : null,
            'played' => $standing['played'],
            'wins' => $standing['wins'],
            'losses' => $standing['losses'],
            'streak' => $standing['streak'],
        ];
    }
    /**
     * Bonusy z historie. Starší záznamy je nemají.
     *
     * @return list<array<string, mixed>>
     */
    private static function bonusList(mixed $raw): array
    {
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $list = json_decode($raw, true);

        return is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
    }

    private static function name(array $row): string
    {
        $name = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));

        return $name !== '' ? $name : (string) ($row['username'] ?? 'Hráč');
    }
}
