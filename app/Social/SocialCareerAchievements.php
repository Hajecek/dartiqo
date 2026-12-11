<?php

declare(strict_types=1);

namespace App\Social;

use App\Core\Database;

/** Ověření kariérního úspěchu pro Social: čte kariérní DB, nic v ní nemění. */
final class SocialCareerAchievements
{
    public function __construct(private readonly Database $career)
    {
    }

    /**
     * Úspěch aktivní kariéry daného hráče, nebo null (cizí/smazaná kariéra, neznámý klíč).
     *
     * @return array{title: string, detail: ?string, date: string}|null
     */
    public function find(int $userId, string $careerPublicId, string $key): ?array
    {
        $row = $this->career->fetch(
            'SELECT a.title, a.detail, a.game_date FROM career_achievements a
             JOIN career_saves s ON s.id = a.career_id
             WHERE s.public_id = ? AND s.user_id = ? AND s.status = \'active\' AND a.achievement_key = ?',
            [$careerPublicId, $userId, $key]
        );

        return $row === null ? null : ['title' => (string) $row['title'], 'detail' => $row['detail'] === null ? null : (string) $row['detail'], 'date' => (string) $row['game_date']];
    }
}
