<?php

declare(strict_types=1);

namespace App\Fantasy\Community;

use App\Core\Database;
use App\Fantasy\Automation\JobQueue;
use App\Fantasy\Club\EmblemCatalog;
use App\Fantasy\FantasySettings;
use App\Fantasy\Scoring\LeaderboardService;
use App\Fantasy\Support\Audit;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\RateLimit;
use App\Fantasy\Support\Text;
use PDOException;

/**
 * Soukromé a veřejné fantasy ligy (klasické bodové; Head-to-Head je připravené ve schématu).
 *  - liga počítá jen kola od svého startovního kola (lze založit kdykoliv během sezóny bez historických bodů),
 *  - vstup kódem (8 znaků bez zaměnitelných O/0/I/1, s ochranou proti hádání), odkazem (token, v DB jen hash)
 *    nebo pozvánkou kamarádovi z Dartiqo (jen potvrzení přátelé, respektuje blokace),
 *  - pořadí ligy je materializovaný žebříček LEAGUE (stejná pravidla shody jako globální žebříček).
 * Žádný nový chat: diskuse patří do existujících skupin Dartiqo Social.
 */
final class LeagueService
{
    public const NAME_MIN = 3;
    public const NAME_MAX = 40;
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const STARTABLE = ['DRAFT', 'UPCOMING', 'OPEN'];

    public function __construct(
        private readonly Database $db,
        private readonly FantasySettings $settings,
        private readonly Audit $audit,
        private readonly RateLimit $rateLimit,
        private readonly JobQueue $queue,
        private readonly LeaderboardService $leaderboards,
        private readonly NotificationService $notifications,
        private readonly Community $community,
    ) {
    }

    // ───────────────────────── Zakládání a správa ─────────────────────────

    /**
     * @param array<string, mixed> $club řádek fantasy_clubs
     * @param array<string, mixed> $input name, description, logo, visibility, start_gameweek_sequence
     * @return array<string, mixed> detail ligy
     */
    public function create(array $club, int $seasonId, array $input): array
    {
        [$name, $description, $logo, $visibility] = $this->validated($input, (int) $club['manager_level']);
        $first = $this->firstStartableSequence($seasonId);
        $start = isset($input['start_gameweek_sequence']) && $input['start_gameweek_sequence'] !== null ? (int) $input['start_gameweek_sequence'] : $first;
        if ($start < $first) {
            throw FantasyException::invalid('START_IN_PAST', 'Liga může začít nejdřív v kole ' . $first . ' (dřívější kola už jsou uzavřená).');
        }
        $type = strtoupper((string) ($input['type'] ?? 'CLASSIC'));
        if (!in_array($type, ['CLASSIC', 'HEAD_TO_HEAD'], true)) {
            throw FantasyException::invalid('INVALID_TYPE', 'Liga je bodová (CLASSIC), nebo Head-to-Head.');
        }
        // H2H: každý s každým – menší liga, aby se soupeři během sezóny vystřídali
        $max = $type === 'HEAD_TO_HEAD' ? min(HeadToHead::MAX_MEMBERS, $this->settings->int('league_max_members')) : $this->settings->int('league_max_members');
        $clubId = (int) $club['id'];

        $id = $this->db->transaction(function () use ($clubId, $seasonId, $name, $description, $logo, $visibility, $start, $max, $club, $type): int {
            // Zámek klubu: souběžné zakládání nepřekročí limit
            $this->db->fetch('SELECT id FROM fantasy_clubs WHERE id = ? FOR UPDATE', [$clubId]);
            $owned = (int) $this->db->fetch("SELECT COUNT(*) c FROM fantasy_leagues WHERE owner_club_id = ? AND season_id = ? AND status = 'ACTIVE'", [$clubId, $seasonId])['c'];
            if ($owned >= $this->settings->int('league_max_owned')) {
                throw FantasyException::conflict('LEAGUE_LIMIT', 'Založit můžeš nejvýš ' . $this->settings->int('league_max_owned') . ' lig za sezónu.');
            }
            $this->assertJoinLimit($clubId, $seasonId);
            for ($attempt = 0; ; $attempt++) {
                try {
                    $id = $this->db->insert('fantasy_leagues', [
                        'season_id' => $seasonId, 'invite_code' => self::code(), 'name' => $name, 'name_normalized' => mb_substr(Text::normalizeName($name), 0, 60),
                        'description' => $description, 'logo_code' => $logo, 'visibility' => $visibility, 'type' => $type, 'owner_club_id' => $clubId,
                        'start_gameweek_sequence' => $start, 'max_members' => $max,
                    ]);
                    break;
                } catch (PDOException $e) {
                    if ((int) ($e->errorInfo[1] ?? 0) !== 1062 || $attempt >= 5) {
                        throw $e;
                    }
                }
            }
            $this->db->insert('fantasy_league_members', ['league_id' => $id, 'club_id' => $clubId, 'role' => 'OWNER', 'joined_at' => Clock::nowSql()]);
            $this->audit->record('USER', (int) $club['user_id'], 'league.create', 'league', $id, null, ['name' => $name, 'visibility' => $visibility, 'start' => $start, 'type' => $type]);

            return $id;
        });
        $this->refreshStandings($seasonId);

        return $this->detail($id, $club);
    }

