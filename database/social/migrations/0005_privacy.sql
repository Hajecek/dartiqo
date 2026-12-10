-- Soukromí: pro koho je příspěvek, kdo ho smí komentovat, a výchozí nastavení hráče.
ALTER TABLE social_posts
    ADD COLUMN audience ENUM('everyone', 'friends', 'me') NOT NULL DEFAULT 'everyone' AFTER status,
    ADD COLUMN comment_policy ENUM('everyone', 'friends', 'off') NOT NULL DEFAULT 'everyone' AFTER audience;

CREATE TABLE IF NOT EXISTS social_settings (
    -- users.id v hlavní DB
    user_id BIGINT UNSIGNED NOT NULL,
    default_audience ENUM('everyone', 'friends', 'me') NOT NULL DEFAULT 'everyone',
    default_comments ENUM('everyone', 'friends', 'off') NOT NULL DEFAULT 'everyone',
    -- Smí ostatní moje příspěvky sdílet dál
    allow_reposts TINYINT(1) NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
