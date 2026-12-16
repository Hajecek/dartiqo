<?php

declare(strict_types=1);

namespace App\Social\Messages\Leagues;

use App\Core\Database;
use App\Repositories\OnlineMatchRepository;
use App\Services\OnlineMatchException;
use App\Services\OnlineX01;
use App\Social\Messages\Battles\BattleService;
use App\Social\Messages\Battles\BattleView;
use App\Social\Messages\MessageRepository;
use App\Social\SocialNotFound;
use App\Social\SocialPeople;
use Closure;
use InvalidArgumentException;

/**
 * Group League: soukromá liga členů skupiny.
 *
 * setup (pozvánky) → running (rozpis každý s každým, kola s termínem) → completed (vyhodnocení), odbočka cancelled.
 * Zápasy se hrají jako online X01 lobby (stejně jako Dart Battle); výsledek čte server z logu zápasu,
 * klient žádný výsledek neposílá. Tabulku a statistiky počítá server z dohraných zápasů.
 */
final class LeagueService
{
    public const MIN_PLAYERS = 2;

    /**
     * Group League je zatím vypnutá (zapne ji SOCIAL_GROUP_LEAGUE=1). Vypnutá liga: hub ji nenabízí,
     * API lig vrací 404, cron ani dohrané zápasy na ni nesahají. Data v databázi zůstávají.
     */
    public static function enabled(): bool
    {
        return getenv('SOCIAL_GROUP_LEAGUE') === '1';
    }
    public const MAX_PLAYERS = 16;
    public const MAX_TITLE = 60;
    /** Lobby ligového zápasu čeká na soupeře 15 min, pak se zápas vrátí k odehrání. */
    public const LOBBY_TTL = 900;
    /** Připomínka den před koncem kola. */
    public const REMIND_BEFORE = 86400;

    /** @var (Closure(int, string, string, array<string, mixed>): int)|null systémová zpráva: konverzace, client_id, kind, příloha → id */
    private ?Closure $postSystem = null;
    /** @var Closure(int, int, string, string): void push: od, komu, uuid konverzace, text */
    private Closure $push;
    /** @var Closure(): OnlineMatchRepository */
    private Closure $online;
    /** @var Closure(): int */
    private Closure $clock;

    public function __construct(
        private readonly LeagueRepository $repo,
        private readonly MessageRepository $messages,
        private readonly SocialPeople $people,
        private readonly Database $main,
        ?Closure $push = null,
        ?Closure $online = null,
    ) {
        $this->push = $push ?? static function (int $from, int $to, string $conversation, string $text): void {
            \App\Social\SocialPush::make()->league($from, $to, $conversation, $text);
        };
        $this->online = $online ?? fn (): OnlineMatchRepository => new OnlineMatchRepository($this->main);
        $this->clock = static fn (): int => time();
    }

    public function repo(): LeagueRepository
    {
        return $this->repo;
    }

    /** @param Closure(int, string, string, array<string, mixed>): int $postSystem */
    public function setPostSystem(Closure $postSystem): void
    {
        $this->postSystem = $postSystem;
    }

    /** @param Closure(int, int, string, string): void $push */
    public function setPush(Closure $push): void
    {
        $this->push = $push;
    }

    /** @param Closure(): OnlineMatchRepository $online */
    public function setOnline(Closure $online): void
    {
        $this->online = $online;
    }

    /** @param Closure(): int $clock */
    public function setClock(Closure $clock): void
    {
        $this->clock = $clock;
    }

    // MARK: Založení a přihlášky

    /**
     * Založí ligu ve skupině (smí správce skupiny). Pozvaní jsou všichni současní členové, zakladatel je rovnou přihlášený.
     * Opakování se stejným `client_key` vrátí tutéž ligu. Skupina má nejvýš jednu otevřenou ligu.
     *
     * @param array<string, mixed> $group řádek skupiny (ověřený volajícím)
     * @param array<string, mixed> $input title, rules{…}, rounds, pointsWin, pointsLoss, roundDays
     * @return array<string, mixed>
     */
    public function create(int $viewer, array $group, string $role, array $input, string $clientKey, ?array $previous = null): array
    {
        $clientKey = trim($clientKey);
        if ($clientKey === '' || mb_strlen($clientKey) > 96) {
            throw new InvalidArgumentException('Neplatné id ligy.');
        }
        $existing = $this->repo->byClientKey($viewer, $clientKey);
        if ($existing !== null) {
            return $existing;
        }
        if (!in_array($role, ['owner', 'admin'], true)) {
            throw new InvalidArgumentException('Ligu zakládá správce skupiny.');
        }
        $groupId = (int) $group['id'];
        if ($this->repo->openIn($groupId) !== null) {
            throw new InvalidArgumentException('Ve skupině už jedna liga běží.');
        }
        $settings = self::settings($input);
        $members = array_map(static fn (array $m): int => (int) $m['user_id'], $this->messages->groupMembers($groupId));
        if (count($members) < self::MIN_PLAYERS) {
            throw new InvalidArgumentException('Na ligu jsou potřeba aspoň dva členové skupiny.');
        }
        $now = gmdate('Y-m-d H:i:s', ($this->clock)());
        $id = $this->repo->transaction(function () use ($viewer, $groupId, $settings, $clientKey, $members, $now, $previous): int {
            $existing = $this->repo->byClientKey($viewer, $clientKey);
            if ($existing !== null) {
                return (int) $existing['id'];
            }
            try {
                $id = $this->repo->insert([
                    'uuid' => self::uuid(),
                    'conversation_id' => $groupId,
                    'created_by' => $viewer,
                    'client_key' => $clientKey,
                    'title' => $settings['title'],
                    'season' => $previous === null ? 1 : (int) $previous['season'] + 1,
                    'previous_id' => $previous === null ? null : (int) $previous['id'],
                    'status' => 'setup',
                    'rules' => json_encode($settings['rules'], JSON_THROW_ON_ERROR),
                    'rounds' => $settings['rounds'],
                    'points_win' => $settings['pointsWin'],
                    'points_loss' => $settings['pointsLoss'],
                    'round_days' => $settings['roundDays'],
                    'open_key' => $groupId,
                    'created_at' => $now,
                ]);
            } catch (\PDOException $e) {
                // Souběžné založení druhé ligy skončí na unikátním open_key.
                throw new InvalidArgumentException('Ve skupině už jedna liga běží.');
            }
            foreach ($members as $member) {
                $this->repo->addMember($id, $member, $member === $viewer ? 'joined' : 'invited', $member === $viewer ? $now : null);
            }

            return $id;
        });
        $league = $this->repo->byId($id) ?? throw new SocialNotFound('Liga neexistuje.');
        if ($this->postSystem !== null && $league['message_id'] === null) {
            $messageId = ($this->postSystem)($groupId, 'league:' . $league['uuid'], 'league', ['league' => $id, 'title' => (string) $league['title']]);
            $this->repo->update($id, ['message_id' => $messageId]);
            $league['message_id'] = $messageId;
            foreach ($members as $member) {
                if ($member !== $viewer) {
                    ($this->push)($viewer, $member, (string) $group['uuid'], 'zve tě do ligy „' . $league['title'] . '“. Přihlas se.');
                }
            }
        }

        return $league;
    }

