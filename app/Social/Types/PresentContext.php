<?php

declare(strict_types=1);

namespace App\Social\Types;

/** Co druh příspěvku potřebuje při sestavení odpovědi (data k celé stránce příspěvků načtená předem). */
final class PresentContext
{
    /**
     * @param array<string, array{video: bool, thumbnail: bool}> $media soubory Momentů (klíč autor:clientId)
     * @param array<int, array<string, mixed>> $polls ankety podle id příspěvku
     * @param array<int, list<array<string, mixed>>> $postMedia řádky social_post_media podle id příspěvku
     */
    public function __construct(
        public readonly int $viewerId,
        public readonly array $media = [],
        public readonly array $polls = [],
        public readonly array $postMedia = [],
    ) {
    }
}
