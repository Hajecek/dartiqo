-- DARTIQO FANTASY – fáze 9: mise kola, Head-to-Head, divize, samostatná Premier League Fantasy, kosmetika.

-- Mise kola: stav a udělené body/XP (body jsou krok 9 bodování, XP nikdy nezvyšuje rozpočet)
ALTER TABLE fantasy_mission_progress
    ADD COLUMN status ENUM('PENDING', 'COMPLETED', 'FAILED') NOT NULL DEFAULT 'PENDING' AFTER progress_json,
    ADD COLUMN points_awarded DECIMAL(6,2) NOT NULL DEFAULT 0.00 AFTER status;

-- Head-to-Head (tabulka připravená v 0005): rozpis se zafixuje při uzávěrce kola (členové v tu chvíli); výsledek se počítá
-- z bodů kola, takže oprava výsledku se do tabulky H2H promítne sama. away_club_id NULL = volno (bye).
ALTER TABLE fantasy_head_to_head MODIFY away_club_id INT UNSIGNED NULL;

-- Divize: pyramida skupin po max. 20 klubech (úroveň 1 = nejvyšší). Na konci sezóny postup/sestup pro další sezónu.
CREATE TABLE fantasy_divisions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id INT UNSIGNED NOT NULL,
    tier TINYINT UNSIGNED NOT NULL,
    group_no SMALLINT UNSIGNED NOT NULL,
    name VARCHAR(60) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_divisions_uq (season_id, tier, group_no),
    CONSTRAINT fantasy_divisions_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_division_members (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    division_id INT UNSIGNED NOT NULL,
    season_id INT UNSIGNED NOT NULL,
    club_id INT UNSIGNED NOT NULL,
    final_position SMALLINT UNSIGNED NULL,
    movement ENUM('PROMOTED', 'RELEGATED', 'STAYED') NULL,
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_division_members_uq (season_id, club_id),
    KEY fantasy_division_members_div_idx (division_id),
    CONSTRAINT fantasy_dm_division_fk FOREIGN KEY (division_id) REFERENCES fantasy_divisions (id),
    CONSTRAINT fantasy_dm_club_fk FOREIGN KEY (club_id) REFERENCES fantasy_clubs (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Samostatné soutěže (competition = SPECIAL): Premier League Darts apod. Bez rozpočtu, přestupů a rotace;
-- nic se nepřenáší do hlavní ekonomiky.
ALTER TABLE fantasy_gameweeks ADD COLUMN special_code VARCHAR(32) NULL AFTER competition,
    ADD KEY fantasy_gameweeks_special_idx (season_id, special_code, status);

CREATE TABLE fantasy_special_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    gameweek_id INT UNSIGNED NOT NULL,
    club_id INT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    picks_json LONGTEXT NOT NULL,
    captain_player_id INT UNSIGNED NOT NULL,
    points DECIMAL(8,2) NULL,
    gameweek_rank INT UNSIGNED NULL,
    breakdown_json LONGTEXT NULL,
    status ENUM('ACTIVE', 'LOCKED', 'SCORED', 'VOID') NOT NULL DEFAULT 'ACTIVE',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_special_entries_uq (gameweek_id, club_id),
    CONSTRAINT fantasy_se_gw_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_se_club_fk FOREIGN KEY (club_id) REFERENCES fantasy_clubs (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kosmetika za úroveň a trofeje (titul a rámeček profilu); žádná soutěžní výhoda
ALTER TABLE fantasy_clubs ADD COLUMN title_code VARCHAR(32) NULL AFTER manager_level,
    ADD COLUMN frame_code VARCHAR(32) NULL AFTER title_code;

INSERT INTO fantasy_achievements (code, name, description, category, xp) VALUES
('PL_NIGHT_CHAMPION', 'Thursday Night King', 'Vítězství v kole Premier League Fantasy.', 'special', 200),
('DIVISION_PROMOTED', 'Promoted', 'Postup do vyšší divize.', 'results', 750),
('H2H_CHAMPION', 'Head-to-Head Champion', 'Vítězství v Head-to-Head lize.', 'results', 1000)
ON DUPLICATE KEY UPDATE name = VALUES(name);
