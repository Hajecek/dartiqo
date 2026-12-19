<?php

declare(strict_types=1);

namespace App\Fantasy;

use App\Core\Database;
use App\Fantasy\Club\ClubService;
use App\Fantasy\Community\ClubProfiles;
use App\Fantasy\Community\Community;
use App\Fantasy\Community\DartiqoCommunity;
use App\Fantasy\Community\LeagueService;
use App\Fantasy\Community\NotificationService;
use App\Fantasy\Community\NotificationSweep;
use App\Fantasy\Community\ShareCards;
use App\Fantasy\Automation\JobQueue;
use App\Fantasy\Automation\JobRunner;
use App\Fantasy\Automation\JobScheduler;
use App\Fantasy\Data\DartConnectApiProvider;
use App\Fantasy\Data\DartsApiProvider;
use App\Fantasy\Data\DartScoresSync;
use App\Fantasy\Data\DataCache;
use App\Fantasy\Data\DataOrchestrator;
use App\Fantasy\Data\DataValidator;
use App\Fantasy\Data\FantasyDataCollector;
use App\Fantasy\Data\GameweekReadiness;
use App\Fantasy\Data\ImportJournal;
use App\Fantasy\Data\MatchContract;
use App\Fantasy\Data\OpenAiResponsesClient;
use App\Fantasy\Data\OpenAiWebSearchProvider;
use App\Fantasy\Data\RankingImporter;
use App\Fantasy\Data\ScopedProvider;
use App\Fantasy\Data\SeasonCalendarImporter;
use App\Fantasy\Data\SourceRegistry;
use App\Fantasy\Data\UsageMeter;
use App\Fantasy\Economy\Ledger;
use App\Fantasy\Pro\PlayerMatcher;
use App\Fantasy\Pro\PlayerMarket;
use App\Fantasy\Pro\ProDataImporter;
use App\Fantasy\Season\CategoryEngine;
use App\Fantasy\Season\SeasonPlanner;
use App\Fantasy\Season\SeasonService;
use App\Fantasy\Gameweek\GameweekCatalog;
use App\Fantasy\Gameweek\GameweekEngine;
use App\Fantasy\Scoring\LeaderboardService;
use App\Fantasy\Scoring\PriceEngine;
use App\Fantasy\Scoring\RewardEngine;
use App\Fantasy\Scoring\ScoringEngine;
use App\Fantasy\Team\RotationEngine;
use App\Fantasy\Team\TeamService;
use App\Fantasy\Support\Audit;
use App\Fantasy\Support\IdempotencyStore;
use App\Fantasy\Support\RateLimit;
use App\Fantasy\Support\SecretStore;

/** Skladba služeb modulu DARTIQO FANTASY nad jedním připojením k dartiqo_fantasy (líně, jedna instance na požadavek). */
final class Fantasy
{
    public readonly FantasySettings $settings;
    public readonly Audit $audit;
    public readonly Ledger $ledger;
    public readonly SeasonService $seasons;
    public readonly ClubService $clubs;
    public readonly PlayerMatcher $matcher;
    public readonly CategoryEngine $categories;
    public readonly PlayerMarket $market;
    public readonly RateLimit $rateLimit;
    public readonly IdempotencyStore $idempotency;
    public readonly UsageMeter $usage;
    public readonly SourceRegistry $sources;
    public readonly SecretStore $secrets;
    public readonly JobQueue $queue;
    public readonly DataCache $cache;
    public readonly RotationEngine $rotation;
    public readonly TeamService $teams;
    public readonly LeaderboardService $leaderboards;

    private ?NotificationService $notificationService = null;
    private ?\App\Fantasy\Club\LogoModeration $logoModeration = null;

