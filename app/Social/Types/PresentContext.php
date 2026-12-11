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
     * @param array<int, array<string, mixed>> $challenges výzvy podle id příspěvku (SocialChallenges::challenges)
     * @param array<int, array<string, mixed>> $users hráči ve tvaru pro API podle id (žebříček výzev, přihlášení a soupeř)
     * @param array<int, array<string, mixed>> $opponents nabídky „Hledám soupeře“ podle id příspěvku (SocialOpponents::opponents)
     */
    public function __construct(
        public readonly int $viewerId,
        public readonly array $media = [],
        public readonly array $polls = [],
        public readonly array $postMedia = [],
        public readonly array $challenges = [],
        public readonly array $users = [],
        public readonly array $opponents = [],
    ) {
    }
}
