<?php

declare(strict_types=1);

namespace App\Fantasy\Support;

use App\Core\Database;

/** Pevná okna ve fantasy_rate_counters (uživatel × akce). Přes limit → 429 RATE_LIMITED. */
final class RateLimit
{
    public function __construct(private readonly Database $db)
    {
    }

    public function hit(int $userId, string $action, int $limit, int $seconds): void
    {
        if ($limit <= 0) {
            return;
        }
        $now = Clock::now()->getTimestamp();
        $start = gmdate('Y-m-d H:i:s', intdiv($now, $seconds) * $seconds);
        $this->db->query(
            'INSERT INTO fantasy_rate_counters (user_id, action, window_start, window_seconds, hits) VALUES (?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE hits = hits + 1',
            [$userId, $action, $start, $seconds]
        );
        $hits = (int) ($this->db->fetch('SELECT hits FROM fantasy_rate_counters WHERE user_id = ? AND action = ? AND window_seconds = ? AND window_start = ?', [$userId, $action, $seconds, $start])['hits'] ?? 0);
        if ($hits > $limit) {
            throw new FantasyException('RATE_LIMITED', 'Příliš mnoho požadavků. Zkus to za chvíli.', 429, ['retry_after' => max(1, intdiv($now, $seconds) * $seconds + $seconds - $now)]);
        }
    }
}
