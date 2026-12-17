-- Kalendář: každý sběr termínu turnaje se zapíše jako pozorování (otisk termínu + citace).
-- Ověření termínu funguje stejně jako u zápasů: shoda nezávislých sběrů a oficiální zdroj nebo dvě feed skupiny.
CREATE TABLE pro_tournament_observations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tournament_id INT UNSIGNED NOT NULL,
    import_id BIGINT UNSIGNED NOT NULL,
    content_hash CHAR(64) NOT NULL,
    payload_json LONGTEXT NOT NULL,
    source_urls_json LONGTEXT NOT NULL,
    has_official_source TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pro_tournament_observations_uq (tournament_id, import_id),
    KEY pro_tournament_observations_hash_idx (tournament_id, content_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

