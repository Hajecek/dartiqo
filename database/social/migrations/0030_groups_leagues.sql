-- Fáze 3 zpráv: skupinové konverzace a soukromé šipkařské ligy ve skupině (Group League).

-- Skupina je konverzace typu `group`: bez dvojice (user_low/high NULL), s názvem a zakladatelem.
-- `client_key` dělá založení skupiny idempotentním (opakovaný požadavek vrátí tutéž skupinu).
ALTER TABLE social_conversations
    ADD COLUMN type ENUM('pair', 'group') NOT NULL DEFAULT 'pair' AFTER uuid,
    ADD COLUMN title VARCHAR(60) NULL AFTER type,
    ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER requested_by,
    ADD COLUMN client_key VARCHAR(64) NULL AFTER created_by,
    MODIFY user_low BIGINT UNSIGNED NULL,
    MODIFY user_high BIGINT UNSIGNED NULL,
    ADD UNIQUE KEY social_conversations_group_key_unique (created_by, client_key);

-- Role ve skupině a odchod: řádek člena zůstává (historie, přečtení), `left_at` ho z konverzace vyřadí.
ALTER TABLE social_conversation_members
    ADD COLUMN role ENUM('owner', 'admin', 'member') NOT NULL DEFAULT 'member' AFTER user_id,
    ADD COLUMN joined_at DATETIME NULL AFTER role,
    ADD COLUMN left_at DATETIME NULL AFTER joined_at;

-- Liga skupiny: jedna sezóna = jeden řádek. Pravidla zápasů jako u Dart Battle (online X01).
CREATE TABLE IF NOT EXISTS social_leagues (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    -- zpráva s kartou ligy ve skupině
    message_id BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    client_key VARCHAR(96) NOT NULL,
    title VARCHAR(60) NOT NULL,
    season SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    -- předchozí sezóna (Nová sezóna)
    previous_id BIGINT UNSIGNED NULL,
    status ENUM('setup', 'running', 'completed', 'cancelled') NOT NULL DEFAULT 'setup',
    -- startingScore, outRule, legsToWin, setsToWin, format (stejně jako Dart Battle)
    rules JSON NOT NULL,
    -- 1 = každý s každým jednou, 2 = dvakrát (doma a venku)
    rounds TINYINT UNSIGNED NOT NULL DEFAULT 1,
    points_win TINYINT UNSIGNED NOT NULL DEFAULT 2,
    points_loss TINYINT UNSIGNED NOT NULL DEFAULT 0,
    -- kolik dní má každé kolo na odehrání
    round_days TINYINT UNSIGNED NOT NULL DEFAULT 7,
    -- id konverzace, dokud liga není skončená: skupina má nejvýš jednu otevřenou ligu
    open_key BIGINT UNSIGNED NULL,
    started_at DATETIME NULL,
    ends_at DATETIME NULL,
    completed_at DATETIME NULL,
    winner_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),

    PRIMARY KEY (id),
    UNIQUE KEY social_leagues_uuid_unique (uuid),
    UNIQUE KEY social_leagues_client_unique (created_by, client_key),
    UNIQUE KEY social_leagues_open_unique (open_key),
    KEY social_leagues_conversation_index (conversation_id, id),
    KEY social_leagues_running_index (status, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hráči ligy: pozvaní členové skupiny se přihlásí nebo odmítnou; hrají jen přihlášení.
CREATE TABLE IF NOT EXISTS social_league_members (
    league_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    status ENUM('invited', 'joined', 'declined') NOT NULL DEFAULT 'invited',
    responded_at DATETIME NULL,

    PRIMARY KEY (league_id, user_id),
    KEY social_league_members_user_index (user_id, status),
    CONSTRAINT social_league_members_league_fk FOREIGN KEY (league_id) REFERENCES social_leagues (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ligové zápasy (rozpis generuje server). Výsledek zapisuje jen server z logu online zápasu.
CREATE TABLE IF NOT EXISTS social_league_matches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    league_id BIGINT UNSIGNED NOT NULL,
    round SMALLINT UNSIGNED NOT NULL,
    home_id BIGINT UNSIGNED NOT NULL,
    away_id BIGINT UNSIGNED NOT NULL,
    -- do kdy se musí odehrát (konec kola)
    due_at DATETIME NOT NULL,
    -- domluvený termín (volitelný)
    scheduled_at DATETIME NULL,
    status ENUM('pending', 'in_progress', 'completed', 'void') NOT NULL DEFAULT 'pending',
    host_id BIGINT UNSIGNED NULL,
    -- matches.public_id online lobby zápasu
    match_public_id VARCHAR(40) NULL,
    invite_id BIGINT UNSIGNED NULL,
    winner_id BIGINT UNSIGNED NULL,
    result JSON NULL,
    result_message_id BIGINT UNSIGNED NULL,
    lobby_expires_at DATETIME NULL,
    -- připomínka konce kola poslaná (jednou)
    reminded_at DATETIME NULL,
    completed_at DATETIME NULL,
    updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),

    PRIMARY KEY (id),
    UNIQUE KEY social_league_matches_uuid_unique (uuid),
    UNIQUE KEY social_league_matches_match_unique (match_public_id),
    KEY social_league_matches_league_index (league_id, round, id),
    KEY social_league_matches_due_index (status, due_at),
    CONSTRAINT social_league_matches_league_fk FOREIGN KEY (league_id) REFERENCES social_leagues (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
