<?php

declare(strict_types=1);

namespace App\Fantasy\Data;

/** Rozpočet OpenAI nebo limit web search je vyčerpaný: drahé úlohy se pozastaví, nic se neplatí. */
final class BudgetExceeded extends \RuntimeException
{
}
