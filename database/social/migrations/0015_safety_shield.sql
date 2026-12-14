-- Dartiqo Safety Shield & Trust Center.
-- Všechny tabulky jsou v DB Social; id hráčů ukazují do hlavní DB (bez cizího klíče, stejně jako author_id).
-- Stávající obsah dostane stav APPROVED, takže migrace nic ze zveřejněného neskryje.

ALTER TABLE social_posts
    ADD COLUMN moderation_state VARCHAR(16) NOT NULL DEFAULT 'APPROVED' AFTER status,
    ADD KEY social_posts_moderation_index (moderation_state, id);

ALTER TABLE social_comments
    ADD COLUMN moderation_state VARCHAR(16) NOT NULL DEFAULT 'APPROVED' AFTER status,
    ADD KEY social_comments_moderation_index (moderation_state, id);

ALTER TABLE social_stories
    ADD COLUMN moderation_state VARCHAR(16) NOT NULL DEFAULT 'APPROVED' AFTER audience,
    ADD KEY social_stories_moderation_index (moderation_state, expires_at);

-- Jedna kontrola jedné verze obsahu. content_hash = otisk všeho, co se kontroluje.
CREATE TABLE IF NOT EXISTS moderation_jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    public_id CHAR(36) NOT NULL,
    content_type VARCHAR(24) NOT NULL,
    content_id VARCHAR(64) NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    content_hash CHAR(64) NOT NULL,
    trigger_source ENUM('create', 'edit', 'report', 'recheck', 'admin') NOT NULL DEFAULT 'create',
    state ENUM('PENDING', 'SCANNING', 'APPROVED', 'REJECTED', 'UNDER_REVIEW', 'APPEALED', 'REMOVED', 'ERROR') NOT NULL DEFAULT 'PENDING',
    severity ENUM('SAFE', 'LOW', 'MEDIUM', 'HIGH', 'CRITICAL') NULL,
    reason_code VARCHAR(32) NULL,
    categories JSON NULL,
    -- Hodnota, která se použije až po schválení (nové jméno, bio, cesta fotky v karanténě). Po rozhodnutí se maže.
    pending_payload JSON NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    locked_until DATETIME NULL,
    lock_token CHAR(32) NULL,
    last_error VARCHAR(255) NULL,
    superseded TINYINT(1) NOT NULL DEFAULT 0,
    critical TINYINT(1) NOT NULL DEFAULT 0,
    priority TINYINT UNSIGNED NOT NULL DEFAULT 5,
    report_count INT UNSIGNED NOT NULL DEFAULT 0,
    -- Obsah je dočasně skrytý kvůli reportům (do rozhodnutí moderátora).
    content_hidden TINYINT(1) NOT NULL DEFAULT 0,
    processing_ms INT UNSIGNED NULL,
    ruleset_version INT UNSIGNED NOT NULL DEFAULT 1,
    decided_by BIGINT UNSIGNED NULL,
    decided_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY moderation_jobs_public (public_id),
    UNIQUE KEY moderation_jobs_revision (content_type, content_id, content_hash),
    KEY moderation_jobs_due (state, next_attempt_at),
    KEY moderation_jobs_content (content_type, content_id, id),
    KEY moderation_jobs_author (author_id, id),
    KEY moderation_jobs_created (created_at),
    CONSTRAINT moderation_jobs_categories_json CHECK (categories IS NULL OR JSON_VALID(categories)),
    CONSTRAINT moderation_jobs_payload_json CHECK (pending_payload IS NULL OR JSON_VALID(pending_payload))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Výsledek jednoho kroku kontroly (filtr, OpenAI, OCR, spam, video). Bez textu obsahu.
