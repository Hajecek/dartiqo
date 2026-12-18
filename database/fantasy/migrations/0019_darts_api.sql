-- Darts API (dartsapi.com): placené / bezplatné JSON API s výsledky, statistikami zápasů a Order of Merit.
-- Podmínky (verze 1.2 z 16. 10. 2026, bod 5) dovolují použití ve vlastních produktech včetně komerčních, ukládání i zobrazení
-- uživatelům; zakazují hromadné přeprodávání dat a vložení klíče do mobilní aplikace – klíč proto zná jen server.
INSERT INTO pro_data_sources (code, name, base_url, domains, feed_group, kind, tier, priority, trust_score, license_status, license_notes, automation_allowed, search_enabled, corroborates, provides, api_base_url, api_auth, robots_status, robots_checked_at) VALUES
('dartsapi', 'Darts API', 'https://dartsapi.com', 'dartsapi.com', 'dartsapi', 'STATS', 'PRIMARY', 25, 85, 'ALLOWED',
 'Podmínky dartsapi.com v1.2 (16. 10. 2026), bod 5: použití ve vlastním produktu i komerčně, ukládání a zobrazení uživatelům povolené; bez hromadného přeprodeje. Klíč jen na serveru.',
 1, 1, 1, 'rankings,results,statistics', 'https://api.dartsapi.com', 'API_KEY', 'API s klíčem; web se nestahuje (kontrola 2026-12-18)', '2026-12-18 16:00:00');

INSERT INTO fantasy_source_priorities (data_type, source_code, rank_order) VALUES
('results', 'dartsapi', 1), ('major_results', 'dartsapi', 1), ('statistics', 'dartsapi', 1), ('rankings', 'dartsapi', 1);
