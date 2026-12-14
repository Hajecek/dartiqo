<?php

declare(strict_types=1);

namespace App\Safety\Exceptions;

/** Výjimka Safety Shieldu s HTTP stavem a tělem odpovědi pro klienta (bez interních skóre). */
abstract class SafetyException extends \RuntimeException
{
    /** @param array<string, mixed> $payload */
    public function __construct(string $message, private readonly int $status, private readonly array $payload = [])
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, mixed> */
    public function body(): array
    {
        return ['ok' => false, 'message' => $this->getMessage()] + $this->payload;
    }
}
