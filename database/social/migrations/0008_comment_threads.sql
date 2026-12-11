-- Odpovědi na komentáře (jedna úroveň vlákna) a lajky komentářů.
-- parent_id ukazuje vždy na hlavní komentář vlákna; odpověď na odpověď se zařadí pod stejný.
ALTER TABLE social_comments
    ADD COLUMN parent_id BIGINT UNSIGNED NULL AFTER post_id,
    ADD COLUMN like_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER status,
    ADD KEY social_comments_parent_index (parent_id, id),
    ADD CONSTRAINT social_comments_parent_fk FOREIGN KEY (parent_id) REFERENCES social_comments (id) ON DELETE CASCADE;

CREATE TABLE IF NOT EXISTS social_comment_likes (
    comment_id BIGINT UNSIGNED NOT NULL,
    -- users.id v hlavní DB
    user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (comment_id, user_id),
    KEY social_comment_likes_user_index (user_id),
    CONSTRAINT social_comment_likes_comment_fk FOREIGN KEY (comment_id) REFERENCES social_comments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
