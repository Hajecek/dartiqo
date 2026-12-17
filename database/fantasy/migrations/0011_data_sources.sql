-- DARTIQO FANTASY – registr datových zdrojů, priority, plánovač, cache, citace a tajné klíče.
--
-- Pojmy:
--  * tier: PRIMARY (PDC, PDPA, DartConnect) / SECONDARY (doplnění a kontrola) / INTERNAL (OpenAI, admin, fixtures).
--  * search_enabled: doména smí být ve filtru OpenAI web search. Nové sekundární zdroje jsou vypnuté,
--    dokud administrátor neověří podmínky užití (licence se tu NEschvaluje automaticky).
--  * automation_allowed: smí běžet přímý strukturovaný adaptér (API, feed). Vyžaduje ověřenou licenci.
--  * feed_group: weby se stejným datovým feedem (Flashscore, Livesport, Darts24 = Livesport) jsou JEDEN zdroj
--    pro ověření shodou. corroborates = výsledky z tohoto zdroje se smí počítat do ověření shodou.

ALTER TABLE pro_data_sources
    ADD COLUMN tier ENUM('PRIMARY', 'SECONDARY', 'INTERNAL') NOT NULL DEFAULT 'INTERNAL' AFTER kind,
    ADD COLUMN priority SMALLINT UNSIGNED NOT NULL DEFAULT 100 AFTER tier,
    ADD COLUMN domains VARCHAR(500) NULL AFTER base_url,
    ADD COLUMN feed_group VARCHAR(48) NULL AFTER domains,
    ADD COLUMN search_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER automation_allowed,
    ADD COLUMN corroborates TINYINT(1) NOT NULL DEFAULT 0 AFTER search_enabled,
    ADD COLUMN provides VARCHAR(500) NULL AFTER corroborates,
    ADD COLUMN api_base_url VARCHAR(255) NULL AFTER provides,
    ADD COLUMN api_auth ENUM('NONE', 'API_KEY', 'LOGIN', 'LICENSED') NULL AFTER api_base_url,
    ADD COLUMN robots_status VARCHAR(160) NULL AFTER api_auth,
    ADD COLUMN robots_checked_at DATETIME NULL AFTER robots_status,
    ADD COLUMN availability ENUM('UNKNOWN', 'OK', 'DEGRADED', 'DOWN') NOT NULL DEFAULT 'UNKNOWN' AFTER robots_checked_at,
    ADD COLUMN last_success_at DATETIME NULL AFTER availability,
    ADD COLUMN last_failure_at DATETIME NULL AFTER last_success_at,
    ADD COLUMN last_error VARCHAR(500) NULL AFTER last_failure_at,
    ADD COLUMN success_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER last_error,
    ADD COLUMN failure_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER success_count,
    ADD KEY pro_data_sources_tier_idx (tier, priority);

UPDATE pro_data_sources SET tier = 'PRIMARY', priority = 10, domains = 'www.pdc.tv', feed_group = 'pdc', search_enabled = 1, corroborates = 1,
    provides = 'calendar,rankings,tour_cards,entry_lists,withdrawals,draws,results,prize_money,formats,announcements',
    robots_status = 'GPTBot blokován, OAI-SearchBot povolen (kontrola 2026-12-17)', robots_checked_at = '2026-12-17 10:00:00'
WHERE code = 'pdc';
UPDATE pro_data_sources SET tier = 'PRIMARY', priority = 20, domains = 'pdpa.co.uk', feed_group = 'pdpa', search_enabled = 1, corroborates = 1,
    provides = 'calendar,venues,registration_deadlines,qualifiers,formats,prize_money,entry_lists',
    robots_status = 'bez omezení AI crawlerů (kontrola 2026-12-17)', robots_checked_at = '2026-12-17 10:00:00'
WHERE code = 'pdpa';
UPDATE pro_data_sources SET tier = 'PRIMARY', priority = 30, domains = 'dartconnect.com', feed_group = 'dartconnect', search_enabled = 1, corroborates = 1,
    provides = 'entry_lists,draws,results,statistics,match_reports', api_base_url = 'https://public-api.dartconnect.com', api_auth = 'LOGIN',
    robots_status = 'tv.dartconnect.com bez omezení; public-api vyžaduje přihlášení (kontrola 2026-12-17)', robots_checked_at = '2026-12-17 10:00:00'
WHERE code = 'dartconnect';
UPDATE pro_data_sources SET tier = 'SECONDARY', priority = 90, domains = 'en.wikipedia.org', feed_group = 'wikipedia', search_enabled = 1, corroborates = 0,
    provides = 'players,rankings_history,tournament_history'
WHERE code = 'wikipedia';
UPDATE pro_data_sources SET tier = 'INTERNAL', priority = 200 WHERE code IN ('openai_web_search', 'admin_manual', 'test_fixture');

