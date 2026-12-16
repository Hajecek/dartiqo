-- Tournament Hub + DartRadar AI. Vlastní DB (dartiqo_tournaments), uživatelé zůstávají v hlavní DB
-- a odkazuje se na ně jen číslem users.id (bez cizích klíčů napříč DB).

CREATE TABLE IF NOT EXISTS tournament_organizers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    name_normalized VARCHAR(190) NOT NULL,
    website_url VARCHAR(500) NULL,
    contact_public VARCHAR(190) NULL,
    country_code CHAR(2) NULL,
    -- ověřený organizátor (users.id v hlavní DB) po schváleném claimu
    verified_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_org_name (name_normalized, country_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournaments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    title VARCHAR(190) NOT NULL,
    title_normalized VARCHAR(190) NOT NULL,
    description TEXT NULL,
    dart_type ENUM('STEEL','SOFT','BOTH','UNKNOWN') NOT NULL DEFAULT 'UNKNOWN',
    category VARCHAR(32) NULL,
    game_format VARCHAR(190) NULL,
    rules TEXT NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    start_time TIME NULL,
    registration_time TIME NULL,
    registration_deadline DATETIME NULL,
    timezone VARCHAR(48) NOT NULL DEFAULT 'Europe/Prague',
    country_code CHAR(2) NULL,
    region VARCHAR(96) NULL,
    district VARCHAR(96) NULL,
    city VARCHAR(96) NULL,
    city_normalized VARCHAR(96) NULL,
    venue_name VARCHAR(190) NULL,
    venue_normalized VARCHAR(190) NULL,
    street VARCHAR(190) NULL,
    postal_code VARCHAR(16) NULL,
    lat DECIMAL(9,6) NULL,
    lng DECIMAL(9,6) NULL,
    -- venue = přesné místo, address = adresa, city = jen střed města, none = bez polohy
    geo_precision ENUM('venue','address','city','none') NOT NULL DEFAULT 'none',
    organizer_id BIGINT UNSIGNED NULL,
    organizer_name VARCHAR(190) NULL,
    website_url VARCHAR(500) NULL,
    contact_public VARCHAR(190) NULL,
    registration_url VARCHAR(500) NULL,
    entry_fee DECIMAL(10,2) NULL,
    currency CHAR(3) NULL,
    max_players INT UNSIGNED NULL,
    prize_money VARCHAR(190) NULL,
    -- open = veřejný, qualified = jen kvalifikovaní, invite = na pozvání
    availability ENUM('open','qualified','invite','unknown') NOT NULL DEFAULT 'unknown',
    status ENUM('discovered','processing','pending_review','verified','published','updated','postponed','cancelled','rejected','archived') NOT NULL DEFAULT 'discovered',
    verification_status ENUM('unverified','auto_verified','admin_verified','organizer_verified','conflict') NOT NULL DEFAULT 'unverified',
    import_method ENUM('provider','known_source','manual_admin','user_submission','poster_scan','organizer') NOT NULL DEFAULT 'provider',
    primary_source_url VARCHAR(500) NULL,
    primary_source_type VARCHAR(24) NULL,
    source_trust TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ai_confidence DECIMAL(4,3) NULL,
    status_reason VARCHAR(255) NULL,
    poster_path VARCHAR(255) NULL,
    -- údaje potvrzené organizátorem nebo adminem: automatický import je nepřepíše
    locked_fields JSON NULL,
    claimed_by_user_id BIGINT UNSIGNED NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    is_test TINYINT(1) NOT NULL DEFAULT 0,
    discovered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_checked_at DATETIME NULL,
    last_changed_at DATETIME NULL,
    published_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tournament_uuid (uuid),
    KEY idx_t_status_date (status, start_date),
    KEY idx_t_country_date (country_code, start_date),
    KEY idx_t_city_date (city_normalized, start_date),
    KEY idx_t_type_date (dart_type, start_date),
    KEY idx_t_geo (lat, lng),
    KEY idx_t_dedupe (start_date, city_normalized, title_normalized),
    KEY idx_t_published (published_at),
    KEY idx_t_organizer (organizer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Známé zdroje, které se pravidelně kontrolují (weby, kalendáře, RSS, FB stránky).
CREATE TABLE IF NOT EXISTS tournament_sources (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    url VARCHAR(500) NOT NULL,
    url_hash CHAR(64) NOT NULL,
    -- website | calendar | rss | facebook_page | organization | other
    source_type VARCHAR(24) NOT NULL DEFAULT 'website',
    -- provider, který zdroj zpracovává: website_import | calendar_import | rss_import
    provider VARCHAR(48) NOT NULL DEFAULT 'website_import',
    country_code CHAR(2) NULL,
    trust TINYINT UNSIGNED NOT NULL DEFAULT 50,
    -- pending = čeká na ověření, active, paused, failed, blocked (robots/podmínky)
    status ENUM('pending','active','paused','failed','blocked') NOT NULL DEFAULT 'pending',
    verification_note VARCHAR(500) NULL,
    structured_url VARCHAR(500) NULL,
    structured_kind VARCHAR(16) NULL,
    content_hash CHAR(64) NULL,
    etag VARCHAR(190) NULL,
    last_modified VARCHAR(64) NULL,
    discovered_by VARCHAR(48) NULL,
    last_checked_at DATETIME NULL,
    last_success_at DATETIME NULL,
    last_error VARCHAR(500) NULL,
    failures INT UNSIGNED NOT NULL DEFAULT 0,
    tournaments_found INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_source_url (url_hash),
    KEY idx_source_status (status, last_checked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Každý odkaz, kde byl turnaj nalezen, a fakta, která z něj vyšla (bez kopie cizího textu).
CREATE TABLE IF NOT EXISTS tournament_source_links (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id BIGINT UNSIGNED NOT NULL,
    source_id BIGINT UNSIGNED NULL,
    url VARCHAR(500) NOT NULL,
    url_normalized VARCHAR(500) NOT NULL,
    url_hash CHAR(64) NOT NULL,
    source_type VARCHAR(24) NOT NULL,
    provider VARCHAR(48) NOT NULL,
    external_id VARCHAR(190) NULL,
    facts JSON NULL,
    facts_hash CHAR(64) NULL,
    confidence DECIMAL(4,3) NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_link_url (tournament_id, url_hash),
    KEY idx_link_hash (url_hash),
    KEY idx_link_external (provider, external_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Plán vyhledávacích dotazů s rotací (nejdéle nespuštěný jde první).
CREATE TABLE IF NOT EXISTS tournament_search_queries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    query VARCHAR(255) NOT NULL,
    query_hash CHAR(64) NOT NULL,
    -- web | facebook
    channel VARCHAR(16) NOT NULL DEFAULT 'web',
    country_code CHAR(2) NULL,
    region VARCHAR(96) NULL,
    city VARCHAR(96) NULL,
    dart_type VARCHAR(8) NULL,
    language CHAR(2) NULL,
    -- plan = generovaný plánovačem, custom = zadaný adminem
    origin ENUM('plan','custom') NOT NULL DEFAULT 'plan',
    priority TINYINT UNSIGNED NOT NULL DEFAULT 50,
    active TINYINT(1) NOT NULL DEFAULT 1,
    runs INT UNSIGNED NOT NULL DEFAULT 0,
    results_total INT UNSIGNED NOT NULL DEFAULT 0,
    new_total INT UNSIGNED NOT NULL DEFAULT 0,
    last_run_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_query (channel, query_hash),
    KEY idx_query_rotation (active, channel, last_run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Běhy úloh i fronta práce (job = běh CRON úlohy, item = položka fronty).
CREATE TABLE IF NOT EXISTS tournament_discovery_jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job VARCHAR(48) NOT NULL,
    -- run = běh úlohy, item = položka fronty (kandidát/URL ke zpracování)
    kind ENUM('run','item') NOT NULL DEFAULT 'run',
    parent_id BIGINT UNSIGNED NULL,
    status ENUM('queued','running','done','failed','skipped','cancelled') NOT NULL DEFAULT 'queued',
    trigger_type ENUM('cron','manual','system') NOT NULL DEFAULT 'cron',
    triggered_by BIGINT UNSIGNED NULL,
    idempotency_key CHAR(64) NULL,
    payload JSON NULL,
    cursor_state JSON NULL,
    result JSON NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts INT UNSIGNED NOT NULL DEFAULT 4,
    next_attempt_at DATETIME NULL,
    locked_by VARCHAR(64) NULL,
    locked_until DATETIME NULL,
    last_error VARCHAR(1000) NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_job_idem (idempotency_key),
    KEY idx_job_queue (kind, status, next_attempt_at),
    KEY idx_job_runs (job, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_import_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id BIGINT UNSIGNED NULL,
    provider VARCHAR(48) NOT NULL,
    url VARCHAR(500) NULL,
    -- created | merged | updated | unchanged | review | duplicate | rejected | skipped | failed
    outcome VARCHAR(16) NOT NULL,
    tournament_id BIGINT UNSIGNED NULL,
    message VARCHAR(1000) NULL,
    facts JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_import_created (created_at),
    KEY idx_import_outcome (outcome, created_at),
    KEY idx_import_tournament (tournament_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_verification_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id BIGINT UNSIGNED NOT NULL,
    -- auto | admin | recheck
    kind VARCHAR(16) NOT NULL,
    decision VARCHAR(24) NOT NULL,
    score DECIMAL(4,3) NULL,
    checks JSON NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_verif_tournament (tournament_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_change_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id BIGINT UNSIGNED NOT NULL,
    field VARCHAR(48) NOT NULL,
    old_value VARCHAR(1000) NULL,
    new_value VARCHAR(1000) NULL,
    -- import | admin | organizer | system
    origin VARCHAR(16) NOT NULL,
    source_url VARCHAR(500) NULL,
    actor_id BIGINT UNSIGNED NULL,
    -- applied = změna provedena, conflict = čeká na admina (zamčené pole nebo rozpor zdrojů)
    state ENUM('applied','conflict','resolved','dismissed') NOT NULL DEFAULT 'applied',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_change_tournament (tournament_id, created_at),
    KEY idx_change_state (state, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nejasné duplicity k ruční kontrole.
CREATE TABLE IF NOT EXISTS tournament_duplicate_candidates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id BIGINT UNSIGNED NOT NULL,
    other_id BIGINT UNSIGNED NOT NULL,
    score DECIMAL(4,3) NOT NULL,
    reasons JSON NULL,
    status ENUM('open','merged','distinct') NOT NULL DEFAULT 'open',
    resolved_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dup_pair (tournament_id, other_id),
    KEY idx_dup_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_favorites (
    user_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, tournament_id),
    KEY idx_fav_tournament (tournament_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Interní zájem v Dartiqo (není to registrace u organizátora).
CREATE TABLE IF NOT EXISTS tournament_attendees (
    user_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    status ENUM('going','interested') NOT NULL,
    -- friends = vidí přátelé, private = nikdo
    visibility ENUM('friends','private') NOT NULL DEFAULT 'friends',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, tournament_id),
    KEY idx_att_tournament (tournament_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tournament Radar: preference hráče a co chce dostávat.
CREATE TABLE IF NOT EXISTS tournament_subscriptions (
    user_id BIGINT UNSIGNED NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    home_label VARCHAR(96) NULL,
    home_lat DECIMAL(9,6) NULL,
    home_lng DECIMAL(9,6) NULL,
    max_distance_km INT UNSIGNED NULL,
    dart_type ENUM('STEEL','SOFT','ALL') NOT NULL DEFAULT 'ALL',
    -- bitová maska dnů: 1 = pondělí … 64 = neděle; 0 = libovolný den
    weekdays TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_entry_fee DECIMAL(10,2) NULL,
    categories JSON NULL,
    countries JSON NULL,
    notify_new TINYINT(1) NOT NULL DEFAULT 1,
    notify_changes TINYINT(1) NOT NULL DEFAULT 1,
    notify_reminders TINYINT(1) NOT NULL DEFAULT 1,
    notify_deadlines TINYINT(1) NOT NULL DEFAULT 1,
    notify_friends TINYINT(1) NOT NULL DEFAULT 1,
    timezone VARCHAR(48) NOT NULL DEFAULT 'Europe/Prague',
    quiet_from TINYINT UNSIGNED NOT NULL DEFAULT 22,
    quiet_to TINYINT UNSIGNED NOT NULL DEFAULT 8,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Odeslaná upozornění: unikátní klíč brání duplicitám.
CREATE TABLE IF NOT EXISTS tournament_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    type VARCHAR(24) NOT NULL,
    dedupe_key CHAR(64) NOT NULL,
    title VARCHAR(190) NOT NULL,
    body VARCHAR(500) NOT NULL,
    -- queued = čeká na konec nočního klidu, sent, skipped
    status ENUM('queued','sent','skipped') NOT NULL DEFAULT 'queued',
    send_after DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notif (user_id, dedupe_key),
    KEY idx_notif_queue (status, send_after)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    -- wrong_date | wrong_place | cancelled | duplicate | fake | wrong_type | other
    reason VARCHAR(24) NOT NULL,
    note VARCHAR(1000) NULL,
    status ENUM('open','resolved','dismissed') NOT NULL DEFAULT 'open',
    resolved_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_report_user (tournament_id, user_id, reason),
    KEY idx_report_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_claim_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    organization VARCHAR(190) NOT NULL,
    role_title VARCHAR(96) NULL,
    contact VARCHAR(190) NOT NULL,
    evidence VARCHAR(1000) NULL,
    status ENUM('pending','approved','rejected','withdrawn') NOT NULL DEFAULT 'pending',
    admin_note VARCHAR(500) NULL,
    decided_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_claim_status (status, created_at),
    KEY idx_claim_tournament (tournament_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Aktuality organizátora k turnaji.
CREATE TABLE IF NOT EXISTS tournament_updates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id BIGINT UNSIGNED NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    body VARCHAR(2000) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_upd_tournament (tournament_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_comments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    tournament_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    body VARCHAR(1000) NOT NULL,
    -- comment = komentář, chat = Tournament Chat
    channel ENUM('comment','chat') NOT NULL DEFAULT 'comment',
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_comment_uuid (uuid),
    KEY idx_comment_tournament (tournament_id, channel, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Skutečná spotřeba API: tokeny, web search volání a odhad ceny podle nastavených cen.
CREATE TABLE IF NOT EXISTS tournament_api_usage (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    provider VARCHAR(48) NOT NULL,
    operation VARCHAR(48) NOT NULL,
    model VARCHAR(64) NULL,
    job_id BIGINT UNSIGNED NULL,
    input_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    cached_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    web_search_calls INT UNSIGNED NOT NULL DEFAULT 0,
    requests INT UNSIGNED NOT NULL DEFAULT 1,
    cost_usd DECIMAL(10,5) NOT NULL DEFAULT 0,
    ok TINYINT(1) NOT NULL DEFAULT 1,
    error VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_usage_created (created_at),
    KEY idx_usage_provider (provider, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_provider_settings (
    provider VARCHAR(48) NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 0,
    config JSON NULL,
    updated_by BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (provider)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Globální nastavení radaru (model, limity, rozpočet, harmonogram, auto-publikace …).
CREATE TABLE IF NOT EXISTS tournament_settings (
    name VARCHAR(64) NOT NULL,
    value TEXT NOT NULL,
    updated_by BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cache odpovědí (vyhledávací dotazy, stažené stránky, extrakce) podle hashe vstupu.
CREATE TABLE IF NOT EXISTS tournament_cache (
    cache_key CHAR(64) NOT NULL,
    kind VARCHAR(24) NOT NULL,
    value MEDIUMTEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (cache_key),
    KEY idx_cache_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_geocode_cache (
    query_hash CHAR(64) NOT NULL,
    query VARCHAR(400) NOT NULL,
    lat DECIMAL(9,6) NULL,
    lng DECIMAL(9,6) NULL,
    precision_level ENUM('venue','address','city','none') NOT NULL DEFAULT 'none',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (query_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_rate_counters (
    subject VARCHAR(64) NOT NULL,
    action VARCHAR(32) NOT NULL,
    window_start DATETIME NOT NULL,
    window_seconds INT UNSIGNED NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (subject, action, window_seconds, window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tournament_audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id BIGINT UNSIGNED NULL,
    action VARCHAR(48) NOT NULL,
    subject_type VARCHAR(24) NOT NULL,
    subject_id VARCHAR(64) NOT NULL,
    detail VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_created (created_at),
    KEY idx_audit_subject (subject_type, subject_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
