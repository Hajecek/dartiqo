<?php

declare(strict_types=1);

namespace App\Safety\Exceptions;

/**
 * Obsah, který se ukládá až po schválení (jméno, bio, fotka), neprošel nebo čeká na kontrolu.
 * HTTP 422 s polem moderation (stav, důvod, id kontroly pro odvolání).
 */
final class ContentRejectedException extends SafetyException
{
    /** @param array<string, mixed> $moderation */
    public function __construct(array $moderation, string $message = 'Obsah neodpovídá pravidlům komunity Dartiqo.')
    {
        parent::__construct($message, 422, ['error' => 'moderation', 'moderation' => $moderation]);
    }
}
