<?php

declare(strict_types=1);

namespace App\Career\Support;

use RuntimeException;

/** Chyba kariéry s HTTP stavem pro API. `context` jde do odpovědi (např. aktuální stav při konfliktu). */
class CareerException extends RuntimeException
{
    /** @param array<string, mixed> $context */
    public function __construct(
        string $message,
        public readonly int $status = 422,
        public readonly string $errorCode = 'invalid',
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        // Stejná odpověď pro cizí i neexistující kariéru – neprozrazuje, že existuje.
        return new self('Kariéra nenalezena.', 404, 'not_found');
    }

    /** @param array<string, mixed> $state */
    public static function versionConflict(array $state): self
    {
        return new self('Kariéra se mezitím změnila (třeba na jiném zařízení). Načetl jsem aktuální stav.', 409, 'version_conflict', ['state' => $state]);
    }

    /** @param array<string, string> $fields */
    public static function validation(array $fields): self
    {
        return new self('Zkontroluj zadané údaje.', 422, 'validation', ['fields' => $fields]);
    }
}
