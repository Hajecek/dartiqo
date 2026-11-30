-- Každý žebříček zvlášť podle pravidel PDC a kvalifikace na majory z žebříčků.

-- European Tour Order of Merit je sezónní (rozhoduje o European Championship v témže roce).
UPDATE pdc_ranking_rules
SET window_type = 'season', window_years = NULL,
    notes = 'Prize money z turnajů European Tour v aktuální sezóně. Top 32 postupuje na European Championship.'
WHERE ranking_system = 'european_tour_order_of_merit';

UPDATE pdc_ranking_rules
SET notes = 'Prize money z Players Championship v aktuální sezóně. Top 64 postupuje na Players Championship Finals.'
WHERE ranking_system = 'players_championship_order_of_merit';

UPDATE pdc_ranking_rules
SET notes = 'Prize money z Players Championship a European Tour za posledních 12 měsíců. Druhá cesta na Matchplay, Grand Prix a MS.'
WHERE ranking_system = 'protour_order_of_merit';

-- Kvalifikace na turnaje na pozvánku. `patterns` = regulární výrazy na slug názvu turnaje.
-- `sources` se berou postupně: každý zdroj přidá `count` hráčů, kteří ještě nepostoupili jinou cestou.
--   {"system": "...", "count": N, "label": "..."}            nejlepší z žebříčku
--   {"system": "...", "count": N, "tour_card": false, ...}    jen hráči bez Tour Card (kvalifikace „zespodu“)
--   {"tour_card_holders": true, "label": "..."}               všichni držitelé Tour Card
-- Když pole není plné, doplní se podle PDC Order of Merit a pak Challenge Tour.
CREATE TABLE pdc_qualification_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    season SMALLINT UNSIGNED NULL,
    rule_key VARCHAR(60) NOT NULL,
    name VARCHAR(120) NOT NULL,
    patterns JSON NOT NULL,
    field_size SMALLINT UNSIGNED NOT NULL,
    sources JSON NOT NULL,
    notes VARCHAR(500) NULL,
    verification_status ENUM('verified', 'unverified', 'incomplete', 'simulated') NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY pdc_qualification_unique (rule_key, season)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO pdc_qualification_rules (season, rule_key, name, patterns, field_size, sources, notes, verification_status) VALUES
(NULL, 'world_championship', 'World Darts Championship', '["^world-darts-championship", "^world-championship"]', 128,
 '[{"system":"pdc_order_of_merit","count":40,"label":"Top 40 PDC Order of Merit"},{"system":"protour_order_of_merit","count":32,"label":"Top 32 ProTour Order of Merit (kdo ještě nepostoupil)"},{"system":"challenge_tour_order_of_merit","count":2,"tour_card":false,"label":"Top 2 Challenge Tour"},{"system":"development_tour_order_of_merit","count":2,"tour_card":false,"label":"Top 2 Development Tour"},{"system":"protour_order_of_merit","count":20,"label":"Kvalifikace držitelů Tour Card (simulováno podle ProTour OoM)"},{"system":"challenge_tour_order_of_merit","count":16,"tour_card":false,"label":"Mezinárodní kvalifikace (simulováno podle Challenge Tour)"},{"system":"development_tour_order_of_merit","count":8,"tour_card":false,"label":"Mezinárodní kvalifikace (simulováno podle Development Tour)"},{"system":"regional_order_of_merit","count":8,"tour_card":false,"label":"Regionální kvalifikace (simulováno)"}]',
 'Top 40 OoM a top 32 ProTour podle pravidel PDC; zbylá místa mají ve skutečnosti mezinárodní a přidružené kvalifikace, hra je simuluje.', 'unverified'),
(NULL, 'world_matchplay', 'World Matchplay', '["^world-matchplay", "^matchplay"]', 32,
 '[{"system":"pdc_order_of_merit","count":16,"label":"Top 16 PDC Order of Merit"},{"system":"protour_order_of_merit","count":16,"label":"Top 16 ProTour Order of Merit (kdo ještě nepostoupil)"}]',
 'Top 16 OoM + 16 nejlepších dalších z ProTour OoM.', 'unverified'),