    /** Úprava (jen správce): název, popis, logo, viditelnost. Startovní kolo se po založení nemění. */
    public function update(int $leagueId, array $club, array $input): array
    {
        $league = $this->league($leagueId);
        $this->requireRole($league, (int) $club['id'], ['OWNER']);
        [$name, $description, $logo, $visibility] = $this->validated($input + ['name' => $league['name'], 'description' => $league['description'], 'logo' => $league['logo_code'], 'visibility' => $league['visibility']], (int) $club['manager_level']);
        $this->db->update('fantasy_leagues', ['name' => $name, 'name_normalized' => mb_substr(Text::normalizeName($name), 0, 60), 'description' => $description, 'logo_code' => $logo, 'visibility' => $visibility], 'id = :wid', ['wid' => $leagueId]);
        $this->audit->record('USER', (int) $club['user_id'], 'league.update', 'league', $leagueId, ['name' => $league['name'], 'visibility' => $league['visibility']], ['name' => $name, 'visibility' => $visibility]);

        return $this->detail($leagueId, $club);
    }

    /** Vstup kódem pozvánky (soukromá i veřejná liga). Pokusy jsou omezené (ochrana proti hádání kódů). */
    public function joinByCode(array $club, int $seasonId, string $code): array
    {
        $this->rateLimit->hit((int) $club['user_id'], 'league_join', $this->settings->int('league_join_attempts_per_10min'), 600);
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
        $league = strlen($code) === 8 ? $this->db->fetch("SELECT * FROM fantasy_leagues WHERE invite_code = ? AND season_id = ? AND status = 'ACTIVE'", [$code, $seasonId]) : null;
        if ($league === null) {
            throw FantasyException::invalid('INVALID_CODE', 'Liga s tímto kódem neexistuje.');
        }

        return $this->join($league, $club, false);
    }

    /** Vstup do veřejné ligy bez kódu. */
    public function joinPublic(array $club, int $leagueId): array
    {
        $league = $this->league($leagueId);
        if ($league['visibility'] !== 'PUBLIC') {
            throw FantasyException::notFound('Liga neexistuje.');
        }

        return $this->join($league, $club, false);
    }

    /** Vstup odkazem s tokenem (pozvánka LINK, opakovaně použitelná do zrušení nebo vypršení). */
    public function joinByToken(array $club, string $token): array
    {
        $this->rateLimit->hit((int) $club['user_id'], 'league_join', $this->settings->int('league_join_attempts_per_10min'), 600);
        $invite = $token === '' ? null : $this->db->fetch("SELECT * FROM fantasy_league_invites WHERE token_hash = ? AND channel = 'LINK' AND status = 'PENDING'", [hash('sha256', $token)]);
        if ($invite === null || ($invite['expires_at'] !== null && (string) $invite['expires_at'] < Clock::nowSql())) {
            throw FantasyException::invalid('INVALID_INVITE', 'Odkaz na pozvánku neplatí nebo vypršel.');
        }

        return $this->join($this->league((int) $invite['league_id']), $club, false);
    }

