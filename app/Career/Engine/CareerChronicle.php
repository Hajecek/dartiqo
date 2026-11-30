<?php

declare(strict_types=1);

namespace App\Career\Engine;

use App\Core\Database;

/**
 * Zprávy (NewsEngine), trofeje a úspěchy kariéry. Klíče zajišťují, že se nic nezapíše dvakrát.
 */
final class CareerChronicle
{
    public function __construct(private readonly Database $db)
    {
    }

    public function news(int $careerId, string $date, string $type, string $title, ?string $body, string $key, int $importance = 1, bool $aboutUser = false): void
    {
        $this->db->query(
            'INSERT IGNORE INTO career_news (career_id, game_date, type, importance, about_user, title, body, news_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$careerId, $date, $type, $importance, $aboutUser ? 1 : 0, mb_substr($title, 0, 200), $body !== null ? mb_substr($body, 0, 1000) : null, mb_substr($key, 0, 120)]
        );
    }

    public function achievement(int $careerId, string $date, string $type, string $title, ?string $detail, string $key, ?int $tournamentId = null): bool
    {
        $added = $this->db->query(
            'INSERT IGNORE INTO career_achievements (career_id, type, title, detail, career_tournament_id, game_date, achievement_key) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$careerId, $type, mb_substr($title, 0, 160), $detail !== null ? mb_substr($detail, 0, 300) : null, $tournamentId, $date, mb_substr($key, 0, 120)]
        )->rowCount() === 1;
        if ($added) {
            $this->news($careerId, $date, 'achievement', 'Nový úspěch: ' . $title, $detail, 'ach:' . $key, 2, true);
        }

        return $added;
    }
}
