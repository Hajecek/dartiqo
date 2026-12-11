<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Social\SocialPayload;
use InvalidArgumentException;

/**
 * This or That: otázka a přesně dvě možnosti, každá s volitelnou fotkou. Jedna odpověď, hlas jde změnit.
 * Fotka možnosti je řádek social_post_media s position = index možnosti.
 */
final class ThisOrThatType extends VotingType
{
    public function kind(): string
    {
        return 'this_or_that';
    }

    public function validate(array $input, string $body): array
    {
        if ($body === '') {
            throw new InvalidArgumentException('Napiš otázku.');
        }
        $this->validateBody($body);
        $raw = $input['thisOrThat'] ?? null;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        $tot = SocialPayload::thisOrThat(is_array($raw) ? $raw : [], $input['mediaMeta'] ?? null);

        return [
            'poll' => [
                'mode' => 'this_or_that',
                'options' => array_map(static fn (int $i, string $label): array => [
                    'label' => $label,
                    'media_position' => in_array($i, $tot['photos'], true) ? $i : null,
                ], array_keys($tot['options']), $tot['options']),
                'hours' => $tot['hours'],
                'multiple' => false,
                'anonymous' => false,
                'changeable' => true,
                'correct' => null,
                'explanation' => null,
            ],
            'photos' => $tot['photos'],
        ];
    }

    public function validateBody(string $body): void
    {
        if (mb_strlen($body) > SocialPayload::THIS_OR_THAT_QUESTION_LENGTH) {
            throw new InvalidArgumentException('Otázka může mít nejvýše ' . SocialPayload::THIS_OR_THAT_QUESTION_LENGTH . ' znaků.');
        }
    }

    /**
     * Uloží fotky možností stejně jako PostType: každá cesta hned do $ctx->stored (služba je při chybě smaže),
     * řádky do $ctx->mediaRows (VotingType::afterInsert je vloží před možnosti).
     */
    public function fill(array &$row, array $data, CreateContext $ctx): void
    {
        $files = array_values($ctx->mediaTmp);
        if (count($files) !== count($data['photos'])) {
            throw new InvalidArgumentException('Počet nahraných souborů nesedí s fotkami možností.');
        }
        foreach ($data['photos'] as $i => $position) {
            $photo = $ctx->media->photo($ctx->authorId, $ctx->uuid, $position, $files[$i]);
            $ctx->stored[] = $photo['path'];
            $ctx->mediaRows[] = [
                'position' => $position,
                'type' => 'photo',
                'path' => $photo['path'],
                'thumb_path' => null,
                'moment_client_id' => null,
                'width' => $photo['width'],
                'height' => $photo['height'],
                'duration_ms' => null,
                'size_bytes' => max(0, (int) @filesize($ctx->media->absolute($photo['path']))),
            ];
        }
    }

    /** Starší aplikace dostane obyčejnou anketu se dvěma texty (bez fotek, viz SocialService::legacyPoll). */
    public function legacy(array $row, array $media): ?string
    {
        return 'poll';
    }
}
