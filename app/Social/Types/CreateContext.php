<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Social\SocialCareerAchievements;
use App\Social\SocialMediaStorage;
use App\Social\SocialPeople;
use App\Social\SocialPhotoStorage;
use App\Social\SocialRepository;

/** Co druh příspěvku potřebuje při vytváření. */
final class CreateContext
{
    /** @var list<string> soubory uložené během fill(); služba je při chybě smaže */
    public array $stored = [];
    /** @var list<array<string, mixed>> řádky social_post_media připravené ve fill() pro afterInsert() */
    public array $mediaRows = [];

    /**
     * @param list<string> $mediaTmp nahrané soubory fotek a videí (media[]) v pořadí mediaMeta bez Momentů
     * @param list<string> $posterTmp náhledy videí (posters[]) v pořadí videí s poster: true
     */
    public function __construct(
        public readonly SocialRepository $repo,
        public readonly SocialPeople $people,
        public readonly SocialPhotoStorage $photos,
        public readonly SocialMediaStorage $media,
        public readonly int $authorId,
        public readonly string $uuid,
        public readonly ?string $photoTmp,
        public readonly array $mediaTmp = [],
        public readonly array $posterTmp = [],
        public readonly ?SocialCareerAchievements $career = null,
    ) {
    }
}
