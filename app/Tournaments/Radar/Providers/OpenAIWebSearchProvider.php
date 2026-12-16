<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

use App\Tournaments\Ingest\Facts;
use App\Tournaments\Radar\DiscoveryResult;
use App\Tournaments\Radar\OpenAiClient;
use App\Tournaments\Radar\Cache;
use App\Tournaments\Radar\Regions;
use App\Tournaments\TournamentSettings;

/** OpenAI Responses API + web_search: vyhledá turnaje podle dotazu a navrhne nové zdroje. */
class OpenAIWebSearchProvider implements SearchProvider
{
    public function __construct(protected readonly OpenAiClient $ai, protected readonly TournamentSettings $settings, protected readonly Cache $cache)
    {
    }

    public function key(): string
    {
        return 'openai_web_search';
    }

    public function label(): string
    {
        return 'OpenAI Web Search';
    }

    public function description(): string
    {
        return 'Vyhledávání turnajů a nových zdrojů přes Responses API s nástrojem web_search.';
    }

    public function paid(): bool
    {
        return true;
    }

    public function unavailableReason(): ?string
    {
        return $this->ai->available() ? null : 'Chybí OPENAI_API_KEY.';
    }

    public function search(array $query, ?int $jobId = null): DiscoveryResult
    {
        return $this->run($query, $jobId, [], 'web_discovery', 35);
    }

    /** @param list<string> $domains */
    protected function run(array $query, ?int $jobId, array $domains, string $operation, int $trust): DiscoveryResult
    {
        $text = (string) ($query['text'] ?? $query['query']);
        $result = new DiscoveryResult();
        $cacheKey = 'search|' . $this->key() . '|' . mb_strtolower($text);
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) {
            $data = json_decode($cached, true) ?: [];
            $result->note = 'z cache';
        } else {
            $today = gmdate('Y-m-d');
            $horizon = gmdate('Y-m-d', time() + $this->settings->int('horizon_days') * 86400);
            $major = gmdate('Y-m-d', time() + $this->settings->int('horizon_major_days') * 86400);
            $country = Regions::country((string) ($query['country_code'] ?? ''))['name'] ?? null;
            $prompt = "Dnes je {$today}. Vyhledej na webu nadcházející šipkové turnaje (steel i soft) pro dotaz: \"{$text}\"."
                . ($country !== null ? " Země: {$country}." : '')
                . (($query['region'] ?? null) ? ' Kraj: ' . $query['region'] . '.' : '')
                . (($query['city'] ?? null) ? ' Město a okolí: ' . $query['city'] . '.' : '')
                . " Zajímají nás hlavně amatérské, hospodské, klubové a regionální turnaje v termínu {$today} až {$horizon}; významné (národní, mezinárodní, ranking) až do {$major}."
                . ' Vrať jen turnaje, které skutečně najdeš na konkrétní stránce (source_url = ta stránka). Nevymýšlej turnaje ani údaje.'
                . ' Profesionální akce jen pro kvalifikované hráče označ availability qualified. Do sources dej weby/stránky, které pravidelně zveřejňují šipkové turnaje.';
            $res = $this->ai->structured(
                [['role' => 'user', 'content' => [['type' => 'input_text', 'text' => $prompt]]]],
                Facts::listSchema(),
                'tournament_search',
                ['web_search' => true, 'allowed_domains' => $domains, 'country' => $query['country_code'] ?? null, 'operation' => $operation, 'job_id' => $jobId]
            );
            $data = $res['data'] + ['citations' => $res['citations']];
            $result->webSearchCalls = $res['web_search_calls'];
            $this->cache->put($cacheKey, 'search', json_encode($data, JSON_UNESCAPED_UNICODE), $this->settings->int('query_cache_hours'));
        }
        $citedHosts = array_map(static fn (string $u): string => (string) parse_url($u, PHP_URL_HOST), $data['citations'] ?? []);
        foreach ($data['tournaments'] ?? [] as $t) {
            if (!is_array($t)) {
                continue;
            }
            $url = Facts::url($t['source_url'] ?? null);
            // Zdroj, který web search skutečně citoval, je o něco důvěryhodnější.
            $cited = $url !== null && in_array((string) parse_url($url, PHP_URL_HOST), $citedHosts, true);
            $result->add($t, $url, DiscoveryResult::sourceType($url), $cited ? $trust + 10 : $trust);
        }
        foreach ($data['sources'] ?? [] as $s) {
            if (is_array($s) && Facts::url($s['url'] ?? null) !== null) {
                $result->sources[] = ['name' => (string) ($s['name'] ?? ''), 'url' => (string) $s['url'], 'kind' => (string) ($s['kind'] ?? 'website')];
            }
        }

        return $result;
    }
}