    /**
     * Pravidla ligy ze vstupu (validace jako u Dart Battle + nastavení ligy).
     *
     * @param array<string, mixed> $input
     * @return array{title: string, rules: array<string, mixed>, rounds: int, pointsWin: int, pointsLoss: int, roundDays: int}
     */
    public static function settings(array $input): array
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', is_string($input['title'] ?? null) ? $input['title'] : ''));
        if ($title === '' || !mb_check_encoding($title, 'UTF-8')) {
            throw new InvalidArgumentException('Zadej název ligy.');
        }
        if (mb_strlen($title) > self::MAX_TITLE) {
            throw new InvalidArgumentException('Název ligy může mít nejvýš ' . self::MAX_TITLE . ' znaků.');
        }
        $rules = BattleService::rules($input['rules'] ?? null);
        $int = static function (mixed $value, int $default, int $min, int $max, string $error): int {
            if ($value === null || $value === '') {
                return $default;
            }
            $n = is_int($value) ? $value : (is_string($value) && ctype_digit($value) ? (int) $value : null);
            if ($n === null || $n < $min || $n > $max) {
                throw new InvalidArgumentException($error);
            }

            return $n;
        };
        $pointsWin = $int($input['pointsWin'] ?? null, 2, 1, 5, 'Body za výhru musí být 1–5.');

