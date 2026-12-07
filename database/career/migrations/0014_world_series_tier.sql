-- World Series of Darts (Nordic, US, Bahrain … Darts Masters) nejsou majory: vlastní úroveň, pořád na pozvánku.
-- Finále World Series zůstává major.
ALTER TABLE career_tournaments MODIFY tier ENUM('amateur', 'regional', 'qschool', 'development', 'challenge', 'protour', 'european', 'major', 'world_series', 'womens', 'other') NOT NULL;

UPDATE career_tournaments
SET tier = 'world_series'
WHERE tier = 'major'
  AND (category LIKE '%world_series%' OR name LIKE '%Darts Masters%')
  AND name NOT LIKE '%Finals%';

UPDATE pdc_qualification_rules SET tier = 'world_series' WHERE rule_key = 'world_series_event';

-- Dřívější „Vítěz majoru“ za turnaj World Series zmizí, titul zůstává.
DELETE a FROM career_achievements a
JOIN career_tournaments t ON t.id = a.career_tournament_id
WHERE a.type = 'major' AND t.tier = 'world_series';
