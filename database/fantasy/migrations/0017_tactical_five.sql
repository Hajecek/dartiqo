-- TACTICAL FIVE: pět pozic místo povinných kategorií. Migrace jen přidává; odehraná kola a jejich pravidla se nemění.

CREATE TABLE fantasy_positions (
    id SMALLINT UNSIGNED NOT NULL,
    code VARCHAR(16) NOT NULL,
    name VARCHAR(40) NOT NULL,
    short_code VARCHAR(4) NOT NULL,
    icon VARCHAR(40) NOT NULL,
    color CHAR(7) NOT NULL,
    skill_code VARCHAR(16) NOT NULL,
    -- Statistika, bez které pozice ztrácí smysl (sloupce pro_match_statistics oddělené čárkou); prázdné = jen výsledky
    key_stats VARCHAR(120) NOT NULL DEFAULT '',
    tagline VARCHAR(120) NOT NULL,
    description VARCHAR(255) NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_positions_code_uq (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO fantasy_positions (id, code, name, short_code, icon, color, skill_code, key_stats, tagline, description, sort_order) VALUES
(1, 'CAPTAIN', 'Captain', 'C', 'crown', '#E5B53A', 'LEADERSHIP', '', 'Dvojnásobek základních bodů', 'Univerzální hráč. Každá událost má dvojnásobnou hodnotu, plus i minus.', 1),
(2, 'POWER', 'Power', 'PWR', 'bolt', '#E5484D', 'POWER', 'maximums_180', 'Body navíc za 180', 'Pro hráče, kteří často hází maxima. 180 má hodnotu 5 bodů místo 2.', 2),
(3, 'FINISHER', 'Finisher', 'FIN', 'target', '#3B82F6', 'FINISHING', 'checkouts_100_169,checkouts_170', 'Body navíc za vysoké checkouty', 'Pro zavírače velkých čísel. Checkout 100–169 za 7 bodů, 170 za 16.', 3),
(4, 'SNIPER', 'Sniper', 'SNP', 'scope', '#A855F7', 'ACCURACY', 'average', 'Body navíc za vysoký průměr', 'Pro hráče s vysokým průměrem. Boduje už od 95, od 110 získá 30 bodů.', 4),
(5, 'WARRIOR', 'Warrior', 'WAR', 'swords', '#22C55E', 'WINNING', '', 'Body navíc za výhry a legy', 'Pro vítěze zápasů. Výhra za 18 bodů, každý leg za 2.', 5);

CREATE TABLE fantasy_position_scoring_versions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    version INT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    status ENUM('DRAFT', 'ACTIVE', 'RETIRED') NOT NULL DEFAULT 'DRAFT',
    -- average_bands, normalization, major_multiplier
    config_json LONGTEXT NOT NULL,
    notes VARCHAR(500) NULL,
    -- Od kterého pořadí kola platí (NULL = hned pro nově otevřená kola)
    effective_from_sequence SMALLINT UNSIGNED NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    activated_by_user_id BIGINT UNSIGNED NULL,
    activated_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_psv_version_uq (version),
    KEY fantasy_psv_status_idx (status, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- scope BASE (position_id 0) = neutrální body pro ceny a formu, POSITION = matice, FALLBACK = kolo bez klíčové statistiky pozice
CREATE TABLE fantasy_position_scoring_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    version_id INT UNSIGNED NOT NULL,
    scope ENUM('BASE', 'POSITION', 'FALLBACK') NOT NULL,
    position_id SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    event_code VARCHAR(32) NOT NULL,
    points DECIMAL(7,2) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_psr_uq (version_id, scope, position_id, event_code),
    CONSTRAINT fantasy_psr_version_fk FOREIGN KEY (version_id) REFERENCES fantasy_position_scoring_versions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO fantasy_position_scoring_versions (id, version, name, status, config_json, notes, activated_at) VALUES
(1, 1, 'Tactical Five v1', 'ACTIVE',
 '{"average_bands":[{"event":"AVERAGE_110","min":110},{"event":"AVERAGE_105","min":105},{"event":"AVERAGE_100","min":100},{"event":"AVERAGE_95","min":95}],"normalization":{"reference_best_of_legs":11,"set_leg_equivalent":3,"min_factor":0.5,"max_factor":1.5,"applies_to":["LEG_WON","MAXIMUM_180","CHECKOUT_100_169"]},"major_multiplier":1.5}',
 'Výchozí matice podle zadání.', CURRENT_TIMESTAMP);

INSERT INTO fantasy_position_scoring_rules (version_id, scope, position_id, event_code, points) VALUES
(1, 'BASE', 0, 'MATCH_WIN', 10), (1, 'BASE', 0, 'MATCH_LOSS', -3), (1, 'BASE', 0, 'LEG_WON', 1), (1, 'BASE', 0, 'MAXIMUM_180', 2), (1, 'BASE', 0, 'CHECKOUT_100_169', 3), (1, 'BASE', 0, 'CHECKOUT_170', 8),
(1, 'BASE', 0, 'AVERAGE_95', 0), (1, 'BASE', 0, 'AVERAGE_100', 5), (1, 'BASE', 0, 'AVERAGE_105', 8), (1, 'BASE', 0, 'AVERAGE_110', 12), (1, 'BASE', 0, 'NINE_DARTER', 25), (1, 'BASE', 0, 'TOURNAMENT_WIN', 30),
(1, 'POSITION', 1, 'MATCH_WIN', 20), (1, 'POSITION', 1, 'MATCH_LOSS', -6), (1, 'POSITION', 1, 'LEG_WON', 2), (1, 'POSITION', 1, 'MAXIMUM_180', 4), (1, 'POSITION', 1, 'CHECKOUT_100_169', 6), (1, 'POSITION', 1, 'CHECKOUT_170', 16),
(1, 'POSITION', 1, 'AVERAGE_95', 0), (1, 'POSITION', 1, 'AVERAGE_100', 10), (1, 'POSITION', 1, 'AVERAGE_105', 16), (1, 'POSITION', 1, 'AVERAGE_110', 24), (1, 'POSITION', 1, 'NINE_DARTER', 50), (1, 'POSITION', 1, 'TOURNAMENT_WIN', 60),
(1, 'POSITION', 2, 'MATCH_WIN', 10), (1, 'POSITION', 2, 'MATCH_LOSS', -3), (1, 'POSITION', 2, 'LEG_WON', 1), (1, 'POSITION', 2, 'MAXIMUM_180', 5), (1, 'POSITION', 2, 'CHECKOUT_100_169', 3), (1, 'POSITION', 2, 'CHECKOUT_170', 8),
(1, 'POSITION', 2, 'AVERAGE_95', 0), (1, 'POSITION', 2, 'AVERAGE_100', 5), (1, 'POSITION', 2, 'AVERAGE_105', 8), (1, 'POSITION', 2, 'AVERAGE_110', 12), (1, 'POSITION', 2, 'NINE_DARTER', 25), (1, 'POSITION', 2, 'TOURNAMENT_WIN', 30),
(1, 'POSITION', 3, 'MATCH_WIN', 10), (1, 'POSITION', 3, 'MATCH_LOSS', -3), (1, 'POSITION', 3, 'LEG_WON', 1), (1, 'POSITION', 3, 'MAXIMUM_180', 2), (1, 'POSITION', 3, 'CHECKOUT_100_169', 7), (1, 'POSITION', 3, 'CHECKOUT_170', 16),
(1, 'POSITION', 3, 'AVERAGE_95', 0), (1, 'POSITION', 3, 'AVERAGE_100', 5), (1, 'POSITION', 3, 'AVERAGE_105', 8), (1, 'POSITION', 3, 'AVERAGE_110', 12), (1, 'POSITION', 3, 'NINE_DARTER', 25), (1, 'POSITION', 3, 'TOURNAMENT_WIN', 30),
(1, 'POSITION', 4, 'MATCH_WIN', 10), (1, 'POSITION', 4, 'MATCH_LOSS', -3), (1, 'POSITION', 4, 'LEG_WON', 1), (1, 'POSITION', 4, 'MAXIMUM_180', 2), (1, 'POSITION', 4, 'CHECKOUT_100_169', 3), (1, 'POSITION', 4, 'CHECKOUT_170', 8),
(1, 'POSITION', 4, 'AVERAGE_95', 4), (1, 'POSITION', 4, 'AVERAGE_100', 10), (1, 'POSITION', 4, 'AVERAGE_105', 20), (1, 'POSITION', 4, 'AVERAGE_110', 30), (1, 'POSITION', 4, 'NINE_DARTER', 25), (1, 'POSITION', 4, 'TOURNAMENT_WIN', 30),
(1, 'POSITION', 5, 'MATCH_WIN', 18), (1, 'POSITION', 5, 'MATCH_LOSS', -3), (1, 'POSITION', 5, 'LEG_WON', 2), (1, 'POSITION', 5, 'MAXIMUM_180', 2), (1, 'POSITION', 5, 'CHECKOUT_100_169', 3), (1, 'POSITION', 5, 'CHECKOUT_170', 8),
(1, 'POSITION', 5, 'AVERAGE_95', 0), (1, 'POSITION', 5, 'AVERAGE_100', 5), (1, 'POSITION', 5, 'AVERAGE_105', 8), (1, 'POSITION', 5, 'AVERAGE_110', 12), (1, 'POSITION', 5, 'NINE_DARTER', 25), (1, 'POSITION', 5, 'TOURNAMENT_WIN', 30),
(1, 'FALLBACK', 2, 'MATCH_WIN', 14), (1, 'FALLBACK', 2, 'MATCH_LOSS', -3), (1, 'FALLBACK', 2, 'LEG_WON', 1.6), (1, 'FALLBACK', 2, 'MAXIMUM_180', 5), (1, 'FALLBACK', 2, 'CHECKOUT_100_169', 3), (1, 'FALLBACK', 2, 'CHECKOUT_170', 8),
(1, 'FALLBACK', 2, 'AVERAGE_95', 0), (1, 'FALLBACK', 2, 'AVERAGE_100', 5), (1, 'FALLBACK', 2, 'AVERAGE_105', 8), (1, 'FALLBACK', 2, 'AVERAGE_110', 12), (1, 'FALLBACK', 2, 'NINE_DARTER', 25), (1, 'FALLBACK', 2, 'TOURNAMENT_WIN', 30),
(1, 'FALLBACK', 3, 'MATCH_WIN', 14), (1, 'FALLBACK', 3, 'MATCH_LOSS', -3), (1, 'FALLBACK', 3, 'LEG_WON', 1.6), (1, 'FALLBACK', 3, 'MAXIMUM_180', 2), (1, 'FALLBACK', 3, 'CHECKOUT_100_169', 7), (1, 'FALLBACK', 3, 'CHECKOUT_170', 16),
(1, 'FALLBACK', 3, 'AVERAGE_95', 0), (1, 'FALLBACK', 3, 'AVERAGE_100', 5), (1, 'FALLBACK', 3, 'AVERAGE_105', 8), (1, 'FALLBACK', 3, 'AVERAGE_110', 12), (1, 'FALLBACK', 3, 'NINE_DARTER', 25), (1, 'FALLBACK', 3, 'TOURNAMENT_WIN', 30),
(1, 'FALLBACK', 4, 'MATCH_WIN', 14), (1, 'FALLBACK', 4, 'MATCH_LOSS', -3), (1, 'FALLBACK', 4, 'LEG_WON', 1.6), (1, 'FALLBACK', 4, 'MAXIMUM_180', 2), (1, 'FALLBACK', 4, 'CHECKOUT_100_169', 3), (1, 'FALLBACK', 4, 'CHECKOUT_170', 8),
(1, 'FALLBACK', 4, 'AVERAGE_95', 4), (1, 'FALLBACK', 4, 'AVERAGE_100', 10), (1, 'FALLBACK', 4, 'AVERAGE_105', 20), (1, 'FALLBACK', 4, 'AVERAGE_110', 30), (1, 'FALLBACK', 4, 'NINE_DARTER', 25), (1, 'FALLBACK', 4, 'TOURNAMENT_WIN', 30);

-- Aktivovaná verze je neměnná (oprava = nová verze)
CREATE TRIGGER fantasy_psr_no_update BEFORE UPDATE ON fantasy_position_scoring_rules FOR EACH ROW IF (SELECT status FROM fantasy_position_scoring_versions WHERE id = OLD.version_id) <> 'DRAFT' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Aktivovaná verze bodování pozic je neměnná'; END IF;

CREATE TRIGGER fantasy_psr_no_delete BEFORE DELETE ON fantasy_position_scoring_rules FOR EACH ROW IF (SELECT status FROM fantasy_position_scoring_versions WHERE id = OLD.version_id) <> 'DRAFT' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Aktivovaná verze bodování pozic je neměnná'; END IF;

-- Sestava: pozice hráče. slot_code = kód pozice (CLASSIC: kód kategorie).
ALTER TABLE fantasy_squad_players
    ADD COLUMN position_id SMALLINT UNSIGNED NULL AFTER slot_code,
    ADD UNIQUE KEY fantasy_squad_players_position_uq (squad_id, position_id),
    ADD CONSTRAINT fantasy_sp_position_fk FOREIGN KEY (position_id) REFERENCES fantasy_positions (id);

-- PROPOSED = pozice navrhl systém při přechodu z kategorií a manažer je ještě nepotvrdil
ALTER TABLE fantasy_squads
    ADD COLUMN positions_status ENUM('NONE', 'PROPOSED', 'CONFIRMED') NOT NULL DEFAULT 'NONE' AFTER vice_captain_player_id;

-- Cenu hráče při uzávěrce už drží price_at_lock
ALTER TABLE fantasy_gameweek_lineup_players
    ADD COLUMN position_id SMALLINT UNSIGNED NULL AFTER slot_code,
    ADD COLUMN position_snapshot LONGTEXT NULL,
    ADD COLUMN position_scoring_version_id INT UNSIGNED NULL,
    ADD COLUMN skill_snapshot LONGTEXT NULL,
    ADD COLUMN position_fit_snapshot DECIMAL(5,2) NULL,
    ADD COLUMN base_points DECIMAL(10,2) NULL,
    ADD COLUMN specialization_points DECIMAL(10,2) NULL,
    ADD CONSTRAINT fantasy_gwlp_position_fk FOREIGN KEY (position_id) REFERENCES fantasy_positions (id),
    ADD CONSTRAINT fantasy_gwlp_psv_fk FOREIGN KEY (position_scoring_version_id) REFERENCES fantasy_position_scoring_versions (id);

CREATE TRIGGER fantasy_gwlp_position_locked BEFORE UPDATE ON fantasy_gameweek_lineup_players FOR EACH ROW IF NOT (NEW.position_id <=> OLD.position_id) OR NOT (NEW.position_scoring_version_id <=> OLD.position_scoring_version_id) OR NEW.player_id <> OLD.player_id THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Uzamčená pozice sestavy je neměnná'; END IF;

CREATE TABLE fantasy_position_change_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_season_id INT UNSIGNED NOT NULL,
    gameweek_id INT UNSIGNED NULL,
    player_id INT UNSIGNED NOT NULL,
    from_position_id SMALLINT UNSIGNED NULL,
    to_position_id SMALLINT UNSIGNED NULL,
    reason ENUM('PURCHASE', 'SALE', 'SWITCH', 'MIGRATION') NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY fantasy_poch_cs_idx (club_season_id, gameweek_id),
    CONSTRAINT fantasy_poch_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id),
    CONSTRAINT fantasy_poch_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Body za všech pět pozic počítané jednou pro zápas a verzi pravidel (manažer dostane hodnotu své uzamčené pozice)
CREATE TABLE fantasy_player_match_position_points (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    gameweek_id INT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    position_id SMALLINT UNSIGNED NOT NULL,
    scoring_version_id INT UNSIGNED NOT NULL,
    points DECIMAL(8,2) NOT NULL,
    base_points DECIMAL(8,2) NOT NULL,
    is_fallback TINYINT(1) NOT NULL DEFAULT 0,
    computed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_pmpp_uq (gameweek_id, match_id, player_id, position_id),
    KEY fantasy_pmpp_player_idx (player_id, position_id, gameweek_id),
    CONSTRAINT fantasy_pmpp_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_pmpp_match_fk FOREIGN KEY (match_id) REFERENCES pro_matches (id),
    CONSTRAINT fantasy_pmpp_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_pmpp_position_fk FOREIGN KEY (position_id) REFERENCES fantasy_positions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_player_gameweek_position_points (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    gameweek_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    position_id SMALLINT UNSIGNED NOT NULL,
    points DECIMAL(8,2) NOT NULL,
    base_points DECIMAL(8,2) NOT NULL,
    events_json LONGTEXT NULL,
    is_fallback TINYINT(1) NOT NULL DEFAULT 0,
    computed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_pgpp_uq (gameweek_id, player_id, position_id),
    KEY fantasy_pgpp_player_idx (player_id, position_id, gameweek_id),
    CONSTRAINT fantasy_pgpp_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_pgpp_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_pgpp_position_fk FOREIGN KEY (position_id) REFERENCES fantasy_positions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Player Skills: NULL = nedostatek ověřených dat (LIMITED DATA), hodnota se nedomýšlí
CREATE TABLE fantasy_player_skills (
    player_id INT UNSIGNED NOT NULL,
    leadership TINYINT UNSIGNED NULL,
    power TINYINT UNSIGNED NULL,
    finishing TINYINT UNSIGNED NULL,
    accuracy TINYINT UNSIGNED NULL,
    winning TINYINT UNSIGNED NULL,
    ovr TINYINT UNSIGNED NULL,
    ovr_previous TINYINT UNSIGNED NULL,
    sample_matches SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    data_status ENUM('OK', 'LIMITED') NOT NULL DEFAULT 'LIMITED',
    inputs_json LONGTEXT NULL,
    algorithm_version VARCHAR(8) NOT NULL,
    computed_at DATETIME NOT NULL,
    PRIMARY KEY (player_id),
    KEY fantasy_ps_ovr_idx (ovr),
    CONSTRAINT fantasy_ps_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_player_skill_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    as_of DATE NOT NULL,
    leadership TINYINT UNSIGNED NULL,
    power TINYINT UNSIGNED NULL,
    finishing TINYINT UNSIGNED NULL,
    accuracy TINYINT UNSIGNED NULL,
    winning TINYINT UNSIGNED NULL,
    ovr TINYINT UNSIGNED NULL,
    sample_matches SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_psh_uq (player_id, as_of),
    CONSTRAINT fantasy_psh_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_player_position_fit (
    season_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    position_id SMALLINT UNSIGNED NOT NULL,
    fit TINYINT UNSIGNED NULL,
    is_best TINYINT(1) NOT NULL DEFAULT 0,
    components_json LONGTEXT NULL,
    computed_at DATETIME NOT NULL,
    PRIMARY KEY (season_id, player_id, position_id),
    KEY fantasy_ppf_rank_idx (season_id, position_id, fit),
    CONSTRAINT fantasy_ppf_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id),
    CONSTRAINT fantasy_ppf_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_ppf_position_fk FOREIGN KEY (position_id) REFERENCES fantasy_positions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_player_position_fit_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    position_id SMALLINT UNSIGNED NOT NULL,
    as_of DATE NOT NULL,
    fit TINYINT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_ppfh_uq (season_id, player_id, position_id, as_of),
    CONSTRAINT fantasy_ppfh_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_player_expected_points (
    gameweek_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    position_id SMALLINT UNSIGNED NOT NULL,
    expected_points DECIMAL(8,2) NULL,
    expected_matches DECIMAL(5,2) NULL,
    is_reliable TINYINT(1) NOT NULL DEFAULT 0,
    sample_matches SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    computed_at DATETIME NOT NULL,
    PRIMARY KEY (gameweek_id, player_id, position_id),
    CONSTRAINT fantasy_pep_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_pep_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_pep_position_fk FOREIGN KEY (position_id) REFERENCES fantasy_positions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_player_value_scores (
    gameweek_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    position_id SMALLINT UNSIGNED NOT NULL,
    value_score TINYINT UNSIGNED NULL,
    price BIGINT UNSIGNED NOT NULL,
    computed_at DATETIME NOT NULL,
    PRIMARY KEY (gameweek_id, player_id, position_id),
    CONSTRAINT fantasy_pvs_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_pvs_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_pvs_position_fk FOREIGN KEY (position_id) REFERENCES fantasy_positions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Karty: v jakém režimu hry platí. Nové karty jsou vypnuté, dokud neprojdou historickým testem síly.
ALTER TABLE fantasy_chips ADD COLUMN game_mode ENUM('ANY', 'CLASSIC', 'TACTICAL_FIVE') NOT NULL DEFAULT 'ANY' AFTER requires_profile;

UPDATE fantasy_chips SET game_mode = 'CLASSIC' WHERE code IN ('FREE_PASS', 'MAXIMUM_STORM', 'GIANT_KILLER');

INSERT INTO fantasy_chips (code, name, description, effect_json, per_season, requires_profile, game_mode, sort_order, is_active) VALUES
('POWER_SURGE', 'Power Surge', 'Hráč na pozici Power získá dvojnásobek bodů za 180.', '{"type":"position_events","position":"POWER","events":["MAXIMUM_180"],"extra":1.0}', 2, 'BASIC', 'TACTICAL_FIVE', 7, 0),
('BIG_FISH', 'Big Fish', 'Finisher získá dvojnásobek bodů za vysoké checkouty.', '{"type":"position_events","position":"FINISHER","events":["CHECKOUT_100_169","CHECKOUT_170"],"extra":1.0}', 2, 'BASIC', 'TACTICAL_FIVE', 8, 0),
('PERFECT_AIM', 'Perfect Aim', 'Sniper získá o 50 % víc bodů za průměr.', '{"type":"position_events","position":"SNIPER","events":["AVERAGE_95","AVERAGE_100","AVERAGE_105","AVERAGE_110"],"extra":0.5}', 2, 'BASIC', 'TACTICAL_FIVE', 9, 0),
('WARRIOR_MODE', 'Warrior Mode', 'Warrior získá o 50 % víc bodů za výhry a legy.', '{"type":"position_events","position":"WARRIOR","events":["MATCH_WIN","LEG_WON"],"extra":0.5}', 2, 'BASIC', 'TACTICAL_FIVE', 10, 0),
('WILDCARD', 'Wildcard', 'Neomezené přestupy v kole bez bodové penalizace.', '{"type":"unlimited_transfers"}', 1, 'BASIC', 'TACTICAL_FIVE', 11, 0);

ALTER TABLE fantasy_transfers MODIFY kind ENUM('INITIAL', 'FREE', 'PAID', 'MANDATORY', 'ADMIN', 'WILDCARD') NOT NULL;

-- Prázdné přípravné sezóny přecházejí na Tactical Five; rozehraným a dokončeným se pravidla nemění.
UPDATE fantasy_seasons s SET s.rules_json = JSON_MERGE_PATCH(s.rules_json, '{"game_mode":"TACTICAL_FIVE","rotation":{"enabled":false}}')
WHERE s.status = 'DRAFT'
  AND NOT EXISTS (SELECT 1 FROM fantasy_gameweeks g WHERE g.season_id = s.id)
  AND NOT EXISTS (SELECT 1 FROM fantasy_club_seasons c WHERE c.season_id = s.id);
