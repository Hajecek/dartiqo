<?php

declare(strict_types=1);

namespace App\Fantasy\Community;

use App\Core\Database;
use App\Fantasy\Support\FantasyException;

/**
 * Fantasy klub na profilu Dartiqo a porovnání s přáteli. Soukromí klubu (profile_visibility):
 *  - EVERYONE: kdokoli (kromě blokovaných),
 *  - FRIENDS (výchozí): přátelé v Dartiqo a spoluhráči ze společné ligy,
 *  - NOBODY: jen majitel.
 * Ekonomika klubu (hotovost, peněženka) se na profilu nikdy neukazuje.
 */
final class ClubProfiles
{
    public const VISIBILITY = ['EVERYONE', 'FRIENDS', 'NOBODY'];

    public function __construct(private readonly Database $db, private readonly Community $community)
    {
    }

    public function setVisibility(int $userId, string $visibility): string
    {
        $visibility = strtoupper($visibility);
        if (!in_array($visibility, self::VISIBILITY, true)) {
            throw FantasyException::invalid('INVALID_VISIBILITY', 'Viditelnost: všichni, přátelé, nebo nikdo.');
        }
        $n = $this->db->query("UPDATE fantasy_clubs SET profile_visibility = ? WHERE user_id = ? AND status = 'ACTIVE'", [$visibility, $userId])->rowCount();
        if ($n === 0 && $this->db->fetch("SELECT id FROM fantasy_clubs WHERE user_id = ? AND status = 'ACTIVE'", [$userId]) === null) {
            throw FantasyException::notFound('Fantasy klub zatím nemáš.');
        }

        return $visibility;
    }

    /** Profil klubu podle uživatele Dartiqo (pro sociální profil). Bez klubu nebo bez oprávnění = null. */
    public function byUser(int $viewerId, int $ownerUserId, ?int $seasonId): ?array
    {
        $club = $this->db->fetch("SELECT * FROM fantasy_clubs WHERE user_id = ? AND status = 'ACTIVE'", [$ownerUserId]);

        return $club === null || !$this->canView($viewerId, $club) ? null : $this->profile($club, $seasonId);
    }

    /** @return array<string, mixed> */
    public function byClub(int $viewerId, int $clubId, ?int $seasonId): array
    {
        $club = $this->db->fetch("SELECT * FROM fantasy_clubs WHERE id = ? AND status = 'ACTIVE'", [$clubId]);
        if ($club === null) {
            throw FantasyException::notFound('Klub neexistuje.');
        }
        if (!$this->canView($viewerId, $club)) {
            throw new FantasyException('PRIVATE_PROFILE', 'Manažer má fantasy profil skrytý.', 403);
        }

        return $this->profile($club, $seasonId);
    }

