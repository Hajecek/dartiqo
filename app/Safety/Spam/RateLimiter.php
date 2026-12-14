<?php

declare(strict_types=1);

namespace App\Safety\Spam;

use App\Core\Database;
use App\Safety\Exceptions\RateLimitedException;

/** Pevná okna (minuta, hodina …) v moderation_rate_counters. Atomické navýšení přes ON DUPLICATE KEY. */
final class RateLimiter
{
    public function __construct(private readonly Database $db)
    {
    }

    /** Započítá akci; při překročení limitu vyhodí RateLimitedException (a akci nezapočítá navíc). */
    public function hit(int $userId, string $action, int $limit, int $seconds): void
    {
        if ($limit <= 0) {
            return;
        }
        $now = time();
        $start = gmdate('Y-m-d H:i:s', intdiv($now, $seconds) * $seconds);
        $this->db->query(
            'INSERT INTO moderation_rate_counters (user_id, action, window_start, window_seconds, hits) VALUES (?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE hits = hits + 1',
            [$userId, $action, $start, $seconds]
        );
        $hits = (int) ($this->db->fetch(
            'SELECT hits FROM moderation_rate_counters WHERE user_id = ? AND action = ? AND window_seconds = ? AND window_start = ?',
            [$userId, $action, $seconds, $start]
        )['hits'] ?? 0);
        if ($hits > $limit) {
            $this->db->query(
                'UPDATE moderation_rate_counters SET hits = GREATEST(hits, 1) - 1 WHERE user_id = ? AND action = ? AND window_seconds = ? AND window_start = ?',
                [$userId, $action, $seconds, $start]
            );
            throw new RateLimitedException(max(1, intdiv($now, $seconds) * $seconds + $seconds - $now));
        }
    }

    /** Smaže stará okna (údržba). */
    public function prune(): int
    {
        return $this->db->query('DELETE FROM moderation_rate_counters WHERE window_start < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 DAY)')->rowCount();
    }
}
