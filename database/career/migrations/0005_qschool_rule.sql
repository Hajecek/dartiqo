-- Q-School doplní Tour Card do 128, ale vždy rozdá aspoň několik karet (herní pravidlo, ne PDC).
INSERT INTO pdc_rules (season, rule_key, value, notes, source_url, verification_status) VALUES
(NULL, 'qschool_min_cards', '8', 'Q-School rozdá aspoň tolik karet, i když je 128 karet obsazeno (herní zjednodušení).', NULL, 'simulated');
UPDATE pdc_rules SET notes = 'Strop karet z Q-School, když je volných míst hodně.' WHERE rule_key = 'qschool_cards' AND season IS NULL;
