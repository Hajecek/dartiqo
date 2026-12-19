<?php

declare(strict_types=1);

namespace App\Fantasy\Admin;

use App\Fantasy\Fantasy;
use App\Fantasy\Gameweek\GameweekEngine;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Money;
use App\Fantasy\Support\Text;

/**
 * Admin Fantasy Control Center – herní část (sezóny, kola, hráči a ceny, bodování, opravy výsledků, kluby, ligy, audit).
 *
 * Zásady:
 *  - každý zásah jde do fantasy_audit_logs (kdo, co, před/po, důvod); nouzové zásahy vyžadují důvod,
 *  - uzamčená pravidla se nikdy tiše nemění: kolo má po otevření vlastní snímek pravidel (fantasy_gameweek_rules),
 *    sezóna svůj rules_json; nová verze bodování / cena / nastavení platí až pro kola otevřená později,
 *  - body, odměny a ceny počítají enginy; administrace jen spouští jejich bezpečné (idempotentní) přepočty,
 *  - výsledky se neopravují „potichu“: každá oprava zvýší revizi zápasu a zapíše pro_data_revisions.
 */
final class GameAdmin
{
    public const AUDIT_PER_PAGE = 50;
    private const EDITABLE_GW = ['DRAFT', 'UPCOMING'];

    public function __construct(private readonly Fantasy $f)
    {
    }

    // ───────────────────────── Dashboard ─────────────────────────

    /** @return array<string, mixed> */
    public function dashboard(): array
    {
        $db = $this->f->db;
        $season = $this->season();
        $sid = $season === null ? 0 : (int) $season['id'];
        $current = $sid === 0 ? null : $db->fetch(
            "SELECT * FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status IN ('OPEN', 'LOCKED', 'IN_PROGRESS', 'VERIFYING', 'SUSPENDED') ORDER BY sequence LIMIT 1", [$sid]
        ) ?? $db->fetch("SELECT * FROM fantasy_gameweeks WHERE season_id = ? AND competition = 'MAIN' AND status IN ('UPCOMING', 'DRAFT') ORDER BY sequence LIMIT 1", [$sid]);
        $recent = $sid === 0 ? [] : array_map('intval', array_column($db->fetchAll(
            "SELECT id FROM fantasy_gameweeks WHERE season_id = ? AND status IN ('LOCKED', 'IN_PROGRESS', 'VERIFYING', 'COMPLETED') ORDER BY sequence DESC LIMIT 3", [$sid]
        ), 'id'));
        $active = $recent === [] ? 0 : (int) $db->fetch(
            'SELECT COUNT(DISTINCT club_season_id) c FROM fantasy_gameweek_lineups WHERE is_valid = 1 AND status <> \'VOID\' AND gameweek_id IN (' . implode(',', $recent) . ')'
        )['c'];
        $clubSeasons = (int) ($db->fetch('SELECT COUNT(*) c FROM fantasy_club_seasons WHERE season_id = ?', [$sid])['c'] ?? 0);
        $last24 = Clock::now()->modify('-24 hours')->format('Y-m-d H:i:s');

        return [
            'season' => $season,
            'current' => $current,
            'managers' => (int) $db->fetch("SELECT COUNT(*) c FROM fantasy_clubs WHERE status = 'ACTIVE'")['c'],
            'club_seasons' => $clubSeasons,
            'active_clubs' => $active,
            'gameweeks' => array_column($db->fetchAll('SELECT status, COUNT(*) n FROM fantasy_gameweeks WHERE season_id = ? GROUP BY status', [$sid]), 'n', 'status'),
            'matches' => [
                'finished' => (int) $db->fetch("SELECT COUNT(*) c FROM pro_matches WHERE status = 'FINISHED'")['c'],
                'verified' => (int) $db->fetch("SELECT COUNT(*) c FROM pro_matches WHERE status = 'FINISHED' AND verification_status = 'VERIFIED'")['c'],
                'unverified' => (int) $db->fetch("SELECT COUNT(*) c FROM pro_matches WHERE status = 'FINISHED' AND verification_status <> 'VERIFIED'")['c'],
            ],
            'cron' => [
                'last' => $db->fetch('SELECT * FROM fantasy_cron_runs ORDER BY id DESC LIMIT 1'),
                'failed_24h' => (int) $db->fetch("SELECT COUNT(*) c FROM fantasy_sync_jobs WHERE status IN ('FAILED', 'DEAD') AND updated_at >= ?", [$last24])['c'],
                'queued' => (int) $db->fetch("SELECT COUNT(*) c FROM fantasy_sync_jobs WHERE status IN ('QUEUED', 'RETRY')")['c'],
                'paused' => $this->f->settings->bool('automation_paused'),
            ],
            'openai' => ['available' => $this->f->openAiClient()->available(), 'month' => $this->f->usage->month(), 'month_pct' => $this->f->usage->monthPct(),
                'budget' => $this->f->settings->float('monthly_budget_usd')],
            'review' => (int) $db->fetch("SELECT COUNT(*) c FROM fantasy_data_review_queue WHERE status = 'PENDING'")['c'],
            'budget_distribution' => $this->budgetDistribution($sid),
            'popular' => $this->popular($sid, $clubSeasons, 10),
            'game_open' => $this->f->settings->bool('game_open'),
            'entry_lists' => (new \App\Fantasy\Data\EntryLists($this->f->db))->pending(),
        ];
    }

