<?php

declare(strict_types=1);

namespace App\Social;

/** Příspěvek nebo komentář neexistuje, nebo ho divák nesmí vidět (API vrací 404). */
final class SocialNotFound extends \InvalidArgumentException
{
}
