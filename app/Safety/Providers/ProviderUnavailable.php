<?php

declare(strict_types=1);

namespace App\Safety\Providers;

/** Služba teď neodpověděla (síť, timeout, 5xx, 429). Job se zopakuje s exponenciálním odstupem. */
final class ProviderUnavailable extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $rateLimited = false, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}
