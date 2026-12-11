<?php

declare(strict_types=1);

namespace App\Social\Types;

use InvalidArgumentException;

/** Nový univerzální příspěvek. Zatím jen text; média, zmínky a hashtagy přibudou později. */
final class PostType extends AbstractType
{
    public function kind(): string
    {
        return 'post';
    }

    public function validate(array $input, string $body): array
    {
        if ($body === '') {
            throw new InvalidArgumentException('Napiš text příspěvku.');
        }

        return [];
    }

    public function legacy(array $row, array $media): ?string
    {
        return 'text';
    }
}
