<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Social\SocialPayload;
use InvalidArgumentException;

final class MatchType extends AbstractType
{
    public function kind(): string
    {
        return 'match';
    }

    public function validate(array $input, string $body): array
    {
        $raw = $input['match'] ?? null;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            throw new InvalidArgumentException('Chybí údaje zápasu.');
        }

        return ['match' => SocialPayload::match($raw)];
    }

    public function fill(array &$row, array $data, CreateContext $ctx): void
    {
        $row['match_snapshot'] = json_encode($data['match'], JSON_UNESCAPED_UNICODE);
    }

    public function present(array $row, PresentContext $ctx): array
    {
        return ['match' => $row['match_snapshot'] === null ? null : json_decode((string) $row['match_snapshot'], true)];
    }
}