    /**
     * Porovnání s přáteli: kamarádi z Dartiqo s fantasy klubem (kteří ho neskrývají) a já, podle bodů v sezóně.
     * Kamarádi bez klubu se vrací zvlášť (pro pozvání do ligy / do Fantasy).
     *
     * @return array{entries: list<array<string, mixed>>, without_club: list<array<string, mixed>>}
     */
    public function friends(int $userId, ?int $seasonId): array
    {
        $friendIds = array_values(array_filter($this->community->friendIds($userId), fn (int $f): bool => !$this->community->blockedEitherWay($userId, $f)));
        $ids = [...$friendIds, $userId];
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->db->fetchAll(
            "SELECT c.*, cs.total_points, cs.global_rank, cs.gameweeks_played,
                    (SELECT p.total_points FROM fantasy_club_gameweek_points p JOIN fantasy_gameweeks g ON g.id = p.gameweek_id WHERE p.club_season_id = cs.id ORDER BY g.sequence DESC LIMIT 1) last_points
             FROM fantasy_clubs c LEFT JOIN fantasy_club_seasons cs ON cs.club_id = c.id AND cs.season_id = ?
             WHERE c.status = 'ACTIVE' AND c.user_id IN ($in)", [$seasonId ?? 0, ...$ids]
        );
        $users = $this->community->users($ids);
        $withClub = [];
        $entries = [];
        foreach ($rows as $r) {
            $uid = (int) $r['user_id'];
            $withClub[$uid] = true;
            if ($uid !== $userId && $r['profile_visibility'] === 'NOBODY') {
                continue;
            }
            $entries[] = ['user' => $users[$uid] ?? null, 'is_me' => $uid === $userId, 'club' => ShareCards::club($r),
                'points' => (float) ($r['total_points'] ?? 0), 'global_rank' => $r['global_rank'] === null ? null : (int) $r['global_rank'],
                'gameweeks_played' => (int) ($r['gameweeks_played'] ?? 0), 'last_gameweek_points' => $r['last_points'] === null ? null : (float) $r['last_points']];
        }
        usort($entries, static fn (array $a, array $b): int => [-$a['points'], $a['club']['name']] <=> [-$b['points'], $b['club']['name']]);
        $rank = 0;
        $prev = null;
        foreach ($entries as $i => &$e) {
            if ($e['points'] !== $prev) {
                $rank = $i + 1;
                $prev = $e['points'];
            }
            $e['rank'] = $rank;
        }
        unset($e);
        $without = [];
        foreach ($friendIds as $f) {
            if (!isset($withClub[$f]) && isset($users[$f])) {
                $without[] = ['user' => $users[$f]];
            }
        }

        return ['entries' => $entries, 'without_club' => $without];
    }

    /** @param array<string, mixed> $club */
    public function canView(int $viewerId, array $club): bool
    {
        $owner = (int) $club['user_id'];
        if ($viewerId === $owner) {
            return true;
        }
        if ($this->community->blockedEitherWay($viewerId, $owner)) {
            return false;
        }

        return match ((string) $club['profile_visibility']) {
            'EVERYONE' => true,
            'FRIENDS' => in_array($owner, $this->community->friendIds($viewerId), true) || $this->shareLeague($viewerId, (int) $club['id']),
            default => false,
        };
    }

    private function shareLeague(int $viewerId, int $clubId): bool
    {
        return $this->db->fetch(
            "SELECT 1 FROM fantasy_league_members a JOIN fantasy_league_members b ON b.league_id = a.league_id AND b.status = 'ACTIVE'
             JOIN fantasy_leagues lg ON lg.id = a.league_id AND lg.status = 'ACTIVE' JOIN fantasy_clubs v ON v.id = b.club_id AND v.user_id = ?
             WHERE a.club_id = ? AND a.status = 'ACTIVE' LIMIT 1", [$viewerId, $clubId]
        ) !== null;
    }

    /** @param array<string, mixed> $club @return array<string, mixed> */
    private function profile(array $club, ?int $seasonId): array
    {
        $cs = $seasonId === null ? null : $this->db->fetch('SELECT * FROM fantasy_club_seasons WHERE club_id = ? AND season_id = ?', [(int) $club['id'], $seasonId]);
        $trophies = $this->db->fetchAll('SELECT id, trophy_code, title, awarded_at FROM fantasy_trophies WHERE club_id = ? ORDER BY awarded_at DESC LIMIT 20', [(int) $club['id']]);

        return ShareCards::club($club) + [
            'country' => $club['country_code'], 'founded_at' => (string) $club['founded_at'], 'visibility' => (string) $club['profile_visibility'],
            'season' => $cs === null ? null : ['points' => (float) $cs['total_points'], 'global_rank' => $cs['global_rank'] === null ? null : (int) $cs['global_rank'],
                'gameweeks_played' => (int) $cs['gameweeks_played'], 'best_gameweek_rank' => $cs['best_gameweek_rank'] === null ? null : (int) $cs['best_gameweek_rank']],
            'trophies' => array_map(static fn (array $t): array => ['id' => (int) $t['id'], 'code' => (string) $t['trophy_code'], 'title' => (string) $t['title'], 'awarded_at' => (string) $t['awarded_at']], $trophies),
        ];
    }
}
