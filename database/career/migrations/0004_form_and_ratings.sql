-- Forma a únava v čase, sezónní statistiky hráčů pro databázi hráčů.
ALTER TABLE career_player_attributes
    ADD COLUMN last_played_on DATE NULL AFTER fatigue,
    ADD COLUMN matches_played INT UNSIGNED NOT NULL DEFAULT 0 AFTER last_played_on,
    ADD COLUMN matches_won INT UNSIGNED NOT NULL DEFAULT 0 AFTER matches_played,
    ADD COLUMN titles INT UNSIGNED NOT NULL DEFAULT 0 AFTER matches_won,
    ADD COLUMN career_earnings DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER titles;

-- Vyhledávání a stránkování databáze hráčů
ALTER TABLE career_players ADD KEY career_players_status_index (career_id, status, tour_card_until);

-- Women's Series jako samostatná úroveň okruhu
ALTER TABLE career_tournaments MODIFY tier ENUM('amateur', 'regional', 'qschool', 'development', 'challenge', 'protour', 'european', 'major', 'womens', 'other') NOT NULL;
