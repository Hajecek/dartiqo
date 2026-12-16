<?php

declare(strict_types=1);

namespace App\Social\Messages\Watch;

use App\Core\Database;
use App\Social\SocialPeople;

/** Registr zdrojů Watch Together. */
final class WatchProviders
{
    /** @var array<string, WatchProvider> */
    private array $providers = [];

    /** @param list<WatchProvider> $providers */
    public function __construct(array $providers)
    {
        foreach ($providers as $provider) {
            $this->providers[$provider->source()] = $provider;
        }
    }

    /**
     * Výchozí sada: živé zápasy Dartiqo a profesionální zdroj podle prostředí serveru
     * (`SOCIAL_PRO_DARTS_PROVIDER`; dokud žádný poskytovatel není, zůstává nenapojený).
     */
    public static function make(Database $main, SocialPeople $people): self
    {
        return new self([new DartiqoLiveProvider($main, $people), self::pro()]);
    }

    private static function pro(): WatchProvider
    {
        // Místo pro napojení: match ((string) getenv('SOCIAL_PRO_DARTS_PROVIDER')) { 'nazev' => new NazevProvider(...), ... }
        return new UnconfiguredProProvider();
    }

    public function get(string $source): ?WatchProvider
    {
        return $this->providers[$source] ?? null;
    }

    /** @return list<WatchProvider> */
    public function all(): array
    {
        return array_values($this->providers);
    }
}
