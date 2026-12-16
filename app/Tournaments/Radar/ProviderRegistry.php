<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

use App\Core\Database;
use App\Tournaments\Radar\Providers\ApifyProvider;
use App\Tournaments\Radar\Providers\CalendarImportProvider;
use App\Tournaments\Radar\Providers\CsoTerminovkaProvider;
use App\Tournaments\Radar\Providers\FacebookDiscoveryProvider;
use App\Tournaments\Radar\Providers\ManualImportProvider;
use App\Tournaments\Radar\Providers\OpenAIWebSearchProvider;
use App\Tournaments\Radar\Providers\PosterVisionProvider;
use App\Tournaments\Radar\Providers\Provider;
use App\Tournaments\Radar\Providers\RSSImportProvider;
use App\Tournaments\Radar\Providers\SerpAPIProvider;
use App\Tournaments\Radar\Providers\TurnajeOrgProvider;
use App\Tournaments\Radar\Providers\WebsiteImportProvider;
use App\Tournaments\TournamentSettings;

/** Všichni provideři a jejich zapnutí/konfigurace z tournament_provider_settings. */
final class ProviderRegistry
{
    /** @var array<string, Provider>|null */
    private ?array $providers = null;

    public function __construct(
        private readonly Database $db,
        private readonly TournamentSettings $settings,
        private readonly OpenAiClient $ai,
        private readonly UsageMeter $meter,
        private readonly Cache $cache,
    ) {
    }

    /** @return array<string, Provider> */
    public function all(): array
    {
        if ($this->providers === null) {
            $extractor = new Extractor($this->ai, $this->settings, $this->cache);
            $list = [
                new OpenAIWebSearchProvider($this->ai, $this->settings, $this->cache),
                new FacebookDiscoveryProvider($this->ai, $this->settings, $this->cache),
                new SerpAPIProvider($this->meter, $this->settings->float('price_serpapi_per_search')),
                new ApifyProvider($this->meter, $this->config('apify'), $this->settings->float('price_apify_per_run')),
                new WebsiteImportProvider(OpenAiClient::configured() || $this->aiTestable() ? $extractor : null),
                new CalendarImportProvider(),
                new CsoTerminovkaProvider($this->settings->int('cso_max_pages'), $this->aiTestable() ? 0 : 10_000),
                new TurnajeOrgProvider($this->settings->int('turnaje_org_days_ahead'), $this->settings->int('turnaje_org_max_pages'), $this->aiTestable() ? 0 : 700),
                new RSSImportProvider(OpenAiClient::configured() || $this->aiTestable() ? $extractor : null, $this->cache),
                new PosterVisionProvider($this->ai, $this->settings),
                new ManualImportProvider(),
            ];
            $this->providers = [];
            foreach ($list as $p) {
                $this->providers[$p->key()] = $p;
            }
        }

        return $this->providers;
    }

    /** Testy podstrčí transport OpenAI i bez klíče. */
    private function aiTestable(): bool
    {
        return getenv('TOURNAMENTS_TESTING') === '1';
    }

    public function get(string $key): Provider
    {
        return $this->all()[$key] ?? throw new \InvalidArgumentException('Neznámý provider.');
    }

    public function enabled(string $key): bool
    {
        $row = $this->db->fetch('SELECT enabled FROM tournament_provider_settings WHERE provider = ?', [$key]);

        return $row !== null && (int) $row['enabled'] === 1;
    }

    /** Zapnutý a připravený (má klíče a nastavení). */
    public function usable(string $key): bool
    {
        return $this->enabled($key) && $this->get($key)->unavailableReason() === null;
    }

    /** @return array<string, mixed> */
    public function config(string $key): array
    {
        $row = $this->db->fetch('SELECT config FROM tournament_provider_settings WHERE provider = ?', [$key]);
        $cfg = is_string($row['config'] ?? null) ? json_decode($row['config'], true) : null;

        return is_array($cfg) ? $cfg : [];
    }

    public function setEnabled(string $key, bool $on, ?int $actorId): void
    {
        $this->get($key);
        $this->db->query('INSERT INTO tournament_provider_settings (provider, enabled, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_by = VALUES(updated_by)', [$key, $on ? 1 : 0, $actorId]);
    }

    /** @param array<string, mixed> $config */
    public function setConfig(string $key, array $config, ?int $actorId): void
    {
        $this->get($key);
        $this->db->query('INSERT INTO tournament_provider_settings (provider, enabled, config, updated_by) VALUES (?, 0, ?, ?) ON DUPLICATE KEY UPDATE config = VALUES(config), updated_by = VALUES(updated_by)', [$key, json_encode($config, JSON_UNESCAPED_UNICODE), $actorId]);
        $this->providers = null;
    }
}