INSERT INTO pro_data_sources (code, name, base_url, domains, feed_group, kind, tier, priority, trust_score, license_status, license_notes, automation_allowed, search_enabled, corroborates, provides, robots_status, robots_checked_at) VALUES
('dartsorakel', 'Darts Orakel', 'https://dartsorakel.com', 'dartsorakel.com', 'dartsorakel', 'STATS', 'SECONDARY', 40, 70, 'UNKNOWN', 'Statistiky a forma hráčů. Podmínky komerčního využití neověřeny.', 0, 1, 1, 'player_stats,form,averages,head_to_head,results', 'bez omezení AI crawlerů; titulní stránka vrací 403 pro skripty (kontrola 2026-12-17)', '2026-12-17 10:00:00'),
('dartsdatabase', 'Darts Database', 'https://www.dartsdatabase.co.uk', 'dartsdatabase.co.uk', 'dartsdatabase', 'STATS', 'SECONDARY', 45, 70, 'UNKNOWN', 'Historické výsledky a turnaje. Podmínky komerčního využití neověřeny.', 0, 1, 1, 'results,history,players', 'GPTBot blokován, OAI-SearchBot povolen (kontrola 2026-12-17)', '2026-12-17 10:00:00'),
('flashscore', 'Flashscore', 'https://www.flashscore.com/darts/', 'flashscore.com', 'livesport', 'STATS', 'SECONDARY', 50, 65, 'UNKNOWN', 'Livesport feed. Podmínky užití neověřeny, zapnout až po jejich kontrole.', 0, 0, 1, 'results,fixtures,draws,live_scores', 'řada AI crawlerů blokována (kontrola 2026-12-17)', '2026-12-17 10:00:00'),
('livesport', 'Livesport.cz', 'https://www.livesport.cz/sipky/', 'livesport.cz', 'livesport', 'STATS', 'SECONDARY', 51, 65, 'UNKNOWN', 'Stejný feed jako Flashscore (Livesport).', 0, 0, 1, 'results,fixtures,draws', 'řada AI crawlerů blokována (kontrola 2026-12-17)', '2026-12-17 10:00:00'),
('darts24', 'Darts24', 'https://www.darts24.com', 'darts24.com', 'livesport', 'STATS', 'SECONDARY', 52, 60, 'UNKNOWN', 'Stejný feed jako Flashscore (Livesport).', 0, 0, 1, 'results,fixtures,draws', 'bez omezení (kontrola 2026-12-17)', '2026-12-17 10:00:00'),
('mastercaller', 'Mastercaller', 'https://mastercaller.com', 'mastercaller.com', 'mastercaller', 'ENCYCLOPEDIA', 'SECONDARY', 60, 65, 'UNKNOWN', 'Historické turnaje a profily hráčů.', 0, 0, 1, 'history,players,rankings_history,winners', 'robots.txt neexistuje (kontrola 2026-12-17)', '2026-12-17 10:00:00'),
('dartsrankings', 'Darts Rankings', 'https://www.dartsrankings.com', 'dartsrankings.com', 'dartsrankings', 'STATS', 'SECONDARY', 70, 55, 'UNKNOWN', 'Přepočty Order of Merit (odvozené od PDC), proto se nepočítá do ověření výsledků.', 0, 0, 0, 'rankings,rankings_history', 'robots.txt neexistuje (kontrola 2026-12-17)', '2026-12-17 10:00:00'),
('darters', 'Darters', 'https://darters.org', 'darters.org', 'darters', 'STATS', 'SECONDARY', 80, 50, 'UNKNOWN', 'Doplňkový kalendář.', 0, 0, 0, 'calendar,categories', 'bez omezení (kontrola 2026-12-17)', '2026-12-17 10:00:00');

