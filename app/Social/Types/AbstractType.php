<?php

declare(strict_types=1);

namespace App\Social\Types;

/** Výchozí chování druhů: nic navíc k ukládání ani k odpovědi. */
abstract class AbstractType implements SocialPostType
{
    public function validate(array $input, string $body): array
    {
        return [];
    }

    public function fill(array &$row, array $data, CreateContext $ctx): void
    {
    }

    public function afterInsert(int $postId, array $data, CreateContext $ctx): void
    {
    }

    public function present(array $row, PresentContext $ctx): array
    {
        return [];
    }

    public function editable(array $row, PresentContext $ctx): array
    {
        return ['body', 'location', 'audience', 'comments'];
    }

    public function legacy(array $row, array $media): ?string
    {
        return $this->kind();
    }

    public function validateBody(string $body): void
    {
    }
}
