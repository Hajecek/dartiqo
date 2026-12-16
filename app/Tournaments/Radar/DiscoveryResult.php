<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

/** Výsledek provideru: kandidáti (fakta), nově objevené zdroje a URL ke zpracování ve frontě. */
final class DiscoveryResult
{
    /** @var list<array{facts: array<string, mixed>, url: ?string, source_type: string, trust: int, external_id: ?string}> */
    public array $candidates = [];
    /** @var list<array{name: string, url: string, kind: string}> */
    public array $sources = [];
    /** @var list<array{url: string, trust: int, text: ?string}> */
    public array $urls = [];
    public int $webSearchCalls = 0;
    public bool $unchanged = false;
    public ?string $note = null;

    /** @param array<string, mixed> $facts */
    public function add(array $facts, ?string $url, string $sourceType, int $trust, ?string $externalId = null): void
    {
        $this->candidates[] = ['facts' => $facts, 'url' => $url, 'source_type' => $sourceType, 'trust' => $trust, 'external_id' => $externalId];
    }

    public static function sourceType(?string $url, string $default = 'website'): string
    {
        if ($url === null) {
            return $default;
        }
        if (preg_match('#facebook\.com/events/#i', $url) === 1) {
            return 'facebook_event';
        }
        if (preg_match('#(facebook|fb)\.(com|me)/#i', $url) === 1) {
            return 'facebook_post';
        }

        return $default;
    }
}
