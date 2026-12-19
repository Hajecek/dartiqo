<?php

declare(strict_types=1);

namespace App\Fantasy\Gameweek;

use App\Core\Database;
use App\Fantasy\Automation\JobQueue;
use App\Fantasy\Club\ManagerXp;
use App\Fantasy\Community\Divisions;
use App\Fantasy\Community\HeadToHead;
use App\Fantasy\Progression\MissionEngine;
use App\Fantasy\Progression\TrophyEngine;
use App\Fantasy\Special\PremierLeagueFantasy;
use App\Fantasy\Data\GameweekReadiness;
use App\Fantasy\FantasySettings;
use App\Fantasy\Scoring\LeaderboardService;
use App\Fantasy\Scoring\PriceEngine;
use App\Fantasy\Scoring\RewardEngine;
use App\Fantasy\Scoring\ScoringEngine;
use App\Fantasy\Support\Audit;
use App\Fantasy\Support\Clock;
use App\Fantasy\Support\FantasyException;
use App\Fantasy\Support\Text;
use App\Fantasy\Tactical\PlayerIntelligence;
use App\Fantasy\Tactical\Positions;
use App\Fantasy\Tactical\PositionScoring;
use App\Fantasy\Team\TeamService;

/**
 * Gameweek Engine – stavový automat herního kola:
 *   DRAFT → UPCOMING → OPEN → LOCKED → IN_PROGRESS → VERIFYING → COMPLETED (+ POSTPONED, CANCELLED, SUSPENDED).
 *
 * - UPCOMING (publish): termíny z ověřeného kalendáře, uzávěrka = první zápas − 30 min (bez známého času
 *   zápasu konzervativně půlnoc místního času dne startu − 30 min), měsíc žebříčku, násobič Majoru.
 * - OPEN: jen když GameweekReadiness pustí (ověřený termín, ověřená listina, platný tým v rozpočtu);
 *   zafixují se pravidla (hash) a cenový snapshot – během kola se publikované ceny nemění.
 * - LOCKED: po uzávěrce (server) se uzamknou sestavy všech klubů, rezervují nasazení a karty.
 * - IN_PROGRESS → VERIFYING → COMPLETED podle turnajů; COMPLETED až z ověřených dat
 *   (finální body, rotace, odměny, ceny, žebříčky – každý krok idempotentní).
 * - Výjimka importPast(): kola odehraná před otevřením sezóny jdou z DRAFT rovnou do COMPLETED/IN_PROGRESS bez sestav a odměn.
 */
final class GameweekEngine
{
    public const TRANSITIONS = [
        'DRAFT' => ['UPCOMING', 'CANCELLED'],
        'UPCOMING' => ['OPEN', 'POSTPONED', 'CANCELLED', 'DRAFT'],
        'OPEN' => ['LOCKED', 'POSTPONED', 'CANCELLED', 'SUSPENDED'],
        'LOCKED' => ['IN_PROGRESS', 'SUSPENDED', 'CANCELLED'],
        'IN_PROGRESS' => ['VERIFYING', 'SUSPENDED'],
        'VERIFYING' => ['COMPLETED', 'SUSPENDED'],
        'SUSPENDED' => ['OPEN', 'LOCKED', 'IN_PROGRESS', 'VERIFYING', 'CANCELLED'],
        'POSTPONED' => ['UPCOMING', 'CANCELLED'],
        'COMPLETED' => [],
        'CANCELLED' => [],
    ];

    public function __construct(
        private readonly Database $db,
        private readonly FantasySettings $settings,
        private readonly Audit $audit,
        private readonly JobQueue $queue,
        private readonly GameweekReadiness $readiness,
        private readonly TeamService $teams,
        private readonly ScoringEngine $scoring,
        private readonly RewardEngine $rewards,
        private readonly PriceEngine $prices,
        private readonly LeaderboardService $leaderboards,
    ) {
    }

    private function special(): PremierLeagueFantasy
    {
        return new PremierLeagueFantasy($this->db);
    }

    private function trophies(): TrophyEngine
    {
        return new TrophyEngine($this->db, new ManagerXp($this->db));
    }

    private static function isSpecial(array $gw): bool
    {
        return ($gw['competition'] ?? 'MAIN') === 'SPECIAL';
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        return $this->db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ?', [$id]) ?? throw FantasyException::notFound('Herní kolo neexistuje.');
    }

    private function move(array $gw, string $to, string $actor, ?int $userId, ?string $reason, array $extra = []): array
    {
        $from = (string) $gw['status'];
        if (!in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            throw FantasyException::conflict('INVALID_TRANSITION', 'Kolo nejde převést ze stavu ' . $from . ' do ' . $to . '.');
        }
        $n = $this->db->query('UPDATE fantasy_gameweeks SET status = ?, status_reason = ?' . implode('', array_map(static fn (string $k): string => ', ' . $k . ' = ?', array_keys($extra))) . ' WHERE id = ? AND status = ?',
            [$to, $reason === null ? null : mb_substr($reason, 0, 255), ...array_values($extra), (int) $gw['id'], $from])->rowCount();
        if ($n === 0) {
            throw FantasyException::conflict('GAMEWEEK_CHANGED', 'Stav kola se mezitím změnil.');
        }
        $this->audit->record($actor, $userId, 'gameweek.' . strtolower($to), 'gameweek', (int) $gw['id'], ['status' => $from], ['status' => $to] + $extra, $reason);

        return $this->find((int) $gw['id']);
    }

