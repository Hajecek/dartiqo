-- DARTIQO FANTASY – bodování (deterministický backend, GPT body nikdy nepřiděluje) a žebříčky.

-- Verzovaná bodovací pravidla. Kolo si při otevření zafixuje konkrétní verzi (fantasy_gameweek_rules).
CREATE TABLE fantasy_scoring_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(32) NOT NULL,
    version SMALLINT UNSIGNED NOT NULL,
    profile ENUM('BASIC', 'ADVANCED') NOT NULL,
    rules_json LONGTEXT NOT NULL,
    status ENUM('DRAFT', 'ACTIVE', 'RETIRED') NOT NULL DEFAULT 'DRAFT',
    notes VARCHAR(500) NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_scoring_rules_uq (code, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jednotlivé bodové události. event_key = sha256(kolo|zápas|revize|hráč|typ) → opakovaná synchronizace nic nezdvojí.
-- Při opravě výsledku se staré události označí superseded a vzniknou nové s vyšší revizí.
CREATE TABLE fantasy_scoring_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    gameweek_id INT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    match_revision INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(32) NOT NULL,
    quantity DECIMAL(8,2) NOT NULL DEFAULT 1.00,
    base_points DECIMAL(8,2) NOT NULL,
    scoring_rule_id INT UNSIGNED NOT NULL,
    event_key CHAR(64) NOT NULL,
    superseded TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_scoring_events_key_uq (event_key),
    KEY fantasy_scoring_events_player_idx (gameweek_id, player_id, superseded),
    KEY fantasy_scoring_events_match_idx (match_id, match_revision),
    CONSTRAINT fantasy_se_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_se_match_fk FOREIGN KEY (match_id) REFERENCES pro_matches (id),
    CONSTRAINT fantasy_se_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_se_rule_fk FOREIGN KEY (scoring_rule_id) REFERENCES fantasy_scoring_rules (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_player_match_points (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    gameweek_id INT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    match_revision INT UNSIGNED NOT NULL,
    raw_points DECIMAL(8,2) NOT NULL,
    normalization_factor DECIMAL(6,4) NOT NULL DEFAULT 1.0000,
    normalized_points DECIMAL(8,2) NOT NULL,
    breakdown_json LONGTEXT NULL,
    scoring_rule_id INT UNSIGNED NOT NULL,
    computed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_pmp_uq (gameweek_id, match_id, player_id),
    KEY fantasy_pmp_player_idx (player_id, gameweek_id),
    CONSTRAINT fantasy_pmp_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_pmp_match_fk FOREIGN KEY (match_id) REFERENCES pro_matches (id),
    CONSTRAINT fantasy_pmp_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Body hráče za kolo bez manažerských bonusů (role, kapitán, karty). Vstup pro Price Engine i sestavy.
CREATE TABLE fantasy_player_gameweek_points (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    gameweek_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    matches_played SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    raw_points DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    normalized_points DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    breakdown_json LONGTEXT NULL,
    data_status ENUM('PROVISIONAL', 'VERIFIED') NOT NULL DEFAULT 'PROVISIONAL',
    computed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_pgp_uq (gameweek_id, player_id),
    KEY fantasy_pgp_player_idx (player_id, gameweek_id),
    CONSTRAINT fantasy_pgp_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_pgp_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_club_gameweek_points (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    gameweek_id INT UNSIGNED NOT NULL,
    club_season_id INT UNSIGNED NOT NULL,
    lineup_id BIGINT UNSIGNED NOT NULL,
    players_points DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    mission_points DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    transfer_penalty DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    adjustments DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    total_points DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    -- Tiebreak 2: základní body bez taktických karet
    base_points_without_chips DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    paid_transfers TINYINT UNSIGNED NOT NULL DEFAULT 0,
    gameweek_rank INT UNSIGNED NULL,
    percentile DECIMAL(7,4) NULL,
    status ENUM('PROVISIONAL', 'FINAL') NOT NULL DEFAULT 'PROVISIONAL',
    breakdown_json LONGTEXT NULL,
    computed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_cgp_uq (gameweek_id, club_season_id),
    KEY fantasy_cgp_rank_idx (gameweek_id, total_points),
    CONSTRAINT fantasy_cgp_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_cgp_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id),
    CONSTRAINT fantasy_cgp_lineup_fk FOREIGN KEY (lineup_id) REFERENCES fantasy_gameweek_lineups (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_score_adjustments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_season_id INT UNSIGNED NOT NULL,
    gameweek_id INT UNSIGNED NULL,
    points DECIMAL(8,2) NOT NULL,
    reason VARCHAR(255) NOT NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY fantasy_sa_cs_idx (club_season_id, gameweek_id),
    CONSTRAINT fantasy_sa_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id),
    CONSTRAINT fantasy_sa_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Materializované žebříčky. scope_key: '' (sezóna), id kola, 'YYYY-MM', kód země, id ligy.
CREATE TABLE fantasy_leaderboards (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id INT UNSIGNED NOT NULL,
    scope ENUM('SEASON', 'GAMEWEEK', 'MONTH', 'COUNTRY', 'LEAGUE') NOT NULL,
    scope_key VARCHAR(32) NOT NULL DEFAULT '',
    club_season_id INT UNSIGNED NOT NULL,
    points DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tiebreak_base_points DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    tiebreak_paid_transfers SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    leaderboard_rank INT UNSIGNED NULL,
    previous_rank INT UNSIGNED NULL,
    best_rank INT UNSIGNED NULL,
    gameweeks_played SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_gameweek_points DECIMAL(10,2) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_leaderboards_uq (season_id, scope, scope_key, club_season_id),
    KEY fantasy_leaderboards_rank_idx (season_id, scope, scope_key, leaderboard_rank),
    CONSTRAINT fantasy_lb_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id),
    CONSTRAINT fantasy_lb_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
