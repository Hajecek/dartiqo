-- DARTIQO FANTASY – nezávislá pozorování výsledku zápasu.
-- Každý sběr (import) zapíše, co o zápasu tvrdil a z jakých URL. VERIFIED vzniká až shodou
-- více nezávislých sběrů včetně oficiálního zdroje; rozpor = CONFLICT a ruční kontrola.
CREATE TABLE pro_match_observations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    match_id BIGINT UNSIGNED NOT NULL,
    import_id BIGINT UNSIGNED NOT NULL,
    content_hash CHAR(64) NOT NULL,
    payload_json LONGTEXT NOT NULL,
    source_urls_json LONGTEXT NOT NULL,
    has_official_source TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY pro_match_observations_uq (match_id, import_id),
    KEY pro_match_observations_hash_idx (match_id, content_hash),
    CONSTRAINT pro_mo_match_fk FOREIGN KEY (match_id) REFERENCES pro_matches (id) ON DELETE CASCADE,
    CONSTRAINT pro_mo_import_fk FOREIGN KEY (import_id) REFERENCES pro_data_imports (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