    /**
     * Pozvánka kamarádovi z Dartiqo (jen potvrzení přátelé, bez blokace). Opakované pozvání nic nezdvojí.
     *
     * @return array{invite_id: int, created: bool}
     */
    public function inviteUser(int $leagueId, array $club, int $inviteeUserId): array
    {
        $league = $this->league($leagueId);
        $this->requireMember($league, (int) $club['id']);
        $inviter = (int) $club['user_id'];
        if ($inviteeUserId === $inviter || !in_array($inviteeUserId, $this->community->friendIds($inviter), true) || $this->community->blockedEitherWay($inviter, $inviteeUserId)) {
            throw FantasyException::invalid('NOT_A_FRIEND', 'Pozvat můžeš jen své přátele v Dartiqo.');
        }
        $member = $this->db->fetch("SELECT m.id FROM fantasy_league_members m JOIN fantasy_clubs c ON c.id = m.club_id WHERE m.league_id = ? AND c.user_id = ? AND m.status = 'ACTIVE'", [$leagueId, $inviteeUserId]);
        if ($member !== null) {
            throw FantasyException::conflict('ALREADY_MEMBER', 'Kamarád už v lize je.');
        }
        $existing = $this->db->fetch("SELECT id FROM fantasy_league_invites WHERE league_id = ? AND invitee_user_id = ? AND channel = 'USER' AND status = 'PENDING' AND (expires_at IS NULL OR expires_at >= ?)", [$leagueId, $inviteeUserId, Clock::nowSql()]);
        if ($existing !== null) {
            return ['invite_id' => (int) $existing['id'], 'created' => false];
        }
        $id = $this->db->insert('fantasy_league_invites', [
            'league_id' => $leagueId, 'inviter_club_id' => (int) $club['id'], 'channel' => 'USER', 'invitee_user_id' => $inviteeUserId,
            'expires_at' => Clock::now()->modify('+' . $this->settings->int('league_invite_days') . ' days')->format('Y-m-d H:i:s'), 'created_at' => Clock::nowSql(),
        ]);
        $this->notifications->notify($inviteeUserId, 'LEAGUE_INVITE', 'Pozvánka do ligy ' . $league['name'], $club['name'] . ' tě zve do fantasy ligy ' . $league['name'] . '.',
            ['league_id' => $leagueId, 'invite_id' => $id], 'invite:' . $id);

        return ['invite_id' => $id, 'created' => true];
    }

    /**
     * Nový odkaz na pozvánku (předchozí odkaz přestane platit). Token se vrací jen teď; v DB je jen hash.
     * U soukromé ligy smí odkaz vytvořit jen správce.
     *
     * @return array{token: string, expires_at: string}
     */
    public function inviteLink(int $leagueId, array $club): array
    {
        $league = $this->league($leagueId);
        $league['visibility'] === 'PRIVATE' ? $this->requireRole($league, (int) $club['id'], ['OWNER', 'ADMIN']) : $this->requireMember($league, (int) $club['id']);
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $expires = Clock::now()->modify('+' . $this->settings->int('league_invite_days') . ' days')->format('Y-m-d H:i:s');
        $this->db->transaction(function () use ($leagueId, $club, $token, $expires): void {
            $this->db->query("UPDATE fantasy_league_invites SET status = 'REVOKED', responded_at = ? WHERE league_id = ? AND channel = 'LINK' AND status = 'PENDING'", [Clock::nowSql(), $leagueId]);
            $this->db->insert('fantasy_league_invites', ['league_id' => $leagueId, 'inviter_club_id' => (int) $club['id'], 'channel' => 'LINK', 'token_hash' => hash('sha256', $token), 'expires_at' => $expires, 'created_at' => Clock::nowSql()]);
        });

        return ['token' => $token, 'expires_at' => $expires];
    }

    /** Přijetí / odmítnutí osobní pozvánky. Přijmout jde až s fantasy klubem. */
    public function respond(int $inviteId, int $userId, ?array $club, bool $accept): array
    {
        $invite = $this->db->fetch("SELECT * FROM fantasy_league_invites WHERE id = ? AND channel = 'USER' AND invitee_user_id = ? AND status = 'PENDING'", [$inviteId, $userId]);
        if ($invite === null || ($invite['expires_at'] !== null && (string) $invite['expires_at'] < Clock::nowSql())) {
            throw FantasyException::notFound('Pozvánka už neplatí.');
        }
        if (!$accept) {
            $this->db->query("UPDATE fantasy_league_invites SET status = 'DECLINED', responded_at = ? WHERE id = ?", [Clock::nowSql(), $inviteId]);

            return ['ok' => true, 'declined' => true];
        }
        if ($club === null) {
            throw FantasyException::invalid('CLUB_REQUIRED', 'Nejdřív si založ fantasy klub.');
        }

        return ['ok' => true, 'league' => $this->join($this->league((int) $invite['league_id']), $club, true)];
    }