        return [
            'title' => $title,
            'rules' => $rules,
            'rounds' => $int($input['rounds'] ?? null, 1, 1, 2, 'Liga se hraje jednou nebo dvakrát každý s každým.'),
            'pointsWin' => $pointsWin,
            'pointsLoss' => $int($input['pointsLoss'] ?? null, 0, 0, $pointsWin - 1, 'Body za prohru musí být méně než za výhru.'),
            'roundDays' => $int($input['roundDays'] ?? null, 7, 1, 30, 'Kolo trvá 1–30 dní.'),
        ];
    }

    /** Pozvaný se přihlásí (jen během přihlášek a jen současný člen skupiny). @return array<string, mixed> */
    public function join(int $viewer, string $uuid): array
    {
        [$league, $member] = $this->participant($viewer, $uuid);
        if ($league['status'] !== 'setup') {
            throw new InvalidArgumentException('Přihlášky do ligy už skončily.');
        }
        if (count($this->repo->joinedIds((int) $league['id'])) >= self::MAX_PLAYERS && $member['status'] !== 'joined') {
            throw new InvalidArgumentException('Liga je plná (' . self::MAX_PLAYERS . ' hráčů).');
        }
        if ($member['status'] !== 'joined') {
            $this->repo->setMemberStatus((int) $league['id'], $viewer, 'joined', $this->now());
            $this->touch($league);
        }

        return $this->repo->byId((int) $league['id']) ?? $league;
    }

    /** Odmítnutí (nebo odhlášení) během přihlášek. Zakladatel se neodhlašuje, ligu zruší. @return array<string, mixed> */
    public function decline(int $viewer, string $uuid): array
    {
        [$league, $member] = $this->participant($viewer, $uuid);
        if ($league['status'] !== 'setup') {
            throw new InvalidArgumentException('Liga už běží.');
        }
        if ((int) $league['created_by'] === $viewer) {
            throw new InvalidArgumentException('Zakladatel ligu jen zruší.');
        }
        if ($member['status'] !== 'declined') {
            $this->repo->setMemberStatus((int) $league['id'], $viewer, 'declined', $this->now());
            $this->touch($league);
        }

        return $this->repo->byId((int) $league['id']) ?? $league;
    }

    /**
     * Zakladatel spustí ligu: vygeneruje rozpis každý s každým (jednou / dvakrát) a termíny kol.
     * Přihlášení musí být pořád členy skupiny; kdo mezitím odešel, nehraje.
     *
     * @return array<string, mixed>
     */
    public function start(int $viewer, string $uuid): array
    {
        [$league] = $this->participant($viewer, $uuid);
        if ((int) $league['created_by'] !== $viewer) {
            throw new InvalidArgumentException('Ligu spouští její zakladatel.');
        }
        if ($league['status'] !== 'setup') {
            throw new InvalidArgumentException('Liga už běží.');
        }
        $current = array_flip(array_map(static fn (array $m): int => (int) $m['user_id'], $this->messages->groupMembers((int) $league['conversation_id'])));
        $players = array_values(array_filter($this->repo->joinedIds((int) $league['id']), static fn (int $id): bool => isset($current[$id])));
        if (count($players) < self::MIN_PLAYERS) {
            throw new InvalidArgumentException('Na start jsou potřeba aspoň dva přihlášení hráči.');
        }
        $start = ($this->clock)();
        $days = (int) $league['round_days'];
        $fixtures = LeagueSchedule::roundRobin($players, (int) $league['rounds'], (int) $league['id']);
        $roundsTotal = $fixtures === [] ? 0 : max(array_column($fixtures, 'round'));
        $started = $this->repo->transaction(function () use ($league, $fixtures, $start, $days, $roundsTotal): bool {
            if (!$this->repo->transition((int) $league['id'], ['setup'], [
                'status' => 'running',
                'started_at' => gmdate('Y-m-d H:i:s', $start),
                'ends_at' => gmdate('Y-m-d H:i:s', $start + $roundsTotal * $days * 86400),
            ])) {
                return false;
            }
            foreach ($fixtures as $fixture) {
                $this->repo->insertMatch([
                    'uuid' => self::uuid(),
                    'league_id' => (int) $league['id'],
                    'round' => $fixture['round'],
                    'home_id' => $fixture['home'],
                    'away_id' => $fixture['away'],
                    'due_at' => gmdate('Y-m-d H:i:s', $start + $fixture['round'] * $days * 86400),
                ]);
            }

            return true;
        });
        $fresh = $this->repo->byId((int) $league['id']) ?? $league;
        if (!$started) {
            return $fresh;
        }
        $this->touch($fresh);
        $conversation = $this->conversationUuid($fresh);
        $firstDue = gmdate('j. n.', $start + $days * 86400);
        $this->event($fresh, 'league-started:' . $fresh['uuid'], 'league_started',
            'Liga „' . $fresh['title'] . '“ začala: ' . count($players) . ' ' . self::plural(count($players), 'hráč', 'hráči', 'hráčů') . ', ' . $roundsTotal . ' ' . self::plural($roundsTotal, 'kolo', 'kola', 'kol') . '. První kolo do ' . $firstDue, 'trophy.fill');
        foreach ($players as $player) {
            if ($player !== $viewer) {
                ($this->push)($viewer, $player, $conversation, 'Liga „' . $fresh['title'] . '“ začala. První kolo do ' . $firstDue);
            }
        }

        return $fresh;
    }

    /** Zakladatel (nebo správce skupiny) ligu zruší; rozehrané zápasy propadnou. @return array<string, mixed> */
    public function cancel(int $viewer, string $uuid, string $groupRole): array
    {
        [$league] = $this->participant($viewer, $uuid);
        if ((int) $league['created_by'] !== $viewer && !in_array($groupRole, ['owner', 'admin'], true)) {
            throw new InvalidArgumentException('Ligu zruší zakladatel nebo správce skupiny.');
        }
        if ($this->repo->transition((int) $league['id'], ['setup', 'running'], ['status' => 'cancelled', 'open_key' => null, 'completed_at' => $this->now()])) {
            $this->repo->db()->query("UPDATE social_league_matches SET status = 'void' WHERE league_id = ? AND status IN ('pending', 'in_progress')", [(int) $league['id']]);
            $this->touch($league);
            $this->event($league, 'league-cancelled:' . $league['uuid'], 'league_cancelled', $this->name($viewer) . ' zrušil ligu „' . $league['title'] . '“.', 'xmark.circle', $viewer);
        }

        return $this->repo->byId((int) $league['id']) ?? $league;
    }

    /**
     * Nová sezóna skončené ligy: stejná pravidla, pozvaní současní členové skupiny.
     *
     * @return array<string, mixed>
     */
    public function newSeason(int $viewer, string $uuid, array $group, string $groupRole, string $clientKey): array
    {
        [$league] = $this->participant($viewer, $uuid);
        if ($league['status'] !== 'completed') {
            throw new InvalidArgumentException('Novou sezónu jde založit po skončení ligy.');
        }
        // Opakovaný požadavek (stejný klíč) vrátí už založenou sezónu.
        $replay = $this->repo->byClientKey($viewer, trim($clientKey));
        if ($replay !== null) {
            return $replay;
        }
        if ($this->superseded($league)) {
            throw new InvalidArgumentException('Ve skupině už je novější liga.');
        }
        $rules = BattleView::rules($league);

        return $this->create($viewer, $group, $groupRole, [
            'title' => (string) $league['title'],
            'rules' => $rules,
            'rounds' => (int) $league['rounds'],
            'pointsWin' => (int) $league['points_win'],
            'pointsLoss' => (int) $league['points_loss'],
            'roundDays' => (int) $league['round_days'],
        ], $clientKey, $league);
    }

    // MARK: Zápasy

    /**
     * Hráč zápasu ho spustí: založí soukromou online lobby s pravidly ligy a pozve soupeře.
     * Souběh obou hráčů vyhraje jeden (podmíněný přechod), druhý vstoupí přes joinMatch().
     *
     * @return array{fixture: array<string, mixed>, match: array<string, mixed>}
     */
    public function startMatch(int $viewer, string $matchUuid): array
    {
        [$fixture, $league] = $this->fixture($viewer, $matchUuid);
        $fixture = $this->refreshFixture($fixture);
        if ($fixture['status'] === 'in_progress' && $fixture['match_public_id'] !== null) {
            return ['fixture' => $fixture, 'match' => (int) $fixture['host_id'] === $viewer ? $this->showMatch($viewer, $fixture) : $this->acceptMatch($viewer, $fixture)];
        }
        if ($league['status'] !== 'running' || $fixture['status'] !== 'pending') {
            throw new InvalidArgumentException('Tenhle zápas teď hrát nejde.');
        }
        if (strtotime((string) $fixture['due_at'] . ' UTC') < ($this->clock)()) {
            throw new InvalidArgumentException('Termín kola už vypršel.');
        }
        if ($this->people->blockedEitherWay((int) $fixture['home_id'], (int) $fixture['away_id'])) {
            throw new InvalidArgumentException('Tenhle zápas hrát nejde.');
        }
        if (!$this->repo->transitionMatch((int) $fixture['id'], ['pending'], ['status' => 'in_progress', 'host_id' => $viewer, 'match_public_id' => null, 'invite_id' => null,
            'lobby_expires_at' => gmdate('Y-m-d H:i:s', ($this->clock)() + self::LOBBY_TTL)])) {
            throw new InvalidArgumentException('Zápas už spouští soupeř. Za chvíli se připoj.');
        }
        $other = (int) $fixture['home_id'] === $viewer ? (int) $fixture['away_id'] : (int) $fixture['home_id'];
        try {
            $user = $this->main->fetch('SELECT * FROM users WHERE id = ?', [$viewer]) ?? throw new SocialNotFound('Hráč neexistuje.');
            $online = ($this->online)();
            $lobby = OnlineX01::lobby(BattleView::rules($league) + ['kind' => 'classic', 'visibility' => 'private']);
            $match = $online->create($user, $lobby);
            $publicId = (string) $match['id'];
            $online->invite($user, $publicId, $other, true);
            $invite = $this->main->fetch(
                'SELECT i.id FROM online_invites i JOIN matches m ON m.id = i.match_id WHERE m.public_id = ? AND i.invitee_id = ?',
                [$publicId, $other]
            );
            $this->repo->updateMatch((int) $fixture['id'], [
                'match_public_id' => $publicId,
                'invite_id' => $invite === null ? null : (int) $invite['id'],
                'lobby_expires_at' => gmdate('Y-m-d H:i:s', ($this->clock)() + self::LOBBY_TTL),
            ]);
        } catch (\Throwable $e) {
            $this->repo->updateMatch((int) $fixture['id'], ['status' => 'pending', 'host_id' => null, 'match_public_id' => null, 'invite_id' => null, 'lobby_expires_at' => null]);
            if ($e instanceof OnlineMatchException) {
                throw new InvalidArgumentException($e->getMessage());
            }
            throw $e;
        }
        $this->touch($league);

        return ['fixture' => $this->repo->matchById((int) $fixture['id']) ?? $fixture, 'match' => $match];
    }

    /** Druhý hráč vstoupí do lobby ligového zápasu. @return array{fixture: array<string, mixed>, match: array<string, mixed>} */
    public function joinMatch(int $viewer, string $matchUuid): array
    {
        [$fixture] = $this->fixture($viewer, $matchUuid);
        $fixture = $this->refreshFixture($fixture);
        if ($fixture['status'] !== 'in_progress' || $fixture['match_public_id'] === null) {
            throw new InvalidArgumentException('Zápas ještě nikdo nespustil.');
        }

        return ['fixture' => $fixture, 'match' => (int) $fixture['host_id'] === $viewer ? $this->showMatch($viewer, $fixture) : $this->acceptMatch($viewer, $fixture)];
    }

    /**
     * Domluvený termín zápasu (null = zrušit). Musí být před koncem kola; soupeř dostane push.
     *
     * @return array<string, mixed>
     */
    public function schedule(int $viewer, string $matchUuid, ?string $at): array
    {
        [$fixture, $league] = $this->fixture($viewer, $matchUuid);
        if ($league['status'] !== 'running' || $fixture['status'] !== 'pending') {
            throw new InvalidArgumentException('Tenhle zápas už naplánovat nejde.');
        }
        $when = null;
        if ($at !== null && trim($at) !== '') {
            $ts = strtotime($at);
            if ($ts === false) {
                throw new InvalidArgumentException('Neplatný termín.');
            }
            if ($ts < ($this->clock)() + 300 || $ts > strtotime((string) $fixture['due_at'] . ' UTC')) {
                throw new InvalidArgumentException('Termín musí být nejdřív za 5 minut a nejpozději do konce kola.');
            }
            $when = gmdate('Y-m-d H:i:s', $ts);
        }
        $this->repo->updateMatch((int) $fixture['id'], ['scheduled_at' => $when]);
        $this->touch($league);
        $other = (int) $fixture['home_id'] === $viewer ? (int) $fixture['away_id'] : (int) $fixture['home_id'];
        ($this->push)($viewer, $other, $this->conversationUuid($league), $when === null
            ? 'zrušil termín ligového zápasu.'
            : 'navrhuje ligový zápas ' . gmdate('j. n. \v H:i', (int) strtotime($when . ' UTC')) . ' (UTC).');

        return $this->repo->matchById((int) $fixture['id']) ?? $fixture;
    }

    /**
     * Dohraný online zápas (volá se po commitu pro každého hráče). Výsledek se spočítá z logů serveru,
     * zápas se dokončí jen jednou, do skupiny jde výsledek a tabulka se přepočítá.
     */
    public function recordMatch(string $matchPublicId): void
    {
        if (!self::enabled()) {
            return;
        }
        $fixture = $this->repo->matchByPublicId($matchPublicId);
        if ($fixture === null || $fixture['status'] !== 'in_progress') {
            return;
        }
        $result = OnlineResult::read($this->main, $matchPublicId, (int) $fixture['home_id'], (int) $fixture['away_id']);
        if ($result === null) {
            return;
        }
        $winner = (int) $result['winnerId'];
        if (!$this->repo->transitionMatch((int) $fixture['id'], ['in_progress'], [
            'status' => 'completed',
            'winner_id' => $winner,
            'result' => json_encode($result, JSON_THROW_ON_ERROR),
            'completed_at' => $this->now(),
        ])) {
            return;
        }
        $league = $this->repo->byId((int) $fixture['league_id']);
        if ($league === null) {
            return;
        }
        $this->touch($league);
        if ($this->postSystem !== null) {
            $messageId = ($this->postSystem)((int) $league['conversation_id'], 'league-result:' . $fixture['uuid'], 'league_result', ['match' => (int) $fixture['id'],
                'text' => $this->name((int) $fixture['home_id']) . ' ' . self::legs($result, (int) $fixture['home_id']) . ':' . self::legs($result, (int) $fixture['away_id']) . ' ' . $this->name((int) $fixture['away_id']) . ' (' . $league['title'] . ')']);
            $this->repo->updateMatch((int) $fixture['id'], ['result_message_id' => $messageId]);
        }
        $loser = $winner === (int) $fixture['home_id'] ? (int) $fixture['away_id'] : (int) $fixture['home_id'];
        $conversation = $this->conversationUuid($league);
        $score = self::legs($result, $winner) . ':' . self::legs($result, $loser);
        ($this->push)($loser, $winner, $conversation, 'Vyhrál jsi ligový zápas ' . $score . '. Tabulka je aktualizovaná.');
        ($this->push)($winner, $loser, $conversation, 'Ligový zápas skončil ' . self::legs($result, $loser) . ':' . self::legs($result, $winner) . '.');
        $this->completeIfDone($league);
    }

    /**
     * Úklid (cron): zápasy po termínu kola propadnou (bez bodů), rozehraná lobby po 15 min bez zápasu
     * se vrátí k odehrání, den před koncem kola připomínka, ligy bez dalších zápasů se vyhodnotí.
     *
     * @return array{voided: int, reminded: int, completed: int}
     */
    public function sweep(): array
    {
        if (!self::enabled()) {
            return ['voided' => 0, 'reminded' => 0, 'completed' => 0];
        }
        $now = ($this->clock)();
        $voided = 0;
        $reminded = 0;
        foreach ($this->repo->dueMatches(gmdate('Y-m-d H:i:s', $now + self::REMIND_BEFORE)) as $fixture) {
            $fixture = $this->refreshFixture($fixture);
            $due = (int) strtotime((string) $fixture['due_at'] . ' UTC');
            if ($due <= $now && $fixture['status'] === 'pending') {
                if ($this->repo->transitionMatch((int) $fixture['id'], ['pending'], ['status' => 'void', 'completed_at' => gmdate('Y-m-d H:i:s', $now)])) {
                    $voided++;
                    $league = $this->repo->byId((int) $fixture['league_id']);
                    if ($league !== null) {
                        $this->touch($league);
                    }
                }
            } elseif ($due > $now && $fixture['status'] === 'pending' && $fixture['reminded_at'] === null) {
                $this->repo->updateMatch((int) $fixture['id'], ['reminded_at' => gmdate('Y-m-d H:i:s', $now)]);
                $league = $this->repo->byId((int) $fixture['league_id']);
                if ($league !== null) {
                    $home = (int) $fixture['home_id'];
                    $away = (int) $fixture['away_id'];
                    $conversation = $this->conversationUuid($league);
                    ($this->push)($away, $home, $conversation, 'Ligový zápas je potřeba odehrát do zítřka (' . $league['title'] . ').');
                    ($this->push)($home, $away, $conversation, 'Ligový zápas je potřeba odehrát do zítřka (' . $league['title'] . ').');
                    $reminded++;
                }
            }
        }
        $completed = 0;
        foreach ($this->repo->finishedRunning() as $league) {
            if ($this->completeIfDone($league)) {
                $completed++;
            }
        }

        return ['voided' => $voided, 'reminded' => $reminded, 'completed' => $completed];
    }

    /** Liga bez dalších zápasů se vyhodnotí: vítěz podle tabulky, výsledek do skupiny, push hráčům. */
    private function completeIfDone(array $league): bool
    {
        if ($league['status'] !== 'running' || $this->repo->hasOpenMatches((int) $league['id'])) {
            return false;
        }
        $table = LeagueTable::compute($league, $this->repo->matches((int) $league['id']), $this->repo->joinedIds((int) $league['id']));
        $leader = $table[0] ?? null;
        $winner = $leader !== null && $leader['played'] > 0 ? (int) $leader['userId'] : null;
        if (!$this->repo->transition((int) $league['id'], ['running'], [
            'status' => 'completed', 'open_key' => null, 'winner_id' => $winner, 'completed_at' => $this->now(),
        ])) {
            return false;
        }
        $this->touch($league);
        if ($this->postSystem !== null) {
            ($this->postSystem)((int) $league['conversation_id'], 'league-final:' . $league['uuid'], 'league_result', ['league' => (int) $league['id'], 'final' => true,
                'text' => 'Liga „' . $league['title'] . '“ skončila' . ($winner === null ? '.' : ': vyhrál ' . $this->name($winner) . '.')]);
        }
        $conversation = $this->conversationUuid($league);
        $name = $winner === null ? null : $this->name($winner);
        foreach ($this->repo->joinedIds((int) $league['id']) as $player) {
            $from = $winner !== null && $winner !== $player ? $winner : (int) $league['created_by'];
            if ($from === $player) {
                $from = (int) ($table[1]['userId'] ?? 0);
            }
            ($this->push)($from, $player, $conversation, $winner === $player
                ? 'Vyhrál jsi ligu „' . $league['title'] . '“! 🏆'
                : 'Liga „' . $league['title'] . '“ skončila' . ($name === null ? '.' : ', vyhrál ' . $name . '.'));
        }

        return true;
    }

    // MARK: Pohled

    /**
     * League Hub skupiny: aktuální (otevřená nebo poslední) liga a minulé sezóny.
     *
     * @param array<string, mixed> $group
     * @return array<string, mixed>
     */
    public function hub(int $viewer, array $group, string $role): array
    {
        if (!self::enabled()) {
            return ['league' => null, 'seasons' => [], 'canCreateLeague' => false, 'leaguesEnabled' => false];
        }
        $leagues = $this->repo->inConversation((int) $group['id'], 12);
        $current = $leagues[0] ?? null;
        $past = array_values(array_filter($leagues, static fn (array $l): bool => $current === null || (int) $l['id'] !== (int) $current['id']));
        $winners = $this->people->users(array_values(array_filter(array_map(static fn (array $l): int => (int) ($l['winner_id'] ?? 0), $past))));

        return [
            'league' => $current === null ? null : $this->detail($viewer, $current, $role),
            'seasons' => array_map(static fn (array $l): array => [
                'leagueId' => (string) $l['uuid'],
                'title' => (string) $l['title'],
                'season' => (int) $l['season'],
                'status' => (string) $l['status'],
                'winner' => $winners[(int) ($l['winner_id'] ?? 0)] ?? null,
                'completedAt' => $l['completed_at'] === null ? null : self::iso((string) $l['completed_at']),
            ], $past),
            'canCreateLeague' => in_array($role, ['owner', 'admin'], true) && ($current === null || !in_array($current['status'], LeagueRepository::OPEN, true)),
            'leaguesEnabled' => true,
        ];
    }

    /**
     * Celý detail ligy: hráči, tabulka se statistikami, rozpis po kolech, moje zápasy, výsledky, akce.
     *
     * @param array<string, mixed> $league
     * @return array<string, mixed>
     */
    public function detail(int $viewer, array $league, string $role = 'member'): array
    {
        $summary = $this->summary($viewer, $league, $role);
        $matches = $this->repo->matches((int) $league['id']);
        $joined = $this->repo->joinedIds((int) $league['id']);
        $users = $this->people->users(array_values(array_unique([...$joined, ...array_map(static fn (array $m): int => (int) $m['home_id'], $matches), ...array_map(static fn (array $m): int => (int) $m['away_id'], $matches)])));
        $table = array_map(static function (array $row) use ($users, $viewer): array {
            $row['player'] = $users[$row['userId']] ?? null;
            $row['me'] = (int) $row['userId'] === $viewer;
            unset($row['userId']);

            return $row;
        }, LeagueTable::compute($league, $matches, $joined));
        $rounds = [];
        $mine = [];
        $results = [];
        foreach ($matches as $match) {
            $view = $this->fixtureView($viewer, $league, $match, $users);
            $rounds[(int) $match['round']]['round'] = (int) $match['round'];
            $rounds[(int) $match['round']]['dueAt'] = self::iso((string) $match['due_at']);
            $rounds[(int) $match['round']]['matches'][] = $view;
            if ($view['mine'] && in_array($view['status'], ['pending', 'in_progress'], true)) {
                $mine[] = $view;
            }
            if ($view['status'] === 'completed') {
                $results[] = $view;
            }
        }
        usort($results, static fn (array $a, array $b): int => strcmp((string) $b['completedAt'], (string) $a['completedAt']));

        return $summary + [
            'table' => $table,
            'leaders' => LeagueTable::leaders($table),
            'schedule' => array_values($rounds),
            'myMatches' => $mine,
            'results' => array_slice($results, 0, 20),
        ];
    }

    /**
     * Krátký pohled na ligu (karta v chatu): stav, pravidla, přihlášky, vedoucí hráč, moje akce.
     *
     * @param array<string, mixed> $league
     * @return array<string, mixed>
     */
    public function summary(int $viewer, array $league, string $role = 'member'): array
    {
        $members = $this->repo->members((int) $league['id']);
        $users = $this->people->users(array_keys($members));
        $mine = $members[$viewer]['status'] ?? null;
        $joined = array_keys(array_filter($members, static fn (array $m): bool => $m['status'] === 'joined'));
        $waiting = array_keys(array_filter($members, static fn (array $m): bool => $m['status'] === 'invited'));
        $creator = (int) $league['created_by'] === $viewer;
        $status = (string) $league['status'];
        $rules = BattleView::rules($league);
        $actions = [];
        if ($status === 'setup') {
            if ($mine === 'invited' || $mine === 'declined') {
                $actions[] = 'join';
            }
            if ($mine !== 'declined' && !$creator && $mine !== null) {
                $actions[] = 'decline';
            }
            // Spustit jde až s dostatkem přihlášených; do té doby karta ukazuje, na koho se čeká.
            if ($creator && count($joined) >= self::MIN_PLAYERS) {
                $actions[] = 'start';
            }
        }
        if (in_array($status, ['setup', 'running'], true) && ($creator || in_array($role, ['owner', 'admin'], true))) {
            $actions[] = 'cancel';
        }
        if ($status === 'completed' && in_array($role, ['owner', 'admin'], true) && !$this->superseded($league)) {
            $actions[] = 'newSeason';
        }
        $progress = null;
        if ($status !== 'setup') {
            $row = $this->repo->db()->fetch(
                "SELECT COUNT(*) AS total, SUM(status IN ('completed', 'void')) AS done FROM social_league_matches WHERE league_id = ?",
                [(int) $league['id']]
            );
            $progress = ['played' => (int) ($row['done'] ?? 0), 'total' => (int) ($row['total'] ?? 0)];
        }
        $leader = null;
        if ($status !== 'setup') {
            $table = LeagueTable::compute($league, $this->repo->matches((int) $league['id']), $joined);
            if (($table[0]['played'] ?? 0) > 0) {
                $leader = ['player' => $users[$table[0]['userId']] ?? null, 'points' => $table[0]['points']];
            }
        }

        return [
            'leagueId' => (string) $league['uuid'],
            'title' => (string) $league['title'],
            'season' => (int) $league['season'],
            'status' => $status,
            'rules' => $rules,
            'rulesTitle' => BattleView::title($rules),
            'rounds' => (int) $league['rounds'],
            'pointsWin' => (int) $league['points_win'],
            'pointsLoss' => (int) $league['points_loss'],
            'roundDays' => (int) $league['round_days'],
            'creator' => $users[(int) $league['created_by']] ?? null,
            'players' => array_values(array_filter(array_map(static fn (int $id): ?array => $users[$id] ?? null, $joined))),
            'invitedCount' => count($waiting),
            // Pozvaní, kteří ještě neodpověděli (přihlášky), a kolik hráčů je potřeba na start.
            'waiting' => array_values(array_filter(array_map(static fn (int $id): ?array => $users[$id] ?? null, $waiting))),
            'declinedCount' => count(array_filter($members, static fn (array $m): bool => $m['status'] === 'declined')),
            'minPlayers' => self::MIN_PLAYERS,
            'isCreator' => $creator,
            'myStatus' => $mine,
            'progress' => $progress,
            'leader' => $leader,
            'winner' => $league['winner_id'] === null ? null : ($users[(int) $league['winner_id']] ?? $this->people->users([(int) $league['winner_id']])[(int) $league['winner_id']] ?? null),
            'startedAt' => $league['started_at'] === null ? null : self::iso((string) $league['started_at']),
            'endsAt' => $league['ends_at'] === null ? null : self::iso((string) $league['ends_at']),
            'actions' => $actions,
            'updatedAt' => self::isoMillis((string) $league['updated_at']),
        ];
    }

    /**
     * Ligový zápas pro klienta.
     *
     * @param array<string, mixed> $league
     * @param array<string, mixed> $match
     * @param array<int, array<string, mixed>> $users
     * @return array<string, mixed>
     */
    public function fixtureView(int $viewer, array $league, array $match, array $users): array
    {
        $home = (int) $match['home_id'];
        $away = (int) $match['away_id'];
        $mine = $viewer === $home || $viewer === $away;
        $status = (string) $match['status'];
        $result = $match['result'] === null ? null : json_decode((string) $match['result'], true);
        $actions = [];
        if ($mine && $league['status'] === 'running') {
            if ($status === 'pending' && strtotime((string) $match['due_at'] . ' UTC') >= ($this->clock)()) {
                $actions = ['play', 'schedule'];
            } elseif ($status === 'in_progress') {
                $actions = [(int) $match['host_id'] === $viewer ? 'continue' : 'join'];
            }
        }
        $line = static function (int $id) use ($result): ?array {
            $p = is_array($result) ? ($result['players'][(string) $id] ?? null) : null;

            return is_array($p) ? $p : null;
        };

        return [
            'matchId' => (string) $match['uuid'],
            'leagueId' => (string) $league['uuid'],
            'round' => (int) $match['round'],
            'home' => $users[$home] ?? null,
            'away' => $users[$away] ?? null,
            'status' => $status,
            'mine' => $mine,
            'dueAt' => self::iso((string) $match['due_at']),
            'scheduledAt' => $match['scheduled_at'] === null ? null : self::iso((string) $match['scheduled_at']),
            'winner' => $match['winner_id'] === null ? null : ((int) $match['winner_id'] === $home ? 'home' : 'away'),
            'homeLine' => $line($home),
            'awayLine' => $line($away),
            'forfeit' => is_array($result) && ($result['forfeit'] ?? false) === true,
            'completedAt' => $match['completed_at'] === null ? null : self::iso((string) $match['completed_at']),
            'actions' => $actions,
        ];
    }

    // MARK: Pomocné

    /**
     * Liga a můj řádek hráče; musím být současný člen skupiny a pozvaný hráč ligy.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public function participant(int $viewer, string $uuid): array
    {
        $league = $this->repo->byUuid(trim($uuid)) ?? throw new SocialNotFound('Liga neexistuje.');
        $groupMember = $this->messages->member((int) $league['conversation_id'], $viewer);
        if ($groupMember === null || $groupMember['left_at'] !== null) {
            throw new SocialNotFound('Liga neexistuje.');
        }
        $member = $this->repo->member((int) $league['id'], $viewer);
        if ($member === null) {
            // Člen, který přišel do skupiny až po založení ligy: během přihlášek se může přidat.
            if ($league['status'] !== 'setup') {
                throw new InvalidArgumentException('V této lize nehraješ.');
            }
            $this->repo->addMember((int) $league['id'], $viewer, 'invited');
            $member = $this->repo->member((int) $league['id'], $viewer) ?? throw new SocialNotFound('Liga neexistuje.');
        }

        return [$league, $member];
    }

    /** Liga pro člena skupiny (čtení, i bez účasti v lize). @return array<string, mixed> */
    public function visible(int $viewer, string $uuid): array
    {
        $league = $this->repo->byUuid(trim($uuid)) ?? throw new SocialNotFound('Liga neexistuje.');
        $groupMember = $this->messages->member((int) $league['conversation_id'], $viewer);
        if ($groupMember === null || $groupMember['left_at'] !== null) {
            throw new SocialNotFound('Liga neexistuje.');
        }

        return $league;
    }

    /**
     * Ligový zápas, ve kterém hraju: [zápas, liga].
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function fixture(int $viewer, string $matchUuid): array
    {
        $fixture = $this->repo->matchByUuid(trim($matchUuid)) ?? throw new SocialNotFound('Zápas neexistuje.');
        $league = $this->visible($viewer, (string) ($this->repo->byId((int) $fixture['league_id'])['uuid'] ?? ''));
        if ((int) $fixture['home_id'] !== $viewer && (int) $fixture['away_id'] !== $viewer) {
            throw new InvalidArgumentException('V tomhle zápase nehraješ.');
        }

        return [$fixture, $league];
    }

    /**
     * Rozehraný zápas podle stavu online zápasu (jako u Dart Battle): dohraný se zapíše, zaniklá nebo
     * prošlá lobby bez výsledku vrátí zápas k odehrání.
     *
     * @param array<string, mixed> $fixture
     * @return array<string, mixed>
     */
    private function refreshFixture(array $fixture): array
    {
        if ($fixture['status'] !== 'in_progress') {
            return $fixture;
        }
        $match = $fixture['match_public_id'] === null ? null : $this->main->fetch(
            "SELECT status, expires_at FROM matches WHERE public_id = ? AND kind = 'online'",
            [(string) $fixture['match_public_id']]
        );
        if ($match === null && $fixture['match_public_id'] === null) {
            // Spouštění lobby se nepovedlo dokončit (spadlo mezi přechodem a založením): po TTL zpět.
            if ($fixture['lobby_expires_at'] !== null && strtotime((string) $fixture['lobby_expires_at'] . ' UTC') > ($this->clock)()) {
                return $fixture;
            }
        }
        if ($match !== null && in_array($match['status'], ['finished', 'abandoned'], true)) {
            $this->recordMatch((string) $fixture['match_public_id']);
            $fresh = $this->repo->matchById((int) $fixture['id']) ?? $fixture;
            if ($fresh['status'] !== 'in_progress') {
                return $fresh;
            }
        }
        $dead = $match === null || in_array($match['status'], ['abandoned', 'deleted'], true)
            || ($match['status'] === 'lobby' && (
                ($match['expires_at'] !== null && strtotime((string) $match['expires_at'] . ' UTC') <= ($this->clock)())
                || ($fixture['lobby_expires_at'] !== null && strtotime((string) $fixture['lobby_expires_at'] . ' UTC') <= ($this->clock)())
            ));
        if ($dead && $this->repo->transitionMatch((int) $fixture['id'], ['in_progress'], [
            'status' => 'pending', 'host_id' => null, 'match_public_id' => null, 'invite_id' => null, 'lobby_expires_at' => null,
        ])) {
            $league = $this->repo->byId((int) $fixture['league_id']);
            if ($league !== null) {
                $this->touch($league);
            }

            return $this->repo->matchById((int) $fixture['id']) ?? $fixture;
        }

        return $fixture;
    }

    /** @param array<string, mixed> $fixture @return array<string, mixed> */
    private function showMatch(int $viewer, array $fixture): array
    {
        try {
            return ($this->online)()->show($viewer, (string) $fixture['match_public_id']);
        } catch (OnlineMatchException $e) {
            throw new InvalidArgumentException($e->getMessage());
        }
    }

    /** @param array<string, mixed> $fixture @return array<string, mixed> */
    private function acceptMatch(int $viewer, array $fixture): array
    {
        $member = $this->main->fetch("SELECT 1 AS x FROM matches WHERE client_id = ? AND user_id = ? AND kind = 'online'", [(string) $fixture['match_public_id'], $viewer]);
        $invite = (int) ($fixture['invite_id'] ?? 0);
        $pending = $invite > 0 && $this->main->fetch("SELECT 1 AS x FROM online_invites WHERE id = ? AND status = 'pending'", [$invite]) !== null;
        if ($member !== null || !$pending) {
            return $this->showMatch($viewer, $fixture);
        }
        $user = $this->main->fetch('SELECT * FROM users WHERE id = ?', [$viewer]) ?? throw new SocialNotFound('Hráč neexistuje.');
        try {
            return ($this->online)()->acceptInvite($user, $invite);
        } catch (OnlineMatchException $e) {
            throw new InvalidArgumentException($e->getMessage());
        }
    }

    /** Karta ligy v chatu se změnila: posune verzi zprávy (klienti ji dostanou přes changed_since). @param array<string, mixed> $league */
    private function touch(array $league): void
    {
        $this->repo->update((int) $league['id'], ['updated_at' => MessageRepository::now3()]);
        $fresh = $this->repo->byId((int) $league['id']);
        $messageId = $fresh['message_id'] ?? $league['message_id'] ?? null;
        if ($messageId !== null) {
            $this->messages->touchMessage((int) $messageId);
        }
    }

    /** @param array<string, mixed> $league */
    private function event(array $league, string $clientId, string $type, string $text, string $icon, ?int $actor = null): void
    {
        if ($this->postSystem !== null) {
            ($this->postSystem)((int) $league['conversation_id'], $clientId, 'system_event', ['type' => $type, 'text' => $text, 'icon' => $icon, 'actor' => $actor]);
        }
    }

    /** @param array<string, mixed> $league */
    private function conversationUuid(array $league): string
    {
        return (string) ($this->messages->conversationById((int) $league['conversation_id'])['uuid'] ?? '');
    }

    /** @param array<string, mixed> $result */
    private static function legs(array $result, int $userId): int
    {
        return (int) ($result['players'][(string) $userId]['legs'] ?? 0);
    }

    private function name(int $userId): string
    {
        $user = $this->people->users([$userId])[$userId] ?? [];
        $name = trim((string) ($user['first'] ?? '') . ' ' . (string) ($user['last'] ?? ''));

        return $name !== '' ? $name : (string) ($user['username'] ?? 'Hráč');
    }

    private function now(): string
    {
        return gmdate('Y-m-d H:i:s', ($this->clock)());
    }

    /** Ve skupině po lize vznikla další (nová sezóna jde jen z té poslední). */
    private function superseded(array $league): bool
    {
        return $this->repo->db()->fetch(
            'SELECT id FROM social_leagues WHERE conversation_id = ? AND id > ? LIMIT 1',
            [(int) $league['conversation_id'], (int) $league['id']]
        ) !== null;
    }

    private static function plural(int $n, string $one, string $few, string $many): string
    {
        return $n === 1 ? $one : ($n >= 2 && $n <= 4 ? $few : $many);
    }

    public static function iso(string $dateTime): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($dateTime . ' UTC'));
    }

    private static function isoMillis(string $dateTime): string
    {
        $frac = str_contains($dateTime, '.') ? substr(explode('.', $dateTime, 2)[1] . '000', 0, 3) : '000';

        return gmdate('Y-m-d\TH:i:s', (int) strtotime(substr($dateTime, 0, 19) . ' UTC')) . '.' . $frac . 'Z';
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
