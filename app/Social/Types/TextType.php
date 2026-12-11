<?php

declare(strict_types=1);

namespace App\Social\Types;

use InvalidArgumentException;

final class TextType extends AbstractType
{
    public function kind(): string
    {
        return 'text';
    }

    public function validate(array $input, string $body): array
    {
        if ($body === '') {
            throw new InvalidArgumentException('Napiš text příspěvku.');
        }

        return [];
    }
}
