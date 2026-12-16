<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

use App\Tournaments\Radar\Cache;
use App\Tournaments\Radar\DiscoveryResult;
use App\Tournaments\Radar\Extractor;
use App\Tournaments\Radar\HtmlText;
use App\Tournaments\Radar\ProviderUnavailable;
use App\Tournaments\Support\SafeHttp;

/** RSS/Atom feedy klubů a portálů: jen nové položky o šipkách jdou do (levné) extrakce. */
final class RSSImportProvider implements SourceProvider
{
    public function __construct(private readonly ?Extractor $extractor, private readonly Cache $cache)
    {
    }

    public function key(): string
    {
        return 'rss_import';
    }

    public function label(): string
    {
        return 'RSS Import';
    }

    public function description(): string
    {
        return 'RSS a Atom feedy; zpracují se jen nové položky, které se týkají šipek.';
    }

    public function paid(): bool
    {
        return false;
    }

    public function unavailableReason(): ?string
    {
        return null;
    }

    /** Některé WordPress feedy mají v kořenovém tagu stejný atribut dvakrát (neplatné XML): duplicitu odstraní. */
    public static function repairRoot(string $xml): string
    {
        return preg_replace_callback('/<(rss|feed)\b[^>]*>/i', static function (array $m): string {
            $seen = [];

            return preg_replace_callback('/\s([\w:\-]+)\s*=\s*("[^"]*"|\'[^\']*\')/', static function (array $a) use (&$seen): string {
                if (isset($seen[$a[1]])) {
                    return '';
                }
                $seen[$a[1]] = true;

                return $a[0];
            }, $m[0]) ?? $m[0];
        }, $xml, 1) ?? $xml;
    }

    public function scan(array $source, ?int $jobId = null): DiscoveryResult
    {
        $url = (string) ($source['structured_url'] ?: $source['url']);
        try {
            $res = SafeHttp::get($url, ['accept' => 'application/rss+xml,application/atom+xml,application/xml']);
        } catch (\Throwable $e) {
            throw new ProviderUnavailable('Feed nedostupný: ' . $e->getMessage());
        }
        if ($res['status'] !== 200) {
            throw new ProviderUnavailable('HTTP ' . $res['status'], $res['status'] >= 500);
        }
        $result = new DiscoveryResult();
        $prev = libxml_use_internal_errors(true);
        // LIBXML_NONET: žádné externí entity ani síť (XXE).
        $xml = simplexml_load_string(self::repairRoot($res['body']), 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_use_internal_errors($prev);
        if ($xml === false) {
            throw new ProviderUnavailable('Feed není platné XML.', false);
        }
        $items = [];
        foreach ($xml->channel->item ?? [] as $it) {
            $items[] = ['title' => (string) $it->title, 'link' => (string) $it->link, 'text' => (string) $it->description, 'id' => (string) ($it->guid ?: $it->link)];
        }
        foreach ($xml->entry ?? [] as $it) {
            $link = '';
            foreach ($it->link as $l) {
                $link = (string) $l['href'];
                break;
            }
            $items[] = ['title' => (string) $it->title, 'link' => $link, 'text' => (string) ($it->summary ?: $it->content), 'id' => (string) ($it->id ?: $link)];
        }
        foreach (array_slice($items, 0, 40) as $item) {
            $text = trim($item['title'] . "\n" . strip_tags($item['text']));
            $seenKey = 'rss|' . $source['id'] . '|' . $item['id'] . '|' . hash('sha256', $text);
            if (!HtmlText::isDarts($text) || $this->cache->get($seenKey) !== null || !str_starts_with($item['link'], 'http')) {
                continue;
            }
            $this->cache->put($seenKey, 'rss_seen', '1', 24 * 120);
            if ($this->extractor === null) {
                continue;
            }
            foreach ($this->extractor->fromText(mb_substr($text, 0, 6000), $item['link'], $jobId, 'extract_rss')['tournaments'] as $t) {
                $result->add($t, $item['link'], 'rss', (int) $source['trust']);
            }
        }

        return $result;
    }
}
