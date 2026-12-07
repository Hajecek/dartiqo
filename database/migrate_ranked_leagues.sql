-- Jednorázově pro existující databázi Dartiqo.
-- Ranked ligy: pořadí hráče v sezóně a historie bodů za každý ranked zápas.

CREATE TABLE IF NOT EXISTS ranked_standings (
    user_id BIGINT UNSIGNED NOT NULL,
    season SMALLINT UNSIGNED NOT NULL,
    tier TINYINT UNSIGNED NOT NULL DEFAULT 0,
    points SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    peak_tier TINYINT UNSIGNED NOT NULL DEFAULT 0,
    played INT UNSIGNED NOT NULL DEFAULT 0,
    wins INT UNSIGNED NOT NULL DEFAULT 0,
    losses INT UNSIGNED NOT NULL DEFAULT 0,
    streak SMALLINT NOT NULL DEFAULT 0,
    shield TINYINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL,

    PRIMARY KEY (user_id, season),
    KEY ranked_standings_board_index (season, tier, points),
    CONSTRAINT ranked_standings_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ranked_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    season SMALLINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NULL,
    opponent_user_id BIGINT UNSIGNED NULL,
    won TINYINT(1) NOT NULL,
    delta SMALLINT NOT NULL,
    tier_before TINYINT UNSIGNED NOT NULL,
    points_before SMALLINT UNSIGNED NOT NULL,
    tier_after TINYINT UNSIGNED NOT NULL,
    points_after SMALLINT UNSIGNED NOT NULL,
    event ENUM('promoted', 'relegated', 'shielded') NULL,
    created_at DATETIME NOT NULL,

    PRIMARY KEY (id),
    KEY ranked_history_user_index (user_id, season, id),
    CONSTRAINT ranked_history_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT ranked_history_match_fk FOREIGN KEY (match_id) REFERENCES matches (id) ON DELETE SET NULL,
    CONSTRAINT ranked_history_opponent_fk FOREIGN KEY (opponent_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
