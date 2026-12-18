<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/** Poskytovatel dat nefunguje nebo není nastavený (chybí klíč, výpadek, 5xx). retryable = má smysl zkusit znovu. */
final class ProviderUnavailable extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = true, int $code = 0)
    {
        parent::__construct($message, $code);
    }
}
