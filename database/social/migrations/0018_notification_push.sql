-- Push upozornění Social: kdy už hráč dostal push za stejnou věc (lajk/odlajk dokola nespamuje).
CREATE TABLE IF NOT EXISTS social_push_log (
    -- users.id v hlavní DB: komu push šel
    user_id BIGINT UNSIGNED NOT NULL,
    -- druh:herec:cíl, např. like:12:<uuid příspěvku>
    dedupe_key VARCHAR(120) NOT NULL,
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (user_id, dedupe_key),
    KEY social_push_log_sent_index (sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
