-- Upozornění: počítají se z lajků, komentářů, sdílení, sledování a zmínek.
-- Tady je jen, kdy si hráč seznam naposledy prohlédl (novější položky jsou nepřečtené).
CREATE TABLE IF NOT EXISTS social_notification_state (
    -- users.id v hlavní DB
    user_id BIGINT UNSIGNED NOT NULL,
    seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
