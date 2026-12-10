-- Premier League od sezóny 2027: 10 hráčů, večery 1–15 hraje osm (dva vynechávají, každý 3×),
-- po 15. večeru končí 9. a 10. místo, 16. večer hraje zbylá osmička a čtyři nejlepší jdou na finálový večer (17.).
-- Zdroj: oficiální infografika PDC „Premier League Darts 2027 – New Format“.
-- Sezóna 2026 zůstává ve starém formátu (8 hráčů, 16 večerů, play-off).

-- Nasazení ligy (pořadí hráčů podle nasazení); rozpis večerů se z něj počítá, ale vynechávající hráče z prvního večera vyčíst nejde.
ALTER TABLE career_tournaments ADD COLUMN league_seeds JSON NULL AFTER structure;

INSERT INTO pdc_rules (season, rule_key, value, notes, source_url, verification_status) VALUES
(NULL, 'premier_league_players', '10', 'Hráčů v Premier League (od 2027). Večer hraje osm, dva vynechávají; každý vynechá 3 z prvních 15 večerů.', NULL, 'unverified'),
(2026, 'premier_league_players', '8', 'Premier League 2026: osm hráčů, všichni hrají každý večer.', 'https://en.wikipedia.org/wiki/2026_Premier_League_Darts', 'unverified'),
(NULL, 'premier_league_elimination', '{"after_night": 15, "eliminated": 2}', 'Po 15. večeru končí 9. a 10. místo tabulky; 16. večer hraje zbylá osmička, čtyři nejlepší jdou na finálový večer.', NULL, 'unverified'),
(2026, 'premier_league_elimination', '{"after_night": 0, "eliminated": 0}', 'Premier League 2026 se během ligy nevyřazuje.', 'https://en.wikipedia.org/wiki/2026_Premier_League_Darts', 'unverified');

-- Kvalifikace: 2026 zůstává 8 hráčů, od 2027 deset (top 4 OoM + šest nominací PDC, které hra bere z OoM)
INSERT INTO pdc_qualification_rules (season, rule_key, tier, name, patterns, field_size, sources, notes, verification_status)
SELECT 2026, rule_key, tier, name, patterns, field_size, sources, notes, verification_status
FROM pdc_qualification_rules WHERE rule_key = 'premier_league' AND season IS NULL;

UPDATE pdc_qualification_rules SET field_size = 10,
  sources = '[{"system":"pdc_order_of_merit","count":4,"label":"Top 4 PDC Order of Merit"},{"system":"pdc_order_of_merit","count":6,"label":"Nominace PDC (simulováno: další podle PDC OoM)"}]',
  notes = 'PDC od 2027: deset hráčů, top 4 OoM + nominace PDC.'
WHERE rule_key = 'premier_league' AND season IS NULL;
