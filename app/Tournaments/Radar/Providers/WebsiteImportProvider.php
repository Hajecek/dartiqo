<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

use App\Tournaments\Radar\DiscoveryResult;
use App\Tournaments\Radar\Extractor;
use App\Tournaments\Radar\HtmlText;
use App\Tournaments\Radar\ProviderUnavailable;
use App\Tournaments\Support\SafeHttp;

/**
 * Weby klubů, organizací a pořadatelů. Pořadí: robots.txt → změna obsahu (hash) → strukturovaná
 * data (JSON-LD, bez AI) → teprve pak extrakce textu modelem. Nezměněná stránka se znovu nezpracuje.
 */
final class WebsiteImportProvider implements SourceProvider
{
    public function __construct(private readonly ?Extractor $extractor)
    {
    }

    public function key(): string
    {
        return 'website_import';
    }

    public function label(): string
    {
        return 'Website Import';
    }

    public function description(): string
    {
        return 'Weby klubů a organizací: JSON-LD bez AI, jinak extrakce textu levnějším modelem.';
    }

    public function paid(): bool
    {
        return false;
    }

    public function unavailableReason(): ?string
    {
        return null;
    }

    public function scan(array $source, ?int $jobId = null): DiscoveryResult
    {
        return $this->fetch((string) ($source['structured_url'] ?? null ?: $source['url']), (int) $source['trust'], $jobId, $source['content_hash'] ?? null, (string) $source['source_type']);
    }

    /** Stáhne a zpracuje jednu URL. Při stejném hashi obsahu vrátí `unchanged`. */
    public function fetch(string $url, int $trust, ?int $jobId = null, ?string $previousHash = null, string $sourceType = 'website', ?string $fallbackText = null): DiscoveryResult
    {
        $result = new DiscoveryResult();
        if (DiscoveryResult::sourceType($url) !== 'website') {
            // Facebook bez přihlášení stáhnout nejde: zpracuje se jen veřejný úryvek, pokud je.
            if ($fallbackText === null || $this->extractor === null) {
                throw new ProviderUnavailable('Obsah Facebooku není bez přihlášení dostupný.', false);
            }

            return $this->extract($fallbackText, $url, $trust - 10, $jobId, $result);
        }
        if (!SafeHttp::robotsAllows($url)) {
            throw new ProviderUnavailable('robots.txt zakazuje automatické čtení této stránky.', false);
        }
        try {
            $res = SafeHttp::get($url);
        } catch (\InvalidArgumentException $e) {
            throw new ProviderUnavailable($e->getMessage(), false);
        } catch (\Throwable $e) {
            throw new ProviderUnavailable('Stránka nedostupná: ' . $e->getMessage());
        }
        if ($res['status'] === 404 || $res['status'] === 410) {
            throw new ProviderUnavailable('Stránka neexistuje (HTTP ' . $res['status'] . ').', false);
        }
        if ($res['status'] !== 200) {
            throw new ProviderUnavailable('HTTP ' . $res['status'], $res['status'] >= 500 || $res['status'] === 429);
        }
        $type = strtolower($res['type']);
        if (str_contains($type, 'text/calendar')) {
            return CalendarImportProvider::parse($res['body'], $url, $trust + 5, $result);
        }
        if (str_contains($type, 'xml') && preg_match('/<(rss|feed)\b/i', substr($res['body'], 0, 500)) === 1) {
            $result->note = 'feed';
            $result->urls[] = ['url' => $url, 'trust' => $trust, 'text' => null];

            return $result;
        }
        $html = $res['body'];
        $hash = hash('sha256', preg_replace('/\s+/', ' ', HtmlText::text($html, $url, 60000)) ?? '');
        $result->note = 'hash:' . $hash;
        if ($previousHash !== null && hash_equals($previousHash, $hash)) {
            $result->unchanged = true;

            return $result;
        }
        foreach (HtmlText::feeds($html, $url) as $feed) {
            $result->sources[] = ['name' => 'Feed ' . parse_url($url, PHP_URL_HOST), 'url' => $feed['url'], 'kind' => $feed['kind']];
        }
        $events = array_values(array_filter(HtmlText::jsonLdEvents($html), static fn (array $e): bool => HtmlText::isDarts((string) ($e['name'] ?? '') . ' ' . (string) ($e['description'] ?? ''))));
        if ($events !== []) {
            foreach ($events as $e) {
                $facts = HtmlText::eventFacts($e, $url);
                $result->add($facts, $facts['source_url'], $sourceType, $trust + 5);
            }

            return $result;
        }
        if ($this->extractor === null) {
            return $result;
        }
        $text = HtmlText::text($html, $url);
        if (!HtmlText::isDarts($text)) {
            $result->note .= '; stránka neobsahuje šipky';

            return $result;
        }

        return $this->extract($text, $url, $trust, $jobId, $result);
    }

    private function extract(string $text, string $url, int $trust, ?int $jobId, DiscoveryResult $result): DiscoveryResult
    {
        $data = $this->extractor->fromText($text, $url, $jobId);
        foreach ($data['tournaments'] as $t) {
            $src = is_string($t['source_url'] ?? null) ? $t['source_url'] : $url;
            $result->add($t, $src, DiscoveryResult::sourceType($src), $trust);
        }
        foreach ($data['sources'] as $s) {
            $result->sources[] = $s;
        }

        return $result;
    }
}
