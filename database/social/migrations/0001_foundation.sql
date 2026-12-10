-- Dartiqo Social: příspěvky, lajky, komentáře a nahlášení.
-- Hráči žijí v hlavní DB dartiqo (users.id). Tady jsou jen jejich id, bez cizích klíčů napříč DB.

CREATE TABLE IF NOT EXISTS social_posts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- UUID z aplikace; opakované odeslání stejného příspěvku nic nezdvojí
    uuid CHAR(36) NOT NULL,
    -- users.id v hlavní DB
    author_id BIGINT UNSIGNED NOT NULL,
    kind ENUM('text', 'moment', 'photo', 'match') NOT NULL,
    body TEXT NOT NULL,
    -- Moment autora (moments.client_id v hlavní DB) a jeho údaje v době sdílení
    moment_client_id CHAR(36) NULL,
    moment_snapshot JSON NULL,
    -- Dohraný zápas, jak ho poslala aplikace (skóre, průměry)
    match_snapshot JSON NULL,
    -- Fotka v storage/social, vždy JPEG
    photo_path VARCHAR(255) NULL,
    photo_width SMALLINT UNSIGNED NULL,
    photo_height SMALLINT UNSIGNED NULL,
    -- visible: ve feedu; hidden: skrytý po nahlášeních, vidí ho jen autor
    status ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
    like_count INT UNSIGNED NOT NULL DEFAULT 0,
    comment_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY social_posts_uuid_unique (uuid),
    KEY social_posts_feed_index (status, id),
    KEY social_posts_author_index (author_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_likes (
    post_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (post_id, user_id),
    KEY social_likes_user_index (user_id),
    CONSTRAINT social_likes_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_comments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    post_id BIGINT UNSIGNED NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    body VARCHAR(1000) NOT NULL,
    status ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY social_comments_uuid_unique (uuid),
    KEY social_comments_post_index (post_id, id),
    CONSTRAINT social_comments_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jedno nahlášení od hráče na příspěvek nebo komentář. Po třech se obsah skryje.
CREATE TABLE IF NOT EXISTS social_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    post_id BIGINT UNSIGNED NOT NULL,
    -- NULL = hlášený je příspěvek, jinak komentář pod ním
    comment_id BIGINT UNSIGNED NULL,
    -- Pomocný klíč pro unikátnost (0 = příspěvek)
    target_comment BIGINT UNSIGNED NOT NULL DEFAULT 0,
    reporter_id BIGINT UNSIGNED NOT NULL,
    reason ENUM('spam', 'abuse', 'inappropriate', 'other') NOT NULL,
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY social_reports_once (post_id, target_comment, reporter_id),
    CONSTRAINT social_reports_post_fk FOREIGN KEY (post_id) REFERENCES social_posts (id) ON DELETE CASCADE,
    CONSTRAINT social_reports_comment_fk FOREIGN KEY (comment_id) REFERENCES social_comments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