    // ───────────────────────── Přechody ─────────────────────────

    /** DRAFT → UPCOMING: časy z ověřeného kalendáře. */
    public function publish(int $gwId, string $actor = 'SYSTEM', ?int $userId = null): array
    {
        $gw = $this->find($gwId);
        $ts = $this->db->fetchAll('SELECT t.* FROM fantasy_gameweek_tournaments gt JOIN pro_tournaments t ON t.id = gt.tournament_id WHERE gt.gameweek_id = ? ORDER BY t.start_date', [$gwId]);
        if ($ts === []) {
            throw FantasyException::conflict('NO_TOURNAMENTS', 'Kolo nemá turnaje.');
        }
        foreach ($ts as $t) {
            if ($t['start_date'] === null || $t['end_date'] === null || $t['verification_status'] !== 'VERIFIED') {
                throw FantasyException::conflict('DATES_NOT_VERIFIED', $t['name'] . ': termín není ověřený – termíny se nedomýšlejí.');
            }
        }

        return $this->move($gw, 'UPCOMING', $actor, $userId, null, $this->timing($ts, !self::isSpecial($gw) && $this->seasonMode((int) $gw['season_id']) === Positions::MODE ? (int) $gw['sequence'] : null));
    }

    /** Zveřejněné, ještě neotevřené kolo: přepočet časů po upřesnění kalendáře nebo začátku prvního zápasu. Otevřené kolo má uzávěrku zafixovanou. */
    public function retime(int $gwId): bool
    {
        $gw = $this->find($gwId);
        $ts = $this->db->fetchAll('SELECT t.* FROM fantasy_gameweek_tournaments gt JOIN pro_tournaments t ON t.id = gt.tournament_id WHERE gt.gameweek_id = ? ORDER BY t.start_date', [$gwId]);
        if ($gw['status'] !== 'UPCOMING' || $ts === [] || array_filter($ts, static fn (array $t): bool => $t['start_date'] === null || $t['end_date'] === null) !== []) {
            return false;
        }
        $timing = $this->timing($ts, !self::isSpecial($gw) && $this->seasonMode((int) $gw['season_id']) === Positions::MODE ? (int) $gw['sequence'] : null);
        $before = array_intersect_key($gw, $timing);
        if ($before['deadline_at'] === $timing['deadline_at'] && $before['ends_at'] === $timing['ends_at'] && $before['starts_at'] === $timing['starts_at']) {
            return false;
        }
        $this->db->update('fantasy_gameweeks', $timing, 'id = :wid', ['wid' => $gwId]);
        $this->audit->record('SYSTEM', null, 'gameweek.retime', 'gameweek', $gwId, $before, $timing, 'Upřesněný termín turnaje');

        return true;
    }

    /** Režim sezóny. Sezóna bez údaje vznikla před Tactical Five, platí pro ni kategorie. */
    private function seasonMode(int $seasonId): string
    {
        return (string) (json_decode((string) $this->db->fetch('SELECT rules_json FROM fantasy_seasons WHERE id = ?', [$seasonId])['rules_json'], true)['game_mode'] ?? Positions::CLASSIC);
    }

    /**
     * @param list<array<string, mixed>> $ts
     * @param int|null $tacticalSequence pořadí kola Tactical Five (násobič Majoru z matice pozic), null = CLASSIC
     * @return array<string, mixed>
     */
    private function timing(array $ts, ?int $tacticalSequence = null): array
    {
        $starts = [];
        $ends = [];
        foreach ($ts as $t) {
            $tz = new \DateTimeZone((string) ($t['timezone'] ?: $this->settings->string('schedule_timezone')));
            $starts[] = $t['first_match_at'] !== null
                ? new \DateTimeImmutable((string) $t['first_match_at'], new \DateTimeZone('UTC'))
                : (new \DateTimeImmutable($t['start_date'] . ' 00:00:00', $tz))->setTimezone(new \DateTimeZone('UTC'));
            $ends[] = (new \DateTimeImmutable($t['end_date'] . ' 23:59:59', $tz))->setTimezone(new \DateTimeZone('UTC'));
        }
        $start = min($starts);
        $major = (bool) array_filter($ts, static fn (array $t): bool => $t['category'] === 'MAJOR');
        $profile = $this->db->fetch("SELECT rules_json FROM fantasy_scoring_rules WHERE profile = 'BASIC' AND status = 'ACTIVE' ORDER BY version DESC LIMIT 1");
        $majorMult = $tacticalSequence !== null ? (float) (PositionScoring::current($this->db, $tacticalSequence)->snapshot['major_multiplier'] ?? 1.5) : (float) (json_decode((string) ($profile['rules_json'] ?? '{}'), true)['major_multiplier'] ?? 1.5);

        return [
            'starts_at' => $start->format('Y-m-d H:i:s'), 'ends_at' => max($ends)->format('Y-m-d H:i:s'),
            'deadline_at' => $start->modify('-' . $this->settings->int('deadline_minutes_before') . ' minutes')->format('Y-m-d H:i:s'),
            'month_key' => $start->format('Y-m'), 'tournament_multiplier' => $major ? $majorMult : 1.0,
        ];
    }

