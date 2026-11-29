-- Dartiqo Career – fáze 1 (Foundation). Běží jen v dartiqo_carreer (hlídá CareerMigrator).
-- Referenční data PDC (pdc_*) plní importér. Herní svět (career_*) je izolovaný přes career_id.

-- ───────────── Referenční data PDC ─────────────

CREATE TABLE pdc_data_sources (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(60) NOT NULL,
    name VARCHAR(160) NOT NULL,
    url VARCHAR(500) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pdc_data_sources_code_unique (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jedna dávka = jeden importovaný soubor. Checksum brání opakovanému zpracování stejného obsahu.
CREATE TABLE pdc_import_batches (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    file_name VARCHAR(255) NOT NULL,
    checksum CHAR(64) NOT NULL,
    schema_version VARCHAR(30) NOT NULL,
    season SMALLINT UNSIGNED NULL,
    source_id INT UNSIGNED NULL,
    status ENUM('running', 'completed', 'failed', 'dry_run') NOT NULL,
    -- Počty vložených / aktualizovaných řádků po sekcích
    counts JSON NULL,
    error_count INT UNSIGNED NOT NULL DEFAULT 0,
    warning_count INT UNSIGNED NOT NULL DEFAULT 0,
    -- Kdo import spustil (dartiqo.users.id, integrita v aplikaci); NULL = CLI
    imported_by_user_id BIGINT UNSIGNED NULL,
    started_at DATETIME NOT NULL,
    finished_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY pdc_import_batches_checksum_index (checksum, status),
    CONSTRAINT pdc_import_batches_source_fk FOREIGN KEY (source_id) REFERENCES pdc_data_sources (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pdc_import_errors (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    batch_id INT UNSIGNED NOT NULL,
    severity ENUM('error', 'warning') NOT NULL,
    path VARCHAR(255) NOT NULL,
    message VARCHAR(1000) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY pdc_import_errors_batch_index (batch_id, severity),
    CONSTRAINT pdc_import_errors_batch_fk FOREIGN KEY (batch_id) REFERENCES pdc_import_batches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pdc_countries (
    code VARCHAR(3) NOT NULL,
    name VARCHAR(120) NOT NULL,
    source_id INT UNSIGNED NULL,
    import_batch_id INT UNSIGNED NULL,
    verification_status ENUM('verified', 'unverified', 'incomplete') NOT NULL DEFAULT 'unverified',
    verified_at DATE NULL,
    PRIMARY KEY (code),
    CONSTRAINT pdc_countries_source_fk FOREIGN KEY (source_id) REFERENCES pdc_data_sources (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pdc_venues (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(120) NOT NULL,
    name VARCHAR(160) NOT NULL,
    city VARCHAR(120) NULL,
    country_code VARCHAR(3) NULL,
    source_id INT UNSIGNED NULL,
    import_batch_id INT UNSIGNED NULL,
    verification_status ENUM('verified', 'unverified', 'incomplete') NOT NULL DEFAULT 'unverified',
    verified_at DATE NULL,
    PRIMARY KEY (id),
    UNIQUE KEY pdc_venues_slug_unique (slug),
    CONSTRAINT pdc_venues_country_fk FOREIGN KEY (country_code) REFERENCES pdc_countries (code),
    CONSTRAINT pdc_venues_source_fk FOREIGN KEY (source_id) REFERENCES pdc_data_sources (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Turnajová série (např. World Championship). Konkrétní ročník je edice.
CREATE TABLE pdc_tournaments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(120) NOT NULL,
    name VARCHAR(160) NOT NULL,
    category VARCHAR(60) NOT NULL,
    is_ranking TINYINT(1) NOT NULL DEFAULT 0,
    -- Žebříčky, do kterých se prize money započítává, např. ["pdc","protour"]
    order_of_merit JSON NULL,
    source_id INT UNSIGNED NULL,
    import_batch_id INT UNSIGNED NULL,
    verification_status ENUM('verified', 'unverified', 'incomplete') NOT NULL DEFAULT 'unverified',
    verified_at DATE NULL,
    PRIMARY KEY (id),
    UNIQUE KEY pdc_tournaments_slug_unique (slug),
    KEY pdc_tournaments_category_index (category),
    CONSTRAINT pdc_tournaments_source_fk FOREIGN KEY (source_id) REFERENCES pdc_data_sources (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Edice = konkrétní turnaj v kalendáři sezóny (sloučeno s pdc_calendar, viz ADR-7).
CREATE TABLE pdc_tournament_editions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id INT UNSIGNED NOT NULL,
    season SMALLINT UNSIGNED NOT NULL,
    edition_no SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    name VARCHAR(160) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    venue_id INT UNSIGNED NULL,
    field_size SMALLINT UNSIGNED NULL,
    entry_fee DECIMAL(12,2) NULL,
    currency CHAR(3) NOT NULL DEFAULT 'GBP',
    -- Výchozí formát (legs/sets, in/out), kola ho mohou přepsat
    format JSON NULL,
    source_id INT UNSIGNED NULL,
    import_batch_id INT UNSIGNED NULL,
    verification_status ENUM('verified', 'unverified', 'incomplete') NOT NULL DEFAULT 'unverified',
    verified_at DATE NULL,
    PRIMARY KEY (id),
    UNIQUE KEY pdc_editions_natural_unique (tournament_id, season, edition_no),
    KEY pdc_editions_calendar_index (season, start_date),
    CONSTRAINT pdc_editions_tournament_fk FOREIGN KEY (tournament_id) REFERENCES pdc_tournaments (id) ON DELETE CASCADE,
    CONSTRAINT pdc_editions_venue_fk FOREIGN KEY (venue_id) REFERENCES pdc_venues (id) ON DELETE SET NULL,
    CONSTRAINT pdc_editions_source_fk FOREIGN KEY (source_id) REFERENCES pdc_data_sources (id) ON DELETE SET NULL,
    CONSTRAINT pdc_editions_dates_check CHECK (end_date >= start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kolo edice: formát + prize money za kolo (sloučeno s pdc_prize_money, viz ADR-7).
CREATE TABLE pdc_tournament_rounds (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    edition_id INT UNSIGNED NOT NULL,
    round_order TINYINT UNSIGNED NOT NULL,
    code VARCHAR(20) NOT NULL,
    name VARCHAR(80) NOT NULL,
    legs SMALLINT UNSIGNED NULL,
    sets SMALLINT UNSIGNED NULL,
    legs_per_set SMALLINT UNSIGNED NULL,
    -- Prize money pro hráče vyřazeného v tomto kole (u finále = vítěz/finalista podle code)
    prize_amount DECIMAL(12,2) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY pdc_rounds_edition_code_unique (edition_id, code),
    UNIQUE KEY pdc_rounds_edition_order_unique (edition_id, round_order),
    CONSTRAINT pdc_rounds_edition_fk FOREIGN KEY (edition_id) REFERENCES pdc_tournament_editions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pdc_players (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(120) NOT NULL,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    nickname VARCHAR(80) NULL,
    country_code VARCHAR(3) NULL,
    birth_date DATE NULL,
    hand ENUM('right', 'left') NULL,
    source_id INT UNSIGNED NULL,
    import_batch_id INT UNSIGNED NULL,
    verification_status ENUM('verified', 'unverified', 'incomplete') NOT NULL DEFAULT 'unverified',
    verified_at DATE NULL,
    PRIMARY KEY (id),
    UNIQUE KEY pdc_players_slug_unique (slug),
    KEY pdc_players_name_index (last_name, first_name),
    CONSTRAINT pdc_players_country_fk FOREIGN KEY (country_code) REFERENCES pdc_countries (code),
    CONSTRAINT pdc_players_source_fk FOREIGN KEY (source_id) REFERENCES pdc_data_sources (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Skutečné statistiky hráče za sezónu. Odvozené simulační atributy jsou až v career_player_attributes.
CREATE TABLE pdc_player_statistics (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    season SMALLINT UNSIGNED NOT NULL,
    average DECIMAL(5,2) NULL,
    first9_average DECIMAL(5,2) NULL,
    checkout_pct DECIMAL(5,2) NULL,
    per_leg_180 DECIMAL(5,3) NULL,
    legs_played INT UNSIGNED NULL,
    source_id INT UNSIGNED NULL,
    import_batch_id INT UNSIGNED NULL,
    verification_status ENUM('verified', 'unverified', 'incomplete') NOT NULL DEFAULT 'unverified',
    verified_at DATE NULL,
    PRIMARY KEY (id),
    UNIQUE KEY pdc_player_stats_unique (player_id, season),
    CONSTRAINT pdc_player_stats_player_fk FOREIGN KEY (player_id) REFERENCES pdc_players (id) ON DELETE CASCADE,
    CONSTRAINT pdc_player_stats_source_fk FOREIGN KEY (source_id) REFERENCES pdc_data_sources (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pdc_tour_card_holders (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    season_from SMALLINT UNSIGNED NOT NULL,
    season_to SMALLINT UNSIGNED NOT NULL,
    route VARCHAR(60) NULL,
    source_id INT UNSIGNED NULL,
    import_batch_id INT UNSIGNED NULL,
    verification_status ENUM('verified', 'unverified', 'incomplete') NOT NULL DEFAULT 'unverified',
    verified_at DATE NULL,
    PRIMARY KEY (id),
    UNIQUE KEY pdc_tour_cards_unique (player_id, season_from),
    KEY pdc_tour_cards_season_index (season_from, season_to),
    CONSTRAINT pdc_tour_cards_player_fk FOREIGN KEY (player_id) REFERENCES pdc_players (id) ON DELETE CASCADE,
    CONSTRAINT pdc_tour_cards_source_fk FOREIGN KEY (source_id) REFERENCES pdc_data_sources (id) ON DELETE SET NULL,
    CONSTRAINT pdc_tour_cards_seasons_check CHECK (season_to >= season_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ───────────── Herní data kariéry ─────────────

CREATE TABLE career_saves (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- Veřejné id do URL; interní id se ven neukazuje
    public_id CHAR(24) NOT NULL,
    -- Účet z hlavní DB dartiqo.users.id. Cross-DB FK záměrně ne (ADR-2), hlídá CareerAccess.
    user_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    status ENUM('active', 'deleted') NOT NULL DEFAULT 'active',
    difficulty ENUM('easy', 'normal', 'hard', 'legend') NOT NULL,
    career_type ENUM('realistic', 'sandbox') NOT NULL,
    start_level ENUM('amateur', 'regional', 'qschool', 'tour_card') NOT NULL,
    ability_mode ENUM('dartiqo_stats', 'beginner', 'advanced', 'professional', 'custom') NOT NULL,
    start_season SMALLINT UNSIGNED NOT NULL,
    -- Virtuální čas. Nikdy se neodvozuje z reálného data (ADR-4).
    current_season SMALLINT UNSIGNED NOT NULL,
    current_game_date DATE NOT NULL,
    last_simulated_game_date DATE NULL,
    game_status ENUM('idle', 'awaiting_decision', 'in_match', 'simulating') NOT NULL DEFAULT 'idle',
    active_event_id BIGINT UNSIGNED NULL,
    active_tournament_id BIGINT UNSIGNED NULL,
    active_match_id BIGINT UNSIGNED NULL,
    simulation_seed BIGINT UNSIGNED NOT NULL,
    -- Roste s každou uloženou změnou. Optimistický zámek mezi zařízeními (ADR-5).
    state_version INT UNSIGNED NOT NULL DEFAULT 1,
    -- Z jakých import dávek referenčních dat svět vznikl
    reference_snapshot JSON NULL,
    -- Technické časy (audit), herní logika je nečte
    last_played_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY career_saves_public_unique (public_id),
    KEY career_saves_user_index (user_id, status, last_played_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE career_settings (
    career_id BIGINT UNSIGNED NOT NULL,
    -- Zastavit automatický posun na: registracích, začátku turnaje, … (rozšiřitelné)
    settings JSON NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (career_id),
    CONSTRAINT career_settings_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE career_seasons (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    season SMALLINT UNSIGNED NOT NULL,
    status ENUM('active', 'completed') NOT NULL DEFAULT 'active',
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    -- 1 = kalendář vygenerovaný hrou, 0 = z referenčních dat PDC
    is_simulated TINYINT(1) NOT NULL,
    calendar_source VARCHAR(40) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_seasons_unique (career_id, season),
    CONSTRAINT career_seasons_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE career_players (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    -- Odkud hráč pochází. NULL = hráč uživatele nebo vygenerovaný hráč.
    pdc_player_id INT UNSIGNED NULL,
    is_user TINYINT(1) NOT NULL DEFAULT 0,
    -- 1 jen u hráče uživatele, jinak NULL. Unikátní klíč tak dovolí jediného uživatele v kariéře.
    user_marker TINYINT(1) GENERATED ALWAYS AS (IF(is_user = 1, 1, NULL)) STORED,
    origin ENUM('user', 'pdc_reference', 'generated') NOT NULL,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    nickname VARCHAR(80) NULL,
    country_code VARCHAR(3) NULL,
    birth_date DATE NULL,
    hand ENUM('right', 'left') NULL,
    avatar VARCHAR(40) NULL,
    tour_card_until SMALLINT UNSIGNED NULL,
    status ENUM('active', 'retired') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_players_user_unique (career_id, user_marker),
    UNIQUE KEY career_players_pdc_unique (career_id, pdc_player_id),
    KEY career_players_name_index (career_id, last_name),
    CONSTRAINT career_players_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Simulační atributy (0–100 škály + skutečné metriky). Vznikají odvozením, nikdy nepřepisují pdc_*.
CREATE TABLE career_player_attributes (
    career_player_id BIGINT UNSIGNED NOT NULL,
    career_id BIGINT UNSIGNED NOT NULL,
    three_dart_average DECIMAL(5,2) NOT NULL,
    first9_average DECIMAL(5,2) NOT NULL,
    checkout_pct DECIMAL(5,2) NOT NULL,
    per_leg_180 DECIMAL(5,3) NOT NULL,
    scoring TINYINT UNSIGNED NOT NULL,
    finishing TINYINT UNSIGNED NOT NULL,
    consistency TINYINT UNSIGNED NOT NULL,
    pressure TINYINT UNSIGNED NOT NULL,
    mental TINYINT UNSIGNED NOT NULL,
    deciding_leg TINYINT UNSIGNED NOT NULL,
    form TINYINT UNSIGNED NOT NULL DEFAULT 50,
    fatigue TINYINT UNSIGNED NOT NULL DEFAULT 0,
    -- Z čeho atributy vznikly: pdc_stats, dartiqo_stats, preset, custom, generated
    source VARCHAR(30) NOT NULL,
    -- Snapshot vstupních statistik v okamžiku založení (např. statistiky z Dartiqo)
    source_snapshot JSON NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (career_player_id),
    KEY career_attributes_career_index (career_id),
    CONSTRAINT career_attributes_player_fk FOREIGN KEY (career_player_id) REFERENCES career_players (id) ON DELETE CASCADE,
    CONSTRAINT career_attributes_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kopie kalendáře sezóny v herním světě (z PDC edice, nebo vygenerovaný turnaj).
CREATE TABLE career_tournaments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    season SMALLINT UNSIGNED NOT NULL,
    pdc_edition_id INT UNSIGNED NULL,
    name VARCHAR(160) NOT NULL,
    category VARCHAR(60) NOT NULL,
    tier ENUM('amateur', 'regional', 'qschool', 'development', 'challenge', 'protour', 'european', 'major', 'other') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    registration_deadline DATE NULL,
    venue_name VARCHAR(160) NULL,
    city VARCHAR(120) NULL,
    field_size SMALLINT UNSIGNED NULL,
    is_ranking TINYINT(1) NOT NULL DEFAULT 0,
    -- Kdo se smí přihlásit: open = kdokoli, tour_card = jen držitel karty, …
    entry_requirement ENUM('open', 'tour_card', 'no_tour_card', 'invitation') NOT NULL DEFAULT 'open',
    format JSON NULL,
    is_simulated TINYINT(1) NOT NULL,
    status ENUM('scheduled', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY career_tournaments_calendar_index (career_id, start_date),
    KEY career_tournaments_season_index (career_id, season, status),
    CONSTRAINT career_tournaments_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE,
    CONSTRAINT career_tournaments_dates_check CHECK (end_date >= start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE career_tournament_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    career_tournament_id BIGINT UNSIGNED NOT NULL,
    career_player_id BIGINT UNSIGNED NOT NULL,
    status ENUM('registered', 'declined', 'withdrawn') NOT NULL,
    decided_on_game_date DATE NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_entries_unique (career_tournament_id, career_player_id),
    KEY career_entries_career_index (career_id, status),
    CONSTRAINT career_entries_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE,
    CONSTRAINT career_entries_tournament_fk FOREIGN KEY (career_tournament_id) REFERENCES career_tournaments (id) ON DELETE CASCADE,
    CONSTRAINT career_entries_player_fk FOREIGN KEY (career_player_id) REFERENCES career_players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Časová osa kariéry (sloučeno s career_calendar, viz ADR-7). CalendarEngine ji zpracovává v pořadí.
CREATE TABLE career_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    game_date DATE NOT NULL,
    -- Pořadí v rámci dne (registrace před startem turnaje apod.)
    sequence SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    type VARCHAR(40) NOT NULL,
    status ENUM('pending', 'awaiting_user', 'resolved', 'skipped') NOT NULL DEFAULT 'pending',
    requires_decision TINYINT(1) NOT NULL DEFAULT 0,
    career_tournament_id BIGINT UNSIGNED NULL,
    title VARCHAR(200) NOT NULL,
    payload JSON NULL,
    -- Výsledek rozhodnutí / zpracování
    resolution JSON NULL,
    resolved_on_game_date DATE NULL,
    -- Přirozený klíč události; brání dvojímu naplánování téhož
    event_key VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_events_key_unique (career_id, event_key),
    KEY career_events_timeline_index (career_id, status, game_date, sequence),
    CONSTRAINT career_events_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE,
    CONSTRAINT career_events_tournament_fk FOREIGN KEY (career_tournament_id) REFERENCES career_tournaments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Idempotentní operace: stejný klíč = stejná odpověď, nic se nezpracuje dvakrát.
CREATE TABLE career_operations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    idempotency_key VARCHAR(80) NOT NULL,
    operation VARCHAR(40) NOT NULL,
    request_hash CHAR(64) NOT NULL,
    state_version_after INT UNSIGNED NOT NULL,
    response JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_operations_key_unique (career_id, idempotency_key),
    CONSTRAINT career_operations_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Checkpoint po každé důležité změně (autosave, diagnostika, obnova).
CREATE TABLE career_save_checkpoints (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    state_version INT UNSIGNED NOT NULL,
    game_date DATE NOT NULL,
    reason VARCHAR(40) NOT NULL,
    snapshot JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_checkpoints_version_unique (career_id, state_version),
    CONSTRAINT career_checkpoints_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
