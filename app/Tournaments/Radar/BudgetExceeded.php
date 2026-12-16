<?php

declare(strict_types=1);

namespace App\Tournaments\Radar;

/** Denní/měsíční rozpočet nebo limit web search volání je vyčerpaný: placené úlohy se pozastaví. */
final class BudgetExceeded extends \RuntimeException
{
}
