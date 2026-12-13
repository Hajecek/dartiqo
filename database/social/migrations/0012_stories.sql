CREATE TABLE IF NOT EXISTS social_stories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    background_kind ENUM('photo', 'video', 'gradient') NOT NULL,
    media_path VARCHAR(255) NULL,
    poster_path VARCHAR(255) NULL,
    width SMALLINT UNSIGNED NULL,
    height SMALLINT UNSIGNED NULL,
    duration_ms INT UNSIGNED NULL,
    gradient VARCHAR(16) NULL,
    layers JSON NOT NULL,
    audience ENUM('everyone', 'friends') NOT NULL DEFAULT 'everyone',
    bytes INT UNSIGNED NOT NULL DEFAULT 0,
    view_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY social_stories_uuid (uuid),
    KEY social_stories_author_expires (author_id, expires_at),
    KEY social_stories_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_story_views (
    story_id BIGINT UNSIGNED NOT NULL,
    viewer_id BIGINT UNSIGNED NOT NULL,
    viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reaction VARCHAR(16) NULL,
    PRIMARY KEY (story_id, viewer_id),
    KEY social_story_views_viewer (viewer_id),
    CONSTRAINT social_story_views_story_fk FOREIGN KEY (story_id) REFERENCES social_stories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_maintenance (
    name VARCHAR(32) NOT NULL,
    ran_at DATETIME NOT NULL,
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO social_maintenance (name, ran_at) VALUES ('stories_cleanup', '2000-01-01 00:00:00');
