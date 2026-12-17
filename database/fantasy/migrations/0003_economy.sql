-- DARTIQO FANTASY – ekonomika: ceny, přestupy, append-only ledger, odměny a bezplatné přestupy.

-- Aktuální tržní cena (mění se jen mezi koly; kolo nakupuje za snapshot ve fantasy_gameweek_players).
CREATE TABLE fantasy_player_prices (
    season_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    price BIGINT UNSIGNED NOT NULL,
    category_code VARCHAR(16) NOT NULL,
    updated_after_gameweek_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (season_id, player_id),
    KEY fantasy_player_prices_cat_idx (season_id, category_code, price),
    CONSTRAINT fantasy_player_prices_range_chk CHECK (price BETWEEN 3000000 AND 40000000 AND MOD(price, 250000) = 0),
    CONSTRAINT fantasy_pp_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id),
    CONSTRAINT fantasy_pp_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_pp_category_fk FOREIGN KEY (category_code) REFERENCES fantasy_player_categories (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Detail každého výpočtu Price Engine (GPT ceny neurčuje; jen dodává podkladová data).
CREATE TABLE fantasy_price_calculations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    after_gameweek_id INT UNSIGNED NOT NULL,
    algorithm_version VARCHAR(16) NOT NULL,
    form_score DECIMAL(6,2) NULL,
    fantasy_score DECIMAL(6,2) NULL,
    demand_score DECIMAL(6,2) NULL,
    ranking_score DECIMAL(6,2) NULL,
    activity_score DECIMAL(6,2) NULL,
    price_index DECIMAL(6,2) NOT NULL,
    old_price BIGINT UNSIGNED NOT NULL,
    new_price BIGINT UNSIGNED NOT NULL,
    inputs_json LONGTEXT NULL,
    reason VARCHAR(255) NULL,
    status ENUM('PROPOSED', 'APPLIED', 'SKIPPED') NOT NULL DEFAULT 'PROPOSED',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_price_calc_uq (season_id, player_id, after_gameweek_id, algorithm_version),
    CONSTRAINT fantasy_pc_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id),
    CONSTRAINT fantasy_pc_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_pc_gameweek_fk FOREIGN KEY (after_gameweek_id) REFERENCES fantasy_gameweeks (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_player_price_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    season_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    gameweek_id INT UNSIGNED NULL,
    old_price BIGINT UNSIGNED NULL,
    new_price BIGINT UNSIGNED NOT NULL,
    change_amount BIGINT NOT NULL DEFAULT 0,
    kind ENUM('INITIAL', 'ENGINE', 'CATEGORY_RESET', 'ADMIN') NOT NULL,
    calculation_id BIGINT UNSIGNED NULL,
    reason VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY fantasy_pph_player_idx (season_id, player_id, created_at),
    CONSTRAINT fantasy_pph_season_fk FOREIGN KEY (season_id) REFERENCES fantasy_seasons (id),
    CONSTRAINT fantasy_pph_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_pph_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_pph_calc_fk FOREIGN KEY (calculation_id) REFERENCES fantasy_price_calculations (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jeden řádek = jedna výměna (prodej a/nebo nákup) v jedné DB transakci.
CREATE TABLE fantasy_transfers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_season_id INT UNSIGNED NOT NULL,
    gameweek_id INT UNSIGNED NULL,
    kind ENUM('INITIAL', 'FREE', 'PAID', 'MANDATORY', 'ADMIN') NOT NULL,
    mandatory_reason VARCHAR(48) NULL,
    sold_player_id INT UNSIGNED NULL,
    sold_purchase_price BIGINT UNSIGNED NULL,
    sold_market_price BIGINT UNSIGNED NULL,
    sold_price BIGINT UNSIGNED NULL,
    realized_profit BIGINT NULL,
    bought_player_id INT UNSIGNED NULL,
    bought_price BIGINT UNSIGNED NULL,
    penalty_points DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    cash_before BIGINT NOT NULL,
    cash_after BIGINT NOT NULL,
    idempotency_key VARCHAR(64) NOT NULL,
    status ENUM('CONFIRMED', 'REVERSED') NOT NULL DEFAULT 'CONFIRMED',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_transfers_idem_uq (club_season_id, idempotency_key),
    KEY fantasy_transfers_gw_idx (gameweek_id, club_season_id),
    KEY fantasy_transfers_bought_idx (bought_player_id, created_at),
    KEY fantasy_transfers_sold_idx (sold_player_id, created_at),
    CONSTRAINT fantasy_transfers_cash_chk CHECK (cash_after >= 0),
    CONSTRAINT fantasy_tr_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id),
    CONSTRAINT fantasy_tr_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_tr_sold_fk FOREIGN KEY (sold_player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_tr_bought_fk FOREIGN KEY (bought_player_id) REFERENCES pro_players (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only účetní kniha klubu. Úpravy a mazání blokují triggery níže; oprava = nový protizápis.
CREATE TABLE fantasy_wallet_transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_season_id INT UNSIGNED NOT NULL,
    kind ENUM('STARTING_CAPITAL', 'PURCHASE', 'SALE', 'REWARD', 'REWARD_CORRECTION', 'ADMIN_ADJUSTMENT') NOT NULL,
    amount BIGINT NOT NULL,
    balance_after BIGINT NOT NULL,
    reference_type VARCHAR(32) NULL,
    reference_id BIGINT UNSIGNED NULL,
    -- Opakovaný zápis se stejným klíčem selže na UNIQUE → žádná dvojí odměna ani dvojí kapitál
    idempotency_key VARCHAR(96) NOT NULL,
    note VARCHAR(255) NULL,
    actor ENUM('SYSTEM', 'USER', 'ADMIN') NOT NULL DEFAULT 'SYSTEM',
    actor_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_wallet_idem_uq (club_season_id, idempotency_key),
    KEY fantasy_wallet_cs_idx (club_season_id, id),
    CONSTRAINT fantasy_wallet_balance_chk CHECK (balance_after >= 0),
    CONSTRAINT fantasy_wallet_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER fantasy_wallet_no_update BEFORE UPDATE ON fantasy_wallet_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fantasy_wallet_transactions je append-only';

CREATE TRIGGER fantasy_wallet_no_delete BEFORE DELETE ON fantasy_wallet_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fantasy_wallet_transactions je append-only';

CREATE TABLE fantasy_budget_rewards (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_season_id INT UNSIGNED NOT NULL,
    gameweek_id INT UNSIGNED NOT NULL,
    band VARCHAR(16) NOT NULL,
    gameweek_rank INT UNSIGNED NOT NULL,
    participants INT UNSIGNED NOT NULL,
    -- Odměna podle pásma a skutečně připsaná částka po stropu £15M
    amount BIGINT UNSIGNED NOT NULL,
    granted_amount BIGINT UNSIGNED NOT NULL,
    wallet_transaction_id BIGINT UNSIGNED NULL,
    status ENUM('GRANTED', 'CORRECTED', 'REVOKED') NOT NULL DEFAULT 'GRANTED',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_budget_rewards_uq (club_season_id, gameweek_id),
    CONSTRAINT fantasy_br_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id),
    CONSTRAINT fantasy_br_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_br_wallet_fk FOREIGN KEY (wallet_transaction_id) REFERENCES fantasy_wallet_transactions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_transfer_allowances (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_season_id INT UNSIGNED NOT NULL,
    gameweek_id INT UNSIGNED NOT NULL,
    free_total TINYINT UNSIGNED NOT NULL DEFAULT 2,
    free_used TINYINT UNSIGNED NOT NULL DEFAULT 0,
    paid_used TINYINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_transfer_allowances_uq (club_season_id, gameweek_id),
    CONSTRAINT fantasy_ta_free_chk CHECK (free_used <= free_total),
    CONSTRAINT fantasy_ta_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id),
    CONSTRAINT fantasy_ta_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Právo na bezplatnou povinnou výměnu je vázané na konkrétní neplatný slot (hráče), ne obecný počet.
CREATE TABLE fantasy_mandatory_transfer_rights (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    club_season_id INT UNSIGNED NOT NULL,
    gameweek_id INT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    reason ENUM('NOT_PARTICIPATING', 'WITHDRAWN', 'ROTATION_LOCKED', 'CATEGORY_CHANGED', 'ADMIN') NOT NULL,
    status ENUM('OPEN', 'USED', 'EXPIRED') NOT NULL DEFAULT 'OPEN',
    transfer_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_mtr_uq (club_season_id, gameweek_id, player_id),
    CONSTRAINT fantasy_mtr_cs_fk FOREIGN KEY (club_season_id) REFERENCES fantasy_club_seasons (id),
    CONSTRAINT fantasy_mtr_gameweek_fk FOREIGN KEY (gameweek_id) REFERENCES fantasy_gameweeks (id),
    CONSTRAINT fantasy_mtr_player_fk FOREIGN KEY (player_id) REFERENCES pro_players (id),
    CONSTRAINT fantasy_mtr_transfer_fk FOREIGN KEY (transfer_id) REFERENCES fantasy_transfers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