    /**
     * UPCOMING → OPEN: snapshot hráčů (kategorie + cena), zafixovaná pravidla. $force (admin) jen s důvodem.
     *
     * @return array<string, mixed>
     */
    public function open(int $gwId, string $actor = 'SYSTEM', ?int $userId = null, ?string $forceReason = null): array
    {
        return $this->db->transaction(function () use ($gwId, $actor, $userId, $forceReason): array {
            $gw = $this->db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ? FOR UPDATE', [$gwId]) ?? throw FantasyException::notFound('Herní kolo neexistuje.');
            if (!in_array('OPEN', self::TRANSITIONS[(string) $gw['status']] ?? [], true)) {
                throw FantasyException::conflict('INVALID_TRANSITION', 'Kolo ve stavu ' . $gw['status'] . ' nejde otevřít.');
            }
            // Samostatná soutěž (Premier League Fantasy): stačí ověřená listina večera – rozpočet a kategorie se neřeší
            $check = self::isSpecial($gw) ? $this->special()->readiness($gwId) : $this->readiness->check($gwId);
            if (!$check['ready'] && ($forceReason === null || mb_strlen(trim($forceReason)) < 5)) {
                throw FantasyException::conflict('GAMEWEEK_NOT_READY', 'Kolo ještě nejde otevřít: ' . implode(' ', $check['reasons']), ['reasons' => $check['reasons']]);
            }
            if ($gw['deadline_at'] === null || (string) $gw['deadline_at'] <= Clock::nowSql()) {
                throw FantasyException::conflict('DEADLINE_PASSED', 'Uzávěrka kola už proběhla.');
            }
            [$rules, $template, $tactical] = $this->snapshot($gw);
            if (!self::isSpecial($gw)) {
                // Mise kola (stejné pro všechny, od otevření se nemění) a zařazení nových klubů do divizí
                (new MissionEngine($this->db))->createFor(['lineup_template' => $template] + $gw);
                (new Divisions($this->db))->assign((int) $gw['season_id']);
            }
            if ($tactical) {
                (new PlayerIntelligence($this->db))->update((int) $gw['season_id'], $gwId, $rules);
                $this->teams->proposePositions((int) $gw['season_id'], $gwId);
            }
            $now = Clock::nowSql();

            return $this->move($gw, 'OPEN', $actor, $userId, $forceReason === null ? null : 'Vynucené otevření: ' . $forceReason, ['opened_at' => $now, 'price_snapshot_at' => $now, 'lineup_template' => $template]);
        });
    }

    /**
     * Snímek pravidel (matice pozic, násobič, uzávěrka) a hráčů s cenou a kategorií pro jedno kolo.
     *
     * @param array<string, mixed> $gw
     * @return array{0: array<string, mixed>, 1: string, 2: bool} pravidla, šablona, Tactical Five
     */
    private function snapshot(array $gw): array
    {
        $season = $this->db->fetch('SELECT * FROM fantasy_seasons WHERE id = ?', [(int) $gw['season_id']]);
        $seasonRules = (array) json_decode((string) $season['rules_json'], true);
        $rule = $this->db->fetch("SELECT id, version FROM fantasy_scoring_rules WHERE profile = ? AND status = 'ACTIVE' ORDER BY version DESC LIMIT 1", [(string) $gw['scoring_profile']])
            ?? throw FantasyException::conflict('NO_SCORING_RULES', 'Chybí aktivní bodovací profil ' . $gw['scoring_profile'] . '.');
        // Tactical Five: slot = pozice; samostatné soutěže mají vlastní pravidla a zůstávají STANDARD
        $tactical = !self::isSpecial($gw) && ($seasonRules['game_mode'] ?? Positions::CLASSIC) === Positions::MODE;
        $template = $tactical ? Positions::MODE : 'STANDARD';
        $slots = $tactical ? Positions::codes() : array_column($this->db->fetchAll('SELECT code FROM fantasy_player_categories ORDER BY sort_order'), 'code');
        $rules = [
            'squad_size' => (int) ($seasonRules['squad_size'] ?? 5), 'slots' => $slots, 'template' => $template,
            'free_transfers_per_gameweek' => (int) ($seasonRules['free_transfers_per_gameweek'] ?? 2), 'paid_transfer_penalty' => (float) ($seasonRules['paid_transfer_penalty'] ?? 4),
            'rotation' => ['enabled' => (bool) ($seasonRules['rotation']['enabled'] ?? true), 'max_uses' => (int) ($seasonRules['rotation']['max_uses'] ?? 3), 'window' => (int) ($seasonRules['rotation']['window'] ?? 10)],
            'scoring_profile' => (string) $gw['scoring_profile'], 'scoring_rule_id' => (int) $rule['id'], 'scoring_rule_version' => (int) $rule['version'],
            'tournament_multiplier' => (float) $gw['tournament_multiplier'], 'deadline_at' => (string) $gw['deadline_at'],
        ];
        if ($tactical) {
            // Celá matice ve snímku: pozdější změna v administraci kolo neovlivní
            $rules['position_scoring'] = PositionScoring::current($this->db, (int) $gw['sequence'])->snapshot;
        }
        $json = Text::json($rules);
        $this->db->query('INSERT INTO fantasy_gameweek_rules (gameweek_id, scoring_rule_id, rules_json, rules_hash, locked_at) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE scoring_rule_id = VALUES(scoring_rule_id), rules_json = VALUES(rules_json), rules_hash = VALUES(rules_hash), locked_at = VALUES(locked_at)',
            [(int) $gw['id'], (int) $rule['id'], $json, hash('sha256', $json), Clock::nowSql()]);
        $this->db->query('DELETE FROM fantasy_gameweek_players WHERE gameweek_id = ?', [(int) $gw['id']]);
        $this->db->query(
            'INSERT INTO fantasy_gameweek_players (gameweek_id, player_id, category_code, price) SELECT ?, player_id, category_code, price FROM fantasy_player_prices WHERE season_id = ?',
            [(int) $gw['id'], (int) $gw['season_id']]
        );
        $this->refreshAvailability((int) $gw['id']);

        return [$rules, $template, $tactical];
    }

