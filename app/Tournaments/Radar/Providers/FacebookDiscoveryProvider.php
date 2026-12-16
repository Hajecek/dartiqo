<?php

declare(strict_types=1);

namespace App\Tournaments\Radar\Providers;

use App\Tournaments\Radar\DiscoveryResult;

/**
 * Veřejné Facebook události a příspěvky přes indexovaný obsah (OpenAI web_search omezený na facebook.com).
 * Neobchází přihlášení, soukromé skupiny ani CAPTCHA; co není veřejně indexované, nenajde.
 */
final class FacebookDiscoveryProvider extends OpenAIWebSearchProvider
{
    public function key(): string
    {
        return 'facebook_discovery';
    }

    public function label(): string
    {
        return 'Facebook Discovery';
    }

    public function description(): string
    {
        return 'Veřejné FB události, stránky klubů a pořadatelů přes indexovaný obsah (site:facebook.com).';
    }

    public function search(array $query, ?int $jobId = null): DiscoveryResult
    {
        return $this->run($query, $jobId, ['facebook.com'], 'facebook_discovery', 30);
    }
}
