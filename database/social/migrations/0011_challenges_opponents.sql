-- Výzvy (challenge) a odpovědi na „Hledám soupeře“ (opponent). Druhy příspěvků přidává PHP registr.
CREATE TABLE IF NOT EXISTS social_challenges (
    post_id BIGINT UNSIGNED NOT NULL,
    discipline VARCHAR(16) NOT NULL,
    format ENUM('leaderboard', 'goal') NOT NULL,
    goal_value DECIMAL(6,1) NULL,
    description VARCHAR(500) NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    participant_count INT UNSIGNED NOT NULL DEFAULT 0,
    completed_count INT UNSIGNED NOT NULL DEFAULT 0,

    PRIMARY KEY (post_id),
    CONSTRAINT social_challenges_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_challenge_entries (
    post_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    value DECIMAL(8,2) NULL,
    best_match_uuid CHAR(36) NULL,
    reached_at DATETIME NULL,
    completed_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (post_id, user_id),
    KEY social_challenge_entries_user (user_id),
    CONSTRAINT social_challenge_entries_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Zápasy započítané do výzvy (jeden zápas jednou).
CREATE TABLE IF NOT EXISTS social_challenge_matches (
    post_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    match_uuid CHAR(36) NOT NULL,
    value DECIMAL(8,2) NOT NULL,
    finished_at DATETIME NOT NULL,

    PRIMARY KEY (post_id, user_id, match_uuid),
    CONSTRAINT social_challenge_matches_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Odpovědi hráčů na příspěvek „Hledám soupeře“.
CREATE TABLE IF NOT EXISTS social_opponent_responses (
    post_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    status ENUM('offered', 'accepted', 'declined', 'withdrawn') NOT NULL DEFAULT 'offered',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (post_id, user_id),
    CONSTRAINT social_opponent_responses_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
