<?php

declare(strict_types=1);

namespace App\Social;

/** Hráč vyčerpal limit (např. denní objem nahraných médií); API vrací 429. */
final class SocialQuotaExceeded extends \InvalidArgumentException
{
}
