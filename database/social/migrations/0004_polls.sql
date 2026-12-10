-- Ankety: otázka je text příspěvku, k ní 2–6 odpovědí a pravidla hlasování.
ALTER TABLE social_posts
    MODIFY kind ENUM('text', 'moment', 'photo', 'match', 'poll') NOT NULL;

CREATE TABLE IF NOT EXISTS social_polls (
    post_id BIGINT UNSIGNED NOT NULL,
    multiple TINYINT(1) NOT NULL DEFAULT 0,
    anonymous TINYINT(1) NOT NULL DEFAULT 0,
    changeable TINYINT(1) NOT NULL DEFAULT 1,
    closes_at DATETIME NOT NULL,
    voter_count INT UNSIGNED NOT NULL DEFAULT 0,

    PRIMARY KEY (post_id),
    CONSTRAINT social_polls_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_poll_options (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    post_id BIGINT UNSIGNED NOT NULL,
    position TINYINT UNSIGNED NOT NULL,
    label VARCHAR(80) NOT NULL,
    vote_count INT UNSIGNED NOT NULL DEFAULT 0,

    PRIMARY KEY (id),
    UNIQUE KEY social_poll_options_position (post_id, position),
    CONSTRAINT social_poll_options_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_poll_votes (
    option_id BIGINT UNSIGNED NOT NULL,
    post_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (option_id, user_id),
    KEY social_poll_votes_user (post_id, user_id),
    CONSTRAINT social_poll_votes_option_fk FOREIGN KEY (option_id) REFERENCES social_poll_options (id) ON DELETE CASCADE,
    CONSTRAINT social_poll_votes_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