    /**
     * Historické kolo: turnaje začaly dřív, než Fantasy sezónu otevřela, takže v něm nikdo nemohl hrát.
     * Přeskočí UPCOMING–LOCKED (žádné sestavy, mise, karty ani přestupy) a spočítá body hráčů ze stažených výsledků.
     *
     * Není to náhrada za settle(): výsledky zůstanou, jak je zdroj dodal (data_verification = PROVISIONAL, dokud je nikdo neověří),
     * odměny ani změny cen se nepočítají. Dohrané kolo je COMPLETED, běžící IN_PROGRESS a dál jde běžnou cestou.
     *
     * @return array<string, mixed> výsledek score()
     */
    public function importPast(int $gwId, string $reason, string $actor = 'SYSTEM', ?int $userId = null): array
    {
        $this->db->transaction(function () use ($gwId, $reason, $actor, $userId): void {
            $gw = $this->db->fetch('SELECT * FROM fantasy_gameweeks WHERE id = ? FOR UPDATE', [$gwId]) ?? throw FantasyException::notFound('Herní kolo neexistuje.');
            if ($gw['status'] !== 'DRAFT' || self::isSpecial($gw)) {
                throw FantasyException::conflict('INVALID_TRANSITION', 'Jako historické jde uložit jen rozpracované (DRAFT) kolo hlavní soutěže.');
            }
            $ts = $this->db->fetchAll('SELECT t.* FROM fantasy_gameweek_tournaments gt JOIN pro_tournaments t ON t.id = gt.tournament_id WHERE gt.gameweek_id = ? ORDER BY t.start_date', [$gwId]);
            if ($ts === [] || array_filter($ts, static fn (array $t): bool => $t['start_date'] === null || $t['end_date'] === null) !== []) {
                throw FantasyException::conflict('DATES_MISSING', 'Kolo nemá turnaje s termínem.');
            }
            $timing = $this->timing($ts, $this->seasonMode((int) $gw['season_id']) === Positions::MODE ? (int) $gw['sequence'] : null);
            if ($timing['starts_at'] > Clock::nowSql()) {
                throw FantasyException::conflict('GAMEWEEK_NOT_PAST', 'Kolo ještě nezačalo, patří do běžné cesty (publish → open).');
            }
            [$rules, $template, $tactical] = $this->snapshot($timing + $gw);
            if ($tactical) {
                $this->asOf($timing['starts_at'], fn () => (new PlayerIntelligence($this->db))->update((int) $gw['season_id'], $gwId, $rules));
            }
            $done = $this->allTournamentsComplete($gwId);
            $to = $done ? 'COMPLETED' : 'IN_PROGRESS';
            // TRANSITIONS zůstávají přísné pro běžný provoz; tohle je jediná cesta mimo ně a je v auditu
            $set = $timing + ['status' => $to, 'status_reason' => mb_substr($reason, 0, 255), 'lineup_template' => $template, 'price_snapshot_at' => Clock::nowSql(), 'completed_at' => $done ? $timing['ends_at'] : null];
            $this->db->update('fantasy_gameweeks', $set, 'id = :wid', ['wid' => $gwId]);
            $this->audit->record($actor, $userId, 'gameweek.import_past', 'gameweek', $gwId, ['status' => 'DRAFT'], $set, $reason);
        });

        return $this->score($gwId);
    }

    /**
     * Účast v historickém kole podle doplněných zápasů: snapshot vznikl z výsledků známých při importu a ty se později rozšířily.
     * Kolo, do kterého někdo nasadil sestavu, se nemění, tam platí účast z uzávěrky.
     */
    public function refreshPast(int $gwId): int
    {
        if ($this->db->fetch('SELECT 1 FROM fantasy_gameweek_lineups WHERE gameweek_id = ? LIMIT 1', [$gwId]) !== null) {
            return 0;
        }

        return $this->db->transaction(function () use ($gwId): int {
            $n = $this->refreshAvailability($gwId);
            if ($n > 0) {
                $this->asOf((string) $this->find($gwId)['starts_at'], fn () => (new PlayerIntelligence($this->db))->refreshExpected($gwId));
            }

            return $n;
        });
    }

