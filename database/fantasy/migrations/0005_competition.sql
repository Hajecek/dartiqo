-- DARTIQO FANTASY – ligy, role, karty, úspěchy, XP, trofeje a mise.

CREATE TABLE fantasy_leagues (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id INT UNSIGNED NOT NULL,
    -- Kód pozvánky (8 znaků bez zaměnitelných O/0/I/1)
    invite_code CHAR(8) NOT NULL,
    name VARCHAR(60) NOT NULL,
    description VARCHAR(280) NULL,
    logo_code VARCHAR(32) NULL,
    visibility ENUM('PUBLIC', 'PRIVATE') NOT NULL DEFAULT 'PRIVATE',
    type ENUM('CLASSIC', 'HEAD_TO_HEAD') NOT NULL DEFAULT 'CLASSIC',
    owner_club_id INT UNSIGNED NOT NULL,
    -- Liga může začít v libovolném kole sezóny; dřívější body se nepočítají
    start_gameweek_sequence SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    max_members SMALLINT UNSIGNED NOT NULL DEFAULT 50,
    -- Volitelné propojení se skupinovou konverzací Dartiqo Social (žádný nový chat)
    social_group_id BIGINT UNSIGNED NULL,
    status ENUM('ACTIVE', 'ARCHIVED') NOT NULL DEFAULT 'ACTIVE',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_leagues_code_uq (invite_code),
    KEY fantasy_leagues_season_idx (season_id, visibility, status),
    CONSTRAINT fantasy_leagues_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id),
    CONSTRAINT fantasy_leagues_owner_fk FOREIGN KEY (owner_club_id) REFERENCES fantasy_clubs (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_league_members (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    league_id INT UNSIGNED NOT NULL,
    club_id INT UNSIGNED NOT NULL,
    role ENUM('OWNER', 'ADMIN', 'MEMBER') NOT NULL DEFAULT 'MEMBER',
    status ENUM('ACTIVE', 'LEFT', 'REMOVED') NOT NULL DEFAULT 'ACTIVE',
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    left_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_league_members_uq (league_id, club_id),
    KEY fantasy_league_members_club_idx (club_id, status),
    CONSTRAINT fantasy_lm_league_fk FOREIGN KEY (league_id) REFERENCES fantasy_leagues (id) ON DELETE CASCADE,
    CONSTRAINT fantasy_lm_club_fk FOREIGN KEY (club_id) REFERENCES fantasy_clubs (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_league_invites (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    league_id INT UNSIGNED NOT NULL,
    inviter_club_id INT UNSIGNED NOT NULL,
    channel ENUM('LINK', 'USER') NOT NULL,
    invitee_user_id BIGINT UNSIGNED NULL,
    -- Odkaz nese náhodný token; v DB jen jeho hash
    token_hash CHAR(64) NULL,
    status ENUM('PENDING', 'ACCEPTED', 'DECLINED', 'REVOKED', 'EXPIRED') NOT NULL DEFAULT 'PENDING',
    expires_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_league_invites_token_uq (token_hash),
    KEY fantasy_league_invites_user_idx (invitee_user_id, status),
    CONSTRAINT fantasy_li_league_fk FOREIGN KEY (league_id) REFERENCES fantasy_leagues (id) ON DELETE CASCADE,
    CONSTRAINT fantasy_li_inviter_fk FOREIGN KEY (inviter_club_id) REFERENCES fantasy_clubs (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Připraveno pro budoucí Head-to-Head režim.
CREATE TABLE fantasy_head_to_head (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    league_id INT UNSIGNED NOT NULL,
    gameweek_id INT UNSIGNED NOT NULL,
    home_club_id INT UNSIGNED NOT NULL,
    away_club_id INT UNSIGNED NOT NULL,
    home_points DECIMAL(10,2) NULL,
    away_points DECIMAL(10,2) NULL,
    result ENUM('PENDING', 'HOME', 'AWAY', 'DRAW') NOT NULL DEFAULT 'PENDING',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_h2h_home_uq (league_id, gameweek_id, home_club_id),
    UNIQUE KEY fantasy_h2h_away_uq (league_id, gameweek_id, away_club_id),
    CONSTRAINT fantasy_h2h_league_fk FOREIGN KEY (league_id) REFERENCES fantasy_leagues (id) ON DELETE CASCADE,
    CONSTRAINT fantasy_h2h_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_h2h_home_fk FOREIGN KEY (home_club_id) REFERENCES fantasy_clubs (id),
    CONSTRAINT fantasy_h2h_away_fk FOREIGN KEY (away_club_id) REFERENCES fantasy_clubs (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_roles (
    code VARCHAR(24) NOT NULL,
    name VARCHAR(40) NOT NULL,
    description VARCHAR(255) NOT NULL,
    effect_json LONGTEXT NOT NULL,
    -- ADVANCED = role závisí na statistikách; v BASIC kole se nenabízí
    requires_profile ENUM('BASIC', 'ADVANCED') NOT NULL DEFAULT 'BASIC',
    is_captaincy TINYINT(1) NOT NULL DEFAULT 0,
    sort_order TINYINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_chips (
    code VARCHAR(24) NOT NULL,
    name VARCHAR(40) NOT NULL,
    description VARCHAR(255) NOT NULL,
    effect_json LONGTEXT NOT NULL,
    per_season TINYINT UNSIGNED NOT NULL,
    requires_profile ENUM('BASIC', 'ADVANCED') NOT NULL DEFAULT 'BASIC',
    sort_order TINYINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_club_chips (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_season_id INT UNSIGNED NOT NULL,
    chip_code VARCHAR(24) NOT NULL,
    granted TINYINT UNSIGNED NOT NULL,
    used TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_club_chips_uq (club_season_id, chip_code),
    CONSTRAINT fantasy_club_chips_used_chk CHECK (used <= granted),
    CONSTRAINT fantasy_cc_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id),
    CONSTRAINT fantasy_cc_chip_fk FOREIGN KEY (chip_code) REFERENCES fantasy_chips (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Max. jedna karta na kolo (UNIQUE). Před uzávěrkou PENDING (lze zrušit), uzávěrka → LOCKED, vyhodnocení → CONSUMED.
CREATE TABLE fantasy_chip_usage (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_season_id INT UNSIGNED NOT NULL,
    gameweek_id INT UNSIGNED NOT NULL,
    chip_code VARCHAR(24) NOT NULL,
    status ENUM('PENDING', 'LOCKED', 'CONSUMED', 'CANCELLED') NOT NULL DEFAULT 'PENDING',
    target_player_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_chip_usage_gw_uq (club_season_id, gameweek_id),
    CONSTRAINT fantasy_cu_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id),
    CONSTRAINT fantasy_cu_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_cu_chip_fk FOREIGN KEY (chip_code) REFERENCES fantasy_chips (code),
    CONSTRAINT fantasy_cu_player_fk FOREIGN KEY (target_player_id) REFERENCES pro_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_achievements (
    code VARCHAR(40) NOT NULL,
    name VARCHAR(80) NOT NULL,
    description VARCHAR(255) NOT NULL,
    category VARCHAR(24) NOT NULL,
    xp INT UNSIGNED NOT NULL DEFAULT 0,
    criteria_json LONGTEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- season_id = 0 pro úspěchy mimo sezónu
CREATE TABLE fantasy_club_achievements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_id INT UNSIGNED NOT NULL,
    achievement_code VARCHAR(40) NOT NULL,
    season_id INT UNSIGNED NOT NULL DEFAULT 0,
    gameweek_id INT UNSIGNED NULL,
    earned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_club_achievements_uq (club_id, achievement_code, season_id),
    CONSTRAINT fantasy_ca_club_fk FOREIGN KEY (club_id) REFERENCES fantasy_clubs (id),
    CONSTRAINT fantasy_ca_achievement_fk FOREIGN KEY (achievement_code) REFERENCES fantasy_achievements (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- XP nikdy nezvyšuje rozpočet ani nedává soutěžní výhodu. Idempotentní podle klíče.
CREATE TABLE fantasy_xp_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_id INT UNSIGNED NOT NULL,
    amount INT NOT NULL,
    reason_code VARCHAR(40) NOT NULL,
    reference_type VARCHAR(32) NULL,
    reference_id BIGINT UNSIGNED NULL,
    idempotency_key VARCHAR(96) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_xp_idem_uq (club_id, idempotency_key),
    CONSTRAINT fantasy_xp_club_fk FOREIGN KEY (club_id) REFERENCES fantasy_clubs (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_trophies (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_id INT UNSIGNED NOT NULL,
    season_id INT UNSIGNED NOT NULL,
    trophy_code VARCHAR(40) NOT NULL,
    -- Upřesnění (id kola, měsíc, id ligy); '' pro sezónní trofeje
    scope_key VARCHAR(32) NOT NULL DEFAULT '',
    title VARCHAR(120) NOT NULL,
    awarded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_trophies_uq (club_id, season_id, trophy_code, scope_key),
    KEY fantasy_trophies_hof_idx (trophy_code, season_id),
    CONSTRAINT fantasy_trophies_club_fk FOREIGN KEY (club_id) REFERENCES fantasy_clubs (id),
    CONSTRAINT fantasy_trophies_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_missions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id INT UNSIGNED NULL,
    gameweek_id INT UNSIGNED NULL,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(80) NOT NULL,
    description VARCHAR(255) NOT NULL,
    criteria_json LONGTEXT NOT NULL,
    reward_points DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    reward_xp INT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_missions_uq (code, season_id, gameweek_id),
    CONSTRAINT fantasy_missions_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id),
    CONSTRAINT fantasy_missions_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_mission_progress (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    mission_id INT UNSIGNED NOT NULL,
    club_season_id INT UNSIGNED NOT NULL,
    progress_json LONGTEXT NULL,
    completed_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_mission_progress_uq (mission_id, club_season_id),
    CONSTRAINT fantasy_mp_mission_fk FOREIGN KEY (mission_id) REFERENCES fantasy_missions (id),
    CONSTRAINT fantasy_mp_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