(NULL, 'world_grand_prix', 'World Grand Prix', '["^world-grand-prix", "^grand-prix"]', 32,
 '[{"system":"pdc_order_of_merit","count":16,"label":"Top 16 PDC Order of Merit"},{"system":"protour_order_of_merit","count":16,"label":"Top 16 ProTour Order of Merit (kdo ještě nepostoupil)"}]',
 'Top 16 OoM + 16 nejlepších dalších z ProTour OoM.', 'unverified'),
(NULL, 'european_championship', 'European Championship', '["^european-championship"]', 32,
 '[{"system":"european_tour_order_of_merit","count":32,"label":"Top 32 European Tour Order of Merit"}]',
 'Top 32 žebříčku European Tour v sezóně.', 'unverified'),
(NULL, 'players_championship_finals', 'Players Championship Finals', '["^players-championship-finals", "^players-finals"]', 64,
 '[{"system":"players_championship_order_of_merit","count":64,"label":"Top 64 Players Championship Order of Merit"}]',
 'Top 64 žebříčku Players Championship v sezóně.', 'unverified'),
(NULL, 'grand_slam', 'Grand Slam of Darts', '["^grand-slam"]', 32,
 '[{"system":"pdc_order_of_merit","count":16,"label":"Top 16 PDC Order of Merit (místo vítězů televizních turnajů)"},{"system":"protour_order_of_merit","count":8,"label":"Top 8 ProTour Order of Merit (kdo ještě nepostoupil)"},{"system":"challenge_tour_order_of_merit","count":4,"tour_card":false,"label":"Top 4 Challenge Tour"},{"system":"development_tour_order_of_merit","count":2,"tour_card":false,"label":"Top 2 Development Tour"},{"system":"regional_order_of_merit","count":2,"tour_card":false,"label":"Kvalifikace (simulováno)"}]',
 'Zjednodušeno: skutečné pole tvoří vítězové a finalisté televizních turnajů a kvalifikace; hra je nahrazuje žebříčky.', 'simulated'),
(NULL, 'uk_open', 'UK Open', '["^uk-open"]', 128,
 '[{"tour_card_holders":true,"label":"Všichni držitelé Tour Card"},{"system":"challenge_tour_order_of_merit","count":16,"tour_card":false,"label":"Challenge Tour (amatérské kvalifikace, simulováno)"}]',
 'Otevřený turnaj pro držitele Tour Card a amatérské kvalifikanty.', 'unverified'),
(NULL, 'world_masters', 'World Masters', '["^world-masters", "^masters-[0-9]"]', 32,
 '[{"system":"pdc_order_of_merit","count":32,"label":"Top 32 PDC Order of Merit"}]',
 'Zjednodušeno na top 32 OoM.', 'simulated'),
(NULL, 'premier_league', 'Premier League Darts', '["^premier-league-darts"]', 8,
 '[{"system":"pdc_order_of_merit","count":8,"label":"Top 8 PDC Order of Merit (místo nominace PDC)"}]',
 'Hráče skutečně nominuje PDC; hra bere top 8 OoM.', 'simulated'),
(NULL, 'world_series_finals', 'World Series of Darts Finals', '["^world-series-of-darts-finals"]', 32,
 '[{"system":"pdc_order_of_merit","count":32,"label":"Top 32 PDC Order of Merit"}]',
 'Zjednodušeno na top 32 OoM.', 'simulated'),
(NULL, 'world_series_event', 'World Series (Masters)', '["-darts-masters"]', 16,
 '[{"system":"pdc_order_of_merit","count":16,"label":"Top 16 PDC Order of Merit"}]',
 'Zjednodušeno: skutečně 8 pozvaných hvězd a 8 místních hráčů.', 'simulated'),
(NULL, 'world_cup', 'World Cup of Darts', '["^world-cup"]', 32,
 '[{"system":"pdc_order_of_merit","count":32,"label":"Top 32 PDC Order of Merit"}]',
 'Zjednodušeno: hraje se jako turnaj jednotlivců.', 'simulated');
