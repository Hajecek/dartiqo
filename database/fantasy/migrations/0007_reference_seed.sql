-- DARTIQO FANTASY – referenční data (seed). Hodnoty jsou počáteční návrh a musí projít historickou simulací (fáze 8).
-- Žádná sportovní data: hráči, turnaje a výsledky se sem nikdy neseedují.

-- Zdroje dat. Licence PDC / PDPA / DartConnect zatím NEOVĚŘENÉ → automation_allowed = 0, dokud je admin neschválí.
INSERT INTO pro_data_sources (code, name, base_url, kind, trust_score, license_status, license_notes, automation_allowed) VALUES
('pdc', 'Professional Darts Corporation', 'https://www.pdc.tv', 'OFFICIAL', 95, 'UNKNOWN', 'Oficiální zdroj. Podmínky automatizovaného využití je nutné ověřit před zapnutím.', 0),
('pdpa', 'Professional Darts Players Association', 'https://pdpa.co.uk', 'FEDERATION', 90, 'UNKNOWN', 'Kalendář a startovní listiny Pro Tour. Licence neověřena.', 0),
('dartconnect', 'DartConnect', 'https://www.dartconnect.com', 'STATS', 85, 'UNKNOWN', 'Statistiky floor turnajů. Bez ověřeného veřejného API se nepoužívá automaticky.', 0),
('wikipedia', 'Wikipedia', 'https://en.wikipedia.org', 'ENCYCLOPEDIA', 60, 'ALLOWED', 'CC BY-SA 4.0; vhodné pro seznamy hráčů a Order of Merit, ne pro živé výsledky.', 1),
('openai_web_search', 'OpenAI Responses API + Web Search', 'https://api.openai.com', 'AI_SEARCH', 40, 'ALLOWED', 'Sběr podkladů z veřejného webu. Výstup je vždy neověřený, dokud ho nepotvrdí validátor a citované zdroje.', 1),
('admin_manual', 'Ruční zadání administrátorem', NULL, 'MANUAL', 80, 'ALLOWED', 'Každý zásah je v auditu.', 1),
('test_fixture', 'Testovací fixtures (smyšlená data)', NULL, 'FIXTURE', 0, 'ALLOWED', 'Jen pro automatické testy. Nikdy se nezobrazuje jako skutečný výsledek.', 1);

INSERT INTO fantasy_player_categories (code, name, sort_order, rank_from, rank_to, price_min, price_max, score_multiplier) VALUES
('SUPERSTAR', 'Superstar', 1, 1, 8, 25000000, 35000000, 1.00),
('ELITE', 'Elite', 2, 9, 16, 18000000, 25000000, 1.15),
('CHALLENGER', 'Challenger', 3, 17, 32, 12000000, 18000000, 1.30),
('CONTENDER', 'Contender', 4, 33, 64, 6000000, 12000000, 1.50),
('UNDERDOG', 'Underdog', 5, 65, NULL, 3000000, 6000000, 1.75);

INSERT INTO fantasy_roles (code, name, description, effect_json, requires_profile, is_captaincy, sort_order) VALUES
('CAPTAIN', 'Captain', '2× všechny hráčovy fantasy body.', '{"type":"multiply_total","factor":2}', 'BASIC', 1, 1),
('MAXIMUM_HUNTER', 'Maximum Hunter', '+50 % základních bodů za 180.', '{"type":"bonus_events","events":["MAXIMUM_180"],"factor":0.5}', 'ADVANCED', 0, 2),
('FINISHER', 'Finisher', '+50 % základních bodů za checkouty.', '{"type":"bonus_events","events":["CHECKOUT_100_169","CHECKOUT_170"],"factor":0.5}', 'ADVANCED', 0, 3),
('POWER_SCORER', 'Power Scorer', '+50 % bonusových bodů za průměr.', '{"type":"bonus_events","events":["AVERAGE_100","AVERAGE_105","AVERAGE_110"],"factor":0.5}', 'ADVANCED', 0, 4),
('MATCH_WINNER', 'Match Winner', '+50 % bodů za vyhrané zápasy.', '{"type":"bonus_events","events":["MATCH_WIN"],"factor":0.5}', 'BASIC', 0, 5);

