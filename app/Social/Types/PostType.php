<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Social\SocialPayload;
use InvalidArgumentException;

/** Nový univerzální příspěvek: text a až 10 fotek, videí a Momentů. Zmínky a hashtagy přibudou později. */
final class PostType extends AbstractType
{
    public function kind(): string
    {
        return 'post';
    }

    public function validate(array $input, string $body): array
    {
        $media = SocialPayload::media($input['mediaMeta'] ?? null);
        if ($body === '' && $media === []) {
            throw new InvalidArgumentException('Napiš text nebo přidej fotku či video.');
        }

        return ['media' => $media];
    }

    /**
     * Uloží soubory a dohledá Moments. Každá uložená cesta jde hned do $ctx->stored,
     * aby ji služba při chybě (i v půlce seznamu) smazala.
     */
    public function fill(array &$row, array $data, CreateContext $ctx): void
    {
        $files = array_values($ctx->mediaTmp);
        $needed = count(array_filter($data['media'], static fn (array $m): bool => $m['type'] !== 'moment'));
        if ($needed !== count($files)) {
            throw new InvalidArgumentException('Počet nahraných souborů nesedí s fotkami a videi příspěvku.');
        }
        $posters = array_values($ctx->posterTmp);
        if (count(array_filter($data['media'], static fn (array $m): bool => $m['poster'])) !== count($posters)) {
            throw new InvalidArgumentException('Počet náhledů nesedí s videi příspěvku.');
        }
        $nextPoster = 0;
        $next = 0;
        foreach ($data['media'] as $position => $item) {
            $media = [
                'position' => $position,
                'type' => $item['type'],
                'path' => null,
                'thumb_path' => null,
                'moment_client_id' => null,
                'width' => $item['width'],
                'height' => $item['height'],
                'duration_ms' => $item['duration_ms'],
                'size_bytes' => null,
            ];
            if ($item['type'] === 'moment') {
                $moment = $ctx->people->moment($ctx->authorId, (string) $item['moment_id']);
                if ($moment === null) {
                    throw new InvalidArgumentException('Moment na serveru není. Nech ho nejdřív uložit.');
                }
                $media['moment_client_id'] = $moment['client_id'];
            } elseif ($item['type'] === 'photo') {
                $photo = $ctx->media->photo($ctx->authorId, $ctx->uuid, $position, $files[$next++]);
                $ctx->stored[] = $photo['path'];
                $media['path'] = $photo['path'];
                $media['width'] = $photo['width'];
                $media['height'] = $photo['height'];
            } else {
                $media['path'] = $ctx->media->video($ctx->authorId, $ctx->uuid, $position, $files[$next++]);
                $ctx->stored[] = $media['path'];
                if ($item['poster']) {
                    $media['thumb_path'] = $ctx->media->poster($ctx->authorId, $ctx->uuid, $position, $posters[$nextPoster++]);
                    $ctx->stored[] = $media['thumb_path'];
                }
            }
            if ($media['path'] !== null) {
                $media['size_bytes'] = self::size($ctx, $media['path']) + self::size($ctx, $media['thumb_path']);
            }
            $ctx->mediaRows[] = $media;
        }
    }

    private static function size(CreateContext $ctx, ?string $relative): int
    {
        return $relative === null ? 0 : max(0, (int) @filesize($ctx->media->absolute($relative)));
    }

    public function afterInsert(int $postId, array $data, CreateContext $ctx): void
    {
        $ctx->repo->insertMedia($postId, $ctx->mediaRows);
    }

    public function legacy(array $row, array $media): ?string
    {
        return 'text';
    }
}
