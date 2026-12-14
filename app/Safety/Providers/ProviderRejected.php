<?php

declare(strict_types=1);

namespace App\Safety\Providers;

/** Služba vstup odmítla (4xx kromě 429), opakování nepomůže. Obsah jde k ruční kontrole. */
final class ProviderRejected extends \RuntimeException
{
}
