<?php

declare(strict_types=1);

namespace App\Safety\Exceptions;

/** Akce moderátora bez oprávnění administrátora. */
final class ForbiddenException extends SafetyException
{
    public function __construct(string $message = 'Na tuhle akci nemáš oprávnění.')
    {
        parent::__construct($message, 403, ['error' => 'forbidden']);
    }
}
