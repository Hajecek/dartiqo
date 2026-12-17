-- DARTIQO FANTASY – automatizace, administrace, notifikace a idempotence API.

CREATE TABLE fantasy_settings (
    setting_key VARCHAR(64) NOT NULL,
    setting_value TEXT NOT NULL,
    updated_by_user_id BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fronta synchronizačních úloh: zámek (locked_until), retry s exponenciálním backoffem, DEAD = dead letter.
-- dedupe_key je vyplněný jen u nedokončených úloh, takže stejná úloha nemůže být ve frontě dvakrát.
CREATE TABLE fantasy_sync_jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_type VARCHAR(48) NOT NULL,
    scope_key VARCHAR(120) NOT NULL DEFAULT '',
    status ENUM('QUEUED', 'RUNNING', 'SUCCEEDED', 'FAILED', 'DEAD', 'SKIPPED') NOT NULL DEFAULT 'QUEUED',
    priority TINYINT UNSIGNED NOT NULL DEFAULT 5,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 5,
    run_after DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    locked_by VARCHAR(64) NULL,
    locked_until DATETIME NULL,
    payload_json LONGTEXT NULL,
    result_json LONGTEXT NULL,
    last_error VARCHAR(1000) NULL,
    dedupe_key CHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    finished_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_sync_jobs_dedupe_uq (dedupe_key),
    KEY fantasy_sync_jobs_queue_idx (status, run_after, priority),
    KEY fantasy_sync_jobs_type_idx (job_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_sync_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id BIGINT UNSIGNED NULL,
    level ENUM('INFO', 'WARN', 'ERROR') NOT NULL DEFAULT 'INFO',
    message VARCHAR(500) NOT NULL,
    context_json LONGTEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY fantasy_sync_logs_job_idx (job_id),
    KEY fantasy_sync_logs_time_idx (created_at),
    CONSTRAINT fantasy_sl_job_fk FOREIGN KEY (job_id) REFERENCES fantasy_sync_jobs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Data, která validátor nepustil automaticky (rozpor zdrojů, neznámý hráč, logický rozpor…).
CREATE TABLE fantasy_data_review_queue (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    entity_type VARCHAR(32) NOT NULL,
    entity_id BIGINT UNSIGNED NULL,
    reason_code VARCHAR(48) NOT NULL,
    reason VARCHAR(500) NOT NULL,
    payload_json LONGTEXT NOT NULL,
    source_id INT UNSIGNED NULL,
    import_id BIGINT UNSIGNED NULL,
    status ENUM('PENDING', 'RESOLVED', 'REJECTED') NOT NULL DEFAULT 'PENDING',
    resolution VARCHAR(500) NULL,
    resolved_by_user_id BIGINT UNSIGNED NULL,
    resolved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY fantasy_drq_status_idx (status, created_at),
    CONSTRAINT fantasy_drq_source_fk FOREIGN KEY (source_id) REFERENCES pro_data_sources (id),
    CONSTRAINT fantasy_drq_import_fk FOREIGN KEY (import_id) REFERENCES pro_data_imports (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Skutečná spotřeba OpenAI (tokeny, web search volání) a odhad ceny podle ceníku v nastavení.
CREATE TABLE fantasy_api_usage (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    provider VARCHAR(24) NOT NULL,
    operation VARCHAR(48) NOT NULL,
    model VARCHAR(64) NULL,
    job_id BIGINT UNSIGNED NULL,
    input_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    cached_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    web_search_calls SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    requests SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    cost_usd DECIMAL(10,5) NOT NULL DEFAULT 0,
    ok TINYINT(1) NOT NULL DEFAULT 1,
    error VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY fantasy_api_usage_time_idx (created_at),
    KEY fantasy_api_usage_op_idx (operation, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_cron_runs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    process VARCHAR(48) NOT NULL,
    status ENUM('RUNNING', 'OK', 'FAILED', 'SKIPPED') NOT NULL DEFAULT 'RUNNING',
    items INT UNSIGNED NOT NULL DEFAULT 0,
    message VARCHAR(500) NULL,
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY fantasy_cron_runs_proc_idx (process, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Zámky procesů (job locking napříč spuštěními CRONu).
CREATE TABLE fantasy_locks (
    lock_name VARCHAR(64) NOT NULL,
    owner VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (lock_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_type ENUM('SYSTEM', 'ADMIN', 'USER') NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    action VARCHAR(64) NOT NULL,
    entity_type VARCHAR(40) NOT NULL,
    entity_id BIGINT UNSIGNED NULL,
    before_json LONGTEXT NULL,
    after_json LONGTEXT NULL,
    reason VARCHAR(500) NULL,
    ip VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY fantasy_audit_entity_idx (entity_type, entity_id),
    KEY fantasy_audit_actor_idx (actor_user_id, created_at),
    KEY fantasy_audit_time_idx (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER fantasy_audit_no_update BEFORE UPDATE ON fantasy_audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fantasy_audit_logs je append-only';

CREATE TRIGGER fantasy_audit_no_delete BEFORE DELETE ON fantasy_audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fantasy_audit_logs je append-only';

-- Herní notifikace; doručení přes existující push infrastrukturu Dartiqo. dedupe_key slučuje opakování.
CREATE TABLE fantasy_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    type VARCHAR(40) NOT NULL,
    title VARCHAR(120) NOT NULL,
    body VARCHAR(500) NOT NULL,
    payload_json LONGTEXT NULL,
    dedupe_key VARCHAR(96) NOT NULL,
    status ENUM('PENDING', 'SENT', 'SKIPPED', 'FAILED') NOT NULL DEFAULT 'PENDING',
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_notifications_dedupe_uq (user_id, dedupe_key),
    KEY fantasy_notifications_user_idx (user_id, created_at),
    KEY fantasy_notifications_status_idx (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fantasy_notification_preferences (
    user_id BIGINT UNSIGNED NOT NULL,
    type VARCHAR(40) NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Transactional outbox: navazující události se zapisují ve stejné transakci jako změna a zpracují se později.
CREATE TABLE fantasy_outbox_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_type VARCHAR(48) NOT NULL,
    aggregate_type VARCHAR(32) NOT NULL,
    aggregate_id BIGINT UNSIGNED NOT NULL,
    payload_json LONGTEXT NULL,
    dedupe_key VARCHAR(96) NOT NULL,
    status ENUM('PENDING', 'PROCESSING', 'DONE', 'FAILED') NOT NULL DEFAULT 'PENDING',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME NULL,
    last_error VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_outbox_dedupe_uq (dedupe_key),
    KEY fantasy_outbox_queue_idx (status, available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Idempotency-Key pro kritické operace API (přestupy, potvrzení sestavy, karty).
CREATE TABLE fantasy_idempotency_keys (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    scope VARCHAR(40) NOT NULL,
    idem_key VARCHAR(64) NOT NULL,
    request_hash CHAR(64) NOT NULL,
    response_status SMALLINT UNSIGNED NOT NULL,
    response_json LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY fantasy_idem_uq (user_id, scope, idem_key),
    KEY fantasy_idem_time_idx (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
