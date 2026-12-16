-- Watch Together: sdílený zápas v konverzaci (karta `watch_match`) a tip na vítěze.
-- Zdroj zápasu je modulární (`source`): `dartiqo` = živé zápasy hráčů Dartiqo, `pro` = poskytovatel
-- profesionálních zápasů (dokud není napojený, sdílet nejde; žádná vymyšlená data).
CREATE TABLE IF NOT EXISTS social_watch_shares (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    message_id BIGINT UNSIGNED NULL,
    shared_by BIGINT UNSIGNED NOT NULL,
    source VARCHAR(16) NOT NULL,
    ref VARCHAR(64) NOT NULL,
    -- poslední známý stav (zástupný text, uzavření tipů); živá data se čtou od poskytovatele
    title VARCHAR(160) NOT NULL DEFAULT '',
    home_name VARCHAR(80) NOT NULL DEFAULT '',
    away_name VARCHAR(80) NOT NULL DEFAULT '',
    status ENUM('scheduled', 'live', 'finished', 'unavailable') NOT NULL DEFAULT 'live',
    winner ENUM('home', 'away') NULL,
    starts_at DATETIME NULL,
    finished_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    UNIQUE KEY social_watch_uuid (uuid),
    KEY social_watch_ref (source, ref),
    KEY social_watch_conversation (conversation_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_watch_votes (
    share_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    pick ENUM('home', 'away') NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (share_id, user_id),
    KEY social_watch_votes_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- AI vysvětlení checkoutu (volitelné, placené): cache podle skóre a cesty, ať se stejný dotaz neplatí dvakrát.
CREATE TABLE IF NOT EXISTS social_checkout_explanations (
    route_hash CHAR(64) NOT NULL PRIMARY KEY,
    score SMALLINT UNSIGNED NOT NULL,
    model VARCHAR(64) NOT NULL,
    text TEXT NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
