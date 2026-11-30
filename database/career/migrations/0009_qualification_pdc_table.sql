-- Kvalifikace podle tabulky „Qualification and seedings to PDC events via PDC Orders of Merit“
-- (Wikipedia, PDC World Rankings, revize 1331158993 ze 4. 1. 2026). Místa „Other“ (kvalifikace, vítězové TV turnajů,
-- nominace) hra simuluje z žebříčků; Women's Series ve hře není, její místa připadají regionálním kvalifikacím.
-- Zdroj {"random_tour_card": N} = los mezi držiteli Tour Card (kvalifikace držitelů karty), deterministicky ze seedu kariéry.
ALTER TABLE pdc_qualification_rules ADD COLUMN tier VARCHAR(20) NOT NULL DEFAULT 'major' AFTER rule_key;

UPDATE pdc_qualification_rules SET field_size = 128, verification_status = 'unverified',
  sources = '[{"system":"pdc_order_of_merit","count":40,"label":"Top 40 PDC Order of Merit"},{"system":"protour_order_of_merit","count":40,"label":"Top 40 ProTour Order of Merit (kdo ještě nepostoupil)"},{"system":"challenge_tour_order_of_merit","count":3,"tour_card":false,"label":"Top 3 Challenge Tour"},{"system":"development_tour_order_of_merit","count":3,"tour_card":false,"label":"Top 3 Development Tour"},{"system":"protour_order_of_merit","count":12,"label":"Kvalifikace držitelů Tour Card (simulováno podle ProTour OoM)"},{"system":"challenge_tour_order_of_merit","count":12,"tour_card":false,"label":"Mezinárodní kvalifikace (simulováno podle Challenge Tour)"},{"system":"development_tour_order_of_merit","count":10,"tour_card":false,"label":"Mezinárodní kvalifikace (simulováno podle Development Tour)"},{"system":"regional_order_of_merit","count":8,"tour_card":false,"label":"Regionální kvalifikace (simulováno, místo Women''s Series)"}]',
  notes = 'PDC: 40 OoM + 40 ProTour + 3 Challenge + 3 Development + 3 Women''s Series + 39 kvalifikantů. Kvalifikanty hra simuluje z žebříčků.'
WHERE rule_key = 'world_championship';

UPDATE pdc_qualification_rules SET field_size = 32, verification_status = 'unverified',
  sources = '[{"system":"pdc_order_of_merit","count":24,"label":"Top 24 PDC Order of Merit"},{"system":"protour_order_of_merit","count":8,"label":"8 postupujících z předkola (simulováno: další nejlepší podle ProTour OoM)"}]',
  notes = 'PDC: top 24 OoM přímo, hráči 25.–128. a nejlepší ze sekundárních tour hrají předkolo o 8 míst. Předkolo hra nehraje, postupující bere z ProTour OoM.'
WHERE rule_key = 'world_masters';

UPDATE pdc_qualification_rules SET field_size = 160, verification_status = 'unverified',
  sources = '[{"tour_card_holders":true,"label":"Všichni držitelé Tour Card"},{"system":"challenge_tour_order_of_merit","count":8,"tour_card":false,"label":"Top 8 Challenge Tour"},{"system":"development_tour_order_of_merit","count":8,"tour_card":false,"label":"Top 8 Development Tour"},{"system":"regional_order_of_merit","count":16,"tour_card":false,"label":"16 amatérských kvalifikantů (simulováno)"}]',
  notes = 'PDC: všichni držitelé Tour Card + 8 Challenge + 8 Development + 16 amatérských kvalifikantů.'
WHERE rule_key = 'uk_open';

UPDATE pdc_qualification_rules SET field_size = 32, verification_status = 'simulated',
  sources = '[{"system":"pdc_order_of_merit","count":29,"label":"Vítězové a finalisté televizních turnajů (simulováno podle PDC OoM)"},{"system":"challenge_tour_order_of_merit","count":1,"tour_card":false,"label":"Vítěz Challenge Tour"},{"system":"development_tour_order_of_merit","count":1,"tour_card":false,"label":"Vítěz Development Tour"},{"system":"regional_order_of_merit","count":1,"tour_card":false,"label":"Kvalifikant (simulováno, místo Women''s Series)"}]',
  notes = 'PDC: 1 Challenge + 1 Development + 1 Women''s Series + vítězové a finalisté televizních turnajů a kvalifikace. Hra je nahrazuje pořadím v PDC OoM.'
WHERE rule_key = 'grand_slam';

UPDATE pdc_qualification_rules SET verification_status = 'simulated',
  sources = '[{"system":"pdc_order_of_merit","count":4,"label":"Top 4 PDC Order of Merit"},{"system":"pdc_order_of_merit","count":4,"label":"Nominace PDC (simulováno: další podle PDC OoM)"}]',
  notes = 'PDC: top 4 OoM + 4 hráči nominovaní PDC.'
WHERE rule_key = 'premier_league';

UPDATE pdc_qualification_rules SET
  notes = 'PDC: top 8 World Series Order of Merit + 24 pozvaných. Hra World Series OoM nevede, bere PDC OoM.'
WHERE rule_key = 'world_series_finals';

INSERT INTO pdc_qualification_rules (season, rule_key, tier, name, patterns, field_size, sources, notes, verification_status) VALUES
(NULL, 'european_tour_event', 'european', 'European Tour', '[".*"]', 48,
 '[{"system":"pdc_order_of_merit","count":16,"label":"Top 16 PDC Order of Merit (nasazení)"},{"system":"protour_order_of_merit","count":16,"label":"Top 16 ProTour Order of Merit (kdo ještě nepostoupil)"},{"random_tour_card":16,"label":"Kvalifikace držitelů Tour Card a domácích hráčů (simulováno losem)"}]',
 'PDC: top 16 OoM (nasazení) + top 16 ProTour + 16 z kvalifikací. Přihlášený hráč s Tour Card bere jedno z kvalifikačních míst.', 'unverified');