    /** Očekávané body k začátku kola: výpočet vidí jen zápasy odehrané před ním. */
    private function asOf(string $time, callable $fn): void
    {
        $now = Clock::now();
        $frozen = Clock::isFrozen();
        Clock::freeze($time);
        try {
            $fn();
        } finally {
            Clock::freeze($frozen ? $now->format('Y-m-d H:i:s') : null);
        }
    }

    /**
     * Účast hráčů kola ze startovních listin (souhrn přes všechny turnaje kola). Ceny se nemění.
     * Účast se nikdy nedomýšlí: hráč bez záznamu je NOT_PARTICIPATING jen u finální listiny, jinak UNCONFIRMED.
     */
    public function refreshAvailability(int $gwId): int
    {
        $tids = array_map('intval', array_column($this->db->fetchAll('SELECT tournament_id FROM fantasy_gameweek_tournaments WHERE gameweek_id = ?', [$gwId]), 'tournament_id'));
        if ($tids === []) {
            return 0;
        }
        $in = implode(',', $tids);
        $entries = [];
        foreach ($this->db->fetchAll('SELECT player_id, tournament_id, status, verification_status FROM pro_tournament_entries WHERE tournament_id IN (' . $in . ')') as $e) {
            $entries[(int) $e['player_id']][(int) $e['tournament_id']] = $e;
        }
        $final = [];
        foreach ($tids as $t) {
            $final[$t] = $this->db->fetch("SELECT 1 FROM pro_tournament_entries WHERE tournament_id = ? AND status = 'CONFIRMED' AND verification_status = 'VERIFIED' LIMIT 1", [$t]) !== null;
        }
        $n = 0;
        foreach ($this->db->fetchAll('SELECT id, player_id FROM fantasy_gameweek_players WHERE gameweek_id = ?', [$gwId]) as $gp) {
            $p = (int) $gp['player_id'];
            $statuses = [];
            $entered = 0;
            foreach ($tids as $t) {
                $e = $entries[$p][$t] ?? null;
                $s = $e === null ? ($final[$t] ? 'NOT_PARTICIPATING' : 'UNCONFIRMED') : (string) $e['status'];
                $statuses[] = $s;
                $entered += $s === 'CONFIRMED' ? 1 : 0;
            }
            $status = match (true) {
                $entered > 0 => 'CONFIRMED',
                in_array('UNCONFIRMED', $statuses, true) => 'UNCONFIRMED',
                in_array('WITHDRAWN', $statuses, true) => 'WITHDRAWN',
                in_array('NOT_QUALIFIED', $statuses, true) => 'NOT_QUALIFIED',
                default => 'NOT_PARTICIPATING',
            };
            $n += $this->db->query('UPDATE fantasy_gameweek_players SET entry_status = ?, events_entered = ?, events_total = ? WHERE id = ?', [$status, $entered, count($tids), (int) $gp['id']])->rowCount();
        }

        return $n;
    }

    /** OPEN → LOCKED po uzávěrce: uzamčení všech sestav (každý klub ve vlastní transakci). */
    public function lock(int $gwId, string $actor = 'SYSTEM', ?int $userId = null): array
    {
        $gw = $this->find($gwId);
        if ($gw['status'] !== 'OPEN') {
            throw FantasyException::conflict('INVALID_TRANSITION', 'Zamknout jde jen otevřené kolo.');
        }
        if ((string) $gw['deadline_at'] > Clock::nowSql() && $actor === 'SYSTEM') {
            throw FantasyException::conflict('DEADLINE_NOT_REACHED', 'Uzávěrka ještě neproběhla.');
        }
        $this->refreshAvailability($gwId);
        $gw = $this->move($gw, 'LOCKED', $actor, $userId, null, ['locked_at' => Clock::nowSql()]);
        if (self::isSpecial($gw)) {
            return ['locked' => $this->special()->lock($gwId), 'skipped' => 0];
        }
        $ruleRow = $this->db->fetch('SELECT rules_json, rules_hash FROM fantasy_gameweek_rules WHERE gameweek_id = ?', [$gwId]);
        $rules = (array) json_decode((string) $ruleRow['rules_json'], true);
        $locked = $skipped = 0;
        foreach ($this->db->fetchAll("SELECT * FROM fantasy_club_seasons WHERE season_id = ? AND status = 'ACTIVE'", [(int) $gw['season_id']]) as $cs) {
            $r = $this->db->transaction(function () use ($cs, $gw, $rules, $ruleRow): array {
                $this->db->fetch('SELECT id FROM fantasy_club_seasons WHERE id = ? FOR UPDATE', [(int) $cs['id']]);

                return $this->teams->lockLineup($cs, $gw, $rules, (string) $ruleRow['rules_hash']);
            });
            $r['locked'] ? $locked++ : $skipped++;
        }
        $this->db->query("UPDATE fantasy_mandatory_transfer_rights SET status = 'EXPIRED' WHERE gameweek_id = ? AND status = 'OPEN'", [$gwId]);
        $this->db->query("UPDATE fantasy_chip_usage SET status = 'CANCELLED' WHERE gameweek_id = ? AND status = 'PENDING'", [$gwId]);
        // Head-to-Head: soupeři kola se zafixují z členů lig v okamžiku uzávěrky
        (new HeadToHead($this->db))->scheduleGameweek($gw);

        return ['locked' => $locked, 'skipped' => $skipped];
    }

