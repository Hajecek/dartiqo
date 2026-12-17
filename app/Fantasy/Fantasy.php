<?php

declare(strict_types=1);

namespace App\Fantasy;

use App\Core\Database;
use App\Fantasy\Club\ClubService;
use App\Fantasy\Automation\JobQueue;
use App\Fantasy\Automation\JobRunner;
use App\Fantasy\Automation\JobScheduler;
use App\Fantasy\Data\DartConnectApiProvider;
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
use App\Fantasy\Season\SeasonService;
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

    public function __construct(public readonly Database $db)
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
            $search ?? $this->openAiProvider(), new DartConnectApiProvider($this->sources, $this->secrets), $this->settings->int('source_cooldown_hours'));
    }

    public function scheduler(): JobScheduler
    {
        return new JobScheduler($this->db, $this->queue, $this->settings);
    }

    public function runner(?ScopedProvider $search = null): JobRunner
    {
        return new JobRunner($this->db, $this->queue, $this->settings, $this->orchestrator($search));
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
