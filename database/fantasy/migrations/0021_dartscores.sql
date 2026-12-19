-- dartscores.co.uk (All Things Darts): celé pavouky včetně Players Championship od prvního kola, statistiky a průběh legů.
-- robots.txt i podmínky zkontrolované 19. 12. 2026: /events a /api nejsou zakázané, podmínky automatické čtení neomezují.
INSERT INTO pro_data_sources (code, name, base_url, domains, feed_group, kind, tier, priority, trust_score, license_status, license_notes, automation_allowed, search_enabled, corroborates, provides, api_auth, robots_status, robots_checked_at) VALUES
('dartscores', 'Dartscores.co.uk', 'https://dartscores.co.uk', 'dartscores.co.uk', 'dartscores', 'STATS', 'SECONDARY', 30, 80, 'UNKNOWN',
 'Podmínky (19. 12. 2026) ani robots.txt automatické čtení nezakazují, výslovné svolení k dalšímu šíření ale chybí – před veřejným spuštěním si ho vyžádat. Stahovat nejvýš 1 požadavek za sekundu.',
 1, 1, 1, 'results,major_results,statistics', 'NONE', '/events a /api povolené (kontrola 2026-12-19)', '2026-12-19 12:00:00');

INSERT INTO fantasy_source_priorities (data_type, source_code, rank_order) VALUES
('results', 'dartscores', 2), ('major_results', 'dartscores', 2), ('statistics', 'dartscores', 2);

-- DartConnect: podmínky zakazují automatické čtení i šíření dat bez písemného svolení, web search na něj nesmí mířit.
UPDATE pro_data_sources SET license_status = 'FORBIDDEN', search_enabled = 0,
    license_notes = 'Podmínky (kontrola 19. 12. 2026) zakazují automatické čtení, stahování i šíření dat bez písemného svolení. Použít jen s licencí (API token).' WHERE code = 'dartconnect';
-- Wikipedie se jako zdroj výsledků nepoužívá (rozhodnutí provozovatele 19. 12. 2026).
UPDATE pro_data_sources SET search_enabled = 0 WHERE code = 'wikipedia';
UPDATE pro_data_sources SET automation_allowed = 1, search_enabled = 1, provides = 'results,major_results,history,players,rankings_history,winners', robots_status = 'bez zákazů (kontrola 2026-12-19)', robots_checked_at = '2026-12-19 12:00:00' WHERE code = 'mastercaller';