    /**
     * Vyhodnocení: body hráčů a sestav. Finální jen z ověřených dat ve stavu VERIFYING/COMPLETED.
     *
     * @return array<string, mixed>
     */
    public function score(int $gwId): array
    {
        $gw = $this->find($gwId);
        if (!in_array($gw['status'], ['LOCKED', 'IN_PROGRESS', 'VERIFYING', 'COMPLETED'], true)) {
            return ['skipped' => 'Kolo ve stavu ' . $gw['status'] . ' se nebodu.'];
        }

        return $this->withSeasonLock((int) $gw['season_id'], fn (): array => $this->scoreLocked($gwId));
    }

    /** @var array<string, int> držené zámky sezón (zanoření v rámci jednoho procesu) */
    private array $held = [];

    /**
     * Vyhodnocení sezóny (body, uzavření kola, odměny, ceny, žebříčky) běží vždy jen v jednom procesu naráz –
     * CRON, uzavření kola i oprava z administrace. Body hráčů se mažou a vkládají znovu a žebříčky se přestavují,
     * souběh by jinak spočítal sestavy z rozpracovaných dat. Pojmenovaný zámek MariaDB se uvolní i při pádu procesu.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function withSeasonLock(int $seasonId, callable $fn): mixed
    {
        $lock = 'fantasy:' . $this->db->fetch('SELECT DATABASE() d')['d'] . ':score:' . $seasonId;
        if (($this->held[$lock] ?? 0) > 0) {
            return $fn();
        }
        if ((int) ($this->db->fetch('SELECT GET_LOCK(?, 120) l', [$lock])['l'] ?? 0) !== 1) {
            throw FantasyException::conflict('SCORING_BUSY', 'Body kola právě počítá jiný proces, zkus to za chvíli.');
        }
        $this->held[$lock] = 1;
        try {
            return $fn();
        } finally {
            unset($this->held[$lock]);
            $this->db->query('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** @return array<string, mixed> */
    private function scoreLocked(int $gwId): array
    {
        // Stav se mohl během čekání na zámek změnit (jiný proces kolo mezitím uzavřel)
        $gw = $this->find($gwId);
        $players = $this->scoring->scorePlayers($gwId);
        $final = $players['verified'] && $this->allTournamentsComplete($gwId) && in_array($gw['status'], ['VERIFYING', 'COMPLETED'], true);
        if (self::isSpecial($gw)) {
            // Samostatná soutěž: jen výběry večera, žádné sestavy, odměny ani hlavní žebříček
            $entries = $this->special()->score($gwId, $final);
            $this->db->query('UPDATE fantasy_gameweeks SET data_verification = ?, scored_at = ? WHERE id = ?', [$players['verified'] ? 'VERIFIED' : ($players['matches'] > 0 ? 'PROVISIONAL' : 'PENDING'), Clock::nowSql(), $gwId]);
            if ($gw['status'] === 'COMPLETED' && $final) {
                $this->trophies()->gameweek($gwId);
            }

            return ['players' => $players, 'lineups' => $entries, 'final' => $final];
        }
        $lineups = $this->scoring->scoreLineups($gwId, $final);
        $this->db->query('UPDATE fantasy_gameweeks SET data_verification = ?, scored_at = ? WHERE id = ?', [$players['verified'] ? 'VERIFIED' : ($players['matches'] > 0 ? 'PROVISIONAL' : 'PENDING'), Clock::nowSql(), $gwId]);
        $this->leaderboards->rebuild((int) $gw['season_id']);
        if ($gw['status'] === 'COMPLETED' && $final) {
            // Oprava výsledku po uzavření: přepočet odměn (protizápisem), ceny se zpětně nemění; trofeje a XP se srovnají
            $this->rewards->grant($gwId);
            $this->progression($gwId);
        }

        return ['players' => $players, 'lineups' => $lineups, 'final' => $final];
    }

    private function allTournamentsComplete(int $gwId): bool
    {
        return $this->db->fetch("SELECT 1 FROM fantasy_gameweek_tournaments gt JOIN pro_tournaments t ON t.id = gt.tournament_id WHERE gt.gameweek_id = ? AND t.status NOT IN ('COMPLETED', 'CANCELLED') LIMIT 1", [$gwId]) === null;
    }

    /** VERIFYING → COMPLETED: finální body, rotace, odměny, ceny, žebříčky (každý krok idempotentní). */
    public function settle(int $gwId, string $actor = 'SYSTEM', ?int $userId = null): array
    {
        return $this->withSeasonLock((int) $this->find($gwId)['season_id'], fn (): array => $this->settleLocked($gwId, $actor, $userId));
    }

