-- DARTIQO FANTASY – profesionální data (sdílená vrstva).
-- Tabulky pro_* jsou navržené tak, aby je později mohly číst i další moduly Dartiqo.
-- Plní je jen importéry a FantasyDataCollector; každý řádek nese zdroj, import a stav ověření.
-- Chybějící statistika je NULL, nikdy 0. Časy jsou v UTC.

CREATE TABLE pro_data_sources (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(48) NOT NULL,
    name VARCHAR(160) NOT NULL,
    base_url VARCHAR(255) NULL,
    kind ENUM('OFFICIAL', 'FEDERATION', 'STATS', 'ENCYCLOPEDIA', 'AI_SEARCH', 'MANUAL', 'FIXTURE') NOT NULL,
    -- 0–100; rozhoduje při sporech mezi zdroji
    trust_score TINYINT UNSIGNED NOT NULL DEFAULT 50,
    license_status ENUM('UNKNOWN', 'ALLOWED', 'RESTRICTED', 'FORBIDDEN') NOT NULL DEFAULT 'UNKNOWN',
    license_notes VARCHAR(500) NULL,
    -- Automatizované stahování smí běžet jen se schválenou licencí
    automation_allowed TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pro_data_sources_code_uq (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pro_data_imports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    source_id INT UNSIGNED NOT NULL,
    kind VARCHAR(40) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    status ENUM('RUNNING', 'COMPLETED', 'PARTIAL', 'FAILED') NOT NULL DEFAULT 'RUNNING',
    payload_hash CHAR(64) NULL,
    records_seen INT UNSIGNED NOT NULL DEFAULT 0,
    records_created INT UNSIGNED NOT NULL DEFAULT 0,
    records_updated INT UNSIGNED NOT NULL DEFAULT 0,
    records_rejected INT UNSIGNED NOT NULL DEFAULT 0,
    notes VARCHAR(500) NULL,
    error VARCHAR(1000) NULL,
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY pro_data_imports_kind_idx (kind, started_at),
    CONSTRAINT pro_data_imports_source_fk FOREIGN KEY (source_id) REFERENCES pro_data_sources (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pro_players (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(96) NOT NULL,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    display_name VARCHAR(160) NOT NULL,
    nickname VARCHAR(80) NULL,
    -- ISO 3166-1 alpha-3 / PDC kód (ENG, SCO, NED…)
    country_code CHAR(3) NULL,
    date_of_birth DATE NULL,
    -- Fotografie jen z oprávněného zdroje s licencí a autorem
    photo_url VARCHAR(500) NULL,
    photo_license VARCHAR(80) NULL,
    photo_credit VARCHAR(255) NULL,
    status ENUM('ACTIVE', 'INACTIVE', 'RETIRED') NOT NULL DEFAULT 'ACTIVE',
    has_tour_card TINYINT(1) NULL,
    source_id INT UNSIGNED NULL,
    import_id BIGINT UNSIGNED NULL,
    verification_status ENUM('PENDING', 'PROVISIONAL', 'VERIFIED', 'CONFLICT', 'REJECTED', 'MANUAL_REVIEW') NOT NULL DEFAULT 'PENDING',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pro_players_slug_uq (slug),
    KEY pro_players_name_idx (last_name, first_name),
    KEY pro_players_country_idx (country_code),
    CONSTRAINT pro_players_source_fk FOREIGN KEY (source_id) REFERENCES pro_data_sources (id),
    CONSTRAINT pro_players_import_fk FOREIGN KEY (import_id) REFERENCES pro_data_imports (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alternativní zápisy jmen (diakritika, přezdívky, zkratky zdrojů). alias_normalized = malá písmena bez diakritiky a interpunkce.
CREATE TABLE pro_player_aliases (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    alias VARCHAR(160) NOT NULL,
    alias_normalized VARCHAR(160) NOT NULL,
    source_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pro_player_aliases_uq (alias_normalized, player_id),
    KEY pro_player_aliases_player_idx (player_id),
    CONSTRAINT pro_player_aliases_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id) ON DELETE CASCADE,
    CONSTRAINT pro_player_aliases_source_fk FOREIGN KEY (source_id) REFERENCES pro_data_sources (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pro_player_rankings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    ranking_system VARCHAR(48) NOT NULL,
    as_of DATE NOT NULL,
    position SMALLINT UNSIGNED NOT NULL,
    amount_gbp BIGINT UNSIGNED NULL,
    source_id INT UNSIGNED NOT NULL,
    import_id BIGINT UNSIGNED NULL,
    verification_status ENUM('PENDING', 'PROVISIONAL', 'VERIFIED', 'CONFLICT', 'REJECTED', 'MANUAL_REVIEW') NOT NULL DEFAULT 'PENDING',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pro_player_rankings_uq (ranking_system, as_of, player_id),
    KEY pro_player_rankings_pos_idx (ranking_system, as_of, position),
    KEY pro_player_rankings_player_idx (player_id, ranking_system, as_of),
    CONSTRAINT pro_player_rankings_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id) ON DELETE CASCADE,
    CONSTRAINT pro_player_rankings_source_fk FOREIGN KEY (source_id) REFERENCES pro_data_sources (id),
    CONSTRAINT pro_player_rankings_import_fk FOREIGN KEY (import_id) REFERENCES pro_data_imports (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Agregáty z ověřených zápasů. season = 0 pro období napříč sezónami.
CREATE TABLE pro_player_statistics (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    period ENUM('CAREER', 'SEASON', 'LAST_10', 'ROLLING_52W') NOT NULL,
    season SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    computed_from DATE NULL,
    computed_to DATE NULL,
    matches_played SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    matches_won SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    legs_played INT UNSIGNED NULL,
    legs_won INT UNSIGNED NULL,
    average DECIMAL(5,2) NULL,
    average_sample SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    checkout_pct DECIMAL(5,2) NULL,
    maximums_180 INT UNSIGNED NULL,
    checkouts_100_plus INT UNSIGNED NULL,
    highest_checkout SMALLINT UNSIGNED NULL,
    nine_darters SMALLINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pro_player_statistics_uq (player_id, period, season),
    CONSTRAINT pro_player_statistics_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pro_tournaments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- Stabilní klíč napříč importy, např. 2027:players_championship_1
    external_code VARCHAR(120) NOT NULL,
    season SMALLINT UNSIGNED NOT NULL,
    name VARCHAR(160) NOT NULL,
    series VARCHAR(64) NULL,
    sequence SMALLINT UNSIGNED NULL,
    category ENUM('PLAYERS_CHAMPIONSHIP', 'EUROPEAN_TOUR', 'MAJOR', 'PREMIER_LEAGUE', 'WORLD_CUP', 'WORLD_SERIES', 'QUALIFIER', 'DEVELOPMENT', 'CHALLENGE', 'WOMEN', 'OTHER') NOT NULL,
    is_ranking TINYINT(1) NOT NULL DEFAULT 0,
    is_televised TINYINT(1) NULL,
    format_type ENUM('LEGS', 'SETS', 'MIXED', 'UNKNOWN') NOT NULL DEFAULT 'UNKNOWN',
    field_size SMALLINT UNSIGNED NULL,
    venue VARCHAR(160) NULL,
    city VARCHAR(120) NULL,
    country_code CHAR(3) NULL,
    -- IANA pásmo místa konání (Europe/London); prezentace v pásmu uživatele
    timezone VARCHAR(64) NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    -- Začátek prvního zápasu v UTC; podle něj se počítá uzávěrka herního kola
    first_match_at DATETIME NULL,
    status ENUM('SCHEDULED', 'RESCHEDULED', 'POSTPONED', 'CANCELLED', 'IN_PROGRESS', 'COMPLETED') NOT NULL DEFAULT 'SCHEDULED',
    date_status VARCHAR(32) NULL,
    prize_fund_gbp BIGINT UNSIGNED NULL,
    source_id INT UNSIGNED NULL,
    import_id BIGINT UNSIGNED NULL,
    verification_status ENUM('PENDING', 'PROVISIONAL', 'VERIFIED', 'CONFLICT', 'REJECTED', 'MANUAL_REVIEW') NOT NULL DEFAULT 'PENDING',
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pro_tournaments_code_uq (external_code),
    KEY pro_tournaments_season_idx (season, start_date),
    KEY pro_tournaments_category_idx (category, season),
    CONSTRAINT pro_tournaments_source_fk FOREIGN KEY (source_id) REFERENCES pro_data_sources (id),
    CONSTRAINT pro_tournaments_import_fk FOREIGN KEY (import_id) REFERENCES pro_data_imports (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Skutečná účast hráče na konkrétním turnaji (ne dostupnost pro manažera – ta je ve fantasy_gameweek_players).
CREATE TABLE pro_tournament_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    status ENUM('CONFIRMED', 'UNCONFIRMED', 'WITHDRAWN', 'NOT_QUALIFIED', 'NOT_PARTICIPATING') NOT NULL DEFAULT 'UNCONFIRMED',
    seed SMALLINT UNSIGNED NULL,
    entry_route VARCHAR(48) NULL,
    source_id INT UNSIGNED NULL,
    import_id BIGINT UNSIGNED NULL,
    verification_status ENUM('PENDING', 'PROVISIONAL', 'VERIFIED', 'CONFLICT', 'REJECTED', 'MANUAL_REVIEW') NOT NULL DEFAULT 'PENDING',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pro_tournament_entries_uq (tournament_id, player_id),
    KEY pro_tournament_entries_player_idx (player_id),
    CONSTRAINT pro_tournament_entries_tournament_fk FOREIGN KEY (tournament_id) REFERENCES pro_tournaments (id) ON DELETE CASCADE,
    CONSTRAINT pro_tournament_entries_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT pro_tournament_entries_source_fk FOREIGN KEY (source_id) REFERENCES pro_data_sources (id),
    CONSTRAINT pro_tournament_entries_import_fk FOREIGN KEY (import_id) REFERENCES pro_data_imports (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pro_matches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id INT UNSIGNED NOT NULL,
    -- sha256(turnaj|kolo|menší id hráče|větší id hráče): jeden zápas = jeden řádek bez ohledu na pořadí hráčů ve zdroji
    match_key CHAR(64) NOT NULL,
    external_ref VARCHAR(128) NULL,
    round_code VARCHAR(24) NOT NULL,
    round_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
    player_a_id INT UNSIGNED NOT NULL,
    player_b_id INT UNSIGNED NULL,
    scheduled_at DATETIME NULL,
    status ENUM('SCHEDULED', 'IN_PROGRESS', 'FINISHED', 'CANCELLED') NOT NULL DEFAULT 'SCHEDULED',
    -- Walkover, bye a odstoupení negenerují legy ani statistiky
    result_type ENUM('PLAYED', 'WALKOVER', 'BYE', 'RETIREMENT') NULL,
    format ENUM('LEGS', 'SETS') NOT NULL DEFAULT 'LEGS',
    best_of_legs SMALLINT UNSIGNED NULL,
    best_of_sets SMALLINT UNSIGNED NULL,
    legs_a SMALLINT UNSIGNED NULL,
    legs_b SMALLINT UNSIGNED NULL,
    sets_a SMALLINT UNSIGNED NULL,
    sets_b SMALLINT UNSIGNED NULL,
    winner ENUM('PLAYER_A', 'PLAYER_B') NULL,
    verification_status ENUM('PENDING', 'PROVISIONAL', 'VERIFIED', 'CONFLICT', 'REJECTED', 'MANUAL_REVIEW') NOT NULL DEFAULT 'PENDING',
    -- Každá oprava výsledku zvýší revizi a zapíše pro_data_revisions; bodování podle revize je idempotentní
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    content_hash CHAR(64) NULL,
    source_id INT UNSIGNED NULL,
    import_id BIGINT UNSIGNED NULL,
    finished_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pro_matches_key_uq (match_key),
    KEY pro_matches_tournament_idx (tournament_id, round_order),
    KEY pro_matches_player_a_idx (player_a_id, finished_at),
    KEY pro_matches_player_b_idx (player_b_id, finished_at),
    KEY pro_matches_verify_idx (verification_status),
    CONSTRAINT pro_matches_tournament_fk FOREIGN KEY (tournament_id) REFERENCES pro_tournaments (id),
    CONSTRAINT pro_matches_player_a_fk FOREIGN KEY (player_a_id) REFERENCES pro_players (id),
    CONSTRAINT pro_matches_player_b_fk FOREIGN KEY (player_b_id) REFERENCES pro_players (id),
    CONSTRAINT pro_matches_source_fk FOREIGN KEY (source_id) REFERENCES pro_data_sources (id),
    CONSTRAINT pro_matches_import_fk FOREIGN KEY (import_id) REFERENCES pro_data_imports (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Statistiky jednoho hráče v jednom zápase. NULL = zdroj údaj neuvádí (nikdy nevykládat jako 0).
CREATE TABLE pro_match_statistics (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    match_id BIGINT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    legs_won SMALLINT UNSIGNED NULL,
    sets_won SMALLINT UNSIGNED NULL,
    average DECIMAL(5,2) NULL,
    first9_average DECIMAL(5,2) NULL,
    maximums_180 SMALLINT UNSIGNED NULL,
    checkouts_100_169 SMALLINT UNSIGNED NULL,
    checkouts_170 SMALLINT UNSIGNED NULL,
    highest_checkout SMALLINT UNSIGNED NULL,
    nine_darters SMALLINT UNSIGNED NULL,
    checkout_pct DECIMAL(5,2) NULL,
    doubles_hit SMALLINT UNSIGNED NULL,
    doubles_attempted SMALLINT UNSIGNED NULL,
    coverage ENUM('NONE', 'BASIC', 'ADVANCED') NOT NULL DEFAULT 'NONE',
    source_id INT UNSIGNED NULL,
    verification_status ENUM('PENDING', 'PROVISIONAL', 'VERIFIED', 'CONFLICT', 'REJECTED', 'MANUAL_REVIEW') NOT NULL DEFAULT 'PENDING',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pro_match_statistics_uq (match_id, player_id),
    KEY pro_match_statistics_player_idx (player_id),
    CONSTRAINT pro_match_statistics_match_fk FOREIGN KEY (match_id) REFERENCES pro_matches (id) ON DELETE CASCADE,
    CONSTRAINT pro_match_statistics_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT pro_match_statistics_source_fk FOREIGN KEY (source_id) REFERENCES pro_data_sources (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historie oprav a změn stavu (append-only).
CREATE TABLE pro_data_revisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    entity_type ENUM('PLAYER', 'RANKING', 'TOURNAMENT', 'ENTRY', 'MATCH', 'MATCH_STATISTICS') NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    change_kind ENUM('CREATE', 'CORRECTION', 'STATUS_CHANGE', 'VERIFY', 'REJECT') NOT NULL,
    before_json LONGTEXT NULL,
    after_json LONGTEXT NULL,
    reason VARCHAR(500) NULL,
    source_id INT UNSIGNED NULL,
    import_id BIGINT UNSIGNED NULL,
    actor ENUM('SYSTEM', 'PROVIDER', 'ADMIN') NOT NULL DEFAULT 'SYSTEM',
    actor_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY pro_data_revisions_entity_idx (entity_type, entity_id, revision),
    CONSTRAINT pro_data_revisions_source_fk FOREIGN KEY (source_id) REFERENCES pro_data_sources (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
