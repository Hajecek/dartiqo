<?php

declare(strict_types=1);

namespace App\Safety\Exceptions;

/** Překročený limit akcí za čas. HTTP 429 s Retry-After v sekundách. */
final class RateLimitedException extends SafetyException
{
    public function __construct(public readonly int $retryAfter, string $message = 'Děláš to moc rychle. Zkus to za chvíli.')
    {
        parent::__construct($message, 429, ['error' => 'rate_limited', 'retryAfter' => $retryAfter]);
    }
}
