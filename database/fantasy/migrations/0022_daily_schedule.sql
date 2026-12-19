-- Denní a týdenní úlohy: pevný čas v pásmu cron_timezone místo intervalu. weekday: 1 = pondělí … 7 = neděle, NULL = každý den.
ALTER TABLE fantasy_sync_schedule
    MODIFY trigger_kind ENUM('INTERVAL', 'DAILY', 'EVENT') NOT NULL DEFAULT 'INTERVAL',
    ADD COLUMN run_at TIME NULL AFTER interval_minutes,
    ADD COLUMN weekday TINYINT UNSIGNED NULL AFTER run_at;

INSERT INTO fantasy_sync_schedule (job_type, label, trigger_kind, interval_minutes, run_at, priority, uses_openai, implemented, sort_order) VALUES
('sync_dartscores', 'Výsledky, statistiky a los (dartscores)', 'DAILY', 1440, '06:00', 2, 0, 1, 75);

-- Placené úlohy: jednou týdně nebo jednou denně, každá jen pro turnaje, kterých se týká
UPDATE fantasy_sync_schedule SET trigger_kind = 'DAILY', run_at = '05:00', weekday = 1 WHERE job_type = 'sync_season_calendar';
UPDATE fantasy_sync_schedule SET trigger_kind = 'DAILY', run_at = '05:10', weekday = 1 WHERE job_type = 'sync_pdc_rankings';
UPDATE fantasy_sync_schedule SET trigger_kind = 'DAILY', run_at = '05:20', weekday = 1 WHERE job_type = 'sync_professional_players';
UPDATE fantasy_sync_schedule SET trigger_kind = 'DAILY', run_at = '06:15', priority = 3 WHERE job_type = 'sync_entry_lists';
UPDATE fantasy_sync_schedule SET trigger_kind = 'DAILY', run_at = '06:30', priority = 3 WHERE job_type = 'verify_pending_results';
UPDATE fantasy_sync_schedule SET trigger_kind = 'DAILY', run_at = '06:45', priority = 5, uses_openai = 0, label = 'Uzavření skončeného turnaje' WHERE job_type = 'verify_completed_tournament';
UPDATE fantasy_sync_schedule SET interval_minutes = 15, label = 'Odhlášení hráčů (2 h před uzávěrkou)' WHERE job_type = 'sync_withdrawals';

-- Nahrazeno denním sběrem z dartscores; ručně spustit jdou dál
UPDATE fantasy_sync_schedule SET enabled = 0 WHERE job_type IN ('sync_upcoming_tournaments', 'sync_tournament_draws', 'sync_active_matches', 'sync_match_statistics');

-- Zdroje kalendáře
INSERT INTO pro_data_sources (code, name, base_url, domains, feed_group, kind, tier, priority, trust_score, license_status, license_notes, automation_allowed, search_enabled, corroborates, provides, api_auth, robots_status, robots_checked_at) VALUES
('pdceurope', 'PDC Europe', 'https://www.pdc-europe.tv', 'www.pdc-europe.tv', 'pdc', 'OFFICIAL', 'PRIMARY', 12, 92, 'UNKNOWN', 'Pořadatel European Tour. Termíny a místa; stránky se automaticky nestahují.', 0, 1, 1, 'calendar', 'NONE', 'bez zákazů (kontrola 2026-12-19)', '2026-12-19 12:00:00'),
('dartsnews', 'Dartsnews.com', 'https://dartsnews.com', 'dartsnews.com', 'dartsnews', 'STATS', 'SECONDARY', 60, 60, 'UNKNOWN', 'Zpravodajský web; jen nezávislé potvrzení kalendáře.', 0, 1, 1, 'calendar', 'NONE', NULL, NULL),
('davesport', 'dave.sport', 'https://dave.sport', 'dave.sport', 'davesport', 'STATS', 'SECONDARY', 61, 55, 'UNKNOWN', 'Přehled termínů a vstupenek; jen nezávislé potvrzení kalendáře.', 0, 1, 1, 'calendar', 'NONE', 'bez zákazu stránek kalendáře (kontrola 2026-12-19)', '2026-12-19 12:00:00');
UPDATE pro_data_sources SET license_notes = 'Kalendář a startovní listiny Pro Tour. Podmínky webu (kontrola 19. 12. 2026) zakazují automatické stahování a vytěžování: čte se jen ručně, do CRONu nepatří.' WHERE code = 'pdpa';