    /** @return array<string, mixed> */
    private function settleLocked(int $gwId, string $actor, ?int $userId): array
    {
        // Stav až po získání zámku: souběžné uzavření skončí tady, bez nového výpočtu
        $gw = $this->find($gwId);
        if ($gw['status'] !== 'VERIFYING') {
            throw FantasyException::conflict('INVALID_TRANSITION', 'Uzavřít jde jen kolo ve stavu VERIFYING.');
        }
        $score = $this->score($gwId);
        if (!$score['final']) {
            throw FantasyException::conflict('DATA_NOT_VERIFIED', 'Kolo nejde uzavřít: výsledky ještě nejsou kompletně ověřené.');
        }
        $gw = $this->move($gw, 'COMPLETED', $actor, $userId, null, ['completed_at' => Clock::nowSql()]);
        if (self::isSpecial($gw)) {
            // Premier League Fantasy: bez rozpočtových odměn a bez vlivu na ceny hlavní hry
            return ['rewards' => null, 'prices' => null, 'leaderboards' => null, 'progression' => $this->trophies()->gameweek($gwId)];
        }
        $rewards = $this->rewards->grant($gwId);
        $this->db->query('UPDATE fantasy_gameweeks SET rewards_at = ? WHERE id = ?', [Clock::nowSql(), $gwId]);
        $prices = $this->prices->update($gwId);
        $this->db->query('UPDATE fantasy_gameweeks SET prices_at = ? WHERE id = ?', [Clock::nowSql(), $gwId]);
        $this->refundIneffectiveChips($gwId);
        $this->db->query("UPDATE fantasy_chip_usage SET status = 'CONSUMED' WHERE gameweek_id = ? AND status = 'LOCKED'", [$gwId]);
        if ($gw['lineup_template'] === Positions::MODE) {
            (new PlayerIntelligence($this->db))->update((int) $gw['season_id'], null, $this->teams->rules($gw));
        }
        $board = $this->leaderboards->rebuild((int) $gw['season_id']);

        return ['rewards' => $rewards, 'prices' => $prices, 'leaderboards' => $board, 'progression' => $this->progression($gwId)];
    }

    /**
     * Karta pozice, jejíž statistiky zdroje v kole neuvedly (událost vypnutá všem), nemohla nic přinést – vrátí se klubu.
     */
    private function refundIneffectiveChips(int $gwId): void
    {
        $row = $this->db->fetch('SELECT breakdown_json FROM fantasy_player_gameweek_points WHERE gameweek_id = ? LIMIT 1', [$gwId]);
        $disabled = (array) (json_decode((string) ($row['breakdown_json'] ?? '{}'), true)['disabled'] ?? []);
        foreach ($disabled === [] ? [] : $this->db->fetchAll(
            "SELECT u.id, u.club_season_id, u.chip_code, c.effect_json FROM fantasy_chip_usage u JOIN fantasy_chips c ON c.code = u.chip_code WHERE u.gameweek_id = ? AND u.status = 'LOCKED'", [$gwId]
        ) as $u) {
            $effect = (array) json_decode((string) $u['effect_json'], true);
            if (($effect['type'] ?? '') === 'position_events' && array_diff((array) $effect['events'], $disabled) === []) {
                $this->db->query("UPDATE fantasy_chip_usage SET status = 'CANCELLED' WHERE id = ?", [(int) $u['id']]);
                $this->db->query('UPDATE fantasy_club_chips SET used = GREATEST(used - 1, 0) WHERE club_season_id = ? AND chip_code = ?', [(int) $u['club_season_id'], (string) $u['chip_code']]);
                $this->audit->record('SYSTEM', null, 'chip.refund', 'club_season', (int) $u['club_season_id'], null, ['chip' => $u['chip_code'], 'gameweek_id' => $gwId], 'Chybějící statistiky kola');
            }
        }
    }

    /** XP, mise a trofeje uzavřeného kola (kosmetické, idempotentní; oprava výsledku je srovná). @return array<string, mixed> */
    private function progression(int $gwId): array
    {
        $xp = new ManagerXp($this->db);
        $missionXp = (new MissionEngine($this->db))->grantXp($gwId, $xp);

        return ['mission_xp' => $missionXp] + (new TrophyEngine($this->db, $xp))->gameweek($gwId);
    }

