<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Social\SocialPeople;
use App\Social\SocialPhotoStorage;
use App\Social\SocialRepository;

/** Co druh příspěvku potřebuje při vytváření. */
final class CreateContext
{
    public function __construct(
        public readonly SocialRepository $repo,
        public readonly SocialPeople $people,
        public readonly SocialPhotoStorage $photos,
        public readonly int $authorId,
        public readonly string $uuid,
        public readonly ?string $photoTmp,
    ) {
    }
}
