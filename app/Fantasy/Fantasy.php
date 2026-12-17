<?php

declare(strict_types=1);

namespace App\Fantasy;

use App\Core\Database;
use App\Fantasy\Club\ClubService;
use App\Fantasy\Data\DataValidator;
use App\Fantasy\Data\FantasyDataCollector;
use App\Fantasy\Data\OpenAiResponsesClient;
use App\Fantasy\Data\OpenAiWebSearchProvider;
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
    }

    public function importer(): ProDataImporter
    {
        return new ProDataImporter($this->db, $this->matcher);
    }

    public function collector(): FantasyDataCollector
    {
        return new FantasyDataCollector($this->db, new DataValidator($this->matcher, $this->settings), $this->settings);
    }

    public function openAiClient(): OpenAiResponsesClient
    {
        return new OpenAiResponsesClient($this->settings, $this->usage);
    }

    public function openAiProvider(?OpenAiResponsesClient $client = null): OpenAiWebSearchProvider
    {
        return new OpenAiWebSearchProvider($client ?? $this->openAiClient());
    }
}