INSERT INTO fantasy_chips (code, name, description, effect_json, per_season, requires_profile, sort_order) VALUES
('TRIPLE_CAPTAIN', 'Triple Captain', 'Kapitán získá 3× body místo 2×.', '{"type":"captain_factor","factor":3}', 2, 'BASIC', 1),
('MONEY_BOOST', 'Money Boost', 'Dočasný rozpočet +£10M jen na toto kolo; dočasný hráč nevytváří trvalý kapitál ani zisk.', '{"type":"temporary_budget","amount":10000000}', 2, 'BASIC', 2),
('FREE_PASS', 'Free Pass', 'Obejde limit rotace jednoho hráče; nasazení se zaznamená, historie se neresetuje.', '{"type":"rotation_exempt","players":1}', 3, 'BASIC', 3),
('MAXIMUM_STORM', 'Maximum Storm', 'Dvojnásobné základní body za 180.', '{"type":"event_factor","events":["MAXIMUM_180"],"factor":2}', 2, 'ADVANCED', 4),
('GIANT_KILLER', 'Giant Killer', 'Dvojnásobek základních bodů Underdoga.', '{"type":"category_factor","category":"UNDERDOG","factor":2}', 2, 'BASIC', 5),
('ALL_IN', 'All In', '+25 % celkových kladných bodů týmu.', '{"type":"team_positive_factor","factor":1.25}', 1, 'BASIC', 6);

-- Bodovací profily v1. Pásma průměru se nesčítají; checkout 170 nedostane zároveň bonus 100–169.
-- normalization: body za legy se přepočítají na referenční délku zápasu (best of 11), aby dlouhé zápasy nebyly zvýhodněné.
INSERT INTO fantasy_scoring_rules (code, version, profile, status, notes, rules_json) VALUES
('BASIC', 1, 'BASIC', 'ACTIVE', 'Výchozí profil pro kola bez spolehlivých detailních statistik.',
 '{"events":{"MATCH_WIN":10,"MATCH_LOSS":-3,"LEG_WON":1,"TOURNAMENT_WIN":30,"WALKOVER_WIN":0,"BYE":0},"normalization":{"reference_best_of_legs":11,"set_leg_equivalent":3,"min_factor":0.5,"max_factor":1.5},"major_multiplier":1.5,"order":["base","normalization","role","category","captain","chip","tournament","sum","missions","penalties"],"rounding":{"scale":2,"mode":"HALF_UP"}}'),
('ADVANCED', 1, 'ADVANCED', 'ACTIVE', 'Plný profil; jen kola s rovnoměrným datovým pokrytím statistik.',
 '{"events":{"MATCH_WIN":10,"MATCH_LOSS":-3,"LEG_WON":1,"TOURNAMENT_WIN":30,"WALKOVER_WIN":0,"BYE":0,"MAXIMUM_180":2,"CHECKOUT_100_169":3,"CHECKOUT_170":8,"AVERAGE_100":5,"AVERAGE_105":8,"AVERAGE_110":12,"NINE_DARTER":25},"average_bands":[{"event":"AVERAGE_110","min":110},{"event":"AVERAGE_105","min":105},{"event":"AVERAGE_100","min":100}],"normalization":{"reference_best_of_legs":11,"set_leg_equivalent":3,"min_factor":0.5,"max_factor":1.5,"applies_to":["LEG_WON","MAXIMUM_180","CHECKOUT_100_169"]},"major_multiplier":1.5,"order":["base","normalization","role","category","captain","chip","tournament","sum","missions","penalties"],"rounding":{"scale":2,"mode":"HALF_UP"}}');

INSERT INTO fantasy_achievements (code, name, description, category, xp) VALUES
('CLUB_FOUNDED', 'Founding Father', 'Založil jsi svůj fantasy klub.', 'onboarding', 50),
('FIRST_LINEUP', 'Ready to Play', 'První potvrzená sestava.', 'onboarding', 50),
('GAMEWEEK_CHAMPION', 'Gameweek Champion', 'Vítězství v herním kole.', 'results', 500),
('MONTHLY_CHAMPION', 'Monthly Champion', 'Vítězství v měsíčním žebříčku.', 'results', 1500),
('SEASON_CHAMPION', 'Season Champion', 'Vítězství v celé sezóně.', 'results', 10000),
('FINANCIAL_MASTER', 'Financial Master', 'Nejvyšší realizovaný obchodní zisk sezóny.', 'economy', 1000),
('MAXIMUM_KING', 'Maximum King', 'Nejvíce 180 v sestavě během kola.', 'stats', 300),
('GIANT_KILLER', 'Giant Killer', 'Underdog v sestavě porazil hráče Superstar.', 'stats', 300),
('MASTER_TACTICIAN', 'Master Tactician', 'Všechny taktické role přinesly body v jednom kole.', 'tactics', 400),
('PERFECT_TEAM', 'Perfect Team', 'Všech pět hráčů vyhrálo aspoň jeden zápas.', 'tactics', 400);

INSERT INTO fantasy_settings (setting_key, setting_value) VALUES ('schema_seeded_at', DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:%i:%s'));
