<?php

declare(strict_types=1);

namespace App\Fantasy\Support;

use RuntimeException;

/**
 * Doménová chyba Fantasy se strojovým kódem a HTTP stavem. API ji vrací jako
 * {"ok": false, "error": {"code": "...", "message": "..."}}.
 */
class FantasyException extends RuntimeException
{
    /** @param array<string, mixed> $details */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message = 'Nenalezeno.'): self
    {
        return new self('NOT_FOUND', $message, 404);
    }

    public static function conflict(string $code, string $message, array $details = []): self
    {
        return new self($code, $message, 409, $details);
    }

    public static function invalid(string $code, string $message, array $details = []): self
    {
        return new self($code, $message, 422, $details);
    }

    /** @return array<string, mixed> */
    public function body(): array
    {
        $error = ['code' => $this->errorCode, 'message' => $this->getMessage()];
        if ($this->details !== []) {
            $error['details'] = $this->details;
        }

        return ['ok' => false, 'error' => $error];
    }
}