-- Matice priorit zdrojů podle typu údaje (nižší rank = vyšší priorita). Editovatelná z administrace.
CREATE TABLE fantasy_source_priorities (
    data_type VARCHAR(40) NOT NULL,
    source_code VARCHAR(48) NOT NULL,
    rank_order TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (data_type, source_code),
    KEY fantasy_source_priorities_rank_idx (data_type, rank_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO fantasy_source_priorities (data_type, source_code, rank_order) VALUES
('calendar', 'pdpa', 1), ('calendar', 'pdc', 2), ('calendar', 'darters', 3),
('venues', 'pdpa', 1), ('venues', 'pdc', 2),
('schedule_changes', 'pdc', 1), ('schedule_changes', 'pdpa', 1), ('schedule_changes', 'flashscore', 3),
('rankings', 'pdc', 1), ('rankings', 'dartsrankings', 2), ('rankings', 'wikipedia', 3),
('tour_cards', 'pdc', 1), ('tour_cards', 'pdpa', 2), ('tour_cards', 'wikipedia', 3),
('entry_lists', 'pdc', 1), ('entry_lists', 'pdpa', 2), ('entry_lists', 'dartconnect', 2),
('withdrawals', 'pdc', 1), ('withdrawals', 'pdpa', 2),
('draws', 'pdc', 1), ('draws', 'dartconnect', 2),
('results', 'dartconnect', 1), ('results', 'pdc', 2), ('results', 'flashscore', 3), ('results', 'dartsdatabase', 4), ('results', 'dartsorakel', 4),
('major_results', 'pdc', 1), ('major_results', 'dartconnect', 2), ('major_results', 'flashscore', 3),
('statistics', 'dartconnect', 1), ('statistics', 'pdc', 2), ('statistics', 'dartsorakel', 3), ('statistics', 'flashscore', 3),
('nine_darters', 'dartconnect', 1), ('nine_darters', 'pdc', 1),
('prize_money', 'pdc', 1), ('prize_money', 'pdpa', 2),
('history', 'mastercaller', 1), ('history', 'dartsdatabase', 2),
('form', 'dartsorakel', 2);

-- Normalizované citace: odkud přesně údaj pochází (URL získaná z web search nebo API, nikdy odhadem).
CREATE TABLE pro_source_citations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    entity_type ENUM('TOURNAMENT', 'ENTRY', 'MATCH', 'RANKING', 'PLAYER') NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    import_id BIGINT UNSIGNED NULL,
    url VARCHAR(1000) NOT NULL,
    url_hash CHAR(64) NOT NULL,
    domain VARCHAR(190) NOT NULL,
    source_id INT UNSIGNED NULL,
    source_tier ENUM('PRIMARY', 'SECONDARY', 'INTERNAL') NULL,
    is_official TINYINT(1) NOT NULL DEFAULT 0,
    retrieved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    published_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY pro_source_citations_uq (entity_type, entity_id, import_id, url_hash),
    KEY pro_source_citations_entity_idx (entity_type, entity_id),
    KEY pro_source_citations_source_idx (source_id, retrieved_at),
    CONSTRAINT pro_source_citations_source_fk FOREIGN KEY (source_id) REFERENCES pro_data_sources (id),
    CONSTRAINT pro_source_citations_import_fk FOREIGN KEY (import_id) REFERENCES pro_data_imports (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Způsob a čas ověření zápasu
ALTER TABLE pro_matches
    ADD COLUMN verification_method ENUM('OFFICIAL_SOURCE', 'CORROBORATED', 'ADMIN') NULL AFTER verification_status,
    ADD COLUMN verified_at DATETIME NULL AFTER verification_method;

-- Rozšířené statistiky (DartConnect) a seznam chybějících polí (NULL ≠ 0)
ALTER TABLE pro_match_statistics
    ADD COLUMN scores_140_plus SMALLINT UNSIGNED NULL AFTER maximums_180,
    ADD COLUMN scores_100_plus SMALLINT UNSIGNED NULL AFTER scores_140_plus,
    ADD COLUMN missing_fields VARCHAR(400) NULL AFTER coverage;

-- Kalendář: uzávěrka registrace, vhodnost pro hlavní Fantasy, aktuálnost dat
ALTER TABLE pro_tournaments
    ADD COLUMN registration_deadline DATE NULL AFTER end_date,
    ADD COLUMN format_notes VARCHAR(255) NULL AFTER format_type,
    ADD COLUMN fantasy_eligible TINYINT(1) NULL AFTER is_ranking,
    ADD COLUMN last_synced_at DATETIME NULL AFTER revision,
    ADD COLUMN data_stale TINYINT(1) NOT NULL DEFAULT 0 AFTER last_synced_at,
    ADD COLUMN draw_published TINYINT(1) NOT NULL DEFAULT 0 AFTER data_stale;

ALTER TABLE pro_tournament_entries
    ADD COLUMN last_verified_at DATETIME NULL AFTER verification_status;

-- Snímky žebříčků: shoda pořadí ze dvou nezávislých zdrojů nebo oficiální citace = VERIFIED
CREATE TABLE pro_ranking_snapshots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ranking_system VARCHAR(48) NOT NULL,
    as_of DATE NOT NULL,
    positions_hash CHAR(64) NOT NULL,
    entries INT UNSIGNED NOT NULL,
    import_id BIGINT UNSIGNED NULL,
    feed_groups VARCHAR(255) NULL,
    has_official_source TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY pro_ranking_snapshots_idx (ranking_system, as_of, positions_hash),
    CONSTRAINT pro_ranking_snapshots_import_fk FOREIGN KEY (import_id) REFERENCES pro_data_imports (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Harmonogram CRON úloh (intervaly editovatelné z administrace)
CREATE TABLE fantasy_sync_schedule (
    job_type VARCHAR(48) NOT NULL,
    label VARCHAR(160) NOT NULL,
    trigger_kind ENUM('INTERVAL', 'EVENT') NOT NULL DEFAULT 'INTERVAL',
    interval_minutes INT UNSIGNED NOT NULL DEFAULT 1440,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    priority TINYINT UNSIGNED NOT NULL DEFAULT 5,
    uses_openai TINYINT(1) NOT NULL DEFAULT 1,
    -- 0 = handler patří do pozdější fáze (bodování, žebříčky, ceny); úloha se zapíše jako SKIPPED
    implemented TINYINT(1) NOT NULL DEFAULT 1,
    last_enqueued_at DATETIME NULL,
    last_run_at DATETIME NULL,
    last_status VARCHAR(16) NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (job_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO fantasy_sync_schedule (job_type, label, trigger_kind, interval_minutes, priority, uses_openai, implemented, sort_order) VALUES
('sync_season_calendar', 'Kalendář sezóny (PDPA, kontrola PDC)', 'INTERVAL', 1440, 5, 1, 1, 10),
('sync_professional_players', 'Profesionální hráči a Tour Card', 'INTERVAL', 1440, 6, 1, 1, 20),
('sync_pdc_rankings', 'Žebříčky PDC (Order of Merit)', 'INTERVAL', 1440, 5, 1, 1, 30),
('sync_upcoming_tournaments', 'Nadcházející turnaje (termíny, změny)', 'INTERVAL', 360, 5, 1, 1, 40),
('sync_entry_lists', 'Startovní listiny (před turnajem)', 'INTERVAL', 360, 3, 1, 1, 50),
('sync_withdrawals', 'Odhlášení hráčů (před turnajem)', 'INTERVAL', 60, 3, 1, 1, 60),
('sync_tournament_draws', 'Losování a pavouk (před turnajem)', 'INTERVAL', 30, 2, 1, 1, 70),
('sync_active_matches', 'Probíhající zápasy (během turnaje)', 'INTERVAL', 15, 1, 1, 1, 80),
('sync_match_statistics', 'Statistiky dokončených zápasů', 'EVENT', 0, 2, 1, 1, 90),
('verify_pending_results', 'Ověření PROVISIONAL výsledků', 'INTERVAL', 30, 2, 1, 1, 100),
('verify_completed_tournament', 'Kontrola dokončeného turnaje', 'EVENT', 0, 2, 1, 1, 110),
('calculate_fantasy_points', 'Výpočet fantasy bodů', 'EVENT', 0, 1, 0, 0, 120),
('update_leaderboards', 'Aktualizace žebříčků manažerů', 'EVENT', 0, 1, 0, 0, 130),
('settle_gameweek', 'Uzavření herního kola', 'EVENT', 0, 1, 0, 0, 140),
('update_player_prices', 'Aktualizace cen hráčů', 'EVENT', 0, 3, 0, 0, 150);

-- Cache odpovědí poskytovatelů: stejný dotaz v okně TTL se nezaplatí dvakrát (deduplikace)
CREATE TABLE fantasy_data_cache (
    cache_key CHAR(64) NOT NULL,
    operation VARCHAR(48) NOT NULL,
    model VARCHAR(64) NULL,
    response_json LONGTEXT NOT NULL,
    citations_json LONGTEXT NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (cache_key),
    KEY fantasy_data_cache_exp_idx (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tajné klíče (OpenAI, DartConnect) šifrované AES-256-GCM klíčem FANTASY_SECRETS_KEY z prostředí serveru.
-- Hodnota se nikdy nevrací do frontendu, administrace vidí jen poslední 4 znaky.
CREATE TABLE fantasy_secrets (
    name VARCHAR(48) NOT NULL,
    ciphertext TEXT NOT NULL,
    nonce VARCHAR(32) NOT NULL,
    tag VARCHAR(32) NOT NULL,
    hint VARCHAR(8) NOT NULL,
    updated_by_user_id BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Upozornění pro administrátory (rozpočet, mrtvé úlohy, konflikty dat). Žádný odkaz do hlavní DB.
CREATE TABLE fantasy_admin_alerts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    level ENUM('INFO', 'WARN', 'ERROR') NOT NULL DEFAULT 'WARN',
    code VARCHAR(48) NOT NULL,
    message VARCHAR(500) NOT NULL,
    dedupe_key VARCHAR(96) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at DATETIME NULL,
    acknowledged_by_user_id BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_admin_alerts_dedupe_uq (dedupe_key),
    KEY fantasy_admin_alerts_open_idx (acknowledged_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
