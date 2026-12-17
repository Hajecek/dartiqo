-- DARTIQO FANTASY – rate limiting API (pevná okna).
CREATE TABLE fantasy_rate_counters (
    user_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(40) NOT NULL,
    window_start DATETIME NOT NULL,
    window_seconds INT UNSIGNED NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, action, window_seconds, window_start),
    KEY fantasy_rate_counters_time_idx (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
