-- Skupinová fáze (Grand Slam) a ligová část s večery a play-off (Premier League).
-- structure: knockout | groups | league; stage kola: knockout | group | night | playoff.
ALTER TABLE career_tournaments ADD COLUMN structure VARCHAR(16) NOT NULL DEFAULT 'knockout' AFTER tier;
ALTER TABLE career_tournament_rounds
    ADD COLUMN stage VARCHAR(16) NOT NULL DEFAULT 'knockout' AFTER round_no,
    ADD COLUMN stage_no SMALLINT UNSIGNED NULL AFTER stage;
ALTER TABLE career_matches ADD COLUMN group_no TINYINT UNSIGNED NULL AFTER slot;

INSERT INTO pdc_rules (season, rule_key, value, notes, source_url, verification_status) VALUES
(NULL, 'premier_league_nights', '16', 'Počet ligových večerů Premier League před play-off (8 hráčů, večer = čtvrtfinále, semifinále, finále).', 'https://en.wikipedia.org/wiki/2026_Premier_League_Darts', 'unverified'),
(NULL, 'premier_league_night_points', '[5, 3, 2]', 'Body za večer: vítěz, finalista, semifinalista. Do play-off postupují čtyři nejlepší z tabulky.', 'https://en.wikipedia.org/wiki/2026_Premier_League_Darts', 'unverified');
