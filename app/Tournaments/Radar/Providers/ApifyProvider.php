<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

use App\Tournaments\Radar\DiscoveryResult;
use App\Tournaments\Radar\ProviderUnavailable;
use App\Tournaments\Radar\UsageMeter;

/**
 * Volitelně: Apify actor (APIFY_TOKEN), jen pokud admin nastaví actor a potvrdí, že jeho použití
 * je u daného zdroje povolené. Položky datasetu jdou do extrakce jako nedůvěryhodná data.
 *
 * Konfigurace provideru (JSON): {"actor": "user~actor-name", "input": {...}, "terms_confirmed": true}
 * V input lze použít zástupný text {query}.
 */
final class ApifyProvider implements SearchProvider
{
    /** @param array<string, mixed> $config */
    public function __construct(private readonly UsageMeter $meter, private readonly array $config, private readonly float $pricePerRun)
    {
    }

    public function key(): string
    {
        return 'apify';
    }

    public function label(): string
    {
        return 'Apify';
    }

    public function description(): string
    {
        return 'Spuštění Apify actoru pro veřejný obsah, kde to podmínky zdroje dovolují. Placené, volitelné.';
    }

    public function paid(): bool
    {
        return true;
    }

    public function unavailableReason(): ?string
    {
        if ((string) (getenv('APIFY_TOKEN') ?: '') === '') {
            return 'Chybí APIFY_TOKEN.';
        }
        if (!is_string($this->config['actor'] ?? null) || preg_match('/^[\w.\-]+~[\w.\-]+$/', $this->config['actor']) !== 1) {
            return 'V konfiguraci chybí actor (tvar uzivatel~actor).';
        }
        if (($this->config['terms_confirmed'] ?? false) !== true) {
            return 'Admin nepotvrdil, že použití actoru je u zdroje povolené (terms_confirmed).';
        }

        return null;
    }

    public function search(array $query, ?int $jobId = null): DiscoveryResult
    {
        if (($reason = $this->unavailableReason()) !== null) {
            throw new ProviderUnavailable($reason, false);
        }
        $this->meter->assertCanSpend(false, $this->pricePerRun);
        $text = (string) ($query['text'] ?? $query['query']);
        $input = json_decode(str_replace('{query}', addslashes($text), json_encode($this->config['input'] ?? new \stdClass())), true) ?: [];
        $url = 'https://api.apify.com/v2/acts/' . rawurlencode((string) $this->config['actor']) . '/run-sync-get-dataset-items?timeout=120&format=json';
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 150,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . (string) getenv('APIFY_TOKEN')],
            CURLOPT_POSTFIELDS => json_encode($input)]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $ok = is_string($raw) && $status >= 200 && $status < 300;
        $this->meter->record('apify', 'actor_run', null, [], 0, $ok, $ok ? null : 'HTTP ' . $status, $jobId, $ok ? $this->pricePerRun : 0.0);
        if (!$ok) {
            throw new ProviderUnavailable('Apify HTTP ' . $status, $status >= 500 || $status === 429 || $status === 0);
        }
        $items = json_decode((string) $raw, true);
        $result = new DiscoveryResult();
        foreach (array_slice(is_array($items) ? $items : [], 0, 50) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $link = null;
            foreach (['url', 'link', 'eventUrl', 'postUrl'] as $k) {
                if (is_string($item[$k] ?? null) && str_starts_with($item[$k], 'http')) {
                    $link = $item[$k];
                    break;
                }
            }
            if ($link === null) {
                continue;
            }
            $result->urls[] = ['url' => $link, 'trust' => 35, 'text' => mb_substr(json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '', 0, 6000)];
        }

        return $result;
    }
}
