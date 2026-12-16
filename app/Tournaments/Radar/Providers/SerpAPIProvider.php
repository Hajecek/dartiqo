<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

use App\Tournaments\Radar\DiscoveryResult;
use App\Tournaments\Radar\ProviderUnavailable;
use App\Tournaments\Radar\UsageMeter;
use App\Tournaments\Support\SafeHttp;

/** Volitelně: Google výsledky přes SerpAPI (SERPAPI_KEY). Výsledky jdou do fronty k extrakci. */
final class SerpAPIProvider implements SearchProvider
{
    public function __construct(private readonly UsageMeter $meter, private readonly float $pricePerSearch)
    {
    }

    public function key(): string
    {
        return 'serpapi';
    }

    public function label(): string
    {
        return 'SerpAPI (Google)';
    }

    public function description(): string
    {
        return 'Indexované výsledky Googlu (včetně veřejných FB událostí). Placené, volitelné.';
    }

    public function paid(): bool
    {
        return true;
    }

    public function unavailableReason(): ?string
    {
        return (string) (getenv('SERPAPI_KEY') ?: '') === '' ? 'Chybí SERPAPI_KEY.' : null;
    }

    public function search(array $query, ?int $jobId = null): DiscoveryResult
    {
        if (($reason = $this->unavailableReason()) !== null) {
            throw new ProviderUnavailable($reason, false);
        }
        $this->meter->assertCanSpend(false, $this->pricePerSearch);
        $country = strtolower((string) ($query['country_code'] ?? 'cz'));
        $url = 'https://serpapi.com/search.json?' . http_build_query([
            'engine' => 'google', 'q' => (string) ($query['text'] ?? $query['query']), 'gl' => $country, 'hl' => $country === 'sk' ? 'sk' : 'cs',
            'num' => 20, 'api_key' => (string) getenv('SERPAPI_KEY'),
        ]);
        try {
            $res = SafeHttp::get($url, ['timeout' => 25, 'accept' => 'application/json', 'max_bytes' => 2_000_000]);
        } catch (\Throwable $e) {
            $this->meter->record('serpapi', 'search', null, [], 0, false, $e->getMessage(), $jobId, 0.0);
            throw new ProviderUnavailable('SerpAPI nedostupné: ' . $e->getMessage());
        }
        $ok = $res['status'] === 200;
        $this->meter->record('serpapi', 'search', null, [], 0, $ok, $ok ? null : 'HTTP ' . $res['status'], $jobId, $ok ? $this->pricePerSearch : 0.0);
        if (!$ok) {
            throw new ProviderUnavailable('SerpAPI HTTP ' . $res['status'], $res['status'] >= 500 || $res['status'] === 429);
        }
        $json = json_decode($res['body'], true) ?: [];
        $result = new DiscoveryResult();
        foreach ($json['organic_results'] ?? [] as $r) {
            $link = is_string($r['link'] ?? null) ? $r['link'] : null;
            if ($link === null) {
                continue;
            }
            // Facebook se bez přihlášení stáhnout nedá: zpracuje se jen veřejný úryvek z výsledku.
            $snippet = trim(($r['title'] ?? '') . "\n" . ($r['snippet'] ?? '') . "\n" . implode(' ', (array) ($r['rich_snippet']['top']['extensions'] ?? [])));
            $result->urls[] = ['url' => $link, 'trust' => 35, 'text' => DiscoveryResult::sourceType($link) !== 'website' ? $snippet : null];
        }

        return $result;
    }
}
