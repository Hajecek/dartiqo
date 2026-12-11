-- Typy příspěvků: kind přestává být ENUM (nové typy přidává PHP registr, ne migrace),
-- příspěvek dostává JSON payload, čas úpravy a místo. Média, zmínky a tagy mají vlastní tabulky.
ALTER TABLE social_posts
    MODIFY kind VARCHAR(24) NOT NULL,
    ADD COLUMN payload JSON NULL,
    ADD COLUMN edited_at DATETIME NULL,
    ADD COLUMN location_name VARCHAR(120) NULL,
    ADD COLUMN location_lat DECIMAL(9,6) NULL,
    ADD COLUMN location_lng DECIMAL(9,6) NULL,
    ADD CONSTRAINT social_posts_payload_json CHECK (payload IS NULL OR JSON_VALID(payload));

CREATE TABLE IF NOT EXISTS social_post_media (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    post_id BIGINT UNSIGNED NOT NULL,
    position TINYINT UNSIGNED NOT NULL,
    type ENUM('photo', 'video', 'moment') NOT NULL,
    path VARCHAR(255) NULL,
    thumb_path VARCHAR(255) NULL,
    moment_client_id CHAR(36) NULL,
    width SMALLINT UNSIGNED NULL,
    height SMALLINT UNSIGNED NULL,
    duration_ms INT UNSIGNED NULL,

    PRIMARY KEY (id),
    UNIQUE KEY social_post_media_position (post_id, position),
    CONSTRAINT social_post_media_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_post_mentions (
    post_id BIGINT UNSIGNED NOT NULL,
    -- users.id v hlavní DB
    user_id BIGINT UNSIGNED NOT NULL,

    PRIMARY KEY (post_id, user_id),
    KEY social_post_mentions_user (user_id, post_id),
    CONSTRAINT social_post_mentions_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_post_tags (
    post_id BIGINT UNSIGNED NOT NULL,
    tag VARCHAR(40) NOT NULL,

    PRIMARY KEY (post_id, tag),
    KEY social_post_tags_tag (tag, post_id),
    CONSTRAINT social_post_tags_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
