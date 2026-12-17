-- DARTIQO FANTASY – jádro hry: sezóny, kluby, herní kola, kategorie, sestavy a rotace.
-- user_id je id uživatele z hlavní DB dartiqo (bez cross-DB FK, viz ADR-2 kariéry); bere se vždy z ověřeného tokenu.
-- Peníze jsou BIGINT v celých librách (£100M = 100000000), nikdy FLOAT.

CREATE TABLE fantasy_seasons (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(16) NOT NULL,
    name VARCHAR(80) NOT NULL,
    -- Rok profesionální sezóny PDC, ze které se berou turnaje
    pro_season SMALLINT UNSIGNED NOT NULL,
    status ENUM('DRAFT', 'UPCOMING', 'ACTIVE', 'FINISHED', 'ARCHIVED') NOT NULL DEFAULT 'DRAFT',
    starts_on DATE NULL,
    ends_on DATE NULL,
    starting_budget BIGINT UNSIGNED NOT NULL DEFAULT 100000000,
    -- Strop kumulovaných rozpočtových odměn za sezónu (není to strop tržní hodnoty týmu)
    max_reward_total BIGINT UNSIGNED NOT NULL DEFAULT 15000000,
    newcomer_budget_min BIGINT UNSIGNED NOT NULL DEFAULT 100000000,
    newcomer_budget_max BIGINT UNSIGNED NOT NULL DEFAULT 115000000,
    -- Zafixovaná sezónní pravidla (rotace, přestupy, karty…) – mění se jen novou sezónou
    rules_json LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_seasons_code_uq (code),
    KEY fantasy_seasons_status_idx (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jeden uživatel = jeden klub navždy. Smazání je jen stav DELETED; nové založení klub znovu aktivuje
-- a nesmí obnovit kapitál, karty ani historii nasazení (ty visí na fantasy_club_seasons / fantasy_player_usage).
CREATE TABLE fantasy_clubs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(40) NOT NULL,
    name_normalized VARCHAR(40) NOT NULL,
    emblem_code VARCHAR(32) NOT NULL,
    primary_color CHAR(7) NOT NULL DEFAULT '#FAFF00',
    secondary_color CHAR(7) NOT NULL DEFAULT '#0B0B0F',
    country_code CHAR(3) NULL,
    manager_xp INT UNSIGNED NOT NULL DEFAULT 0,
    manager_level TINYINT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('ACTIVE', 'DELETED') NOT NULL DEFAULT 'ACTIVE',
    founded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_clubs_user_uq (user_id),
    KEY fantasy_clubs_name_idx (name_normalized),
    KEY fantasy_clubs_country_idx (country_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_gameweeks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id INT UNSIGNED NOT NULL,
    sequence SMALLINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    status ENUM('DRAFT', 'UPCOMING', 'OPEN', 'LOCKED', 'IN_PROGRESS', 'VERIFYING', 'COMPLETED', 'POSTPONED', 'CANCELLED', 'SUSPENDED') NOT NULL DEFAULT 'DRAFT',
    -- MAIN se počítá do sezónní soutěže; SPECIAL = samostatná pravidla (Premier League, World Cup…)
    competition ENUM('MAIN', 'SPECIAL') NOT NULL DEFAULT 'MAIN',
    starts_at DATETIME NULL,
    ends_at DATETIME NULL,
    -- Uzávěrka v UTC; výchozí 30 min před prvním zápasem kola. Vynucuje ji server.
    deadline_at DATETIME NULL,
    -- Měsíc žebříčku určený předem (YYYY-MM)
    month_key CHAR(7) NULL,
    scoring_profile ENUM('BASIC', 'ADVANCED') NOT NULL DEFAULT 'BASIC',
    tournament_multiplier DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    lineup_template VARCHAR(32) NOT NULL DEFAULT 'STANDARD',
    data_verification ENUM('PENDING', 'PROVISIONAL', 'VERIFIED', 'CONFLICT') NOT NULL DEFAULT 'PENDING',
    price_snapshot_at DATETIME NULL,
    opened_at DATETIME NULL,
    locked_at DATETIME NULL,
    completed_at DATETIME NULL,
    status_reason VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_gameweeks_seq_uq (season_id, sequence),
    KEY fantasy_gameweeks_status_idx (status, deadline_at),
    KEY fantasy_gameweeks_month_idx (season_id, month_key),
    CONSTRAINT fantasy_gameweeks_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sezónní stav klubu. UNIQUE (season_id, user_id) = počáteční kapitál jen jednou za sezónu, i po smazání klubu.
CREATE TABLE fantasy_club_seasons (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_id INT UNSIGNED NOT NULL,
    season_id INT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- První kolo, do kterého může klub nastoupit (pozdní vstup); body se zpětně neudělují
    joined_gameweek_id INT UNSIGNED NULL,
    starting_capital BIGINT UNSIGNED NOT NULL,
    rewards_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
    -- Cache zůstatku; autoritou je ledger fantasy_wallet_transactions (balance_after posledního zápisu)
    cash BIGINT NOT NULL DEFAULT 0,
    total_points DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    gameweeks_played SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    best_gameweek_rank INT UNSIGNED NULL,
    global_rank INT UNSIGNED NULL,
    status ENUM('ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_club_seasons_user_uq (season_id, user_id),
    UNIQUE KEY fantasy_club_seasons_club_uq (club_id, season_id),
    KEY fantasy_club_seasons_points_idx (season_id, total_points),
    CONSTRAINT fantasy_club_seasons_cash_chk CHECK (cash >= 0),
    CONSTRAINT fantasy_club_seasons_club_fk FOREIGN KEY (club_id) REFERENCES fantasy_clubs (id),
    CONSTRAINT fantasy_club_seasons_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id),
    CONSTRAINT fantasy_club_seasons_gw_fk FOREIGN KEY (joined_gameweek_id) REFERENCES fantasy_gameweeks (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_gameweek_tournaments (
    gameweek_id INT UNSIGNED NOT NULL,
    tournament_id INT UNSIGNED NOT NULL,
    is_major TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (gameweek_id, tournament_id),
    -- Jeden turnaj patří nejvýš do jednoho kola
    UNIQUE KEY fantasy_gameweek_tournaments_t_uq (tournament_id),
    CONSTRAINT fantasy_gwt_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id) ON DELETE CASCADE,
    CONSTRAINT fantasy_gwt_tournament_fk FOREIGN KEY (tournament_id) REFERENCES pro_tournaments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_player_categories (
    code VARCHAR(16) NOT NULL,
    name VARCHAR(40) NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL,
    rank_from SMALLINT UNSIGNED NOT NULL,
    -- NULL = bez horní hranice (Underdog 65+)
    rank_to SMALLINT UNSIGNED NULL,
    price_min BIGINT UNSIGNED NOT NULL,
    price_max BIGINT UNSIGNED NOT NULL,
    score_multiplier DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    PRIMARY KEY (code),
    UNIQUE KEY fantasy_player_categories_sort_uq (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kategorie hráče v čase. Aktuální = effective_to IS NULL. Mění se čtvrtletně / podle admina.
CREATE TABLE fantasy_player_category_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    category_code VARCHAR(16) NOT NULL,
    effective_from DATE NOT NULL,
    effective_to DATE NULL,
    effective_from_gameweek_id INT UNSIGNED NULL,
    ranking_system VARCHAR(48) NOT NULL DEFAULT 'pdc_order_of_merit',
    ranking_as_of DATE NULL,
    ranking_position SMALLINT UNSIGNED NULL,
    reason VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_pch_uq (season_id, player_id, effective_from),
    KEY fantasy_pch_current_idx (season_id, effective_to, category_code),
    CONSTRAINT fantasy_pch_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id),
    CONSTRAINT fantasy_pch_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_pch_category_fk FOREIGN KEY (category_code) REFERENCES fantasy_player_categories (code),
    CONSTRAINT fantasy_pch_gameweek_fk FOREIGN KEY (effective_from_gameweek_id) REFERENCES fantasy_gameweeks (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Snapshot dostupných hráčů kola: kategorie a cena zafixované při otevření kola, účast souhrnně za všechny turnaje kola.
CREATE TABLE fantasy_gameweek_players (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    gameweek_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    category_code VARCHAR(16) NOT NULL,
    price BIGINT UNSIGNED NOT NULL,
    entry_status ENUM('CONFIRMED', 'UNCONFIRMED', 'WITHDRAWN', 'NOT_QUALIFIED', 'NOT_PARTICIPATING', 'AVAILABLE') NOT NULL DEFAULT 'UNCONFIRMED',
    events_entered TINYINT UNSIGNED NOT NULL DEFAULT 0,
    events_total TINYINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_gameweek_players_uq (gameweek_id, player_id),
    KEY fantasy_gameweek_players_cat_idx (gameweek_id, category_code, price),
    CONSTRAINT fantasy_gwp_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id) ON DELETE CASCADE,
    CONSTRAINT fantasy_gwp_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_gwp_category_fk FOREIGN KEY (category_code) REFERENCES fantasy_player_categories (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pravidla kola zafixovaná nejpozději při otevření (bodování, šablona sestavy, rotace, násobiče). Hash brání tiché změně.
CREATE TABLE fantasy_gameweek_rules (
    gameweek_id INT UNSIGNED NOT NULL,
    scoring_rule_id INT UNSIGNED NULL,
    rules_json LONGTEXT NOT NULL,
    rules_hash CHAR(64) NOT NULL,
    locked_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (gameweek_id),
    CONSTRAINT fantasy_gwr_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Aktuální (živá) sestava klubu v sezóně. Hráči zůstávají mezi koly.
CREATE TABLE fantasy_squads (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_season_id INT UNSIGNED NOT NULL,
    captain_player_id INT UNSIGNED NULL,
    vice_captain_player_id INT UNSIGNED NULL,
    -- Optimistická verze proti souběžným úpravám z více zařízení
    version INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_squads_cs_uq (club_season_id),
    CONSTRAINT fantasy_squads_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id),
    CONSTRAINT fantasy_squads_captain_fk FOREIGN KEY (captain_player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_squads_vice_fk FOREIGN KEY (vice_captain_player_id) REFERENCES pro_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_squad_players (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    squad_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    -- Slot sestavy (STANDARD: SUPERSTAR, ELITE, CHALLENGER, CONTENDER, UNDERDOG)
    slot_code VARCHAR(16) NOT NULL,
    purchase_price BIGINT UNSIGNED NOT NULL,
    purchased_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    purchase_transfer_id BIGINT UNSIGNED NULL,
    role_code VARCHAR(24) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_squad_players_player_uq (squad_id, player_id),
    UNIQUE KEY fantasy_squad_players_slot_uq (squad_id, slot_code),
    UNIQUE KEY fantasy_squad_players_role_uq (squad_id, role_code),
    CONSTRAINT fantasy_sp_squad_fk FOREIGN KEY (squad_id) REFERENCES fantasy_squads (id) ON DELETE CASCADE,
    CONSTRAINT fantasy_sp_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Neměnný snapshot sestavy pro konkrétní kolo. Body se počítají jen odsud, nikdy z živé sestavy.
CREATE TABLE fantasy_gameweek_lineups (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    gameweek_id INT UNSIGNED NOT NULL,
    club_season_id INT UNSIGNED NOT NULL,
    status ENUM('LOCKED', 'SCORED', 'VOID') NOT NULL DEFAULT 'LOCKED',
    is_valid TINYINT(1) NOT NULL DEFAULT 1,
    invalid_reason VARCHAR(255) NULL,
    chip_code VARCHAR(24) NULL,
    captain_player_id INT UNSIGNED NULL,
    vice_captain_player_id INT UNSIGNED NULL,
    -- Kdo nakonec kapitánoval (vicekapitán, když kapitán nenastoupil)
    effective_captain_player_id INT UNSIGNED NULL,
    free_transfers_used TINYINT UNSIGNED NOT NULL DEFAULT 0,
    paid_transfers TINYINT UNSIGNED NOT NULL DEFAULT 0,
    transfer_penalty DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    cash_at_lock BIGINT NOT NULL,
    squad_value_at_lock BIGINT UNSIGNED NOT NULL,
    rules_hash CHAR(64) NOT NULL,
    auto_locked TINYINT(1) NOT NULL DEFAULT 0,
    locked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_gameweek_lineups_uq (gameweek_id, club_season_id),
    KEY fantasy_gameweek_lineups_cs_idx (club_season_id),
    CONSTRAINT fantasy_gwl_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_gwl_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_gameweek_lineup_players (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    lineup_id BIGINT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    slot_code VARCHAR(16) NOT NULL,
    category_code VARCHAR(16) NOT NULL,
    price_at_lock BIGINT UNSIGNED NOT NULL,
    purchase_price BIGINT UNSIGNED NOT NULL,
    role_code VARCHAR(24) NULL,
    is_captain TINYINT(1) NOT NULL DEFAULT 0,
    is_vice_captain TINYINT(1) NOT NULL DEFAULT 0,
    -- Dočasný hráč karty Money Boost (nevzniká z něj trvalé vlastnictví ani zisk)
    is_temporary TINYINT(1) NOT NULL DEFAULT 0,
    -- NULL do vyhodnocení; 1 = odehrál aspoň jeden skutečný zápas
    played TINYINT(1) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_gwlp_player_uq (lineup_id, player_id),
    UNIQUE KEY fantasy_gwlp_slot_uq (lineup_id, slot_code),
    CONSTRAINT fantasy_gwlp_lineup_fk FOREIGN KEY (lineup_id) REFERENCES fantasy_gameweek_lineups (id) ON DELETE CASCADE,
    CONSTRAINT fantasy_gwlp_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rotace: nasazení vázané na (sezóna, klub, hráč), NE na vlastnictví – prodej a nový nákup historii nesmaže.
-- RESERVED při uzávěrce, CONSUMED po vyhodnocení (hráč nastoupil), RELEASED (nenastoupil), EXEMPT (Free Pass / uvolnění).
CREATE TABLE fantasy_player_usage (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id INT UNSIGNED NOT NULL,
    club_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    gameweek_id INT UNSIGNED NOT NULL,
    gameweek_sequence SMALLINT UNSIGNED NOT NULL,
    status ENUM('RESERVED', 'CONSUMED', 'RELEASED', 'EXEMPT') NOT NULL DEFAULT 'RESERVED',
    via_chip VARCHAR(24) NULL,
    exemption_reason VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_player_usage_uq (season_id, club_id, player_id, gameweek_id),
    KEY fantasy_player_usage_window_idx (season_id, club_id, player_id, gameweek_sequence),
    CONSTRAINT fantasy_pu_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id),
    CONSTRAINT fantasy_pu_club_fk FOREIGN KEY (club_id) REFERENCES fantasy_clubs (id),
    CONSTRAINT fantasy_pu_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_pu_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
