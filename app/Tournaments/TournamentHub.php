<?php

declare(strict_types=1);

namespace App\Tournaments;

use App\Core\Database;
use App\Tournaments\Community\Notifier;
use App\Tournaments\Geo\Geocoder;
use App\Tournaments\Ingest\ImportPipeline;
use App\Tournaments\Ingest\VerificationEngine;
use App\Tournaments\Radar\Cache;
use App\Tournaments\Radar\JobRunner;
use App\Tournaments\Radar\OpenAiClient;
use App\Tournaments\Radar\ProviderRegistry;
use App\Tournaments\Radar\QueryPlanner;
use App\Tournaments\Radar\RadarJobs;
use App\Tournaments\Radar\UsageMeter;
use App\Tournaments\Support\Audit;
use App\Tournaments\Support\RateLimit;

/** Sestavení modulu Tournament Hub + DartRadar AI (jedno místo, testy podstrčí DB i transporty). */
final class TournamentHub
{
    private static ?self $instance = null;

    public readonly TournamentSettings $settings;
    public readonly TournamentRepository $repo;
    public readonly UsageMeter $meter;
    public readonly Cache $cache;
    public readonly OpenAiClient $ai;
    public readonly ProviderRegistry $providers;
    public readonly Geocoder $geocoder;
    public readonly Notifier $notifier;
    public readonly VerificationEngine $verifier;
    public readonly ImportPipeline $pipeline;
    public readonly QueryPlanner $planner;
    public readonly Audit $audit;
    public readonly RateLimit $rates;

    public function __construct(public readonly Database $db, public readonly Database $main)
    {
        $this->settings = new TournamentSettings($db);
        $this->repo = new TournamentRepository($db);
        $this->meter = new UsageMeter($db, $this->settings);
        $this->cache = new Cache($db);
        $this->ai = new OpenAiClient($this->settings, $this->meter);
        $this->providers = new ProviderRegistry($db, $this->settings, $this->ai, $this->meter, $this->cache);
        $this->geocoder = new Geocoder($db);
        $this->notifier = new Notifier($db, $main);
        $this->verifier = new VerificationEngine($this->repo, $this->settings);
        $this->pipeline = new ImportPipeline($this->repo, $this->settings, $this->verifier, $this->geocoder, $this->notifier);
        $this->planner = new QueryPlanner($db, $this->settings);
        $this->audit = new Audit($db);
        $this->rates = new RateLimit($db);
    }

    public static function instance(): self
    {
        return self::$instance ??= new self(tournaments_db(), db());
    }

    public static function swap(?self $hub): void
    {
        self::$instance = $hub;
    }

    public function jobs(): RadarJobs
    {
        return new RadarJobs($this);
    }

    public function runner(): JobRunner
    {
        return new JobRunner($this);
    }

    /** Je DB modulu nainstalovaná? */
    public static function installedIn(Database $db): bool
    {
        try {
            $db->fetch('SELECT 1 FROM tournaments LIMIT 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
