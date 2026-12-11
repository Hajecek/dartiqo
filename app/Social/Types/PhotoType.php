<?php

declare(strict_types=1);

namespace App\Social\Types;

use InvalidArgumentException;

final class PhotoType extends AbstractType
{
    public function kind(): string
    {
        return 'photo';
    }

    public function fill(array &$row, array $data, CreateContext $ctx): void
    {
        if ($ctx->photoTmp === null) {
            throw new InvalidArgumentException('Chybí fotka.');
        }
        $photo = $ctx->photos->store($ctx->authorId, $ctx->uuid, $ctx->photoTmp);
        $row['photo_path'] = $photo['path'];
        $row['photo_width'] = $photo['width'];
        $row['photo_height'] = $photo['height'];
    }

    public function present(array $row, PresentContext $ctx): array
    {
        return ['photo' => $row['photo_path'] === null ? null : ['width' => (int) $row['photo_width'], 'height' => (int) $row['photo_height']]];
    }
}