CREATE TABLE IF NOT EXISTS moderation_results (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id BIGINT UNSIGNED NOT NULL,
    stage VARCHAR(24) NOT NULL,
    outcome ENUM('pass', 'flag', 'review', 'reject', 'error', 'skipped') NOT NULL,
    severity ENUM('SAFE', 'LOW', 'MEDIUM', 'HIGH', 'CRITICAL') NOT NULL DEFAULT 'SAFE',
    detail JSON NULL,
    model VARCHAR(64) NULL,
    latency_ms INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY moderation_results_job (job_id, id),
    CONSTRAINT moderation_results_job_fk FOREIGN KEY (job_id) REFERENCES moderation_jobs (id) ON DELETE CASCADE,
    CONSTRAINT moderation_results_detail_json CHECK (detail IS NULL OR JSON_VALID(detail))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rozhodnutí moderátorů nad jobem (historie rozhodnutí ve frontě).
CREATE TABLE IF NOT EXISTS moderation_decisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    from_state VARCHAR(16) NOT NULL,
    to_state VARCHAR(16) NOT NULL,
    reason_code VARCHAR(32) NULL,
    note VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY moderation_decisions_job (job_id, id),
    CONSTRAINT moderation_decisions_job_fk FOREIGN KEY (job_id) REFERENCES moderation_jobs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prahy a akce pro kategorie (OpenAI kategorie + vlastní: profanity, spam, links, ocr).
CREATE TABLE IF NOT EXISTS moderation_rules (
    category VARCHAR(40) NOT NULL,
    group_key VARCHAR(24) NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    review_threshold DECIMAL(5,4) NULL,
    reject_threshold DECIMAL(5,4) NULL,
    severity ENUM('LOW', 'MEDIUM', 'HIGH', 'CRITICAL') NOT NULL DEFAULT 'MEDIUM',
    action ENUM('reject', 'review', 'allow') NOT NULL DEFAULT 'reject',
    strike TINYINT(1) NOT NULL DEFAULT 1,
    darts_context TINYINT(1) NOT NULL DEFAULT 0,
    updated_by BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Blacklist a whitelist výrazů. Normalizace probíhá v PHP (TextNormalizer).
CREATE TABLE IF NOT EXISTS moderation_keywords (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    list ENUM('blacklist', 'whitelist') NOT NULL,
    term VARCHAR(120) NOT NULL,
    language VARCHAR(8) NOT NULL DEFAULT 'any',
    match_mode ENUM('word', 'prefix', 'phrase') NOT NULL DEFAULT 'word',
    severity ENUM('LOW', 'MEDIUM', 'HIGH', 'CRITICAL') NOT NULL DEFAULT 'MEDIUM',
    action ENUM('reject', 'review', 'flag') NOT NULL DEFAULT 'reject',
    category VARCHAR(40) NOT NULL DEFAULT 'profanity',
    active TINYINT(1) NOT NULL DEFAULT 1,
    note VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY moderation_keywords_unique (list, language, term),
    KEY moderation_keywords_active (active, list)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moderation_settings (
    setting_key VARCHAR(64) NOT NULL,
    value JSON NOT NULL,
    updated_by BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (setting_key),
    CONSTRAINT moderation_settings_json CHECK (JSON_VALID(value))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Odpovědi OpenAI podle otisku vstupu a modelu (skóre, ne rozhodnutí: prahy se berou vždy aktuální).
CREATE TABLE IF NOT EXISTS moderation_cache (
    input_hash CHAR(64) NOT NULL,
    model VARCHAR(64) NOT NULL,
    response JSON NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,

    PRIMARY KEY (input_hash, model),
    KEY moderation_cache_expires (expires_at),
    CONSTRAINT moderation_cache_json CHECK (JSON_VALID(response))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Volání externích služeb (OpenAI, OCR, ffmpeg): stav, chyby, latence, rate limity.
CREATE TABLE IF NOT EXISTS moderation_api_calls (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    provider VARCHAR(16) NOT NULL,
    operation VARCHAR(24) NOT NULL,
    ok TINYINT(1) NOT NULL,
    http_status SMALLINT UNSIGNED NULL,
    rate_limited TINYINT(1) NOT NULL DEFAULT 0,
    cached TINYINT(1) NOT NULL DEFAULT 0,
    latency_ms INT UNSIGNED NOT NULL DEFAULT 0,
    items SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    error VARCHAR(255) NULL,
    remaining_requests INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY moderation_api_calls_time (provider, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moderation_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    public_id CHAR(36) NOT NULL,
    content_type VARCHAR(24) NOT NULL,
    content_id VARCHAR(64) NOT NULL,
    target_user_id BIGINT UNSIGNED NOT NULL,
    reporter_id BIGINT UNSIGNED NOT NULL,
    reason ENUM('spam', 'offensive_language', 'harassment', 'hate_speech', 'nudity', 'violence', 'impersonation', 'scam', 'other') NOT NULL,
    note VARCHAR(500) NOT NULL DEFAULT '',
    weight DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    status ENUM('open', 'reviewing', 'actioned', 'dismissed') NOT NULL DEFAULT 'open',
    job_id BIGINT UNSIGNED NULL,
    resolved_by BIGINT UNSIGNED NULL,
    resolved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY moderation_reports_public (public_id),
    UNIQUE KEY moderation_reports_once (content_type, content_id, reporter_id),
    KEY moderation_reports_status (status, id),
    KEY moderation_reports_target (target_user_id, id),
    KEY moderation_reports_reporter (reporter_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moderation_appeals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    public_id CHAR(36) NOT NULL,
    job_id BIGINT UNSIGNED NULL,
    restriction_id BIGINT UNSIGNED NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    statement VARCHAR(1000) NOT NULL,
    previous_state VARCHAR(16) NULL,
    status ENUM('pending', 'upheld', 'overturned') NOT NULL DEFAULT 'pending',
    resolution_note VARCHAR(500) NULL,
    reviewer_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,

    PRIMARY KEY (id),
    UNIQUE KEY moderation_appeals_public (public_id),
    UNIQUE KEY moderation_appeals_job (job_id),
    UNIQUE KEY moderation_appeals_restriction (restriction_id),
    KEY moderation_appeals_status (status, id),
    KEY moderation_appeals_user (user_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moderation_audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id BIGINT UNSIGNED NULL,
    action VARCHAR(48) NOT NULL,
    subject_type VARCHAR(24) NOT NULL,
    subject_id VARCHAR(64) NOT NULL,
    old_value VARCHAR(255) NULL,
    new_value VARCHAR(255) NULL,
    reason VARCHAR(500) NULL,
    meta JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY moderation_audit_time (created_at),
    KEY moderation_audit_subject (subject_type, subject_id),
    KEY moderation_audit_actor (actor_id, id),
    CONSTRAINT moderation_audit_meta_json CHECK (meta IS NULL OR JSON_VALID(meta))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_strikes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    job_id BIGINT UNSIGNED NULL,
    category VARCHAR(40) NOT NULL,
    severity ENUM('LOW', 'MEDIUM', 'HIGH', 'CRITICAL') NOT NULL,
    reason VARCHAR(500) NOT NULL DEFAULT '',
    source ENUM('auto', 'admin', 'report') NOT NULL DEFAULT 'auto',
    status ENUM('active', 'expired', 'revoked') NOT NULL DEFAULT 'active',
    expires_at DATETIME NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at DATETIME NULL,
    revoked_by BIGINT UNSIGNED NULL,

    PRIMARY KEY (id),
    -- Jeden job = nejvýš jeden strike (opakované zpracování nepřidá další).
    UNIQUE KEY user_strikes_job (job_id),
    KEY user_strikes_user (user_id, status, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_restrictions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    public_id CHAR(36) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    type ENUM('notice', 'warning', 'publish_ban', 'account_review', 'suspension', 'permanent_ban') NOT NULL,
    reason VARCHAR(500) NOT NULL DEFAULT '',
    strike_id BIGINT UNSIGNED NULL,
    starts_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ends_at DATETIME NULL,
    status ENUM('active', 'expired', 'lifted') NOT NULL DEFAULT 'active',
    -- Pozastavení a ban mění users.status v hlavní DB; tohle si pamatuje, že to udělal Safety Shield.
    account_locked TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    lifted_at DATETIME NULL,
    lifted_by BIGINT UNSIGNED NULL,

    PRIMARY KEY (id),
    UNIQUE KEY user_restrictions_public (public_id),
    -- Jeden strike vyvolá nejvýš jednu sankci.
    UNIQUE KEY user_restrictions_strike (strike_id),
    KEY user_restrictions_user (user_id, status, ends_at),
    KEY user_restrictions_active (status, ends_at),
    CONSTRAINT user_restrictions_strike_fk FOREIGN KEY (strike_id) REFERENCES user_strikes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_blocks (
    blocker_id BIGINT UNSIGNED NOT NULL,
    blocked_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (blocker_id, blocked_id),
    KEY user_blocks_blocked (blocked_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- „Skrýt“ u jednoho příspěvku nebo Story (jen pro toho, kdo skryl).
CREATE TABLE IF NOT EXISTS user_hidden_content (
    user_id BIGINT UNSIGNED NOT NULL,
    content_type VARCHAR(24) NOT NULL,
    content_id VARCHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (user_id, content_type, content_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moderation_admin_notes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    note VARCHAR(1000) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY moderation_admin_notes_user (user_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Okénkové čítače pro rate limity (akce za minutu / hodinu).
CREATE TABLE IF NOT EXISTS moderation_rate_counters (
    user_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(24) NOT NULL,
    window_start DATETIME NOT NULL,
    window_seconds INT UNSIGNED NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 0,

    PRIMARY KEY (user_id, action, window_seconds, window_start),
    KEY moderation_rate_counters_time (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Otisky textů pro detekci opakovaného obsahu (normalizovaný text, ne text samotný).
CREATE TABLE IF NOT EXISTS moderation_fingerprints (
    user_id BIGINT UNSIGNED NOT NULL,
    fingerprint CHAR(64) NOT NULL,
    content_type VARCHAR(24) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    KEY moderation_fingerprints_lookup (fingerprint, created_at),
    KEY moderation_fingerprints_user (user_id, fingerprint, created_at),
    KEY moderation_fingerprints_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Výchozí pravidla kategorií. Prahy jsou výchozí odhad a musí se kalibrovat na skutečném provozu.
INSERT IGNORE INTO moderation_rules (category, group_key, enabled, review_threshold, reject_threshold, severity, action, strike, darts_context) VALUES
('sexual', 'sexual', 1, 0.5000, 0.8500, 'HIGH', 'reject', 1, 0),
('sexual/minors', 'sexual', 1, 0.1000, 0.3000, 'CRITICAL', 'reject', 1, 0),
('harassment', 'harassment', 1, 0.6000, 0.9200, 'MEDIUM', 'reject', 1, 1),
('harassment/threatening', 'harassment', 1, 0.4000, 0.8000, 'HIGH', 'reject', 1, 0),
('hate', 'hate', 1, 0.4000, 0.8000, 'HIGH', 'reject', 1, 0),
('hate/threatening', 'hate', 1, 0.3000, 0.7000, 'HIGH', 'reject', 1, 0),
('violence', 'violence', 1, 0.7500, 0.9600, 'MEDIUM', 'reject', 1, 1),
('violence/graphic', 'violence', 1, 0.5000, 0.8500, 'HIGH', 'reject', 1, 0),
('self-harm', 'self_harm', 1, 0.5000, NULL, 'MEDIUM', 'review', 0, 0),
('self-harm/intent', 'self_harm', 1, 0.4000, NULL, 'HIGH', 'review', 0, 0),
('self-harm/instructions', 'self_harm', 1, 0.4000, 0.8000, 'HIGH', 'reject', 0, 0),
('illicit', 'illicit', 1, 0.6000, 0.9000, 'MEDIUM', 'reject', 1, 0),
('illicit/violent', 'illicit', 1, 0.4000, 0.8000, 'HIGH', 'reject', 1, 0),
('profanity', 'profanity', 1, NULL, NULL, 'MEDIUM', 'reject', 1, 0),
('spam', 'spam', 1, NULL, NULL, 'LOW', 'reject', 0, 0),
('scam', 'spam', 1, NULL, NULL, 'HIGH', 'review', 1, 0),
('links', 'spam', 1, NULL, NULL, 'MEDIUM', 'review', 0, 0);