    /** Odchod z ligy. Odchází-li správce, převezme ligu nejstarší admin/člen; prázdná liga se archivuje. */
    public function leave(int $leagueId, array $club): void
    {
        $league = $this->league($leagueId);
        $this->db->transaction(function () use ($league, $club): void {
            $leagueId = (int) $league['id'];
            $this->db->fetch('SELECT id FROM fantasy_leagues WHERE id = ? FOR UPDATE', [$leagueId]);
            $me = $this->db->fetch("SELECT * FROM fantasy_league_members WHERE league_id = ? AND club_id = ? AND status = 'ACTIVE'", [$leagueId, (int) $club['id']]) ?? throw FantasyException::notFound('V této lize nejsi.');
            $this->db->query("UPDATE fantasy_league_members SET status = 'LEFT', left_at = ?, role = 'MEMBER' WHERE id = ?", [Clock::nowSql(), (int) $me['id']]);
            if ($me['role'] === 'OWNER') {
                $next = $this->db->fetch("SELECT * FROM fantasy_league_members WHERE league_id = ? AND status = 'ACTIVE' ORDER BY role = 'ADMIN' DESC, joined_at, id LIMIT 1", [$leagueId]);
                if ($next === null) {
                    $this->db->query("UPDATE fantasy_leagues SET status = 'ARCHIVED' WHERE id = ?", [$leagueId]);
                } else {
                    $this->db->query("UPDATE fantasy_league_members SET role = 'OWNER' WHERE id = ?", [(int) $next['id']]);
                    $this->db->query('UPDATE fantasy_leagues SET owner_club_id = ? WHERE id = ?', [(int) $next['club_id'], $leagueId]);
                }
            }
            $this->audit->record('USER', (int) $club['user_id'], 'league.leave', 'league', $leagueId, ['role' => $me['role']], null);
        });
        $this->refreshStandings((int) $league['season_id']);
    }

    /** Vyřazení člena (správce nebo admin; správce vyřadit nejde). Vyřazený se kódem nevrátí, jen osobní pozvánkou. */
    public function removeMember(int $leagueId, array $club, int $targetClubId): void
    {
        $league = $this->league($leagueId);
        $this->requireRole($league, (int) $club['id'], ['OWNER', 'ADMIN']);
        $target = $this->db->fetch("SELECT * FROM fantasy_league_members WHERE league_id = ? AND club_id = ? AND status = 'ACTIVE'", [$leagueId, $targetClubId]) ?? throw FantasyException::notFound('Člen v lize není.');
        if ($target['role'] === 'OWNER' || $targetClubId === (int) $club['id']) {
            throw FantasyException::invalid('CANNOT_REMOVE', 'Správce ligy ani sebe vyřadit nejde.');
        }
        $this->db->query("UPDATE fantasy_league_members SET status = 'REMOVED', left_at = ? WHERE id = ?", [Clock::nowSql(), (int) $target['id']]);
        $this->audit->record('USER', (int) $club['user_id'], 'league.remove_member', 'league', $leagueId, ['club_id' => $targetClubId], null);
        $this->refreshStandings((int) $league['season_id']);
    }

    // ───────────────────────── Čtení ─────────────────────────

    /** Moje ligy a čekající osobní pozvánky. @return array{leagues: list<array<string, mixed>>, invites: list<array<string, mixed>>} */
    public function mine(int $userId, ?array $club, ?int $clubSeasonId, int $seasonId): array
    {
        $leagues = [];
        if ($club !== null) {
            foreach ($this->db->fetchAll(
                "SELECT lg.*, m.role, (SELECT COUNT(*) FROM fantasy_league_members x WHERE x.league_id = lg.id AND x.status = 'ACTIVE') members,
                        lb.leaderboard_rank, lb.previous_rank, lb.points
                 FROM fantasy_league_members m JOIN fantasy_leagues lg ON lg.id = m.league_id AND lg.status = 'ACTIVE' AND lg.season_id = ?
                 LEFT JOIN fantasy_leaderboards lb ON lb.season_id = lg.season_id AND lb.scope = 'LEAGUE' AND lb.scope_key = CAST(lg.id AS CHAR) AND lb.club_season_id = ?
                 WHERE m.club_id = ? AND m.status = 'ACTIVE' ORDER BY m.joined_at", [$seasonId, $clubSeasonId ?? 0, (int) $club['id']]
            ) as $r) {
                $leagues[] = self::summary($r) + ['my_role' => (string) $r['role'], 'my_rank' => $r['leaderboard_rank'] === null ? null : (int) $r['leaderboard_rank'],
                    'my_movement' => $r['previous_rank'] === null || $r['leaderboard_rank'] === null ? null : (int) $r['previous_rank'] - (int) $r['leaderboard_rank'],
                    'my_points' => $r['points'] === null ? 0.0 : (float) $r['points']];
            }
        }

        return ['leagues' => $leagues, 'invites' => $this->pendingInvites($userId, $seasonId)];
    }

