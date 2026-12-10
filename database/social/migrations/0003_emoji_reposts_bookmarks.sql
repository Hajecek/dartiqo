-- Lajk nese emoji z nabídky (❤️ je klasický lajk), reposty a soukromé záložky.
ALTER TABLE social_likes
    ADD COLUMN emoji VARCHAR(16) NOT NULL DEFAULT '❤️' AFTER photo_path;

ALTER TABLE social_posts
    ADD COLUMN repost_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER comment_count;

CREATE TABLE IF NOT EXISTS social_reposts (
    post_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (post_id, user_id),
    KEY social_reposts_user_index (user_id, created_at),
    CONSTRAINT social_reposts_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Záložky vidí jen ten, kdo si příspěvek uložil.
CREATE TABLE IF NOT EXISTS social_bookmarks (
    post_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (post_id, user_id),
    KEY social_bookmarks_user_index (user_id, post_id),
    CONSTRAINT social_bookmarks_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