    /** @param Community|null $community most do komunity Dartiqo (hlavní DB); v testech podvržený */
    public function __construct(public readonly Database $db, private ?Community $community = null)
    {
        $this->settings = new FantasySettings($db);
        $this->audit = new Audit($db);
        $this->ledger = new Ledger($db);
        $this->seasons = new SeasonService($db, $this->settings, $this->audit);
        $this->clubs = new ClubService($db, $this->seasons, $this->ledger, $this->audit);
        $this->matcher = new PlayerMatcher($db);
        $this->categories = new CategoryEngine($db);
        $this->market = new PlayerMarket($db);
        $this->rateLimit = new RateLimit($db);
        $this->idempotency = new IdempotencyStore($db);
        $this->usage = new UsageMeter($db, $this->settings);
        $this->sources = new SourceRegistry($db, $this->audit);
        $this->secrets = new SecretStore($db);
        $this->queue = new JobQueue($db);
        $this->cache = new DataCache($db);
        $this->rotation = new RotationEngine($db);
        $this->teams = new TeamService($db, $this->ledger, $this->rotation, $this->audit);
        $this->leaderboards = new LeaderboardService($db);
    }

    public function importer(): ProDataImporter
    {
        return new ProDataImporter($this->db, $this->matcher);
    }

    public function validator(): DataValidator
    {
        return new DataValidator($this->matcher, $this->settings, $this->sources);
    }

    public function collector(): FantasyDataCollector
    {
        $validator = $this->validator();

        return new FantasyDataCollector($this->db, $validator, $this->settings, new ImportJournal($this->db, $this->sources, $validator), $this->queue);
    }

    public function openAiClient(): OpenAiResponsesClient
    {
        return new OpenAiResponsesClient($this->settings, $this->usage, $this->cache, $this->secrets);
    }

    public function openAiProvider(?OpenAiResponsesClient $client = null): OpenAiWebSearchProvider
    {
        return new OpenAiWebSearchProvider($client ?? $this->openAiClient(), $this->sources);
    }

    public function calendarImporter(?FantasyDataCollector $collector = null): SeasonCalendarImporter
    {
        $collector ??= $this->collector();

        return new SeasonCalendarImporter($this->db, $this->validator(), $collector->journal(), $collector, $this->queue);
    }

    public function rankingImporter(?FantasyDataCollector $collector = null): RankingImporter
    {
        $collector ??= $this->collector();

        return new RankingImporter($this->db, $this->validator(), $collector->journal(), $collector);
    }

    /** Orchestrátor nad web search poskytovatelem (v testech FixtureProvider) a licencovaným API. */
    public function orchestrator(?ScopedProvider $search = null): DataOrchestrator
    {
        $collector = $this->collector();

        return new DataOrchestrator($this->sources, $collector, $this->calendarImporter($collector), $this->rankingImporter($collector),
            $search ?? $this->openAiProvider(), [new DartsApiProvider($this->sources, $this->secrets), new DartConnectApiProvider($this->sources, $this->secrets)], $this->settings->int('source_cooldown_hours'));
    }

    public function scheduler(): JobScheduler
    {
        return new JobScheduler($this->db, $this->queue, $this->settings);
    }

    public function runner(?ScopedProvider $search = null): JobRunner
    {
        $gw = fn (): GameweekEngine => $this->gameweeks();
        $season = fn (array $p): int => (int) ($p['season_id'] ?? $this->db->fetch('SELECT season_id FROM fantasy_gameweeks WHERE id = ?', [(int) ($p['gameweek_id'] ?? 0)])['season_id'] ?? 0);

        return new JobRunner($this->db, $this->queue, $this->settings, $this->orchestrator($search), [
            'advance_gameweeks' => fn (array $p): array => ['season' => $this->planner()->run()] + $gw()->tick(),
            'sync_dartscores' => fn (array $p): array => $this->dartScores()->run((int) ($p['tournament_id'] ?? 0)),
            'calculate_fantasy_points' => function (array $p) use ($gw): array {
                // Z turnaje (oprava výsledku / konec turnaje) na všechna jeho kola
                $ids = isset($p['gameweek_id']) ? [(int) $p['gameweek_id']] : array_map('intval', array_column($this->db->fetchAll('SELECT gameweek_id FROM fantasy_gameweek_tournaments WHERE tournament_id = ?', [(int) ($p['tournament_id'] ?? 0)]), 'gameweek_id'));

                return ['gameweeks' => array_map(static fn (int $id): array => ['id' => $id] + $gw()->score($id), $ids)];
            },
            'settle_gameweek' => static fn (array $p): array => $gw()->settle((int) $p['gameweek_id']),
            'update_leaderboards' => fn (array $p): array => $this->leaderboards->rebuild($season($p)),
            'update_player_prices' => fn (array $p): array => $this->prices()->update((int) $p['gameweek_id']),
            'fantasy_notifications' => fn (array $p): array => ['created' => $this->notificationSweep()->run(), 'push' => $this->notifications()->dispatch()],
        ]);
    }