    /** @return list<array<string, mixed>> */
    public function pendingInvites(int $userId, int $seasonId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['invite_id'], 'expires_at' => $r['invite_expires'], 'created_at' => (string) $r['invite_created'],
            'league' => self::summary($r), 'inviter' => ['club_id' => (int) $r['inviter_club_id'], 'name' => (string) $r['inviter_name']],
        ], $this->db->fetchAll(
            "SELECT lg.*, i.id invite_id, i.expires_at invite_expires, i.created_at invite_created, i.inviter_club_id, c.name inviter_name,
                    (SELECT COUNT(*) FROM fantasy_league_members x WHERE x.league_id = lg.id AND x.status = 'ACTIVE') members
             FROM fantasy_league_invites i JOIN fantasy_leagues lg ON lg.id = i.league_id AND lg.status = 'ACTIVE' AND lg.season_id = ?
             JOIN fantasy_clubs c ON c.id = i.inviter_club_id
             WHERE i.invitee_user_id = ? AND i.channel = 'USER' AND i.status = 'PENDING' AND (i.expires_at IS NULL OR i.expires_at >= ?)
             ORDER BY i.created_at DESC", [$seasonId, $userId, Clock::nowSql()]
        ));
    }

    /** Veřejné ligy s volným místem (hledání podle názvu). @return list<array<string, mixed>> */
    public function publicList(int $seasonId, string $query, int $page = 1): array
    {
        $q = mb_substr(Text::normalizeName(trim($query)), 0, 40);
        $params = [$seasonId];
        $where = '';
        if ($q !== '') {
            $where = ' AND lg.name_normalized LIKE ?';
            $params[] = '%' . addcslashes($q, '%_\\') . '%';
        }
        $params[] = 30;
        $params[] = (max(1, $page) - 1) * 30;

        return array_map([self::class, 'summary'], $this->db->fetchAll(
            "SELECT lg.*, COUNT(m.id) members FROM fantasy_leagues lg LEFT JOIN fantasy_league_members m ON m.league_id = lg.id AND m.status = 'ACTIVE'
             WHERE lg.season_id = ? AND lg.status = 'ACTIVE' AND lg.visibility = 'PUBLIC'$where
             GROUP BY lg.id HAVING members < lg.max_members ORDER BY members DESC, lg.id LIMIT ? OFFSET ?", $params
        ));
    }

    /**
     * Detail: info, pořadí (žebříček LEAGUE + členové zatím bez bodů), historie kol a kód pro členy.
     * Soukromou ligu vidí jen členové a pozvaní.
     *
     * @return array<string, mixed>
     */
    public function detail(int $leagueId, ?array $club, ?int $viewerUserId = null): array
    {
        $league = $this->league($leagueId);
        $clubId = $club === null ? 0 : (int) $club['id'];
        $me = $club === null ? null : $this->db->fetch("SELECT * FROM fantasy_league_members WHERE league_id = ? AND club_id = ? AND status = 'ACTIVE'", [$leagueId, $clubId]);
        $userId = $viewerUserId ?? ($club === null ? 0 : (int) $club['user_id']);
        $invited = $userId > 0 && $this->db->fetch("SELECT id FROM fantasy_league_invites WHERE league_id = ? AND invitee_user_id = ? AND status = 'PENDING'", [$leagueId, $userId]) !== null;
        if ($me === null && $league['visibility'] === 'PRIVATE' && !$invited) {
            throw FantasyException::notFound('Liga neexistuje.');
        }
        $seasonId = (int) $league['season_id'];
        $members = $this->db->fetchAll(
            "SELECT m.club_id, m.role, m.joined_at, c.name, c.emblem_code, c.primary_color, c.secondary_color, c.country_code, c.manager_level, c.logo_path, c.profile_visibility, cs.id cs_id
             FROM fantasy_league_members m JOIN fantasy_clubs c ON c.id = m.club_id
             LEFT JOIN fantasy_club_seasons cs ON cs.club_id = m.club_id AND cs.season_id = ?
             WHERE m.league_id = ? AND m.status = 'ACTIVE' ORDER BY m.joined_at", [$seasonId, $leagueId]
        );
        $board = $this->leaderboards->page($seasonId, 'LEAGUE', (string) $leagueId, 1, 500, null)['entries'];
        $seen = [];
        $roles = array_column($members, 'role', 'club_id');
        foreach ($board as &$e) {
            $seen[$e['club']['id']] = true;
            $e['role'] = $roles[$e['club']['id']] ?? 'MEMBER';
            $e['is_me'] = $e['club']['id'] === $clubId;
        }
        unset($e);
        // Kdo v lize je, ale body zatím nemá (nový člen, kolo ještě nebylo)
        foreach ($members as $m) {
            if (!isset($seen[(int) $m['club_id']])) {
                $board[] = ['rank' => null, 'previous_rank' => null, 'movement' => null, 'best_rank' => null, 'points' => 0.0, 'last_gameweek_points' => null, 'gameweeks_played' => 0,
                    'club' => ['id' => (int) $m['club_id'], 'name' => (string) $m['name'], 'emblem' => (string) $m['emblem_code'], 'primary_color' => (string) $m['primary_color'],
                        'secondary_color' => (string) $m['secondary_color'], 'country' => $m['country_code'], 'manager_level' => (int) $m['manager_level'],
                        'logo' => \App\Fantasy\Club\ClubLogos::url(['id' => $m['club_id'], 'logo_path' => $m['logo_path'], 'profile_visibility' => $m['profile_visibility']])],
                    'role' => (string) $m['role'], 'is_me' => (int) $m['club_id'] === $clubId];
            }
        }
        $isAdmin = $me !== null && in_array($me['role'], ['OWNER', 'ADMIN'], true);

        return self::summary($league + ['members' => count($members)]) + [
            'description' => $league['description'],
            'start_gameweek_sequence' => (int) $league['start_gameweek_sequence'],
            'max_members' => (int) $league['max_members'],
            'my_role' => $me === null ? null : (string) $me['role'],
            'is_member' => $me !== null,
            'invited' => $invited,
            // Kód sdílí členové; u soukromé ligy jen správci (ostatní můžou zvát kamarády osobně)
            'invite_code' => $me !== null && ($league['visibility'] === 'PUBLIC' || $isAdmin) ? (string) $league['invite_code'] : null,
            'can_manage' => $me !== null && $me['role'] === 'OWNER',
            'can_remove' => $isAdmin,
            'standings' => $board,
            'history' => $this->history($league, array_map('intval', array_filter(array_column($members, 'cs_id'))), $clubId),
            'head_to_head' => $league['type'] === 'HEAD_TO_HEAD' ? $this->headToHead($leagueId, $clubId) : null,
        ];
    }

    /** H2H tabulka, poslední/aktuální zápasy a moje zápasy. @return array<string, mixed> */
    private function headToHead(int $leagueId, int $clubId): array
    {
        $h2h = new HeadToHead($this->db);
        $fixtures = $h2h->fixtures($leagueId);
        $latest = $fixtures === [] ? null : $fixtures[0]['gameweek_id'];

        return [
            'standings' => array_map(static fn (array $r): array => $r + ['is_me' => ($r['club']['id'] ?? 0) === $clubId], $h2h->standings($leagueId)),
            'current' => array_values(array_filter($fixtures, static fn (array $f): bool => $f['gameweek_id'] === $latest)),
            'mine' => array_slice(array_values(array_filter($fixtures, static fn (array $f): bool => ($f['home']['id'] ?? 0) === $clubId || ($f['away']['id'] ?? 0) === $clubId)), 0, 10),
        ];
    }

    /**
     * Uzamčená sestava člena ligy pro kolo (až po uzávěrce; před ní se cizí sestavy neukazují).
     * Soukromí: NOBODY = nikdo, jinak spoluhráči z ligy ano.
     *
     * @return array<string, mixed>
     */
    public function memberLineup(int $leagueId, array $viewerClub, int $targetClubId, int $gameweekId): array
    {
        $league = $this->league($leagueId);
        $this->requireMember($league, (int) $viewerClub['id']);
        $target = $this->db->fetch("SELECT c.* FROM fantasy_league_members m JOIN fantasy_clubs c ON c.id = m.club_id WHERE m.league_id = ? AND m.club_id = ? AND m.status = 'ACTIVE'", [$leagueId, $targetClubId])
            ?? throw FantasyException::notFound('Člen v lize není.');
        if ($target['profile_visibility'] === 'NOBODY' && $targetClubId !== (int) $viewerClub['id']) {
            throw new FantasyException('PRIVATE_PROFILE', 'Manažer má sestavy skryté.', 403);
        }
        $gw = $this->db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ? AND season_id = ?', [$gameweekId, (int) $league['season_id']]) ?? throw FantasyException::notFound('Kolo neexistuje.');
        if (in_array($gw['status'], ['DRAFT', 'UPCOMING', 'OPEN'], true) && $targetClubId !== (int) $viewerClub['id']) {
            throw new FantasyException('BEFORE_DEADLINE', 'Cizí sestavy jsou vidět až po uzávěrce kola.', 403);
        }

        return ['club' => ['id' => $targetClubId, 'name' => (string) $target['name'], 'emblem' => (string) $target['emblem_code'], 'primary_color' => (string) $target['primary_color'],
            'logo' => \App\Fantasy\Club\ClubLogos::url($target, $targetClubId === (int) $viewerClub['id'])],
            'gameweek' => ['id' => $gameweekId, 'name' => (string) $gw['name'], 'status' => (string) $gw['status']]] + ShareCards::lineupOf($this->db, $targetClubId, $gameweekId);
    }

    // ───────────────────────── Interní ─────────────────────────

    /** @param array<string, mixed> $league */
    private function join(array $league, array $club, bool $viaPersonalInvite): array
    {
        $leagueId = (int) $league['id'];
        $clubId = (int) $club['id'];
        $this->db->transaction(function () use ($league, $leagueId, $clubId, $club, $viaPersonalInvite): void {
            $this->db->fetch('SELECT id FROM fantasy_leagues WHERE id = ? FOR UPDATE', [$leagueId]);
            if ($league['status'] !== 'ACTIVE') {
                throw FantasyException::notFound('Liga už není aktivní.');
            }
            $existing = $this->db->fetch('SELECT * FROM fantasy_league_members WHERE league_id = ? AND club_id = ?', [$leagueId, $clubId]);
            if ($existing !== null && $existing['status'] === 'ACTIVE') {
                throw FantasyException::conflict('ALREADY_MEMBER', 'V této lize už jsi.');
            }
            if ($existing !== null && $existing['status'] === 'REMOVED' && !$viaPersonalInvite) {
                throw new FantasyException('REMOVED_FROM_LEAGUE', 'Správce tě z ligy vyřadil. Vrátit se můžeš jen na jeho pozvánku.', 403);
            }
            $count = (int) $this->db->fetch("SELECT COUNT(*) c FROM fantasy_league_members WHERE league_id = ? AND status = 'ACTIVE'", [$leagueId])['c'];
            if ($count >= (int) $league['max_members']) {
                throw FantasyException::conflict('LEAGUE_FULL', 'Liga je plná.');
            }
            $this->assertJoinLimit($clubId, (int) $league['season_id']);
            if ($existing !== null) {
                $this->db->query("UPDATE fantasy_league_members SET status = 'ACTIVE', role = 'MEMBER', joined_at = ?, left_at = NULL WHERE id = ?", [Clock::nowSql(), (int) $existing['id']]);
            } else {
                $this->db->insert('fantasy_league_members', ['league_id' => $leagueId, 'club_id' => $clubId, 'role' => 'MEMBER', 'joined_at' => Clock::nowSql()]);
            }
            $this->db->query("UPDATE fantasy_league_invites SET status = 'ACCEPTED', responded_at = ? WHERE league_id = ? AND invitee_user_id = ? AND channel = 'USER' AND status = 'PENDING'", [Clock::nowSql(), $leagueId, (int) $club['user_id']]);
            $this->audit->record('USER', (int) $club['user_id'], 'league.join', 'league', $leagueId, null, ['club_id' => $clubId]);
        });
        $this->refreshStandings((int) $league['season_id']);

        return $this->detail($leagueId, $club);
    }

    /** Výsledky lig po kolech: vítěz kola v lize a moje body (jen kola od startu ligy). @return list<array<string, mixed>> */
    private function history(array $league, array $clubSeasonIds, int $myClubId): array
    {
        if ($clubSeasonIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($clubSeasonIds), '?'));
        $rows = $this->db->fetchAll(
            "SELECT g.id gameweek_id, g.sequence, g.name, g.status, p.total_points, p.status points_status, c.id club_id, c.name club_name
             FROM fantasy_club_gameweek_points p JOIN fantasy_gameweeks g ON g.id = p.gameweek_id AND g.competition = 'MAIN' AND g.status <> 'CANCELLED'
             JOIN fantasy_gameweek_lineups l ON l.id = p.lineup_id AND l.is_valid = 1
             JOIN fantasy_club_seasons cs ON cs.id = p.club_season_id JOIN fantasy_clubs c ON c.id = cs.club_id
             WHERE g.season_id = ? AND g.sequence >= ? AND p.club_season_id IN ($in) ORDER BY g.sequence DESC, p.total_points DESC, c.id",
            [(int) $league['season_id'], (int) $league['start_gameweek_sequence'], ...$clubSeasonIds]
        );
        $out = [];
        foreach ($rows as $r) {
            $gid = (int) $r['gameweek_id'];
            if (!isset($out[$gid])) {
                $out[$gid] = ['gameweek_id' => $gid, 'sequence' => (int) $r['sequence'], 'name' => (string) $r['name'], 'final' => $r['points_status'] === 'FINAL',
                    'winner' => ['club_id' => (int) $r['club_id'], 'name' => (string) $r['club_name'], 'points' => (float) $r['total_points']], 'my_points' => null, 'entries' => 0];
            }
            $out[$gid]['entries']++;
            $out[$gid]['final'] = $out[$gid]['final'] && $r['points_status'] === 'FINAL';
            if ((int) $r['club_id'] === $myClubId) {
                $out[$gid]['my_points'] = (float) $r['total_points'];
            }
        }

        return array_values($out);
    }

    private function refreshStandings(int $seasonId): void
    {
        // Pořadí lig se přepočítá s globálním žebříčkem (fronta, jednou za okno 1 min)
        $this->queue->enqueue('update_leaderboards', 's:' . $seasonId, ['season_id' => $seasonId], 3, 'update_leaderboards|league|' . $seasonId . '|' . intdiv(Clock::now()->getTimestamp(), 60));
    }

    private function assertJoinLimit(int $clubId, int $seasonId): void
    {
        $n = (int) $this->db->fetch("SELECT COUNT(*) c FROM fantasy_league_members m JOIN fantasy_leagues lg ON lg.id = m.league_id AND lg.status = 'ACTIVE' AND lg.season_id = ? WHERE m.club_id = ? AND m.status = 'ACTIVE'", [$seasonId, $clubId])['c'];
        if ($n >= $this->settings->int('league_max_joined')) {
            throw FantasyException::conflict('JOIN_LIMIT', 'Být můžeš nejvýš v ' . $this->settings->int('league_max_joined') . ' ligách.');
        }
    }

    /** První kolo sezóny, které se ještě nezamklo (liga od něj začíná počítat). */
    public function firstStartableSequence(int $seasonId): int
    {
        $placeholders = implode(',', array_fill(0, count(self::STARTABLE), '?'));
        $r = $this->db->fetch("SELECT MIN(sequence) s FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status IN ($placeholders)", [$seasonId, ...self::STARTABLE]);
        if ($r !== null && $r['s'] !== null) {
            return (int) $r['s'];
        }

        return (int) ($this->db->fetch("SELECT COALESCE(MAX(sequence), 0) + 1 s FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN'", [$seasonId])['s'] ?? 1);
    }

    /** @return array<string, mixed> */
    private function league(int $id): array
    {
        $l = $this->db->fetch("SELECT * FROM fantasy_leagues WHERE id = ? AND status = 'ACTIVE'", [$id]);

        return $l ?? throw FantasyException::notFound('Liga neexistuje.');
    }

    private function requireMember(array $league, int $clubId): array
    {
        return $this->db->fetch("SELECT * FROM fantasy_league_members WHERE league_id = ? AND club_id = ? AND status = 'ACTIVE'", [(int) $league['id'], $clubId])
            ?? throw new FantasyException('NOT_A_MEMBER', 'V této lize nejsi.', 403);
    }

    /** @param list<string> $roles */
    private function requireRole(array $league, int $clubId, array $roles): void
    {
        $m = $this->requireMember($league, $clubId);
        if (!in_array($m['role'], $roles, true)) {
            throw new FantasyException('LEAGUE_FORBIDDEN', 'Tohle může jen správce ligy.', 403);
        }
    }

    /** @return array{0: string, 1: ?string, 2: string, 3: string} */
    private function validated(array $input, int $level): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($input['name'] ?? '')));
        $len = mb_strlen($name);
        if ($len < self::NAME_MIN || $len > self::NAME_MAX || !preg_match("/^[\\p{L}\\p{N} .'&!\\-]+$/u", $name)) {
            throw FantasyException::invalid('INVALID_NAME', 'Název ligy: ' . self::NAME_MIN . '–' . self::NAME_MAX . ' znaků (písmena, číslice, mezery a . \' & ! -).');
        }
        $description = trim((string) preg_replace('/[ \t]+/u', ' ', (string) ($input['description'] ?? '')));
        if (mb_strlen($description) > 280) {
            throw FantasyException::invalid('INVALID_DESCRIPTION', 'Popis ligy může mít nejvýš 280 znaků.');
        }
        $logo = (string) ($input['logo'] ?? 'bullseye');
        if (!EmblemCatalog::isSelectable($logo, $level)) {
            throw FantasyException::invalid('INVALID_EMBLEM', 'Tento emblém není k dispozici.');
        }
        $visibility = strtoupper((string) ($input['visibility'] ?? 'PRIVATE'));
        if (!in_array($visibility, ['PUBLIC', 'PRIVATE'], true)) {
            throw FantasyException::invalid('INVALID_VISIBILITY', 'Liga je veřejná, nebo soukromá.');
        }

        return [$name, $description === '' ? null : $description, $logo, $visibility];
    }

    /** @param array<string, mixed> $r */
    public static function summary(array $r): array
    {
        return ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'logo' => (string) ($r['logo_code'] ?? 'bullseye'), 'visibility' => (string) $r['visibility'],
            'type' => (string) $r['type'], 'members' => (int) ($r['members'] ?? 0), 'start_gameweek_sequence' => (int) $r['start_gameweek_sequence']];
    }

    private static function code(): string
    {
        $out = '';
        for ($i = 0; $i < 8; $i++) {
            $out .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $out;
    }
}