    /**
     * Rozdělení celkové hodnoty klubů (hotovost + tržní hodnota sestavy) do pásem po £10M.
     *
     * @return list<array{label: string, count: int}>
     */
    public function budgetDistribution(int $seasonId): array
    {
        $rows = $this->f->db->fetchAll(
            'SELECT cs.id, cs.cash + COALESCE((SELECT SUM(pp.price) FROM fantasy_squads s JOIN fantasy_squad_players sp ON sp.squad_id = s.id
                    JOIN fantasy_player_prices pp ON pp.player_id = sp.player_id AND pp.season_id = cs.season_id WHERE s.club_season_id = cs.id), 0) value
             FROM fantasy_club_seasons cs WHERE cs.season_id = ?', [$seasonId]
        );
        $buckets = [];
        foreach ($rows as $r) {
            $b = intdiv(max(0, (int) $r['value']), 10_000_000);
            $buckets[$b] = ($buckets[$b] ?? 0) + 1;
        }
        ksort($buckets);
        $out = [];
        foreach ($buckets as $b => $n) {
            $out[] = ['label' => '£' . ($b * 10) . '–' . ($b * 10 + 10) . 'M', 'count' => $n];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function popular(int $seasonId, int $clubSeasons, int $limit): array
    {
        return array_map(static fn (array $r): array => $r + ['pct' => $clubSeasons > 0 ? round(100 * (int) $r['n'] / $clubSeasons, 1) : 0.0], $this->f->db->fetchAll(
            'SELECT p.id, p.display_name, pp.category_code, pp.price, COUNT(*) n FROM fantasy_squad_players sp JOIN fantasy_squads s ON s.id = sp.squad_id
             JOIN fantasy_club_seasons cs ON cs.id = s.club_season_id AND cs.season_id = ? JOIN pro_players p ON p.id = sp.player_id
             LEFT JOIN fantasy_player_prices pp ON pp.player_id = p.id AND pp.season_id = cs.season_id
             GROUP BY p.id, p.display_name, pp.category_code, pp.price ORDER BY n DESC, p.display_name LIMIT ' . max(1, $limit), [$seasonId]
        ));
    }

    // ───────────────────────── Sezóny ─────────────────────────

    /** @return list<array<string, mixed>> */
    public function seasons(): array
    {
        return $this->f->db->fetchAll(
            'SELECT s.*, (SELECT COUNT(*) FROM fantasy_gameweeks g WHERE g.season_id = s.id) gameweeks,
                    (SELECT COUNT(*) FROM fantasy_club_seasons c WHERE c.season_id = s.id) clubs
             FROM fantasy_seasons s ORDER BY s.pro_season DESC, s.id DESC'
        );
    }

    public function createSeason(int $adminId, string $code, string $name, int $proSeason, string $startsOn, string $endsOn): array
    {
        if (mb_strlen(trim($name)) < 3 || $proSeason < 2000 || $proSeason > 2100) {
            throw FantasyException::invalid('INVALID_SEASON', 'Vyplň název (aspoň 3 znaky) a rok profesionální sezóny.');
        }

        return $this->f->seasons->create(strtoupper(trim($code)), trim($name), $proSeason, $startsOn === '' ? null : $startsOn, $endsOn === '' ? null : $endsOn, $adminId);
    }

    public function seasonStatus(int $adminId, int $seasonId, string $status, string $reason): void
    {
        $this->requireReason($reason);
        $this->f->seasons->setStatus($seasonId, strtoupper($status), $adminId, $reason);
        if (strtoupper($status) === 'FINISHED') {
            $this->finishSeason($adminId, $seasonId);
        }
    }

    /**
     * Konec sezóny: trofeje sezóny, postupy a sestupy divizí, vítězové H2H lig. Idempotentní (lze spustit znovu po opravě výsledků).
     *
     * @return array<string, mixed>
     */
    public function finishSeason(int $adminId, int $seasonId): array
    {
        $season = $this->f->seasons->find($seasonId);
        if (!in_array($season['status'], ['FINISHED', 'ARCHIVED'], true)) {
            throw FantasyException::conflict('SEASON_NOT_FINISHED', 'Trofeje sezóny se udělují až po jejím ukončení.');
        }
        $xp = new \App\Fantasy\Club\ManagerXp($this->f->db);
        $trophies = new \App\Fantasy\Progression\TrophyEngine($this->f->db, $xp);
        $out = $trophies->season($seasonId);
        $out['divisions'] = (new \App\Fantasy\Community\Divisions($this->f->db))->finish($seasonId, $trophies);
        $h2h = (new \App\Fantasy\Community\HeadToHead($this->f->db))->champions($seasonId);
        foreach ($h2h as $leagueId => $clubIds) {
            $trophies->reconcile($seasonId, 'H2H_CHAMPION', 'league:' . $leagueId, $clubIds, 'Vítěz Head-to-Head ligy');
        }
        $out['h2h_champions'] = count($h2h);
        $this->f->audit->record('ADMIN', $adminId, 'season.finish', 'season', $seasonId, null, $out);

        return $out;
    }

    // ───────────────────────── Herní kola ─────────────────────────

    /** @return array<string, mixed> */
    public function gameweeks(?int $seasonId): array
    {
        $season = $seasonId ? $this->f->seasons->find($seasonId) : $this->season();
        if ($season === null) {
            return ['season' => null, 'gameweeks' => [], 'free_tournaments' => [], 'seasons' => $this->seasons()];
        }
        $sid = (int) $season['id'];
        $gws = $this->f->db->fetchAll(
            'SELECT g.*, r.rules_hash, r.locked_at rules_locked_at, sr.version rule_version,
                    (SELECT COUNT(*) FROM fantasy_gameweek_lineups l WHERE l.gameweek_id = g.id AND l.is_valid = 1 AND l.status <> \'VOID\') lineups
             FROM fantasy_gameweeks g LEFT JOIN fantasy_gameweek_rules r ON r.gameweek_id = g.id LEFT JOIN fantasy_scoring_rules sr ON sr.id = r.scoring_rule_id
             WHERE g.season_id = ? ORDER BY g.sequence', [$sid]
        );
        $ts = [];
        foreach ($this->f->db->fetchAll(
            'SELECT gt.gameweek_id, t.id, t.name, t.category, t.start_date, t.end_date, t.status, t.verification_status FROM fantasy_gameweek_tournaments gt
             JOIN pro_tournaments t ON t.id = gt.tournament_id JOIN fantasy_gameweeks g ON g.id = gt.gameweek_id WHERE g.season_id = ? ORDER BY t.start_date', [$sid]
        ) as $t) {
            $ts[(int) $t['gameweek_id']][] = $t;
        }
        foreach ($gws as &$g) {
            $g['tournaments'] = $ts[(int) $g['id']] ?? [];
            $g['transitions'] = GameweekEngine::TRANSITIONS[(string) $g['status']] ?? [];
        }
        unset($g);

        return ['season' => $season, 'gameweeks' => $gws, 'seasons' => $this->seasons(), 'free_tournaments' => $this->freeTournaments((int) $season['pro_season'])];
    }

    /** Detail kola: připravenost, startovní listiny po turnajích, snímek pravidel. @return array<string, mixed> */
    public function gameweek(int $id): array
    {
        $gw = $this->f->gameweeks()->find($id);
        $entries = $this->f->db->fetchAll(
            'SELECT t.id, t.name, t.start_date, e.status, e.verification_status, COUNT(e.id) n FROM fantasy_gameweek_tournaments gt
             JOIN pro_tournaments t ON t.id = gt.tournament_id LEFT JOIN pro_tournament_entries e ON e.tournament_id = t.id
             WHERE gt.gameweek_id = ? GROUP BY t.id, t.name, t.start_date, e.status, e.verification_status ORDER BY t.start_date', [$id]
        );
        $byT = [];
        foreach ($entries as $e) {
            $tid = (int) $e['id'];
            $byT[$tid] ??= ['id' => $tid, 'name' => (string) $e['name'], 'counts' => [], 'pending' => 0];
            if ($e['status'] !== null) {
                $byT[$tid]['counts'][] = ['status' => (string) $e['status'], 'verification' => (string) $e['verification_status'], 'n' => (int) $e['n']];
                if (in_array($e['verification_status'], ['PENDING', 'PROVISIONAL', 'MANUAL_REVIEW'], true)) {
                    $byT[$tid]['pending'] += (int) $e['n'];
                }
            }
        }
        $rules = $this->f->db->fetch('SELECT * FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [$id]);

        return ['gameweek' => $gw, 'readiness' => $this->f->readiness()->check($id), 'entry_lists' => array_values($byT),
            'rules' => $rules === null ? null : ['json' => json_decode((string) $rules['rules_json'], true), 'hash' => $rules['rules_hash'], 'locked_at' => $rules['locked_at']],
            'transitions' => GameweekEngine::TRANSITIONS[(string) $gw['status']] ?? []];
    }

    /**
     * Nové kolo (DRAFT) z ověřených turnajů, které ještě nepatří do žádného kola. Kolo musí navazovat na poslední kolo sezóny.
     *
     * @param list<int> $tournamentIds
     */
    public function createGameweek(int $adminId, int $seasonId, string $name, array $tournamentIds, string $profile, ?string $special = null): int
    {
        // Samostatná soutěž (Premier League Fantasy): jen ověřené turnaje kategorie PREMIER_LEAGUE, vlastní řada pořadí
        $special = $special === null || $special === '' ? null : strtoupper($special);
        if ($special !== null && $special !== \App\Fantasy\Special\PremierLeagueFantasy::CODE) {
            throw FantasyException::invalid('INVALID_COMPETITION', 'Neznámá samostatná soutěž.');
        }
        $competition = $special === null ? 'MAIN' : 'SPECIAL';
        $season = $this->f->seasons->find($seasonId);
        $name = trim($name);
        $profile = strtoupper($profile);
        if (mb_strlen($name) < 3 || !in_array($profile, ['BASIC', 'ADVANCED'], true)) {
            throw FantasyException::invalid('INVALID_GAMEWEEK', 'Vyplň název kola a bodovací profil.');
        }
        $tournamentIds = array_values(array_unique(array_filter(array_map('intval', $tournamentIds))));
        if ($tournamentIds === []) {
            throw FantasyException::invalid('NO_TOURNAMENTS', 'Vyber aspoň jeden turnaj.');
        }
        $in = implode(',', array_fill(0, count($tournamentIds), '?'));
        $ts = $this->f->db->fetchAll("SELECT * FROM pro_tournaments WHERE id IN ($in)", $tournamentIds);
        if (count($ts) !== count($tournamentIds)) {
            throw FantasyException::notFound('Některý turnaj neexistuje.');
        }
        foreach ($ts as $t) {
            if ($special !== null) {
                if ((int) $t['season'] !== (int) $season['pro_season'] || $t['category'] !== 'PREMIER_LEAGUE' || $t['verification_status'] !== 'VERIFIED') {
                    throw FantasyException::invalid('TOURNAMENT_NOT_ELIGIBLE', $t['name'] . ': do Premier League Fantasy patří jen ověřený večer Premier League této sezóny.');
                }
                continue;
            }
            if ((int) $t['season'] !== (int) $season['pro_season'] || !(int) $t['fantasy_eligible']) {
                throw FantasyException::invalid('TOURNAMENT_NOT_ELIGIBLE', $t['name'] . ': nepatří do sezóny nebo není pro Fantasy povolený.');
            }
        }
        if ($this->f->db->fetch("SELECT 1 FROM fantasy_gameweek_tournaments WHERE tournament_id IN ($in) LIMIT 1", $tournamentIds) !== null) {
            throw FantasyException::conflict('TOURNAMENT_TAKEN', 'Některý turnaj už patří do jiného kola.');
        }
        $first = min(array_map(static fn (array $t): string => (string) ($t['start_date'] ?? '9999-12-31'), $ts));
        $later = $this->f->db->fetch(
            "SELECT g.name FROM fantasy_gameweeks g JOIN fantasy_gameweek_tournaments gt ON gt.gameweek_id = g.id JOIN pro_tournaments t ON t.id = gt.tournament_id
             WHERE g.season_id = ? AND g.competition = ? AND g.status <> 'CANCELLED' AND t.start_date > ? LIMIT 1", [$seasonId, $competition, $first]
        );
        if ($later !== null) {
            throw FantasyException::conflict('OUT_OF_ORDER', 'Kolo musí navazovat na poslední kolo sezóny (' . $later['name'] . ' začíná později).');
        }

        return $this->f->db->transaction(function () use ($adminId, $seasonId, $name, $profile, $ts, $special, $competition): int {
            // Hlavní kola 1, 2, 3…; samostatné soutěže od 1001 – nikdy se nemíchají do okna rotace hlavní hry
            $base = $special === null ? 0 : \App\Fantasy\Special\PremierLeagueFantasy::SEQUENCE_BASE;
            $seq = (int) $this->f->db->fetch('SELECT GREATEST(COALESCE(MAX(sequence), 0), ?) + 1 s FROM fantasy_gameweeks WHERE season_id = ? AND competition = ?', [$base, $seasonId, $competition])['s'];
            $id = $this->f->db->insert('fantasy_gameweeks', ['season_id' => $seasonId, 'sequence' => $seq, 'name' => mb_substr($name, 0, 120), 'status' => 'DRAFT', 'scoring_profile' => $profile,
                'competition' => $competition, 'special_code' => $special]);
            foreach ($ts as $t) {
                $this->f->db->insert('fantasy_gameweek_tournaments', ['gameweek_id' => $id, 'tournament_id' => (int) $t['id'], 'is_major' => $t['category'] === 'MAJOR' ? 1 : 0]);
            }
            $this->f->audit->record('ADMIN', $adminId, 'gameweek.create', 'gameweek', $id, null, ['name' => $name, 'sequence' => $seq, 'profile' => $profile, 'competition' => $special ?? 'MAIN', 'tournaments' => array_column($ts, 'id')]);

            return $id;
        });
    }

    /** Úprava kola jen ve stavu DRAFT / UPCOMING (po otevření má kolo zafixovaná pravidla a nemění se). */
    public function updateGameweek(int $adminId, int $id, string $name, string $profile): void
    {
        $gw = $this->f->gameweeks()->find($id);
        if (!in_array($gw['status'], self::EDITABLE_GW, true)) {
            throw FantasyException::conflict('GAMEWEEK_LOCKED', 'Kolo ve stavu ' . $gw['status'] . ' má zafixovaná pravidla – upravit jde jen DRAFT nebo UPCOMING.');
        }
        $profile = strtoupper($profile);
        if (mb_strlen(trim($name)) < 3 || !in_array($profile, ['BASIC', 'ADVANCED'], true)) {
            throw FantasyException::invalid('INVALID_GAMEWEEK', 'Vyplň název kola a bodovací profil.');
        }
        $new = ['name' => mb_substr(trim($name), 0, 120), 'scoring_profile' => $profile];
        $this->f->db->update('fantasy_gameweeks', $new, 'id = :wid', ['wid' => $id]);
        $this->f->audit->record('ADMIN', $adminId, 'gameweek.update', 'gameweek', $id, ['name' => $gw['name'], 'scoring_profile' => $gw['scoring_profile']], $new);
    }

    /** Odebrání turnaje z kola (jen DRAFT / UPCOMING; kolo musí mít aspoň jeden turnaj). */
    public function removeTournament(int $adminId, int $gameweekId, int $tournamentId): void
    {
        $gw = $this->f->gameweeks()->find($gameweekId);
        if (!in_array($gw['status'], self::EDITABLE_GW, true)) {
            throw FantasyException::conflict('GAMEWEEK_LOCKED', 'Turnaje jde měnit jen u kola DRAFT nebo UPCOMING.');
        }
        $n = (int) $this->f->db->fetch('SELECT COUNT(*) c FROM fantasy_gameweek_tournaments WHERE gameweek_id = ?', [$gameweekId])['c'];
        if ($n <= 1) {
            throw FantasyException::conflict('LAST_TOURNAMENT', 'Kolo musí mít aspoň jeden turnaj. Zruš raději celé kolo.');
        }
        $this->f->db->query('DELETE FROM fantasy_gameweek_tournaments WHERE gameweek_id = ? AND tournament_id = ?', [$gameweekId, $tournamentId]);
        if ($gw['status'] === 'UPCOMING') {
            // Termíny kola se přepočítají z ověřených turnajů
            $this->f->db->query("UPDATE fantasy_gameweeks SET status = 'DRAFT' WHERE id = ?", [$gameweekId]);
            $this->f->gameweeks()->publish($gameweekId, 'ADMIN', $adminId);
        }
        $this->f->audit->record('ADMIN', $adminId, 'gameweek.remove_tournament', 'gameweek', $gameweekId, ['tournament_id' => $tournamentId], null);
    }

    /**
     * Přechod kola. publish/open/lock/settle jdou přes engine (stejné kontroly jako CRON); ostatní stavy
     * (SUSPENDED, POSTPONED, CANCELLED, návrat ze SUSPENDED) jen s důvodem.
     */
    public function gameweekAction(int $adminId, int $id, string $action, string $reason): string
    {
        $e = $this->f->gameweeks();
        switch ($action) {
            case 'publish':
                $e->publish($id, 'ADMIN', $adminId);

                return 'Kolo zveřejněno (UPCOMING); termíny spočítány z ověřených turnajů.';
            case 'open':
                $e->open($id, 'ADMIN', $adminId, trim($reason) === '' ? null : $reason);

                return 'Kolo otevřeno: snímek cen a pravidel je zafixovaný.';
            case 'lock':
                $e->lock($id, 'ADMIN', $adminId);

                return 'Kolo uzamčeno, sestavy zafixované.';
            case 'settle':
                $e->settle($id, 'ADMIN', $adminId);

                return 'Kolo uzavřeno: finální body, odměny, ceny a žebříčky.';
            default:
                $to = strtoupper($action);
                $this->requireReason($reason);
                $e->adminStatus($id, $to, $adminId, $reason);

                return 'Stav kola změněn na ' . $to . '.';
        }
    }

    /** Bezpečný přepočet bodů kola (idempotentní; u uzavřeného kola revize a oprava odměn). */
    public function rescore(int $adminId, int $gameweekId, string $reason): array
    {
        $this->requireReason($reason);
        $before = $this->f->db->fetch('SELECT COUNT(*) n, COALESCE(SUM(total_points), 0) s FROM fantasy_club_gameweek_points WHERE gameweek_id = ?', [$gameweekId]);
        $r = $this->f->gameweeks()->score($gameweekId);
        $after = $this->f->db->fetch('SELECT COUNT(*) n, COALESCE(SUM(total_points), 0) s FROM fantasy_club_gameweek_points WHERE gameweek_id = ?', [$gameweekId]);
        $this->f->audit->record('ADMIN', $adminId, 'gameweek.rescore', 'gameweek', $gameweekId, ['lineups' => (int) $before['n'], 'points_sum' => (float) $before['s']],
            ['lineups' => (int) $after['n'], 'points_sum' => (float) $after['s'], 'final' => (bool) ($r['final'] ?? false)], $reason);
        $this->f->queue->enqueue('update_leaderboards', 's:' . (int) $this->f->gameweeks()->find($gameweekId)['season_id'], ['gameweek_id' => $gameweekId], 2);

        return $r;
    }

    /** Schválení startovní listiny: potvrzené záznamy turnaje → VERIFIED (ruční ověření se zdrojem). */
    public function approveEntryList(int $adminId, int $tournamentId, string $note): int
    {
        $t = $this->f->db->fetch('SELECT * FROM pro_tournaments WHERE id = ?', [$tournamentId]) ?? throw FantasyException::notFound('Turnaj neexistuje.');
        if (trim($note) === '') {
            // Potvrzení jedním klikem: do auditu se zapíše, odkud listina je
            $from = $this->f->db->fetch('SELECT GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR \', \') s FROM pro_tournament_entries e JOIN pro_data_sources s ON s.id = e.source_id WHERE e.tournament_id = ?', [$tournamentId])['s'];
            $note = $from === null ? '' : 'Potvrzeno v administraci, zdroj listiny: ' . $from;
        }
        $this->requireReason($note, 'Listina nemá uvedený zdroj. Napiš, podle čeho ji schvaluješ.');

        $n = $this->f->db->transaction(function () use ($adminId, $tournamentId, $note): int {
            $rows = $this->f->db->fetchAll("SELECT id, status, verification_status FROM pro_tournament_entries WHERE tournament_id = ? AND verification_status IN ('PENDING', 'PROVISIONAL', 'MANUAL_REVIEW') FOR UPDATE", [$tournamentId]);
            foreach ($rows as $r) {
                // Kdo je na potvrzené listině, hraje; odhlášení a neúčast zůstávají
                $status = $r['status'] === 'UNCONFIRMED' ? 'CONFIRMED' : (string) $r['status'];
                $this->f->db->query("UPDATE pro_tournament_entries SET status = ?, verification_status = 'VERIFIED' WHERE id = ?", [$status, (int) $r['id']]);
                $this->f->db->insert('pro_data_revisions', ['entity_type' => 'ENTRY', 'entity_id' => (int) $r['id'], 'revision' => 1, 'change_kind' => 'VERIFY',
                    'before_json' => Text::json(['status' => $r['status'], 'verification_status' => $r['verification_status']]), 'after_json' => Text::json(['status' => $status, 'verification_status' => 'VERIFIED', 'method' => 'ADMIN']),
                    'reason' => mb_substr($note, 0, 500), 'actor' => 'ADMIN', 'actor_user_id' => $adminId]);
            }

            return count($rows);
        });
        $this->f->audit->record('ADMIN', $adminId, 'entry_list.approve', 'tournament', $tournamentId, null, ['verified' => $n, 'tournament' => $t['name']], $note);
        // Otevřená kola s tímto turnajem: dostupnost hráčů podle schválené listiny (ceny se nemění)
        foreach ($this->f->db->fetchAll("SELECT g.id FROM fantasy_gameweek_tournaments gt JOIN fantasy_gameweeks g ON g.id = gt.gameweek_id WHERE gt.tournament_id = ? AND g.status = 'OPEN'", [$tournamentId]) as $g) {
            $this->f->gameweeks()->refreshAvailability((int) $g['id']);
        }

        return $n;
    }

    // ───────────────────────── Hráči, kategorie a ceny ─────────────────────────

    /** @return array<string, mixed> */
    public function players(string $query, string $category, int $page = 1): array
    {
        $season = $this->season();
        $sid = $season === null ? 0 : (int) $season['id'];
        $where = ['1 = 1'];
        $params = [$sid, $sid];
        if (trim($query) !== '') {
            $where[] = 'p.display_name LIKE ?';
            $params[] = '%' . addcslashes(trim($query), '%_\\') . '%';
        }
        if ($category !== '') {
            $where[] = 'pp.category_code = ?';
            $params[] = strtoupper($category);
        }
        $per = 50;
        $rows = $this->f->db->fetchAll(
            'SELECT p.id, p.display_name, p.country_code, p.status, pp.category_code, pp.price,
                    (SELECT COUNT(*) FROM fantasy_squad_players sp JOIN fantasy_squads s ON s.id = sp.squad_id JOIN fantasy_club_seasons cs ON cs.id = s.club_season_id AND cs.season_id = ? WHERE sp.player_id = p.id) owners
             FROM pro_players p JOIN fantasy_player_prices pp ON pp.player_id = p.id AND pp.season_id = ?
             WHERE ' . implode(' AND ', $where) . ' ORDER BY pp.price DESC, p.display_name LIMIT ' . $per . ' OFFSET ' . ((max(1, $page) - 1) * $per), $params
        );

        return ['season' => $season, 'players' => $rows, 'categories' => $this->f->categories->categories(), 'query' => $query, 'category' => $category, 'page' => max(1, $page)];
    }

    /** Výpočet ceny hráče: uložené výpočty enginu (faktory, index, změna) a historie cen. @return array<string, mixed> */
    public function player(int $playerId): array
    {
        $season = $this->season();
        $sid = $season === null ? 0 : (int) $season['id'];
        $p = $this->f->db->fetch('SELECT p.*, pp.price, pp.category_code FROM pro_players p LEFT JOIN fantasy_player_prices pp ON pp.player_id = p.id AND pp.season_id = ? WHERE p.id = ?', [$sid, $playerId])
            ?? throw FantasyException::notFound('Hráč neexistuje.');

        return [
            'player' => $p,
            'calculations' => $this->f->db->fetchAll('SELECT c.*, g.name gameweek_name FROM fantasy_price_calculations c LEFT JOIN fantasy_gameweeks g ON g.id = c.after_gameweek_id WHERE c.season_id = ? AND c.player_id = ? ORDER BY c.id DESC LIMIT 20', [$sid, $playerId]),
            'history' => $this->f->db->fetchAll('SELECT h.*, g.name gameweek_name FROM fantasy_player_price_history h LEFT JOIN fantasy_gameweeks g ON g.id = h.gameweek_id WHERE h.season_id = ? AND h.player_id = ? ORDER BY h.id DESC LIMIT 30', [$sid, $playerId]),
            'categories' => $this->f->db->fetchAll('SELECT * FROM fantasy_player_category_history WHERE season_id = ? AND player_id = ? ORDER BY id DESC LIMIT 10', [$sid, $playerId]),
            'weights' => \App\Fantasy\Scoring\PriceEngine::WEIGHTS,
        ];
    }

    /**
     * Ruční úprava ceny (nouzový zásah s důvodem). Platí od dalšího otevřeného kola – otevřené kolo nakupuje
     * za svůj snímek a vlastněné hráče to neovlivní zpětně (nákupní cena zůstává).
     */
    public function setPrice(int $adminId, int $playerId, float $millions, string $reason): int
    {
        $this->requireReason($reason);
        $season = $this->season() ?? throw FantasyException::conflict('NO_SEASON', 'Není aktivní sezóna.');
        $sid = (int) $season['id'];
        $new = (int) round($millions * 4) * 250_000;
        if ($new !== Money::clampPrice($new)) {
            throw FantasyException::invalid('PRICE_OUT_OF_RANGE', 'Cena musí být v mezích £3–40M.');
        }
        $row = $this->f->db->fetch('SELECT price FROM fantasy_player_prices WHERE season_id = ? AND player_id = ?', [$sid, $playerId]) ?? throw FantasyException::notFound('Hráč nemá v sezóně cenu.');
        $old = (int) $row['price'];
        if ($old === $new) {
            return $new;
        }
        $this->f->db->transaction(function () use ($sid, $playerId, $old, $new, $reason, $adminId): void {
            $this->f->db->query('UPDATE fantasy_player_prices SET price = ? WHERE season_id = ? AND player_id = ?', [$new, $sid, $playerId]);
            $this->f->db->insert('fantasy_player_price_history', ['season_id' => $sid, 'player_id' => $playerId, 'gameweek_id' => null, 'old_price' => $old, 'new_price' => $new,
                'change_amount' => $new - $old, 'kind' => 'ADMIN', 'reason' => mb_substr('Admin: ' . $reason, 0, 255)]);
            $this->f->audit->record('ADMIN', $adminId, 'price.set', 'player', $playerId, ['price' => $old], ['price' => $new], $reason);
        });

        return $new;
    }

    /** Přepočet kategorií podle žebříčku k datu (čtvrtletně nebo podle admin období). */
    public function recategorize(int $adminId, string $rankingAsOf, string $reason): array
    {
        $this->requireReason($reason);
        $season = $this->season() ?? throw FantasyException::conflict('NO_SEASON', 'Není aktivní sezóna.');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rankingAsOf)) {
            throw FantasyException::invalid('INVALID_DATE', 'Datum žebříčku ve formátu YYYY-MM-DD.');
        }
        $r = $this->f->categories->categorizeSeason((int) $season['id'], $rankingAsOf, Clock::now()->format('Y-m-d'), null, 'Admin: ' . $reason);
        $this->f->audit->record('ADMIN', $adminId, 'categories.recalculate', 'season', (int) $season['id'], null, $r, $reason);

        return $r;
    }

    // ───────────────────────── Bodovací pravidla ─────────────────────────

    /** @return array<string, mixed> */
    public function scoringRules(): array
    {
        $rules = $this->f->db->fetchAll(
            'SELECT r.*, (SELECT COUNT(*) FROM fantasy_gameweek_rules g WHERE g.scoring_rule_id = r.id) gameweeks FROM fantasy_scoring_rules r ORDER BY r.profile, r.version DESC'
        );

        return ['rules' => $rules];
    }

    /** Nová verze profilu jako DRAFT. Platná pravidla se nemění; aktivace platí jen pro kola otevřená později. */
    public function createRuleVersion(int $adminId, string $profile, string $json, string $notes): int
    {
        $profile = strtoupper($profile);
        if (!in_array($profile, ['BASIC', 'ADVANCED'], true)) {
            throw FantasyException::invalid('INVALID_PROFILE', 'Profil je BASIC nebo ADVANCED.');
        }
        $rules = self::validateRules($json);
        $version = (int) $this->f->db->fetch('SELECT COALESCE(MAX(version), 0) + 1 v FROM fantasy_scoring_rules WHERE code = ?', [$profile])['v'];
        $id = $this->f->db->insert('fantasy_scoring_rules', ['code' => $profile, 'version' => $version, 'profile' => $profile, 'rules_json' => Text::json($rules),
            'status' => 'DRAFT', 'notes' => mb_substr(trim($notes), 0, 500) ?: null, 'created_by_user_id' => $adminId]);
        $this->f->audit->record('ADMIN', $adminId, 'scoring_rule.create', 'scoring_rule', $id, null, ['profile' => $profile, 'version' => $version, 'rules' => $rules], $notes);

        return $id;
    }

    /** Aktivace DRAFT verze: předchozí ACTIVE téhož profilu → RETIRED. Uzamčená kola si drží svůj snímek. */
    public function activateRule(int $adminId, int $ruleId, string $reason): void
    {
        $this->requireReason($reason);
        $this->f->db->transaction(function () use ($adminId, $ruleId, $reason): void {
            $r = $this->f->db->fetch('SELECT * FROM fantasy_scoring_rules WHERE id = ? FOR UPDATE', [$ruleId]) ?? throw FantasyException::notFound('Verze neexistuje.');
            if ($r['status'] !== 'DRAFT') {
                throw FantasyException::conflict('NOT_DRAFT', 'Aktivovat jde jen koncept (DRAFT).');
            }
            $prev = $this->f->db->fetch("SELECT id, version FROM fantasy_scoring_rules WHERE profile = ? AND status = 'ACTIVE'", [$r['profile']]);
            $this->f->db->query("UPDATE fantasy_scoring_rules SET status = 'RETIRED' WHERE profile = ? AND status = 'ACTIVE'", [$r['profile']]);
            $this->f->db->query("UPDATE fantasy_scoring_rules SET status = 'ACTIVE' WHERE id = ?", [$ruleId]);
            $this->f->audit->record('ADMIN', $adminId, 'scoring_rule.activate', 'scoring_rule', $ruleId, $prev === null ? null : ['active_version' => (int) $prev['version']],
                ['active_version' => (int) $r['version'], 'profile' => $r['profile']], $reason);
        });
    }

    public function deleteRuleDraft(int $adminId, int $ruleId): void
    {
        $r = $this->f->db->fetch('SELECT * FROM fantasy_scoring_rules WHERE id = ?', [$ruleId]) ?? throw FantasyException::notFound('Verze neexistuje.');
        if ($r['status'] !== 'DRAFT') {
            throw FantasyException::conflict('NOT_DRAFT', 'Smazat jde jen koncept; použité verze zůstávají kvůli dohledatelnosti.');
        }
        $this->f->db->query('DELETE FROM fantasy_scoring_rules WHERE id = ?', [$ruleId]);
        $this->f->audit->record('ADMIN', $adminId, 'scoring_rule.delete_draft', 'scoring_rule', $ruleId, ['version' => (int) $r['version'], 'profile' => $r['profile']], null);
    }

    /**
     * Kontrola struktury bodovacích pravidel (bez ní engine pravidla nepoužije).
     *
     * @return array<string, mixed>
     */
    public static function validateRules(string $json): array
    {
        $rules = json_decode($json, true);
        if (!is_array($rules)) {
            throw FantasyException::invalid('INVALID_JSON', 'Pravidla nejsou platný JSON.');
        }
        $events = $rules['events'] ?? null;
        if (!is_array($events) || $events === []) {
            throw FantasyException::invalid('INVALID_RULES', 'Chybí „events“ (událost → body).');
        }
        foreach (['MATCH_WIN', 'MATCH_LOSS', 'LEG_WON'] as $k) {
            if (!array_key_exists($k, $events)) {
                throw FantasyException::invalid('INVALID_RULES', 'Chybí základní událost ' . $k . '.');
            }
        }
        foreach ($events as $k => $v) {
            if (!is_string($k) || !preg_match('/^[A-Z0-9_]{2,32}$/', $k) || !is_int($v) && !is_float($v) || abs((float) $v) > 100) {
                throw FantasyException::invalid('INVALID_RULES', 'Událost ' . $k . ': body musí být číslo v rozsahu −100 až 100.');
            }
        }
        $n = $rules['normalization'] ?? null;
        if (!is_array($n) || !isset($n['reference_best_of_legs'], $n['min_factor'], $n['max_factor'])
            || (float) $n['min_factor'] <= 0 || (float) $n['max_factor'] < (float) $n['min_factor'] || (int) $n['reference_best_of_legs'] < 1) {
            throw FantasyException::invalid('INVALID_RULES', 'Normalizace: reference_best_of_legs ≥ 1 a 0 < min_factor ≤ max_factor.');
        }
        $m = (float) ($rules['major_multiplier'] ?? 1.0);
        if ($m < 1.0 || $m > 3.0) {
            throw FantasyException::invalid('INVALID_RULES', 'major_multiplier musí být 1–3.');
        }
        foreach ((array) ($rules['average_bands'] ?? []) as $b) {
            if (!is_array($b) || !isset($b['event'], $b['min']) || !array_key_exists((string) $b['event'], $events)) {
                throw FantasyException::invalid('INVALID_RULES', 'Pásma průměru musí odkazovat na existující událost.');
            }
        }

        return $rules;
    }

    // ───────────────────────── Výsledky ─────────────────────────

    /** @return array<string, mixed> */
    public function matches(int $tournamentId, string $filter): array
    {
        $tournaments = $this->f->db->fetchAll(
            "SELECT t.id, t.name, t.start_date FROM pro_tournaments t WHERE t.id IN (SELECT tournament_id FROM fantasy_gameweek_tournaments) ORDER BY t.start_date DESC LIMIT 60"
        );
        $where = $tournamentId > 0 ? 'm.tournament_id = ?' : '1 = 1';
        $params = $tournamentId > 0 ? [$tournamentId] : [];
        if ($filter === 'unverified') {
            $where .= " AND m.status = 'FINISHED' AND m.verification_status <> 'VERIFIED'";
        }
        $rows = $this->f->db->fetchAll(
            "SELECT m.*, a.display_name a_name, b.display_name b_name, t.name tournament_name FROM pro_matches m JOIN pro_tournaments t ON t.id = m.tournament_id
             JOIN pro_players a ON a.id = m.player_a_id LEFT JOIN pro_players b ON b.id = m.player_b_id
             WHERE $where ORDER BY m.scheduled_at DESC, m.round_order DESC, m.id DESC LIMIT 100", $params
        );

        return ['tournaments' => $tournaments, 'matches' => $rows, 'tournament_id' => $tournamentId, 'filter' => $filter];
    }

    /**
     * Oprava výsledku: nová revize zápasu (pro_data_revisions CORRECTION), ruční ověření se zdrojem a přepočet bodů
     * všech kol s tímto turnajem. U uzavřených kol přepočet opraví i odměny (engine).
     *
     * @param array<string, mixed> $in legs_a, legs_b, sets_a, sets_b, winner, result_type
     */
    public function correctMatch(int $adminId, int $matchId, array $in, string $note): int
    {
        $this->requireReason($note, 'Napiš zdroj opravy (URL / poznámka).');
        $num = static fn (string $k): ?int => isset($in[$k]) && $in[$k] !== '' ? max(0, min(99, (int) $in[$k])) : null;
        $winner = strtoupper((string) ($in['winner'] ?? ''));
        $type = strtoupper((string) ($in['result_type'] ?? 'PLAYED'));
        if (!in_array($winner, ['PLAYER_A', 'PLAYER_B'], true) || !in_array($type, ['PLAYED', 'WALKOVER', 'BYE', 'RETIREMENT'], true)) {
            throw FantasyException::invalid('INVALID_RESULT', 'Vyber vítěze a typ výsledku.');
        }
        $new = ['legs_a' => $num('legs_a'), 'legs_b' => $num('legs_b'), 'sets_a' => $num('sets_a'), 'sets_b' => $num('sets_b'), 'winner' => $winner, 'result_type' => $type];
        if ($type === 'PLAYED') {
            if ($new['legs_a'] === null || $new['legs_b'] === null) {
                throw FantasyException::invalid('INVALID_RESULT', 'U odehraného zápasu vyplň legy obou hráčů.');
            }
            $byLegs = $new['sets_a'] !== null && $new['sets_b'] !== null ? $new['sets_a'] <=> $new['sets_b'] : $new['legs_a'] <=> $new['legs_b'];
            if ($byLegs === 0 || ($byLegs > 0) !== ($winner === 'PLAYER_A')) {
                throw FantasyException::invalid('INVALID_RESULT', 'Vítěz neodpovídá skóre.');
            }
        } else {
            $new['legs_a'] = $new['legs_b'] = $new['sets_a'] = $new['sets_b'] = null;
        }

        $tournamentId = $this->f->db->transaction(function () use ($adminId, $matchId, $new, $note): int {
            $m = $this->f->db->fetch('SELECT * FROM pro_matches WHERE id = ? FOR UPDATE', [$matchId]) ?? throw FantasyException::notFound('Zápas neexistuje.');
            if ($m['player_b_id'] === null && $new['result_type'] !== 'BYE') {
                throw FantasyException::invalid('INVALID_RESULT', 'Zápas bez soupeře může být jen BYE.');
            }
            $old = array_intersect_key($m, $new) + ['verification_status' => $m['verification_status'], 'revision' => (int) $m['revision']];
            $rev = (int) $m['revision'] + 1;
            $now = Clock::nowSql();
            $this->f->db->update('pro_matches', $new + ['status' => 'FINISHED', 'revision' => $rev, 'verification_status' => 'VERIFIED', 'verification_method' => 'ADMIN',
                'verified_at' => $now, 'finished_at' => $m['finished_at'] ?? $now, 'content_hash' => hash('sha256', Text::json($new + ['rev' => $rev]))], 'id = :wid', ['wid' => $matchId]);
            $this->f->db->insert('pro_data_revisions', ['entity_type' => 'MATCH', 'entity_id' => $matchId, 'revision' => $rev, 'change_kind' => 'CORRECTION',
                'before_json' => Text::json($old), 'after_json' => Text::json($new + ['verification_status' => 'VERIFIED', 'method' => 'ADMIN']),
                'reason' => mb_substr($note, 0, 500), 'actor' => 'ADMIN', 'actor_user_id' => $adminId]);
            $this->f->db->query("UPDATE fantasy_data_review_queue SET status = 'RESOLVED', resolution = ?, resolved_by_user_id = ?, resolved_at = ? WHERE entity_type = 'MATCH' AND entity_id = ? AND status = 'PENDING'",
                ['Opraveno ručně: ' . mb_substr($note, 0, 400), $adminId, $now, $matchId]);
            $this->f->audit->record('ADMIN', $adminId, 'match.correct', 'match', $matchId, $old, $new + ['revision' => $rev], $note);

            return (int) $m['tournament_id'];
        });
        $this->f->queue->enqueue('calculate_fantasy_points', 't:' . $tournamentId, ['tournament_id' => $tournamentId, 'reason' => 'admin_correction'], 1, 'admin_correction|' . $matchId . '|' . Clock::nowSql());

        return $tournamentId;
    }

    // ───────────────────────── Kluby, přestupy, ligy ─────────────────────────

    /** @return array<string, mixed> */
    public function clubs(string $query): array
    {
        $season = $this->season();
        $params = [$season === null ? 0 : (int) $season['id']];
        $where = "c.status = 'ACTIVE'";
        if (trim($query) !== '') {
            $where .= ' AND (c.name LIKE ? OR c.id = ? OR c.user_id = ?)';
            $params[] = '%' . addcslashes(trim($query), '%_\\') . '%';
            $params[] = (int) $query;
            $params[] = (int) $query;
        }

        return ['clubs' => $this->f->db->fetchAll(
            "SELECT c.*, cs.id cs_id, cs.cash, cs.total_points, cs.global_rank, cs.gameweeks_played FROM fantasy_clubs c
             LEFT JOIN fantasy_club_seasons cs ON cs.club_id = c.id AND cs.season_id = ? WHERE $where ORDER BY cs.total_points DESC, c.id LIMIT 100", $params
        ), 'query' => $query, 'transfers' => $this->transfers(null, 30)];
    }

    /** @return array<string, mixed> */
    public function club(int $clubId): array
    {
        $club = $this->f->db->fetch('SELECT * FROM fantasy_clubs WHERE id = ?', [$clubId]) ?? throw FantasyException::notFound('Klub neexistuje.');
        $seasons = $this->f->db->fetchAll('SELECT cs.*, s.name season_name FROM fantasy_club_seasons cs JOIN fantasy_seasons s ON s.id = cs.season_id WHERE cs.club_id = ? ORDER BY cs.id DESC', [$clubId]);
        $csIds = array_map('intval', array_column($seasons, 'id')) ?: [0];
        $in = implode(',', $csIds);

        return [
            'club' => $club,
            'seasons' => $seasons,
            'squad' => $this->f->db->fetchAll("SELECT sp.*, p.display_name FROM fantasy_squads s JOIN fantasy_squad_players sp ON sp.squad_id = s.id JOIN pro_players p ON p.id = sp.player_id WHERE s.club_season_id IN ($in) ORDER BY sp.slot_code"),
            'transfers' => $this->transfers($csIds, 30),
            'wallet' => $this->f->db->fetchAll("SELECT * FROM fantasy_wallet_transactions WHERE club_season_id IN ($in) ORDER BY id DESC LIMIT 30"),
            'points' => $this->f->db->fetchAll("SELECT p.*, g.name gameweek_name FROM fantasy_club_gameweek_points p JOIN fantasy_gameweeks g ON g.id = p.gameweek_id WHERE p.club_season_id IN ($in) ORDER BY g.sequence DESC LIMIT 20"),
            'leagues' => $this->f->db->fetchAll("SELECT lg.id, lg.name, m.role, m.status FROM fantasy_league_members m JOIN fantasy_leagues lg ON lg.id = m.league_id WHERE m.club_id = ? ORDER BY m.joined_at DESC", [$clubId]),
        ];
    }

    /** @param list<int>|null $clubSeasonIds @return list<array<string, mixed>> */
    public function transfers(?array $clubSeasonIds, int $limit): array
    {
        $where = $clubSeasonIds === null ? '1 = 1' : 't.club_season_id IN (' . implode(',', array_map('intval', $clubSeasonIds ?: [0])) . ')';

        return $this->f->db->fetchAll(
            "SELECT t.*, c.name club_name, c.id club_id, ps.display_name sold_name, pb.display_name bought_name, g.name gameweek_name
             FROM fantasy_transfers t JOIN fantasy_club_seasons cs ON cs.id = t.club_season_id JOIN fantasy_clubs c ON c.id = cs.club_id
             LEFT JOIN pro_players ps ON ps.id = t.sold_player_id LEFT JOIN pro_players pb ON pb.id = t.bought_player_id LEFT JOIN fantasy_gameweeks g ON g.id = t.gameweek_id
             WHERE $where ORDER BY t.id DESC LIMIT " . max(1, $limit)
        );
    }

    /** @return list<array<string, mixed>> */
    public function leagues(string $query): array
    {
        $params = [];
        $where = '1 = 1';
        if (trim($query) !== '') {
            $where = '(lg.name LIKE ? OR lg.invite_code = ?)';
            $params = ['%' . addcslashes(trim($query), '%_\\') . '%', strtoupper(trim($query))];
        }

        return $this->f->db->fetchAll(
            "SELECT lg.*, c.name owner_name, (SELECT COUNT(*) FROM fantasy_league_members m WHERE m.league_id = lg.id AND m.status = 'ACTIVE') members
             FROM fantasy_leagues lg LEFT JOIN fantasy_clubs c ON c.id = lg.owner_club_id WHERE $where ORDER BY lg.status, members DESC, lg.id DESC LIMIT 100", $params
        );
    }

    /** Archivace ligy (např. nevhodný název) – členství zůstává v historii, liga zmizí z výpisů. */
    public function archiveLeague(int $adminId, int $leagueId, string $reason): void
    {
        $this->requireReason($reason);
        $lg = $this->f->db->fetch('SELECT * FROM fantasy_leagues WHERE id = ?', [$leagueId]) ?? throw FantasyException::notFound('Liga neexistuje.');
        if ($lg['status'] === 'ARCHIVED') {
            return;
        }
        $this->f->db->query("UPDATE fantasy_leagues SET status = 'ARCHIVED' WHERE id = ?", [$leagueId]);
        $this->f->db->query("UPDATE fantasy_league_invites SET status = 'REVOKED', responded_at = ? WHERE league_id = ? AND status = 'PENDING'", [Clock::nowSql(), $leagueId]);
        $this->f->audit->record('ADMIN', $adminId, 'league.archive', 'league', $leagueId, ['status' => $lg['status'], 'name' => $lg['name']], ['status' => 'ARCHIVED'], $reason);
    }

    // ───────────────────────── Karty, rotace, žebříčky ─────────────────────────

    /** @return array<string, mixed> */
    public function gameRules(): array
    {
        $season = $this->season();
        $sid = $season === null ? 0 : (int) $season['id'];

        return [
            'season' => $season,
            'season_rules' => $season === null ? null : json_decode((string) $season['rules_json'], true),
            'chips' => $this->f->db->fetchAll(
                "SELECT ch.*, (SELECT COUNT(*) FROM fantasy_chip_usage u JOIN fantasy_club_seasons cs ON cs.id = u.club_season_id AND cs.season_id = ? WHERE u.chip_code = ch.code AND u.status IN ('LOCKED', 'CONSUMED')) used
                 FROM fantasy_chips ch ORDER BY ch.sort_order", [$sid]
            ),
            'roles' => $this->f->db->fetchAll('SELECT * FROM fantasy_roles ORDER BY 1'),
            'rotation' => $this->f->db->fetchAll(
                "SELECT p.display_name, u.player_id, COUNT(*) uses, COUNT(DISTINCT u.club_id) clubs FROM fantasy_player_usage u JOIN pro_players p ON p.id = u.player_id
                 WHERE u.season_id = ? AND u.status IN ('RESERVED', 'CONSUMED')
                 GROUP BY u.player_id, p.display_name ORDER BY uses DESC LIMIT 15", [$sid]
            ),
            'settings_groups' => ['Přestupy', 'Rotace', 'Ekonomika', 'Herní kola', 'Komunita'],
        ];
    }

    /** Zapnutí / vypnutí karty: platí jen pro nové aktivace, už aktivované karty doběhnou podle svých pravidel. */
    public function toggleChip(int $adminId, string $code, bool $active, string $reason): void
    {
        $this->requireReason($reason);
        $this->f->db->transaction(function () use ($adminId, $code, $active, $reason): void {
            $this->setChip($adminId, $code, $active, $reason);
            if ($active) {
                $this->f->clubs->grantMissingChips();
            }
        });
    }

    private function setChip(int $adminId, string $code, bool $active, string $reason): void
    {
        $chip = $this->f->db->fetch('SELECT * FROM fantasy_chips WHERE code = ?', [$code]) ?? throw FantasyException::notFound('Karta neexistuje.');
        $this->f->db->query('UPDATE fantasy_chips SET is_active = ? WHERE code = ?', [$active ? 1 : 0, $code]);
        $this->f->audit->record('ADMIN', $adminId, 'chip.' . ($active ? 'enable' : 'disable'), 'chip', null, ['code' => $code, 'is_active' => (int) $chip['is_active']], ['code' => $code, 'is_active' => $active ? 1 : 0], $reason);
    }

    public function rebuildLeaderboards(int $adminId): array
    {
        $season = $this->season() ?? throw FantasyException::conflict('NO_SEASON', 'Není aktivní sezóna.');
        $r = $this->f->leaderboards->rebuild((int) $season['id']);
        $this->f->audit->record('ADMIN', $adminId, 'leaderboards.rebuild', 'season', (int) $season['id'], null, $r);

        return $r;
    }

    // ───────────────────────── Audit ─────────────────────────

    /** @param array{actor?: string, action?: string, entity?: string, entity_id?: int|string, page?: int|string} $filters @return array<string, mixed> */
    public function audit(array $filters): array
    {
        $where = [];
        $params = [];
        if (in_array($filters['actor'] ?? '', ['SYSTEM', 'ADMIN', 'USER'], true)) {
            $where[] = 'actor_type = ?';
            $params[] = $filters['actor'];
        }
        if (($filters['action'] ?? '') !== '') {
            $where[] = 'action LIKE ?';
            $params[] = addcslashes((string) $filters['action'], '%_\\') . '%';
        }
        if (($filters['entity'] ?? '') !== '') {
            $where[] = 'entity_type = ?';
            $params[] = (string) $filters['entity'];
        }
        if ((int) ($filters['entity_id'] ?? 0) > 0) {
            $where[] = 'entity_id = ?';
            $params[] = (int) $filters['entity_id'];
        }
        $page = max(1, (int) ($filters['page'] ?? 1));
        $sql = 'FROM fantasy_audit_logs' . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where));
        $total = (int) $this->f->db->fetch('SELECT COUNT(*) c ' . $sql, $params)['c'];

        return [
            'rows' => $this->f->db->fetchAll('SELECT * ' . $sql . ' ORDER BY id DESC LIMIT ' . self::AUDIT_PER_PAGE . ' OFFSET ' . (($page - 1) * self::AUDIT_PER_PAGE), $params),
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / self::AUDIT_PER_PAGE)),
            'filters' => $filters,
            'entities' => array_column($this->f->db->fetchAll('SELECT DISTINCT entity_type FROM fantasy_audit_logs ORDER BY entity_type'), 'entity_type'),
        ];
    }

    // ───────────────────────── Pomocné ─────────────────────────

    /** @return list<array<string, mixed>> */
    private function freeTournaments(int $proSeason): array
    {
        return $this->f->db->fetchAll(
            "SELECT t.id, t.name, t.category, t.start_date, t.end_date, t.verification_status FROM pro_tournaments t
             WHERE t.season = ? AND t.fantasy_eligible = 1 AND t.status NOT IN ('CANCELLED')
               AND NOT EXISTS (SELECT 1 FROM fantasy_gameweek_tournaments gt WHERE gt.tournament_id = t.id) ORDER BY t.start_date LIMIT 80", [$proSeason]
        );
    }

    /** Aktivní sezóna, jinak poslední nearchivovaná (příprava nové sezóny ve stavu DRAFT/UPCOMING). @return array<string, mixed>|null */
    private function season(): ?array
    {
        return $this->f->seasons->current()
            ?? $this->f->db->fetch("SELECT * FROM fantasy_seasons WHERE status <> 'ARCHIVED' ORDER BY FIELD(status, 'UPCOMING', 'DRAFT', 'FINISHED'), id DESC LIMIT 1");
    }

    private function requireReason(string $reason, string $message = 'Uveď důvod zásahu (aspoň 5 znaků) – zapíše se do auditu.'): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw FantasyException::invalid('REASON_REQUIRED', $message);
        }
    }
}
