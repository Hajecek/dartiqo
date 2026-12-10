-- Premier League od 2027 (10 hráčů): výplaty za 9. a 10. místo. PDC tabulku pro 2027 zatím nezveřejnilo
-- a tabulka 2026 končí 8. místem (5.–8.: £95k, £90k, £85k, £80k). Odhad pokračuje krokem £5 000.
-- Doplní se jen klíče, které prize money turnaje nemá; oficiální částky z katalogu mají přednost.
INSERT INTO pdc_rules (season, rule_key, value, notes, source_url, verification_status) VALUES
(NULL, 'premier_league_extra_place_prizes', '{"ninth": 75000, "tenth": 70000}',
 'Odhad výplat za 9. a 10. místo Premier League (od 2027), dokud PDC nezveřejní oficiální tabulku: pokračování kroku £5 000 z tabulky 2026.',
 NULL, 'simulated');
