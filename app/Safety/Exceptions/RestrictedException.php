<?php

declare(strict_types=1);

namespace App\Safety\Exceptions;

/** Hráč má omezení publikování (dočasné nebo do přezkoumání účtu). HTTP 403. */
final class RestrictedException extends SafetyException
{
    public function __construct(string $type, ?string $endsAt, string $message)
    {
        parent::__construct($message, 403, ['error' => 'restricted', 'restriction' => ['type' => $type, 'endsAt' => $endsAt]]);
    }
}
