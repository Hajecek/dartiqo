-- Dartiqo Career – fáze 2–4: turnaje, zápasy, žebříčky, Tour Card, finance, forma, zprávy, trofeje.

-- ───────────── Referenční data ─────────────

-- Katalog turnajů (schema 1.2) zná i edice bez ověřeného data a celkový prize fund.
ALTER TABLE pdc_tournament_editions
    MODIFY start_date DATE NULL,
    MODIFY end_date DATE NULL,
    ADD COLUMN date_status VARCHAR(30) NULL AFTER end_date,
    ADD COLUMN series VARCHAR(60) NULL AFTER edition_no,
    ADD COLUMN prize_fund DECIMAL(14,2) NULL AFTER entry_fee,
    ADD COLUMN prize_money_status VARCHAR(40) NULL AFTER prize_fund,
    ADD COLUMN ranking_system VARCHAR(60) NULL AFTER prize_money_status;

-- Historie žebříčků (např. PDC Order of Merit k datu). Výchozí stav žebříčku v nové kariéře.
CREATE TABLE pdc_ranking_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ranking_system VARCHAR(60) NOT NULL,
    as_of DATE NOT NULL,
    position SMALLINT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    amount DECIMAL(14,2) NULL,
    source_id INT UNSIGNED NULL,
    import_batch_id INT UNSIGNED NULL,
    verification_status ENUM('verified', 'unverified', 'incomplete') NOT NULL DEFAULT 'unverified',
    verified_at DATE NULL,
    PRIMARY KEY (id),
    UNIQUE KEY pdc_ranking_history_unique (ranking_system, as_of, player_id),
    KEY pdc_ranking_history_order (ranking_system, as_of, position),
    CONSTRAINT pdc_ranking_history_player_fk FOREIGN KEY (player_id) REFERENCES pdc_players (id) ON DELETE CASCADE,
    CONSTRAINT pdc_ranking_history_source_fk FOREIGN KEY (source_id) REFERENCES pdc_data_sources (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pravidla žebříčků: okno započítání a expirace. Každý žebříček má vlastní.
CREATE TABLE pdc_ranking_rules (
    ranking_system VARCHAR(60) NOT NULL,
    name VARCHAR(120) NOT NULL,
    window_type ENUM('rolling_years', 'season') NOT NULL,
    window_years TINYINT UNSIGNED NULL,
    -- Úrovně turnajů, jejichž prize money se započítává
    tiers JSON NOT NULL,
    -- Jen turnaje označené jako rankingové
    ranking_only TINYINT(1) NOT NULL DEFAULT 0,
    notes VARCHAR(500) NULL,
    source_url VARCHAR(500) NULL,
    verification_status ENUM('verified', 'unverified', 'incomplete', 'simulated') NOT NULL,
    PRIMARY KEY (ranking_system)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO pdc_ranking_rules (ranking_system, name, window_type, window_years, tiers, ranking_only, notes, source_url, verification_status) VALUES
('pdc_order_of_merit', 'PDC Order of Merit', 'rolling_years', 2, '["major","protour","european"]', 1, 'Prize money z rankingových turnajů za posledních 24 měsíců.', 'https://www.pdc.tv/rankings/pdc-rankings-rules', 'unverified'),
('protour_order_of_merit', 'ProTour Order of Merit', 'rolling_years', 1, '["protour","european"]', 0, 'Players Championship a European Tour za 12 měsíců.', 'https://www.pdc.tv/rankings/pdc-rankings-rules', 'unverified'),
('european_tour_order_of_merit', 'European Tour Order of Merit', 'rolling_years', 1, '["european"]', 0, 'European Tour za 12 měsíců.', 'https://www.pdc.tv/rankings/pdc-rankings-rules', 'unverified'),
('players_championship_order_of_merit', 'Players Championship Order of Merit', 'season', NULL, '["protour"]', 0, 'Players Championship v sezóně.', 'https://www.pdc.tv/rankings/pdc-rankings-rules', 'unverified'),
('challenge_tour_order_of_merit', 'Challenge Tour Order of Merit', 'season', NULL, '["challenge"]', 0, 'Sezónní žebříček, nejlepší získávají Tour Card.', 'https://www.pdc.tv/rankings/pdc-rankings-rules', 'unverified'),
('development_tour_order_of_merit', 'Development Tour Order of Merit', 'season', NULL, '["development"]', 0, 'Sezónní žebříček hráčů do 24 let.', 'https://www.pdc.tv/rankings/pdc-rankings-rules', 'unverified'),
('womens_series_order_of_merit', 'Women''s Series Order of Merit', 'season', NULL, '["womens"]', 0, 'Sezónní žebříček Women''s Series.', 'https://www.pdc.tv/rankings/pdc-rankings-rules', 'unverified'),
('qschool_order_of_merit', 'Q-School Order of Merit', 'season', NULL, '["qschool"]', 0, 'Body z Q-School pro přidělení Tour Card.', NULL, 'simulated'),
('regional_order_of_merit', 'Regionální žebříček Dartiqo', 'season', NULL, '["regional","amateur","other"]', 0, 'Herní žebříček regionálních turnajů (není PDC).', NULL, 'simulated');

-- Pravidla kariérního postupu verzovaná sezónou (NULL = výchozí pro sezóny bez vlastních pravidel).
CREATE TABLE pdc_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    season SMALLINT UNSIGNED NULL,
    rule_key VARCHAR(60) NOT NULL,
    value JSON NOT NULL,
    notes VARCHAR(500) NULL,
    source_url VARCHAR(500) NULL,
    verification_status ENUM('verified', 'unverified', 'incomplete', 'simulated') NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY pdc_rules_unique (rule_key, season)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO pdc_rules (season, rule_key, value, notes, source_url, verification_status) VALUES
(NULL, 'tour_card_count', '128', 'Počet Tour Card na sezónu.', 'https://en.wikipedia.org/wiki/2026_PDC_Pro_Tour', 'unverified'),
(NULL, 'tour_card_years', '2', 'Tour Card platí dvě sezóny.', 'https://en.wikipedia.org/wiki/List_of_players_with_a_2026_PDC_Tour_Card', 'unverified'),
(NULL, 'tour_card_retain_top', '64', 'Top 64 PDC Order of Merit po MS dostane novou kartu.', 'https://en.wikipedia.org/wiki/2026_PDC_Pro_Tour', 'unverified'),
(NULL, 'challenge_tour_cards', '2', 'Nejlepší 2 z Challenge Tour Order of Merit.', 'https://en.wikipedia.org/wiki/2026_PDC_Pro_Tour', 'unverified'),
(NULL, 'development_tour_cards', '2', 'Nejlepší 2 z Development Tour Order of Merit.', 'https://en.wikipedia.org/wiki/2026_PDC_Pro_Tour', 'unverified'),
(NULL, 'qschool_cards', '28', 'Volné karty rozdělí Q-School (zbytek do 128).', 'https://en.wikipedia.org/wiki/2026_PDC_Pro_Tour', 'unverified'),
(NULL, 'development_max_age', '23', 'Development Tour je pro hráče 16–23 let.', NULL, 'unverified'),
(NULL, 'min_age', '16', 'Minimální věk pro profesionální okruh.', NULL, 'unverified'),
(NULL, 'entry_fees', '{"regional":20,"qschool":450,"challenge":100,"development":50,"womens":50,"protour":0,"european":0,"major":0,"other":0}', 'Startovné v GBP. Simulační hodnoty.', NULL, 'simulated'),
(NULL, 'travel_costs', '{"regional":30,"qschool":300,"challenge":150,"development":120,"womens":120,"protour":220,"european":450,"major":0,"other":50}', 'Cesta a ubytování na turnaj v GBP. Simulační hodnoty.', NULL, 'simulated'),
(NULL, 'membership_fee', '{"tour_card":1000}', 'Roční poplatek hráčské asociace pro držitele Tour Card. Simulační hodnota.', NULL, 'simulated'),
(NULL, 'starting_balance', '{"amateur":500,"regional":1500,"qschool":3000,"tour_card":10000}', 'Počáteční zůstatek kariéry v GBP. Simulační hodnoty.', NULL, 'simulated');

-- ───────────── Herní data: turnaje a zápasy ─────────────

ALTER TABLE career_tournaments
    ADD COLUMN prize_fund DECIMAL(14,2) NULL AFTER format,
    ADD COLUMN prize_money JSON NULL AFTER prize_fund,
    ADD COLUMN prize_simulated TINYINT(1) NOT NULL DEFAULT 0 AFTER prize_money,
    ADD COLUMN currency CHAR(3) NOT NULL DEFAULT 'GBP' AFTER prize_simulated,
    ADD COLUMN date_simulated TINYINT(1) NOT NULL DEFAULT 0 AFTER end_date,
    ADD COLUMN winner_player_id BIGINT UNSIGNED NULL AFTER status,
    ADD COLUMN entrants SMALLINT UNSIGNED NULL AFTER field_size;

CREATE TABLE career_tournament_rounds (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    career_tournament_id BIGINT UNSIGNED NOT NULL,
    round_no TINYINT UNSIGNED NOT NULL,
    -- Klíč výsledku vyřazeného hráče: last_128 … quarter_final, semi_final, runner_up
    result_key VARCHAR(30) NOT NULL,
    name VARCHAR(60) NOT NULL,
    legs_to_win TINYINT UNSIGNED NOT NULL,
    sets_to_win TINYINT UNSIGNED NOT NULL DEFAULT 1,
    scheduled_date DATE NOT NULL,
    status ENUM('scheduled', 'in_progress', 'completed') NOT NULL DEFAULT 'scheduled',
    PRIMARY KEY (id),
    UNIQUE KEY career_rounds_unique (career_tournament_id, round_no),
    KEY career_rounds_career_index (career_id, scheduled_date),
    CONSTRAINT career_rounds_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE,
    CONSTRAINT career_rounds_tournament_fk FOREIGN KEY (career_tournament_id) REFERENCES career_tournaments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Zápas v pavouku. Simulované zápasy mají souhrn legů, odehrané v aplikaci i jednotlivé návštěvy.
-- (Sloučeno: career_match_sets/legs/statistics jsou sloupce a JSON summary, viz ADR-7.)
CREATE TABLE career_matches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    career_tournament_id BIGINT UNSIGNED NOT NULL,
    round_id BIGINT UNSIGNED NOT NULL,
    round_no TINYINT UNSIGNED NOT NULL,
    slot SMALLINT UNSIGNED NOT NULL,
    player1_id BIGINT UNSIGNED NULL,
    player2_id BIGINT UNSIGNED NULL,
    winner_id BIGINT UNSIGNED NULL,
    status ENUM('scheduled', 'in_progress', 'completed', 'bye', 'walkover') NOT NULL DEFAULT 'scheduled',
    mode ENUM('simulated', 'played') NULL,
    is_user TINYINT(1) NOT NULL DEFAULT 0,
    p1_legs SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    p2_legs SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    p1_sets TINYINT UNSIGNED NOT NULL DEFAULT 0,
    p2_sets TINYINT UNSIGNED NOT NULL DEFAULT 0,
    p1_average DECIMAL(5,2) NULL,
    p2_average DECIMAL(5,2) NULL,
    p1_180s SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    p2_180s SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    p1_high_checkout SMALLINT UNSIGNED NULL,
    p2_high_checkout SMALLINT UNSIGNED NULL,
    p1_checkout_pct DECIMAL(5,2) NULL,
    p2_checkout_pct DECIMAL(5,2) NULL,
    -- Živý stav odehrávaného zápasu (OnlineX01) a jeho verze pro souběh
    state JSON NULL,
    state_version INT UNSIGNED NOT NULL DEFAULT 0,
    -- 0 = hráč 1 je na tahu, 1 = hráč 2
    active_slot TINYINT UNSIGNED NOT NULL DEFAULT 0,
    summary JSON NULL,
    game_date DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_matches_slot_unique (round_id, slot),
    KEY career_matches_tournament_index (career_tournament_id, round_no),
    KEY career_matches_p1_index (career_id, player1_id),
    KEY career_matches_p2_index (career_id, player2_id),
    KEY career_matches_user_index (career_id, is_user, status),
    CONSTRAINT career_matches_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE,
    CONSTRAINT career_matches_tournament_fk FOREIGN KEY (career_tournament_id) REFERENCES career_tournaments (id) ON DELETE CASCADE,
    CONSTRAINT career_matches_round_fk FOREIGN KEY (round_id) REFERENCES career_tournament_rounds (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Každá šipka odehraného zápasu. Idempotentní přes dart_id (opakovaný požadavek se nepřičte).
CREATE TABLE career_match_darts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NOT NULL,
    seq INT UNSIGNED NOT NULL,
    dart_id CHAR(36) NOT NULL,
    slot TINYINT UNSIGNED NOT NULL,
    by_ai TINYINT(1) NOT NULL DEFAULT 0,
    set_no TINYINT UNSIGNED NOT NULL,
    leg_no SMALLINT UNSIGNED NOT NULL,
    segment TINYINT UNSIGNED NOT NULL,
    multiplier TINYINT UNSIGNED NOT NULL,
    score TINYINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_darts_seq_unique (match_id, seq),
    UNIQUE KEY career_darts_id_unique (match_id, dart_id),
    CONSTRAINT career_darts_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE,
    CONSTRAINT career_darts_match_fk FOREIGN KEY (match_id) REFERENCES career_matches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ───────────── Žebříčky ─────────────

-- Prize money jako transakce. Unikátní klíč zaručí, že se za turnaj připíše právě jednou.
CREATE TABLE career_ranking_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    career_player_id BIGINT UNSIGNED NOT NULL,
    -- NULL = výchozí stav převzatý z referenčního žebříčku
    career_tournament_id BIGINT UNSIGNED NULL,
    ranking_system VARCHAR(60) NOT NULL,
    result_key VARCHAR(30) NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    earned_on DATE NOT NULL,
    expires_on DATE NULL,
    tx_key VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_rtx_unique (career_id, tx_key),
    KEY career_rtx_system_index (career_id, ranking_system, earned_on, expires_on),
    KEY career_rtx_player_index (career_id, career_player_id),
    CONSTRAINT career_rtx_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE,
    CONSTRAINT career_rtx_player_fk FOREIGN KEY (career_player_id) REFERENCES career_players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Poslední spočítané pořadí (cache). Zdroj pravdy jsou transakce.
CREATE TABLE career_rankings (
    career_id BIGINT UNSIGNED NOT NULL,
    ranking_system VARCHAR(60) NOT NULL,
    career_player_id BIGINT UNSIGNED NOT NULL,
    position SMALLINT UNSIGNED NOT NULL,
    previous_position SMALLINT UNSIGNED NULL,
    amount DECIMAL(14,2) NOT NULL,
    computed_on DATE NOT NULL,
    PRIMARY KEY (career_id, ranking_system, career_player_id),
    KEY career_rankings_order (career_id, ranking_system, position),
    CONSTRAINT career_rankings_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE,
    CONSTRAINT career_rankings_player_fk FOREIGN KEY (career_player_id) REFERENCES career_players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ───────────── Kariéra hráče ─────────────

ALTER TABLE career_saves
    ADD COLUMN balance DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER reference_snapshot,
    ADD COLUMN career_earnings DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER balance;

ALTER TABLE career_players
    ADD COLUMN tour_card_route VARCHAR(60) NULL AFTER tour_card_until,
    ADD COLUMN retired_on DATE NULL AFTER status;

CREATE TABLE career_financial_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    game_date DATE NOT NULL,
    type ENUM('prize_money', 'sponsor', 'bonus', 'exhibition', 'entry_fee', 'travel', 'equipment', 'training', 'membership', 'starting_balance') NOT NULL,
    amount DECIMAL(14,2) NOT NULL,
    is_ranking TINYINT(1) NOT NULL DEFAULT 0,
    description VARCHAR(200) NOT NULL,
    simulated_value TINYINT(1) NOT NULL DEFAULT 0,
    career_tournament_id BIGINT UNSIGNED NULL,
    tx_key VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_ftx_unique (career_id, tx_key),
    KEY career_ftx_date_index (career_id, game_date),
    CONSTRAINT career_ftx_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE career_sponsors (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    tier ENUM('local', 'regional', 'national', 'global') NOT NULL,
    monthly_amount DECIMAL(12,2) NOT NULL,
    win_bonus DECIMAL(12,2) NOT NULL DEFAULT 0,
    status ENUM('offered', 'active', 'declined', 'expired') NOT NULL,
    offered_on DATE NOT NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY career_sponsors_index (career_id, status),
    CONSTRAINT career_sponsors_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE career_training (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    game_date DATE NOT NULL,
    focus ENUM('scoring', 'finishing', 'consistency', 'mental', 'rest') NOT NULL,
    intensity ENUM('light', 'normal', 'hard') NOT NULL,
    cost DECIMAL(10,2) NOT NULL,
    effect JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_training_day_unique (career_id, game_date),
    CONSTRAINT career_training_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE career_news (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    game_date DATE NOT NULL,
    type VARCHAR(40) NOT NULL,
    importance TINYINT UNSIGNED NOT NULL DEFAULT 1,
    about_user TINYINT(1) NOT NULL DEFAULT 0,
    title VARCHAR(200) NOT NULL,
    body VARCHAR(1000) NULL,
    news_key VARCHAR(120) NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_news_key_unique (career_id, news_key),
    KEY career_news_date_index (career_id, game_date),
    CONSTRAINT career_news_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE career_achievements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    type VARCHAR(40) NOT NULL,
    title VARCHAR(160) NOT NULL,
    detail VARCHAR(300) NULL,
    career_tournament_id BIGINT UNSIGNED NULL,
    game_date DATE NOT NULL,
    achievement_key VARCHAR(120) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_achievements_unique (career_id, achievement_key),
    CONSTRAINT career_achievements_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Shrnutí uzavřené sezóny (historie kariéry).
CREATE TABLE career_season_summaries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    career_id BIGINT UNSIGNED NOT NULL,
    season SMALLINT UNSIGNED NOT NULL,
    summary JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY career_season_summaries_unique (career_id, season),
    CONSTRAINT career_season_summaries_career_fk FOREIGN KEY (career_id) REFERENCES career_saves (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
