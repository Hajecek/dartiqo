<?php

declare(strict_types=1);

namespace App\Social\Types;

use InvalidArgumentException;

/** Registr druhů příspěvků. */
final class SocialPostTypes
{
    /** Druhy, které zná starší aplikace. */
    public const LEGACY = ['text', 'photo', 'moment', 'match', 'poll'];

    /** @var array<string, SocialPostType>|null */
    private static ?array $types = null;

    public static function get(string $kind): SocialPostType
    {
        if (self::$types === null) {
            self::$types = [];
            foreach ([new TextType(), new PhotoType(), new MomentType(), new MatchType(), new PollType(), new ThisOrThatType(), new QuizType(), new PostType(), new AchievementType(), new ChallengeType(), new FindOpponentType(), new DuelType(), new TournamentType(), new FantasyType()] as $type) {
                self::$types[$type->kind()] = $type;
            }
        }

        return self::$types[$kind] ?? throw new InvalidArgumentException('Neznámý druh příspěvku.');
    }
}
