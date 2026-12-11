<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Social\SocialPayload;
use InvalidArgumentException;

final class PollType extends VotingType
{
    public function kind(): string
    {
        return 'poll';
    }

    public function validate(array $input, string $body): array
    {
        if ($body === '') {
            throw new InvalidArgumentException('Napiš otázku ankety.');
        }
        $raw = $input['poll'] ?? null;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            throw new InvalidArgumentException('Chybí odpovědi ankety.');
        }
        $poll = SocialPayload::poll($raw);

        return ['poll' => [
            'mode' => 'poll',
            'options' => array_map(static fn (string $label): array => ['label' => $label, 'media_position' => null], $poll['options']),
            'correct' => null,
            'explanation' => null,
        ] + $poll];
    }
}