    /** Admin: odložení / zrušení / pozastavení. Zrušené kolo: sestavy VOID, nasazení uvolněná, karty vrácené. */
    public function adminStatus(int $gwId, string $to, int $userId, string $reason): array
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw FantasyException::invalid('REASON_REQUIRED', 'Uveď důvod (aspoň 5 znaků).');
        }
        $gw = $this->find($gwId);
        $gw = $this->db->transaction(function () use ($gw, $to, $userId, $reason): array {
            $gw = $this->move($gw, $to, 'ADMIN', $userId, $reason);
            if ($to === 'CANCELLED') {
                $id = (int) $gw['id'];
                $this->db->query("UPDATE fantasy_gameweek_lineups SET status = 'VOID' WHERE gameweek_id = ?", [$id]);
                $this->db->query("UPDATE fantasy_player_usage SET status = 'RELEASED' WHERE gameweek_id = ? AND status IN ('RESERVED', 'CONSUMED')", [$id]);
                foreach ($this->db->fetchAll("SELECT club_season_id, chip_code FROM fantasy_chip_usage WHERE gameweek_id = ? AND status IN ('LOCKED', 'CONSUMED')", [$id]) as $c) {
                    $this->db->query('UPDATE fantasy_club_chips SET used = GREATEST(used - 1, 0) WHERE club_season_id = ? AND chip_code = ?', [(int) $c['club_season_id'], (string) $c['chip_code']]);
                }
                $this->db->query("UPDATE fantasy_chip_usage SET status = 'CANCELLED' WHERE gameweek_id = ?", [$id]);
                $this->db->query('DELETE FROM fantasy_head_to_head WHERE gameweek_id = ?', [$id]);
                $this->special()->void($id);
            }

            return $gw;
        });
        if ($to === 'CANCELLED') {
            $this->leaderboards->rebuild((int) $gw['season_id']);
        }

        return $gw;
    }

    // ───────────────────────── Automatika (CRON) ─────────────────────────

    /**
     * Posun všech kol podle času a dat. Bezpečné spouštět každých 5 minut; chyby jednoho kola neblokují ostatní.
     *
     * @return array<string, mixed>
     */
    public function tick(): array
    {
        $now = Clock::nowSql();
        $done = [];
        $errors = [];
        foreach ($this->db->fetchAll("SELECT g.* FROM fantasy_gameweeks g JOIN fantasy_seasons s ON s.id = g.season_id WHERE s.status IN ('UPCOMING', 'ACTIVE') AND g.status IN ('UPCOMING', 'OPEN', 'LOCKED', 'IN_PROGRESS', 'VERIFYING') ORDER BY g.season_id, g.sequence") as $gw) {
            $id = (int) $gw['id'];
            try {
                switch ($gw['status']) {
                    case 'UPCOMING':
                        // Otevírá se postupně: předchozí kolo hlavní soutěže už musí být uzamčené
                        // (každá soutěž má vlastní řadu – večer Premier League nečeká na hlavní kolo a naopak)
                        $blocking = $this->db->fetch("SELECT 1 FROM fantasy_gameweeks WHERE season_id = ? AND competition = ? AND sequence < ? AND (status = 'OPEN' OR (status IN ('DRAFT', 'UPCOMING') AND COALESCE(deadline_at, starts_at, '9999-12-31') > ?)) LIMIT 1", [(int) $gw['season_id'], (string) $gw['competition'], (int) $gw['sequence'], $now]);
                        if ((string) $gw['deadline_at'] <= $now) {
                            // Kolo, které se nestihlo otevřít, další kola neblokuje; rozhodne o něm administrátor
                            $this->queue->alert('ERROR', 'GAMEWEEK_MISSED', 'Kolo ' . $gw['name'] . ' se do uzávěrky neotevřelo (chybí ověřená startovní listina nebo termín). Zruš ho, nebo odlož v administraci.', 'missed:' . $id);
                            break;
                        }
                        $ready = self::isSpecial($gw) ? $this->special()->readiness($id)['ready'] : $this->readiness->check($id)['ready'];
                        if ($blocking === null && (string) $gw['deadline_at'] > $now && $ready) {
                            $this->open($id);
                            $done[] = $id . ':OPEN';
                        }
                        break;
                    case 'OPEN':
                        if ((string) $gw['deadline_at'] <= $now) {
                            $r = $this->lock($id);
                            $done[] = $id . ':LOCKED(' . $r['locked'] . ')';
                        } else {
                            // Změna účasti mění i očekávané body
                            if ($this->refreshAvailability($id) > 0 && $gw['lineup_template'] === Positions::MODE) {
                                (new PlayerIntelligence($this->db))->refreshExpected($id);
                            }
                        }
                        break;
                    case 'LOCKED':
                        if ((string) $gw['starts_at'] <= $now) {
                            $this->move($gw, 'IN_PROGRESS', 'SYSTEM', null, null);
                            $done[] = $id . ':IN_PROGRESS';
                        }
                        break;
                    case 'IN_PROGRESS':
                        $this->queue->enqueue('calculate_fantasy_points', 'gw:' . $id, ['gameweek_id' => $id], 2, 'cfp|' . $id . '|' . intdiv(Clock::now()->getTimestamp(), 1800));
                        if ((string) $gw['ends_at'] <= $now) {
                            $this->move($gw, 'VERIFYING', 'SYSTEM', null, null);
                            $done[] = $id . ':VERIFYING';
                        }
                        break;
                    case 'VERIFYING':
                        if ($this->allTournamentsComplete($id)) {
                            $this->queue->enqueue('settle_gameweek', 'gw:' . $id, ['gameweek_id' => $id], 1, 'settle|' . $id . '|' . intdiv(Clock::now()->getTimestamp(), 3600));
                        }
                        break;
                }
            } catch (FantasyException $e) {
                $errors[] = $id . ': ' . $e->getMessage();
            }
        }

        return ['transitions' => $done, 'errors' => $errors];
    }
}
