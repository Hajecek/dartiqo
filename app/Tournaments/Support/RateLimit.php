<?php

declare(strict_types=1);

namespace App\Tournaments\Support;

use App\Core\Database;
use App\Safety\Exceptions\RateLimitedException;

/** Pevná okna v tournament_rate_counters (hráč, IP nebo provider). */
final class RateLimit
{
    public function __construct(private readonly Database $db)
    {
    }

    public function hit(string $subject, string $action, int $limit, int $seconds): void
    {
        if ($limit <= 0) {
            return;
        }
        $now = time();
        $start = gmdate('Y-m-d H:i:s', intdiv($now, $seconds) * $seconds);
        $this->db->query(
            'INSERT INTO tournament_rate_counters (subject, action, window_start, window_seconds, hits) VALUES (?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE hits = hits + 1',
            [$subject, $action, $start, $seconds]
        );
        $hits = (int) ($this->db->fetch('SELECT hits FROM tournament_rate_counters WHERE subject = ? AND action = ? AND window_seconds = ? AND window_start = ?', [$subject, $action, $seconds, $start])['hits'] ?? 0);
        if ($hits > $limit) {
            throw new RateLimitedException(max(1, intdiv($now, $seconds) * $seconds + $seconds - $now));
        }
    }

    public function prune(): int
    {
        return $this->db->query('DELETE FROM tournament_rate_counters WHERE window_start < ?', [gmdate('Y-m-d H:i:s', time() - 2 * 86400)])->rowCount();
    }
}