    /** @param callable(string): array{status: int, body: string}|null $http v testech podvržené stahování */
    public function dartScores(?callable $http = null): DartScoresSync
    {
        return new DartScoresSync($this->db, $this->sources, $this->collector(), $this->matcher, $this->queue, $this->gameweeks(), $http);
    }

    public function planner(): SeasonPlanner
    {
        return new SeasonPlanner($this);
    }

    public function community(): Community
    {
        return $this->community ??= new DartiqoCommunity(db());
    }

    public function notifications(): NotificationService
    {
        return $this->notificationService ??= new NotificationService($this->db, $this->settings, $this->community());
    }

    public function notificationSweep(): NotificationSweep
    {
        return new NotificationSweep($this->db, $this->notifications(), $this->settings);
    }

    public function leagues(): LeagueService
    {
        return new LeagueService($this->db, $this->settings, $this->audit, $this->rateLimit, $this->queue, $this->leaderboards, $this->notifications(), $this->community());
    }

    public function shares(): ShareCards
    {
        return new ShareCards($this->db);
    }

    /** Vlastní logo klubu; kontrola obsahu přes Safety Shield (v testech podvržená). */
    public function logos(?\App\Fantasy\Club\LogoModeration $moderation = null): \App\Fantasy\Club\ClubLogos
    {
        return new \App\Fantasy\Club\ClubLogos($this->db, $moderation ?? $this->logoModeration ?? new \App\Fantasy\Club\ShieldLogoModeration());
    }

    /** Testy: náhradní kontrola obsahu loga. */
    public function setLogoModeration(?\App\Fantasy\Club\LogoModeration $moderation): void
    {
        $this->logoModeration = $moderation;
    }

    public function profiles(): ClubProfiles
    {
        return new ClubProfiles($this->db, $this->community());
    }

    public function xp(): \App\Fantasy\Club\ManagerXp
    {
        return new \App\Fantasy\Club\ManagerXp($this->db);
    }

    public function trophies(): \App\Fantasy\Progression\TrophyEngine
    {
        return new \App\Fantasy\Progression\TrophyEngine($this->db, $this->xp());
    }

    public function missions(): \App\Fantasy\Progression\MissionEngine
    {
        return new \App\Fantasy\Progression\MissionEngine($this->db);
    }

    public function divisions(): \App\Fantasy\Community\Divisions
    {
        return new \App\Fantasy\Community\Divisions($this->db);
    }

    public function headToHead(): \App\Fantasy\Community\HeadToHead
    {
        return new \App\Fantasy\Community\HeadToHead($this->db);
    }

    public function premierLeague(): \App\Fantasy\Special\PremierLeagueFantasy
    {
        return new \App\Fantasy\Special\PremierLeagueFantasy($this->db);
    }

    public function scout(): \App\Fantasy\Pro\Scout
    {
        return new \App\Fantasy\Pro\Scout($this->db, $this->rotation);
    }

    public function catalog(): GameweekCatalog
    {
        return new GameweekCatalog($this->db, $this->rotation);
    }

    public function scoring(): ScoringEngine
    {
        return new ScoringEngine($this->db, $this->rotation);
    }

    public function rewards(): RewardEngine
    {
        return new RewardEngine($this->db, $this->ledger, $this->queue);
    }

    public function prices(): PriceEngine
    {
        return new PriceEngine($this->db, $this->settings, $this->queue);
    }

    public function gameweeks(): GameweekEngine
    {
        return new GameweekEngine($this->db, $this->settings, $this->audit, $this->queue, $this->readiness(), $this->teams, $this->scoring(), $this->rewards(), $this->prices(), $this->leaderboards);
    }

    public function readiness(): GameweekReadiness
    {
        return new GameweekReadiness($this->db, $this->settings);
    }

    public function matchContract(): MatchContract
    {
        return new MatchContract($this->db);
    }
}
