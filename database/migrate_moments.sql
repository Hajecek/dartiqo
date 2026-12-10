-- Jednorázově pro existující databázi Dartiqo.
-- Moments: krátká videa ze zápasu přes kameru. Video a náhled leží v storage/moments, tady jsou údaje k nim.

CREATE TABLE IF NOT EXISTS moments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    -- UUID Momentu z aplikace
    client_id CHAR(36) NOT NULL,
    -- UUID zápasu z aplikace (stejné jako matches.client_id, zápas ale na serveru být nemusí)
    match_client_id CHAR(36) NOT NULL,
    kind ENUM('oneEighty', 'bigVisit', 'highCheckout', 'legWin', 'matchWin', 'random') NOT NULL,
    comment VARCHAR(500) NOT NULL DEFAULT '',
    match_title VARCHAR(160) NOT NULL,
    match_started_at DATETIME NOT NULL,
    player_name VARCHAR(80) NOT NULL,
    set_no SMALLINT UNSIGNED NULL,
    leg SMALLINT UNSIGNED NOT NULL,
    -- Kolikáté kolo hráče v legu
    visit_in_leg SMALLINT UNSIGNED NOT NULL,
    credited SMALLINT NOT NULL,
    remaining SMALLINT NOT NULL,
    -- Šipky kola, např. ["T20","T20","T20"]
    darts JSON NOT NULL,
    -- Stav zápasu po kole, např. „Legy 2 : 1“
    score VARCHAR(60) NOT NULL,
    duration_ms INT UNSIGNED NOT NULL,
    -- Cesty relativně ke kořeni aplikace; NULL, dokud aplikace video neposlala
    video_path VARCHAR(255) NULL,
    video_bytes INT UNSIGNED NULL,
    thumbnail_path VARCHAR(255) NULL,
    -- Kdy Moment v zápase nastal
    occurred_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY moments_client_unique (user_id, client_id),
    KEY moments_user_time_index (user_id, occurred_at),
    KEY moments_match_index (user_id, match_client_id),
    CONSTRAINT moments_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
