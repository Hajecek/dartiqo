<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

/** Externí služba nefunguje nebo není nastavená (chybí klíč, výpadek, 5xx). Úloha to zaloguje a jde dál. */
final class ProviderUnavailable extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = true, public readonly string $origin = 'source')
    {
        parent::__construct($message);
    }
}
