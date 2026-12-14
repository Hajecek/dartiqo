-- Zprávy 1:1: konverzace, účastníci a samotné zprávy.
CREATE TABLE IF NOT EXISTS social_conversations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    -- users.id v hlavní DB; user_low je menší id, dvojice je jedinečná
    user_low BIGINT UNSIGNED NOT NULL,
    user_high BIGINT UNSIGNED NOT NULL,
    -- request = žádost o zprávu čeká na přijetí, active = běžná konverzace
    state ENUM('request', 'active') NOT NULL DEFAULT 'request',
    requested_by BIGINT UNSIGNED NOT NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    accepted_at DATETIME NULL,
    last_message_id BIGINT UNSIGNED NULL,
    last_message_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY social_conversations_uuid_unique (uuid),
    UNIQUE KEY social_conversations_pair_unique (user_low, user_high),
    KEY social_conversations_high_index (user_high, last_message_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_conversation_members (
    conversation_id BIGINT UNSIGNED NOT NULL,
    -- users.id v hlavní DB
    user_id BIGINT UNSIGNED NOT NULL,
    last_read_message_id BIGINT UNSIGNED NULL,
    -- starší zprávy jsou pro tohoto hráče skryté (smazáno u sebe, smazaná žádost)
    cleared_at DATETIME NULL,
    -- konverzace smazaná u sebe; další zpráva ji zase ukáže
    hidden TINYINT(1) NOT NULL DEFAULT 0,
    -- kdy hráč smazal příchozí žádost (pisatel smí po 30 dnech znovu)
    declined_at DATETIME NULL,
    muted TINYINT(1) NOT NULL DEFAULT 0,

    PRIMARY KEY (conversation_id, user_id),
    KEY social_conversation_members_user_index (user_id, hidden),
    CONSTRAINT social_conversation_members_conversation_fk FOREIGN KEY (conversation_id) REFERENCES social_conversations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS social_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    -- users.id v hlavní DB
    author_id BIGINT UNSIGNED NOT NULL,
    -- id od klienta: opakované odeslání nevytvoří duplikát
    client_id VARCHAR(64) NOT NULL,
    body TEXT NOT NULL,
    deleted_at DATETIME NULL,
    moderation_state VARCHAR(16) NOT NULL DEFAULT 'APPROVED',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY social_messages_uuid_unique (uuid),
    UNIQUE KEY social_messages_client_unique (author_id, client_id),
    KEY social_messages_conversation_index (conversation_id, id),
    CONSTRAINT social_messages_conversation_fk FOREIGN KEY (conversation_id) REFERENCES social_conversations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
